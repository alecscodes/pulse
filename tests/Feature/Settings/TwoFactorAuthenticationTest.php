<?php

use App\Models\User;
use Inertia\Testing\AssertableInertia as Assert;
use Laravel\Fortify\Features;

test('two factor settings page can be rendered', function () {
    if (! Features::canManageTwoFactorAuthentication()) {
        $this->markTestSkipped('Two-factor authentication is not enabled.');
    }

    Features::twoFactorAuthentication([
        'confirm' => true,
        'confirmPassword' => true,
    ]);

    $user = User::factory()->withoutTwoFactor()->create();

    $this->actingAs($user)
        ->withSession(['auth.password_confirmed_at' => time()])
        ->get(route('two-factor.show'))
        ->assertInertia(fn (Assert $page) => $page
            ->component('settings/TwoFactor')
            ->where('twoFactorEnabled', false)
        );
});

test('two factor settings page requires password confirmation when enabled', function () {
    if (! Features::canManageTwoFactorAuthentication()) {
        $this->markTestSkipped('Two-factor authentication is not enabled.');
    }

    $user = User::factory()->create();

    Features::twoFactorAuthentication([
        'confirm' => true,
        'confirmPassword' => true,
    ]);

    $response = $this->actingAs($user)
        ->get(route('two-factor.show'));

    $response->assertRedirect(route('password.confirm'));
});

test('two factor settings page does not requires password confirmation when disabled', function () {
    if (! Features::canManageTwoFactorAuthentication()) {
        $this->markTestSkipped('Two-factor authentication is not enabled.');
    }

    $user = User::factory()->create();

    Features::twoFactorAuthentication([
        'confirm' => true,
        'confirmPassword' => false,
    ]);

    $this->actingAs($user)
        ->get(route('two-factor.show'))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->component('settings/TwoFactor')
        );
});

test('two factor settings page returns forbidden response when two factor is disabled', function () {
    if (! Features::canManageTwoFactorAuthentication()) {
        $this->markTestSkipped('Two-factor authentication is not enabled.');
    }

    config(['fortify.features' => []]);

    $user = User::factory()->create();

    $this->actingAs($user)
        ->withSession(['auth.password_confirmed_at' => time()])
        ->get(route('two-factor.show'))
        ->assertForbidden();
});

test('a setup left unfinished in an earlier session starts over', function () {
    $user = User::factory()->create(['two_factor_confirmed_at' => null]);

    $this->actingAs($user)->withSession(['auth.password_confirmed_at' => time()]);

    $this->get(route('two-factor.show'))->assertOk();

    expect($user->refresh()->two_factor_secret)->toBeNull();

    $this->post(route('two-factor.enable'))->assertRedirect();
    $this->get(route('two-factor.show'))->assertOk();
    $this->get(route('two-factor.qr-code'))->assertOk()->assertJsonStructure(['svg', 'url']);
});

test('a setup under way is kept, and so is a finished one', function (array $session, ?string $confirmedAt) {
    $user = User::factory()->create(['two_factor_confirmed_at' => $confirmedAt]);

    $this->actingAs($user)
        ->withSession(['auth.password_confirmed_at' => time(), ...$session])
        ->get(route('two-factor.show'))
        ->assertOk();

    expect($user->refresh()->two_factor_secret)->not->toBeNull();
})->with([
    'setup just started in this session' => [['two_factor_empty_at' => 1], null],
    'two-factor is on' => [[], '2026-01-01 10:00:00'],
]);
