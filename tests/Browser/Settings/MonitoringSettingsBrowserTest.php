<?php

use App\Models\Setting;
use App\Models\User;

use function Pest\Laravel\actingAs;

it('can view monitoring settings page in browser', function () {
    $user = User::factory()->admin()->withoutTwoFactor()->create([
        'email' => 'test@example.com',
        'password' => 'password',
    ]);

    actingAs($user);

    $page = visit('/settings/monitoring');

    $page->assertNoJavaScriptErrors();
    expect(consoleMessages($page))->toBe([]);
});

it('can update monitoring settings through browser', function () {
    $user = User::factory()->admin()->create([
        'email' => 'test@example.com',
        'password' => 'password',
    ]);

    actingAs($user);

    $page = visit('/settings/monitoring')
        ->assertNoJavaScriptErrors();

    $page->type('telegram_bot_token', 'test-bot-token')
        ->type('telegram_chat_id', 'test-chat-id')
        ->click('Save')
        ->assertSee('Monitoring settings updated successfully')
        ->assertPathIs('/settings/monitoring');

    expect(Setting::get('telegram_bot_token'))->toBe('test-bot-token');
    expect(Setting::get('telegram_chat_id'))->toBe('test-chat-id');
});
