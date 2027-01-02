<?php

namespace App\Http\Middleware;

use App\Services\IpBanService;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;
use Symfony\Component\HttpFoundation\Response;

class CheckBannedIp
{
    /**
     * Create a new middleware instance.
     */
    public function __construct(
        private IpBanService $ipBanService
    ) {}

    /**
     * Turn banned visitors away. Their attempts are logged once an hour, so they cannot fill the disk.
     */
    public function handle(Request $request, Closure $next): Response
    {
        if ($this->ipBanService->isBanned($request)) {
            if (Cache::add("banned_ip_logged_{$this->ipBanService->network($request->ip())}", true, now()->addHour())) {
                Log::channel('database')->warning('Banned IP access attempt', [
                    'category' => 'security',
                    'ip' => $request->ip(),
                    'path' => Str::limit($request->path(), 250, '…'),
                ]);
            }

            abort(403, 'Access denied');
        }

        return $next($request);
    }
}
