<?php

use App\Enums\DomainStatus;
use App\Enums\SslStatus;
use App\Jobs\CheckMonitorJob;
use App\Jobs\RefreshMonitorDetailsJob;
use App\Models\Monitor;
use App\Models\MonitorCheck;
use App\Models\MonitorDailyStat;
use App\Models\MonitorDowntime;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Queue;
use Inertia\Testing\AssertableInertia as Assert;

use function Pest\Laravel\actingAs;

function validWebsitePayload(array $overrides = []): array
{
    return array_merge([
        'name' => 'Test Monitor',
        'type' => 'website',
        'url' => 'https://example.com',
        'method' => 'GET',
        'headers' => [],
        'parameters' => [],
        'enable_content_validation' => false,
        'is_active' => true,
        'check_interval' => 60,
    ], $overrides);
}

function validIpPayload(array $overrides = []): array
{
    return array_merge([
        'name' => 'IP Monitor',
        'type' => 'ip',
        'url' => '192.168.1.1',
        'method' => 'GET',
        'headers' => [],
        'parameters' => [],
        'enable_content_validation' => false,
        'is_active' => true,
        'check_interval' => 60,
    ], $overrides);
}

beforeEach(fn () => Queue::fake());

test('user can view monitors index', function () {
    $user = User::factory()->create();
    Monitor::factory()->create(['user_id' => $user->id]);

    actingAs($user)
        ->get(route('monitors.index'))
        ->assertSuccessful();
});

test('user can view create monitor page', function () {
    $user = User::factory()->create();

    actingAs($user)
        ->get(route('monitors.create'))
        ->assertSuccessful();
});

test('user can create a monitor', function () {
    $user = User::factory()->create();

    actingAs($user)
        ->post(route('monitors.store'), validWebsitePayload())
        ->assertRedirect();

    expect(Monitor::where('name', 'Test Monitor')->where('user_id', $user->id)->exists())->toBeTrue();
});

test('user can create a monitor with IP address', function () {
    $user = User::factory()->create();

    actingAs($user)
        ->post(route('monitors.store'), validIpPayload())
        ->assertRedirect();

    $monitor = Monitor::where('name', 'IP Monitor')->where('user_id', $user->id)->first();
    expect($monitor)->not->toBeNull()
        ->and($monitor->type)->toBe('ip')
        ->and($monitor->url)->toBe('192.168.1.1');
});

test('user cannot create monitor with invalid data', function () {
    $user = User::factory()->create();

    actingAs($user)
        ->post(route('monitors.store'), [
            'name' => '',
            'type' => 'invalid',
            'url' => 'not-a-url',
        ])
        ->assertSessionHasErrors(['name', 'type', 'url']);
});

test('user can view their own monitor', function () {
    $user = User::factory()->create();
    $monitor = Monitor::factory()->create(['user_id' => $user->id]);

    actingAs($user)
        ->get(route('monitors.show', $monitor))
        ->assertSuccessful();
});

test('user cannot view another user monitor', function () {
    $user = User::factory()->create();
    $otherUser = User::factory()->create();
    $monitor = Monitor::factory()->create(['user_id' => $otherUser->id]);

    actingAs($user)
        ->get(route('monitors.show', $monitor))
        ->assertForbidden();
});

test('user can view monitor history', function () {
    $user = User::factory()->create();
    $monitor = Monitor::factory()->create(['user_id' => $user->id]);

    actingAs($user)
        ->get(route('monitors.show', $monitor))
        ->assertSuccessful();
});

test('user can view edit monitor page', function () {
    $user = User::factory()->create();
    $monitor = Monitor::factory()->create(['user_id' => $user->id]);

    actingAs($user)
        ->get(route('monitors.edit', $monitor))
        ->assertSuccessful();
});

test('user cannot edit another user monitor', function () {
    $user = User::factory()->create();
    $otherUser = User::factory()->create();
    $monitor = Monitor::factory()->create(['user_id' => $otherUser->id]);

    actingAs($user)
        ->get(route('monitors.edit', $monitor))
        ->assertForbidden();
});

test('user can update their monitor', function () {
    $user = User::factory()->create();
    $monitor = Monitor::factory()->create([
        'user_id' => $user->id,
        'name' => 'Original Name',
        'type' => 'website',
        'url' => 'https://example.com',
    ]);

    actingAs($user)
        ->patch(route('monitors.update', $monitor), validWebsitePayload([
            'name' => 'Updated Name',
        ]))
        ->assertRedirect();

    expect($monitor->fresh()->name)->toBe('Updated Name');
});

