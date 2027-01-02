<?php

namespace App\Http\Controllers;

use App\Enums\DomainStatus;
use App\Enums\MonitorStatus;
use App\Enums\SslStatus;
use App\Models\Monitor;
use App\Models\MonitorCheck;
use App\Models\MonitorDowntime;
use Illuminate\Database\Eloquent\Collection;
use Inertia\Inertia;
use Inertia\Response;

class DashboardController extends Controller
{
    private const int HISTORY_DAYS = 30;

    private const int LISTED_MONITORS = 6;

    private const int LISTED_RENEWALS = 4;

    private const int LISTED_DOWNTIMES = 5;

    /**
     * Display the dashboard. The latest downtime is its headline, so that monitor comes first.
     * The monitors are read once, and only when a prop that needs them is asked for.
     */
    public function index(): Response
    {
        $loaded = null;
        $monitors = function () use (&$loaded) {
            return $loaded ??= $this->monitors();
        };

        return Inertia::render('Dashboard', [
            'stats' => fn () => $this->stats($monitors()),
            'monitors' => fn () => $monitors()
                ->sortByDesc(fn (Monitor $monitor) => $monitor->currentDowntime?->started_at)
                ->take(self::LISTED_MONITORS)
                ->map(fn (Monitor $monitor) => [
                    ...$monitor->only(['id', 'name', 'url']),
                    'status' => $monitor->status(),
                    'error_message' => $monitor->latestCheck?->error_message,
                    'down_since' => $monitor->currentDowntime?->started_at->toISOString(),
                    'uptime' => $monitor->uptime(self::HISTORY_DAYS),
                    'daily_status' => $monitor->dailyStatus(self::HISTORY_DAYS),
                ])
                ->values()
                ->all(),
            'renewals' => fn () => $this->renewals($monitors()->where('is_active', true)),
            'recentDowntimes' => fn () => $this->recentDowntimes($monitors()),
            'responseTimes' => Inertia::defer(fn () => MonitorCheck::responseTimes(
                Monitor::where('user_id', auth()->id())->pluck('id')->all(),
            )),
        ]);
    }

    /**
     * Get the monitors of the user, with what the props need.
     *
     * @return Collection<int, Monitor>
     */
    private function monitors(): Collection
    {
        return Monitor::where('user_id', auth()->id())
            ->withLatestCheck()
            ->with([...Monitor::history(self::HISTORY_DAYS), 'currentDowntime'])
            ->latest()
            ->get();
    }

    /**
     * Count the monitors by status, and get their average uptime, rounded down like the uptime of each.
     *
     * @param  Collection<int, Monitor>  $monitors
     * @return array<string, int|float|null>
     */
    private function stats(Collection $monitors): array
    {
        $byStatus = $monitors->countBy(fn (Monitor $monitor) => $monitor->status()->value);
        $uptime = $monitors->map(fn (Monitor $monitor) => $monitor->uptime(self::HISTORY_DAYS))->average();

        return [
            'total_monitors' => $monitors->count(),
            'up_monitors' => $byStatus->get(MonitorStatus::Up->value, 0),
            'down_monitors' => $byStatus->get(MonitorStatus::Down->value, 0),
            'paused_monitors' => $byStatus->get(MonitorStatus::Paused->value, 0),
            'pending_monitors' => $byStatus->get(MonitorStatus::Pending->value, 0),
            'uptime' => $uptime === null ? null : floor(round($uptime * 100, 4)) / 100,
        ];
    }

    /**
     * Get the domains and certificates that expire next. The days are null, and first, for a certificate that is not
     * valid. Several monitors can watch the same one, which is then listed once with its nearest date.
     *
     * @param  Collection<int, Monitor>  $monitors
     * @return array<int, array{monitor_id: int, type: string, name: string, days: int|null}>
     */
    private function renewals(Collection $monitors): array
    {
        $domains = $monitors
            ->whereNotNull('domain_expires_at')
            ->toBase()
            ->map(fn (Monitor $monitor) => [
                'monitor_id' => $monitor->id,
                'type' => 'Domain',
                'name' => $monitor->domain_name ?? $monitor->name,
                // The registry can give up on a domain before its date.
                'days' => $monitor->domain_status === DomainStatus::Expired ? -1 : (int) $monitor->domain_days_until_expiration,
            ]);

        $certificates = $monitors
            ->whereNotNull('ssl_expires_at')
            ->toBase()
            ->map(fn (Monitor $monitor) => [
                'monitor_id' => $monitor->id,
                'type' => 'Certificate',
                'name' => (string) parse_url($monitor->url, PHP_URL_HOST),
                'days' => $monitor->ssl_status === SslStatus::Invalid ? null : (int) $monitor->ssl_days_until_expiration,
            ]);

        return $domains
            ->concat($certificates)
            ->sortBy('days')
            ->unique(fn (array $renewal) => "{$renewal['type']} {$renewal['name']}")
            ->take(self::LISTED_RENEWALS)
            ->values()
            ->all();
    }

    /**
     * Get the downtimes of the last 24 hours, the latest first.
     *
     * @param  Collection<int, Monitor>  $monitors
     * @return array<int, array<string, mixed>>
     */
    private function recentDowntimes(Collection $monitors): array
    {
        return $monitors
            ->toBase()
            ->flatMap(fn (Monitor $monitor) => $monitor->downtimes
                ->filter(fn (MonitorDowntime $downtime) => ($downtime->ended_at ?? now()) >= now()->subDay())
                ->map(fn (MonitorDowntime $downtime) => [
                    ...$downtime->only(['id', 'started_at', 'ended_at', 'duration_seconds']),
                    'monitor_id' => $monitor->id,
                    'monitor_name' => $monitor->name,
                ])->all())
            ->sortByDesc('started_at')
            ->take(self::LISTED_DOWNTIMES)
            ->values()
            ->all();
    }
}
