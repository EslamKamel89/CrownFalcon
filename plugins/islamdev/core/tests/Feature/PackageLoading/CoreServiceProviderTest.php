<?php

use Illuminate\Support\Facades\DB;
use IslamDev\Core\CoreServiceProvider;
use IslamDev\Core\PackageServiceProvider;
use IslamDev\Core\Tests\Helpers\CoreLoaderProbe;
use Spatie\LaravelPackageTools\PackageServiceProvider as SpatiePackageServiceProvider;

it('boots Core exactly once without database access or optional module state', function () {
    $probe = new CoreLoaderProbe;

    try {
        $result = $probe->run('inspect');

        expect($result)->toBe([
            'booted' => true,
            'cached' => false,
            'package_name' => 'core',
            'explicit_registrations' => 1,
            'configured_registrations' => 1,
            'registered_instances' => 1,
        ]);
    } finally {
        $probe->cleanup();
    }
});

it('boots Core exactly once from cached configuration in a new process', function () {
    $probe = new CoreLoaderProbe;

    try {
        expect($probe->run('cache'))->toBe(['cache_created' => true]);

        $result = $probe->run('inspect');

        expect($result)->toBe([
            'booted' => true,
            'cached' => true,
            'package_name' => 'core',
            'explicit_registrations' => 1,
            'configured_registrations' => 1,
            'registered_instances' => 1,
        ]);
    } finally {
        $probe->cleanup();
    }
});

it('registers concrete Core through its shared base in central context', function () {
    $provider = $this->app->getProvider(CoreServiceProvider::class);

    expect($provider)->toBeInstanceOf(PackageServiceProvider::class);
    expect((new ReflectionClass(PackageServiceProvider::class))->isAbstract())->toBeTrue();
    expect($this->app->getLoadedProviders())->not->toHaveKey(PackageServiceProvider::class);
    expect(CoreServiceProvider::NAME)->toBe('core');
    expect(DB::getDefaultConnection())->toBe('central');
    expect(DB::selectOne('SELECT current_database() AS name')->name)->toBe('crownfalcon_test');
});

it('keeps Core available across real tenant and central context changes', function () {
    $provider = $this->app->getProvider(CoreServiceProvider::class);
    $packageProperty = new ReflectionProperty(SpatiePackageServiceProvider::class, 'package');

    expect($provider)->toBeInstanceOf(CoreServiceProvider::class);

    try {
        $tenantA = $this->tenantFixtures->create('core-availability-a');
        $tenantB = $this->tenantFixtures->create('core-availability-b');

        $contexts = [
            [null, 'central', 'crownfalcon_test'],
            [$tenantA, 'tenant', $tenantA->tenancy_db_name],
            [$tenantB, 'tenant', $tenantB->tenancy_db_name],
            [null, 'central', 'crownfalcon_test'],
        ];

        foreach ($contexts as [$tenant, $connection, $database]) {
            if ($tenant === null) {
                tenancy()->end();
            } else {
                tenancy()->initialize($tenant);
            }

            expect(DB::getDefaultConnection())->toBe($connection);
            expect(DB::selectOne('SELECT current_database() AS name')->name)->toBe($database);
            expect($this->app->getProvider(CoreServiceProvider::class))->toBe($provider);
            expect($this->app->getProviders(CoreServiceProvider::class))->toHaveCount(1);
            expect($packageProperty->getValue($provider)->name)->toBe('core');
        }
    } finally {
        $this->tenantFixtures->cleanup();
    }
});
