<?php

namespace App\Commands\System;

use Throwable;
use App\Commands\SitealarmCommand;
use Illuminate\Console\Scheduling\Schedule;

/**
 * Sends a periodic heartbeat to the main Sitealarm API so it knows this
 * probe location is still online and processing its schedule, independent
 * of whether it currently has any monitors assigned (see
 * ProbeMonitorCommand, which only reports when it has monitors to check).
 */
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
    protected $description = 'Sends a heartbeat to the main Sitealarm API to signal this probe is still online';

    /**
     * Define the command's schedule.
     *
     * Runs every minute so a missed heartbeat (i.e. no heartbeat received
     * within roughly a minute) can be treated by the main API as this
     * probe being offline.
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
