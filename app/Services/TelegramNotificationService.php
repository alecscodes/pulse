<?php

namespace App\Services;

use App\Models\Monitor;
use App\Models\MonitorDowntime;
use App\Models\Setting;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\RequestException;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Throwable;

class TelegramNotificationService
{
    public const string DOWN_SENT = 'Alert sent on Telegram';

    public const string REMINDER_SENT = 'Reminder sent on Telegram';

    public const string RECOVERY_SENT = 'Recovery sent on Telegram';

    private const int TIMEOUT = 10;

    private const array RETRY_DELAYS = [500, 2000];

    /**
     * Determine if a bot token and a chat were saved.
     */
    public function isConfigured(): bool
    {
        return filled(Setting::get('telegram_bot_token')) && filled(Setting::get('telegram_chat_id'));
    }

    /**
     * Send a message to the configured chat. Dynamic text must be escaped with e(), Telegram rejects
     * messages with invalid HTML.
     */
    public function sendNotification(string $message): bool
    {
        if (! $this->isConfigured()) {
            return false;
        }

        return $this->send($message, Setting::get('telegram_bot_token'), Setting::get('telegram_chat_id'));
    }

    /**
     * Send a message with explicit credentials, without storing them.
     */
    public function send(string $message, string $botToken, string $chatId): bool
    {
        try {
            $response = Http::connectTimeout(5)
                ->timeout(self::TIMEOUT)
                ->retry(self::RETRY_DELAYS, when: $this->isTemporary(...), throw: false)
                ->post("https://api.telegram.org/bot{$botToken}/sendMessage", [
                    'chat_id' => $chatId,
                    'text' => $message,
                    'parse_mode' => 'HTML',
                    'link_preview_options' => ['is_disabled' => true],
                ]);
        } catch (ConnectionException) {
            // The exception message holds the URL, and with it the bot token.
            $this->logFailure('Could not connect to Telegram');

            return false;
        }

        if (! $response->successful()) {
            $this->logFailure($response->json('description') ?? "HTTP {$response->status()}");
        }

        return $response->successful();
    }

    /**
     * Determine if sending again may work.
     */
    private function isTemporary(Throwable $exception): bool
    {
        return $exception instanceof ConnectionException
            || ($exception instanceof RequestException && ($exception->response->serverError() || $exception->response->tooManyRequests()));
    }

    /**
     * Log why a message was not delivered.
     */
    private function logFailure(string $error): void
    {
        Log::channel('database')->error('Telegram notification failed', [
            'category' => 'system',
            'error' => $error,
        ]);
    }

    /**
     * Send a monitor down notification.
     */
    public function sendMonitorDownNotification(Monitor $monitor, MonitorDowntime $downtime): bool
    {
        return $this->sendAboutDowntime($monitor, $downtime, self::DOWN_SENT, "⚠️ The {$this->describe($monitor)} appears to be down.");
    }

    /**
     * Send a monitor still down notification (periodic update).
     */
    public function sendMonitorStillDownNotification(Monitor $monitor, MonitorDowntime $downtime): bool
    {
        $duration = $this->formatDuration((int) $downtime->started_at->diffInSeconds(now()));

        return $this->sendAboutDowntime($monitor, $downtime, self::REMINDER_SENT, "⚠️ The {$this->describe($monitor)} is still down. ⏰ It has been down for approximately {$duration}.");
    }

    /**
     * Send a monitor recovery notification.
     */
    public function sendMonitorRecoveryNotification(Monitor $monitor, MonitorDowntime $downtime): bool
    {
        $duration = $this->formatDuration($downtime->duration_seconds ?? 0);

        return $this->sendAboutDowntime($monitor, $downtime, self::RECOVERY_SENT, "✅ The {$this->describe($monitor)} is back up. ⏰ It was down for approximately {$duration}.");
    }

    /**
     * Send a message about a downtime, and log it once it was delivered.
     */
    private function sendAboutDowntime(Monitor $monitor, MonitorDowntime $downtime, string $event, string $message): bool
    {
        $isDelivered = $this->sendNotification($message);

        if ($isDelivered) {
            Log::channel('database')->info($event, [
                'category' => 'monitor',
                'monitor_id' => $monitor->id,
                'monitor_name' => $monitor->name,
                'downtime_id' => $downtime->id,
            ]);
        }

        return $isDelivered;
    }

    /**
     * Name the monitor in a message.
     */
    private function describe(Monitor $monitor): string
    {
        return ($monitor->type === 'ip' ? 'IP ' : 'website ').e($monitor->url);
    }

    /**
     * Format duration in seconds to HH:MM:SS format.
     */
    private function formatDuration(int $seconds): string
    {
        $seconds = abs($seconds);

        return sprintf('%02d:%02d:%02d', intdiv($seconds, 3600), intdiv($seconds % 3600, 60), $seconds % 60);
    }
}