test('user cannot update another user monitor', function () {
    $user = User::factory()->create();
    $otherUser = User::factory()->create();
    $monitor = Monitor::factory()->create([
        'user_id' => $otherUser->id,
        'type' => 'website',
        'url' => 'https://example.com',
    ]);

    actingAs($user)
        ->patch(route('monitors.update', $monitor), validWebsitePayload([
            'name' => 'Hacked Name',
        ]))
        ->assertForbidden();
});

test('user can delete their monitor', function () {
    $user = User::factory()->create();
    $monitor = Monitor::factory()->create(['user_id' => $user->id]);

    actingAs($user)
        ->delete(route('monitors.destroy', $monitor))
        ->assertRedirect();

    expect(Monitor::find($monitor->id))->toBeNull();
});

test('user cannot delete another user monitor', function () {
    $user = User::factory()->create();
    $otherUser = User::factory()->create();
    $monitor = Monitor::factory()->create(['user_id' => $otherUser->id]);

    actingAs($user)
        ->delete(route('monitors.destroy', $monitor))
        ->assertForbidden();

    expect(Monitor::find($monitor->id))->not->toBeNull();
});

test('monitor creation requires authentication', function () {
    $this->post(route('monitors.store'), [
        'name' => 'Test Monitor',
        'type' => 'website',
        'url' => 'https://example.com',
    ])->assertRedirect(route('login'));
});

test('monitor view requires authentication', function () {
    $monitor = Monitor::factory()->create();

    $this->get(route('monitors.show', $monitor))
        ->assertRedirect(route('login'));
});

test('monitor can be created with content validation', function () {
    $user = User::factory()->create();

    actingAs($user)
        ->post(route('monitors.store'), validWebsitePayload([
            'enable_content_validation' => true,
            'expected_title' => 'Example Domain',
            'expected_content' => 'Example',
        ]))
        ->assertRedirect();

    $monitor = Monitor::where('name', 'Test Monitor')->first();
    expect($monitor->enable_content_validation)->toBeTrue()
        ->and($monitor->expected_title)->toBe('Example Domain')
        ->and($monitor->expected_content)->toBe('Example');
});

test('monitor can be created with headers and parameters', function () {
    $user = User::factory()->create();

    actingAs($user)
        ->post(route('monitors.store'), validWebsitePayload([
            'method' => 'POST',
            'headers' => [['key' => 'Authorization', 'value' => 'Bearer token']],
            'parameters' => [['key' => 'param1', 'value' => 'value1']],
        ]))
        ->assertRedirect();

    $monitor = Monitor::where('name', 'Test Monitor')->where('user_id', $user->id)->first();
    expect($monitor)->not->toBeNull()
        ->and($monitor->headers)->toBeArray()
        ->and($monitor->headers)->toHaveKey('Authorization')
        ->and($monitor->parameters)->toBeArray()
        ->and($monitor->parameters)->toHaveKey('param1');
});

test('a new monitor is checked and looked up right away', function () {
    actingAs(User::factory()->create())->post(route('monitors.store'), validWebsitePayload());

    Queue::assertPushed(CheckMonitorJob::class, 1);
    Queue::assertPushed(RefreshMonitorDetailsJob::class, 1);
});

test('a parameter may have an empty value', function () {
    actingAs(User::factory()->create())
        ->post(route('monitors.store'), validWebsitePayload(['parameters' => [['key' => 'debug', 'value' => '']]]))
        ->assertSessionHasNoErrors();

    expect(Monitor::sole()->parameters)->toBe(['debug' => '']);
});

test('a header with an invalid name is reported on its field', function () {
    actingAs(User::factory()->create())
        ->post(route('monitors.store'), validWebsitePayload(['headers' => [['key' => 'Not valid', 'value' => 'x']]]))
        ->assertSessionHasErrors(['headers.0.key']);
});

test('pausing a monitor or changing its address ends the open downtime without an alert', function (array $change) {
    $user = User::factory()->create();
    $monitor = Monitor::factory()->create(['user_id' => $user->id, 'type' => 'website', 'url' => 'https://example.com']);
    $downtime = MonitorDowntime::factory()->create(['monitor_id' => $monitor->id, 'started_at' => now()->subMinutes(10), 'ended_at' => null, 'duration_seconds' => null]);

    actingAs($user)->patch(route('monitors.update', $monitor), validWebsitePayload($change));

    expect($downtime->refresh()->ended_at)->not->toBeNull()
        ->and($downtime->duration_seconds)->toBe(600);
    Http::assertNothingSent();
})->with([
    'paused' => [['is_active' => false]],
    'moved' => [['url' => 'https://example.org']],
]);

