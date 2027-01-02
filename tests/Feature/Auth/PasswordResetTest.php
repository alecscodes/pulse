<?php

use App\Models\User;
use Illuminate\Auth\Notifications\ResetPassword;
use Illuminate\Support\Facades\Notification;

test('reset password link screen can be rendered', function () {
    $response = $this->get(route('password.request'));

    $response->assertStatus(200);
});

test('reset password link can be requested', function () {
    Notification::fake();

    $user = User::factory()->create();

    $this->post(route('password.email'), ['email' => $user->email]);

    Notification::assertSentTo($user, ResetPassword::class);
});

test('reset password screen can be rendered', function () {
    Notification::fake();

    $user = User::factory()->create();

    $this->post(route('password.email'), ['email' => $user->email]);

    Notification::assertSentTo($user, ResetPassword::class, function ($notification) {
        $response = $this->get(route('password.reset', $notification->token));

        $response->assertStatus(200);

        return true;
    });
});

test('password can be reset with valid token', function () {
    Notification::fake();

    $user = User::factory()->create();

    $this->post(route('password.email'), ['email' => $user->email]);

    Notification::assertSentTo($user, ResetPassword::class, function ($notification) use ($user) {
        $response = $this->post(route('password.update'), [
            'token' => $notification->token,
            'email' => $user->email,
            'password' => 'password',
            'password_confirmation' => 'password',
        ]);

        $response
            ->assertSessionHasNoErrors()
            ->assertRedirect(route('login'));

        return true;
    });
});

test('password cannot be reset with invalid token', function () {
    $user = User::factory()->create();

    $response = $this->post(route('password.update'), [
        'token' => 'invalid-token',
        'email' => $user->email,
        'password' => 'newpassword123',
        'password_confirmation' => 'newpassword123',
    ]);

    $response->assertSessionHasErrors('email');
});

test('the reset link leads to the configured address, whatever host the request names', function () {
    Notification::fake();
    config(['app.url' => 'https://pulse.example.com']);

    $user = User::factory()->create(['email' => 'ada@example.com']);

    $this->withServerVariables(['REMOTE_ADDR' => '172.18.0.1'])
        ->withHeaders(['X-Forwarded-Host' => 'evil.test'])
        ->post('http://evil.test/forgot-password', ['email' => 'ada@example.com']);

    Notification::assertSentTo($user, ResetPassword::class, function (ResetPassword $notification) use ($user) {
        expect($notification->toMail($user)->actionUrl)
            ->toBe("https://pulse.example.com/reset-password/{$notification->token}?email=ada%40example.com");

        return true;
    });
});

test('nobody can find out from the reset form who has an account', function () {
    Notification::fake();
    User::factory()->create(['email' => 'ada@example.com']);

    foreach (['ada@example.com', 'ada@example.com', 'nobody@example.com'] as $email) {
        $this->from('/forgot-password')->post('/forgot-password', ['email' => $email])
            ->assertRedirect('/forgot-password')
            ->assertSessionHasNoErrors()
            ->assertSessionHas('status', 'If this email address has an account, a link to reset the password is on its way.');
    }

    Notification::assertCount(1);
});

test('the account forms take 20 attempts a minute, and can still be opened after that', function () {
    for ($attempt = 1; $attempt <= 20; $attempt++) {
        $this->post('/reset-password', ['email' => 'ada@example.com'])->assertRedirect();
    }

    $this->post('/reset-password', ['email' => 'ada@example.com'])->assertTooManyRequests();
    $this->post('/register')->assertTooManyRequests();
    $this->get('/forgot-password')->assertOk();

    $this->travel(61)->seconds();
    $this->post('/reset-password', ['email' => 'ada@example.com'])->assertRedirect();
});
