<?php

namespace App\Services\Domain;

use App\Enums\DomainStatus;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Arr;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Sleep;
use Throwable;

/**
 * Asks the registry itself over RDAP, the JSON successor of WHOIS (RFC 9083).
 */
class RdapClient
{
    private const string BOOTSTRAP_URL = 'https://data.iana.org/rdap/dns.json';

    private const string BOOTSTRAP_CACHE_KEY = 'rdap_servers';

    private const int BOOTSTRAP_TTL_DAYS = 7;

    private const int TIMEOUT = 10;

    private const int MAX_RETRY_AFTER = 10;

    private const string IDENTITY_DIGITAL = 'https://rdap.identitydigital.services/rdap/';

    /**
     * Registries that run RDAP but are missing from the IANA bootstrap file.
     */
    private const array UNLISTED_SERVERS = [
        'ac' => self::IDENTITY_DIGITAL,
        'ag' => self::IDENTITY_DIGITAL,
        'bz' => self::IDENTITY_DIGITAL,
        'gi' => self::IDENTITY_DIGITAL,
        'io' => self::IDENTITY_DIGITAL,
        'lc' => self::IDENTITY_DIGITAL,
        'me' => self::IDENTITY_DIGITAL,
        'mn' => self::IDENTITY_DIGITAL,
        'pr' => self::IDENTITY_DIGITAL,
        'sc' => self::IDENTITY_DIGITAL,
        'sh' => self::IDENTITY_DIGITAL,
        'vc' => self::IDENTITY_DIGITAL,
        'us' => 'https://rdap.nic.us/',
        'de' => 'https://rdap.denic.de/',
        'ch' => 'https://rdap.nic.ch/',
        'li' => 'https://rdap.nic.li/',
    ];

    /**
     * Look up a domain at its registry.
     */
    public function lookup(string $domain): DomainLookupResult
    {
        $server = $this->serverFor($domain);

        if ($server === null) {
            return DomainLookupResult::failed('The registry has no RDAP server', 'rdap');
        }

        try {
            $response = $this->request($server, $domain);
        } catch (ConnectionException) {
            return DomainLookupResult::failed('Could not connect to the RDAP server', 'rdap', $server);
        }

        if ($response->notFound()) {
            return new DomainLookupResult(DomainStatus::NotRegistered, source: 'rdap', server: $server);
        }

        if (! $response->successful() || ! is_array($response->json())) {
            return DomainLookupResult::failed("The RDAP server answered with HTTP {$response->status()}", 'rdap', $server);
        }

        return $this->parse($response->json(), $server);
    }

    /**
     * Ask the server about the domain.
     */
    private function request(string $server, string $domain): Response
    {
        $send = fn () => Http::accept('application/rdap+json')
            ->connectTimeout(5)
            ->timeout(self::TIMEOUT)
            ->get("{$server}domain/{$domain}");

        $response = $send();
        $retryAfter = (int) $response->header('Retry-After');

        if ($response->tooManyRequests() && $retryAfter > 0 && $retryAfter <= self::MAX_RETRY_AFTER) {
            Sleep::for($retryAfter)->seconds();

            return $send();
        }

        return $response;
    }

    /**
     * Read the status and the dates out of an RDAP response.
     *
     * @param  array<string, mixed>  $data
     */
    private function parse(array $data, string $server): DomainLookupResult
    {
        $event = Arr::first(
            is_array($data['events'] ?? null) ? $data['events'] : [],
            fn ($event) => is_array($event) && strtolower((string) ($event['eventAction'] ?? '')) === 'expiration',
        );

        $expiresAt = null;

        if (is_string($event['eventDate'] ?? null)) {
            try {
                $expiresAt = Carbon::parse($event['eventDate'])->utc();
            } catch (Throwable) {
                return DomainLookupResult::failed('The RDAP server sent an invalid expiration date', 'rdap', $server);
            }
        }

        $states = array_map(
            fn ($state) => str_replace(' ', '', strtolower((string) $state)),
            is_array($data['status'] ?? null) ? array_filter($data['status'], is_string(...)) : [],
        );

        return new DomainLookupResult(
            status: match (true) {
                self::isLapsed($states) => DomainStatus::Expired,
                $expiresAt !== null => DomainStatus::Registered,
                default => DomainStatus::NotPublished,
            },
            expiresAt: self::renewedDate($expiresAt, $states),
            source: 'rdap',
            server: $server,
        );
    }

    /**
     * Registries push the date one year ahead while an unpaid domain waits to be deleted,
     * so its status codes, not its date, tell that it has really expired.
     *
     * @param  array<int, string>  $states  lower case EPP status codes without spaces
     */
    public static function isLapsed(array $states): bool
    {
        return in_array('redemptionperiod', $states, true)
            || in_array('pendingdelete', $states, true)
            || (in_array('autorenewperiod', $states, true) && in_array('clienthold', $states, true));
    }

    /**
     * Some registries, such as .it, renew a domain on its expiration date but keep showing the old date for the
     * next 15 days. Until then only the status tells that the domain is good for another year.
     *
     * @param  array<int, string>  $states  lower case EPP status codes without spaces
     */
    public static function renewedDate(?Carbon $expiresAt, array $states): ?Carbon
    {
        return $expiresAt?->isPast() && in_array('autorenewperiod', $states, true)
            ? $expiresAt->copy()->addYearNoOverflow()
            : $expiresAt;
    }

    /**
     * Find the RDAP server of the domain's TLD.
     */
    private function serverFor(string $domain): ?string
    {
        $tld = substr((string) strrchr($domain, '.'), 1);
        $server = $this->servers()[$tld] ?? self::UNLISTED_SERVERS[$tld] ?? null;

        return $server === null ? null : rtrim($server, '/').'/';
    }

    /**
     * RDAP server per TLD: the live IANA list, or the bundled copy when IANA is unreachable.
     *
     * @return array<string, string>
     */
    private function servers(): array
    {
        $cached = Cache::get(self::BOOTSTRAP_CACHE_KEY);

        if (is_array($cached)) {
            return $cached;
        }

        $servers = $this->downloadServers();
        $isLive = $servers !== [];

        if (! $isLive) {
            $servers = json_decode((string) file_get_contents(resource_path('data/rdap_servers.json')), true) ?: [];
        }

        Cache::put(self::BOOTSTRAP_CACHE_KEY, $servers, $isLive ? now()->addDays(self::BOOTSTRAP_TTL_DAYS) : now()->addHour());

        return $servers;
    }

    /**
     * Download the RDAP server of every TLD.
     *
     * @return array<string, string>
     */
    private function downloadServers(): array
    {
        try {
            $services = Http::connectTimeout(5)->timeout(self::TIMEOUT)->get(self::BOOTSTRAP_URL)->json('services');
        } catch (ConnectionException) {
            return [];
        }

        $servers = [];

        foreach (is_array($services) ? $services : [] as $service) {
            $url = Arr::first((array) ($service[1] ?? []), fn ($url) => is_string($url) && str_starts_with($url, 'https://'));

            foreach ($url === null ? [] : (array) ($service[0] ?? []) as $tld) {
                $servers[strtolower((string) $tld)] = $url;
            }
        }

        return $servers;
    }
}
