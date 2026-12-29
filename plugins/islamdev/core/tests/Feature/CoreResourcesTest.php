<?php

declare(strict_types=1);

use Illuminate\Contracts\Console\Kernel;
use IslamDev\Core\Console\MigrateCentral;
use IslamDev\Core\CoreMigrationPaths;
use IslamDev\Core\CoreServiceProvider;
use Symfony\Component\Console\Exception\InvalidOptionException;

test('Core declares its platform resources once and resolves them from the package', function (): void {
    $provider = $this->app->getProvider(CoreServiceProvider::class);
    $package = $provider->newPackage();
    $provider->configurePackage($package);

    expect($package->routeFileNames)->toBe(['platform']);
    expect($package->consoleCommands)->toBe([MigrateCentral::class]);

    $commands = $this->app->make(Kernel::class)->all();
    $viewPaths = $this->app['view']->getFinder()->getHints();
    $translations = $this->app['translator']->getLoader()->namespaces();

    expect($commands['core:migrate-central'])->toBeInstanceOf(MigrateCentral::class);
    expect($viewPaths['core'])->toBe([dirname(__DIR__, 2).'/resources/views']);
    expect(realpath($translations['core']))->toBe(dirname(__DIR__, 2).'/resources/lang');
    $this->get('/')->assertOk()->assertViewIs('core::welcome');
});

test('central setup rejects the path option before opening a database', function (array $paths): void {
    $kernel = $this->app->make(Kernel::class);

    expect(fn () => $kernel->call('core:migrate-central', ['--path' => $paths]))
        ->toThrow(InvalidOptionException::class, '--path');

    $this->assertNoDatabaseConnections();
})->with([
    'central only' => [[CoreMigrationPaths::central()]],
    'duplicate' => [[CoreMigrationPaths::central(), CoreMigrationPaths::central()]],
    'tenant only' => [[CoreMigrationPaths::tenant()]],
    'mixed ownership' => [[CoreMigrationPaths::central(), CoreMigrationPaths::tenant()]],
    'unknown' => [['/unknown']],
]);

test('central discovery preserves the historical migration keys', function (): void {
    $migrator = $this->app['migrator'];
    $paths = $migrator->paths();
    expect($paths)->toBe([CoreMigrationPaths::central()]);

    $keys = array_keys($migrator->getMigrationFiles($paths));
    expect($keys)->toContain(
        '0001_01_01_000000_create_users_table',
        '0001_01_01_000001_create_cache_table',
        '0001_01_01_000002_create_jobs_table',
        '2019_09_15_000010_create_tenants_table',
        '2019_09_15_000020_create_domains_table',
        '2026_09_07_090946_create_permission_tables',
    );
});

test('central setup excludes a real tenant migration', function (): void {
    $migrator = $this->app['migrator'];
    $centralPaths = [CoreMigrationPaths::central()];
    $tenantPath = CoreMigrationPaths::tenant();
    expect($tenantPath)->toBe(dirname(__DIR__, 2).'/database/migrations/tenant');

    $sentinel = '2099_01_01_000000_create_core_tenant_sentinel';
    $fixture = dirname(__DIR__).'/Fixtures/'.$sentinel.'.php.stub';
    $tenantFile = $tenantPath.'/'.$sentinel.'.php';
    expect(file_exists($tenantFile))->toBeFalse();

    try {
        expect(copy($fixture, $tenantFile))->toBeTrue();

        $centralKeys = array_keys($migrator->getMigrationFiles($centralPaths));
        $tenantKeys = array_keys($migrator->getMigrationFiles([$tenantPath]));
        expect($tenantKeys)->toContain($sentinel);
        expect(array_intersect($centralKeys, $tenantKeys))->toBe([]);

        $this->artisan('core:migrate-central')->assertSuccessful();
        $this->artisan('migrate:status', ['--database' => 'central'])
            ->expectsOutputToContain($centralKeys[0])
            ->doesntExpectOutputToContain($sentinel)
            ->assertSuccessful();

        $db = $this->app['db']->connection('central');
        $applied = $db->table('migrations')->orderBy('migration')->pluck('migration')->all();
        expect($applied)->toBe($centralKeys);
        expect($db->getSchemaBuilder()->hasTable('core_tenant_sentinel'))->toBeFalse();
    } finally {
        if (is_file($tenantFile)) {
            unlink($tenantFile);
        }
    }
});
