<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Routing\Middleware\ThrottleRequests;

/**
 * "throttle:5,1" counts each page or action on its own. Laravel keeps one count per person for all of them, so typing in
 * the search box would use up the five problem reports a minute.
 */
class ThrottleEachRoute extends ThrottleRequests
{
    public function handle($request, Closure $next, $maxAttempts = 60, $decayMinutes = 1, $prefix = '')
    {
        $route = $request->route();

        return parent::handle($request, $next, $maxAttempts, $decayMinutes, $prefix ?: ($route?->getName() ?? $route?->uri() ?? '').'|');
    }
}
