<?php

namespace IslamDev\Core\Tests\Fixtures\RoutingPackage\src;

use IslamDev\Core\PackageServiceProvider;
use Spatie\LaravelPackageTools\Package;

final class RoutingFixtureProvider extends PackageServiceProvider
{
    public function configurePackage(Package $package): void
    {
        $package->name('routing-fixture')->hasRoutes('web');
    }
}
