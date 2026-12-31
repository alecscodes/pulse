<?php

use App\Models\Setting;
use App\Models\User;
use App\Services\ExpiryDigestService;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Inertia\Testing\AssertableInertia as Assert;

use function Pest\Laravel\actingAs;

test('administrator can view monitoring settings page', function () {
    $user = User::factory()->admin()->create();

    actingAs($user)
        ->get('/settings/monitoring')
        ->assertSuccessful();
});

test('administrator can update monitoring settings', function () {
    $user = User::factory()->admin()->create();

    actingAs($user)
        ->patch('/settings/monitoring', [
            'telegram_bot_token' => 'test-bot-token',
            'telegram_chat_id' => 'test-chat-id',
            'digest_hour' => 8,
            'timezone' => 'Europe/Bucharest',
        ])
        ->assertRedirect('/settings/monitoring');

    expect(Setting::get('telegram_bot_token'))->toBe('test-bot-token');
    expect(Setting::get('telegram_chat_id'))->toBe('test-chat-id');
    expect(ExpiryDigestService::hour())->toBe(8);
    expect(Setting::timezone())->toBe('Europe/Bucharest');
});

test('monitoring settings update accepts empty values', function () {
    $user = User::factory()->admin()->create();

    actingAs($user)
        ->patch('/settings/monitoring', [
            'telegram_bot_token' => '',
            'telegram_chat_id' => '',
            'digest_hour' => 8,
            'timezone' => 'Europe/Bucharest',
        ])
        ->assertRedirect('/settings/monitoring');

    $token = Setting::get('telegram_bot_token');
    $chatId = Setting::get('telegram_chat_id');
    // Empty strings are stored as null or empty string depending on implementation
    expect($token === null || $token === '')->toBeTrue();
    expect($chatId === null || $chatId === '')->toBeTrue();
});

test('other accounts cannot reach the settings of the installation', function (string $method, string $path) {
    configureTelegram();

    actingAs(User::factory()->create())->call($method, $path)->assertForbidden();

    expect(Setting::get('telegram_chat_id'))->toBe('test-chat-id');
})->with([
    ['GET', '/settings/monitoring'],
    ['PATCH', '/settings/monitoring'],
    ['PATCH', '/settings/monitoring/timezone'],
    ['POST', '/settings/monitoring/test'],
    ['GET', '/settings/registration'],
    ['PATCH', '/settings/registration'],
    ['GET', '/settings/banned-ips'],
    ['DELETE', '/settings/banned-ips/unban'],
]);

test('the bot token is encrypted and never sent to the page', function () {
    configureTelegram();

    actingAs(User::factory()->admin()->create())
        ->get('/settings/monitoring')
        ->assertInertia(fn (Assert $page) => $page->where('has_telegram_bot_token', true)->missing('telegram_bot_token'))
        ->assertDontSee('test-token');

    expect(DB::table('settings')->where('key', 'telegram_bot_token')->value('value'))->not->toContain('test-token');
});

test('an empty token keeps the stored one until it is removed', function () {
    configureTelegram();
    $payload = ['telegram_bot_token' => '', 'telegram_chat_id' => 'new-chat', 'digest_hour' => 9, 'timezone' => 'UTC'];
    $admin = User::factory()->admin()->create();

    actingAs($admin)->patch('/settings/monitoring', $payload);
    expect(Setting::get('telegram_bot_token'))->toBe('test-token')
        ->and(Setting::get('telegram_chat_id'))->toBe('new-chat');

    actingAs($admin)->patch('/settings/monitoring', ['remove_telegram_bot_token' => true, ...$payload]);
    expect(Setting::get('telegram_bot_token'))->toBeNull();
});

test('the daily summary cannot be moved to the night', function (int $hour) {
    actingAs(User::factory()->admin()->create())
        ->patch('/settings/monitoring', ['digest_hour' => $hour, 'timezone' => 'UTC'])
        ->assertSessionHasErrors('digest_hour');
})->with([0, 5, 21]);

test('the timezone of the browser is used until one is chosen', function () {
    $admin = User::factory()->admin()->create();

    actingAs($admin)->get('/dashboard')->assertInertia(fn (Assert $page) => $page->where('needsTimezone', true));
    actingAs($admin)->patch('/settings/monitoring/timezone', ['timezone' => 'Europe/Bucharest']);
    actingAs($admin)->patch('/settings/monitoring/timezone', ['timezone' => 'Asia/Tokyo']);
    actingAs($admin)->patch('/settings/monitoring/timezone', ['timezone' => 'Nowhere'])->assertSessionHasErrors('timezone');

    expect(Setting::timezone())->toBe('Europe/Bucharest');
    actingAs($admin)->get('/dashboard')->assertInertia(fn (Assert $page) => $page->where('needsTimezone', false));
});

test('a test message uses the form values or the stored token, and saves nothing', function () {
    Http::fake(['api.telegram.org/*' => Http::response(['ok' => true])]);
    configureTelegram();
    $admin = User::factory()->admin()->create();

    actingAs($admin)->post('/settings/monitoring/test', ['telegram_bot_token' => '', 'telegram_chat_id' => 'other-chat']);
    actingAs($admin)->post('/settings/monitoring/test', ['telegram_bot_token' => 'other-token', 'telegram_chat_id' => 'other-chat']);

    Http::assertSent(fn ($request) => str_contains($request->url(), 'bottest-token/') && $request['chat_id'] === 'other-chat');
    Http::assertSent(fn ($request) => str_contains($request->url(), 'botother-token/'));
    expect(Setting::get('telegram_bot_token'))->toBe('test-token')
        ->and(Setting::get('telegram_chat_id'))->toBe('test-chat-id');
});
