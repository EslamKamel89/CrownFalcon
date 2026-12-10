<?php

use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;
use IslamDev\Core\Tenancy\Models\Tenant;
use IslamDev\Core\Tenancy\Services\TenantProvisioner;
use IslamDev\Core\Tenancy\Services\TenantProvisioningFailed;
use IslamDev\Core\Tests\Helpers\ProvisioningProbe as Probe;
use IslamDev\Core\Tests\Helpers\TenantMigrationScopeProbe;
use Ramsey\Uuid\Uuid;

dataset('core step26 provisioning entry points', [
    'direct service' => [
        static function (string $label): void {
            expect(app(TenantProvisioner::class)->provision($label)->created)->toBeTrue();
        },
        static function (string $label): void {
            expect(fn () => app(TenantProvisioner::class)->provision($label))
                ->toThrow(TenantProvisioningFailed::class, 'existing tenant health check');
        },
    ],
    'local command' => [
        static function (string $label): void {
            expect(Probe::attempt($label))->toBe(0);
        },
        static function (string $label): void {
            expect(Probe::attempt($label))->toBe(1);
            expect(Artisan::output())->toContain('existing tenant health check');
        },
    ],
]);

it('executes the full eligible path set before registration through each entry point', function (Closure $create, Closure $rejectPending) {
    $probe = new TenantMigrationScopeProbe;

    try {
        $probe->migration('core', 'core');
        $probe->migration('eligible', 'extra');
        $probe->migration('ineligible', 'excluded');
        $probe->migration('central', 'central');
        $candidate = Probe::reserve($this->tenantFixtures);
        $label = Probe::label();
        $probe->resolver->additionalByTenant[(string) $candidate->id] = [$probe->path('eligible')];
        expect($candidate->exists)->toBeFalse();
        Str::createUuidsUsing(fn () => Uuid::fromString($candidate->id));

        try {
            $create($label);
        } finally {
            Str::createUuidsNormally();
        }

        $tenant = Tenant::query()->findOrFail($candidate->id);
        $this->assertDatabaseHas('domains', ['domain' => $label, 'tenant_id' => $tenant->id], 'central');
        expect($probe->hasTable($tenant, 'core'))->toBeTrue();
        expect($probe->hasTable($tenant, 'extra'))->toBeTrue();
        expect($probe->hasTable($tenant, 'excluded'))->toBeFalse();
        expect($probe->hasTable($tenant, 'central'))->toBeFalse();
        expect(array_column($probe->history($tenant), 'migration'))->toBe([
            '2026_12_01_000001_create_tenant_users_table',
            '2026_12_01_000002_add_language_to_tenant_users_table',
            '2026_12_10_000001_create_tenant_permission_tables',
            $probe->identity('core'),
            $probe->identity('extra'),
        ]);
        $snapshot = $probe->snapshot($tenant);
        expect($snapshot['rows'][$probe->table('core')])->toBe([['marker' => 'preserve-me']]);
        expect($snapshot['rows'][$probe->table('extra')])->toBe([['marker' => 'preserve-me']]);
        foreach (['core', 'extra', 'excluded', 'central'] as $name) {
            expect(Schema::connection('central')->hasTable($probe->table($name)))->toBeFalse();
        }
        Probe::assertCentralAndUnlocked($label);
    } finally {
        Str::createUuidsNormally();
        try {
            $this->tenantFixtures->cleanup();
        } finally {
            $probe->cleanup();
        }
    }
})->with('core step26 provisioning entry points');

it('refuses a pending migration in an additional eligible directory without repairing the tenant', function (Closure $create, Closure $rejectPending) {
    $probe = new TenantMigrationScopeProbe;

    try {
        $probe->migration('core', 'core');
        $probe->migration('eligible', 'extra');
        $candidate = Probe::reserve($this->tenantFixtures);
        $label = Probe::label();
        $probe->resolver->additionalByTenant[(string) $candidate->id] = [$probe->path('eligible')];
        Str::createUuidsUsing(fn () => Uuid::fromString($candidate->id));
        try {
            $create($label);
        } finally {
            Str::createUuidsNormally();
        }
        $tenant = Tenant::query()->findOrFail($candidate->id);
        $probe->migration('eligible', 'pending');
        $before = $probe->snapshot($tenant);
        $resources = Probe::snapshot();

        $rejectPending($label);

        expect($probe->snapshot($tenant))->toBe($before);
        expect(Probe::snapshot())->toBe($resources);
        expect($probe->hasTable($tenant, 'pending'))->toBeFalse();
        expect(array_column($probe->history($tenant), 'migration'))->not->toContain($probe->identity('pending'));
        Probe::assertCentralAndUnlocked($label);
    } finally {
        Str::createUuidsNormally();
        try {
            $this->tenantFixtures->cleanup();
        } finally {
            $probe->cleanup();
        }
    }
})->with('core step26 provisioning entry points');
