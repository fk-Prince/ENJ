<?php

namespace App\Http\Middleware;

use App\Enums\UserRole;
use App\Guard\AuthGuard;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/** Usage: ->middleware('role:teacher,school_admin,super_admin') */
class EnsureRole
{
    public function handle(Request $request, Closure $next, string ...$roles): Response
    {
        AuthGuard::requireRole($request->user(), array_map(UserRole::from(...), $roles));

        return $next($request);
    }
}
