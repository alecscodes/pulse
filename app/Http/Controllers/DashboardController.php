<?php

namespace App\Http\Controllers;

use App\Enums\MonitorStatus;
use App\Models\Monitor;
use Illuminate\Support\Collection;
use Inertia\Inertia;
use Inertia\Response;

class DashboardController extends Controller
{
    private const int EXPIRES_SOON_DAYS = 30;

    /**
     * Display the dashboard.
     */
    public function index(): Response
    {
        $monitors = Monitor::where('user_id', auth()->id())
            ->withLatestCheck()
            ->with('currentDowntime')
            ->latest()
            ->get();

        $byStatus = $monitors->countBy(fn (Monitor $monitor) => $monitor->status()->value);

        // Several monitors can watch the same domain, which expires only once.
        $domains = $monitors
            ->where('is_active', true)
            ->whereNotNull('domain_expires_at')
            ->sortBy('domain_expires_at')
            ->unique(fn (Monitor $monitor) => $monitor->domain_name ?? $monitor->id);

        $certificates = $monitors
            ->where('is_active', true)
            ->whereNotNull('ssl_expires_at')
            ->unique(fn (Monitor $monitor) => parse_url($monitor->url, PHP_URL_HOST));

        return Inertia::render('Dashboard', [
            'stats' => [
                'total_monitors' => $monitors->count(),
                'up_monitors' => $byStatus->get(MonitorStatus::Up->value, 0),
                'down_monitors' => $byStatus->get(MonitorStatus::Down->value, 0),
                'paused_monitors' => $byStatus->get(MonitorStatus::Paused->value, 0),
                'pending_monitors' => $byStatus->get(MonitorStatus::Pending->value, 0),
                'expiring_domains' => $this->countExpiring($domains, 'domain_days_until_expiration'),
                'expiring_certificates' => $this->countExpiring($certificates, 'ssl_days_until_expiration'),
            ],
            'monitors' => $monitors->take(6)->map(fn (Monitor $monitor) => [
                ...$monitor->only(['id', 'name', 'url']),
                'status' => $monitor->status(),
                'response_time' => $monitor->latestCheck?->response_time,
            ])->values(),
            'downMonitors' => $monitors
                ->filter(fn (Monitor $monitor) => $monitor->status() === MonitorStatus::Down)
                ->take(5)
                ->map(fn (Monitor $monitor) => [
                    ...$monitor->only(['id', 'name', 'url']),
                    'started_at' => $monitor->currentDowntime?->started_at->toISOString(),
                ])->values(),
            'domains' => $domains->take(10)->map(fn (Monitor $monitor) => [
                ...$monitor->only(['id', 'name', 'domain_name', 'domain_status', 'domain_days_until_expiration']),
                'domain_expires_at' => $monitor->domain_expires_at?->toDateString(),
            ])->values(),
        ]);
    }

    /**
     * Count the monitors whose domain or certificate expires soon.
     *
     * @param  Collection<int, Monitor>  $monitors
     */
    private function countExpiring(Collection $monitors, string $daysAttribute): int
    {
        return $monitors
            ->filter(fn (Monitor $monitor) => $monitor->getAttribute($daysAttribute) <= self::EXPIRES_SOON_DAYS)
            ->count();
    }
}
