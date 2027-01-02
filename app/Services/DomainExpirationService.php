<?php

namespace App\Services;

use App\Enums\DomainStatus;
use App\Models\Monitor;
use App\Models\Setting;
use App\Services\Domain\DomainLookupResult;
use App\Services\Domain\PublicSuffixList;
use App\Services\Domain\RdapClient;
use App\Services\Domain\WhoisClient;
use Carbon\CarbonInterface;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Log;

class DomainExpirationService
{
    /**
     * Create a new service instance.
     */
    public function __construct(
        private PublicSuffixList $suffixes,
        private RdapClient $rdap,
        private WhoisClient $whois,
    ) {}

    /**
     * Calendar days from today (in the configured timezone) until the given date, negative once it has passed.
     */
    public static function daysUntil(CarbonInterface $date): int
    {
        $today = Carbon::parse(today(Setting::timezone())->toDateString());

        return (int) $today->diffInDays(Carbon::parse($date->toDateString()), false);
    }

    /**
     * The domain registered at a registry for this URL or host, null when there is none.
     */
    public function registrableDomain(string $url): ?string
    {
        $host = parse_url($url, PHP_URL_HOST) ?: (str_contains($url, '/') ? null : $url);

        return $host === null ? null : $this->suffixes->registrableDomain($host);
    }

    /**
     * Ask the registry when the domain expires: RDAP first, WHOIS when RDAP gives no date.
     */
    public function lookup(string $domain): DomainLookupResult
    {
        $rdap = $this->rdap->lookup($domain);

        if ($rdap->isConclusive() && $rdap->status !== DomainStatus::NotPublished) {
            return $rdap;
        }

        $whois = $this->whois->lookup($domain);

        if ($rdap->status === DomainStatus::NotPublished) {
            return $whois->expiresAt === null ? $rdap : $whois;
        }

        if ($whois->isConclusive() || $rdap->server === null) {
            return $whois;
        }

        return DomainLookupResult::failed("{$rdap->error}. {$whois->error}", $whois->source, $whois->server);
    }

    /**
     * Look up the monitor's domain and store what was learned.
     *
     * @param  DomainLookupResult|null  $result  an answer already fetched for the same domain
     */
    public function refresh(Monitor $monitor, ?DomainLookupResult $result = null): DomainLookupResult
    {
        $domain = $monitor->type === 'website' ? $this->registrableDomain($monitor->url) : null;

        $result = $domain === null
            ? new DomainLookupResult(DomainStatus::NotApplicable)
            : $result ?? $this->lookup($domain);

        $this->store($monitor, $domain, $result);

        if ($result->status === DomainStatus::Failed) {
            Log::channel('database')->warning('Domain expiration check failed', [
                'category' => 'domain',
                'monitor_id' => $monitor->id,
                'monitor_name' => $monitor->name,
                'domain' => $domain,
                'server' => $result->server,
                'error' => $result->error,
            ]);
        }

        return $result;
    }

    /**
     * A failed lookup never erases a date the registry gave earlier for the same domain, and a
     * date entered by hand is only used while the registry has not given one.
     */
    private function store(Monitor $monitor, ?string $domain, DomainLookupResult $result): void
    {
        $sameDomain = $monitor->domain_name === null || $monitor->domain_name === $domain;
        $knownFromRegistry = $sameDomain && $monitor->domain_source !== 'manual' ? $monitor->domain_expires_at : null;

        $registryDate = $result->expiresAt ?? match ($result->status) {
            DomainStatus::NotApplicable, DomainStatus::NotPublished => null,
            default => $knownFromRegistry,
        };

        $manualDate = $result->status === DomainStatus::NotApplicable ? null : $monitor->domain_manual_expires_at;
        $expiresAt = $registryDate ?? $manualDate;

        $monitor->fill([
            'domain_name' => $domain,
            'domain_status' => $result->status,
            'domain_source' => match (true) {
                $result->expiresAt !== null => $result->source,
                $registryDate !== null => $monitor->domain_source,
                $manualDate !== null => 'manual',
                default => null,
            },
            'domain_expires_at' => $expiresAt?->toDateString(),
            'domain_error_message' => $result->error,
            'domain_last_checked_at' => now(),
        ]);

        if ($monitor->isDirty('domain_expires_at') || ! $sameDomain) {
            $monitor->domain_notified_threshold = null;
        }

        $monitor->save();
    }
}
