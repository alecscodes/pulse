<?php

namespace App\Jobs;

use App\Models\Monitor;
use App\Services\DomainExpirationService;
use App\Services\SslCheckService;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;

/**
 * Looks up the domain and certificate of a new or edited monitor, instead of waiting for the daily check.
 */
class RefreshMonitorDetailsJob implements ShouldQueue
{
    use Queueable;

    public int $tries = 1;

    public int $timeout = 120;

    /**
     * Create a new job instance.
     */
    public function __construct(
        public int $monitorId
    ) {}

    /**
     * Execute the job.
     */
    public function handle(DomainExpirationService $domains, SslCheckService $certificates): void
    {
        $monitor = Monitor::find($this->monitorId);

        if (! $monitor || $monitor->type !== 'website') {
            return;
        }

        $domains->refresh($monitor);

        if (str_starts_with(strtolower($monitor->url), 'https://')) {
            $certificates->refresh($monitor);
        }
    }
}
