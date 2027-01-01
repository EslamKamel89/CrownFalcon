<?php

declare(strict_types=1);

namespace IslamDev\Core\Http\Middleware;

use Closure;
use Illuminate\Contracts\Config\Repository;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/** Limit platform requests while protected panel access is unavailable. */
final readonly class EnsurePlatformHost {
    /** @param Repository $config Application configuration at the HTTP boundary. */
    public function __construct(private Repository $config) {
    }

    /**
     * Reject foreign hosts and block admin requests and Livewire updates during reconstruction.
     * Run before session handling, authentication and Livewire dispatch.
     *
     * @param  Request  $request  Incoming HTTP request.
     * @param  Closure(Request): (Response)  $next  Remaining middleware.
     * @return Response A denial or the downstream response.
     */
    public function handle(Request $request, Closure $next): Response {
        $platform = $this->config->get('domains.platform');
        if ($request->getHost() !== $platform) {
            return response('Not Found', 404, [
                'Content-Type' => 'text/plain; charset=utf-8',
            ]);
        }

        if ($request->is('admin', 'admin/*', 'livewire*/update')) {
            return response('Forbidden', 403);
        }

        return $next($request);
    }
}
