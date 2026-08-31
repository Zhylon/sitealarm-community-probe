<?php

namespace App\Commands;

use Throwable;
use Illuminate\Support\Facades\Http;
use Illuminate\Console\Scheduling\Schedule;

/**
 * The probe's main workhorse command.
 *
 * On each run it: fetches the list of monitors (uptime checks) assigned to
 * this probe location from the main Sitealarm API, performs an HTTP check
 * against every monitor's target URL itself, and reports all results back
 * to the main API in a single batch.
 */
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
     *
     * Runs every minute so monitors get checked at (up to) a one-minute
     * resolution; each monitor's own interval_seconds is not currently
     * enforced here, so faster/slower-than-a-minute intervals are a
     * concern for the main API to schedule around, not this command.
     */
    public function schedule(Schedule $schedule): void
    {
        $schedule->command(static::class)->everyMinute();
    }

    /**
     * Fetches this probe's assigned monitors, checks each one, and posts
     * all results back to the main API in a single batch request.
     *
     * Any failure to reach the main API (fetching monitors, or reporting
     * results) fails the whole command; failures checking an individual
     * monitor's target URL do not - see checkMonitor(), which turns those
     * into a normal "down"/"timeout" result instead of throwing.
     */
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
     * Performs a single monitor's HTTP check against its target URL and
     * turns the outcome into a result row for the main API.
     *
     * Never throws: network errors, timeouts, and non-2xx/3xx responses
     * are all captured and reported as a "down"/"timeout" result rather
     * than aborting the whole batch over one bad monitor. TLS certificate
     * verification is intentionally disabled, since monitored sites may
     * legitimately run with self-signed or expired certificates and
     * "certificate is invalid" should surface as a normal check result,
     * not a crash.
     *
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

    /**
     * Milliseconds elapsed since $start (a microtime(true) timestamp).
     */
    private function elapsedMilliseconds(float $start): int
    {
        return (int) round((microtime(true) - $start) * 1000);
    }
}
