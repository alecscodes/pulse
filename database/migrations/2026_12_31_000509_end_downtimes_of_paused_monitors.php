<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    /**
     * Run the migrations. Pausing a monitor used to leave its downtime open for ever: end it at the last check.
     */
    public function up(): void
    {
        $downtimes = DB::table('monitor_downtimes')
            ->whereNull('ended_at')
            ->whereIn('monitor_id', DB::table('monitors')->where('is_active', false)->select('id'))
            ->get(['id', 'monitor_id', 'started_at']);

        foreach ($downtimes as $downtime) {
            $endedAt = DB::table('monitor_checks')
                ->where('monitor_id', $downtime->monitor_id)
                ->where('checked_at', '>=', $downtime->started_at)
                ->max('checked_at') ?? $downtime->started_at;

            DB::table('monitor_downtimes')->where('id', $downtime->id)->update([
                'ended_at' => $endedAt,
                'duration_seconds' => (int) Carbon::parse($downtime->started_at)->diffInSeconds($endedAt),
            ]);
        }
    }

    /**
     * Reverse the migrations. The downtimes keep their end, which was missing by mistake.
     */
    public function down(): void {}
};
