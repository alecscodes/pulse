<?php

namespace App\Console\Commands;

use App\Enums\DomainStatus;
use App\Models\Monitor;
use App\Services\DomainExpirationService;
use Illuminate\Console\Command;
use Throwable;

class CheckDomainCommand extends Command
{
    protected $signature = 'domain:check';

    protected $description = 'Refresh the domain expiration date of all active monitors';

    /**
     * Execute the console command.
     */
    public function handle(DomainExpirationService $domains): int
    {
        // Monitors of the same domain share one lookup.
        $groups = Monitor::active()
            ->where('type', 'website')
            ->get()
            ->groupBy(fn (Monitor $monitor) => $domains->registrableDomain($monitor->url) ?? '');

        if ($groups->isEmpty()) {
            $this->info('No active website monitors found.');

            return self::SUCCESS;
        }

        $rows = [];

        foreach ($groups as $domain => $monitors) {
            $result = null;

            foreach ($monitors as $monitor) {
                try {
                    $result = $domains->refresh($monitor, $result);
                } catch (Throwable $e) {
                    report($e);
                }
            }

            if ($domain !== '') {
                $rows[] = [
                    $domain,
                    $result->status->value ?? DomainStatus::Failed->value,
                    $monitors->first()->domain_expires_at?->toDateString() ?? '-',
                    $result->error ?? '',
                ];
            }
        }

        $this->table(['Domain', 'Status', 'Expires', 'Error'], $rows);

        return self::SUCCESS;
    }
}
