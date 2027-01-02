<?php

use App\Models\Monitor;
use App\Models\User;

test('input that no form sends is turned away without an error in the log', function (string $path, array $input) {
    $this->post($path, $input)->assertBadRequest();
})->with([
    'login with a list of addresses' => ['/login', ['email' => ['x'], 'password' => 'x']],
    'registration with a list of addresses' => ['/register', ['email' => ['x']]],
    'password reset with a list of addresses' => ['/reset-password', ['email' => ['x']]],
    'text that is not valid utf-8' => ['/login', ['email' => "x\xFF@example.com", 'password' => 'x']],
    'a name that is not valid utf-8, deeper down' => ['/login', ['nested' => ["x\xFF" => 'x']]],
]);

test('a monitor name that no page could show is not saved', function () {
    $this->actingAs(User::factory()->create())
        ->post(route('monitors.store'), ['name' => "x\xFF", 'type' => 'website', 'url' => 'https://example.com'])
        ->assertBadRequest();

    expect(Monitor::count())->toBe(0);
});

test('an unknown appearance cookie falls back to the system setting', function (mixed $cookie, string $expected) {
    $this->withUnencryptedCookies(['appearance' => $cookie])
        ->get('/login')
        ->assertOk()
        ->assertSee("const appearance = '{$expected}'", false);
})->with([
    'dark' => ['dark', 'dark'],
    'light' => ['light', 'light'],
    'a list' => [['x'], 'system'],
    'something else' => ['<script>', 'system'],
]);

test('the offline page of the installed app can be opened', function () {
    $this->get('/offline')->assertOk()->assertSee('You are currently not connected to any networks.');
});
