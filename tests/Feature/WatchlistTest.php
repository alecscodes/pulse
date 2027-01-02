<?php

use App\Models\Monitor;
use App\Models\MonitorCheck;
use App\Models\MonitorDowntime;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Inertia\Testing\AssertableInertia as Assert;

use function Pest\Laravel\actingAs;

test('every page lists the monitors of the user, the ones that are down first', function () {
    $user = User::factory()->create();
    $blog = Monitor::factory()->create(['user_id' => $user->id, 'name' => 'Blog', 'is_active' => false]);
    $shop = Monitor::factory()->create(['user_id' => $user->id, 'name' => 'Shop']);
    MonitorDowntime::factory()->create(['monitor_id' => $shop->id]);
    Monitor::factory()->create(['name' => 'Of someone else']);

    actingAs($user)->get(route('profile.edit'))->assertInertia(fn (Assert $page) => $page->where('watchlist', [
        ['id' => $shop->id, 'name' => 'Shop', 'status' => 'down'],
        ['id' => $blog->id, 'name' => 'Blog', 'status' => 'paused'],
    ]));
});

test('nothing about monitors is shown before login', function () {
    Monitor::factory()->create();

    $this->get(route('login'))->assertInertia(fn (Assert $page) => $page
        ->where('watchlist', [])
        ->where('digestHour', null));
});

test('only administrators get the hour of the summary', function () {
    configureTelegram();

    actingAs(User::factory()->create(['is_admin' => true]))
        ->get(route('profile.edit'))
        ->assertInertia(fn (Assert $page) => $page->where('digestHour', 9));

    $this->flushSession();

    actingAs(User::factory()->create(['is_admin' => false]))
        ->get(route('profile.edit'))
        ->assertInertia(fn (Assert $page) => $page->where('digestHour', null));
});

test('no summary is promised before Telegram is set up', function () {
    actingAs(User::factory()->create(['is_admin' => true]))
        ->get(route('profile.edit'))
        ->assertInertia(fn (Assert $page) => $page->where('digestHour', null));
});

test('the list does not run queries for every monitor', function () {
    $user = User::factory()->create();
    $countQueries = function () use ($user) {
        DB::flushQueryLog();
        DB::enableQueryLog();
        actingAs($user)->get(route('profile.edit'))->assertSuccessful();

        return count(DB::getQueryLog());
    };

    Monitor::factory()->has(MonitorCheck::factory(), 'checks')->create(['user_id' => $user->id]);
    $single = $countQueries();
    Monitor::factory()->count(10)->has(MonitorCheck::factory(), 'checks')->create(['user_id' => $user->id]);

    expect($countQueries())->toBe($single);
});
