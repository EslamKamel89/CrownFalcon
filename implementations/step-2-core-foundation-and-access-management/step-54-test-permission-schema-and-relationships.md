# Step 54 — Test permission schema and relationships

Start from accepted Step 53. Run commands from the repository root. The tests use the existing Core test case, tenant fixture cleanup, and disposable PostgreSQL servers. The permission registrar uses the array cache and is cleared between scope checks. Step 56 covers switching with warmed permission state.

## Add the permanent Core tests

Generate the Pest stub, then move it into Core's existing security test hierarchy.

```bash
php artisan make:test --pest CorePermissionCatalogueTest --no-interaction
mkdir -p plugins/islamdev/core/tests/Feature/Security/Permissions
mv tests/Feature/CorePermissionCatalogueTest.php \
    plugins/islamdev/core/tests/Feature/Security/Permissions/CorePermissionCatalogueTest.php
```

Replace `plugins/islamdev/core/tests/Feature/Security/Permissions/CorePermissionCatalogueTest.php` with these complete contents.

```php
<?php

use Illuminate\Console\Command;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use IslamDev\Core\Security\Models\User;
use IslamDev\Core\Security\Permissions\CorePermissionCatalogue;
use IslamDev\Core\Tenancy\Models\Tenant;
use IslamDev\Core\Tenancy\Services\TenantProvisioner;
use IslamDev\Core\Tests\Helpers\ProvisioningProbe;
use IslamDev\Core\Tests\Helpers\TenantFixtures;
use Spatie\Permission\Exceptions\GuardDoesNotMatch;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Spatie\Permission\PermissionRegistrar;

function step54ProvisionTenant(TenantFixtures $fixtures, string $server): Tenant
{
    $result = app(TenantProvisioner::class)->provision(ProvisioningProbe::label(), $server);
    $tenant = Tenant::query()->findOrFail($result->tenantId);
    $fixtures->remember($tenant);

    expect($result->created)->toBeTrue();
    expect($tenant->serverId())->toBe($server);

    return $tenant;
}

function step54InTenant(Tenant $tenant, Closure $callback): mixed
{
    $registrar = app(PermissionRegistrar::class);
    tenancy()->initialize($tenant);

    try {
        $registrar->forgetCachedPermissions();

        return $callback();
    } finally {
        try {
            $registrar->forgetCachedPermissions();
        } finally {
            tenancy()->end();
        }
    }
}

beforeEach(function (): void {
    config(['permission.cache.store' => 'array']);
    app(PermissionRegistrar::class)->initializeCache();
    app(PermissionRegistrar::class)->forgetCachedPermissions();
});

it('keeps matching users and roles local while honoring historical platform assignments', function (): void {
    $primary = step54ProvisionTenant($this->tenantFixtures, 'primary');
    $secondary = step54ProvisionTenant($this->tenantFixtures, 'secondary');
    $catalogue = app(CorePermissionCatalogue::class);
    $central = DB::connection('central');
    $central->beginTransaction();

    try {
        $centralUser = User::factory()->create();
        $roleName = 'step54-shared-role';
        $centralRole = Role::create(['name' => $roleName, 'guard_name' => 'web']);
        $inherited = Permission::create(['name' => 'step54.legacy.inherited', 'guard_name' => 'web']);
        $direct = Permission::create(['name' => 'step54.legacy.direct', 'guard_name' => 'web']);

        $central->table('role_has_permissions')->insert([
            'permission_id' => $inherited->getKey(),
            'role_id' => $centralRole->getKey(),
        ]);
        $central->table('model_has_roles')->insert([
            'role_id' => $centralRole->getKey(),
            'model_type' => 'App\Models\User',
            'model_id' => $centralUser->getKey(),
        ]);
        $central->table('model_has_permissions')->insert([
            'permission_id' => $direct->getKey(),
            'model_type' => 'App\Models\User',
            'model_id' => $centralUser->getKey(),
        ]);

        expect(fn () => $catalogue->initialize((string) $primary->getTenantKey()))
            ->toThrow(LogicException::class);
        $catalogue->initialize(null);

        foreach ([
            [$primary, $secondary, 'core.users.view', 'core.roles.view'],
            [$secondary, $primary, 'core.roles.view', 'core.users.view'],
        ] as [$tenant, $otherTenant, $granted, $denied]) {
            step54InTenant($tenant, function () use ($catalogue, $tenant, $otherTenant, $centralUser, $centralRole, $roleName, $granted, $denied): void {
                expect(DB::selectOne('SELECT current_database() AS name')->name)->toBe($tenant->tenancy_db_name);
                expect(fn () => $catalogue->initialize(null))->toThrow(LogicException::class);
                expect(fn () => $catalogue->initialize((string) $otherTenant->getTenantKey()))
                    ->toThrow(LogicException::class);
                expect(Permission::query()->count())->toBe(0);

                $tenantKey = (string) $tenant->getTenantKey();
                $catalogue->initialize($tenantKey);
                $permissionIds = Permission::query()->orderBy('id')->pluck('id', 'name')->all();
                $catalogue->initialize($tenantKey);

                expect(Permission::query()->orderBy('id')->pluck('id', 'name')->all())->toBe($permissionIds);
                expect(array_keys($permissionIds))->toEqualCanonicalizing([
                    'core.panel.access',
                    'core.users.view',
                    'core.users.manage',
                    'core.roles.view',
                    'core.roles.manage',
                    'core.settings.view',
                    'core.settings.manage',
                ]);
                expect(Permission::query()->distinct()->pluck('guard_name')->all())->toBe(['tenant']);
                expect(Role::query()->count())->toBe(0);

                $user = User::factory()->create(['id' => $centralUser->getKey(), 'email' => $centralUser->email]);
                $role = new Role(['name' => $roleName, 'guard_name' => 'tenant']);
                $role->setAttribute('id', $centralRole->getKey());
                $role->save();
                $role->givePermissionTo($granted);
                $user->assignRole($roleName);

                expect(fn () => $user->assignRole($centralRole))->toThrow(GuardDoesNotMatch::class);
                expect(fn () => $user->givePermissionTo(new Permission([
                    'name' => 'step54.wrong-guard',
                    'guard_name' => 'web',
                ])))->toThrow(GuardDoesNotMatch::class);

                $user = User::query()->findOrFail($user->getKey());
                expect($user->can($granted))->toBeTrue();
                expect($user->can($denied))->toBeFalse();
                expect($user->can('step54.legacy.direct'))->toBeFalse();
                expect($user->getRoleNames()->all())->toBe([$roleName]);
                expect($user->getDirectPermissions())->toBeEmpty();
                expect(DB::table('model_has_roles')->sole()->model_type)->toBe('App\Models\User');
            });
        }

        expect(DB::getDefaultConnection())->toBe('central');
        $user = User::query()->findOrFail($centralUser->getKey());
        expect($user->can('step54.legacy.inherited'))->toBeTrue();
        expect($user->can('step54.legacy.direct'))->toBeTrue();
        expect($user->canAny(['core.users.view', 'core.roles.view']))->toBeFalse();
        expect($user->getDirectPermissions()->pluck('name')->all())->toBe(['step54.legacy.direct']);
    } finally {
        try {
            $central->rollBack();
        } finally {
            app(PermissionRegistrar::class)->forgetCachedPermissions();
        }
    }
});

it('upgrades a tenant with existing users and preserves local grants on repeated maintenance', function (string $server): void {
    $tenant = step54ProvisionTenant($this->tenantFixtures, $server);
    $migration = '2026_12_10_000001_create_tenant_permission_tables';
    $permissionTables = ['roles', 'permissions', 'model_has_roles', 'model_has_permissions', 'role_has_permissions'];
    $options = ['--tenants' => [(string) $tenant->getTenantKey()], '--force' => true, '--no-interaction' => true];

    $account = step54InTenant($tenant, function (): array {
        $user = User::factory()->create();
        $user->language = 'ar';
        $user->save();

        return $user->fresh()->getAttributes();
    });

    $exit = Artisan::call('tenants:rollback', [...$options, '--step' => 1]);
    $this->assertSame(Command::SUCCESS, $exit, Artisan::output());
    step54InTenant($tenant, function () use ($account, $migration, $permissionTables): void {
        foreach ($permissionTables as $table) {
            expect(Schema::hasTable($table))->toBeFalse();
        }
        expect(DB::table('migrations')->where('migration', $migration)->exists())->toBeFalse();
        expect(User::query()->findOrFail($account['id'])->getAttributes())->toBe($account);
    });

    $exit = Artisan::call('tenants:migrate', $options);
    $this->assertSame(Command::SUCCESS, $exit, Artisan::output());
    $migrationId = step54InTenant($tenant, function () use ($account, $migration, $permissionTables): int {
        foreach ($permissionTables as $table) {
            expect(Schema::hasTable($table))->toBeTrue();
            expect(DB::table($table)->count())->toBe(0);
        }

        $permission = Permission::create(['name' => 'step54.upgrade.access', 'guard_name' => 'tenant']);
        $role = Role::create(['name' => 'step54-upgraded-role', 'guard_name' => 'tenant']);
        $role->givePermissionTo($permission);
        User::query()->findOrFail($account['id'])->assignRole($role);

        return DB::table('migrations')->where('migration', $migration)->sole()->id;
    });

    $exit = Artisan::call('tenants:migrate', $options);
    $this->assertSame(Command::SUCCESS, $exit, Artisan::output());
    step54InTenant($tenant, function () use ($account, $migration, $migrationId): void {
        expect(DB::table('migrations')->where('migration', $migration)->sole()->id)->toBe($migrationId);
        $user = User::query()->findOrFail($account['id']);
        expect($user->getAttributes())->toBe($account);
        expect($user->can('step54.upgrade.access'))->toBeTrue();
    });
})->with([
    'primary server' => ['primary'],
    'secondary server' => ['secondary'],
]);

it('cascades deletions through the local role and permission pivots', function (): void {
    $tenant = step54ProvisionTenant($this->tenantFixtures, 'primary');

    step54InTenant($tenant, function (): void {
        $user = User::factory()->create();
        $permission = Permission::create(['name' => 'step54.cascade.access', 'guard_name' => 'tenant']);
        $role = Role::create(['name' => 'step54-cascade-role', 'guard_name' => 'tenant']);
        $role->givePermissionTo($permission);
        $user->assignRole($role)->givePermissionTo($permission);

        expect(DB::table('model_has_roles')->count())->toBe(1);
        expect(DB::table('model_has_permissions')->count())->toBe(1);
        expect(DB::table('role_has_permissions')->count())->toBe(1);

        DB::table('permissions')->where('id', $permission->getKey())->delete();

        expect(DB::table('model_has_permissions')->count())->toBe(0);
        expect(DB::table('role_has_permissions')->count())->toBe(0);
        expect(DB::table('model_has_roles')->count())->toBe(1);

        $remainingPermission = Permission::create(['name' => 'step54.cascade.remaining', 'guard_name' => 'tenant']);
        $role->givePermissionTo($remainingPermission);
        DB::table('roles')->where('id', $role->getKey())->delete();

        expect(DB::table('model_has_roles')->count())->toBe(0);
        expect(DB::table('role_has_permissions')->count())->toBe(0);
        expect(Permission::query()->find($remainingPermission->getKey()))->not->toBeNull();
        expect(User::query()->find($user->getKey()))->not->toBeNull();
    });
});
```

