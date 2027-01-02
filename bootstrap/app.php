<?php

use App\Http\Middleware\AddSecurityHeaders;
use App\Http\Middleware\BlockBots;
use App\Http\Middleware\CheckBannedIp;
use App\Http\Middleware\CloudflareClientIp;
use App\Http\Middleware\HandleAppearance;
use App\Http\Middleware\HandleInertiaRequests;
use App\Http\Middleware\RejectMalformedInput;
use App\Services\IpBanService;
use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;
use Illuminate\Http\Middleware\AddLinkHeadersForPreloadedAssets;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Symfony\Component\HttpKernel\Exception\HttpExceptionInterface;

return Application::configure(basePath: dirname(__DIR__))
    ->withRouting(
        web: __DIR__.'/../routes/web.php',
        commands: __DIR__.'/../routes/console.php',
        health: '/up',
    )
    ->withMiddleware(function (Middleware $middleware): void {
        $middleware->append([CloudflareClientIp::class, AddSecurityHeaders::class, RejectMalformedInput::class]);
        $middleware->encryptCookies(except: ['appearance']);
        $middleware->authenticateSessions();

        $middleware->web(prepend: [
            BlockBots::class,
            CheckBannedIp::class,
        ]);

        $middleware->web(append: [
            HandleAppearance::class,
            HandleInertiaRequests::class,
            AddLinkHeadersForPreloadedAssets::class,
        ]);

        $middleware->api(prepend: [
            BlockBots::class,
            CheckBannedIp::class,
        ]);
    })
    ->withExceptions(function (Exceptions $exceptions): void {
        $exceptions->render(function (HttpExceptionInterface $e, Request $request) {
            $service = app(IpBanService::class);
            $path = $request->path();

            // Another website can make a visitor's browser ask for anything, which is not the visitor's fault.
            $isSentByAnotherSite = in_array($request->header('Sec-Fetch-Site'), ['cross-site', 'same-site'], true);

            if (
                ! in_array($e->getStatusCode(), [403, 404], true)
                || $isSentByAnotherSite
                || Auth::check()
                || ! $service->isSuspiciousPath($path)
            ) {
                return null;
            }

            return $service->ban($request, "Suspicious path: {$path}") ? response('Access denied', 403) : null;
        });
    })->create();
