<?php

namespace IslamDev\Core;

use Filament\Support\Facades\FilamentView;
use Filament\View\PanelsRenderHook;
use Illuminate\Database\Events\MigrationStarted;
use Illuminate\Foundation\Events\LocaleUpdated;
use Illuminate\Routing\Router;
use Illuminate\Support\Facades\Event;
use IslamDev\Core\Localization\Services\FilamentLocaleDirection;
use IslamDev\Core\Localization\Services\LocaleConfiguration;
use IslamDev\Core\Localization\Services\LocaleContext;
use IslamDev\Core\Localization\Services\LocaleResolver;
use IslamDev\Core\Tenancy\Commands\MigrateAllTenants;
use IslamDev\Core\Tenancy\Commands\MigrateTenants;
use IslamDev\Core\Tenancy\Commands\MigrateTenantsFresh;
use IslamDev\Core\Tenancy\Commands\RollbackTenantMigrations;
use IslamDev\Core\Tenancy\Console\Commands\CreateLocalTenant;
use IslamDev\Core\Tenancy\Listeners\BootstrapTenancySafely;
use IslamDev\Core\Tenancy\Listeners\EnsureCentralMigrationConnection;
use Override;
use Spatie\LaravelPackageTools\Package;
use Stancl\Tenancy\Commands\Migrate;
use Stancl\Tenancy\Commands\MigrateFresh;
use Stancl\Tenancy\Commands\Rollback;
use Stancl\Tenancy\Events\TenancyEnded;
use Stancl\Tenancy\Events\TenancyInitialized;
use Stancl\Tenancy\Listeners\RevertToCentralContext;
use Stancl\Tenancy\Middleware\ScopeSessions;

class CoreServiceProvider extends PackageServiceProvider
{
    public const string NAME = 'core';

    /**
     * Locate the central migrations owned by Core so callers can keep platform
     * schema changes separate from tenant schema changes.
     *
     * Takes no arguments. The installed package location determines the returned
     * absolute directory path. It does not check the directory or run migrations.
     *
     * @return string Absolute path to Core's central migration directory.
     */
    public static function centralMigrationPath(): string
    {
        return dirname(__DIR__).'/database/migrations/central';
    }

    /**
     * Locate Core's tenant migration directory for tenant eligibility configuration
     * and tenant database operations.
     *
     * Takes no arguments. The installed package location determines the returned
     * absolute directory path. It does not check eligibility, register the directory
     * with the central migrator, or run migrations.
     *
     * @return string Absolute path to Core's tenant migration directory.
     */
    public static function tenantMigrationPath(): string
    {
        return dirname(__DIR__).'/database/migrations/tenant';
    }

    /**
     * Describe Core's package name and declare translations, views, routes, and
     * the provisioning command through the Package Tools lifecycle.
     *
     * Accepts the mutable package definition supplied by Package Tools. Sets its
     * name to core and declares translations, views, routes, and the command. Changes
     * the supplied definition without loading resources or querying tenant state.
     * The eventual resource locations depend on the package's configured base path.
     *
     * @param  Package  $package  The package definition to configure for mandatory Core.
     */
    public function configurePackage(Package $package): void
    {
        $package->name(self::NAME)
            ->hasTranslations()
            ->hasViews()
            ->hasRoutes('platform', 'tenant')
            ->hasCommands(CreateLocalTenant::class, MigrateAllTenants::class);
    }

    /**
     * Choose Core's tenant migration commands and shared locale-context service
     * when Package Tools finishes registering the package definition.
     *
     * Takes no arguments and returns no value. Changes the application container:
     * Stancl's existing migrate, rollback and fresh command keys resolve to Core's
     * adapters, and LocaleContext is registered as a shared service. Its application
     * default locale is captured from app.locale when that service is first resolved.
     *
     * Requires the provider's application container. Existing or later container
     * bindings affect which services callers receive. Registration does not resolve
     * the command adapters, select tenants, query their state, or run migrations.
     */
    #[Override]
    public function packageRegistered(): void
    {
        parent::packageRegistered();

        $this->app->singleton(Migrate::class, MigrateTenants::class);
        $this->app->singleton(Rollback::class, RollbackTenantMigrations::class);
        $this->app->singleton(MigrateFresh::class, MigrateTenantsFresh::class);

        $this->app->singleton(LocaleContext::class, fn (): LocaleContext => new LocaleContext(
            $this->app,
            $this->app->make(LocaleResolver::class),
            config('app.locale'),
        ));
    }

    /**
     * Prepare Core's request routing, migrations, and locale-aware presentation during
     * package boot so central schema discovery and panel direction are available.
     *
     * Takes no arguments and returns no value. Depends on the application container,
     * the supported-locale registry, configured default/fallback locales and the
     * current application locale. Invalid locale configuration stops boot; service
     * resolution or translation failures also propagate to the caller. Configuration
     * must be valid even when no tenant is initialized.
     *
     * Registers route middleware groups and tenancy lifecycle listeners without
     * resolving a tenant. Registers Core's central migration directory and its connection guard;
     * it does not execute migrations. Resolves the shared locale context, updates
     * Filament's translated layout direction for the current locale, and registers
     * a listener to update direction after future locale changes. Also registers
     * the Core presentation-styles view for rendering at the panel head-end hook;
     * that view is rendered later when the hook runs.
     *
     * @throws \InvalidArgumentException If supported locale metadata is invalid or
     *                                   the configured default/fallback locale is not enabled.
     */
    #[Override]
    public function bootingPackage(): void
    {
        parent::bootingPackage();

        $this->bootTenancyRouting();

        $this->loadMigrationsFrom(self::centralMigrationPath());
        Event::listen(MigrationStarted::class, EnsureCentralMigrationConnection::class);

        LocaleConfiguration::validate(
            config('app.supported_locales'),
            config('app.locale'),
            config('app.fallback_locale'),
        );

        $this->app->make(LocaleContext::class);

        Event::listen(LocaleUpdated::class, function (LocaleUpdated $event): void {
            $this->app->make(FilamentLocaleDirection::class)->synchronize($event->locale);
        });

        $this->app->make(FilamentLocaleDirection::class)->synchronize($this->app->getLocale());

        FilamentView::registerRenderHook(
            PanelsRenderHook::HEAD_END,
            fn (): string => view('core::components.presentation-styles')->render(),
        );
    }

    private function bootTenancyRouting(): void
    {
        $router = $this->app->make(Router::class);
        $router->middlewareGroup('core.platform', ['web']);
        $router->middlewareGroup('core.tenant', ['web', ScopeSessions::class]);

        Event::listen(TenancyInitialized::class, [BootstrapTenancySafely::class, 'bootstrap']);
        Event::listen(TenancyEnded::class, RevertToCentralContext::class);
        Event::listen(TenancyEnded::class, [BootstrapTenancySafely::class, 'reset']);
    }
}
