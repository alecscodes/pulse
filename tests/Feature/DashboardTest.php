<?php

use App\Enums\DomainStatus;
use App\Enums\SslStatus;
use App\Models\Monitor;
use App\Models\MonitorCheck;
use App\Models\MonitorDailyStat;
use App\Models\MonitorDowntime;
use App\Models\User;
use Inertia\Testing\AssertableInertia as Assert;

test('guests are redirected to the login page', function () {
    $response = $this->get(route('dashboard'));
    $response->assertRedirect(route('login'));
});

test('authenticated users can visit the dashboard', function () {
    $user = User::factory()->create();
    $this->actingAs($user);

    $response = $this->get(route('dashboard'));
    $response->assertStatus(200);
});

test('up, down, paused and pending monitors are counted separately', function () {
    $user = User::factory()->create();
    $up = Monitor::factory()->create(['user_id' => $user->id]);
    $down = Monitor::factory()->create(['user_id' => $user->id]);
    MonitorCheck::factory()->up()->create(['monitor_id' => $up->id]);
    MonitorCheck::factory()->down()->create(['monitor_id' => $down->id]);
    MonitorDowntime::factory()->create(['monitor_id' => $down->id, 'ended_at' => null]);
    Monitor::factory()->count(2)->create(['user_id' => $user->id, 'is_active' => false]);
    Monitor::factory()->create(['user_id' => $user->id]);
    Monitor::factory()->create();

    $this->actingAs($user)->get(route('dashboard'))->assertInertia(fn (Assert $page) => $page
        ->where('stats.total_monitors', 5)
        ->where('stats.up_monitors', 1)
        ->where('stats.down_monitors', 1)
        ->where('stats.paused_monitors', 2)
        ->where('stats.pending_monitors', 1)
        ->has('monitors', 5));
});

test('the latest downtime comes first, with its error', function () {
    $this->travelTo('2026-09-30 12:00');
    $user = User::factory()->create();
    $shop = Monitor::factory()->create(['user_id' => $user->id, 'name' => 'Shop']);
    $booking = Monitor::factory()->create(['user_id' => $user->id, 'name' => 'Booking']);
    Monitor::factory()->count(6)->create(['user_id' => $user->id]);
    MonitorDowntime::factory()->create(['monitor_id' => $shop->id, 'started_at' => '2026-09-30 09:00']);
    MonitorDowntime::factory()->create(['monitor_id' => $booking->id, 'started_at' => '2026-09-30 11:46']);
    MonitorCheck::factory()->down()->create(['monitor_id' => $booking->id, 'error_message' => 'HTTP 503']);

    $this->actingAs($user)->get(route('dashboard'))->assertInertia(fn (Assert $page) => $page
        ->has('monitors', 6)
        ->has('monitors.0.daily_status', 30)
        ->where('monitors.0', fn ($shown) => $shown->except('daily_status')->all() === [
            'id' => $booking->id,
            'name' => 'Booking',
            'url' => $booking->url,
            'status' => 'down',
            'error_message' => 'HTTP 503',
            'down_since' => '2026-09-30T11:46:00.000000Z',
            'uptime' => null,
        ])
        ->where('monitors.1.name', 'Shop')
        ->where('monitors.2.down_since', null));
});

test('domains and certificates that expire next are listed once, the nearest first', function () {
    $this->travelTo('2026-09-30 12:00');
    $user = User::factory()->create();
    $shop = Monitor::factory()->create([
        'user_id' => $user->id, 'url' => 'https://shop.example.com', 'created_at' => '2026-09-02',
        'domain_name' => 'example.com', 'domain_expires_at' => '2026-10-12', 'ssl_expires_at' => '2026-10-06 12:00',
    ]);
    Monitor::factory()->create([
        'user_id' => $user->id, 'url' => 'https://shop.example.com/cart', 'created_at' => '2026-09-01',
        'domain_name' => 'example.com', 'domain_expires_at' => '2026-10-12', 'ssl_expires_at' => '2026-10-06 12:00',
    ]);
    $lapsed = Monitor::factory()->create([
        'user_id' => $user->id, 'created_at' => '2026-09-01',
        'domain_name' => 'example.org', 'domain_status' => DomainStatus::Expired, 'domain_expires_at' => '2027-09-01',
    ]);
    Monitor::factory()->create(['user_id' => $user->id, 'is_active' => false, 'domain_name' => 'paused.com', 'domain_expires_at' => '2026-10-01']);

    $this->actingAs($user)->get(route('dashboard'))->assertInertia(fn (Assert $page) => $page->where('renewals', [
        ['monitor_id' => $lapsed->id, 'type' => 'Domain', 'name' => 'example.org', 'days' => -1],
        ['monitor_id' => $shop->id, 'type' => 'Certificate', 'name' => 'shop.example.com', 'days' => 6],
        ['monitor_id' => $shop->id, 'type' => 'Domain', 'name' => 'example.com', 'days' => 12],
    ]));
});

