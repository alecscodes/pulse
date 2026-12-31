<?php

namespace App\Models;

use App\Enums\DomainStatus;
use App\Enums\MonitorStatus;
use App\Enums\SslStatus;
use App\Services\DomainExpirationService;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Casts\Attribute;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Support\Carbon;

/**
 * @property int $id
 * @property int $user_id
 * @property string $name
 * @property string $type
 * @property string $url
 * @property string $method
 * @property array|null $headers
 * @property array|null $parameters
 * @property bool $enable_content_validation
 * @property string|null $expected_title
 * @property string|null $expected_content
 * @property bool $is_active
 * @property int $check_interval
 * @property string|null $domain_name
 * @property DomainStatus|null $domain_status
 * @property string|null $domain_source
 * @property Carbon|null $domain_expires_at
 * @property Carbon|null $domain_manual_expires_at
 * @property-read int|null $domain_days_until_expiration
 * @property string|null $domain_error_message
 * @property Carbon|null $domain_last_checked_at
 * @property int|null $domain_notified_threshold
 * @property SslStatus|null $ssl_status
 * @property string|null $ssl_issuer
 * @property Carbon|null $ssl_valid_from
 * @property Carbon|null $ssl_expires_at
 * @property-read int|null $ssl_days_until_expiration
 * @property string|null $ssl_error_message
 * @property Carbon|null $ssl_last_checked_at
 * @property int|null $ssl_notified_threshold
 * @property Carbon $created_at
 * @property Carbon $updated_at
 * @property Collection<int, MonitorCheck> $checks
 * @property Collection<int, MonitorDowntime> $downtimes
 * @property Collection<int, MonitorDailyStat> $dailyStats
 * @property-read MonitorDowntime|null $currentDowntime
 * @property-read MonitorCheck|null $latestCheck
 * @property-read int|null $latest_check_id
 */
class Monitor extends Model
{
    use HasFactory;

    /**
     * The attributes that are mass assignable.
     *
     * @var list<string>
     */
    protected $fillable = [
        'user_id',
        'name',
        'type',
        'url',
        'method',
        'headers',
        'parameters',
        'enable_content_validation',
        'expected_title',
        'expected_content',
        'is_active',
        'check_interval',
        'domain_name',
        'domain_status',
        'domain_source',
        'domain_expires_at',
        'domain_manual_expires_at',
        'domain_error_message',
        'domain_last_checked_at',
        'domain_notified_threshold',
        'ssl_status',
        'ssl_issuer',
        'ssl_valid_from',
        'ssl_expires_at',
        'ssl_error_message',
        'ssl_last_checked_at',
        'ssl_notified_threshold',
    ];

    /**
     * Get the attributes that should be cast.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'headers' => 'array',
            'parameters' => 'array',
            'enable_content_validation' => 'boolean',
            'is_active' => 'boolean',
            'check_interval' => 'integer',
            'domain_status' => DomainStatus::class,
            'domain_expires_at' => 'date',
            'domain_manual_expires_at' => 'date',
            'domain_last_checked_at' => 'datetime',
            'domain_notified_threshold' => 'integer',
            'ssl_status' => SslStatus::class,
            'ssl_valid_from' => 'datetime',
            'ssl_expires_at' => 'datetime',
            'ssl_last_checked_at' => 'datetime',
            'ssl_notified_threshold' => 'integer',
        ];
    }

    /**
     * Days until the domain expires, computed from today so it never goes stale. Negative once expired.
     */
    protected function domainDaysUntilExpiration(): Attribute
    {
        return Attribute::get(fn () => $this->domain_expires_at ? DomainExpirationService::daysUntil($this->domain_expires_at) : null);
    }

    /**
     * Days until the certificate expires, computed from today so it never goes stale. Negative once expired.
     */
    protected function sslDaysUntilExpiration(): Attribute
    {
        return Attribute::get(fn () => $this->ssl_expires_at ? DomainExpirationService::daysUntil($this->ssl_expires_at) : null);
    }

