<?php

declare(strict_types=1);

use IslamDev\Core\CoreServiceProvider;
use Spatie\LaravelPackageTools\PackageServiceProvider;

test('Core finishes booting without connecting to application storage', function (): void {
    expect($this->app->isBooted())->toBeTrue();
    $provider = $this->app->getProvider(CoreServiceProvider::class);
    expect($provider)->toBeInstanceOf(CoreServiceProvider::class)->toBeInstanceOf(PackageServiceProvider::class);

    $package = $provider->newPackage();
    $provider->configurePackage($package);
    expect($package->name)->toBe('core');
    $this->assertNoDatabaseConnections();
});
