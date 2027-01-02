<?php

namespace App\Services;

use App\Jobs\CheckMonitorJob;
use App\Jobs\RefreshMonitorDetailsJob;
use App\Models\Monitor;

class MonitorService
{
    private const array DOMAIN_COLUMNS = [
        'domain_name',
        'domain_status',
        'domain_source',
        'domain_expires_at',
        'domain_error_message',
        'domain_last_checked_at',
        'domain_notified_threshold',
    ];

    private const array SSL_COLUMNS = [
        'ssl_status',
        'ssl_issuer',
        'ssl_valid_from',
        'ssl_expires_at',
        'ssl_error_message',
        'ssl_last_checked_at',
        'ssl_notified_threshold',
    ];

    /**
     * Create a new service instance.
     */
    public function __construct(
        private DomainExpirationService $domains,
        private MonitorStatusService $status,
    ) {}

    /**
     * Save a new or edited monitor. What is known about the old address is forgotten and looked up
     * again, and an open downtime ends when the monitor is paused or points somewhere else.
     *
     * @param  array<string, mixed>  $attributes
     */
    public function save(Monitor $monitor, array $attributes): Monitor
    {
        $monitor->fill($attributes);

        $isMoved = $monitor->isDirty(['url', 'type']);
        $isResumed = $monitor->is_active && $monitor->isDirty('is_active');
        $needsLookup = $isMoved || $monitor->isDirty('domain_manual_expires_at');

        $this->forgetOldAddress($monitor, $isMoved);
        $this->applyManualDate($monitor);
        $monitor->save();

        if ($isMoved || ! $monitor->is_active) {
            $this->status->closeDowntime($monitor);
        }

        if ($needsLookup) {
            RefreshMonitorDetailsJob::dispatch($monitor->id);
        }

        if ($monitor->is_active && ($isMoved || $isResumed)) {
            CheckMonitorJob::dispatch($monitor->id);
        }

        return $monitor;
    }

    /**
     * Clear what was looked up for the previous address.
     */
    private function forgetOldAddress(Monitor $monitor, bool $isMoved): void
    {
        if (! $monitor->exists || ! $isMoved) {
            return;
        }

        $monitor->fill(array_fill_keys(self::SSL_COLUMNS, null));

        $domain = $monitor->type === 'website' ? $this->domains->registrableDomain($monitor->url) : null;

        if ($domain === null || $domain !== $monitor->domain_name) {
            $monitor->fill(array_fill_keys(self::DOMAIN_COLUMNS, null));
        }
    }

    /**
     * Show a date entered by hand right away, unless the registry has already given one.
     */
    private function applyManualDate(Monitor $monitor): void
    {
        if ($monitor->domain_expires_at !== null && $monitor->domain_source !== 'manual') {
            return;
        }

        $monitor->fill([
            'domain_expires_at' => $monitor->domain_manual_expires_at?->toDateString(),
            'domain_source' => $monitor->domain_manual_expires_at === null ? null : 'manual',
        ]);

        if ($monitor->isDirty('domain_expires_at')) {
            $monitor->domain_notified_threshold = null;
        }
    }
}
