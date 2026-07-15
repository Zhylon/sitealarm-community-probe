<?php

namespace App\Commands\System;

use Throwable;
use App\Commands\SitealarmCommand;
use Illuminate\Console\Scheduling\Schedule;

class ProbeStillAwakeCommand extends SitealarmCommand
{
    /**
     * The name and signature of the console command.
     *
     * @var string
     */
    protected $signature = 'run:probe-heartbeat';

    /**
     * The console command description.
     *
     * @var string
     */
    protected $description = 'Command description';

    /**
     * Define the command's schedule.
     */
    public function schedule(Schedule $schedule): void
    {
        $schedule->command(static::class)->everyMinute();
    }

    protected function start(): int
    {
        try {
            $result = $this->clientGet('still-awake', [
                'probe' => $this->probe()['slug'],
            ]);
        } catch (Throwable $exception) {
            $this->error($exception->getMessage());

            return self::FAILURE;
        }

        if (! $result->successful()
            || ! $result->json('probe.id')
            || blank($result->json('message'))) {
            $this->error('Could not send Heartbeat to server.');

            return self::FAILURE;
        }

        $this->info('Heartbeat sent: '.$result->json('message'));
        if (is_array($result->json('probe.attributes'))) {
            $this->info(json_encode($result->json('probe.attributes')));
        }

        return self::SUCCESS;
    }
}
