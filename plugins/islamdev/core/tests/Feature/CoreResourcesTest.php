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
});

test('the public landing page uses the configured application name', function (): void {
    config(['app.name' => 'Atlas & Co']);

    $this->get(route('platform.home'))
        ->assertOk()
        ->assertViewIs('core::landing.screens.index')
        ->assertSeeLivewire('core::landing.livewire.faq')
        ->assertSeeLivewire('core::landing.livewire.workspace')
        ->assertSeeLivewire('core::landing.livewire.setup')
        ->assertSeeText(['Starter', 'Business', 'Professional', 'Enterprise', 'Workspace details'])
        ->assertSeeText('Three months free on every plan.')
        ->assertSeeText('How do I get started?')
        ->assertSeeText('Northwind Studio')
        ->assertSeeText('Ship order')
        ->assertSeeText(['CRM', 'Manufacturing', 'Accounts', 'Accounting', 'Timesheets', 'Blogs', 'Plugin Manager'])
        ->assertDontSeeText('In development')
        ->assertDontSeeText('Registration is still closed')
        ->assertSee('<title>Atlas &amp; Co — Business Operating System</title>', false)
        ->assertSeeText('Atlas & Co');

    $this->assertNoDatabaseConnections();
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

test('central discovery includes the Core creation migrations', function (): void {
    $migrator = $this->app['migrator'];
    $paths = $migrator->paths();
    expect($paths)->toBe([CoreMigrationPaths::central()]);

    $keys = array_keys($migrator->getMigrationFiles($paths));
    expect($keys)->toContain(
        '0001_01_01_000000_create_users_table',
        '0001_01_01_000001_create_cache_table',
        '0001_01_01_000002_create_jobs_table',
        '2026_12_30_100003_create_central_tenants_table',
        '2026_12_30_100004_create_central_domains_table',
    );
});

test('fresh central setup excludes the retired permission schema', function (): void {
    $central = $this->app['db']->connection('central');
    $schema = $central->getSchemaBuilder();

    expect($schema->hasTable('users'))->toBeTrue();
    foreach (['permissions', 'roles', 'role_has_permissions', 'model_has_roles', 'model_has_permissions'] as $table) {
        expect($schema->hasTable($table))->toBeFalse("Unexpected central table: {$table}");
    }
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
