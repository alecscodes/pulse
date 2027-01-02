<?php

use App\Models\Monitor;
use App\Models\User;
use Illuminate\Support\Facades\DB;

test('input that no form sends is turned away without an error in the log', function (string $path, array $input) {
    $this->post($path, $input)->assertBadRequest();
})->with([
    'login with a list of addresses' => ['/login', ['email' => ['x'], 'password' => 'x']],
    'registration with a list of addresses' => ['/register', ['email' => ['x']]],
    'password reset with a list of addresses' => ['/reset-password', ['email' => ['x']]],
    'login with a list of passwords' => ['/login', ['email' => 'x@example.com', 'password' => ['x']]],
    'registration with a null byte in the password' => ['/register', ['email' => 'x@example.com', 'password' => "x\0x"]],
    'a null byte in a name, deeper down' => ['/login', ['nested' => ["x\0" => 'x']]],
    'text that is not valid utf-8' => ['/login', ['email' => "x\xFF@example.com", 'password' => 'x']],
    'a name that is not valid utf-8, deeper down' => ['/login', ['nested' => ["x\xFF" => 'x']]],
]);

test('a list in place of the current password is turned away', function (string $method, string $path, string $field) {
    $user = User::factory()->create();

    $this->actingAs($user)
        ->call($method, $path, [$field => ['password'], 'password_confirmation' => ['password']])
        ->assertBadRequest();

    expect($user->fresh())->not->toBeNull();
})->with([
    'changing the password' => ['PUT', '/settings/password', 'current_password'],
    'deleting the account' => ['DELETE', '/settings/profile', 'password'],
]);

test('an address that cannot belong to a monitor never reaches the database', function (string $monitor) {
    $this->actingAs(User::factory()->create());

    DB::enableQueryLog();
    $this->get("/monitors/{$monitor}")->assertNotFound();

    expect(collect(DB::getQueryLog())->pluck('query')->filter(fn (string $query) => str_contains($query, 'monitors')))->toBeEmpty();
})->with([
    'text' => ['abc'],
    'a number that is too long' => ['99999999999999999999'],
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
