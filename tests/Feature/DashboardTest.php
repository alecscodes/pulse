<?php

use App\Models\Monitor;
use App\Models\MonitorCheck;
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
    $up = Monitor::factory()->create(['user_id' => $user->id, 'domain_name' => 'example.com', 'domain_expires_at' => today()->addDays(10)]);
    $down = Monitor::factory()->create(['user_id' => $user->id, 'domain_name' => 'example.com', 'domain_expires_at' => today()->addDays(10)]);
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
        ->where('stats.expiring_domains', 1)
        ->has('downMonitors', 1)
        ->has('domains', 1));
});