## Update the codebase map

Add the following entry to the top-level object in `CODEBASE_MAP.json`, using the same formatting as adjacent feature test entries.

```json
{
  "plugins/islamdev/core/tests/Feature/Security/Permissions/CorePermissionCatalogueTest.php": {
    "summary": "Verifies scoped permission catalogue setup, local grants and guard rejection, historical central pivots, upgrades on both database servers, and tenant pivot cascades.",
    "functions": [
      {
        "name": "step54ProvisionTenant",
        "parameters": [
          {"name": "fixtures", "type": "TenantFixtures"},
          {"name": "server", "type": "string"}
        ],
        "returns": "Tenant",
        "summary": "Provisions a tenant on the requested test server and tracks it for guarded cleanup."
      },
      {
        "name": "step54InTenant",
        "parameters": [
          {"name": "tenant", "type": "Tenant"},
          {"name": "callback", "type": "Closure"}
        ],
        "returns": "mixed",
        "summary": "Runs a check in the fixture tenant and clears test permission state at the context boundaries."
      }
    ]
  }
}
```

## Verify

Run syntax, formatting, and map checks.

```bash
php -l plugins/islamdev/core/tests/Feature/Security/Permissions/CorePermissionCatalogueTest.php
vendor/bin/pint --dirty --format agent
python3 - <<'PYINDEX'
import json
from pathlib import Path, PurePosixPath

def unique(pairs):
    result = {}
    for key, value in pairs:
        assert key not in result, key
        result[key] = value
    return result

entries = json.loads(Path('CODEBASE_MAP.json').read_text(), object_pairs_hook=unique)
assert isinstance(entries, dict)
for key, value in entries.items():
    path = PurePosixPath(key)
    assert not path.is_absolute() and '..' not in path.parts and str(path) == key, key
    assert Path(key).is_file() and isinstance(value, dict), key
print('Codebase map passed')
PYINDEX
git diff --check
```

