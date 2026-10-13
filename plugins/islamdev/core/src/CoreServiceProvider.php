<?php

namespace IslamDev\Core;

use Spatie\LaravelPackageTools\Package;

class CoreServiceProvider extends PackageServiceProvider {
    public const string NAME = 'core';
    public function configurePackage(Package $package): void {
        $package->name(self::NAME);
    }
}
