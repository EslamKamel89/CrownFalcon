# Step 48 — Test tenant authentication migrations

[Approved Step 48](../../docs/features/step-2-core-foundation-and-access-management/implementation.md#step-48--test-tenant-authentication-migrations)

Start from accepted Step 47 with PHP 8.4, installed dependencies, and the project's disposable two-server Compose stack. Add permanent coverage for the tenant user migrations and the shared model. The existing central migration compatibility regression already upgrades real historical central data, compares the preserved records, and checks that existing central users receive a null language. Run that regression alongside this suite.

## 1. Add the tenant migration suite

**Create `plugins/islamdev/core/tests/Feature/Tenancy/TenantAuthenticationMigrationTest.php` with the complete contents below.**

```php
<?php

use Illuminate\Console\Command;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Validation\ValidationException;
use IslamDev\Core\Security\Models\User;
use IslamDev\Core\Tenancy\Models\Tenant;
use IslamDev\Core\Tenancy\Services\TenantProvisioner;
use IslamDev\Core\Tests\Helpers\ProvisioningProbe;
use IslamDev\Core\Tests\Helpers\TenantFixtures;

function step48Provision(TenantFixtures $fixtures, string $server): Tenant
{
    $result = app(TenantProvisioner::class)->provision(ProvisioningProbe::label(), $server);
    $tenant = Tenant::query()->findOrFail($result->tenantId);
    $fixtures->remember($tenant);

    expect($result->created)->toBeTrue();
    expect($tenant->serverId())->toBe($server);

    return $tenant;
}

function step48Within(Tenant $tenant, Closure $callback): mixed
{
    tenancy()->initialize($tenant);

    try {
        return $callback();
    } finally {
        tenancy()->end();
    }
}

it('provisions independent user schemas and stores matching identities with distinct preferences', function (): void {
    $primary = step48Provision($this->tenantFixtures, 'primary');
    $secondary = step48Provision($this->tenantFixtures, 'secondary');
    $originalLocales = config('app.supported_locales');
    $central = DB::connection('central');
    $central->beginTransaction();

    try {
        config(['app.supported_locales' => [
            ...$originalLocales,
            'pt_BR' => ['label' => 'Portuguese (Brazil)', 'native' => 'Português (Brasil)', 'rtl' => false],
        ]]);
        $centralUser = User::factory()->create(['name' => 'Central account']);
        $id = $centralUser->getKey();
        $email = $centralUser->email;

        expect($centralUser->fresh()->language)->toBeNull();
        $centralUser->language = 'en';
        $centralUser->save();

        foreach ([
            [$primary, 'Primary account', 'ar', 'postgres'],
            [$secondary, 'Secondary account', 'pt_BR', 'postgres-secondary'],
        ] as [$tenant, $name, $language, $host]) {
            step48Within($tenant, function () use ($tenant, $name, $language, $host, $id, $email): void {
                expect(DB::connection('tenant')->getConfig('host'))->toBe($host);
                expect(DB::selectOne('SELECT current_database() AS name')->name)->toBe($tenant->tenancy_db_name);
                expect(Schema::getTableListing('public', false))->toBe(['migrations', 'users']);
                expect(DB::table('migrations')->orderBy('id')->pluck('migration')->all())->toBe([
                    '2026_12_01_000001_create_tenant_users_table',
                    '2026_12_01_000002_add_language_to_tenant_users_table',
                ]);

                $user = User::factory()->create(['id' => $id, 'email' => $email, 'name' => $name]);
                expect($user::class)->toBe(User::class);
                expect($user->getConnectionName())->toBe('tenant');
                expect($user->fresh()->language)->toBeNull();

                $user->language = $language;
                $user->save();
            });
        }

        foreach ([[$primary, 'Primary account', 'ar'], [$secondary, 'Secondary account', 'pt_BR']] as [$tenant, $name, $language]) {
            step48Within($tenant, function () use ($id, $email, $name, $language): void {
                $user = User::query()->findOrFail($id);
                expect($user->only(['email', 'name', 'language']))->toBe([
                    'email' => $email,
                    'name' => $name,
                    'language' => $language,
                ]);
            });
        }

        step48Within($secondary, function () use ($id): void {
            $user = User::query()->findOrFail($id);

            expect(fn () => $user->language = 'not_enabled')->toThrow(ValidationException::class);
            expect($user->refresh()->language)->toBe('pt_BR');

            $user->language = null;
            $user->save();

            expect($user->fresh()->language)->toBeNull();
        });

        expect(DB::getDefaultConnection())->toBe('central');
        expect(User::query()->findOrFail($id)->only(['email', 'name', 'language']))->toBe([
            'email' => $email,
            'name' => 'Central account',
            'language' => 'en',
        ]);
        step48Within($primary, function () use ($id): void {
            expect(User::query()->findOrFail($id)->language)->toBe('ar');
        });
    } finally {
        try {
            $central->rollBack();
        } finally {
            config(['app.supported_locales' => $originalLocales]);
        }
    }
});

it('upgrades an existing assigned tenant repeatedly while preserving its data and pre-preference user', function (string $server): void {
    $tenant = step48Provision($this->tenantFixtures, $server);
    $options = [
        '--tenants' => [(string) $tenant->getTenantKey()],
        '--force' => true,
        '--no-interaction' => true,
    ];

    step48Within($tenant, function (): void {
        expect(User::query()->count())->toBe(0);
        Schema::create('step48_existing_data', function (Blueprint $table): void {
            $table->string('marker');
        });
        DB::table('step48_existing_data')->insert(['marker' => 'preserve-me']);
    });

    expect(Artisan::call('tenants:rollback', $options))->toBe(Command::SUCCESS);
    step48Within($tenant, function (): void {
        expect(Schema::getTableListing('public', false))->toBe(['migrations', 'step48_existing_data']);
        expect(DB::table('migrations')->count())->toBe(0);
    });

    expect(Artisan::call('tenants:migrate', $options))->toBe(Command::SUCCESS);
    step48Within($tenant, function (): void {
        expect(Schema::hasColumn('users', 'language'))->toBeTrue();
        expect(DB::table('step48_existing_data')->value('marker'))->toBe('preserve-me');
    });

    expect(Artisan::call('tenants:rollback', [...$options, '--step' => 1]))->toBe(Command::SUCCESS);
    $historical = step48Within($tenant, function (): array {
        expect(Schema::hasColumn('users', 'language'))->toBeFalse();

        $user = User::factory()->create();

        return $user->fresh()->getAttributes();
    });

    expect(Artisan::call('tenants:migrate', $options))->toBe(Command::SUCCESS);
    $history = step48Within($tenant, function () use ($historical): array {
        expect(Schema::getTableListing('public', false))->toBe(['migrations', 'step48_existing_data', 'users']);
        expect(DB::table('step48_existing_data')->value('marker'))->toBe('preserve-me');
        $user = User::query()->findOrFail($historical['id']);
        expect($user->getAttributes())->toBe([...$historical, 'language' => null]);

        $history = DB::table('migrations')->orderBy('id')->get()->map(fn (object $row): array => (array) $row)->all();
        expect(array_column($history, 'migration'))->toBe([
            '2026_12_01_000001_create_tenant_users_table',
            '2026_12_01_000002_add_language_to_tenant_users_table',
        ]);

        return $history;
    });

    expect(Artisan::call('tenants:migrate', $options))->toBe(Command::SUCCESS);
    step48Within($tenant, function () use ($historical, $history): void {
        expect(DB::table('migrations')->orderBy('id')->get()->map(fn (object $row): array => (array) $row)->all())->toBe($history);
        expect(DB::table('step48_existing_data')->value('marker'))->toBe('preserve-me');
        expect(User::query()->findOrFail($historical['id'])->getAttributes())->toBe([...$historical, 'language' => null]);
    });
    expect(tenancy()->initialized)->toBeFalse();
    expect(DB::getDefaultConnection())->toBe('central');
})->with(['primary', 'secondary']);
```

The upgrade cases roll back only the owned tenant's new authentication migrations. The first rollback reconstructs the pre-Step-47 schema with unrelated data intact. The one-step rollback then leaves the tenant user table available so the preference migration can be applied to a populated table. All upgrades go through `tenants:migrate` with one explicit tenant ID. The base test case removes the registered fixtures in teardown. The fresh-provisioning case rolls back its central account and restores locale configuration.

## 2. Update the codebase map

Add this top-level entry to `CODEBASE_MAP.json` beside the other Core tenancy tests.

```json
{
  "plugins/islamdev/core/tests/Feature/Tenancy/TenantAuthenticationMigrationTest.php": {
    "summary": "Verifies fresh and repeatable tenant authentication migrations on primary and secondary PostgreSQL, preserved historical data, and independent shared User identities and locale preferences.",
    "functions": [
      {
        "name": "step48Provision",
        "parameters": [
          {"name": "fixtures", "type": "TenantFixtures"},
          {"name": "server", "type": "string"}
        ],
        "returns": "Tenant"
      },
      {
        "name": "step48Within",
        "parameters": [
          {"name": "tenant", "type": "Tenant"},
          {"name": "callback", "type": "Closure"}
        ],
        "returns": "mixed"
      }
    ]
  }
}
```

From the repository root, format and lint the test. Verify the two indexed function signatures against the source and validate the map.

```bash
vendor/bin/pint --format agent plugins/islamdev/core/tests/Feature/Tenancy/TenantAuthenticationMigrationTest.php
php -l plugins/islamdev/core/tests/Feature/Tenancy/TenantAuthenticationMigrationTest.php
python3 - <<'PY'
import json
from pathlib import Path, PurePosixPath

def unique_object(pairs):
    result = {}
    for key, value in pairs:
        if key in result:
            raise SystemExit(f'Duplicate JSON key: {key}')
        result[key] = value
    return result

index = json.loads(Path('CODEBASE_MAP.json').read_text(), object_pairs_hook=unique_object)
new_path = 'plugins/islamdev/core/tests/Feature/Tenancy/TenantAuthenticationMigrationTest.php'
assert isinstance(index, dict) and new_path in index
for name, metadata in index.items():
    path = PurePosixPath(name)
    assert not path.is_absolute() and path.as_posix() == name and '..' not in path.parts and '\\' not in name, name
    current = Path('.')
    for part in path.parts:
        assert current.is_dir() and part in {entry.name for entry in current.iterdir()}, name
        current /= part
    assert current.is_file() and isinstance(metadata, dict), name
print('PASS: codebase map')
PY
git diff --check
```

## 3. Run verification in disposable Compose projects

Use the existing testing image. If it is missing, run `docker compose -f docker-compose.testing.yaml build app` first. From the repository root, run the dedicated suite and then the related regressions. The cleanup trap removes only the printed disposable project. If interrupted before cleanup, use that exact project name with `docker compose -p PROJECT -f docker-compose.testing.yaml down --volumes --remove-orphans`.

```bash
(
    set -euo pipefail
    project="crownfalcon-step48-$(date +%s)-$$"
    compose() {
        docker compose -p "${project:?}" -f docker-compose.testing.yaml "$@"
    }
    cleanup() {
        result=$?
        trap - EXIT
        compose down --volumes --remove-orphans || result=1
        exit "$result"
    }
    trap cleanup EXIT
    printf 'Disposable project: %s\n' "$project"

    compose run --rm tests php artisan test --compact --fail-on-skipped \
        plugins/islamdev/core/tests/Feature/Tenancy/TenantAuthenticationMigrationTest.php
    compose run --rm tests php artisan test --compact --fail-on-skipped \
        plugins/islamdev/core/tests/Feature/Security/Models/UserTest.php \
        plugins/islamdev/core/tests/Feature/Tenancy/CentralMigrationCompatibilityTest.php \
        plugins/islamdev/core/tests/Feature/Tenancy/TenantMigrationScopeTest.php \
        plugins/islamdev/core/tests/Feature/Tenancy/ServerAwareMaintenanceTest.php \
        plugins/islamdev/core/tests/Feature/Tenancy/Provisioning/ServerAwareProvisioningTest.php
)
```

Expect three dedicated cases and all related tests to pass with zero skips. After they pass, run the full serial suite and infrastructure lifecycle checks.

```bash
bash tests/Support/check-infrastructure.sh --skip-build
git diff --check
git status --short
```

Share the test and map diff, test and assertion totals, skip counts, and lifecycle and cleanup results. If an upgrade fails, inspect the selected tenant's server assignment, schema, and migration history in the disposable stack. Close Steps 47–48 after review and passing verification.
