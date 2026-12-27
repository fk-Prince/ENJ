<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Auth\AuthenticationException;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Symfony\Component\HttpFoundation\Response;

/** Logs people out as soon as their account is turned off. */
class EnsureActive
{
    public function handle(Request $request, Closure $next): Response
    {
        if (! $request->user()?->is_active) {
            Auth::guard('web')->logout();
            $request->session()->invalidate();

            throw new AuthenticationException('This account is turned off. Please contact the school.');
        }

        return $next($request);
    }
}
