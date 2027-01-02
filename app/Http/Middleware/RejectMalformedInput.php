<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class RejectMalformedInput
{
    /**
     * Turn away input that no form of Pulse sends: text that is not valid UTF-8, which pages could not show later,
     * and a list in place of the email address, which the login code does not expect.
     */
    public function handle(Request $request, Closure $next): Response
    {
        abort_if(! mb_check_encoding($request->input(), 'UTF-8') || is_array($request->input('email')), 400);

        return $next($request);
    }
}
