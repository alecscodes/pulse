<?php

use App\Models\Setting;
use App\Models\User;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Sleep;

test('registration is disabled by default', function () {
    $user = User::factory()->create();

    expect(Setting::isRegistrationAllowed())->toBeFalse();
});

test('registration is allowed when no users exist', function () {
    // Ensure no users exist
    User::query()->delete();

    expect(Setting::isRegistrationAllowed())->toBeTrue();
});

test('registration can be enabled by admin', function () {
    $user = User::factory()->create();

    Setting::set('registration_enabled', '1');

    expect(Setting::isRegistrationAllowed())->toBeTrue();
});

test('register route leads to the login page when registration is disabled', function () {
    $user = User::factory()->create();

    $this->get('/register')
        ->assertRedirect('/login')
        ->assertInertiaFlash('toast', ['type' => 'error', 'message' => 'Registration is currently disabled.']);
});

test('register route is accessible when no users exist', function () {
    // Ensure no users exist
    User::query()->delete();

    $response = $this->get('/register');
    $response->assertSuccessful();
});

test('register route is accessible when registration is enabled', function () {
    $user = User::factory()->create();
    Setting::set('registration_enabled', '1');

    $response = $this->get('/register');
    $response->assertSuccessful();
});

test('registration POST request fails when registration is disabled', function () {
    $user = User::factory()->create();

    $response = $this->post('/register', [
        'name' => 'Test User',
        'email' => 'test@example.com',
        'password' => 'password',
        'password_confirmation' => 'password',
        'terms' => '1',
    ]);

    $response->assertSessionHasErrors('email');
    $response->assertSessionHasErrors(['email' => 'Registration is currently disabled.']);
    expect(User::where('email', 'test@example.com')->exists())->toBeFalse();
});

test('registration POST request succeeds when no users exist', function () {
    // Ensure no users exist
    User::query()->delete();

    $response = $this->post('/register', [
        'name' => 'Test User',
        'email' => 'test@example.com',
        'password' => 'password',
        'password_confirmation' => 'password',
        'terms' => '1',
    ]);

    $response->assertRedirect('/dashboard');
    expect(User::where('email', 'test@example.com')->exists())->toBeTrue();
});

test('registration is automatically disabled after first user registers', function () {
    // Ensure no users exist
    User::query()->delete();

    // Registration should be allowed initially
    expect(Setting::isRegistrationAllowed())->toBeTrue();

    // Register the first user
    $response = $this->post('/register', [
        'name' => 'First User',
        'email' => 'first@example.com',
        'password' => 'password',
        'password_confirmation' => 'password',
        'terms' => '1',
    ]);

    $response->assertRedirect('/dashboard');
    expect(User::where('email', 'first@example.com')->exists())->toBeTrue();

    // Registration should now be disabled
    expect(Setting::isRegistrationAllowed())->toBeFalse();

    // Verify registration_enabled setting was set to false
    expect(filter_var(Setting::get('registration_enabled'), FILTER_VALIDATE_BOOLEAN))->toBeFalse();
});

test('registration POST request succeeds when registration is enabled', function () {
    $user = User::factory()->create();
    Setting::set('registration_enabled', '1');

    $response = $this->post('/register', [
        'name' => 'New User',
        'email' => 'newuser@example.com',
        'password' => 'password',
        'password_confirmation' => 'password',
        'terms' => '1',
    ]);

    $response->assertRedirect('/dashboard');
    expect(User::where('email', 'newuser@example.com')->exists())->toBeTrue();
});

test('administrator can access registration settings page', function () {
    $user = User::factory()->admin()->create();
    $this->actingAs($user);

    $response = $this->get('/settings/registration');
    $response->assertSuccessful();
});

test('administrator can update registration settings', function () {
    $user = User::factory()->admin()->create();
    $this->actingAs($user);

    $response = $this->patch('/settings/registration', [
        'registration_enabled' => true,
    ]);

    $response->assertRedirect('/settings/registration');
    expect(filter_var(Setting::get('registration_enabled'), FILTER_VALIDATE_BOOLEAN))->toBeTrue();
});

test('administrator can disable registration', function () {
    $user = User::factory()->admin()->create();
    $this->actingAs($user);
    Setting::set('registration_enabled', '1');

    $response = $this->patch('/settings/registration', [
        'registration_enabled' => false,
    ]);

    $response->assertRedirect('/settings/registration');
    expect(filter_var(Setting::get('registration_enabled'), FILTER_VALIDATE_BOOLEAN))->toBeFalse();
});

test('login page shows register link when registration is allowed', function () {
    // No users exist
    User::query()->delete();

    $response = $this->get('/login');
    $response->assertSuccessful();
    $response->assertSee('canRegister', false);
});

test('login page does not show register link when registration is disabled', function () {
    $user = User::factory()->create();

    $response = $this->get('/login');
    $response->assertSuccessful();
    $response->assertDontSee('Sign up', false);
    $response->assertDontSee('Don\'t have an account?', false);
});

test('the first account becomes the administrator, later ones do not', function () {
    $payload = ['name' => 'User', 'password' => 'password', 'password_confirmation' => 'password', 'terms' => '1'];

    $this->post('/register', ['email' => 'first@example.com', ...$payload]);
    auth()->logout();
    Setting::set('registration_enabled', '1');
    $this->post('/register', ['email' => 'second@example.com', 'is_admin' => true, ...$payload]);

    expect(User::firstWhere('email', 'first@example.com')->is_admin)->toBeTrue()
        ->and(User::firstWhere('email', 'second@example.com')->is_admin)->toBeFalse();
});

test('when the only administrator leaves, the oldest account takes over', function () {
    $admin = User::factory()->admin()->create();
    $oldest = User::factory()->create();
    User::factory()->create();

    $admin->delete();

    expect(User::where('is_admin', true)->sole()->id)->toBe($oldest->id);
});

test('user:admin command gives and removes administrator rights', function () {
    $admin = User::factory()->admin()->create();
    $user = User::factory()->create();

    $this->artisan('user:admin', ['email' => $admin->email, '--revoke' => true])->assertFailed();
    $this->artisan('user:admin', ['email' => $user->email])->assertSuccessful();
    $this->artisan('user:admin', ['email' => $admin->email, '--revoke' => true])->assertSuccessful();
    $this->artisan('user:admin', ['email' => 'nobody@example.com'])->assertFailed();

    expect($user->refresh()->is_admin)->toBeTrue()
        ->and($admin->refresh()->is_admin)->toBeFalse();
});

test('two people who register at the same moment do not both become administrator', function () {
    $lock = Cache::lock('registration', 10);
    $lock->get();

    Sleep::fake();
    Sleep::whenFakingSleep(function () use ($lock) {
        if (User::count() === 0) {
            User::factory()->admin()->create();
            $lock->release();
        }
    });

    $this->post('/register', [
        'name' => 'Second',
        'email' => 'second@example.com',
        'password' => 'a-long-password',
        'password_confirmation' => 'a-long-password',
        'terms' => '1',
    ])->assertSessionHasErrors(['email' => 'Registration is currently disabled.']);

    expect(User::count())->toBe(1);
});
