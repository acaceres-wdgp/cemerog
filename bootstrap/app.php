<?php

use App\Actions\ResolveHomeRoute;
use App\Http\Middleware\AttendPatients;
use App\Http\Middleware\EnsurePasswordChanged;
use App\Http\Middleware\EnsurePortalSession;
use App\Http\Middleware\EnsureUserIsActive;
use App\Http\Middleware\HandleInertiaRequests;
use App\Http\Middleware\IgnoreArrayQueryParameters;
use App\Http\Middleware\PortalHeaders;
use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;
use Illuminate\Http\Middleware\AddLinkHeadersForPreloadedAssets;
use Illuminate\Http\Request;
use Spatie\Permission\Middleware\PermissionMiddleware;
use Spatie\Permission\Middleware\RoleMiddleware;
use Spatie\Permission\Middleware\RoleOrPermissionMiddleware;

return Application::configure(basePath: dirname(__DIR__))
    ->withRouting(
        web: __DIR__.'/../routes/web.php',
        commands: __DIR__.'/../routes/console.php',
        health: '/up',
    )
    ->withMiddleware(function (Middleware $middleware): void {
        $middleware->encryptCookies(except: ['sidebar_state', 'sidebar_theme']);

        $middleware->web(prepend: [
            IgnoreArrayQueryParameters::class,
        ], append: [
            EnsureUserIsActive::class,
            HandleInertiaRequests::class,
            AddLinkHeadersForPreloadedAssets::class,
        ]);

        // Without a 'dashboard'/'home' route, the guest middleware falls back to '/', which loops back to /login
        $middleware->redirectUsersTo(fn (Request $request) => app(ResolveHomeRoute::class)->handle($request->user()));

        $middleware->alias([
            'attend-patients' => AttendPatients::class,
            'ensure.password.changed' => EnsurePasswordChanged::class,
            'permission' => PermissionMiddleware::class,
            'portal.headers' => PortalHeaders::class,
            'portal.session' => EnsurePortalSession::class,
            'role' => RoleMiddleware::class,
            'role_or_permission' => RoleOrPermissionMiddleware::class,
        ]);
    })
    ->withExceptions(function (Exceptions $exceptions): void {
        $exceptions->shouldRenderJsonWhen(
            fn (Request $request) => $request->is('api/*') || $request->expectsJson(),
        );
    })->create();
