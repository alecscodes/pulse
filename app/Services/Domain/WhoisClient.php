<?php

namespace App\Services\Domain;

use Illuminate\Support\Facades\Cache;
use Throwable;

/**
 * WHOIS (port 43) lookups for the registries that have no RDAP server, such as .ro and .it.
 */
class WhoisClient
{
    private const string IANA_SERVER = 'whois.iana.org';

    private const int SERVER_TTL_DAYS = 7;

    private const int TIMEOUT = 10;

    private const int MAX_RESPONSE_BYTES = 262144;

    /**
     * Registries whose server expects more than the bare domain name.
     */
    private const array QUERY_FORMATS = [
        'com' => 'domain %s',
        'net' => 'domain %s',
        'jp' => '%s/e',
        'de' => '-T dn,ace %s',
        'dk' => '--show-handles %s',
    ];

    /**
     * Create a new client instance.
     */
    public function __construct(
        private WhoisParser $parser
    ) {}

    /**
     * Look up a domain at its registry.
     */
    public function lookup(string $domain): DomainLookupResult
    {
        $tld = substr((string) strrchr($domain, '.'), 1);

        try {
            $server = $this->serverFor($tld);

            if ($server === null) {
                return DomainLookupResult::failed('The registry has no public WHOIS server', 'whois');
            }

            $response = $this->query($server, sprintf(self::QUERY_FORMATS[$tld] ?? '%s', $domain));
        } catch (Throwable $e) {
            return DomainLookupResult::failed($e->getMessage(), 'whois', $server ?? self::IANA_SERVER);
        }

        return $this->parser->parse($response, $domain, $server);
    }

    /**
     * The registry's WHOIS server, as published by IANA.
     */
    private function serverFor(string $tld): ?string
    {
        $key = "whois_server_{$tld}";
        $cached = Cache::get($key);

        if (is_string($cached)) {
            return $cached === '' ? null : $cached;
        }

        $answer = $this->query(self::IANA_SERVER, $tld);
        $server = preg_match('/^whois:[ \t]*(\S+)/mi', $answer, $matches) ? strtolower($matches[1]) : '';

        Cache::put($key, $server, now()->addDays(self::SERVER_TTL_DAYS));

        return $server === '' ? null : $server;
    }

    /**
     * Send a query to a WHOIS server.
     *
     * @throws WhoisException
     */
    protected function query(string $server, string $query): string
    {
        $socket = @stream_socket_client("tcp://{$server}:43", $errorCode, $errorMessage, self::TIMEOUT);

        if ($socket === false) {
            throw new WhoisException("Could not connect to the WHOIS server {$server}".($errorMessage ? ": {$errorMessage}" : ''));
        }

        try {
            stream_set_timeout($socket, self::TIMEOUT);
            fwrite($socket, "{$query}\r\n");
            $response = stream_get_contents($socket, self::MAX_RESPONSE_BYTES);
            $timedOut = stream_get_meta_data($socket)['timed_out'];
        } finally {
            fclose($socket);
        }

        if ($response === false || trim($response) === '') {
            throw new WhoisException($timedOut ? "The WHOIS server {$server} timed out" : "The WHOIS server {$server} sent an empty answer");
        }

        return mb_check_encoding($response, 'UTF-8') ? $response : mb_convert_encoding($response, 'UTF-8', 'ISO-8859-1');
    }
}