test('renaming a monitor leaves its downtime open', function () {
    $user = User::factory()->create();
    $monitor = Monitor::factory()->create(['user_id' => $user->id, 'type' => 'website', 'url' => 'https://example.com']);
    $downtime = MonitorDowntime::factory()->create(['monitor_id' => $monitor->id, 'ended_at' => null]);

    actingAs($user)->patch(route('monitors.update', $monitor), validWebsitePayload(['name' => 'New name']));

    expect($downtime->refresh()->ended_at)->toBeNull();
    Queue::assertNothingPushed();
});

test('changing the domain forgets what was known about the old one', function () {
    $user = User::factory()->create();
    $monitor = Monitor::factory()->create([
        'user_id' => $user->id,
        'type' => 'website',
        'url' => 'https://example.com',
        'domain_name' => 'example.com',
        'domain_status' => DomainStatus::Registered,
        'domain_source' => 'rdap',
        'domain_expires_at' => '2027-06-15',
        'ssl_status' => SslStatus::Valid,
        'ssl_expires_at' => now()->addDays(60),
    ]);

    actingAs($user)->patch(route('monitors.update', $monitor), validWebsitePayload(['url' => 'https://shop.example.com']));
    expect($monitor->refresh()->domain_expires_at->toDateString())->toBe('2027-06-15')
        ->and($monitor->ssl_status)->toBeNull();

    actingAs($user)->patch(route('monitors.update', $monitor), validWebsitePayload(['url' => 'https://example.org']));
    expect($monitor->refresh()->domain_expires_at)->toBeNull()
        ->and($monitor->domain_status)->toBeNull();

    Queue::assertPushed(RefreshMonitorDetailsJob::class, 2);
});

test('a domain expiration date entered by hand is shown right away', function () {
    $user = User::factory()->create();

    actingAs($user)->post(route('monitors.store'), validWebsitePayload(['domain_manual_expires_at' => '2027-01-10']));

    $monitor = Monitor::sole();
    expect($monitor->domain_expires_at->toDateString())->toBe('2027-01-10')
        ->and($monitor->domain_source)->toBe('manual');

    actingAs($user)->patch(route('monitors.update', $monitor), validWebsitePayload(['domain_manual_expires_at' => null]));
    expect($monitor->refresh()->domain_expires_at)->toBeNull();
});

test('the 30 day bar shows overlapping downtimes and days without data', function () {
    $this->travelTo('2026-09-30 12:00');
    $user = User::factory()->create();
    $monitor = Monitor::factory()->create(['user_id' => $user->id]);
    MonitorDowntime::factory()->create(['monitor_id' => $monitor->id, 'started_at' => '2026-08-20 10:00', 'ended_at' => '2026-09-03 10:00']);

    foreach (['2026-09-28', '2026-09-29', '2026-09-30'] as $date) {
        MonitorDailyStat::create(['monitor_id' => $monitor->id, 'date' => $date, 'checks_count' => 10, 'failed_checks_count' => 0, 'response_time_total' => 100]);
    }

    actingAs($user)->get(route('monitors.index'))->assertInertia(fn (Assert $page) => $page
        ->has('monitors.0.daily_status', 30)
        ->where('monitors.0.daily_status.0', ['date' => '2026-09-01', 'status' => 'down'])
        ->where('monitors.0.daily_status.2.status', 'down')
        ->where('monitors.0.daily_status.3.status', 'none')
        ->where('monitors.0.daily_status.29', ['date' => '2026-09-30', 'status' => 'up']));
});

test('the monitors list does not run queries for every monitor', function () {
    $user = User::factory()->create();
    $countQueries = function () use ($user) {
        DB::flushQueryLog();
        DB::enableQueryLog();
        actingAs($user)->get(route('monitors.index'))->assertSuccessful();

        return count(DB::getQueryLog());
    };

    Monitor::factory()->has(MonitorCheck::factory()->count(2), 'checks')->create(['user_id' => $user->id]);
    $single = $countQueries();
    Monitor::factory()->count(10)->has(MonitorCheck::factory()->count(2), 'checks')->create(['user_id' => $user->id]);

    expect($countQueries())->toBe($single);
});
