<?php

declare(strict_types=1);

namespace IslamDev\Core;

use Illuminate\Contracts\Encryption\StringEncrypter;
use Illuminate\Contracts\Foundation\Application;
use Illuminate\Database\DatabaseManager;
use IslamDev\Core\Console\MigrateCentral;
use IslamDev\Core\Tenancy\TenantConnections;
use IslamDev\Core\Tenancy\TenantRegistry;
use IslamDev\Core\Tenancy\TenantServers;
use Spatie\LaravelPackageTools\Package;
use Spatie\LaravelPackageTools\PackageServiceProvider;

/** Load mandatory Core independently of database and optional module state. */
final class CoreServiceProvider extends PackageServiceProvider
{
    /**
     * Declare Core resources once during provider registration.
     *
     * @param  Package  $package  Core package created by Spatie.
     * @return void Configures the package without opening a database.
     */
    public function configurePackage(Package $package): void
    {
        $package->name('core')
            ->hasRoute('platform')
            ->hasConsoleCommands([MigrateCentral::class])
            ->hasViews()
            ->hasTranslations();
    }

    /**
     * Bind registration and scoped connections without opening either database at boot.
     *
     * @return void Resolves the explicit central handle only when requested.
     */
    public function packageRegistered(): void
    {
        $this->app->bind(TenantRegistry::class, static function (Application $app): TenantRegistry {
            return new TenantRegistry(
                $app->make(DatabaseManager::class)->connection('central'),
                new TenantServers(config('tenant_servers', [])),
                $app->make(StringEncrypter::class),
            );
        });

        $this->app->bind(TenantConnections::class, static function (Application $app): TenantConnections {
            return new TenantConnections(
                $app->make(DatabaseManager::class)->connection('central'),
                new TenantServers(config('tenant_servers', [])),
                $app->make(StringEncrypter::class),
            );
        });
    }

    /**
     * Include only central migrations in Laravel's default discovery.
     *
     * @return void Registers the path without running migrations.
     */
    public function packageBooted(): void
    {
        $this->loadMigrationsFrom(CoreMigrationPaths::central());
    }
}
