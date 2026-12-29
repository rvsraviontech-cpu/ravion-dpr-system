<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class PermissionMiddleware
{
    public function handle(
        Request $request,
        Closure $next,
        string $permission
    ): Response {

        if (!auth()->check()) {

            abort(403);
        }

        // "a|b" means either permission is enough.
        $allowed = collect(explode('|', $permission))
            ->contains(fn (string $name): bool => auth()->user()->hasPermission($name));

        if (!$allowed) {

            abort(403);
        }

        return $next($request);
    }
}