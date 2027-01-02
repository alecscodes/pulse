<?php

namespace App\Services;

use App\Enums\DomainStatus;
use App\Enums\SslStatus;
use App\Models\Monitor;
use App\Models\Setting;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;

/**
 * One morning message with every domain and certificate that needs attention.
 *
 * An item is mentioned once when it gets 30, 14, 7, 3, 1 and 0 days away from expiring, then daily once
 * it has expired. The threshold already mentioned is stored on the monitor, so a missed morning
 * is caught up with instead of skipped.
 */
class ExpiryDigestService
{
    public const int DEFAULT_HOUR = 9;

    /**
     * Nothing is sent from this hour on: a missed digest waits for the next morning.
     */
    private const int QUIET_FROM_HOUR = 21;

    private const array THRESHOLDS = [0, 1, 3, 7, 14, 30];

    /**
     * Threshold stored for items that have expired.
     */
    private const int EXPIRED = -1;

    private const int MAX_LINES = 25;

    /**
     * Create a new service instance.
     */
    public function __construct(
        private DomainExpirationService $domains,
        private SslCheckService $certificates,
        private TelegramNotificationService $telegram,
    ) {}

    /**
     * Get the hour at which the summary is sent.
     */
    public static function hour(): int
    {
        return (int) (Setting::get('digest_hour') ?? self::DEFAULT_HOUR);
    }

    /**
     * Whether today's digest should go out now.
     */
    public function isDue(): bool
    {
        $now = now(Setting::timezone());

        return $this->telegram->isConfigured()
            && $now->hour >= self::hour()
            && $now->hour < self::QUIET_FROM_HOUR
            && Setting::get('digest_last_sent_on') !== $now->toDateString();
    }

    /**
     * Send the digest. Returns how many items it mentioned, or null when it could not be delivered.
     */
    public function send(): ?int
    {
        if (! $this->telegram->isConfigured()) {
            return null;
        }

        $domains = $this->dueDomains();
        $certificates = $this->dueCertificates();
        $count = $domains->count() + $certificates->count();

        if ($count > 0 && ! $this->telegram->sendNotification($this->compose($domains, $certificates))) {
            return null;
        }

        $domains->flatten(1)->each(fn (Monitor $monitor) => $monitor->update(['domain_notified_threshold' => $this->domainThreshold($monitor)]));
        $certificates->flatten(1)->each(fn (Monitor $monitor) => $monitor->update(['ssl_notified_threshold' => $this->sslThreshold($monitor)]));

        Setting::set('digest_last_sent_on', now(Setting::timezone())->toDateString());

        return $count;
    }

    /**
     * Monitors to mention, grouped by domain. The registry is asked again right before, so a domain
     * renewed since the last check is not reported.
     *
     * @return Collection<array-key, Collection<int, Monitor>>
     */
    private function dueDomains(): Collection
    {
        $isDue = fn (Monitor $monitor) => $this->needsMention($this->domainThreshold($monitor), $monitor->domain_notified_threshold);

        return Monitor::active()
            ->where('type', 'website')
            ->where(fn ($query) => $query
                ->where('domain_expires_at', '<=', today()->addDays(max(self::THRESHOLDS) + 1))
                ->orWhere('domain_status', DomainStatus::Expired))
            ->orderBy('domain_expires_at')
            ->get()
            ->toBase()
            ->filter($isDue)
            ->groupBy(fn (Monitor $monitor) => $monitor->domain_name ?? $monitor->url)
            ->each(function (Collection $monitors) {
                $result = null;

                foreach ($monitors as $monitor) {
                    $result = $this->domains->refresh($monitor, $result);
                }
            })
            ->map(fn (Collection $monitors) => $monitors->filter($isDue))
            ->reject(fn (Collection $monitors) => $monitors->isEmpty());
    }

    /**
     * Monitors whose certificate to mention, grouped by host. The certificate is read again right before.
     *
     * @return Collection<array-key, Collection<int, Monitor>>
     */
    private function dueCertificates(): Collection
    {
        $isDue = fn (Monitor $monitor) => $this->needsMention($this->sslThreshold($monitor), $monitor->ssl_notified_threshold);

        return Monitor::active()
            ->where(fn ($query) => $query
                ->where('ssl_expires_at', '<=', now()->addDays(max(self::THRESHOLDS) + 1))
                ->orWhere('ssl_status', SslStatus::Invalid))
            ->orderBy('ssl_expires_at')
            ->get()
            ->toBase()
            ->filter($isDue)
            ->each(fn (Monitor $monitor) => $this->certificates->refresh($monitor))
            ->filter($isDue)
            ->groupBy(fn (Monitor $monitor) => (string) parse_url($monitor->url, PHP_URL_HOST));
    }

