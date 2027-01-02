<?php

namespace App\Providers;

use App\Models\Setting;
use App\Models\User;
use Illuminate\Http\Middleware\TrustProxies;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\ServiceProvider;

class AppServiceProvider extends ServiceProvider
{
    /**
     * Register any application services.
     */
    public function register(): void
    {
        $this->app->scoped(Setting::LOADED_VALUES, fn () => Setting::query()->toBase()->pluck('value', 'key'));
    }

    /**
     * Bootstrap any application services.
     */
    public function boot(): void
    {
        Gate::define('administrate', fn (User $user) => $user->is_admin);

        TrustProxies::at(in_array('*', config('pulse.trusted_proxies'), true) ? '*' : [
            'private_ranges',
            ...config('pulse.cloudflare_ips'),
            ...config('pulse.trusted_proxies'),
        ]);
    }
}
