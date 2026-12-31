<?php

namespace App\Services;

use App\Jobs\CheckMonitorJob;
use App\Jobs\SendMonitorRecoveryJob;
use App\Models\Monitor;
use App\Models\MonitorDowntime;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Log;

class MonitorStatusService
{
    /**
     * A failure is confirmed by this many more checks before anyone is alerted.
     */
    private const int CONFIRMATIONS = 3;

    private const int CONFIRMATION_DELAY = 3;

    private const int REMINDER_INTERVAL = 600;

    /**
     * How often a failed alert is tried again while the monitor is down.
     */
    private const int ALERT_RETRY_INTERVAL = 60;

    /**
     * Create a new service instance.
     */
    public function __construct(
        protected MonitorCheckService $checkService,
        protected TelegramNotificationService $notificationService
    ) {}

    /**
     * Queue a check for every active monitor whose turn it is.
     */
    public function dispatchDueChecks(): int
    {
        $due = Monitor::active()
            ->withLatestCheck()
            ->withExists('currentDowntime')
            ->get()
            ->filter(fn (Monitor $monitor) => $this->isDue($monitor));

        $due->each(fn (Monitor $monitor) => CheckMonitorJob::dispatch($monitor->id));

        return $due->count();
    }

    /**
     * Determine if it is time to check the monitor.
     */
    private function isDue(Monitor $monitor): bool
    {
        $lastCheckedAt = $monitor->latestCheck?->checked_at;

        // Down monitors keep checking themselves; this only restarts them if their job was lost.
        // The scheduler runs once a minute, so intervals of a minute or less are always due.
        if ($lastCheckedAt === null || $monitor->getAttribute('current_downtime_exists') || $monitor->check_interval <= 60) {
            return true;
        }

        // A few seconds of tolerance, or a 5 minute interval would drift to 6.
        return $lastCheckedAt->diffInSeconds(now(), true) >= $monitor->check_interval - 10;
    }

    /**
     * Check a monitor and act on the result.
     *
     * @param  int  $failures  consecutive failures already seen before this check
     * @param  Carbon|null  $failingSince  when the first of them happened
     * @return NextCheck|null when to check again ahead of the regular schedule
     */
    public function check(Monitor $monitor, int $failures = 0, ?Carbon $failingSince = null): ?NextCheck
    {
        $startedAt = now();
        $result = $this->checkService->checkMonitor($monitor);

        // It can be paused or deleted while the check still waits for an answer.
        if (Monitor::active()->whereKey($monitor->id)->doesntExist()) {
            return null;
        }

        if ($result['status'] === 'up') {
            $this->checkService->createCheck($monitor, $result);
            $this->handleMonitorUp($monitor);

            return null;
        }

        if (! $this->checkService->isLocalTarget($monitor) && ! $this->checkService->checkConnectivity()) {
            $this->logOffline();

            return null;
        }

        $this->checkService->createCheck($monitor, $result);

        $downtime = $monitor->currentDowntime()->first();

        if ($downtime !== null) {
            $this->remind($monitor, $downtime);

            return new NextCheck($this->recheckDelay($downtime));
        }

        $failures++;
        $failingSince ??= $startedAt;

        if ($failures <= self::CONFIRMATIONS) {
            return new NextCheck(self::CONFIRMATION_DELAY, $failures, $failingSince);
        }

        $downtime = $this->openDowntime($monitor, $failingSince, $result['error_message']);

        return new NextCheck($this->recheckDelay($downtime));
    }

    /**
     * Seconds until a down monitor is checked again: often at first, to notice a quick recovery,
     * then less, to leave a server that stays down alone.
     */
    private function recheckDelay(MonitorDowntime $downtime): int
    {
        $minutesDown = $downtime->started_at->diffInMinutes(now());

        return match (true) {
            $minutesDown < 5 => 5,
            $minutesDown < 60 => 15,
            default => 45,
        };
    }

    /**
     * Record a confirmed downtime and send the first alert.
     */
    private function openDowntime(Monitor $monitor, Carbon $startedAt, ?string $error): MonitorDowntime
    {
        $downtime = MonitorDowntime::create([
            'monitor_id' => $monitor->id,
            'started_at' => $startedAt,
        ]);

        Log::channel('database')->error('Monitor downtime started', [
            'category' => 'monitor',
            'monitor_id' => $monitor->id,
            'monitor_name' => $monitor->name,
            'started_at' => $startedAt->toIso8601String(),
            'error' => $error,
        ]);

        $this->remind($monitor, $downtime);

        return $downtime;
    }

    /**
     * Send the first alert, or a reminder every 10 minutes. The time is only stored once the message was
     * delivered, so an alert that failed is sent again a minute later.
     */
    private function remind(Monitor $monitor, MonitorDowntime $downtime): void
    {
        $lastNotificationAt = $downtime->last_notification_at;

        if ($lastNotificationAt !== null && $lastNotificationAt->diffInSeconds(now()) < self::REMINDER_INTERVAL) {
            return;
        }

        if (! Cache::add("downtime_alert_{$downtime->id}", true, self::ALERT_RETRY_INTERVAL)) {
            return;
        }

        $delivered = $lastNotificationAt === null
            ? $this->notificationService->sendMonitorDownNotification($monitor, $downtime)
            : $this->notificationService->sendMonitorStillDownNotification($monitor, $downtime);

        if ($delivered) {
            $downtime->update(['last_notification_at' => now()]);
        }
    }

    /**
     * Handle monitor being up.
     */
    public function handleMonitorUp(Monitor $monitor): void
    {
        $downtime = $this->closeDowntime($monitor);

        if ($downtime === null) {
            return;
        }

        Log::channel('database')->info('Monitor recovered', [
            'category' => 'monitor',
            'monitor_id' => $monitor->id,
            'monitor_name' => $monitor->name,
            'duration_seconds' => $downtime->duration_seconds,
        ]);

        if ($this->notificationService->isConfigured() && ! $this->notificationService->sendMonitorRecoveryNotification($monitor, $downtime)) {
            SendMonitorRecoveryJob::dispatch($downtime)->delay(60);
        }
    }

    /**
     * End the open downtime, if any, without telling anyone. Also used when a monitor is paused or
     * starts pointing somewhere else.
     *
     * @return MonitorDowntime|null the downtime that was ended by this call
     */
    public function closeDowntime(Monitor $monitor): ?MonitorDowntime
    {
        $closed = null;

        foreach ($monitor->downtimes()->whereNull('ended_at')->oldest('started_at')->get() as $downtime) {
            $downtime->ended_at = now();
            $downtime->calculateDuration();

            // Only one process can end it, so the recovery is announced once.
            $ended = MonitorDowntime::whereKey($downtime->id)->whereNull('ended_at')->update([
                'ended_at' => $downtime->ended_at,
                'duration_seconds' => $downtime->duration_seconds,
            ]);

            $closed ??= $ended > 0 ? $downtime : null;
        }

        return $closed;
    }

    /**
     * Log that this server is offline, at most every 10 minutes.
     */
    private function logOffline(): void
    {
        if (Cache::add('offline_logged', true, now()->addMinutes(10))) {
            Log::channel('database')->warning('This server appears to be offline, failed checks are ignored', [
                'category' => 'system',
            ]);
        }
    }
}
