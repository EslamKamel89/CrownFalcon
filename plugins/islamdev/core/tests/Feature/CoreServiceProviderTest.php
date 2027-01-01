<?php

declare(strict_types=1);

use IslamDev\Core\CoreServiceProvider;
use IslamDev\Core\Http\Middleware\EnsurePlatformHost;
use IslamDev\Core\Tenancy\TenantConnections;
use IslamDev\Core\Tenancy\TenantProvisioner;
use IslamDev\Core\Tenancy\TenantRegistry;
use IslamDev\Core\Tenancy\TenantServers;

test('the host declares and loads mandatory Core once without opening a database', function (): void {
    $providers = require base_path('bootstrap/providers.php');

    expect(array_keys($providers, CoreServiceProvider::class, true))->toHaveCount(1);
    expect($this->app->getProviders(CoreServiceProvider::class))->toHaveCount(1);
    expect($this->app->bound(EnsurePlatformHost::class))->toBeTrue();
    expect($this->app->bound(TenantServers::class))->toBeTrue();
    expect($this->app->bound(TenantProvisioner::class))->toBeTrue();
    expect($this->app->bound(TenantRegistry::class))->toBeTrue();
    expect($this->app->bound(TenantConnections::class))->toBeTrue();
    expect((new ReflectionClass(CoreServiceProvider::class))->getFileName())
        ->toBe(base_path('plugins/islamdev/core/src/CoreServiceProvider.php'));
    expect($this->app['db']->getConnections())->toBe([]);
});
