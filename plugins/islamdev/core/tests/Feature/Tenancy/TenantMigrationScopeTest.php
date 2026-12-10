<?php

namespace IslamDev\Core\Tests\Feature\Tenancy;

use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Schema;
use IslamDev\Core\CoreServiceProvider;
use IslamDev\Core\Tenancy\Models\Tenant;
use IslamDev\Core\Tests\Helpers\ProvisioningProbe;
use IslamDev\Core\Tests\Helpers\TenantMigrationScopeProbe;
use LogicException;
use RuntimeException;
use Stancl\Tenancy\Events\DatabaseMigrated;

it('resolves mandatory Core for an unsaved tenant without optional module state', function () {
    $probe = new TenantMigrationScopeProbe;

    try {
        $tenant = new Tenant;
        expect($tenant->exists)->toBeFalse();
        expect($probe->resolver->resolve($tenant))->toBe([realpath(CoreServiceProvider::tenantMigrationPath())]);
        expect(app('migrator')->paths())->not->toContain(CoreServiceProvider::tenantMigrationPath());
    } finally {
        $probe->cleanup();
    }
});

it('executes distinguishable central and eligible tenant migrations only on their intended databases', function () {
    $probe = new TenantMigrationScopeProbe;

    try {
        $probe->migration('central', 'central');
        $probe->migration('core', 'core');
        $probe->migration('eligible', 'extra');
        $probe->migration('ineligible', 'excluded');
        $central = $probe->centralConnection();

        expect(Artisan::call('migrate', [
            '--database' => $central,
            '--path' => [$probe->path('central')],
            '--realpath' => true,
            '--force' => true,
            '--no-interaction' => true,
        ]))->toBe(0);
        expect(Schema::connection($central)->hasTable($probe->table('central')))->toBeTrue();
        expect(Schema::connection($central)->hasTable($probe->table('core')))->toBeFalse();
        expect(Schema::connection($central)->hasTable($probe->table('extra')))->toBeFalse();
        $centralBefore = $probe->snapshotConnection($central);

        $tenant = $probe->create(true);

        expect($probe->hasTable($tenant, 'core'))->toBeTrue();
        expect($probe->hasTable($tenant, 'extra'))->toBeTrue();
        expect($probe->hasTable($tenant, 'excluded'))->toBeFalse();
        expect($probe->hasTable($tenant, 'central'))->toBeFalse();
        expect(array_column($probe->history($tenant), 'migration'))->toBe([
            '2026_12_01_000001_create_tenant_users_table',
            '2026_12_01_000002_add_language_to_tenant_users_table',
            '2026_12_10_000001_create_tenant_permission_tables',
            $probe->identity('core'), $probe->identity('extra'),
        ]);
        expect($probe->snapshotConnection($central))->toBe($centralBefore);
        expect(Schema::connection('central')->hasTable($probe->table('core')))->toBeFalse();
        expect(Schema::connection('central')->hasTable($probe->table('extra')))->toBeFalse();

        $before = $probe->snapshot($tenant);
        $sharedCentralBefore = $probe->snapshotConnection('central');
        expect($probe->command('tenants:migrate', $tenant))->toBe(0);
        expect($probe->snapshot($tenant))->toBe($before);
        expect($probe->snapshotConnection('central'))->toBe($sharedCentralBefore);
    } finally {
        $probe->cleanup();
    }
});

it('preserves real historical migration rows and data when a legacy tenant file moves into Core', function () {
    $probe = new TenantMigrationScopeProbe;

    try {
        $legacy = $probe->migration('legacy', 'history');
        $tenant = $probe->create();
        expect($probe->within($tenant, fn (): int => Artisan::call('migrate', [
            '--database' => 'tenant',
            '--path' => [$probe->path('legacy')],
            '--realpath' => true,
            '--force' => true,
            '--no-interaction' => true,
        ])))->toBe(0);
        $before = $probe->snapshot($tenant);
        $history = $probe->history($tenant);
        expect(array_column($history, 'migration'))->toContain($probe->identity('history'));
        expect($before['rows'][$probe->table('history')])->toBe([['marker' => 'preserve-me']]);
        $probe->moveIntoCore($legacy);

        expect($probe->command('tenants:migrate', $tenant))->toBe(0);
        expect($probe->command('tenants:migrate', $tenant))->toBe(0);

        expect($probe->history($tenant))->toBe($history);
        expect($probe->snapshot($tenant))->toBe($before);
        expect(ProvisioningProbe::attempt($probe->label($tenant)))->toBe(0);
        ProvisioningProbe::assertCentralAndUnlocked($probe->label($tenant));
    } finally {
        $probe->cleanup();
    }
});

