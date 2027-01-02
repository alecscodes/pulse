<?php

namespace App\Services\Domain;

use App\Enums\DomainStatus;
use Illuminate\Support\Carbon;

/**
 * Reads the free-form text that WHOIS servers send. Every registry has its own labels and date formats.
 */
class WhoisParser
{
    /**
     * Labels that introduce the expiration date, matched at the start of a line.
     */
    private const string EXPIRY_LINE = '/^[\s*\[]*(?<label>
        (?:(?:registry|registrar(?:\s+registration)?|registration|domain|record)\s+)?
        (?:
            expir(?:y|ation|es|ed|e)?(?:[\s_-]*(?:date|time|on|at))?
            | exp[\s_-]*date
            | paid[\s_-]*till
            | renewal(?:[\s_-]*date)?
            | valid(?:ity|[\s_-]*(?:until|till|thru|to|date))
        )
    )(?:\s*\([^)]*\))?[\]\s.:]+(?<value>\S.*)$/xi';

    private const array MONTHS = [
        'jan' => 1, 'feb' => 2, 'mar' => 3, 'apr' => 4, 'may' => 5, 'jun' => 6,
        'jul' => 7, 'aug' => 8, 'sep' => 9, 'oct' => 10, 'nov' => 11, 'dec' => 12,
    ];

    /**
     * Japanese registrars' domains (.co.jp): "[State]  Connected (2027/03/31)".
     */
    private const string EXPIRY_IN_STATE = '/^[\s\[a-z.]*state\]\s*[^(]*\((?<value>\d{4}\/\d{2}\/\d{2})\)/i';

    private const string FREE = '/^\s*(?:domain\s+)?status:\s*(?:free|available)\b/mi';

    private const string NOT_REGISTERED = '/\b(?:no match|not found|no entries found|no data found|no object found|nothing found|no such domain|not registered|not have an entry|is free|is available|available for registration|does not exist|no information available)\b/i';

    private const string REFUSED = '/\b(?:limit exceeded|exceeded (?:the|your|allowed)|too many (?:requests|queries|connections)|quota|rate limit|try again later|access denied|blacklisted|not authori[sz]ed)\b/i';

    /**
     * Read the status and the dates out of a WHOIS response.
     */
    public function parse(string $response, string $domain, string $server): DomainLookupResult
    {
        $lines = preg_split('/\R/', $response) ?: [];
        $records = array_filter($lines, fn (string $line) => preg_match('/^\s*[%#]/', $line) !== 1);

        $states = $this->states($records);
        $expiresAt = RdapClient::renewedDate($this->expirationDate($records), $states);

        $status = match (true) {
            RdapClient::isLapsed($states) => DomainStatus::Expired,
            $expiresAt !== null => DomainStatus::Registered,
            (bool) preg_match(self::FREE, $response) => DomainStatus::NotRegistered,
            $this->describes($domain, $records) => DomainStatus::NotPublished,
            (bool) preg_match(self::REFUSED, $response) => DomainStatus::Failed,
            (bool) preg_match(self::NOT_REGISTERED, $response) => DomainStatus::NotRegistered,
            default => null,
        };

        return match ($status) {
            null => DomainLookupResult::failed('The WHOIS answer could not be understood', 'whois', $server),
            DomainStatus::Failed => DomainLookupResult::failed('The WHOIS server refused the query (rate limit)', 'whois', $server),
            default => new DomainLookupResult($status, $expiresAt, 'whois', $server),
        };
    }

    /**
     * Find the expiration date.
     *
     * @param  array<int, string>  $lines
     */
    private function expirationDate(array $lines): ?Carbon
    {
        $registrarDate = null;

        foreach ($lines as $line) {
            if (! preg_match(self::EXPIRY_LINE, $line, $matches) && ! preg_match(self::EXPIRY_IN_STATE, $line, $matches)) {
                continue;
            }

            $date = $this->parseDate($matches['value']);

            if ($date === null) {
                continue;
            }

            if (! str_starts_with(strtolower($matches['label'] ?? ''), 'registrar')) {
                return $date;
            }

            $registrarDate ??= $date;
        }

        return $registrarDate;
    }

    /**
     * Parse the date at the start of the value. Numeric dates that could be read both ways are
     * day first: no registry publishes month first.
     */
    public function parseDate(string $value): ?Carbon
    {
        $value = trim($value);

        [$year, $month, $day] = match (true) {
            // 2027-02-14, 2027/02/14, 2027. 02. 14., 2027-02-14T10:00:00Z
            (bool) preg_match('/^(\d{4})[-.\/]\s?(\d{1,2})[-.\/]\s?(\d{1,2})(?!\d)/', $value, $m) => [(int) $m[1], (int) $m[2], (int) $m[3]],
            // 20270214
            (bool) preg_match('/^(\d{4})(\d{2})(\d{2})(?!\d)/', $value, $m) => [(int) $m[1], (int) $m[2], (int) $m[3]],
            // 14-02-2027, 14.2.2027, 14/02/2027, 02/14/2027
            (bool) preg_match('/^(\d{1,2})[-.\/]\s?(\d{1,2})[-.\/]\s?(\d{4})(?!\d)/', $value, $m) => (int) $m[2] > 12
                ? [(int) $m[3], (int) $m[1], (int) $m[2]]
                : [(int) $m[3], (int) $m[2], (int) $m[1]],
            // 14-Feb-2027, 14 February 2027, 14th Feb 2027
            (bool) preg_match('/^(\d{1,2})(?:st|nd|rd|th)?[-.\/\s]+([a-z]{3})[a-z]*[-.,\/\s]+(\d{4})(?!\d)/i', $value, $m) => [(int) $m[3], $this->month($m[2]), (int) $m[1]],
            // 2027-Feb-14
            (bool) preg_match('/^(\d{4})[-.\/\s]+([a-z]{3})[a-z]*[-.\/\s]+(\d{1,2})(?!\d)/i', $value, $m) => [(int) $m[1], $this->month($m[2]), (int) $m[3]],
            // February 14 2027, Feb 14, 2027, Sun Feb 14 2027, Sun Feb 14 10:00:00 UTC 2027
            (bool) preg_match('/^(?:(?:mon|tue|wed|thu|fri|sat|sun)[a-z]*,?\s+)?([a-z]{3})[a-z]*\.?\s+(\d{1,2})(?:st|nd|rd|th)?,?\s+(?:\d{2}:\d{2}(?::\d{2})?\s+(?:[a-z]{2,5}\s+)?)?(\d{4})(?!\d)/i', $value, $m) => [(int) $m[3], $this->month($m[1]), (int) $m[2]],
            default => [0, 0, 0],
        };

        return checkdate($month, $day, $year) ? Carbon::create($year, $month, $day, 0, 0, 0, 'UTC') : null;
    }

    /**
     * Get the number of a month from its abbreviation.
     */
    private function month(string $abbreviation): int
    {
        return self::MONTHS[strtolower($abbreviation)] ?? 0;
    }

    /**
     * Get the states the response lists for the domain.
     *
     * @param  array<int, string>  $lines
     * @return array<int, string>
     */
    private function states(array $lines): array
    {
        $states = [];

        foreach ($lines as $line) {
            if (preg_match('/^\s*(?:domain\s+)?(?:status|state)[\s.]*:\s*(.+)$/i', $line, $matches)) {
                $state = preg_replace('/https?:\S+/', '', $matches[1]);
                $states[] = explode('/', str_replace([' ', '-', '_', "\t"], '', strtolower((string) $state)));
            }
        }

        return array_merge(...$states);
    }

    /**
     * Determine if the response describes the domain.
     *
     * @param  array<int, string>  $lines
     */
    private function describes(string $domain, array $lines): bool
    {
        foreach ($lines as $line) {
            if (preg_match('/^\s*(?:[a-z]\.\s*)?\[?(?:domain|domain[\s_-]*name|nom de domaine|dominio)\]?\s*\.*:?\s*'.preg_quote($domain, '/').'\.?\s*$/i', $line)) {
                return true;
            }
        }

        return false;
    }
}
