<?php

namespace App\Services;

use App\Models\Log;
use App\Models\MonitorDowntime;
use Carbon\Carbon;
use Carbon\CarbonInterval;

/**
 * Tells what happened during a downtime, from its checks and the messages that were logged about it.
 */
class DowntimeTimelineService
{
    /**
     * Get the steps of a downtime, oldest first. A step whose check or log was cleaned up is left out.
     *
     * @return list<array{type: 'up'|'down'|'message', title: string, detail: string|null, at: string}>
     */
    public function steps(MonitorDowntime $downtime): array
    {
        $checks = $downtime->monitor->checks()->select(['status', 'response_time', 'error_message', 'checked_at']);

        $lastAnswer = $checks->clone()
            ->where('status', 'up')
            ->where('checked_at', '<=', $downtime->started_at)
            ->latest('checked_at')
            ->first();

        // A downtime is created once its failure is confirmed.
        $confirming = $checks->clone()
            ->where('status', 'down')
            ->whereBetween('checked_at', [$downtime->started_at, $downtime->created_at])
            ->oldest('checked_at')
            ->get();

        return array_values(array_filter([
            $lastAnswer === null ? null : $this->step('up', 'Last good answer', "{$lastAnswer->response_time} ms", $lastAnswer->checked_at),
            $this->step('down', 'First failed check', $confirming->first()?->error_message, $downtime->started_at),
            $this->step('down', 'Confirmed down', $confirming->count() > 1 ? "{$confirming->count()} failed checks in a row" : null, $downtime->created_at),
            $this->messageStep($downtime, TelegramNotificationService::DOWN_SENT, 'Alert sent on Telegram'),
            $this->messageStep($downtime, TelegramNotificationService::REMINDER_SENT, 'Reminder sent on Telegram'),
            $this->currentStep($downtime),
            $this->messageStep($downtime, TelegramNotificationService::RECOVERY_SENT, 'Recovery sent on Telegram'),
        ]));
    }

    /**
     * Get the step for the messages of one kind, at the time of the last one.
     *
     * @return array{type: 'message', title: string, detail: string|null, at: string}|null
     */
    private function messageStep(MonitorDowntime $downtime, string $message, string $title): ?array
    {
        $sentAt = Log::where('message', $message)
            ->where('created_at', '>=', $downtime->started_at)
            ->where('context->downtime_id', $downtime->id)
            ->latest()
            ->pluck('created_at');

        return $sentAt->isEmpty()
            ? null
            : $this->step('message', $title, $sentAt->count() > 1 ? "{$sentAt->count()} times" : null, $sentAt->first());
    }

    /**
     * Get the step for how the downtime ended, or for the latest failed check while it has not.
     *
     * @return array{type: 'up'|'down', title: string, detail: string|null, at: string}|null
     */
    private function currentStep(MonitorDowntime $downtime): ?array
    {
        $checks = $downtime->monitor->checks()->latest('checked_at');

        if ($downtime->ended_at !== null) {
            // It also ends without an answer, when the monitor is paused or gets another address.
            $isAnswered = $checks->where('status', 'up')->whereBetween('checked_at', [$downtime->started_at, $downtime->ended_at])->exists();

            return $this->step(
                'up',
                $isAnswered ? 'Back up' : 'Downtime ended',
                'After '.CarbonInterval::seconds($downtime->duration_seconds)->cascade()->forHumans(['parts' => 2]),
                $downtime->ended_at,
            );
        }

        $latest = $checks->where('checked_at', '>', $downtime->created_at)->first();

        return $latest === null ? null : $this->step('down', 'Still down', $latest->error_message, $latest->checked_at);
    }

    /**
     * Describe one step.
     *
     * @template TType of 'up'|'down'|'message'
     *
     * @param  TType  $type
     * @return array{type: TType, title: string, detail: string|null, at: string}
     */
    private function step(string $type, string $title, ?string $detail, Carbon $at): array
    {
        return ['type' => $type, 'title' => $title, 'detail' => $detail, 'at' => $at->toISOString()];
    }
}