it('detects pending migrations in a second eligible directory and reports healthy only after execution', function () {
    $probe = new TenantMigrationScopeProbe;

    try {
        $probe->migration('core', 'core');
        $tenant = $probe->create(true);
        $probe->migration('eligible', 'pending');
        $probe->migration('ineligible', 'excluded');
        $before = $probe->snapshot($tenant);

        expect(ProvisioningProbe::attempt($probe->label($tenant)))->toBe(1);

        expect(Artisan::output())->toContain('existing tenant health check');
        expect($probe->snapshot($tenant))->toBe($before);
        ProvisioningProbe::assertCentralAndUnlocked($probe->label($tenant));
        expect($probe->command('tenants:migrate', $tenant))->toBe(0);
        expect($probe->hasTable($tenant, 'pending'))->toBeTrue();
        expect($probe->hasTable($tenant, 'excluded'))->toBeFalse();
        expect(ProvisioningProbe::attempt($probe->label($tenant)))->toBe(0);
        ProvisioningProbe::assertCentralAndUnlocked($probe->label($tenant));
    } finally {
        $probe->cleanup();
    }
});

it('normalizes repeated directory aliases without duplicate execution or false identity collisions', function () {
    $probe = new TenantMigrationScopeProbe;

    try {
        $probe->migration('eligible', 'extra');
        $tenant = $probe->create(true);
        $probe->resolver->additionalByTenant[(string) $tenant->id] = [
            $probe->path('eligible'), $probe->path('eligible').'/.',
            CoreServiceProvider::tenantMigrationPath().'/.',
        ];
        $before = $probe->snapshot($tenant);

        expect($probe->resolver->resolve($tenant))->toBe([
            realpath(CoreServiceProvider::tenantMigrationPath()), realpath($probe->path('eligible')),
        ]);
        expect($probe->command('tenants:migrate', $tenant))->toBe(0);

        expect($probe->snapshot($tenant))->toBe($before);
    } finally {
        $probe->cleanup();
    }
});

it('rejects ambiguous identities before migration, rollback or fresh can change a tenant', function (string $command) {
    $probe = new TenantMigrationScopeProbe;

    try {
        $probe->migration('core', 'core');
        $tenant = $probe->create();
        $duplicate = $probe->migration('duplicate', 'core');
        $probe->resolver->additionalByTenant[(string) $tenant->id] = [$probe->path('duplicate')];
        $before = $probe->snapshot($tenant);
        $centralBefore = $probe->snapshotConnection('central');

        expect(fn (): int => $probe->command($command, $tenant))
            ->toThrow(LogicException::class, 'Duplicate eligible tenant migration identity');

        expect($probe->snapshot($tenant))->toBe($before);
        expect($probe->snapshotConnection('central'))->toBe($centralBefore);
        expect(tenancy()->initialized)->toBeFalse();
        expect(DB::getDefaultConnection())->toBe('central');
        $probe->remove($duplicate);
        expect($probe->command('tenants:migrate', $tenant))->toBe(0);
        expect($probe->snapshot($tenant))->toBe($before);
    } finally {
        $probe->cleanup();
    }
})->with(['migrate' => 'tenants:migrate', 'rollback' => 'tenants:rollback', 'fresh before wipe' => 'tenants:migrate-fresh']);

it('rejects central, missing and relative directories supplied as tenant contributions', function (string $kind) {
    $probe = new TenantMigrationScopeProbe;

    try {
        $tenant = new Tenant;
        $tenant->id = 'core18-unsaved';
        $directory = match ($kind) {
            'central' => CoreServiceProvider::centralMigrationPath(),
            'root' => database_path('migrations'),
            'missing' => $probe->path('eligible').'/missing',
            'relative' => 'database/migrations/tenant',
        };
        $probe->resolver->additionalByTenant[(string) $tenant->id] = [$directory];

        expect(fn (): array => $probe->resolver->resolve($tenant))->toThrow(LogicException::class);
    } finally {
        $probe->cleanup();
    }
})->with(['Core central directory' => 'central', 'root central directory' => 'root', 'missing directory' => 'missing', 'relative directory' => 'relative']);

