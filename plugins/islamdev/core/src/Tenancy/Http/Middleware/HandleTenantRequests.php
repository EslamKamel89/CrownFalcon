<?php

namespace IslamDev\Core\Tenancy\Http\Middleware;

use Closure;
use Filament\Facades\Filament;
use Filament\Navigation\NavigationManager;
use Illuminate\Http\Request;
use Illuminate\Routing\Router;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Session;
use Illuminate\Support\Facades\URL;
use IslamDev\Core\Localization\Services\LocaleContext;
use IslamDev\Core\Tenancy\Services\TenantDatabaseUnavailable;
use Livewire\Livewire;
use Stancl\Tenancy\Contracts\TenantCouldNotBeIdentifiedException;
use Stancl\Tenancy\Middleware\InitializeTenancyBySubdomain;
use Stancl\Tenancy\Resolvers\DomainTenantResolver;
use Symfony\Component\HttpFoundation\Response;

class HandleTenantRequests
{
    public const string AUTH_SCOPE = 'core.auth.scope';

    public function __construct(
        private Router $router,
        private LocaleContext $locales,
    ) {}

    public function handle(Request $request, Closure $next): Response
    {
        $previousGuard = Auth::getDefaultDriver();
        $previousResolver = Auth::userResolver();
        $previousTenantParameter = URL::getDefaultParameters()['tenant'] ?? null;

        try {
            Livewire::flushState();
            $this->locales->reset();
            $this->forgetRequestState();
            tenancy()->end();
            DomainTenantResolver::$currentDomain = null;
            $platform = config('domains.platform');
            $host = $request->getHost();

            if ($host === $platform) {
                return $this->dispatchInScope($request, $next, 'web', '');
            }

            $pattern = '/\A(?<subdomain>[a-z0-9](?:[a-z0-9-]{0,61}[a-z0-9])?)\.'
                .preg_quote($platform, '/').'\z/';

            if (preg_match($pattern, $host, $matches) !== 1) {
                return $this->notFound();
            }

            // Match without dispatching; only the configured Livewire endpoints may be shared.
            $route = $this->router->getRoutes()->match($request);

            if (
                $route->getDomain() !== '{tenant}.'.$platform
                && ! $route->named('tenant-aware.livewire.update', 'tenant-aware.livewire.script')
            ) {
                return $this->notFound();
            }

            URL::defaults(['tenant' => $matches['subdomain']]);

            return app(InitializeTenancyBySubdomain::class)->handle(
                $request,
                fn (Request $request): Response => $this->dispatchInScope(
                    $request,
                    $next,
                    'tenant',
                    (string) tenant()->getTenantKey(),
                ),
            );
        } catch (TenantDatabaseUnavailable $exception) {
            report($exception);

            if ($request->is('api/*') || $request->expectsJson()) {
                return response()->json(['message' => $exception->getMessage()], 500);
            }

            return response($exception->getMessage(), 500, [
                'Content-Type' => 'text/plain; charset=utf-8',
            ]);
        } catch (TenantCouldNotBeIdentifiedException) {
            return $this->notFound();
        } finally {
            try {
                tenancy()->end();
            } finally {
                try {
                    DomainTenantResolver::$currentDomain = null;
                    $this->forgetRequestState();
                } finally {
                    $request->attributes->remove(self::AUTH_SCOPE);
                    Auth::setDefaultDriver($previousGuard);
                    Auth::resolveUsersUsing($previousResolver);
                    URL::defaults(['tenant' => $previousTenantParameter]);
                    $this->locales->reset();
                }
            }
        }
    }

    private function dispatchInScope(Request $request, Closure $next, string $guard, string $tenantId): Response
    {
        $request->attributes->set(self::AUTH_SCOPE, $tenantId);
        Auth::shouldUse($guard);

        return $next($request);
    }

    private function forgetRequestState(): void
    {
        app('session')->forgetDrivers();
        app()->forgetInstance('session.store');
        Session::clearResolvedInstance('session');
        Auth::forgetGuards();
        app()->forgetInstance(NavigationManager::class);
        app()->forgetInstance('filament');
        Filament::clearResolvedInstance('filament');
    }

    private function notFound(): Response
    {
        return response('Not Found', 404, [
            'Content-Type' => 'text/plain; charset=utf-8',
        ]);
    }
}
