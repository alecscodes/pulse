<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;

/**
 * @property int $id
 * @property int $monitor_id
 * @property string $status
 * @property int|null $response_time
 * @property int|null $status_code
 * @property string|null $response_body
 * @property string|null $error_message
 * @property bool|null $content_valid
 * @property Carbon $checked_at
 * @property Carbon $created_at
 * @property Carbon $updated_at
 */
class MonitorCheck extends Model
{
    use HasFactory;

    /**
     * The attributes that are mass assignable.
     *
     * @var list<string>
     */
    protected $fillable = [
        'monitor_id',
        'status',
        'response_time',
        'status_code',
        'response_body',
        'error_message',
        'content_valid',
        'checked_at',
    ];

    /**
     * Get the attributes that should be cast.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'response_time' => 'integer',
            'status_code' => 'integer',
            'content_valid' => 'boolean',
            'checked_at' => 'datetime',
        ];
    }

    /**
     * Get the monitor that owns the check.
     */
    public function monitor(): BelongsTo
    {
        return $this->belongsTo(Monitor::class);
    }

    /**
     * Average response time of the monitors in the last 24 hours, for every 10 minutes with an answer.
     *
     * @param  array<int, int>  $monitorIds
     * @return Collection<int, array{at: string, response_time: int}>
     */
    public static function responseTimes(array $monitorIds): Collection
    {
        // "2026-12-31 14:3", the only way to group by time that every supported database understands.
        $tenMinutes = 'substr(cast(checked_at as char(19)), 1, 15)';

        return static::query()
            ->whereIn('monitor_id', $monitorIds)
            ->where('checked_at', '>=', now()->subDay())
            ->where('status', 'up')
            ->groupByRaw($tenMinutes)
            ->orderByRaw($tenMinutes)
            ->toBase()
            ->selectRaw("{$tenMinutes} as ten_minutes, avg(response_time) as response_time")
            ->get()
            ->map(fn (object $row) => [
                'at' => Carbon::parse("{$row->ten_minutes}0:00")->toIso8601ZuluString('microsecond'),
                'response_time' => (int) round((float) $row->response_time),
            ]);
    }
}