it('rejects a baseline that is not a list containing mandatory Core', function (string $kind) {
    $probe = new TenantMigrationScopeProbe;
    $original = config('tenancy.migration_parameters.--path');

    try {
        config(['tenancy.migration_parameters.--path' => match ($kind) {
            'empty' => [],
            'null' => null,
            'associative' => ['core' => CoreServiceProvider::tenantMigrationPath()],
            'without-core' => [$probe->path('eligible')],
        }]);

        expect(fn (): array => $probe->resolver->resolve(new Tenant))->toThrow(LogicException::class);
    } finally {
        config(['tenancy.migration_parameters.--path' => $original]);
        $probe->cleanup();
    }
})->with(['empty list' => 'empty', 'missing value' => 'null', 'associative array' => 'associative', 'Core omitted' => 'without-core']);

it('resolves each tenant independently in one command and in subsequent calls on the reused application', function () {
    $probe = new TenantMigrationScopeProbe;

    try {
        $tenantA = $probe->create(true);
        $tenantB = $probe->create();
        $probe->migration('core', 'core');
        $probe->migration('eligible', 'extra');
        $probe->migration('ineligible', 'excluded');
        $completed = [];
        Event::listen(DatabaseMigrated::class, function (DatabaseMigrated $event) use (&$completed): void {
            $completed[] = (string) $event->tenant->getTenantKey();
        });

        expect(Artisan::call('tenants:migrate', [
            '--tenants' => [$tenantA->id, $tenantB->id], '--force' => true, '--no-interaction' => true,
        ]))->toBe(0);

        expect($probe->hasTable($tenantA, 'core'))->toBeTrue();
        expect($probe->hasTable($tenantB, 'core'))->toBeTrue();
        expect($probe->hasTable($tenantA, 'extra'))->toBeTrue();
        expect($probe->hasTable($tenantB, 'extra'))->toBeFalse();
        expect($probe->hasTable($tenantA, 'excluded'))->toBeFalse();
        expect($probe->hasTable($tenantB, 'excluded'))->toBeFalse();
        $beforeA = $probe->snapshot($tenantA);
        $beforeB = $probe->snapshot($tenantB);
        expect(Artisan::call('tenants:migrate', [
            '--tenants' => [$tenantB->id, $tenantA->id], '--force' => true, '--no-interaction' => true,
        ]))->toBe(0);
        expect($probe->snapshot($tenantA))->toBe($beforeA);
        expect($probe->snapshot($tenantB))->toBe($beforeB);
        expect($completed)->toBe([$tenantA->id, $tenantB->id, $tenantB->id, $tenantA->id]);
        expect(tenancy()->initialized)->toBeFalse();
        expect(DB::getDefaultConnection())->toBe('central');
    } finally {
        $probe->cleanup();
    }
});

it('restores the caller context after a failing migration and permits a later healthy operation', function (bool $tenantCaller) {
    $probe = new TenantMigrationScopeProbe;

    try {
        $probe->migration('core', 'core');
        $tenantA = $probe->create(true);
        $tenantB = $probe->create();
        $beforeA = $probe->snapshot($tenantA);
        $beforeB = $probe->snapshot($tenantB);
        $failure = $probe->migration('eligible', 'failure', true);
        if ($tenantCaller) {
            tenancy()->initialize($tenantB);
        }

        expect(fn (): int => $probe->command('tenants:migrate', $tenantA))
            ->toThrow(RuntimeException::class, 'Controlled Step 18 migration failure.');

        expect(tenancy()->initialized)->toBe($tenantCaller);
        expect(tenancy()->tenant?->getTenantKey())->toBe($tenantCaller ? $tenantB->id : null);
        expect(DB::getDefaultConnection())->toBe($tenantCaller ? 'tenant' : 'central');
        expect(DB::selectOne('SELECT current_database() AS name')->name)
            ->toBe($tenantCaller ? $tenantB->tenancy_db_name : 'crownfalcon_test');
        expect($probe->snapshot($tenantA))->toBe($beforeA);
        expect($probe->snapshot($tenantB))->toBe($beforeB);
        tenancy()->end();
        $probe->remove($failure);
        $probe->migration('eligible', 'recovery');
        expect($probe->command('tenants:migrate', $tenantA))->toBe(0);
        expect($probe->hasTable($tenantA, 'recovery'))->toBeTrue();
        expect($probe->snapshot($tenantB))->toBe($beforeB);
        expect(tenancy()->initialized)->toBeFalse();
        expect(DB::getDefaultConnection())->toBe('central');
    } finally {
        $probe->cleanup();
    }
})->with(['central caller' => false, 'tenant B caller' => true]);

