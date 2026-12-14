# Step 26 — Test service extraction and command delegation

Approved scope: [Step 26](../../docs/features/step-2-core-foundation-and-access-management/implementation.md#step-26--test-service-extraction-and-command-delegation). Prerequisite: Step 25 implementation accepted on 2026-11-16 with developer-confirmed passing checks. This guide supplies dedicated testing for that extraction; generating it does not complete the pair.

## 1. Preparation

Work from `/Users/eslamkamel/Documents/my_projects/livewire/CrownFalcon`. Read the current files before applying. Preserve unrelated changes. Run:

```bash
git status --short
composer show laravel/framework
composer show stancl/tenancy
composer show pestphp/pest
composer show mockery/mockery
composer show laravel/pint
```

Inspected versions: Laravel 13.30.1, Stancl Tenancy 3.10.1, Pest 5.1.3, Mockery 1.6.15 and Pint 1.30.5. No dependency, application code, provider, test discovery, migration or environment change is needed. The existing root Pest configuration extends Core tests with the guarded application test case. Keep real database checks on the isolated PostgreSQL/Redis stack and run them serially.

Create only the three test files below and regenerate their navigation entries in `CODEBASE_MAP.json`. Do not modify existing tests/helpers or tracking documents. Use the existing `ProvisioningProbe`, `TenantFixtures`, `TenantMigrationScopeProbe`, and tenant-specific `TenantMigrationTestPaths` resolver. The command tests mock only the provisioning boundary; service and path-set tests use real database operations.

Coverage:

- Direct creation in local, testing and production application contexts; exact result shape, registry/domain writes, restricted database ownership/login, pgvector, applied tenant migration and central restoration/unlock.
- Direct healthy-existing result, invalid input, initialized-tenant/noncentral entry and invalid configuration, with resource/context preservation and safe errors.
- Command injection/delegation exactly once, unmodified input, created/existing output, rejection/failure rendering, cleanup warning and failure exit code; no service execution outside local/testing.
- Both callers provision an unsaved tenant using Core plus one additional eligible directory; excluded/central directories remain untouched. Both reject an existing tenant with a new pending migration only in that additional directory, without applying it or changing data/history.

These tests follow the current [Laravel console-test](https://laravel.com/docs/13.x/console-tests#input-output-expectations), [container-mocking](https://laravel.com/docs/13.x/mocking#mocking-objects) and [Pest dataset](https://pestphp.com/docs/datasets) APIs checked through Boost. The path-set dataset arguments are explicitly typed `Closure` so Pest passes the callbacks rather than evaluating them as bound values; this was also confirmed against installed Pest 5.1.3. No new platform design or upstream provisioning algorithm is introduced; the existing approved Core extraction remains the subject under test.

Use Artisan to scaffold the tests, move them, then replace their entire contents below. Do not include the suite directory in the test name. Stop if a source or destination already exists; compare it rather than overwriting user work.

```bash
php artisan make:test --help --no-interaction
bash <<'BASH'
set -euo pipefail
for name in TenantProvisionerTest CreateLocalTenantDelegationTest ProvisioningMigrationPathsTest; do
    test ! -e "tests/Feature/$name.php"
    test ! -e "plugins/islamdev/core/tests/Feature/Tenancy/Provisioning/$name.php"
    php artisan make:test --pest "$name" --no-interaction
    mv "tests/Feature/$name.php" "plugins/islamdev/core/tests/Feature/Tenancy/Provisioning/$name.php"
done
BASH
```

Keep the generated tests only at their final Core paths. Their final contents follow existing Pest files without a PHP namespace declaration. Do not add `RefreshDatabase`: the existing test case and owned-resource fixtures already govern central setup and physical tenant database cleanup.

## 2. Create `plugins/islamdev/core/tests/Feature/Tenancy/Provisioning/TenantProvisionerTest.php`

```php
<?php

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use IslamDev\Core\Tenancy\Models\Tenant;
use IslamDev\Core\Tenancy\Services\TenantProvisioner;
use IslamDev\Core\Tenancy\Services\TenantProvisioningFailed;
use IslamDev\Core\Tenancy\Services\TenantProvisioningResult;
use IslamDev\Core\Tests\Helpers\ProvisioningProbe as Probe;
use Ramsey\Uuid\Uuid;

it('provisions a restricted healthy tenant directly in each application environment', function (string $environment) {
    $candidate = Probe::reserve($this->tenantFixtures);
    $label = Probe::label();
    $path = Probe::migration();
    $originalEnvironment = app('env');
    $pdo = null;

    try {
        Str::createUuidsUsing(fn () => Uuid::fromString($candidate->id));
        app()->instance('env', $environment);

        $result = app(TenantProvisioner::class)->provision($label);

        expect($result)->toBeInstanceOf(TenantProvisioningResult::class);
        expect(get_object_vars($result))->toBe([
            'tenantId' => $candidate->id,
            'database' => $candidate->tenancy_db_name,
            'created' => true,
        ]);
        $tenant = Tenant::query()->findOrFail($result->tenantId);
        $this->assertDatabaseHas('domains', [
            'domain' => $label,
            'tenant_id' => $result->tenantId,
        ], 'central');
        $pdo = Probe::connect($tenant);
        $row = $pdo->query('SELECT current_user, current_database()')->fetch(PDO::FETCH_ASSOC);
        expect($row)->toBe([
            'current_user' => $candidate->tenancy_db_username,
            'current_database' => $candidate->tenancy_db_name,
        ]);
        expect((float) $pdo->query("SELECT '[1,2,3]'::vector <-> '[1,2,4]'::vector")->fetchColumn())->toBe(1.0);
        expect($pdo->query('SELECT value FROM step8_probe WHERE id = 1')->fetchColumn())->toBe('preserve-me');
        $query = $pdo->prepare('SELECT count(*) FROM migrations WHERE migration = ?');
        $query->execute([pathinfo($path, PATHINFO_FILENAME)]);
        expect((int) $query->fetchColumn())->toBe(1);
        expect(DB::connection('central')->selectOne("SELECT to_regclass('public.step8_probe') AS name")->name)->toBeNull();

        $permissions = DB::connection('provisioning')->selectOne(<<<'SQL'
            SELECT r.rolname AS owner,
                   CASE WHEN r.rolcanlogin AND NOT (
                       r.rolsuper OR r.rolcreatedb OR r.rolcreaterole OR r.rolreplication OR r.rolbypassrls
                   ) THEN 1 ELSE 0 END AS restricted,
                   (SELECT count(*) FROM pg_auth_members m WHERE m.member = r.oid) AS memberships,
                   (SELECT count(*) FROM aclexplode(coalesce(d.datacl, acldefault('d', d.datdba))) a WHERE a.grantee = 0) AS public_grants
            FROM pg_database d JOIN pg_roles r ON r.oid = d.datdba
            WHERE d.datname = ?
            SQL, [$result->database]);
        expect($permissions->owner)->toBe($candidate->tenancy_db_username);
        expect((int) $permissions->restricted)->toBe(1);
        expect((int) $permissions->memberships)->toBe(0);
        expect((int) $permissions->public_grants)->toBe(0);
        expect(getenv('APP_ENV'))->toBe('testing');
        expect(config('database.connections.central.database'))->toBe('crownfalcon_test');
        expect(config('database.connections.provisioning.host'))->toBe('postgres');
        Probe::assertCentralAndUnlocked($label);
    } finally {
        $pdo = null;
        app()->instance('env', $originalEnvironment);
        Str::createUuidsNormally();
        if (is_file($path)) {
            unlink($path);
        }
    }
})->with(['local', 'testing', 'production']);

it('returns the same healthy tenant without changing existing resources', function () {
    $label = Probe::label();
    $tenant = $this->tenantFixtures->create($label);
    $pdo = Probe::connect($tenant);
    $pdo->exec("CREATE TABLE step26_existing (marker text NOT NULL); INSERT INTO step26_existing VALUES ('preserve-me')");
    $before = Probe::snapshot();
    $history = $pdo->query('SELECT * FROM migrations ORDER BY id')->fetchAll(PDO::FETCH_ASSOC);

    $result = app(TenantProvisioner::class)->provision($label);

    expect(get_object_vars($result))->toBe([
        'tenantId' => $tenant->id,
        'database' => $tenant->tenancy_db_name,
        'created' => false,
    ]);
    expect(Probe::snapshot())->toBe($before);
    expect($pdo->query('SELECT marker FROM step26_existing')->fetchColumn())->toBe('preserve-me');
    expect($pdo->query('SELECT * FROM migrations ORDER BY id')->fetchAll(PDO::FETCH_ASSOC))->toBe($history);
    Probe::assertCentralAndUnlocked($label);
    $pdo = null;
});

it('rejects invalid input directly without allocating resources', function (string $label) {
    $before = Probe::snapshot();
    $failure = null;

    try {
        app(TenantProvisioner::class)->provision($label);
    } catch (TenantProvisioningFailed $exception) {
        $failure = $exception;
    }

    expect($failure)->toBeInstanceOf(TenantProvisioningFailed::class);
    expect($failure?->phase)->toBe('input validation');
    expect($failure?->getMessage())->toBe('Use a non-reserved subdomain label, 1–63 lowercase letters, digits, or internal hyphens.');
    expect($failure?->cleanupWarning)->toBeNull();
    expect(Probe::snapshot())->toBe($before);
    Probe::assertCentralAndUnlocked($label);
})->with([
    'empty' => '',
    'uppercase' => 'Acme',
    'leading hyphen' => '-acme',
    'trailing hyphen' => 'acme-',
    'multiple labels' => 'acme.test',
    'underscore' => 'acme_test',
    'space' => 'acme test',
    'non-ASCII' => 'é',
    'too long' => str_repeat('a', 64),
    'reserved www' => 'www',
    'reserved admin' => 'admin',
    'reserved api' => 'api',
    'reserved mail' => 'mail',
    'reserved assets' => 'assets',
    'reserved vite' => 'vite',
]);

it('rejects initialized tenant entry without changing the callers tenant connection', function () {
    $tenant = $this->tenantFixtures->create();
    $before = Probe::snapshot();
    $failure = null;

    try {
        tenancy()->initialize($tenant);
        $pdo = DB::connection('tenant')->getPdo();
        $connection = DB::getDefaultConnection();

        try {
            app(TenantProvisioner::class)->provision(Probe::label());
        } catch (TenantProvisioningFailed $exception) {
            $failure = $exception;
        }

        expect($failure)->toBeInstanceOf(TenantProvisioningFailed::class);
        expect($failure?->phase)->toBe('central context');
        expect(tenancy()->initialized)->toBeTrue();
        expect(tenancy()->tenant->id)->toBe($tenant->id);
        expect(DB::getDefaultConnection())->toBe($connection);
        expect(DB::connection('tenant')->getPdo())->toBe($pdo);
        expect($pdo->query('SELECT current_database()')->fetchColumn())->toBe($tenant->tenancy_db_name);
    } finally {
        tenancy()->end();
        DB::purge('tenant');
        DB::setDefaultConnection('central');
    }
    expect(Probe::snapshot())->toBe($before);
});

it('rejects a noncentral default connection without replacing it', function () {
    $before = Probe::snapshot();
    $failure = null;

    try {
        DB::setDefaultConnection('pgsql');

        try {
            app(TenantProvisioner::class)->provision(Probe::label());
        } catch (TenantProvisioningFailed $exception) {
            $failure = $exception;
        }

        expect($failure)->toBeInstanceOf(TenantProvisioningFailed::class);
        expect($failure?->phase)->toBe('central context');
        expect(DB::getDefaultConnection())->toBe('pgsql');
        expect(tenancy()->initialized)->toBeFalse();
    } finally {
        DB::setDefaultConnection('central');
    }
    expect(Probe::snapshot())->toBe($before);
});

it('reports invalid configuration directly without exposing its underlying error', function (string $key, string $value) {
    $before = Probe::snapshot();
    $original = config($key);
    $label = Probe::label();
    $failure = null;

    try {
        config([$key => $value]);
        try {
            app(TenantProvisioner::class)->provision($label);
        } catch (TenantProvisioningFailed $exception) {
            $failure = $exception;
        }
    } finally {
        config([$key => $original]);
    }

    expect($failure)->toBeInstanceOf(TenantProvisioningFailed::class);
    expect($failure?->phase)->toBe('configuration');
    expect($failure?->getMessage())->toBe('Tenant creation failed during configuration; existing tenants were not rebuilt.');
    expect($failure?->getPrevious())->toBeNull();
    expect($failure?->cleanupWarning)->toBeNull();
    expect(Probe::snapshot())->toBe($before);
    Probe::assertCentralAndUnlocked($label);
})->with([
    'missing administrator password' => ['database.connections.provisioning.password', ''],
    'central URL override' => ['database.connections.central.url', 'pgsql://unused.invalid/unused'],
]);
```

## 3. Create `plugins/islamdev/core/tests/Feature/Tenancy/Provisioning/CreateLocalTenantDelegationTest.php`

```php
<?php

use Illuminate\Support\Facades\Artisan;
use IslamDev\Core\Tenancy\Services\TenantProvisioner;
use IslamDev\Core\Tenancy\Services\TenantProvisioningFailed;
use IslamDev\Core\Tenancy\Services\TenantProvisioningResult;
use IslamDev\Core\Tests\Helpers\ProvisioningProbe as Probe;
use Mockery\MockInterface;

it('delegates the exact subdomain once and displays the service success result', function (string $environment, bool $created, string $message) {
    $label = 'step26-command';
    $result = new TenantProvisioningResult(
        'aaaaaaaa-aaaa-4aaa-8aaa-aaaaaaaaaaaa',
        'cf_t_aaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaa',
        $created,
    );
    $before = Probe::snapshot();
    $originalEnvironment = app('env');
    $this->mock(TenantProvisioner::class, function (MockInterface $mock) use ($label, $result): void {
        $mock->shouldReceive('provision')->once()->with($label)->andReturn($result);
    });

    try {
        app()->instance('env', $environment);

        $this->artisan('tenants:create-local', ['subdomain' => $label])
            ->expectsOutput($message)
            ->assertExitCode(0);
    } finally {
        app()->instance('env', $originalEnvironment);
    }
    expect(Probe::snapshot())->toBe($before);
})->with([
    'local created' => ['local', true, 'Created step26-command: cf_t_aaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaa. Browser access remains disabled until Step 4.'],
    'testing created' => ['testing', true, 'Created step26-command: cf_t_aaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaa. Browser access remains disabled until Step 4.'],
    'local existing' => ['local', false, 'Tenant step26-command already exists and is healthy; no data changed.'],
    'testing existing' => ['testing', false, 'Tenant step26-command already exists and is healthy; no data changed.'],
]);

it('passes unmodified invalid input to the service and displays its rejection', function () {
    $label = 'Acme';
    $message = 'Use a non-reserved subdomain label, 1–63 lowercase letters, digits, or internal hyphens.';
    $before = Probe::snapshot();
    $this->mock(TenantProvisioner::class, function (MockInterface $mock) use ($label, $message): void {
        $mock->shouldReceive('provision')->once()->with($label)
            ->andThrow(new TenantProvisioningFailed('input validation', $message));
    });

    $this->artisan('tenants:create-local', ['subdomain' => $label])
        ->expectsOutput($message)
        ->assertExitCode(1);

    expect(Probe::snapshot())->toBe($before);
});

it('displays the service failure and cleanup warning with a failure exit code', function () {
    $label = 'step26-command';
    $message = 'Tenant creation failed during tenant migrations; existing tenants were not rebuilt.';
    $warning = 'Cleanup incomplete. Inspect database cf_t_aaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaa and role cf_u_aaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaa; do not retry by deleting unrelated resources.';
    $before = Probe::snapshot();
    $this->mock(TenantProvisioner::class, function (MockInterface $mock) use ($label, $message, $warning): void {
        $mock->shouldReceive('provision')->once()->with($label)
            ->andThrow(new TenantProvisioningFailed('tenant migrations', $message, $warning));
    });

    $this->artisan('tenants:create-local', ['subdomain' => $label])
        ->expectsOutput($message)
        ->expectsOutput($warning)
        ->assertExitCode(1);

    expect(Probe::snapshot())->toBe($before);
});

it('rejects unsupported environments before calling the service', function (string $environment) {
    $before = Probe::snapshot();
    $originalEnvironment = app('env');
    $this->mock(TenantProvisioner::class, function (MockInterface $mock): void {
        $mock->shouldNotReceive('provision');
    });

    try {
        app()->instance('env', $environment);

        expect(Artisan::call('tenants:create-local', ['subdomain' => 'step26-command']))->toBe(1);
        expect(Artisan::output())->toContain('Tenant creation is allowed only in local/testing environments.');
    } finally {
        app()->instance('env', $originalEnvironment);
    }
    expect(Probe::snapshot())->toBe($before);
})->with(['production', 'staging']);
```

## 4. Create `plugins/islamdev/core/tests/Feature/Tenancy/Provisioning/ProvisioningMigrationPathsTest.php`

```php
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
```

## 5. Regenerate affected navigation entries

After saving the three tests, run this exact metadata-generation command. It adds their responsibilities to the existing flat map, preserves unrelated metadata and validates unique keys, relative paths, existing files and object values. These Pest files contain no named PHP class or function declarations to index. Do not add completion status or execution claims to the map.

```bash
python3 <<'PYTHON'
import json
from pathlib import Path, PurePosixPath


def unique_object(items):
    result = {}
    for key, value in items:
        if key in result:
            raise ValueError(f'Duplicate map key: {key}')
        result[key] = value
    return result


path = Path('CODEBASE_MAP.json')
metadata = json.loads(path.read_text(), object_pairs_hook=unique_object)
updates = {
    'plugins/islamdev/core/tests/Feature/Tenancy/Provisioning/TenantProvisionerTest.php': {
        'summary': 'Tests direct provisioning across application environments, restricted resources, healthy reuse, input/configuration rejection and caller-context preservation.'
    },
    'plugins/islamdev/core/tests/Feature/Tenancy/Provisioning/CreateLocalTenantDelegationTest.php': {
        'summary': 'Tests command delegation, exact input and result presentation, cleanup warnings and rejection outside local/testing without invoking the service.'
    },
    'plugins/islamdev/core/tests/Feature/Tenancy/Provisioning/ProvisioningMigrationPathsTest.php': {
        'summary': 'Tests shared eligible migration execution before tenant registration and pending-migration refusal through direct-service and command entry points.'
    },
}
for file, entry in updates.items():
    metadata[file] = {**metadata.get(file, {}), **entry}
for file, entry in metadata.items():
    relative = PurePosixPath(file)
    if (
        relative.is_absolute()
        or '..' in relative.parts
        or chr(92) in file
        or str(relative) != file
        or not isinstance(entry, dict)
        or not Path(file).is_file()
    ):
        raise ValueError(f'Invalid map entry: {file}')
path.write_text(json.dumps(metadata, ensure_ascii=False, indent=2) + chr(10))
print('Updated three test entries; map paths and metadata validated.')
PYTHON
```

## 6. Format and inspect

Run from the repository root. Preserve the committed historical fixture hashes if Pint encounters them among dirty files. This block backs up their current bytes, restores them on success/failure, then returns the formatter's exit code:

```bash
bash <<'BASH'
set -euo pipefail
step26_format_backup="$(mktemp -d /tmp/crownfalcon-step26-format.XXXXXX)"
fixture_dir=plugins/islamdev/core/tests/Fixtures/Queues/BeforeCore
cp -p "$fixture_dir/LocalQueueProbe.php" "$step26_format_backup/LocalQueueProbe.php"
cp -p "$fixture_dir/QueueProbeJob.php" "$step26_format_backup/QueueProbeJob.php"
restore_fixtures() {
    result=$?
    trap - EXIT
    cp -p "$step26_format_backup/LocalQueueProbe.php" "$fixture_dir/LocalQueueProbe.php"
    cp -p "$step26_format_backup/QueueProbeJob.php" "$fixture_dir/QueueProbeJob.php"
    rm -- "$step26_format_backup/LocalQueueProbe.php" "$step26_format_backup/QueueProbeJob.php"
    rmdir "$step26_format_backup"
    exit "$result"
}
trap restore_fixtures EXIT
vendor/bin/pint --dirty --format agent
BASH

php -l plugins/islamdev/core/tests/Feature/Tenancy/Provisioning/TenantProvisionerTest.php
php -l plugins/islamdev/core/tests/Feature/Tenancy/Provisioning/CreateLocalTenantDelegationTest.php
php -l plugins/islamdev/core/tests/Feature/Tenancy/Provisioning/ProvisioningMigrationPathsTest.php
shasum -a 256 plugins/islamdev/core/tests/Fixtures/Queues/BeforeCore/LocalQueueProbe.php plugins/islamdev/core/tests/Fixtures/Queues/BeforeCore/QueueProbeJob.php
git diff --check
```

Expected fixture hashes, respectively: `a51f9d47431bf32007557d7e5e21919845714f3bb3a450dc431ccee5c611173f` and `fd189756199b60f8f7859e982935ee09a8f822da96c0f33635a8df8a53b7a7e7`. Diagnose any mismatch without resetting user changes. Expect all three PHP files to pass syntax checks and no whitespace errors. Review any unrelated Pint changes separately.

## 7. Verify on a fresh isolated stack

All runtime commands below use a unique disposable Compose project. The copied source volume starts fresh after saving the tests/map, so it contains the new files. The existing bootstrap checks the testing environment, database/Redis targets, workspace and marker. The environment dataset changes only the booted application's `env` value after those checks; it never changes actual `APP_ENV`, connections or credentials. `finally` restores the application environment and UUID hook before fixture teardown.

The success test calls `TenantProvisioner` directly without executing a provisioning command; the production case therefore checks service eligibility independently of the command restriction. The direct-call tests retain real migration execution. Command-boundary mocks alone prove delegation and presentation, while real path-set cases and existing regressions verify integration. No temporary playground or diagnostic PHP is required.

From the repository root:

```bash
bash <<'BASH'
set -euo pipefail
npm ci
npm run build
step26_project="crownfalcon-step26-$(date +%s)-$$"
compose() {
    docker compose -p "${step26_project:?}" -f docker-compose.testing.yaml "$@"
}
cleanup() {
    result=$?
    trap - EXIT
    if [[ $result -eq 0 ]]; then
        compose down --volumes --remove-orphans
    else
        compose down --remove-orphans || true
        printf 'Retained test project %s. Diagnose before removing its volumes:\n' "$step26_project" >&2
        printf 'docker compose -p %s -f docker-compose.testing.yaml down --volumes --remove-orphans\n' "$step26_project" >&2
    fi
    exit "$result"
}
trap cleanup EXIT
printf 'Disposable test project %s\n' "$step26_project"
compose config --quiet
compose up --build -d --wait --wait-timeout 240 app nginx worker-central worker-tenant

compose run --rm tests vendor/bin/pest --compact --fail-on-skipped \
    plugins/islamdev/core/tests/Feature/Tenancy/Provisioning/TenantProvisionerTest.php
compose run --rm tests vendor/bin/pest --compact --fail-on-skipped \
    plugins/islamdev/core/tests/Feature/Tenancy/Provisioning/CreateLocalTenantDelegationTest.php
compose run --rm tests vendor/bin/pest --compact --fail-on-skipped \
    plugins/islamdev/core/tests/Feature/Tenancy/Provisioning/ProvisioningMigrationPathsTest.php

compose run --rm tests vendor/bin/pest --compact --fail-on-skipped \
    plugins/islamdev/core/tests/Feature/Tenancy/Provisioning \
    plugins/islamdev/core/tests/Feature/Tenancy/TenantMigrationScopeTest.php \
    plugins/islamdev/core/tests/Feature/Tenancy/CentralMigrationCompatibilityTest.php \
    plugins/islamdev/core/tests/Feature/Tenancy/Queues/QueueOwnershipTest.php
BASH
```

Expect the three focused files and combined regression run to pass with zero skips. The new files define 35 dataset-expanded cases in total. Tests clean owned tenant resources, temporary Core migration files and `/work` directories; command mocks create no database resources. A pending eligible migration must produce a failure while tenant rows, migration history, tenant data, roles and databases remain unchanged. Existing command provisioning/failure/concurrency checks must continue to pass alongside the new tests.

The UUID override is scoped to creation and reset in `finally`. Test fixtures reserve database/role ownership before direct calls so partial failures remain cleanable. The migration-path tests explicitly clean their reserved tenant resources before removing migration files, with nested cleanup so a database-cleanup failure still attempts filesystem/resolver restoration. Root test teardown may then run its normal idempotent cleanup. No cleanup operation adopts arbitrary resources.

After focused checks pass, run the existing complete serial suite/infrastructure verification:

```bash
bash tests/Support/check-infrastructure.sh --skip-build
git diff --check
git status --short
```

The script owns another disposable project and includes `php artisan test --compact --fail-on-skipped`. Do not append `--no-interaction` to the test command; prior runs forwarded it to Pest. Expect all infrastructure and full-suite checks to pass without skips. Record actual totals; no passing runtime result is claimed by this guide.

On failure, keep the failing output and the printed project name. The focused-run trap stops services and retains only its volumes for diagnosis; the infrastructure script supplies its own cleanup instructions. Remove only the explicitly named disposable project's volumes after diagnosis. Do not run tenant checks or drop resources in the development project. If source changes are needed, rerun in a fresh disposable project so copied source is current. Rerun any changed test's focused file before the combined/full regression checks.

## 8. Review handoff

Provide all three new files and the map diff, including untracked additions, plus syntax, formatter, whitespace and fixture-hash results. Supply focused and combined test output, full-suite totals/skips, infrastructure-script results and cleanup confirmation. Mention any adaptation from this guide and any retained diagnostic project. Do not include temporary root scaffolds, generated migration fixtures or playground changes.

Stop for review. Steps 25–26 become a completed pair only after the actual test diff and required results are accepted. Do not advance progress pointers or generate Step 27 until requested after acceptance. Server selection, broader failure injection, retry/concurrency refinements and production entry-point authorization remain in their approved later steps.
