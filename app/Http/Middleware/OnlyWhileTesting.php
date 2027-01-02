<?php

namespace App\Http\Middleware;

use App\Support\TestingMode;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/** Pages that exist only in testing mode. */
class OnlyWhileTesting
{
    public function handle(Request $request, Closure $next): Response
    {
        abort_unless(TestingMode::on(), 404);

        return $next($request);
    }
}
