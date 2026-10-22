<?php

namespace IslamDev\Core;

use IslamDev\Core\Localization\Services\LocaleConfiguration;
use IslamDev\Core\Localization\Services\LocaleContext;
use IslamDev\Core\Localization\Services\LocaleResolver;
use Override;
use Spatie\LaravelPackageTools\Package;

class CoreServiceProvider extends PackageServiceProvider {
    public const string NAME = 'core';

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

        LocaleConfiguration::validate(
            config('app.supported_locales'),
            config('app.locale'),
            config('app.fallback_locale'),
        );

        $this->app->make(LocaleContext::class);
    }
}