test('a certificate that is not valid comes first among the renewals', function () {
    $this->travelTo('2026-09-30 12:00');
    $user = User::factory()->create();
    $expired = Monitor::factory()->create(['user_id' => $user->id, 'url' => 'https://old.example.com', 'ssl_status' => SslStatus::Expired, 'ssl_expires_at' => '2026-09-28 12:00']);
    $wrongHost = Monitor::factory()->create(['user_id' => $user->id, 'url' => 'https://shop.example.com', 'ssl_status' => SslStatus::Invalid, 'ssl_expires_at' => '2027-09-28 12:00']);

    $this->actingAs($user)->get(route('dashboard'))->assertInertia(fn (Assert $page) => $page->where('renewals', [
        ['monitor_id' => $wrongHost->id, 'type' => 'Certificate', 'name' => 'shop.example.com', 'days' => null],
        ['monitor_id' => $expired->id, 'type' => 'Certificate', 'name' => 'old.example.com', 'days' => -2],
    ]));
});

test('monitors that share a domain or a host list the nearest date', function () {
    $this->travelTo('2026-09-30 12:00');
    $user = User::factory()->create();
    $soon = Monitor::factory()->create([
        'user_id' => $user->id, 'url' => 'https://shop.example.de:8443', 'created_at' => '2026-09-01', 'domain_name' => 'example.de',
        'domain_expires_at' => '2026-10-05', 'ssl_status' => SslStatus::Invalid, 'ssl_expires_at' => '2027-09-01 12:00',
    ]);
    Monitor::factory()->create([
        'user_id' => $user->id, 'url' => 'https://shop.example.de', 'created_at' => '2026-09-02', 'domain_name' => 'example.de',
        'domain_expires_at' => '2027-07-27', 'ssl_status' => SslStatus::Valid, 'ssl_expires_at' => '2026-12-01 12:00',
    ]);

    $this->actingAs($user)->get(route('dashboard'))->assertInertia(fn (Assert $page) => $page->where('renewals', [
        ['monitor_id' => $soon->id, 'type' => 'Certificate', 'name' => 'shop.example.de', 'days' => null],
        ['monitor_id' => $soon->id, 'type' => 'Domain', 'name' => 'example.de', 'days' => 5],
    ]));
});

test('a downtime that has lasted for days is still listed', function () {
    $this->travelTo('2026-09-30 12:00');
    $monitor = Monitor::factory()->create();
    $downtime = MonitorDowntime::factory()->create(['monitor_id' => $monitor->id, 'started_at' => '2026-09-27 12:00']);

    $this->actingAs($monitor->user)->get(route('dashboard'))->assertInertia(fn (Assert $page) => $page
        ->has('recentDowntimes', 1)
        ->where('recentDowntimes.0.id', $downtime->id));
});

test('the average uptime is rounded down, so a downtime never reads as 100%', function () {
    $this->travelTo('2026-09-30 00:00');
    $user = User::factory()->create();
    $monitors = Monitor::factory()->count(3)->create(['user_id' => $user->id, 'created_at' => '2026-09-01']);

    foreach ($monitors as $monitor) {
        MonitorDailyStat::create(['monitor_id' => $monitor->id, 'date' => '2026-09-29', 'checks_count' => 10, 'failed_checks_count' => 0, 'response_time_total' => 100]);
    }

    MonitorDowntime::factory()->create(['monitor_id' => $monitors[0]->id, 'started_at' => '2026-09-29 10:00:00', 'ended_at' => '2026-09-29 10:00:05']);

    $this->actingAs($user)->get(route('dashboard'))->assertInertia(fn (Assert $page) => $page->where('stats.uptime', 99.99));
});

