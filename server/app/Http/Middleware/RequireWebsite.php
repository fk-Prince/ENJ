<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/** Log in needs a session, and Sanctum only starts one for requests from our own website. */
class RequireWebsite
{
    public function handle(Request $request, Closure $next): Response
    {
        abort_unless($request->hasSession(), 403, 'Please log in from the ENJ website.');

        return $next($request);
    }
}