it('rejects command overrides without changing the selected tenant or central database', function (array $override) {
    $probe = new TenantMigrationScopeProbe;

    try {
        $probe->migration('core', 'core');
        $tenant = $probe->create();
        $before = $probe->snapshot($tenant);
        $centralBefore = $probe->snapshotConnection('central');

        expect(fn (): int => $probe->command('tenants:migrate', $tenant, $override))->toThrow(LogicException::class);

        expect($probe->snapshot($tenant))->toBe($before);
        expect($probe->snapshotConnection('central'))->toBe($centralBefore);
        expect($probe->command('tenants:migrate', $tenant))->toBe(0);
        expect(tenancy()->initialized)->toBeFalse();
        expect(DB::getDefaultConnection())->toBe('central');
    } finally {
        $probe->cleanup();
    }
})->with([
    'central connection' => [['--database' => 'central']],
    'path override' => [['--path' => ['/work/not-eligible'], '--realpath' => true]],
    'schema override' => [['--schema-path' => '/work/not-eligible.sql']],
]);

it('rolls back both eligible directories on the selected tenant and can migrate them again', function () {
    $probe = new TenantMigrationScopeProbe;

    try {
        $probe->migration('core', 'core');
        $probe->migration('eligible', 'extra');
        $tenantA = $probe->create(true);
        $tenantB = $probe->create();
        $beforeB = $probe->snapshot($tenantB);

        expect($probe->command('tenants:rollback', $tenantA))->toBe(0);

        expect($probe->hasTable($tenantA, 'core'))->toBeFalse();
        expect($probe->hasTable($tenantA, 'extra'))->toBeFalse();
        expect($probe->history($tenantA))->toBe([]);
        expect($probe->snapshot($tenantB))->toBe($beforeB);
        expect($probe->command('tenants:migrate', $tenantA))->toBe(0);
        expect($probe->hasTable($tenantA, 'core'))->toBeTrue();
        expect($probe->hasTable($tenantA, 'extra'))->toBeTrue();
        expect($probe->snapshot($tenantB))->toBe($beforeB);
        expect(DB::getDefaultConnection())->toBe('central');
    } finally {
        $probe->cleanup();
    }
});

it('fresh migrates every eligible directory only on the explicitly selected disposable tenant', function () {
    $probe = new TenantMigrationScopeProbe;

    try {
        $probe->migration('core', 'core');
        $probe->migration('eligible', 'extra');
        $probe->migration('ineligible', 'excluded');
        $tenantA = $probe->create(true);
        $tenantB = $probe->create();
        $probe->within($tenantA, fn (): int => DB::connection('tenant')->table($probe->table('core'))->update(['marker' => 'replace-on-fresh']));
        $beforeB = $probe->snapshot($tenantB);
        $centralBefore = $probe->snapshotConnection('central');

        expect($probe->command('tenants:migrate-fresh', $tenantA))->toBe(0);

        $after = $probe->snapshot($tenantA);
        expect($after['rows'][$probe->table('core')])->toBe([['marker' => 'preserve-me']]);
        expect($after['rows'][$probe->table('extra')])->toBe([['marker' => 'preserve-me']]);
        expect($probe->hasTable($tenantA, 'excluded'))->toBeFalse();
        expect($probe->snapshot($tenantB))->toBe($beforeB);
        expect($probe->snapshotConnection('central'))->toBe($centralBefore);
        expect(tenancy()->initialized)->toBeFalse();
        expect(DB::getDefaultConnection())->toBe('central');
    } finally {
        $probe->cleanup();
    }
});
