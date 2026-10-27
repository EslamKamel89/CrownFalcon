<?php

namespace IslamDev\Core;

use Filament\Support\Facades\FilamentView;
use Filament\View\PanelsRenderHook;
use Illuminate\Database\Events\MigrationStarted;
use Illuminate\Foundation\Events\LocaleUpdated;
use Illuminate\Support\Facades\Event;
use IslamDev\Core\Localization\Services\FilamentLocaleDirection;
use IslamDev\Core\Localization\Services\LocaleConfiguration;
use IslamDev\Core\Localization\Services\LocaleContext;
use IslamDev\Core\Localization\Services\LocaleResolver;
use IslamDev\Core\Tenancy\Listeners\EnsureCentralMigrationConnection;
use Override;
use Spatie\LaravelPackageTools\Package;

class CoreServiceProvider extends PackageServiceProvider {
    public const string NAME = 'core';

    public static function centralMigrationPath(): string {
        return dirname(__DIR__) . '/database/migrations/central';
    }

    public function configurePackage(Package $package): void {
        $package->name(self::NAME)->hasTranslations()->hasViews();
    }

    #[Override]
    public function packageRegistered(): void {
        parent::packageRegistered();

        $this->app->singleton(LocaleContext::class, fn(): LocaleContext => new LocaleContext(
            $this->app,
            $this->app->make(LocaleResolver::class),
            config('app.locale'),
        ));
    }

    #[Override]
    public function bootingPackage(): void {
        parent::bootingPackage();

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
            fn(): string => view('core::components.presentation-styles')->render(),
        );
    }
}
