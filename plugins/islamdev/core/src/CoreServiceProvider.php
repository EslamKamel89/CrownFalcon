<?php

declare(strict_types=1);

namespace IslamDev\Core;

use Illuminate\Support\Facades\Blade;
use IslamDev\Core\Console\MigrateCentral;
use IslamDev\Core\Providers\CoreBindings;
use Livewire\Livewire;
use Spatie\LaravelPackageTools\Package;
use Spatie\LaravelPackageTools\PackageServiceProvider;

/** Load mandatory Core independently of database and optional module state. */
final class CoreServiceProvider extends PackageServiceProvider {
    /**
     * Declare Core resources once during provider registration.
     *
     * @param  Package  $package  Core package created by Spatie.
     * @return void Configures the package without opening a database.
     */
    public function configurePackage(Package $package): void {
        $package->name('core')
            ->hasRoute('platform')
            ->hasConsoleCommands([MigrateCentral::class])
            ->hasViews()
            ->hasTranslations();
    }

    /**
     * Register Core dependencies after package configuration.
     *
     * @return void Delegates service registration to CoreBindings.
     */
    public function packageRegistered(): void {
        CoreBindings::register($this->app);
    }

    /**
     * Register Core Blade and Livewire components and expose only central migrations to Laravel.
     *
     * @return void Registers the component and migration paths without running migrations.
     */
    public function packageBooted(): void {
        $views = __DIR__.'/../resources/views';

        Blade::anonymousComponentPath($views, 'core');
        Livewire::addNamespace(namespace: 'core', viewPath: $views, classNamespace: __NAMESPACE__);

        $this->loadMigrationsFrom(CoreMigrationPaths::central());
    }
}
