<?php

namespace App\Http\Controllers\Settings;

use App\Http\Controllers\Controller;
use App\Http\Requests\Settings\MonitoringUpdateRequest;
use App\Models\Setting;
use App\Services\ExpiryDigestService;
use App\Services\TelegramNotificationService;
use App\Support\FlashToast;
use DateTimeZone;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

class MonitoringController extends Controller
{
    /**
     * Display the monitoring settings page. The bot token itself never leaves the server.
     */
    public function edit(): Response
    {
        $timezone = Setting::timezone();

        return Inertia::render('settings/Monitoring', [
            'has_telegram_bot_token' => filled(Setting::get('telegram_bot_token')),
            'telegram_chat_id' => Setting::get('telegram_chat_id'),
            'digest_hour' => ExpiryDigestService::hour(),
            'timezone' => $timezone,
            'timezones' => collect(DateTimeZone::listIdentifiers())->push($timezone)->unique()->values(),
        ]);
    }

    /**
     * Update the monitoring settings. An empty token keeps the one that is stored.
     */
    public function update(MonitoringUpdateRequest $request): RedirectResponse
    {
        if ($request->boolean('remove_telegram_bot_token')) {
            Setting::set('telegram_bot_token', null);
        } elseif ($request->filled('telegram_bot_token')) {
            Setting::set('telegram_bot_token', $request->validated('telegram_bot_token'));
        }

        Setting::set('telegram_chat_id', $request->validated('telegram_chat_id'));
        Setting::set('digest_hour', $request->validated('digest_hour'));
        Setting::set('timezone', $request->validated('timezone'));

        FlashToast::success('Monitoring settings updated successfully.');

        return redirect()->route('monitoring.edit');
    }

    /**
     * Use the timezone of an administrator's browser until one is chosen.
     */
    public function detectTimezone(Request $request): RedirectResponse
    {
        $validated = $request->validate(['timezone' => ['required', 'timezone:all_with_bc']]);

        if (Setting::get('timezone') === null) {
            Setting::set('timezone', $validated['timezone']);
        }

        return back();
    }

    /**
     * Send a test Telegram message with the details in the form, without saving them.
     */
    public function test(Request $request, TelegramNotificationService $telegramService): RedirectResponse
    {
        $validated = $request->validate([
            'telegram_bot_token' => [filled(Setting::get('telegram_bot_token')) ? 'nullable' : 'required', 'string'],
            'telegram_chat_id' => ['required', 'string'],
        ]);

        $sent = $telegramService->send(
            'Pulse message delivered 🫀',
            $validated['telegram_bot_token'] ?? Setting::get('telegram_bot_token'),
            $validated['telegram_chat_id'],
        );

        if ($sent) {
            FlashToast::success('Test message sent successfully!');
        } else {
            FlashToast::error('Failed to send test message. Please check your bot token and chat ID.');
        }

        return back();
    }
}
