<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

class Log extends Model
{
    use HasFactory;

    protected $fillable = [
        'level',
        'category',
        'message',
        'context',
        'user_id',
        'ip_address',
        'user_agent',
    ];

    /**
     * Get the attributes that should be cast.
     */
    protected function casts(): array
    {
        return [
            'context' => 'array',
            'created_at' => 'datetime',
            'updated_at' => 'datetime',
        ];
    }

    /**
     * Get the user that caused the log.
     */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /**
     * Only logs of the category.
     */
    public function scopeByCategory(Builder $query, string $category): Builder
    {
        return $query->where('category', $category);
    }

    /**
     * Only logs of the level.
     */
    public function scopeByLevel(Builder $query, string $level): Builder
    {
        return $query->where('level', $level);
    }

    /**
     * Only logs of the user.
     */
    public function scopeByUser(Builder $query, ?int $userId): Builder
    {
        if ($userId === null) {
            return $query;
        }

        return $query->where('user_id', $userId);
    }

    /**
     * Only logs about the monitor.
     */
    public function scopeByMonitor(Builder $query, int $monitorId): Builder
    {
        return $query->where('context->monitor_id', $monitorId);
    }

    /**
     * Case-insensitive search in the message and category.
     */
    public function scopeSearch(Builder $query, string $search): Builder
    {
        $pattern = '%'.str_replace(['|', '%', '_'], ['||', '|%', '|_'], $search).'%';

        $operator = DB::connection()->getDriverName() === 'pgsql' ? 'ilike' : 'like';

        return $query->where(fn (Builder $query) => $query
            ->whereRaw("message {$operator} ? escape '|'", [$pattern])
            ->orWhereRaw("category {$operator} ? escape '|'", [$pattern]));
    }

    /**
     * Apply the filters of the logs page.
     *
     * @param  Builder<Log>  $query
     * @param  array<string, mixed>  $filters
     * @return Builder<Log>
     */
    public function scopeFilter(Builder $query, array $filters): Builder
    {
        return $query
            ->when($filters['category'] ?? null, fn (Builder $q, string $category) => $q->byCategory($category))
            ->when($filters['level'] ?? null, fn (Builder $q, string $level) => $q->byLevel($level))
            ->when($filters['user_id'] ?? null, fn (Builder $q, int|string $userId) => $q->byUser((int) $userId))
            ->when($filters['monitor_id'] ?? null, fn (Builder $q, int|string $monitorId) => $q->byMonitor((int) $monitorId))
            ->when($filters['date_from'] ?? null, fn (Builder $q, string $date) => $q->where('created_at', '>=', Carbon::parse($date)))
            ->when($filters['date_to'] ?? null, fn (Builder $q, string $date) => $q->where('created_at', '<=', Carbon::parse($date)))
            ->when($filters['search'] ?? null, fn (Builder $q, string $search) => $q->search($search));
    }
}
