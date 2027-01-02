<?php

namespace App\Http\Middleware;

use App\Services\IpBanService;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;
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
     * Turn banned visitors away.
     */
    public function handle(Request $request, Closure $next): Response
    {
        if ($this->ipBanService->isBanned($request)) {
            Log::channel('database')->warning('Banned IP access attempt', [
                'category' => 'security',
                'ip' => $request->ip(),
                'path' => $request->path(),
            ]);
            abort(403, 'Access denied');
        }

        return $next($request);
    }
}
