<?php

use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;
use Illuminate\Http\Request;
use Symfony\Component\HttpKernel\Exception\HttpException;

require_once __DIR__ . '/../app/Helpers/FormatHelper.php';

return Application::configure(basePath: dirname(__DIR__))
    ->withRouting(
        web: __DIR__.'/../routes/web.php',
        commands: __DIR__.'/../routes/console.php',
        health: '/up',
    )
    ->withMiddleware(function (Middleware $middleware): void {

        /*
        |--------------------------------------------------------------------------
        | Middleware Aliases
        |--------------------------------------------------------------------------
        */

        $middleware->alias([
            'role' => \App\Http\Middleware\RoleMiddleware::class,
            'permission' => \App\Http\Middleware\PermissionMiddleware::class,
            'project.access' => \App\Http\Middleware\EnsureProjectIsAccessible::class,
            'password.changed' => \App\Http\Middleware\EnsurePasswordIsChanged::class,
            'testing' => \App\Http\Middleware\OnlyWhileTesting::class,
            'account.active' => \App\Http\Middleware\EnsureUserAccountIsActive::class,
        ]);

        // Pages for guests only (such as Forgot password) send a logged-in
        // user to the dashboard of their own role, not to one they can't open.
        $middleware->redirectUsersTo(fn (Request $request): string => $request->is('client', 'client/*')
            ? route('client.projects.index')
            : route('mobile-app.launch'));

        /*
        |--------------------------------------------------------------------------
        | Web Middleware
        |--------------------------------------------------------------------------
        |
        | Order matters:
        |
        | 1. Confirm account is still Active.
        | 2. Then enforce mandatory password change.
        |
        */

        $middleware->appendToGroup('web', [
            \App\Http\Middleware\EnsureUserAccountIsActive::class,
            \App\Http\Middleware\EnsurePasswordIsChanged::class,
            \App\Http\Middleware\KeepActiveDay::class,
        ]);
    })
    ->withExceptions(function (Exceptions $exceptions): void {
        // A login or Log out button pressed on a page left open too long:
        // show the login page instead of "Page expired".
        $exceptions->render(function (HttpException $exception, Request $request) {
            if ($exception->getStatusCode() !== 419 || $request->expectsJson() || ! $request->is('login', 'logout')) {
                return null;
            }

            return redirect()
                ->route('login')
                ->withInput($request->only('email'))
                ->with('status', $request->is('login')
                    ? 'The page was open for too long. Please log in again.'
                    : null);
        });
    })
    ->create();