<?php

namespace App\Http\Controllers;

use App\Enums\DomainStatus;
use App\Enums\MonitorStatus;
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
     * Display the dashboard.
     */
    public function index(): Response
    {
        $monitors = Monitor::where('user_id', auth()->id())
            ->withLatestCheck()
            ->with([...Monitor::history(self::HISTORY_DAYS), 'currentDowntime'])
            ->latest()
            ->get();

        $byStatus = $monitors->countBy(fn (Monitor $monitor) => $monitor->status()->value);
        $uptime = $monitors->map(fn (Monitor $monitor) => $monitor->uptime(self::HISTORY_DAYS))->average();

        return Inertia::render('Dashboard', [
            'stats' => [
                'total_monitors' => $monitors->count(),
                'up_monitors' => $byStatus->get(MonitorStatus::Up->value, 0),
                'down_monitors' => $byStatus->get(MonitorStatus::Down->value, 0),
                'paused_monitors' => $byStatus->get(MonitorStatus::Paused->value, 0),
                'pending_monitors' => $byStatus->get(MonitorStatus::Pending->value, 0),
                'uptime' => $uptime === null ? null : round($uptime, 2),
            ],
            // The latest downtime is the headline, so it comes first.
            'monitors' => $monitors
                ->sortByDesc(fn (Monitor $monitor) => $monitor->currentDowntime?->started_at)
                ->take(self::LISTED_MONITORS)
                ->map(fn (Monitor $monitor) => [
                    ...$monitor->only(['id', 'name', 'url']),
                    'status' => $monitor->status(),
                    'error_message' => $monitor->latestCheck?->error_message,
                    'down_since' => $monitor->currentDowntime?->started_at->toISOString(),
                    'uptime' => $monitor->uptime(self::HISTORY_DAYS),
                    'daily_status' => $monitor->dailyStatus(self::HISTORY_DAYS),
                ])->values(),
            'renewals' => $this->renewals($monitors->where('is_active', true)),
            'recentDowntimes' => $this->recentDowntimes($monitors),
            'responseTimes' => Inertia::defer(fn () => MonitorCheck::responseTimes($monitors->modelKeys())),
        ]);
    }

    /**
     * Get the domains and certificates that expire next.
     *
     * @param  Collection<int, Monitor>  $monitors
     * @return array<int, array{monitor_id: int, type: string, name: string, days: int}>
     */
    private function renewals(Collection $monitors): array
    {
        // Several monitors can watch the same domain, which expires only once.
        $domains = $monitors
            ->whereNotNull('domain_expires_at')
            ->unique(fn (Monitor $monitor) => $monitor->domain_name ?? $monitor->id)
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
            ->unique(fn (Monitor $monitor) => parse_url($monitor->url, PHP_URL_HOST))
            ->toBase()
            ->map(fn (Monitor $monitor) => [
                'monitor_id' => $monitor->id,
                'type' => 'Certificate',
                'name' => (string) parse_url($monitor->url, PHP_URL_HOST),
                'days' => (int) $monitor->ssl_days_until_expiration,
            ]);

        return $domains->concat($certificates)->sortBy('days')->take(self::LISTED_RENEWALS)->values()->all();
    }

    /**
     * Get the downtimes that started or ended in the last 24 hours, the latest first.
     *
     * @param  Collection<int, Monitor>  $monitors
     * @return array<int, array<string, mixed>>
     */
    private function recentDowntimes(Collection $monitors): array
    {
        return $monitors
            ->toBase()
            ->flatMap(fn (Monitor $monitor) => $monitor->downtimes
                ->filter(fn (MonitorDowntime $downtime) => ($downtime->ended_at ?? $downtime->started_at) >= now()->subDay())
                ->map(fn (MonitorDowntime $downtime) => [
                    'id' => $downtime->id,
                    'monitor_id' => $monitor->id,
                    'monitor_name' => $monitor->name,
                    'started_at' => $downtime->started_at->toISOString(),
                    'ended_at' => $downtime->ended_at?->toISOString(),
                    'duration_seconds' => $downtime->duration_seconds,
                ])->all())
            ->sortByDesc('started_at')
            ->take(self::LISTED_DOWNTIMES)
            ->values()
            ->all();
    }
}
