<?php

use App\Models\Setting;
use App\Models\User;

use function Pest\Laravel\actingAs;

it('can view registration settings page in browser', function () {
    $user = User::factory()->admin()->withoutTwoFactor()->create([
        'email' => 'test@example.com',
        'password' => 'password',
    ]);

    actingAs($user);

    $page = visit('/settings/registration');

    $page->assertNoJavaScriptErrors();
    expect(consoleMessages($page))->toBe([]);
});

it('can enable registration through browser', function () {
    $user = User::factory()->admin()->create([
        'email' => 'test@example.com',
        'password' => 'password',
    ]);

    actingAs($user);

    $page = visit('/settings/registration')
        ->assertNoJavaScriptErrors();

    $page->check('registration_enabled')
        ->click('Save')
        ->assertSee('Registration settings updated successfully')
        ->assertPathIs('/settings/registration');

    expect(filter_var(Setting::get('registration_enabled'), FILTER_VALIDATE_BOOLEAN))->toBeTrue();
});

it('can disable registration through browser', function () {
    $user = User::factory()->admin()->create([
        'email' => 'test@example.com',
        'password' => 'password',
    ]);
    Setting::set('registration_enabled', '1');

    actingAs($user);

    $page = visit('/settings/registration')
        ->assertNoJavaScriptErrors();

    $page->uncheck('registration_enabled')
        ->click('Save')
        ->assertSee('Registration settings updated successfully');

    expect(filter_var(Setting::get('registration_enabled'), FILTER_VALIDATE_BOOLEAN))->toBeFalse();
});

it('registration page shows register link when enabled', function () {
    $user = User::factory()->create();
    Setting::set('registration_enabled', '1');

    $page = visit('/login');

    $page->assertSee('Sign up', false)
        ->assertNoJavaScriptErrors();
});

it('registration page does not show register link when disabled', function () {
    $user = User::factory()->create();

    $page = visit('/login');

    $page->assertDontSee('Sign up', false)
        ->assertNoJavaScriptErrors();
});