    /**
     * Determine if a threshold was reached since the last mention.
     */
    private function needsMention(?int $threshold, ?int $mentioned): bool
    {
        return $threshold !== null
            && ($threshold === self::EXPIRED || $mentioned === null || $threshold < $mentioned);
    }

    /**
     * Get the threshold the domain has reached.
     */
    private function domainThreshold(Monitor $monitor): ?int
    {
        return $monitor->domain_status === DomainStatus::Expired
            ? self::EXPIRED
            : $this->threshold($monitor->domain_days_until_expiration);
    }

    /**
     * Get the threshold the certificate has reached.
     */
    private function sslThreshold(Monitor $monitor): ?int
    {
        if (in_array($monitor->ssl_status, [SslStatus::Expired, SslStatus::Invalid], true)) {
            return self::EXPIRED;
        }

        $threshold = $this->threshold($monitor->ssl_days_until_expiration);
        $lifetime = $monitor->ssl_valid_from && $monitor->ssl_expires_at
            ? $monitor->ssl_valid_from->diffInDays($monitor->ssl_expires_at)
            : null;

        // Certificates that renew themselves do so in the last third of their life, which is not news yet.
        return $threshold !== null && $threshold > 1 && $lifetime !== null && $threshold >= $lifetime / 3 - 1
            ? null
            : $threshold;
    }

    /**
     * The smallest threshold that has been reached, null while the date is far away.
     */
    private function threshold(?int $days): ?int
    {
        if ($days === null) {
            return null;
        }

        if ($days < 0) {
            return self::EXPIRED;
        }

        foreach (self::THRESHOLDS as $threshold) {
            if ($days <= $threshold) {
                return $threshold;
            }
        }

        return null;
    }

    /**
     * Write the summary.
     *
     * @param  Collection<array-key, Collection<int, Monitor>>  $domains
     * @param  Collection<array-key, Collection<int, Monitor>>  $certificates
     */
    private function compose(Collection $domains, Collection $certificates): string
    {
        $sections = ['☀️ <b>Pulse daily summary</b>'];

        if ($domains->isNotEmpty()) {
            $sections[] = $this->section('🌐 <b>Domains</b>', $domains->map(function (Collection $monitors, string $domain) {
                $monitor = $monitors->first();

                return $monitor->domain_status === DomainStatus::Expired
                    ? $this->line($domain, 'has expired at the registry, renew it now', null)
                    : $this->line($domain, $this->remaining($monitor->domain_days_until_expiration), $monitor->domain_expires_at);
            }));
        }

        if ($certificates->isNotEmpty()) {
            $sections[] = $this->section('🔒 <b>SSL certificates</b>', $certificates->map(function (Collection $monitors, string $host) {
                $monitor = $monitors->first();

                return $monitor->ssl_status === SslStatus::Invalid
                    ? $this->line($host, 'is invalid: '.lcfirst((string) $monitor->ssl_error_message), null)
                    : $this->line($host, $this->remaining($monitor->ssl_days_until_expiration), $monitor->ssl_expires_at);
            }));
        }

        return implode("\n\n", $sections);
    }

    /**
     * Write one section of the summary.
     *
     * @param  Collection<string, string>  $lines
     */
    private function section(string $title, Collection $lines): string
    {
        $hidden = $lines->count() - self::MAX_LINES;

        return $title."\n".$lines->take(self::MAX_LINES)->implode("\n").($hidden > 0 ? "\n…and {$hidden} more" : '');
    }

    /**
     * Format one line of the summary.
     */
    private function line(string $name, string $text, ?Carbon $date): string
    {
        return '• <b>'.e($name).'</b> '.e($text).($date ? " ({$date->toDateString()})" : '');
    }

    /**
     * Describe the time that is left.
     */
    private function remaining(?int $days): string
    {
        return match (true) {
            $days === null => 'expires soon',
            $days < -1 => 'expired '.abs($days).' days ago',
            $days === -1 => 'expired yesterday',
            $days === 0 => 'expires today',
            $days === 1 => 'expires tomorrow',
            default => "expires in {$days} days",
        };
    }
}
