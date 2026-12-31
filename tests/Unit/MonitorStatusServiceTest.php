<?php

use App\Jobs\CheckMonitorJob;
use App\Jobs\SendMonitorRecoveryJob;
use App\Models\Log;
use App\Models\Monitor;
use App\Models\MonitorCheck;
use App\Models\MonitorDowntime;
use App\Services\MonitorStatusService;
use App\Services\NextCheck;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Sleep;

beforeEach(function () {
    $this->travelTo('2026-09-23 03:00');
    Sleep::fake();
    configureTelegram();

    $this->siteStatus = 500;
    $this->telegramStatus = 200;
    $this->isOnline = true;

    Http::fake([
        'site.test*' => fn () => Http::response('Body', $this->siteStatus),
        'api.telegram.org/*' => fn () => Http::response(['ok' => true], $this->telegramStatus),
        '*' => fn () => $this->isOnline ? Http::response('OK') : Http::failedConnection()(...func_get_args()),
    ]);

    $this->monitor = Monitor::factory()->create(['type' => 'website', 'url' => 'https://site.test', 'method' => 'GET']);
    $this->service = app(MonitorStatusService::class);
});

/**
 * Check the monitor until its failure is confirmed.
 */
function confirmFailure(): NextCheck
{
    $next = new NextCheck(0);

    for ($check = 1; $check <= 4; $check++) {
        $next = test()->service->check(test()->monitor, $next->failures, $next->failingSince);
        test()->travel(3)->seconds();
    }

    return $next;
}

test('if internet is down failed checks are ignored and logged once', function () {
    $this->isOnline = false;

    expect($this->service->check($this->monitor))->toBeNull()
        ->and($this->service->check($this->monitor))->toBeNull()
        ->and(MonitorCheck::count())->toBe(0)
        ->and(MonitorDowntime::count())->toBe(0)
        ->and(Log::where('message', 'like', '%offline%')->count())->toBe(1);
});

test('if monitor is up connectivity is not even checked', function () {
    $this->siteStatus = 200;

    expect($this->service->check($this->monitor))->toBeNull()
        ->and(MonitorCheck::sole()->status)->toBe('up')
        ->and(telegramMessages())->toBeEmpty();

    Http::assertSentCount(1);
});

test('if monitor is down should check again after 3 seconds', function () {
    $next = $this->service->check($this->monitor);

    expect($next->delay)->toBe(3)
        ->and($next->failures)->toBe(1)
        ->and(MonitorDowntime::count())->toBe(0);

    $this->siteStatus = 200;

    expect($this->service->check($this->monitor, $next->failures, $next->failingSince))->toBeNull()
        ->and(telegramMessages())->toBeEmpty();
});

test('if monitor is down should send notification, at any hour', function () {
    confirmFailure();

    $downtime = MonitorDowntime::sole();

    expect($downtime->started_at->toDateTimeString())->toBe('2026-09-23 03:00:00')
        ->and($downtime->last_notification_at)->not->toBeNull()
        ->and(telegramMessages())->toBe(['⚠️ The website https://site.test appears to be down.']);
});

test('if monitor is down and already notified should not send notification again', function () {
    confirmFailure();
    $this->travel(9)->minutes();
    $this->service->check($this->monitor);

    expect(telegramMessages())->toHaveCount(1);
});

test('if monitor is down and passed 10 minutes should send notification again', function () {
    confirmFailure();
    $this->travel(11)->minutes();
    $this->service->check($this->monitor);

    expect(telegramMessages())->toHaveCount(2)
        ->and(telegramMessages()[1])->toContain('is still down');
});

test('an alert Telegram refused is sent again a minute later', function () {
    $this->telegramStatus = 400;
    confirmFailure();
    expect(MonitorDowntime::sole()->last_notification_at)->toBeNull();

    $this->telegramStatus = 200;
    $this->travel(61)->seconds();
    $this->service->check($this->monitor);

    expect(telegramMessages())->toHaveCount(2)
        ->and(telegramMessages()[1])->toContain('appears to be down')
        ->and(MonitorDowntime::sole()->last_notification_at)->not->toBeNull();
});

test('if monitor comes back up should send notification once', function () {
    confirmFailure();
    $this->siteStatus = 200;

    $this->service->check($this->monitor);
    $this->service->check($this->monitor);

    expect(MonitorDowntime::sole()->ended_at)->not->toBeNull()
        ->and(telegramMessages())->toHaveCount(2)
        ->and(telegramMessages()[1])->toContain('is back up');
});

test('a recovery message that fails is queued', function () {
    Queue::fake();
    confirmFailure();
    $this->siteStatus = 200;
    $this->telegramStatus = 400;

    $this->service->check($this->monitor);

    Queue::assertPushed(SendMonitorRecoveryJob::class, fn ($job) => $job->downtime->is(MonitorDowntime::sole()));
});

test('a monitor that stays down is checked less often', function () {
    expect(confirmFailure()->delay)->toBe(5);

    $this->travel(10)->minutes();
    expect($this->service->check($this->monitor)->delay)->toBe(15);

    $this->travel(2)->hours();
    expect($this->service->check($this->monitor)->delay)->toBe(45);
});

test('monitors:check queues one job for every due monitor', function () {
    Queue::fake();
    $recent = Monitor::factory()->create(['check_interval' => 300]);
    MonitorCheck::factory()->up()->create(['monitor_id' => $recent->id, 'checked_at' => now()->subMinutes(2)]);
    $due = Monitor::factory()->create(['check_interval' => 300]);
    MonitorCheck::factory()->up()->create(['monitor_id' => $due->id, 'checked_at' => now()->subSeconds(295)]);
    Monitor::factory()->create(['is_active' => false]);

    $this->artisan('monitors:check')->assertSuccessful();
    $this->artisan('monitors:check')->assertSuccessful();

    expect(Queue::pushed(CheckMonitorJob::class)->pluck('monitorId')->all())->toBe([$this->monitor->id, $due->id]);
});

test('the job schedules its own next check while the monitor is down', function () {
    config(['queue.default' => 'database']);

    app()->call([new CheckMonitorJob($this->monitor->id), 'handle']);
    CheckMonitorJob::dispatch($this->monitor->id);

    $this->assertDatabaseCount('jobs', 1);
    $this->assertDatabaseHas('jobs', ['available_at' => now()->addSeconds(3)->timestamp]);
});

test('on the sync queue a failure is confirmed at once and then left to the scheduler', function () {
    CheckMonitorJob::dispatchSync($this->monitor->id);

    expect(MonitorCheck::count())->toBe(4)
        ->and(MonitorDowntime::count())->toBe(1)
        ->and(telegramMessages())->toHaveCount(1);
});

test('the job ignores monitors that were deleted or paused', function () {
    $this->monitor->update(['is_active' => false]);

    CheckMonitorJob::dispatchSync($this->monitor->id);
    CheckMonitorJob::dispatchSync(999);

    expect(MonitorCheck::count())->toBe(0);
});

test('the job may run longer than the slowest check but not longer than retry_after', function () {
    $timeout = (new CheckMonitorJob(1))->timeout;

    expect($timeout)->toBeGreaterThan(30 + 45 + 5 + 35)
        ->and(config('queue.connections.database.retry_after'))->toBeGreaterThan($timeout);
});
