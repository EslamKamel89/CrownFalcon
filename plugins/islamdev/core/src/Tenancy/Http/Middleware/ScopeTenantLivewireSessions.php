<?php

namespace IslamDev\Core\Tenancy\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Stancl\Tenancy\Middleware\ScopeSessions;
use Symfony\Component\HttpFoundation\Response;

class ScopeTenantLivewireSessions
{
    public function handle(Request $request, Closure $next): Response
    {
        if (! tenancy()->initialized) {
            return $next($request);
        }

        return app(ScopeSessions::class)->handle($request, $next);
    }
}
