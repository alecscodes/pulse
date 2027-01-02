<?php

use App\Models\Log;
use App\Models\Monitor;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia as Assert;

uses(RefreshDatabase::class);

beforeEach(function () {
    $this->user = User::factory()->admin()->create();
    $this->actingAs($this->user);
    $this->withoutVite();
});

test('index returns logs page for authenticated user', function () {
    Log::factory()->count(5)->create();

    $response = $this->get('/logs');

    $response->assertSuccessful();
    $response->assertInertia(fn ($page) => $page
        ->component('Logs/Index')
        ->has('logs.data', 5)
        ->has('categories')
        ->has('levels')
    );
});

test('index filters logs by category', function () {
    Log::factory()->create(['category' => 'monitor']);
    Log::factory()->create(['category' => 'api']);
    Log::factory()->create(['category' => 'monitor']);

    $response = $this->get('/logs?category=monitor');

    $response->assertSuccessful();
    $response->assertInertia(fn ($page) => $page
        ->component('Logs/Index')
        ->has('logs.data', 2)
        ->where('filters.category', 'monitor')
    );
});

test('index filters logs by level', function () {
    Log::factory()->create(['level' => 'error']);
    Log::factory()->create(['level' => 'info']);
    Log::factory()->create(['level' => 'error']);

    $response = $this->get('/logs?level=error');

    $response->assertSuccessful();
    $response->assertInertia(fn ($page) => $page
        ->component('Logs/Index')
        ->has('logs.data', 2)
        ->where('filters.level', 'error')
    );
});

test('index filters logs by user', function () {
    $otherUser = User::factory()->create();
    Log::factory()->create(['user_id' => $this->user->id]);
    Log::factory()->create(['user_id' => $otherUser->id]);
    Log::factory()->create(['user_id' => $this->user->id]);

    $response = $this->get('/logs?user_id='.$this->user->id);

    $response->assertSuccessful();
    $response->assertInertia(fn ($page) => $page
        ->component('Logs/Index')
        ->has('logs.data', 2)
        ->where('filters.user_id', $this->user->id)
    );
});

test('index filters logs by monitor', function () {
    $monitor = Monitor::factory()->create(['user_id' => $this->user->id]);
    Log::factory()->create(['context' => ['monitor_id' => $monitor->id]]);
    Log::factory()->create(['context' => ['monitor_id' => $monitor->id]]);
    Log::factory()->create(['context' => ['other' => 'data']]);

    $response = $this->get('/logs?monitor_id='.$monitor->id);

    $response->assertSuccessful();
    $response->assertInertia(fn ($page) => $page
        ->component('Logs/Index')
        ->has('logs.data', 2)
        ->where('filters.monitor_id', $monitor->id)
    );
});

test('index searches logs by message', function () {
    Log::factory()->create(['message' => 'Test error message']);
    Log::factory()->create(['message' => 'Another message']);
    Log::factory()->create(['message' => 'Test success message']);

    $response = $this->get('/logs?search=Test');

    $response->assertSuccessful();
    $response->assertInertia(fn ($page) => $page
        ->component('Logs/Index')
        ->has('logs.data', 2)
        ->where('filters.search', 'Test')
    );
});

test('index filters logs by date range', function () {
    Log::factory()->create(['created_at' => now()->subDays(5)]);
    Log::factory()->create(['created_at' => now()->subDays(2)]);
    Log::factory()->create(['created_at' => now()->subDays(10)]);

    $dateFrom = now()->subDays(3)->format('Y-m-d\TH:i');
    $dateTo = now()->format('Y-m-d\TH:i');

    $response = $this->get("/logs?date_from={$dateFrom}&date_to={$dateTo}");

    $response->assertSuccessful();
    $response->assertInertia(fn ($page) => $page
        ->component('Logs/Index')
        ->has('logs.data', 1)
    );
});

test('destroy deletes logs matching filters', function () {
    Log::factory()->create(['category' => 'monitor', 'level' => 'error']);
    Log::factory()->create(['category' => 'monitor', 'level' => 'info']);
    Log::factory()->create(['category' => 'api', 'level' => 'error']);

    $response = $this->delete('/logs', [
        'category' => 'monitor',
        'level' => 'error',
    ]);

    $response->assertRedirect('/logs');
    // Should have 2 remaining logs (1 monitor/info + 1 api/error) + 1 deletion log
    $this->assertDatabaseCount('logs', 3);
    $this->assertDatabaseMissing('logs', [
        'category' => 'monitor',
        'level' => 'error',
        'message' => 'Monitor check failed', // Original log message
    ]);
});

