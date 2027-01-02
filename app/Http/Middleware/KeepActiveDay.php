<?php

namespace App\Http\Middleware;

use App\Models\UserActiveDay;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Symfony\Component\HttpFoundation\Response;

/** Notes that someone used the ERP today, for the attendance of employees. */
class KeepActiveDay
{
    /** The time of last use is written again after this many minutes, not on every page. */
    private const MINUTES = 10;

    public function handle(Request $request, Closure $next): Response
    {
        return $next($request);
    }

    /** After the page is sent, so that it is never slower or broken by this. */
    public function terminate(Request $request): void
    {
        // The client portal has its own logins, and the phone app asks for app/session by itself.
        if ($request->is('client', 'client/*', 'app/session') || ! ($userId = $request->user('web')?->id)) {
            return;
        }

        rescue(function () use ($userId): void {
            if (Cache::add('active-day:'.$userId.':'.today()->toDateString(), true, now()->addMinutes(self::MINUTES))) {
                UserActiveDay::keep($userId);
            }
        }, report: false);
    }
}