test('only the next 4 renewals and the latest 5 downtimes are listed', function () {
    $this->travelTo('2026-09-30 12:00');
    $user = User::factory()->create();

    foreach (range(1, 6) as $number) {
        $monitor = Monitor::factory()->create(['user_id' => $user->id, 'domain_name' => "example{$number}.com", 'domain_expires_at' => now()->addDays($number)]);
        MonitorDowntime::factory()->create(['monitor_id' => $monitor->id, 'started_at' => now()->subHours($number)]);
    }

    $this->actingAs($user)->get(route('dashboard'))->assertInertia(fn (Assert $page) => $page
        ->where('renewals', fn ($renewals) => $renewals->pluck('days')->all() === [1, 2, 3, 4])
        ->where('recentDowntimes', fn ($downtimes) => $downtimes->pluck('started_at')->all() === [
            '2026-09-30T11:00:00.000000Z', '2026-09-30T10:00:00.000000Z', '2026-09-30T09:00:00.000000Z', '2026-09-30T08:00:00.000000Z', '2026-09-30T07:00:00.000000Z',
        ]));
});

test('downtimes of the last 24 hours are listed, the latest first', function () {
    $this->travelTo('2026-09-30 12:00');
    $user = User::factory()->create();
    $shop = Monitor::factory()->create(['user_id' => $user->id, 'name' => 'Shop']);
    $downtime = fn (Monitor $monitor, string $startedAt, ?string $endedAt, ?int $duration) => MonitorDowntime::factory()->create([
        'monitor_id' => $monitor->id, 'started_at' => $startedAt, 'ended_at' => $endedAt, 'duration_seconds' => $duration,
    ]);
    $downtime($shop, '2026-09-29 11:00', '2026-09-29 11:59', 3540);
    $long = $downtime($shop, '2026-09-29 11:00', '2026-09-29 12:01', 3660);
    $open = $downtime($shop, '2026-09-30 11:00', null, null);
    $downtime(Monitor::factory()->create(), '2026-09-30 11:00', null, null);

    $this->actingAs($user)->get(route('dashboard'))->assertInertia(fn (Assert $page) => $page->where('recentDowntimes', [
        ['id' => $open->id, 'monitor_id' => $shop->id, 'monitor_name' => 'Shop', 'started_at' => '2026-09-30T11:00:00.000000Z', 'ended_at' => null, 'duration_seconds' => null],
        ['id' => $long->id, 'monitor_id' => $shop->id, 'monitor_name' => 'Shop', 'started_at' => '2026-09-29T11:00:00.000000Z', 'ended_at' => '2026-09-29T12:01:00.000000Z', 'duration_seconds' => 3660],
    ]));
});

test('uptime is the average of the monitors that were checked', function () {
    $this->travelTo('2026-09-30 00:00');
    $user = User::factory()->create();
    $monitors = Monitor::factory()->count(3)->create(['user_id' => $user->id, 'created_at' => '2026-09-01']);

    foreach ($monitors->take(2) as $monitor) {
        MonitorDailyStat::create(['monitor_id' => $monitor->id, 'date' => '2026-09-29', 'checks_count' => 10, 'failed_checks_count' => 0, 'response_time_total' => 100]);
    }

    MonitorDowntime::factory()->create(['monitor_id' => $monitors[0]->id, 'started_at' => '2026-09-29 00:00', 'ended_at' => '2026-09-29 12:00']);

    $this->actingAs($user)->get(route('dashboard'))->assertInertia(fn (Assert $page) => $page->where('stats.uptime', 75));
});

test('response times are averaged over the monitors for every 10 minutes', function () {
    $this->travelTo('2026-09-30 12:00');
    $user = User::factory()->create();
    [$shop, $blog] = Monitor::factory()->count(2)->create(['user_id' => $user->id]);
    $answer = fn (Monitor $monitor, string $checkedAt, int $responseTime) => MonitorCheck::factory()->up()->create([
        'monitor_id' => $monitor->id, 'checked_at' => $checkedAt, 'response_time' => $responseTime,
    ]);
    $answer($shop, '2026-09-29 11:59', 900);
    $answer($shop, '2026-09-30 11:40', 100);
    $answer($blog, '2026-09-30 11:49', 201);
    $answer($shop, '2026-09-30 11:50', 300);
    $answer(Monitor::factory()->create(), '2026-09-30 11:50', 900);
    MonitorCheck::factory()->down()->create(['monitor_id' => $shop->id, 'checked_at' => '2026-09-30 11:55']);

    $this->actingAs($user)->get(route('dashboard'))->assertInertia(fn (Assert $page) => $page
        ->missing('responseTimes')
        ->loadDeferredProps(fn (Assert $reload) => $reload->where('responseTimes', [
            ['at' => '2026-09-30T11:40:00.000000Z', 'response_time' => 151],
            ['at' => '2026-09-30T11:50:00.000000Z', 'response_time' => 300],
        ])));
});
