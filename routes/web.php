<?php

use App\Http\Controllers\DashboardController;
use App\Http\Controllers\LogController;
use App\Http\Controllers\MonitorController;
use App\Models\Setting;
use Illuminate\Foundation\Http\Middleware\PreventRequestForgery;
use Illuminate\Support\Facades\Route;
use Inertia\Inertia;
use Laravel\Fortify\Features;

Route::get('/', function () {
    if (auth()->check()) {
        return redirect()->route('dashboard');
    }

    return Inertia::render('Welcome', [
        'canRegister' => Features::enabled(Features::registration()) && Setting::isRegistrationAllowed(),
    ]);
})->name('home');

Route::get('dashboard', [DashboardController::class, 'index'])
    ->middleware(['auth', 'verified'])
    ->name('dashboard');

Route::middleware(['auth', 'verified'])->group(function () {
    // Longer numbers and other text are no monitor, and PostgreSQL answers them with an error.
    Route::pattern('monitor', '[0-9]{1,18}');
    Route::resource('monitors', MonitorController::class);
    Route::patch('monitors/{monitor}/active', [MonitorController::class, 'updateActive'])->name('monitors.active.update');
});

Route::middleware(['auth', 'verified', 'can:administrate'])->group(function () {
    Route::get('logs', [LogController::class, 'index'])->name('logs.index');
    Route::delete('logs', [LogController::class, 'destroy'])->name('logs.destroy');
});

require __DIR__.'/settings.php';

// Runs the session middleware for unknown addresses too, so a logged in visitor is recognised.
Route::any('{path}', fn () => abort(404))->where('path', '.*')->withoutMiddleware(PreventRequestForgery::class)->fallback();
