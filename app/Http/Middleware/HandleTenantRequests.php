<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Illuminate\Routing\Router;
use Illuminate\Support\Facades\DB;
use Stancl\Tenancy\Contracts\TenantCouldNotBeIdentifiedException;
use Stancl\Tenancy\Middleware\InitializeTenancyBySubdomain;
use Stancl\Tenancy\Resolvers\DomainTenantResolver;
use Symfony\Component\HttpFoundation\Response;

class HandleTenantRequests
{
    public function __construct(private Router $router) {}

    public function handle(Request $request, Closure $next): Response
    {
        tenancy()->end();
        DomainTenantResolver::$currentDomain = null;

        try {
            $platform = config('domains.platform');
            $host = $request->getHost();

            if ($host === $platform) {
                return $next($request);
            }

            $pattern = '/\A[a-z0-9](?:[a-z0-9-]{0,61}[a-z0-9])?\.'
                .preg_quote($platform, '/').'\z/';

            if (preg_match($pattern, $host) !== 1) {
                return $this->notFound();
            }

            // Match without dispatching: domainless package routes must not run on tenant hosts.
            $route = $this->router->getRoutes()->match($request);

            if ($route->getDomain() !== '{tenant}.'.$platform) {
                return $this->notFound();
            }

            return app(InitializeTenancyBySubdomain::class)->handle(
                $request,
                function (Request $request) use ($next): Response {
                    // Open the connection now so even a page without queries fails on broken credentials.
                    DB::connection('tenant')->getPdo();

                    return $next($request);
                },
            );
        } catch (TenantCouldNotBeIdentifiedException) {
            return $this->notFound();
        } finally {
            tenancy()->end();
            DomainTenantResolver::$currentDomain = null;
        }
    }

    private function notFound(): Response
    {
        return response('Not Found', 404, [
            'Content-Type' => 'text/plain; charset=utf-8',
        ]);
    }
}
