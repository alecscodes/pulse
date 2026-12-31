<?php

namespace App\Http\Controllers;

use App\Enums\LogLevel;
use App\Http\Requests\SearchLogsRequest;
use App\Models\Log;
use App\Models\Monitor;
use App\Models\User;
use App\Support\FlashToast;
use Illuminate\Http\RedirectResponse;
use Inertia\Inertia;
use Inertia\Response;

class LogController extends Controller
{
    /**
     * Show the logs that match the filters.
     */
    public function index(SearchLogsRequest $request): Response
    {
        $filters = $request->filters();

        return Inertia::render('Logs/Index', [
            'logs' => fn () => Log::query()
                ->filter($filters)
                ->with('user:id,name,email')
                ->latest()
                ->latest('id')
                ->paginate($request->integer('per_page', 50))
                ->withQueryString()
                ->through(fn (Log $log) => [
                    'id' => $log->id,
                    'level' => $log->level,
                    'category' => $log->category,
                    'message' => $log->message,
                    'context' => $log->context,
                    'user' => $log->user?->only(['id', 'name', 'email']),
                    'ip_address' => $log->ip_address,
                    'user_agent' => $log->user_agent,
                    'created_at' => $log->created_at->toIso8601String(),
                ])
                ->toArray(),
            'categories' => fn () => Log::distinct()->orderBy('category')->pluck('category'),
            'monitors' => fn () => Monitor::orderBy('name')->get(['id', 'name']),
            'users' => fn () => User::whereIn('id', Log::distinct()->whereNotNull('user_id')->select('user_id'))
                ->orderBy('name')
                ->get(['id', 'name', 'email']),
            'levels' => LogLevel::values(),
            'filters' => [
                ...$filters,
                ...array_map(intval(...), array_intersect_key($filters, ['user_id' => true, 'monitor_id' => true])),
            ],
        ]);
    }

    /**
     * Delete the logs that match the filters.
     */
    public function destroy(SearchLogsRequest $request): RedirectResponse
    {
        $filters = $request->filters();
        $count = Log::query()->filter($filters)->delete();

        $this->log('warning', 'system', 'Logs deleted', [
            'deleted_count' => $count,
            'filters_applied' => $filters,
        ]);

        FlashToast::success($count === 1 ? '1 log deleted successfully.' : "{$count} logs deleted successfully.");

        return redirect()->route('logs.index');
    }
}
