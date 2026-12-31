<?php

namespace App\Http\Controllers;

use App\Http\Requests\MonitorActiveRequest;
use App\Http\Requests\MonitorStoreRequest;
use App\Http\Requests\MonitorUpdateRequest;
use App\Models\Monitor;
use App\Models\MonitorCheck;
use App\Models\MonitorDowntime;
use App\Services\DowntimeTimelineService;
use App\Services\MonitorService;
use App\Support\FlashToast;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Http\RedirectResponse;
use Inertia\Inertia;
use Inertia\Response;

class MonitorController extends Controller
{
    private const int HISTORY_DAYS = 30;

    private const int DETAIL_HISTORY_DAYS = 90;

    /**
     * Display a listing of the resource.
     */
    public function index(): Response
    {
        $monitors = Monitor::where('user_id', auth()->id())
            ->withLatestCheck()
            ->with([...Monitor::history(self::HISTORY_DAYS), 'currentDowntime'])
            ->latest()
            ->get()
            ->map(fn (Monitor $monitor) => [
                ...$this->summary($monitor),
                'last_checked_at' => $monitor->latestCheck?->checked_at->toISOString(),
                'response_time' => $monitor->latestCheck?->response_time,
                'error_message' => $monitor->latestCheck?->error_message,
                'last_downtime_at' => $monitor->downtimes->max('ended_at')?->toISOString(),
                'down_since' => $monitor->currentDowntime?->started_at->toISOString(),
                'uptime' => $monitor->uptime(self::HISTORY_DAYS),
                'daily_status' => $monitor->dailyStatus(self::HISTORY_DAYS),
            ]);

        return Inertia::render('Monitors/Index', [
            'monitors' => $monitors,
        ]);
    }

    /**
     * Show the form for creating a new resource.
     */
    public function create(): Response
    {
        return Inertia::render('Monitors/Create');
    }

    /**
     * Store a newly created resource in storage.
     */
    public function store(MonitorStoreRequest $request, MonitorService $monitors): RedirectResponse
    {
        $monitor = $monitors->save(new Monitor(['user_id' => auth()->id()]), $request->validated());

        $this->log('info', 'monitor', 'Monitor created', [
            'monitor_id' => $monitor->id,
            'monitor_name' => $monitor->name,
            'monitor_type' => $monitor->type,
            'user_id' => auth()->id(),
        ]);

        FlashToast::success('Monitor created successfully.');

        return redirect()->route('monitors.show', $monitor);
    }

    /**
     * Display the specified resource.
     */
    public function show(Monitor $monitor, DowntimeTimelineService $timeline): Response
    {
        $this->authorizeOrLog('view', $monitor, 'Unauthorized monitor access attempt');

        $monitor->load(Monitor::history(self::DETAIL_HISTORY_DAYS));
        $lastDowntime = $monitor->downtimes()->latest('started_at')->first();

        return Inertia::render('Monitors/Show', [
            'monitor' => [
                ...$this->summary($monitor),
                'enable_content_validation' => $monitor->enable_content_validation,
                'expected_title' => $monitor->expected_title,
                'expected_content' => $monitor->expected_content,
                'uptime' => $monitor->uptime(self::HISTORY_DAYS),
                'last_response_time' => $monitor->checks()->where('status', 'up')->latest('checked_at')->value('response_time'),
                'recent_downtimes_count' => $monitor->downtimes->where('started_at', '>=', now()->subDays(self::HISTORY_DAYS))->count(),
                'daily_status' => $monitor->dailyStatus(self::DETAIL_HISTORY_DAYS),
                'checks' => $monitor->checks()->latest('checked_at')->latest('id')->limit(100)->get()
                    ->map(fn (MonitorCheck $check) => [
                        'id' => $check->id,
                        'status' => $check->status,
                        'response_time' => $check->response_time,
                        'status_code' => $check->status_code,
                        'error_message' => $check->error_message,
                        'content_valid' => $check->content_valid,
                        'checked_at' => $check->checked_at->toISOString(),
                    ]),
                'downtimes' => $monitor->downtimes()->latest('started_at')->limit(50)->get()
                    ->map(fn (MonitorDowntime $downtime) => [
                        'id' => $downtime->id,
                        'started_at' => $downtime->started_at->toISOString(),
                        'ended_at' => $downtime->ended_at?->toISOString(),
                        'duration_seconds' => $downtime->duration_seconds,
                    ]),
            ],
            'lastDowntime' => $lastDowntime === null ? null : [
                'started_at' => $lastDowntime->started_at->toISOString(),
                'ended_at' => $lastDowntime->ended_at?->toISOString(),
                'steps' => $timeline->steps($lastDowntime),
            ],
            'responseTimes' => Inertia::defer(fn () => MonitorCheck::responseTimes([$monitor->id])),
        ]);
    }

