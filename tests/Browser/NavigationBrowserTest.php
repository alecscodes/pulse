<?php

use App\Models\Monitor;
use App\Models\User;
use Illuminate\Support\Facades\Queue;

use function Pest\Laravel\actingAs;

beforeEach(fn () => Queue::fake());

it('opens a page from the contents menu and closes it with the escape key', function () {
    actingAs(User::factory()->admin()->create(['name' => 'Ada Admin']));

    visit('/dashboard')
        ->assertSee('Nothing to watch yet')
        ->assertDontSee('Ada Admin')
        ->click('Contents')
        ->assertSee('Ada Admin')
        ->keys('[role=dialog]', 'Escape')
        ->assertDontSee('Ada Admin')
        ->click('Contents')
        ->click('[role=dialog] a:has-text("Logs")')
        ->assertPathIs('/logs')
        ->assertDontSee('Ada Admin')
        ->assertNoJavaScriptErrors();
});

it('shows the admin pages in the menu and the palette only to administrators', function () {
    actingAs(User::factory()->create());

    visit('/dashboard')
        ->click('Contents')
        ->assertSee('Your account')
        ->assertDontSee('Everything that happened, step by step')
        ->keys('[role=dialog]', 'Escape')
        ->keys('#content', 'Control+k')
        ->assertSee('Two-Factor Auth')
        ->assertDontSee('Banned IPs')
        ->assertNoJavaScriptErrors();
});

it('finds a monitor in the command palette and pauses it, by keyboard alone', function () {
    $user = User::factory()->create();
    $monitor = Monitor::factory()->create(['user_id' => $user->id, 'name' => 'Booking', 'is_active' => true]);
    Monitor::factory()->create(['user_id' => $user->id, 'name' => 'Shop']);

    actingAs($user);

    visit('/dashboard')
        ->keys('#content', 'Control+k')
        ->type('[role=dialog] input', 'book')
        ->keys('[role=dialog] input', 'Enter')
        ->assertPathIs("/monitors/{$monitor->id}")
        ->keys('#content', 'Control+k')
        ->type('[role=dialog] input', 'pause')
        ->keys('[role=dialog] input', 'Enter')
        ->assertSee('Monitor paused successfully')
        ->assertNoJavaScriptErrors();

    expect($monitor->fresh()->is_active)->toBeFalse();
});

it('has no accessibility issues', function (string $path, string $scheme) {
    $user = User::factory()->admin()->create();
    Monitor::factory()->create(['id' => 7, 'user_id' => $user->id]);

    actingAs($user);

    $page = $scheme === 'dark' ? visit($path)->inDarkMode() : visit($path);

    $page->assertNoAccessibilityIssues();
})->with([
    '/dashboard', '/monitors', '/monitors/7', '/monitors/create', '/logs',
    '/settings/profile', '/settings/monitoring', '/settings/registration', '/settings/banned-ips', '/settings/password', '/settings/appearance',
])->with(['light', 'dark']);

it('has no accessibility issues before signing in', function (string $path) {
    User::factory()->create();

    visit($path)->assertNoAccessibilityIssues();
})->with(['/', '/login', '/forgot-password']);

it('keeps the visitor signed in only when asked to', function () {
    $user = User::factory()->withoutTwoFactor()->create(['email' => 'test@example.com', 'remember_token' => null]);

    visit('/login')
        ->type('email', 'test@example.com')
        ->type('password', 'password')
        ->click('Log in')
        ->assertPathIs('/dashboard');

    expect($user->fresh()->remember_token)->toBeNull();

    auth()->logout();

    visit('/login')
        ->type('email', 'test@example.com')
        ->type('password', 'password')
        ->click('Remember me')
        ->click('Log in')
        ->assertPathIs('/dashboard');

    expect($user->fresh()->remember_token)->not->toBeNull();
});
