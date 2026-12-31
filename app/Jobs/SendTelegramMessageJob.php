<?php

namespace App\Jobs;

use App\Services\TelegramNotificationService;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;

/**
 * Delivers a one-off message that could not be sent right away, so it is late instead of lost.
 */
class SendTelegramMessageJob implements ShouldQueue
{
    use Queueable;

    public int $tries = 5;

    public int $timeout = 60;

    /** @var list<int> */
    public array $backoff = [60, 300, 900, 1800];

    /**
     * Create a new job instance.
     */
    public function __construct(
        public string $message
    ) {}

    /**
     * Execute the job.
     */
    public function handle(TelegramNotificationService $telegram): void
    {
        if ($telegram->isConfigured() && ! $telegram->sendNotification($this->message)) {
            $this->release($this->backoff[$this->attempts() - 1] ?? 1800);
        }
    }
}
