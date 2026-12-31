<?php

namespace App\Http\Middleware;

use App\Enums\MonitorStatus;
use App\Models\Monitor;
use App\Models\Setting;
use App\Models\User;
use App\Services\ExpiryDigestService;
use App\Services\TelegramNotificationService;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Inertia\Middleware;

class HandleInertiaRequests extends Middleware
{
    /**
     * The root template that's loaded on the first page visit.
     *
     * @see https://inertiajs.com/server-side-setup#root-template
     *
     * @var string
     */
    protected $rootView = 'app';

    /**
     * Determines the current asset version.
     *
     * @see https://inertiajs.com/asset-versioning
     */
    public function version(Request $request): ?string
    {
        return parent::version($request);
    }

    /**
     * Define the props that are shared by default.
     *
     * @see https://inertiajs.com/shared-data
     *
     * @return array<string, mixed>
     */
    public function share(Request $request): array
    {
        return [
            ...parent::share($request),
            'name' => config('app.name'),
            'auth' => [
                'user' => $request->user(),
            ],
            // Asks an administrator's browser for its timezone until one is set.
            'needsTimezone' => $request->user()?->is_admin && Setting::get('timezone') === null,
            'flash' => [
                'updateResult' => $request->session()->get('updateResult'),
            ],
            'watchlist' => fn () => $request->user() === null ? [] : $this->watchlist($request->user()),
            'digestHour' => $request->user()?->is_admin && app(TelegramNotificationService::class)->isConfigured()
                ? ExpiryDigestService::hour()
                : null,
        ];
    }

    /**
     * Get the name and status of every monitor of the user, the ones that are down first. The menu and the command
     * palette show them on every page.
     *
     * @return Collection<int, array{id: int, name: string, status: MonitorStatus}>
     */
    private function watchlist(User $user): Collection
    {
        return Monitor::select(['id', 'name', 'is_active'])
            ->where('user_id', $user->id)
            ->withLatestCheck()
            ->with('currentDowntime')
            ->orderBy('name')
            ->get()
            ->map(fn (Monitor $monitor) => [
                ...$monitor->only(['id', 'name']),
                'status' => $monitor->status(),
            ])
            ->toBase()
            ->sortBy(fn (array $monitor) => $monitor['status'] !== MonitorStatus::Down)
            ->values();
    }
}
