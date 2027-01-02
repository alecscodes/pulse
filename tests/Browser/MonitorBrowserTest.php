<?php

use App\Models\Monitor;
use App\Models\User;
use Illuminate\Support\Facades\Queue;

use function Pest\Laravel\actingAs;

beforeEach(fn () => Queue::fake());

it('can view monitors index page in browser', function () {
    $user = User::factory()->withoutTwoFactor()->create([
        'email' => 'test@example.com',
        'password' => 'password',
    ]);
    $monitor = Monitor::factory()->create(['user_id' => $user->id]);

    $page = visit('/login')
        ->type('email', 'test@example.com')
        ->type('password', 'password')
        ->click('Log in')
        ->assertPathIs('/dashboard')
        ->navigate('/monitors');

    $page->assertSee($monitor->name)
        ->assertNoJavaScriptErrors();
    expect(consoleMessages($page))->toBe([]);
});

it('can view create monitor page in browser', function () {
    $user = User::factory()->create([
        'email' => 'test@example.com',
        'password' => 'password',
    ]);

    actingAs($user);

    $page = visit('/monitors/create');

    $page->assertNoJavaScriptErrors();
    expect(consoleMessages($page))->toBe([]);
});

it('can create a monitor through browser', function () {
    $user = User::factory()->create([
        'email' => 'test@example.com',
        'password' => 'password',
    ]);

    actingAs($user);

    $page = visit('/monitors/create')
        ->assertNoJavaScriptErrors();

    $page->type('name', 'Test Monitor')
        ->type('url', 'https://example.com')
        ->click('Website')
        ->type('check_interval', '60')
        ->click('Create Monitor')
        ->assertSee('Monitor created successfully')
        ->assertPathIs('/monitors/*');

    expect(Monitor::where('name', 'Test Monitor')->where('user_id', $user->id)->exists())->toBeTrue();
});

it('can view monitor details in browser', function () {
    $user = User::factory()->create([
        'email' => 'test@example.com',
        'password' => 'password',
    ]);
    $monitor = Monitor::factory()->create(['user_id' => $user->id]);

    actingAs($user);

    $page = visit("/monitors/{$monitor->id}");

    $page->assertSee($monitor->name)
        ->assertSee($monitor->url)
        ->assertNoJavaScriptErrors();
    expect(consoleMessages($page))->toBe([]);
});

it('can view monitor history in browser', function () {
    $user = User::factory()->create([
        'email' => 'test@example.com',
        'password' => 'password',
    ]);
    $monitor = Monitor::factory()->create(['user_id' => $user->id]);

    actingAs($user);

    $page = visit("/monitors/{$monitor->id}");

    $page->assertNoJavaScriptErrors();
});

it('can view edit monitor page in browser', function () {
    $user = User::factory()->create([
        'email' => 'test@example.com',
        'password' => 'password',
    ]);
    $monitor = Monitor::factory()->create(['user_id' => $user->id]);

    actingAs($user);

    $page = visit("/monitors/{$monitor->id}/edit");

    $page->assertSee($monitor->name)
        ->assertNoJavaScriptErrors();
    expect(consoleMessages($page))->toBe([]);
});

it('can edit monitor through browser', function () {
    $user = User::factory()->create([
        'email' => 'test@example.com',
        'password' => 'password',
    ]);
    $monitor = Monitor::factory()->create([
        'user_id' => $user->id,
        'name' => 'Original Name',
        'type' => 'website',
    ]);

    actingAs($user);

    $page = visit("/monitors/{$monitor->id}/edit")
        ->assertNoJavaScriptErrors();

    $page->type('name', 'Updated Name')
        ->click('Update Monitor')
        ->assertSee('Monitor updated successfully')
        ->assertPathIs("/monitors/{$monitor->id}");

    expect($monitor->fresh()->name)->toBe('Updated Name');
});

it('can delete monitor through browser', function () {
    $user = User::factory()->create([
        'email' => 'test@example.com',
        'password' => 'password',
    ]);
    $monitor = Monitor::factory()->create(['user_id' => $user->id]);

    actingAs($user);

    $page = visit("/monitors/{$monitor->id}")
        ->assertNoJavaScriptErrors();

    $page->click('Delete')
        ->assertSee('This cannot be undone.');
    expect(Monitor::find($monitor->id))->not->toBeNull();

    $page->click('Delete monitor')
        ->assertSee('Monitor deleted successfully')
        ->assertPathIs('/monitors');

    expect(Monitor::find($monitor->id))->toBeNull();
});

it('cannot access another user monitor in browser', function () {
    $user = User::factory()->create([
        'email' => 'test@example.com',
        'password' => 'password',
    ]);
    $otherUser = User::factory()->create();
    $monitor = Monitor::factory()->create(['user_id' => $otherUser->id]);

    /** @var User $authenticatedUser */
    $authenticatedUser = $user;

    actingAs($authenticatedUser)
        ->get("/monitors/{$monitor->id}")
        ->assertForbidden();
});
