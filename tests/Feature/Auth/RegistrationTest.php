<?php

use App\Models\User;

test('registration screen can be rendered', function () {
    $response = $this->get(route('register'));

    $response->assertStatus(200);
});

test('new users can register', function () {
    $response = $this->post(route('register.store'), [
        'name' => 'Test User',
        'email' => 'test@example.com',
        'password' => 'password',
        'password_confirmation' => 'password',
        'terms' => '1',
    ]);

    $this->assertAuthenticated();
    $response->assertRedirect(route('dashboard', absolute: false));
});

test('nobody registers without accepting the license and the disclaimer', function (array $terms) {
    $response = $this->post(route('register.store'), [
        'name' => 'Test User',
        'email' => 'test@example.com',
        'password' => 'password',
        'password_confirmation' => 'password',
        ...$terms,
    ]);

    $response->assertSessionHasErrors('terms');
    $this->assertGuest();
    expect(User::count())->toBe(0);
})->with([
    'not sent' => [[]],
    'not ticked' => [['terms' => '0']],
    'a list' => [['terms' => ['1']]],
]);