test('destroy deletes all logs when no filters', function () {
    Log::factory()->count(5)->create();

    $response = $this->delete('/logs');

    $response->assertRedirect('/logs');
    // Should have 0 original logs, but 1 deletion log
    $this->assertDatabaseCount('logs', 1);
    $this->assertDatabaseHas('logs', [
        'message' => 'Logs deleted',
    ]);
});

test('search is case-insensitive and treats wildcards as plain text', function (string $search, int $expected) {
    Log::factory()->create(['message' => 'SSL connection failed']);
    Log::factory()->create(['message' => 'Load at 100% on web_1|a']);
    Log::factory()->create(['message' => 'Load at 1000 on web-1']);

    $this->get('/logs?'.http_build_query(['search' => $search]))
        ->assertInertia(fn ($page) => $page->has('logs.data', $expected));
})->with([
    ['ssl CONNECTION', 1],
    ['100%', 1],
    ['web_1', 1],
    ['1|a', 1],
    ['SSL.*failed', 0],
]);

test('only administrators can see and delete logs', function () {
    Log::factory()->create();
    $this->actingAs(User::factory()->create());

    $this->get('/logs')->assertForbidden();
    $this->delete('/logs')->assertForbidden();

    expect(Log::where('message', '!=', 'Logs deleted')->exists())->toBeTrue();
});

test('long values are cut to fit their columns', function () {
    $this->withHeader('User-Agent', str_repeat('é', 400))->delete('/logs');

    $log = Log::where('message', 'Logs deleted')->sole();
    expect(mb_strlen($log->user_agent))->toBeLessThanOrEqual(255);
});

test('the page lists the logs with their details, 50 at a time, the latest first', function () {
    $this->travelTo('2026-09-30 12:00');
    $admin = $this->user;
    $monitor = Monitor::factory()->create(['name' => 'Shop']);
    Log::factory()->count(50)->create(['category' => 'auth', 'user_id' => null, 'created_at' => '2026-09-29 12:00']);
    $latest = Log::factory()->create([
        'level' => 'error', 'category' => 'monitor', 'message' => 'Monitor downtime started', 'context' => ['monitor_id' => $monitor->id],
        'user_id' => $admin->id, 'ip_address' => '192.0.2.1', 'user_agent' => 'Browser', 'created_at' => '2026-09-30 11:00',
    ]);

    $this->get(route('logs.index'))->assertInertia(fn (Assert $page) => $page
        ->has('logs.data', 50)
        ->where('logs.total', 51)
        ->where('logs.data.0', [
            'id' => $latest->id,
            'level' => 'error',
            'category' => 'monitor',
            'message' => 'Monitor downtime started',
            'context' => ['monitor_id' => $monitor->id],
            'user' => ['id' => $admin->id, 'name' => $admin->name, 'email' => $admin->email],
            'ip_address' => '192.0.2.1',
            'user_agent' => 'Browser',
            'created_at' => '2026-09-30T11:00:00+00:00',
        ])
        ->where('categories', ['auth', 'monitor'])
        ->where('monitors', [['id' => $monitor->id, 'name' => 'Shop']])
        ->where('users', [['id' => $admin->id, 'name' => $admin->name, 'email' => $admin->email]]));

    $this->get(route('logs.index', ['monitor_id' => $monitor->id, 'user_id' => $admin->id, 'level' => 'error']))
        ->assertInertia(fn (Assert $page) => $page->where('logs.total', 1)->where('filters', ['level' => 'error', 'monitor_id' => $monitor->id, 'user_id' => $admin->id]));
});

test('deleting logs is confirmed and logged', function (int $count, string $message) {
    Log::factory()->count($count)->create(['category' => 'auth']);
    Log::factory()->create(['category' => 'system']);

    $this->delete(route('logs.destroy'), ['category' => 'auth'])->assertInertiaFlash('toast.message', $message);

    expect(Log::latest('id')->first()->only(['level', 'message', 'context']))->toBe([
        'level' => 'warning', 'message' => 'Logs deleted', 'context' => ['deleted_count' => $count, 'filters_applied' => ['category' => 'auth']],
    ]);
})->with([[1, '1 log deleted successfully.'], [2, '2 logs deleted successfully.']]);
