<?php

namespace App\Jobs;

use App\Models\Monitor;
use App\Services\MonitorStatusService;
use Illuminate\Contracts\Queue\ShouldBeUniqueUntilProcessing;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Queue\Middleware\WithoutOverlapping;
use Illuminate\Support\Carbon;
use Illuminate\Support\Sleep;

/**
 * Checks one monitor. While it fails, the job queues its own next check, so there is never more than one
 * waiting and one running per monitor.
 */
class CheckMonitorJob implements ShouldBeUniqueUntilProcessing, ShouldQueue
{
    use Queueable;

    public int $tries = 1;

    /**
     * Longer than the slowest check (request, browser validation and alert), shorter than retry_after.
     */
    public int $timeout = 150;

    /**
     * Frees the monitor again if the waiting job was lost.
     */
    public int $uniqueFor = 300;

    /**
     * Create a new job instance.
     */
    public function __construct(
        public int $monitorId,
        public int $failures = 0,
        public ?Carbon $failingSince = null,
    ) {}

    /**
     * Get the unique ID for the job.
     */
    public function uniqueId(): string
    {
        return (string) $this->monitorId;
    }

    /**
     * Get the middleware the job should pass through.
     *
     * @return list<object>
     */
    public function middleware(): array
    {
        return [(new WithoutOverlapping((string) $this->monitorId))->dontRelease()->expireAfter($this->timeout + 10)];
    }

    /**
     * Execute the job.
     */
    public function handle(MonitorStatusService $statusService): void
    {
        $monitor = Monitor::active()->find($this->monitorId);

        if (! $monitor) {
            return;
        }

        $next = $statusService->check($monitor, $this->failures, $this->failingSince);

        // The sync driver has no delays: confirm a failure right here and leave the rest to the scheduler.
        if (config('queue.default') === 'sync') {
            while ($next !== null && $next->failures > 0) {
                Sleep::for($next->delay)->seconds();
                $next = $statusService->check($monitor, $next->failures, $next->failingSince);
            }

            return;
        }

        if ($next !== null) {
            self::dispatch($this->monitorId, $next->failures, $next->failingSince)->delay($next->delay);
        }
    }
}
