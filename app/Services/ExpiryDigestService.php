<?php

namespace App\Services;

use App\Enums\DomainStatus;
use App\Enums\SslStatus;
use App\Models\Monitor;
use App\Models\Setting;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;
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
     * Telegram refuses messages over 4096 characters. This leaves room for the titles.
     */
    private const int MAX_LENGTH = 3800;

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
        $room = intdiv(self::MAX_LENGTH, $domains->isEmpty() || $certificates->isEmpty() ? 1 : 2);

        $domainLines = $this->fitting($domains->map(fn (Collection $monitors, string $domain) => $this->domainLine($domain, $monitors->first())), $room);
        $certificateLines = $this->fitting($certificates->map(fn (Collection $monitors, string $host) => $this->certificateLine($host, $monitors->first())), $room);

        $message = collect(['☀️ <b>Pulse daily summary</b>'])
            ->when($domains->isNotEmpty(), fn (Collection $sections) => $sections->push($this->section('🌐 <b>Domains</b>', $domainLines, $domains->count())))
            ->when($certificates->isNotEmpty(), fn (Collection $sections) => $sections->push($this->section('🔒 <b>SSL certificates</b>', $certificateLines, $certificates->count())))
            ->implode("\n\n");

        if ($count > 0 && ! $this->telegram->sendNotification($message)) {
            return null;
        }

        // What did not fit is mentioned the next morning.
        $domains->intersectByKeys($domainLines)->flatten(1)
            ->each(fn (Monitor $monitor) => $monitor->update(['domain_notified_threshold' => $this->domainThreshold($monitor)]));
        $certificates->intersectByKeys($certificateLines)->flatten(1)
            ->each(fn (Monitor $monitor) => $monitor->update(['ssl_notified_threshold' => $this->sslThreshold($monitor)]));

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
            ->orderByDesc($this->ownerIsAdmin())
            ->orderBy('domain_expires_at')
            ->get()
            ->toBase()
            ->filter($isDue)
            ->groupBy(fn (Monitor $monitor) => $this->domains->registrableDomain($monitor->url) ?? $monitor->url)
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
            ->orderByDesc($this->ownerIsAdmin())
            ->orderBy('ssl_expires_at')
            ->get()
            ->toBase()
            ->filter($isDue)
            ->each(fn (Monitor $monitor) => $this->certificates->refresh($monitor))
            ->filter($isDue)
            ->groupBy(fn (Monitor $monitor) => (string) parse_url($monitor->url, PHP_URL_HOST));
    }

    /**
     * Whether the monitor belongs to an administrator. Theirs come first, so others cannot push them out of the message.
     *
     * @return Builder<User>
     */
    private function ownerIsAdmin(): Builder
    {
        return User::select('is_admin')->whereColumn('users.id', 'monitors.user_id');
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
     * Describe a domain that needs attention.
     */
    private function domainLine(string $domain, Monitor $monitor): string
    {
        return $monitor->domain_status === DomainStatus::Expired
            ? $this->line($domain, 'has expired at the registry, renew it now', null)
            : $this->line($domain, $this->remaining($monitor->domain_days_until_expiration), $monitor->domain_expires_at);
    }

    /**
     * Describe a certificate that needs attention.
     */
    private function certificateLine(string $host, Monitor $monitor): string
    {
        return $monitor->ssl_status === SslStatus::Invalid
            ? $this->line($host, 'is invalid: '.lcfirst((string) $monitor->ssl_error_message), null)
            : $this->line($host, $this->remaining($monitor->ssl_days_until_expiration), $monitor->ssl_expires_at);
    }

    /**
     * Keep the first lines, as many as there is room for.
     *
     * @param  Collection<array-key, string>  $lines
     * @return Collection<array-key, string>
     */
    private function fitting(Collection $lines, int $room): Collection
    {
        return $lines->take(self::MAX_LINES)->takeWhile(function (string $line) use (&$room) {
            $room -= mb_strlen($line) + 1;

            return $room >= 0;
        });
    }

    /**
     * Write one section of the summary.
     *
     * @param  Collection<array-key, string>  $lines
     */
    private function section(string $title, Collection $lines, int $total): string
    {
        $hidden = $total - $lines->count();

        return $title."\n".$lines->implode("\n").($hidden > 0 ? "\n…and {$hidden} more" : '');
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
