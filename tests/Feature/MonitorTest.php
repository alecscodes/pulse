<?php

use App\Enums\DomainStatus;
use App\Enums\SslStatus;
use App\Jobs\CheckMonitorJob;
use App\Jobs\RefreshMonitorDetailsJob;
use App\Models\Log;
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

test('an address longer than the database can hold is reported on its field', function () {
    $this->actingAs(User::factory()->create())
        ->post(route('monitors.store'), [
            'name' => 'Long',
            'type' => 'website',
            'url' => 'https://example.com/'.str_repeat('a', 236),
            'method' => 'GET',
            'check_interval' => 60,
        ])
        ->assertSessionHasErrors(['url']);

    expect(Monitor::count())->toBe(0);
});

test('pausing a monitor or changing its address ends the open downtime without an alert', function (array $change) {
    $this->freezeSecond();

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

test('the update ends downtimes that were left open by paused monitors', function () {
    $this->travelTo('2026-09-30 12:00');
    $paused = Monitor::factory()->create(['is_active' => false]);
    $checked = MonitorDowntime::factory()->create(['monitor_id' => $paused->id, 'started_at' => '2026-09-20 10:00']);
    MonitorCheck::factory()->down()->create(['monitor_id' => $paused->id, 'checked_at' => '2026-09-20 10:30']);
    $unchecked = MonitorDowntime::factory()->create(['monitor_id' => Monitor::factory()->create(['is_active' => false])->id, 'started_at' => '2026-09-21 10:00']);
    $stillDown = MonitorDowntime::factory()->create(['started_at' => '2026-09-22 10:00']);

    (require database_path('migrations/2026_12_31_000509_end_downtimes_of_paused_monitors.php'))->up();

    expect($checked->refresh()->ended_at->toDateTimeString())->toBe('2026-09-20 10:30:00')
        ->and($checked->duration_seconds)->toBe(1800)
        ->and($unchecked->refresh()->ended_at->toDateTimeString())->toBe('2026-09-21 10:00:00')
        ->and($unchecked->duration_seconds)->toBe(0)
        ->and($stillDown->refresh()->ended_at)->toBeNull();
});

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

test('a downtime that starts at midnight does not count for the day before', function () {
    $this->travelTo('2026-09-30 12:00');
    $monitor = Monitor::factory()->create();
    MonitorDowntime::factory()->create(['monitor_id' => $monitor->id, 'started_at' => '2026-09-29 00:00', 'ended_at' => '2026-09-29 00:10']);

    actingAs($monitor->user)->get(route('monitors.index'))->assertInertia(fn (Assert $page) => $page
        ->where('monitors.0.daily_status.27', ['date' => '2026-09-28', 'status' => 'none'])
        ->where('monitors.0.daily_status.28', ['date' => '2026-09-29', 'status' => 'down'])
        ->where('monitors.0.daily_status.29', ['date' => '2026-09-30', 'status' => 'none']));
});

test('a new monitor waits for its first check', function () {
    $monitor = Monitor::factory()->create();

    actingAs($monitor->user)->get(route('monitors.show', $monitor))->assertInertia(fn (Assert $page) => $page
        ->where('monitor.status', 'pending')
        ->where('monitor.last_response_time', null)
        ->where('monitor.checks', []));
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

/**
 * A monitor with every field filled in, checked twice and down once.
 */
function completeMonitor(): Monitor
{
    test()->travelTo('2026-09-30 12:00');

    $monitor = Monitor::factory()->create([
        'name' => 'Shop',
        'type' => 'website',
        'url' => 'https://shop.example.com',
        'method' => 'POST',
        'headers' => ['Accept' => 'text/html'],
        'parameters' => ['page' => '2', 'empty' => null],
        'enable_content_validation' => true,
        'expected_title' => 'The shop',
        'expected_content' => 'Add to cart',
        'check_interval' => 120,
        'domain_name' => 'example.com',
        'domain_status' => DomainStatus::Registered,
        'domain_source' => 'manual',
        'domain_expires_at' => '2026-10-12',
        'domain_manual_expires_at' => '2026-10-12',
        'domain_error_message' => 'Timed out',
        'domain_last_checked_at' => '2026-09-30 04:00',
        'ssl_status' => SslStatus::Invalid,
        'ssl_issuer' => 'Example CA',
        'ssl_expires_at' => '2026-10-06 12:00',
        'ssl_error_message' => 'Wrong host',
        'ssl_last_checked_at' => '2026-09-30 05:00',
        'created_at' => '2026-09-01',
    ]);
    MonitorCheck::factory()->up()->create(['monitor_id' => $monitor->id, 'response_time' => 142, 'checked_at' => '2026-09-30 11:56']);
    MonitorCheck::factory()->create([
        'monitor_id' => $monitor->id, 'status' => 'down', 'response_time' => 30000, 'status_code' => 503,
        'error_message' => 'HTTP 503', 'response_body' => 'Private page', 'checked_at' => '2026-09-30 11:58',
    ]);
    MonitorDowntime::factory()->create(['monitor_id' => $monitor->id, 'started_at' => '2026-09-20 10:00', 'ended_at' => '2026-09-20 10:30', 'duration_seconds' => 1800]);

    return $monitor;
}

test('the list shows what is known about each monitor', function () {
    $monitor = completeMonitor();

    actingAs($monitor->user)->get(route('monitors.index'))->assertInertia(fn (Assert $page) => $page
        ->has('monitors', 1)
        ->has('monitors.0.daily_status', 30)
        ->where('monitors.0', fn ($shown) => $shown->except('daily_status')->all() === [
            'id' => $monitor->id,
            'name' => 'Shop',
            'url' => 'https://shop.example.com',
            'is_active' => true,
            'check_interval' => 120,
            'domain_status' => 'registered',
            'domain_days_until_expiration' => 12,
            'domain_error_message' => 'Timed out',
            'ssl_status' => 'invalid',
            'ssl_days_until_expiration' => 6,
            'ssl_error_message' => 'Wrong host',
            'status' => 'up',
            'domain_expires_at' => '2026-10-12',
            'ssl_expires_at' => '2026-10-06T12:00:00.000000Z',
            'last_checked_at' => '2026-09-30T11:58:00.000000Z',
            'response_time' => null,
            'error_message' => 'HTTP 503',
            'last_downtime_at' => '2026-09-20T10:30:00.000000Z',
            'down_since' => null,
            'uptime' => null,
        ]));
});

test('the monitor page shows its settings, checks and downtimes', function () {
    $monitor = completeMonitor();
    [$answer, $failure] = $monitor->checks()->oldest('checked_at')->get();
    $downtime = $monitor->downtimes()->sole();

    actingAs($monitor->user)->get(route('monitors.show', $monitor))->assertInertia(fn (Assert $page) => $page
        ->where('monitor', fn ($shown) => $shown->except('daily_status')->all() === [
            'id' => $monitor->id,
            'name' => 'Shop',
            'url' => 'https://shop.example.com',
            'is_active' => true,
            'check_interval' => 120,
            'domain_status' => 'registered',
            'domain_days_until_expiration' => 12,
            'domain_error_message' => 'Timed out',
            'ssl_status' => 'invalid',
            'ssl_days_until_expiration' => 6,
            'ssl_error_message' => 'Wrong host',
            'status' => 'up',
            'domain_expires_at' => '2026-10-12',
            'ssl_expires_at' => '2026-10-06T12:00:00.000000Z',
            'type' => 'website',
            'method' => 'POST',
            'enable_content_validation' => true,
            'expected_title' => 'The shop',
            'expected_content' => 'Add to cart',
            'domain_name' => 'example.com',
            'domain_source' => 'manual',
            'domain_last_checked_at' => '2026-09-30T04:00:00.000000Z',
            'ssl_issuer' => 'Example CA',
            'ssl_last_checked_at' => '2026-09-30T05:00:00.000000Z',
            'uptime' => null,
            'last_response_time' => 142,
            'recent_downtimes_count' => 1,
            'checks' => [
                ['id' => $failure->id, 'status' => 'down', 'response_time' => 30000, 'status_code' => 503, 'error_message' => 'HTTP 503', 'checked_at' => '2026-09-30T11:58:00.000000Z'],
                ['id' => $answer->id, 'status' => 'up', 'response_time' => 142, 'status_code' => 200, 'error_message' => null, 'checked_at' => '2026-09-30T11:56:00.000000Z'],
            ],
            'downtimes' => [
                ['id' => $downtime->id, 'started_at' => '2026-09-20T10:00:00.000000Z', 'ended_at' => '2026-09-20T10:30:00.000000Z', 'duration_seconds' => 1800],
            ],
        ])
        ->where('lastDowntime.started_at', '2026-09-20T10:00:00.000000Z')
        ->where('lastDowntime.ended_at', '2026-09-20T10:30:00.000000Z'));
});

test('the monitor page lists the latest 10 checks and 50 downtimes', function () {
    $this->travelTo('2026-09-30 12:00');
    $monitor = Monitor::factory()->create();

    foreach (range(1, 51) as $hoursAgo) {
        MonitorCheck::factory()->up()->create(['monitor_id' => $monitor->id, 'checked_at' => now()->subHours($hoursAgo)]);
        MonitorDowntime::factory()->create(['monitor_id' => $monitor->id, 'started_at' => now()->subHours($hoursAgo), 'ended_at' => now()->subHours($hoursAgo)]);
    }

    actingAs($monitor->user)->get(route('monitors.show', $monitor))->assertInertia(fn (Assert $page) => $page
        ->has('monitor.checks', 10)
        ->where('monitor.checks.9.checked_at', '2026-09-30T02:00:00.000000Z')
        ->has('monitor.downtimes', 50)
        ->where('monitor.downtimes.49.started_at', '2026-09-28T10:00:00.000000Z'));
});

test('downtimes are counted over the same 30 days as the uptime', function () {
    $this->travelTo('2026-09-30 12:00');
    $monitor = Monitor::factory()->create();
    MonitorDowntime::factory()->create(['monitor_id' => $monitor->id, 'started_at' => '2026-08-31 23:59', 'ended_at' => '2026-09-01 00:10']);
    MonitorDowntime::factory()->create(['monitor_id' => $monitor->id, 'started_at' => '2026-09-01 00:00', 'ended_at' => '2026-09-01 00:10']);

    actingAs($monitor->user)->get(route('monitors.show', $monitor))
        ->assertInertia(fn (Assert $page) => $page->where('monitor.recent_downtimes_count', 1));
});

test('the edit form is filled in with what was saved', function () {
    $monitor = completeMonitor();

    actingAs($monitor->user)->get(route('monitors.edit', $monitor))->assertInertia(fn (Assert $page) => $page->where('monitor', [
        'id' => $monitor->id,
        'name' => 'Shop',
        'type' => 'website',
        'url' => 'https://shop.example.com',
        'method' => 'POST',
        'enable_content_validation' => true,
        'expected_title' => 'The shop',
        'expected_content' => 'Add to cart',
        'is_active' => true,
        'check_interval' => 120,
        'headers' => [['key' => 'Accept', 'value' => 'text/html']],
        'parameters' => [['key' => 'page', 'value' => '2'], ['key' => 'empty', 'value' => '']],
        'domain_manual_expires_at' => '2026-10-12',
    ]));
});

test('adding, changing and deleting a monitor is confirmed and logged', function () {
    $this->freezeSecond();
    $user = User::factory()->create();

    actingAs($user)->post(route('monitors.store'), validWebsitePayload())->assertInertiaFlash('toast.message', 'Monitor created successfully.');
    $monitor = Monitor::sole();
    $this->travel(1)->minutes();
    actingAs($user)->patch(route('monitors.update', $monitor), validWebsitePayload(['name' => 'Shop']))->assertInertiaFlash('toast.message', 'Monitor updated successfully.');
    actingAs($user)->delete(route('monitors.destroy', $monitor))->assertInertiaFlash('toast.message', 'Monitor deleted successfully.');

    expect(Log::where('category', 'monitor')->oldest('id')->get()->map->only(['level', 'message', 'context'])->all())->toBe([
        ['level' => 'info', 'message' => 'Monitor created', 'context' => ['monitor_id' => $monitor->id, 'monitor_name' => 'Test Monitor', 'monitor_type' => 'website', 'user_id' => $user->id]],
        ['level' => 'info', 'message' => 'Monitor updated', 'context' => ['monitor_id' => $monitor->id, 'monitor_name' => 'Shop', 'changes' => ['name', 'updated_at']]],
        ['level' => 'warning', 'message' => 'Monitor deleted', 'context' => ['monitor_id' => $monitor->id, 'monitor_name' => 'Shop']],
    ]);
});

test('refreshing the menu does not read the history of the page', function (string $routeName) {
    $monitor = completeMonitor();
    DB::enableQueryLog();

    actingAs($monitor->user)->get(route($routeName, $monitor))->assertInertia(function (Assert $page) {
        DB::flushQueryLog();
        $page->reloadOnly('watchlist', fn (Assert $reload) => $reload->has('watchlist', 1)->missing('monitors')->missing('monitor'));
    });

    expect(collect(DB::getQueryLog())->pluck('query')->filter(fn (string $query) => str_contains($query, 'monitor_daily_stats'))->all())->toBe([]);
})->with(['dashboard', 'monitors.index', 'monitors.show']);

test('uptime counts only the days with checks and is rounded down', function () {
    $this->travelTo('2026-09-30 12:00');
    $user = User::factory()->create();
    $monitor = Monitor::factory()->create(['user_id' => $user->id, 'created_at' => '2026-08-01']);
    MonitorDowntime::factory()->create(['monitor_id' => $monitor->id, 'started_at' => '2026-08-20 00:00', 'ended_at' => '2026-08-21 00:00']);
    MonitorDowntime::factory()->create(['monitor_id' => $monitor->id, 'started_at' => '2026-09-28 23:00', 'ended_at' => '2026-09-29 00:00:05']);

    foreach (['2026-08-20', '2026-09-29', '2026-09-30'] as $date) {
        MonitorDailyStat::create(['monitor_id' => $monitor->id, 'date' => $date, 'checks_count' => 10, 'failed_checks_count' => 0, 'response_time_total' => 100]);
    }

    // 5 of the 129600 seconds between the start of the 29th and noon on the 30th.
    actingAs($user)->get(route('monitors.index'))->assertInertia(fn (Assert $page) => $page->where('monitors.0.uptime', 99.99));
    actingAs($user)->get(route('monitors.show', $monitor))->assertInertia(fn (Assert $page) => $page
        ->where('monitor.uptime', 99.99)
        ->where('monitor.recent_downtimes_count', 1)
        ->has('monitor.daily_status', 90)
        ->where('monitor.daily_status.48', ['date' => '2026-08-20', 'status' => 'down']));
});

test('the history covers the last 30 days, today included', function () {
    $this->travelTo('2026-09-30 12:00');
    $monitor = Monitor::factory()->create(['created_at' => '2026-08-01']);
    MonitorDowntime::factory()->create(['monitor_id' => $monitor->id, 'started_at' => '2026-08-31 00:00', 'ended_at' => '2026-08-31 23:00']);
    MonitorDowntime::factory()->create(['monitor_id' => $monitor->id, 'started_at' => '2026-09-01 00:00', 'ended_at' => '2026-09-01 06:00']);

    foreach (['2026-08-31', '2026-09-01'] as $date) {
        MonitorDailyStat::create(['monitor_id' => $monitor->id, 'date' => $date, 'checks_count' => 10, 'failed_checks_count' => 0, 'response_time_total' => 100]);
    }

    actingAs($monitor->user)->get(route('monitors.index'))->assertInertia(fn (Assert $page) => $page
        ->where('monitors.0.uptime', 75)
        ->where('monitors.0.daily_status.0', ['date' => '2026-09-01', 'status' => 'down']));
    actingAs($monitor->user)->get(route('monitors.show', $monitor))->assertInertia(fn (Assert $page) => $page
        ->where('monitor.uptime', 75)
        ->where('monitor.daily_status.0.date', '2026-07-03')
        ->where('monitor.daily_status.59', ['date' => '2026-08-31', 'status' => 'down']));
});

test('uptime starts when the monitor was added and follows an open downtime', function () {
    $this->travelTo('2026-09-30 12:00');
    $user = User::factory()->create();
    $monitor = Monitor::factory()->create(['user_id' => $user->id, 'created_at' => '2026-09-30 08:00']);
    MonitorDowntime::factory()->create(['monitor_id' => $monitor->id, 'started_at' => '2026-09-30 11:00']);
    MonitorDailyStat::create(['monitor_id' => $monitor->id, 'date' => '2026-09-30', 'checks_count' => 10, 'failed_checks_count' => 0, 'response_time_total' => 100]);

    actingAs($user)->get(route('monitors.index'))->assertInertia(fn (Assert $page) => $page->where('monitors.0.uptime', 75));
});

test('a monitor without checks has no uptime', function () {
    $user = User::factory()->create();
    Monitor::factory()->create(['user_id' => $user->id]);

    actingAs($user)->get(route('monitors.index'))->assertInertia(fn (Assert $page) => $page->where('monitors.0.uptime', null));
});

test('the monitor page shows the last response time from before it went down', function () {
    $monitor = Monitor::factory()->create();
    MonitorCheck::factory()->up()->create(['monitor_id' => $monitor->id, 'response_time' => 412, 'checked_at' => now()->subMinutes(2)]);
    MonitorCheck::factory()->down()->create(['monitor_id' => $monitor->id, 'checked_at' => now()->subMinute()]);

    actingAs($monitor->user)->get(route('monitors.show', $monitor))->assertInertia(fn (Assert $page) => $page
        ->where('monitor.last_response_time', 412)
        ->loadDeferredProps(fn (Assert $reload) => $reload->has('responseTimes', 1)->where('responseTimes.0.response_time', 412)));
});

test('pausing from the page saves the same as pausing from the form', function () {
    $user = User::factory()->create();
    [$fromPage, $fromForm] = Monitor::factory()->count(2)
        ->has(MonitorDowntime::factory(), 'downtimes')
        ->create(['user_id' => $user->id, ...validWebsitePayload()]);

    actingAs($user)
        ->from(route('monitors.show', $fromPage))
        ->patch(route('monitors.active.update', $fromPage), ['is_active' => false])
        ->assertRedirect(route('monitors.show', $fromPage))
        ->assertInertiaFlash('toast.message', 'Monitor paused successfully.');
    actingAs($user)->patch(route('monitors.update', $fromForm), validWebsitePayload(['is_active' => false]));

    $saved = fn (Monitor $monitor) => [
        ...$monitor->refresh()->only(['is_active', 'name', 'url', 'headers', 'check_interval']),
        'open_downtimes' => $monitor->downtimes()->whereNull('ended_at')->count(),
        'logs' => Log::byMonitor($monitor->id)->pluck('message')->all(),
    ];

    expect($saved($fromPage))->toBe($saved($fromForm))
        ->and($fromPage->is_active)->toBeFalse()
        ->and($saved($fromPage)['open_downtimes'])->toBe(0);
    Queue::assertNotPushed(CheckMonitorJob::class);
});

test('a resumed monitor is checked right away', function () {
    $monitor = Monitor::factory()->create(['is_active' => false]);

    actingAs($monitor->user)
        ->patch(route('monitors.active.update', $monitor), ['is_active' => true])
        ->assertInertiaFlash('toast.message', 'Monitor resumed successfully.');

    expect($monitor->refresh()->is_active)->toBeTrue();
    Queue::assertPushed(CheckMonitorJob::class, fn (CheckMonitorJob $job) => $job->monitorId === $monitor->id);
});

test('only the owner can pause a monitor', function () {
    $monitor = Monitor::factory()->create();

    actingAs(User::factory()->create())
        ->patch(route('monitors.active.update', $monitor), ['is_active' => false])
        ->assertForbidden();

    expect($monitor->refresh()->is_active)->toBeTrue()
        ->and(Log::sole()->message)->toBe('Unauthorized monitor update attempt');
});

test('pausing needs a yes or no', function (array $payload) {
    $monitor = Monitor::factory()->create();

    actingAs($monitor->user)
        ->patch(route('monitors.active.update', $monitor), $payload)
        ->assertSessionHasErrors('is_active');

    expect($monitor->refresh()->is_active)->toBeTrue();
})->with([
    'missing' => [[]],
    'not a boolean' => [['is_active' => 'maybe']],
]);
