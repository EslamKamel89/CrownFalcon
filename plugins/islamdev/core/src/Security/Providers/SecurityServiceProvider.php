<?php

namespace IslamDev\Core\Security\Providers;

use Illuminate\Auth\Events\Login;
use Illuminate\Auth\Events\Logout;
use Illuminate\Cache\CacheManager;
use Illuminate\Contracts\Foundation\Application;
use Illuminate\Foundation\Http\Events\RequestHandled;
use Illuminate\Http\Request;
use Illuminate\Queue\Events\JobAttempted;
use Illuminate\Queue\Events\JobProcessing;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\ServiceProvider;
use IslamDev\Core\Localization\Http\Middleware\SetLocale;
use IslamDev\Core\Security\Auth\ContextualUserProvider;
use IslamDev\Core\Security\Permissions\ScopedPermissionRegistrar;
use Spatie\Permission\PermissionRegistrar;
use Stancl\Tenancy\Events\DatabaseMigrated;
use Stancl\Tenancy\Events\DatabaseRolledBack;
use Stancl\Tenancy\Events\EndingTenancy;
use Stancl\Tenancy\Events\InitializingTenancy;
use Stancl\Tenancy\Events\RevertedToCentralContext;
use Stancl\Tenancy\Events\TenancyBootstrapped;

final class SecurityServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        $this->app->singleton(ScopedPermissionRegistrar::class, static function (Application $app): ScopedPermissionRegistrar {
            return new ScopedPermissionRegistrar(new CacheManager($app));
        });

        $this->app->booted(function (): void {
            $this->app->instance(PermissionRegistrar::class, $this->app->make(ScopedPermissionRegistrar::class));
        });
    }

    public function boot(): void
    {
        $this->bootPermissionScope();

        Auth::provider('core-contextual-eloquent', static function (Application $app, array $config): ContextualUserProvider {
            return new ContextualUserProvider($app->make('hash'), $config['model'], $config['tenant']);
        });

        Event::listen(
            [InitializingTenancy::class, EndingTenancy::class],
            static function (): void {
                Auth::forgetGuards();
            },
        );

        Event::listen([Login::class, Logout::class], static function (Login|Logout $event): void {
            $request = app()->bound('request') ? app('request') : null;

            if ($request instanceof Request && $event->guard === Auth::getDefaultDriver()) {
                app(SetLocale::class)->refreshAfterAuthentication(
                    $request,
                    $event instanceof Login ? $event->user : null,
                );
            }
        });
    }

    private function bootPermissionScope(): void
    {
        Event::listen(TenancyBootstrapped::class, static function (TenancyBootstrapped $event): void {
            app(ScopedPermissionRegistrar::class)->selectScope((string) $event->tenancy->tenant->getTenantKey());
        });

        Event::listen(RevertedToCentralContext::class, static function (): void {
            app(ScopedPermissionRegistrar::class)->selectScope(null);
        });

        Event::listen([DatabaseMigrated::class, DatabaseRolledBack::class], static function (): void {
            app(ScopedPermissionRegistrar::class)->forgetCachedPermissions();
        });

        Event::listen([JobProcessing::class, JobAttempted::class], static function (JobProcessing|JobAttempted $event): void {
            if (in_array($event->connectionName, ['central', 'tenant'], true)) {
                app(ScopedPermissionRegistrar::class)->clearPermissionsCollection();
            }
        });

        Event::listen(RequestHandled::class, static function (): void {
            app(ScopedPermissionRegistrar::class)->clearPermissionsCollection();
        });
    }
}
