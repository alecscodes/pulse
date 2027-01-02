<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Facades\DB;

/**
 * Totals of one monitor for one UTC day, kept after the individual checks are cleaned up.
 *
 * @property int $id
 * @property int $monitor_id
 * @property string $date
 * @property int $checks_count
 * @property int $failed_checks_count
 * @property int $response_time_total
 */
class MonitorDailyStat extends Model
{
    public $timestamps = false;

    protected $fillable = [
        'monitor_id',
        'date',
        'checks_count',
        'failed_checks_count',
        'response_time_total',
    ];

    /**
     * Get the monitor that owns the totals.
     */
    public function monitor(): BelongsTo
    {
        return $this->belongsTo(Monitor::class);
    }

    /**
     * Add a check to the totals of its day.
     */
    public static function record(MonitorCheck $check): void
    {
        $table = (new self)->getTable();
        $isDown = $check->status === 'down';
        $values = [
            'checks_count' => 1,
            'failed_checks_count' => $isDown ? 1 : 0,
            'response_time_total' => $isDown ? 0 : (int) $check->response_time,
        ];

        static::query()->upsert(
            ['monitor_id' => $check->monitor_id, 'date' => $check->checked_at->toDateString(), ...$values],
            ['monitor_id', 'date'],
            collect($values)
                ->map(fn (int $value, string $column) => DB::raw("{$table}.{$column} + {$value}"))
                ->all(),
        );
    }
}
