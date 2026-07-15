<?php

namespace App\Commands;

use Throwable;
use Illuminate\Support\Facades\Http;
use Illuminate\Console\Scheduling\Schedule;

class ProbeMonitorCommand extends SitealarmCommand
{
    /**
     * The name and signature of the console command.
     *
     * @var string
     */
    protected $signature = 'run:monitor';

    /**
     * The console command description.
     *
     * @var string
     */
    protected $description = 'Fetches the monitors assigned to this node, checks them, and reports the results to Main';

    /**
     * Define the command's schedule.
     */
    public function schedule(Schedule $schedule): void
    {
        $schedule->command(static::class)->everyMinute();
    }

    public function start(): int
    {
        $monitorsResponse = $this->clientGet('/monitors');

        if ($monitorsResponse->failed()) {
            $this->error('Could not fetch monitors: HTTP '.$monitorsResponse->status());

            return self::FAILURE;
        }

        $monitors = collect($monitorsResponse->json('monitors', []));
        if ($monitors->isEmpty()) {
            $this->info('No monitors assigned to this node.');

            return self::SUCCESS;
        }

        $results = $monitors->map(fn (array $monitor) => $this->checkMonitor($monitor))->values()->all();
        $resultsResponse = $this->clientPost('/results', ['results' => $results]);

        if ($resultsResponse->failed()) {
            $this->error('Could not report results: HTTP '.$resultsResponse->status());

            return self::FAILURE;
        }

        $this->info(count($results).' check(s) reported ('.$resultsResponse->json('accepted', 0).' accepted).');

        return self::SUCCESS;
    }

    /**
     * @param  array{id: int, url: string, type: string, interval_seconds: int, timeout_seconds: int}  $monitor
     * @return array{monitor_id: int, status: string, response_time: ?int, http_code: ?int, error: ?string, checked_at: string}
     */
    private function checkMonitor(array $monitor): array
    {
        $start = microtime(true);

        try {
            $response = Http::timeout($monitor['timeout_seconds'] ?? 5)
                ->withOptions([
                    'verify' => false,
                ])
                ->withoutVerifying()
                ->withUserAgent($this->userAgent())
                ->get($monitor['url']);

            return [
                'monitor_id'    => $monitor['id'],
                'status'        => $response->successful() ? 'up' : 'down',
                'response_time' => $this->elapsedMilliseconds($start),
                'http_code'     => $response->status(),
                'error'         => $response->successful() ? null : 'HTTP '.$response->status(),
                'checked_at'    => now()->toIso8601String(),
            ];
        } catch (Throwable $exception) {
            return [
                'monitor_id'    => $monitor['id'],
                'status'        => 'timeout',
                'response_time' => null,
                'http_code'     => null,
                'error'         => $exception->getMessage(),
                'checked_at'    => now()->toIso8601String(),
            ];
        }
    }

    private function elapsedMilliseconds(float $start): int
    {
        return (int) round((microtime(true) - $start) * 1000);
    }
}
