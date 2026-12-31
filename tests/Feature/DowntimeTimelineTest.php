<?php

use App\Jobs\CheckMonitorJob;
use App\Models\Log;
use App\Models\Monitor;
use App\Models\MonitorCheck;
use App\Models\MonitorDowntime;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Sleep;
use Inertia\Testing\AssertableInertia as Assert;

use function Pest\Laravel\actingAs;

beforeEach(function () {
    $this->travelTo('2026-09-23 10:01:00');
    Sleep::fake();
    configureTelegram();
    config(['queue.default' => 'database']);

    $this->siteStatus = 503;
    $this->telegramStatus = 200;

    Http::fake([
        'site.test*' => fn () => Http::response('Body', $this->siteStatus),
        'api.telegram.org/*' => fn () => Http::response(['ok' => true], $this->telegramStatus),
        '*' => Http::response('OK'),
    ]);

    $this->monitor = Monitor::factory()->create(['type' => 'website', 'url' => 'https://site.test', 'method' => 'GET', 'name' => 'Booking']);
    MonitorCheck::factory()->up()->create(['monitor_id' => $this->monitor->id, 'response_time' => 142, 'checked_at' => '2026-09-23 10:00:00']);
});

/**
 * Run the queued jobs at each of the times.
 */
function workAt(string ...$times): void
{
    foreach ($times as $time) {
        test()->travelTo("2026-09-23 {$time}");
        test()->artisan('queue:work', ['--once' => true, '--sleep' => 0])->assertSuccessful();
    }
}

/**
 * Let the monitor fail until the downtime is confirmed, at 10:01:09.
 */
function goDown(): void
{
    CheckMonitorJob::dispatch(test()->monitor->id);
    workAt('10:01:00', '10:01:03', '10:01:06', '10:01:09');
}

/**
 * The steps the monitor page shows.
 *
 * @return list<array<string, mixed>>
 */
function shownSteps(): array
{
    return actingAs(test()->monitor->user)
        ->get(route('monitors.show', test()->monitor))
        ->inertiaProps('lastDowntime.steps');
}

test('a downtime is told step by step while it lasts', function () {
    goDown();
    workAt('10:12:00', '10:23:00');

    expect(shownSteps())->toBe([
        ['type' => 'up', 'title' => 'Last good answer', 'detail' => '142 ms', 'at' => '2026-09-23T10:00:00.000000Z'],
        ['type' => 'down', 'title' => 'First failed check', 'detail' => 'HTTP 503', 'at' => '2026-09-23T10:01:00.000000Z'],
        ['type' => 'down', 'title' => 'Confirmed down', 'detail' => '4 failed checks in a row', 'at' => '2026-09-23T10:01:09.000000Z'],
        ['type' => 'message', 'title' => 'Alert sent on Telegram', 'detail' => null, 'at' => '2026-09-23T10:01:09.000000Z'],
        ['type' => 'message', 'title' => 'Reminder sent on Telegram', 'detail' => '2 times', 'at' => '2026-09-23T10:23:00.000000Z'],
        ['type' => 'down', 'title' => 'Still down', 'detail' => 'HTTP 503', 'at' => '2026-09-23T10:23:00.000000Z'],
    ]);
});

test('the last steps are the recovery and its message', function () {
    goDown();
    $this->siteStatus = 200;
    workAt('10:15:00');

    expect(array_slice(shownSteps(), -2))->toBe([
        ['type' => 'up', 'title' => 'Back up', 'detail' => 'After 14 minutes', 'at' => '2026-09-23T10:15:00.000000Z'],
        ['type' => 'message', 'title' => 'Recovery sent on Telegram', 'detail' => null, 'at' => '2026-09-23T10:15:00.000000Z'],
    ]);
});

test('a message that was not delivered is not a step', function () {
    $this->telegramStatus = 400;
    goDown();

    expect(array_column(shownSteps(), 'title'))->toBe(['Last good answer', 'First failed check', 'Confirmed down']);
});

test('a recovery message that was late shows when it was delivered', function () {
    goDown();
    $this->siteStatus = 200;
    $this->telegramStatus = 400;
    workAt('10:15:00');
    expect(last(shownSteps())['title'])->toBe('Back up');

    $this->telegramStatus = 200;
    workAt('10:16:00');

    expect(last(shownSteps()))->toBe(['type' => 'message', 'title' => 'Recovery sent on Telegram', 'detail' => null, 'at' => '2026-09-23T10:16:00.000000Z'])
        ->and(last(telegramMessages()))->toBe('✅ The website https://site.test is back up. ⏰ It was down for approximately 00:14:00.');
});

test('a late recovery message is tried again only when it was not delivered', function () {
    goDown();
    $this->siteStatus = 200;
    $this->telegramStatus = 400;
    workAt('10:15:00');
    expect(DB::table('jobs')->count())->toBe(1);

    workAt('10:16:00');
    expect(DB::table('jobs')->value('available_at'))->toBe(now()->addMinutes(1)->timestamp);

    $this->telegramStatus = 200;
    workAt('10:17:00');
    expect(DB::table('jobs')->count())->toBe(0);
});

test('a downtime that ended without an answer is not shown as a recovery', function () {
    goDown();
    $this->travelTo('2026-09-23 10:05:00');
    actingAs($this->monitor->user)->patch(route('monitors.active.update', $this->monitor), ['is_active' => false]);

    expect(last(shownSteps()))->toBe(['type' => 'up', 'title' => 'Downtime ended', 'detail' => 'After 4 minutes', 'at' => '2026-09-23T10:05:00.000000Z']);
});

test('start and end stay when the checks and logs were cleaned up', function () {
    goDown();
    $this->siteStatus = 200;
    workAt('10:15:00');
    MonitorCheck::query()->delete();
    Log::query()->delete();

    expect(shownSteps())->toBe([
        ['type' => 'down', 'title' => 'First failed check', 'detail' => null, 'at' => '2026-09-23T10:01:00.000000Z'],
        ['type' => 'down', 'title' => 'Confirmed down', 'detail' => null, 'at' => '2026-09-23T10:01:09.000000Z'],
        ['type' => 'up', 'title' => 'Downtime ended', 'detail' => 'After 14 minutes', 'at' => '2026-09-23T10:15:00.000000Z'],
    ]);
});

test('messages about another downtime are left out', function () {
    MonitorDowntime::factory()->create(['id' => 999, 'started_at' => '2026-09-23 10:01:00']);
    Log::factory()->create(['category' => 'monitor', 'message' => 'Reminder sent on Telegram', 'context' => ['downtime_id' => 999], 'created_at' => '2026-09-23 10:01:05']);
    goDown();

    expect(array_column(shownSteps(), 'title'))->not->toContain('Reminder sent on Telegram');
});

test('a monitor that was never down has no timeline', function () {
    actingAs($this->monitor->user)
        ->get(route('monitors.show', $this->monitor))
        ->assertInertia(fn (Assert $page) => $page->where('lastDowntime', null));
});
