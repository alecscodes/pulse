<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class RejectMalformedInput
{
    /**
     * Turn away input that no form of Pulse sends: text that is not valid UTF-8, which pages could not show later,
     * text with null bytes, which passwords and PostgreSQL cannot hold, and a list in place of an email address or a
     * password, which the login code does not expect.
     */
    public function handle(Request $request, Closure $next): Response
    {
        $input = $request->input();

        abort_if(
            ! mb_check_encoding($input, 'UTF-8')
                || str_contains(serialize($input), "\0")
                || array_any(['email', 'password', 'current_password'], fn (string $field) => is_array($request->input($field))),
            400,
        );

        return $next($request);
    }
}
