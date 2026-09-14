<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class EnsurePlatformHost {
    /**
     * Handle an incoming request.
     *
     * @param  Closure(Request): (Response)  $next
     */
    public function handle(Request $request, Closure $next): Response {
        if ($request->getHost() !== config('domains.platform')) {
            return response('Not Found', 404, [
                'Content-Type' => 'text/plain; charset=utf-8'
            ]);
        }
        return $next($request);
    }
}
