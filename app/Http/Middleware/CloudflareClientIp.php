<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\IpUtils;
use Symfony\Component\HttpFoundation\Response;

class CloudflareClientIp
{
    /**
     * Some proxies (Traefik) replace X-Forwarded-For with the address that connected to them, so behind
     * Cloudflare $request->ip() would be a Cloudflare server. Its CF-Connecting-IP header names the real
     * visitor, and is only believed when the request really came through Cloudflare.
     */
    public function handle(Request $request, Closure $next): Response
    {
        $visitorIp = $request->header('CF-Connecting-IP');

        if (
            filter_var($visitorIp, FILTER_VALIDATE_IP) !== false
            && IpUtils::checkIp((string) $request->ip(), config('pulse.cloudflare_ips'))
        ) {
            $request->headers->set('X-Forwarded-For', $visitorIp);
        }

        return $next($request);
    }
}
