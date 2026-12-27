<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/** For accounts with a password someone else knows. Until they have chosen their own, they can't do anything else. */
class EnsureOwnPassword
{
    public function handle(Request $request, Closure $next): Response
    {
        abort_if($request->user()->must_change_password, 403, 'Choose your own password first. Refresh the page to do that.');

        return $next($request);
    }
}
