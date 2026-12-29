<?php

declare(strict_types=1);

namespace IslamDev\Core;

use Spatie\LaravelPackageTools\Package;
use Spatie\LaravelPackageTools\PackageServiceProvider;

/** Load mandatory Core independently of database and optional module state. */
final class CoreServiceProvider extends PackageServiceProvider
{
    /**
     * Name the mandatory package during provider registration.
     *
     * @param  Package  $package  Core package created by Spatie.
     * @return void Sets the package name in place.
     */
    public function configurePackage(Package $package): void
    {
        $package->name('core');
    }
}
