<?php

use App\Enums\Website;
use App\Http\Middleware\EnsureActive;
use App\Http\Middleware\EnsureOwnPassword;
use App\Http\Middleware\EnsureRole;
use App\Http\Middleware\RefuseBrokenText;
use App\Http\Middleware\RequireWebsite;
use App\Http\Middleware\SecurityHeaders;
use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;
use Illuminate\Http\Request;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;

return Application::configure(basePath: dirname(__DIR__))
    ->withRouting(
        web: __DIR__.'/../routes/web.php',
        api: __DIR__.'/../routes/api.php',
        commands: __DIR__.'/../routes/console.php',
        health: '/up',
    )
    ->withMiddleware(function (Middleware $middleware): void {
        $middleware->append([SecurityHeaders::class, RefuseBrokenText::class]);
        // On the live website, only answer to our own addresses. Which proxy may tell the address is in config/trustedproxy.php.
        $middleware->trustHosts(at: fn () => array_map(
            fn (string $url) => '^'.preg_quote((string) parse_url($url, PHP_URL_HOST)).'$',
            array_filter([config('app.url'), config('elms.frontend_url'), config('elms.portal_url')]),
        ), subdomains: false);
        $middleware->statefulApi();
        $middleware->throttleApi();
        $middleware->redirectGuestsTo(fn (Request $request) => Website::ofHost($request)->url());
        $middleware->alias([
            'active' => EnsureActive::class,
            'own_password' => EnsureOwnPassword::class,
            'role' => EnsureRole::class,
            'website' => RequireWebsite::class,
        ]);
    })
    ->withExceptions(function (Exceptions $exceptions): void {
        $exceptions->shouldRenderJsonWhen(
            fn (Request $request) => $request->is('api/*') || $request->expectsJson(),
        );

        // Laravel's own message would show the names of our classes.
        $exceptions->render(fn (NotFoundHttpException $e, Request $request) => $request->is('api/*')
            ? response()->json(['message' => 'Not found.'], 404)
            : null);
    })->create();
