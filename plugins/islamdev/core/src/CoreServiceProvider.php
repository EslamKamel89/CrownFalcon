<?php

declare(strict_types=1);

namespace IslamDev\Core;

use IslamDev\Core\Console\MigrateCentral;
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
     * Include only central migrations in Laravel's default discovery.
     *
     * @return void Registers the path without running migrations.
     */
    public function packageBooted(): void
    {
        $this->loadMigrationsFrom(CoreMigrationPaths::central());
    }
}
