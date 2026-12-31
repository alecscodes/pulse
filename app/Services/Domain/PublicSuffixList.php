<?php

namespace App\Services\Domain;

/**
 * Finds the domain that was actually bought from a registry (example.co.uk for shop.example.co.uk)
 * using the ICANN section of https://publicsuffix.org.
 */
class PublicSuffixList
{
    /** @var array<string, true>|null */
    private ?array $rules = null;

    /**
     * The registrable domain in ASCII (punycode) form, or null when the host has none:
     * IP addresses, localhost, internal names and bare suffixes.
     */
    public function registrableDomain(string $host): ?string
    {
        $host = strtolower(rtrim(trim($host, " \t\n\r[]"), '.'));

        if ($host === '' || filter_var($host, FILTER_VALIDATE_IP) !== false) {
            return null;
        }

        $ascii = idn_to_ascii($host, IDNA_NONTRANSITIONAL_TO_ASCII, INTL_IDNA_VARIANT_UTS46);

        if ($ascii === false) {
            return null;
        }

        $labels = explode('.', $ascii);
        $suffixLength = $this->suffixLength($labels);

        if ($suffixLength === null || count($labels) <= $suffixLength) {
            return null;
        }

        return implode('.', array_slice($labels, -($suffixLength + 1)));
    }

    /**
     * How many labels the longest matching public suffix has, null when the TLD does not exist.
     *
     * @param  list<string>  $labels
     */
    private function suffixLength(array $labels): ?int
    {
        $rules = $this->rules();
        $count = count($labels);

        for ($i = 0; $i < $count; $i++) {
            $candidate = implode('.', array_slice($labels, $i));

            if (isset($rules["!{$candidate}"])) {
                return $count - $i - 1;
            }

            $wildcard = '*.'.implode('.', array_slice($labels, $i + 1));

            if (isset($rules[$candidate]) || isset($rules[$wildcard])) {
                return $count - $i;
            }
        }

        return null;
    }

    /**
     * Get the rules of the list.
     *
     * @return array<string, true>
     */
    private function rules(): array
    {
        if ($this->rules !== null) {
            return $this->rules;
        }

        $rules = [];

        foreach (file(resource_path('data/public_suffix_list.dat'), FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES) ?: [] as $rule) {
            if (str_starts_with($rule, '//')) {
                continue;
            }

            $rules[$this->toAscii($rule)] = true;
        }

        return $this->rules = $rules;
    }

    /**
     * Get the ASCII form of a rule.
     */
    private function toAscii(string $rule): string
    {
        if (mb_check_encoding($rule, 'ASCII')) {
            return $rule;
        }

        return idn_to_ascii($rule, IDNA_NONTRANSITIONAL_TO_ASCII, INTL_IDNA_VARIANT_UTS46) ?: $rule;
    }
}
