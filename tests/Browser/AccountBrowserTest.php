<?php

use App\Models\User;

use function Pest\Laravel\actingAs;

it('creates the first account only after the terms are accepted', function () {
    $page = visit('/register')
        ->type('name', 'Ada Admin')
        ->type('email', 'ada@example.com')
        ->type('password', 'a-long-password')
        ->type('password_confirmation', 'a-long-password')
        ->click('Create account')
        ->assertPathIs('/register');

    expect(User::count())->toBe(0);

    $page->check('terms')
        ->click('Create account')
        ->assertPathIs('/dashboard')
        ->assertSee('Nothing to watch yet')
        ->assertNoJavaScriptErrors();

    expect(User::sole())->email->toBe('ada@example.com')->is_admin->toBeTrue();
});

it('explains at the login page that registration is off', function () {
    User::factory()->create();

    visit('/register')
        ->assertPathIs('/login')
        ->assertSee('Registration is currently disabled.')
        ->assertNoJavaScriptErrors();
});

it('shows the qr code on the first click when an earlier two-factor setup was left unfinished', function () {
    $user = User::factory()->create(['two_factor_confirmed_at' => null]);

    actingAs($user)->withSession(['auth.password_confirmed_at' => time()]);

    visit('/settings/two-factor')
        ->wait(1.1)
        ->click('Enable 2FA')
        ->assertSee('scan the QR code')
        ->assertPresent('[role=dialog] svg[viewBox="0 0 192 192"]')
        ->assertNoJavaScriptErrors();
});

it('registers the service worker for the whole app, whichever page is opened first', function () {
    User::factory()->create();

    $scope = visit('/reset-password/some-token')->script('navigator.serviceWorker.ready.then((registration) => new URL(registration.scope).pathname)');

    expect($scope)->toBe('/');
});
