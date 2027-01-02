<?php

namespace App\Jobs;

use App\Models\MonitorDowntime;
use App\Services\TelegramNotificationService;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;

/**
 * Sends a recovery message that could not be sent right away, so it is late instead of lost.
 */
class SendMonitorRecoveryJob implements ShouldQueue
{
    use Queueable;

    public int $tries = 5;

    public int $timeout = 60;

    /** @var list<int> */
    public array $backoff = [60, 300, 900, 1800];

    public bool $deleteWhenMissingModels = true;

    /**
     * Create a new job instance.
     */
    public function __construct(
        public MonitorDowntime $downtime
    ) {}

    /**
     * Execute the job.
     */
    public function handle(TelegramNotificationService $telegram): void
    {
        if ($telegram->isConfigured() && ! $telegram->sendMonitorRecoveryNotification($this->downtime->monitor, $this->downtime)) {
            $this->release($this->backoff[$this->attempts() - 1] ?? 1800);
        }
    }
}