    /**
     * Show the form for editing the specified resource.
     */
    public function edit(Monitor $monitor): Response
    {
        $this->authorize('update', $monitor);

        return Inertia::render('Monitors/Edit', [
            'monitor' => [
                ...$monitor->only([
                    'id',
                    'name',
                    'type',
                    'url',
                    'method',
                    'enable_content_validation',
                    'expected_title',
                    'expected_content',
                    'is_active',
                    'check_interval',
                ]),
                'headers' => $this->toPairs($monitor->headers),
                'parameters' => $this->toPairs($monitor->parameters),
                'domain_manual_expires_at' => $monitor->domain_manual_expires_at?->toDateString(),
            ],
        ]);
    }

    /**
     * Update the specified resource in storage.
     */
    public function update(MonitorUpdateRequest $request, Monitor $monitor, MonitorService $monitors): RedirectResponse
    {
        $this->saveChanges($monitor, $request->validated(), $monitors);

        FlashToast::success('Monitor updated successfully.');

        return redirect()->route('monitors.show', $monitor);
    }

    /**
     * Pause or resume the specified resource.
     */
    public function updateActive(MonitorActiveRequest $request, Monitor $monitor, MonitorService $monitors): RedirectResponse
    {
        $this->saveChanges($monitor, $request->validated(), $monitors);

        FlashToast::success($monitor->is_active ? 'Monitor resumed successfully.' : 'Monitor paused successfully.');

        return redirect()->back();
    }

    /**
     * Remove the specified resource from storage.
     */
    public function destroy(Monitor $monitor): RedirectResponse
    {
        $this->authorizeOrLog('delete', $monitor, 'Unauthorized monitor deletion attempt');

        $monitor->delete();

        $this->log('warning', 'monitor', 'Monitor deleted', [
            'monitor_id' => $monitor->id,
            'monitor_name' => $monitor->name,
        ]);

        FlashToast::success('Monitor deleted successfully.');

        return redirect()->route('monitors.index');
    }

    /**
     * Save the changes to a monitor of the user, and log which fields changed.
     *
     * @param  array<string, mixed>  $attributes
     */
    private function saveChanges(Monitor $monitor, array $attributes, MonitorService $monitors): void
    {
        $this->authorizeOrLog('update', $monitor, 'Unauthorized monitor update attempt');

        $monitors->save($monitor, $attributes);

        $this->log('info', 'monitor', 'Monitor updated', [
            'monitor_id' => $monitor->id,
            'monitor_name' => $monitor->name,
            'changes' => array_keys($monitor->getChanges()),
        ]);
    }

    /**
     * What both the list and the detail page show.
     *
     * @return array<string, mixed>
     */
    private function summary(Monitor $monitor): array
    {
        return [
            ...$monitor->only([
                'id',
                'name',
                'type',
                'url',
                'method',
                'is_active',
                'check_interval',
                'domain_name',
                'domain_status',
                'domain_source',
                'domain_days_until_expiration',
                'domain_error_message',
                'ssl_status',
                'ssl_issuer',
                'ssl_days_until_expiration',
                'ssl_error_message',
            ]),
            'status' => $monitor->status(),
            'domain_expires_at' => $monitor->domain_expires_at?->toDateString(),
            'domain_last_checked_at' => $monitor->domain_last_checked_at?->toISOString(),
            'ssl_expires_at' => $monitor->ssl_expires_at?->toISOString(),
            'ssl_last_checked_at' => $monitor->ssl_last_checked_at?->toISOString(),
        ];
    }

    /**
     * Turn stored headers or parameters into the rows of the form.
     *
     * @param  array<string, string>|null  $values
     * @return list<array{key: string, value: string}>
     */
    private function toPairs(?array $values): array
    {
        return collect($values)
            ->map(fn (?string $value, string|int $key) => ['key' => (string) $key, 'value' => (string) $value])
            ->values()
            ->all();
    }

    /**
     * Authorize the action, and log the attempt when it is denied.
     */
    private function authorizeOrLog(string $ability, Monitor $monitor, string $message): void
    {
        try {
            $this->authorize($ability, $monitor);
        } catch (AuthorizationException $e) {
            $this->log('warning', 'security', $message, [
                'monitor_id' => $monitor->id,
                'user_id' => auth()->id(),
            ]);

            throw $e;
        }
    }
}