    /**
     * Get the user that owns the monitor.
     *
     * @return BelongsTo<User, $this>
     */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /**
     * Get the checks for the monitor.
     *
     * @return HasMany<MonitorCheck, $this>
     */
    public function checks(): HasMany
    {
        return $this->hasMany(MonitorCheck::class);
    }

    /**
     * Get the downtimes for the monitor.
     *
     * @return HasMany<MonitorDowntime, $this>
     */
    public function downtimes(): HasMany
    {
        return $this->hasMany(MonitorDowntime::class);
    }

    /**
     * Get the per-day totals for the monitor.
     *
     * @return HasMany<MonitorDailyStat, $this>
     */
    public function dailyStats(): HasMany
    {
        return $this->hasMany(MonitorDailyStat::class);
    }

    /**
     * The latest check. Only available on queries that use withLatestCheck().
     *
     * @return BelongsTo<MonitorCheck, $this>
     */
    public function latestCheck(): BelongsTo
    {
        return $this->belongsTo(MonitorCheck::class, 'latest_check_id');
    }

    /**
     * Get the open downtime, null unless the monitor is down.
     *
     * @return HasOne<MonitorDowntime, $this>
     */
    public function currentDowntime(): HasOne
    {
        return $this->hasOne(MonitorDowntime::class)->whereNull('ended_at')->oldest('started_at');
    }

    /**
     * Load the latest check of each monitor without reading its whole history.
     */
    public function scopeWithLatestCheck(Builder $query): void
    {
        $query->addSelect(['latest_check_id' => MonitorCheck::select('id')
            ->whereColumn('monitor_id', 'monitors.id')
            ->latest('checked_at')
            ->latest('id')
            ->limit(1),
        ])->with('latestCheck');
    }

    /**
     * Load what dailyStatus() needs.
     */
    public function scopeWithHistory(Builder $query, int $days): void
    {
        $from = today()->subDays($days - 1);

        $query->with([
            'dailyStats' => fn ($query) => $query->where('date', '>=', $from->toDateString()),
            'downtimes' => fn ($query) => $query->where(fn ($query) => $query
                ->whereNull('ended_at')
                ->orWhere('ended_at', '>=', $from)),
        ]);
    }

    /**
     * Get the current status of the monitor.
     */
    public function status(): MonitorStatus
    {
        return match (true) {
            ! $this->is_active => MonitorStatus::Paused,
            $this->currentDowntime !== null => MonitorStatus::Down,
            $this->latestCheckOrLoad() === null => MonitorStatus::Pending,
            default => MonitorStatus::Up,
        };
    }

    /**
     * Status of each of the last days, oldest first. Needs withHistory() for the same number of days.
     *
     * @return list<array{date: string, status: 'up'|'down'|'none'}>
     */
    public function dailyStatus(int $days): array
    {
        $checkedDays = $this->dailyStats->keyBy('date');

        return array_map(function (int $daysAgo) use ($checkedDays) {
            $day = today()->subDays($daysAgo);

            $wasDown = $this->downtimes->contains(fn (MonitorDowntime $downtime) => $downtime->started_at < $day->copy()->addDay()
                && ($downtime->ended_at ?? now()) >= $day);

            return [
                'date' => $day->toDateString(),
                'status' => match (true) {
                    $wasDown => 'down',
                    $checkedDays->has($day->toDateString()) => 'up',
                    default => 'none',
                },
            ];
        }, range($days - 1, 0));
    }

    /**
     * Get the latest check, with a query when withLatestCheck() was not used.
     */
    private function latestCheckOrLoad(): ?MonitorCheck
    {
        return array_key_exists('latest_check_id', $this->attributes)
            ? $this->latestCheck
            : $this->checks()->latest('checked_at')->first();
    }

    /**
     * Only monitors that are not paused.
     */
    public function scopeActive(Builder $query): void
    {
        $query->where('is_active', true);
    }
}
