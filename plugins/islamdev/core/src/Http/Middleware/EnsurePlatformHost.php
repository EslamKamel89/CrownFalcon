<?php

declare(strict_types=1);

namespace IslamDev\Core\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/** Limit platform requests while protected panel access is unavailable. */
class EnsurePlatformHost
{
    /**
     * Reject foreign hosts and keep the panel read-only until Step 22.
     * Run before session handling, authentication and Livewire dispatch.
     *
     * @param  Request  $request  Incoming HTTP request.
     * @param  Closure(Request): (Response)  $next  Remaining middleware.
     * @return Response A denial or the downstream response.
     */
    public function handle(Request $request, Closure $next): Response
    {
        if ($request->getHost() !== config('domains.platform')) {
            return response('Not Found', 404, [
                'Content-Type' => 'text/plain; charset=utf-8',
            ]);
        }

        if ($request->is('admin/login') && in_array($request->method(), ['GET', 'HEAD'], true)) {
            return $next($request);
        }

        if ($request->is('admin', 'admin/*', 'filament/*', 'livewire*/update')) {
            return response('Forbidden', 403);
        }

        return $next($request);
    }
}
