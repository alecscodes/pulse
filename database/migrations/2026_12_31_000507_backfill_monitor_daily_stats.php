<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        DB::table('monitor_daily_stats')->insertUsing(
            ['monitor_id', 'date', 'checks_count', 'failed_checks_count', 'response_time_total'],
            DB::table('monitor_checks')
                ->selectRaw('monitor_id, DATE(checked_at), COUNT(*)')
                ->selectRaw("SUM(CASE WHEN status = 'down' THEN 1 ELSE 0 END)")
                ->selectRaw("SUM(CASE WHEN status = 'up' THEN COALESCE(response_time, 0) ELSE 0 END)")
                ->groupByRaw('monitor_id, DATE(checked_at)'),
        );
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        DB::table('monitor_daily_stats')->delete();
    }
};