If the testing image is missing, run `docker compose -f docker-compose.testing.yaml build app`. Run the following block in Bash from the repository root. It creates a separate Docker Compose project and removes its containers, network, and volumes on exit.

```bash
(
    set -euo pipefail
    step54_project="crownfalcon-step54-$(date +%s)-$$"
    compose() { docker compose -p "${step54_project:?}" -f docker-compose.testing.yaml "$@"; }
    cleanup() {
        result=$?
        trap - EXIT
        compose down --volumes --remove-orphans || result=1
        exit "$result"
    }
    trap cleanup EXIT
    printf 'Disposable project: %s\n' "$step54_project"

    compose run --rm tests php artisan test --compact --fail-on-skipped \
        plugins/islamdev/core/tests/Feature/Security/Permissions/CorePermissionCatalogueTest.php
    compose run --rm tests php artisan test --compact --fail-on-skipped \
        plugins/islamdev/core/tests/Feature/Security/Permissions/CorePermissionCatalogueTest.php \
        plugins/islamdev/core/tests/Feature/Security/Models/UserTest.php \
        plugins/islamdev/core/tests/Feature/Tenancy/CentralMigrationCompatibilityTest.php \
        plugins/islamdev/core/tests/Feature/Tenancy/TenantAuthenticationMigrationTest.php \
        plugins/islamdev/core/tests/Feature/Tenancy/TenantMigrationScopeTest.php \
        plugins/islamdev/core/tests/Feature/Tenancy/Provisioning/CreateLocalTenantTest.php \
        plugins/islamdev/core/tests/Feature/Tenancy/Provisioning/ProvisioningMigrationPathsTest.php \
        plugins/islamdev/core/tests/Feature/Tenancy/ServerAwareMaintenanceTest.php
    compose run --rm tests php artisan test --compact --fail-on-skipped
)
```

Expect four dedicated cases to pass, followed by the related and full serial suites with zero skips. If interrupted before cleanup, use the printed project name with the same Compose file and run `down --volumes --remove-orphans` for that project. Submit the test and map diff, test counts, and cleanup result before advancing.
