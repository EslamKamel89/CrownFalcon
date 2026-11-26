# Step 40 — Test server-aware maintenance operations

[Approved Step 40 plan](../../docs/features/step-2-core-foundation-and-access-management/implementation.md#step-40--test-server-aware-maintenance-operations)

Apply after Step 39. The tests reuse the two-server fixture tracker and migration-scope probe. Independent PostgreSQL connections verify where tables and history records land. Run only in the serial disposable Compose stack.

## Create plugins/islamdev/core/tests/Feature/Tenancy/ServerAwareMaintenanceTest.php

~~~php
<?php

use Illuminate\Console\Command;
use Illuminate\Database\Connection;
use Illuminate\Database\Events\ConnectionEstablished;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use IslamDev\Core\Tenancy\Models\Tenant;
use IslamDev\Core\Tenancy\Services\TenantProvisioner;
use IslamDev\Core\Tenancy\Services\TenantProvisioningFailed;
use IslamDev\Core\Tests\Helpers\ProvisioningProbe;
use IslamDev\Core\Tests\Helpers\TenantFixtures;
use IslamDev\Core\Tests\Helpers\TenantMigrationScopeProbe;
use Stancl\Tenancy\Database\Models\Domain;
use Stancl\Tenancy\Events\MigratingDatabase;
use Stancl\Tenancy\Events\RollingBackDatabase;

/** @return array{Tenant, string} */
function step40Tenant(TenantFixtures $fixtures, string $server): array
{
    $label = ProvisioningProbe::label();
    expect(Domain::query()->where('domain', $label)->exists())->toBeFalse();
    $exit = Artisan::call('tenants:create-local', [
        'subdomain' => $label,
        '--server' => $server,
        '--no-interaction' => true,
    ]);
    $tenant = Domain::query()->where('domain', $label)->first()?->tenant;

    if ($tenant instanceof Tenant) {
        $fixtures->remember($tenant);
    }

    expect($exit)->toBe(0);
    expect($tenant)->toBeInstanceOf(Tenant::class);
    expect($tenant->serverId())->toBe($server);

    return [$tenant, $label];
}

function step40Restricted(#[SensitiveParameter] Tenant $tenant, string $server): PDO
{
    [$host, $port] = match ($server) {
        'primary' => ['postgres', '5432'],
        'secondary' => [getenv('TEST_SECONDARY_DB_HOST'), getenv('TEST_SECONDARY_DB_PORT')],
        default => throw new LogicException('Unsupported maintenance fixture server.'),
    };

    return new PDO(
        "pgsql:host={$host};port={$port};dbname={$tenant->tenancy_db_name};sslmode=disable;connect_timeout=3",
        $tenant->tenancy_db_username,
        $tenant->tenancy_db_password,
        [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION],
    );
}

function step40SecondaryAdministrator(): PDO
{
    require base_path('tests/bootstrap.php');

    return new PDO(
        'pgsql:host='.getenv('TEST_SECONDARY_DB_HOST').';port='.getenv('TEST_SECONDARY_DB_PORT').';dbname=postgres;sslmode=disable;connect_timeout=3',
        getenv('TEST_SECONDARY_DB_USERNAME'),
        getenv('TEST_SECONDARY_DB_PASSWORD'),
        [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION],
    );
}

function step40Owner(PDO $connection, string $table): ?string
{
    $query = $connection->prepare('SELECT tableowner FROM pg_tables WHERE schemaname = ? AND tablename = ?');
    $query->execute(['public', $table]);
    $owner = $query->fetchColumn();

    return $owner === false ? null : $owner;
}

function step40Recorded(PDO $connection, string $migration): bool
{
    $query = $connection->prepare('SELECT 1 FROM migrations WHERE migration = ?');
    $query->execute([$migration]);

    return $query->fetchColumn() !== false;
}

function step40AssertCaller(?Tenant $caller): void
{
    expect(tenancy()->initialized)->toBe($caller !== null);
    expect(tenancy()->tenant?->getTenantKey())->toBe($caller?->getTenantKey());
    expect(DB::getDefaultConnection())->toBe($caller === null ? 'central' : 'tenant');
    expect(DB::selectOne('SELECT current_database() AS name')->name)
        ->toBe($caller?->tenancy_db_name ?? config('database.connections.central.database'));

    if ($caller === null) {
        expect(config('database.connections.tenant'))->toBeNull();
        expect(DB::getConnections())->not->toHaveKey('tenant');
    }
}

it('uses the complete eligible path set on each assigned server and keeps central migrations separate', function () {
    $probe = new TenantMigrationScopeProbe;

    try {
        [$primary, $primaryLabel] = step40Tenant($this->tenantFixtures, 'primary');
        [$secondary, $secondaryLabel] = step40Tenant($this->tenantFixtures, 'secondary');
        $probe->resolver->additionalByTenant[(string) $secondary->id] = [$probe->path('eligible')];

        $probe->migration('core', 'shared');
        $probe->migration('eligible', 'extra');
        $probe->migration('ineligible', 'excluded');
        $probe->migration('central', 'platform');
        $primaryPdo = step40Restricted($primary, 'primary');
        $secondaryPdo = step40Restricted($secondary, 'secondary');
        $central = $probe->centralConnection();
        $centralPdo = DB::connection($central)->getPdo();
        $provisioner = app(TenantProvisioner::class);

        expect(Artisan::call('migrate', [
            '--database' => $central,
            '--path' => [$probe->path('central')],
            '--realpath' => true,
            '--force' => true,
            '--no-interaction' => true,
        ]))->toBe(Command::SUCCESS);
        expect(step40Owner($centralPdo, $probe->table('platform')))->toBe('crownfalcon_test_app');
        expect(step40Recorded($centralPdo, $probe->identity('platform')))->toBeTrue();

        // Apply the shared path first so the second directory is the only pending path for B.
        $extraPaths = $probe->resolver->additionalByTenant[(string) $secondary->id];
        unset($probe->resolver->additionalByTenant[(string) $secondary->id]);
        expect($probe->command('tenants:migrate', $secondary))->toBe(Command::SUCCESS);
        $probe->resolver->additionalByTenant[(string) $secondary->id] = $extraPaths;

        expect(step40Recorded($secondaryPdo, $probe->identity('shared')))->toBeTrue();
        expect(step40Recorded($secondaryPdo, $probe->identity('extra')))->toBeFalse();
        expect(fn () => $provisioner->provision($secondaryLabel))
            ->toThrow(TenantProvisioningFailed::class, 'existing tenant health check');
        ProvisioningProbe::assertCentralAndUnlocked($secondaryLabel);

        tenancy()->initialize($primary);
        expect($probe->command('tenants:migrate', $secondary))->toBe(Command::SUCCESS);
        step40AssertCaller($primary);
        tenancy()->end();

        expect(step40Owner($secondaryPdo, $probe->table('shared')))->toBe($secondary->tenancy_db_username);
        expect(step40Owner($secondaryPdo, $probe->table('extra')))->toBe($secondary->tenancy_db_username);
        expect(step40Recorded($secondaryPdo, $probe->identity('extra')))->toBeTrue();
        expect(step40Owner($primaryPdo, $probe->table('shared')))->toBeNull();
        expect(step40Owner($primaryPdo, $probe->table('extra')))->toBeNull();
        expect($provisioner->provision($secondaryLabel)->created)->toBeFalse();

        expect(fn () => $provisioner->provision($primaryLabel))
            ->toThrow(TenantProvisioningFailed::class, 'existing tenant health check');
        expect($probe->command('tenants:migrate', $primary))->toBe(Command::SUCCESS);
        step40AssertCaller(null);
        expect($provisioner->provision($primaryLabel)->created)->toBeFalse();

        expect(step40Owner($primaryPdo, $probe->table('shared')))->toBe($primary->tenancy_db_username);
        expect(step40Recorded($primaryPdo, $probe->identity('shared')))->toBeTrue();
        expect(step40Recorded($primaryPdo, $probe->identity('extra')))->toBeFalse();
        expect(step40Recorded($centralPdo, $probe->identity('shared')))->toBeFalse();
        expect(step40Recorded($centralPdo, $probe->identity('extra')))->toBeFalse();

        foreach ([$primaryPdo, $secondaryPdo, $centralPdo] as $connection) {
            expect(step40Owner($connection, $probe->table('excluded')))->toBeNull();
            expect(step40Recorded($connection, $probe->identity('excluded')))->toBeFalse();
        }

        foreach ([$primaryPdo, $secondaryPdo] as $connection) {
            expect(step40Owner($connection, $probe->table('platform')))->toBeNull();
            expect(step40Recorded($connection, $probe->identity('platform')))->toBeFalse();
        }

        expect(step40Owner($centralPdo, $probe->table('shared')))->toBeNull();
        expect(step40Owner($centralPdo, $probe->table('extra')))->toBeNull();
        expect(step40Owner($primaryPdo, $probe->table('extra')))->toBeNull();
        ProvisioningProbe::assertCentralAndUnlocked($primaryLabel);
    } finally {
        unset($connection, $primaryPdo, $secondaryPdo, $centralPdo);
        $probe->cleanup();
    }
});

it('rejects empty selection before attempting tenant maintenance', function (string $command) {
    $probe = new TenantMigrationScopeProbe;

    try {
        [$tenant] = step40Tenant($this->tenantFixtures, 'secondary');
        $before = $probe->snapshot($tenant);
        $probe->migration('core', 'pending');

        Event::fake([MigratingDatabase::class, RollingBackDatabase::class]);
        expect(Artisan::call($command, ['--no-interaction' => true]))->toBe(Command::INVALID);
        expect(Artisan::output())->toContain('Supply at least one tenant ID with --tenants.');
        Event::assertNotDispatched(MigratingDatabase::class);
        Event::assertNotDispatched(RollingBackDatabase::class);
        step40AssertCaller(null);
        expect($probe->snapshot($tenant))->toBe($before);
    } finally {
        $probe->cleanup();
    }
})->with(['tenants:migrate', 'tenants:rollback', 'tenants:migrate-fresh']);

it('refuses failed maintenance without fallback and restores the caller', function (string $fault, bool $tenantCaller) {
    $probe = new TenantMigrationScopeProbe;
    $registry = config('tenant_servers');
    $connectRevoked = false;

    try {
        [$primary] = step40Tenant($this->tenantFixtures, 'primary');
        [$secondary, $label] = step40Tenant($this->tenantFixtures, 'secondary');
        $caller = $tenantCaller ? $primary : null;
        $primaryPdo = step40Restricted($primary, 'primary');
        $secondaryPdo = step40Restricted($secondary, 'secondary');
        $probe->migration('core', 'pending');
        $database = $secondary->tenancy_db_name;
        $role = $secondary->tenancy_db_username;
        expect($database)->toMatch('/\Acf_t_[a-f0-9]{32}\z/');
        expect($role)->toMatch('/\Acf_u_[a-f0-9]{32}\z/');

        if ($fault === 'unknown') {
            $broken = $registry;
            unset($broken['servers']['secondary']);
            config(['tenant_servers' => $broken]);
        } else {
            $administrator = step40SecondaryAdministrator();
            $administrator->exec('REVOKE CONNECT ON DATABASE "'.$database.'" FROM "'.$role.'"');
            $connectRevoked = true;
            $privilege = $administrator->prepare("SELECT has_database_privilege(?, ?, 'CONNECT')");
            $privilege->execute([$role, $database]);
            expect($privilege->fetchColumn())->toBeFalse();
        }

        if ($caller !== null) {
            tenancy()->initialize($caller);
            step40AssertCaller($caller);
        }

        $opened = [];
        Event::listen(ConnectionEstablished::class, function (ConnectionEstablished $event) use (&$opened): void {
            if (in_array($event->connection->getName(), ['tenant', 'provisioning_admin', 'provisioning_restricted'], true)) {
                $opened[] = $event->connection;
            }
        });

        $expectedException = $fault === 'unknown' ? InvalidArgumentException::class : PDOException::class;
        $message = $fault === 'unknown' ? 'Tenant database server is not configured.' : 'permission denied for database';
        expect(fn () => $probe->command('tenants:migrate', $secondary))->toThrow($expectedException, $message);

        expect(array_map(static fn (Connection $connection): string => $connection->getName(), $opened))
            ->toBe($fault === 'unknown' ? [] : ['tenant']);
        foreach ($opened as $connection) {
            expect($connection->getConfig('host'))->toBe(getenv('TEST_SECONDARY_DB_HOST'));
            expect($connection->getRawPdo())->toBeNull();
        }

        step40AssertCaller($caller);
        tenancy()->end();
        $opened = [];

        $phase = $fault === 'unknown' ? 'configuration' : 'existing tenant health check';
        expect(fn () => app(TenantProvisioner::class)->provision($label))
            ->toThrow(TenantProvisioningFailed::class, $phase);
        expect(array_map(static fn (Connection $connection): string => $connection->getName(), $opened))
            ->toBe($fault === 'unknown' ? [] : ['provisioning_admin', 'provisioning_restricted']);
        foreach ($opened as $connection) {
            expect($connection->getConfig('host'))->toBe(getenv('TEST_SECONDARY_DB_HOST'));
            expect($connection->getRawPdo())->toBeNull();
        }

        step40AssertCaller(null);
        ProvisioningProbe::assertCentralAndUnlocked($label);
        expect(step40Owner($primaryPdo, $probe->table('pending')))->toBeNull();
        expect(step40Owner($secondaryPdo, $probe->table('pending')))->toBeNull();
        expect(step40Recorded($primaryPdo, $probe->identity('pending')))->toBeFalse();
        expect(step40Recorded($secondaryPdo, $probe->identity('pending')))->toBeFalse();

        if ($connectRevoked) {
            $administrator->exec('GRANT CONNECT ON DATABASE "'.$database.'" TO "'.$role.'"');
            $connectRevoked = false;
        }
        config(['tenant_servers' => $registry]);

        expect($probe->command('tenants:migrate', $secondary))->toBe(Command::SUCCESS);
        expect(app(TenantProvisioner::class)->provision($label)->created)->toBeFalse();
        expect(step40Owner($secondaryPdo, $probe->table('pending')))->toBe($secondary->tenancy_db_username);
        expect(step40Owner($primaryPdo, $probe->table('pending')))->toBeNull();
        step40AssertCaller(null);
    } finally {
        config(['tenant_servers' => $registry]);
        try {
            if ($connectRevoked) {
                $administrator->exec('GRANT CONNECT ON DATABASE "'.$database.'" TO "'.$role.'"');
            }
        } finally {
            unset($primaryPdo, $secondaryPdo, $administrator);
            $probe->cleanup();
        }
    }
})->with([
    'unknown placement from central' => ['unknown', false],
    'unknown placement from primary' => ['unknown', true],
    'revoked connect from central' => ['privileges', false],
    'revoked connect from primary' => ['privileges', true],
]);
~~~

## Update CODEBASE_MAP.json

Add the following file entry at the Tenancy test entries. The existing migration-scope fixture helper is a known index gap and is unchanged by this step.

~~~json
"plugins/islamdev/core/tests/Feature/Tenancy/ServerAwareMaintenanceTest.php": {
  "summary": "Verifies explicit tenant maintenance selection, assigned-server migration and health checks, eligible paths, privilege and placement failures without fallback, and caller context restoration."
}
~~~

Validate the resulting index.

~~~bash
python3 - <<'PY'
import json
from pathlib import Path, PurePosixPath

def unique(pairs):
    result = dict(pairs)
    assert len(result) == len(pairs), "Duplicate JSON key"
    return result

entries = json.loads(Path("CODEBASE_MAP.json").read_text(), object_pairs_hook=unique)
assert isinstance(entries, dict)
for name, item in entries.items():
    path = PurePosixPath(name)
    assert not path.is_absolute() and name == path.as_posix(), name
    assert ".." not in path.parts and chr(92) not in name, name
    assert Path(name).is_file() and isinstance(item, dict), name
PY
~~~

## Verify in disposable Compose projects

From the repository root, use PHP 8.4, installed Composer dependencies, Node, Docker Compose, and the usual local environment file.

~~~bash
vendor/bin/pint --format agent plugins/islamdev/core/tests/Feature/Tenancy/ServerAwareMaintenanceTest.php
php -l plugins/islamdev/core/tests/Feature/Tenancy/ServerAwareMaintenanceTest.php
npm ci && npm run build
~~~

Expect eight focused cases, followed by the related migration-scope, provisioning, and cross-server routing regressions. Both runs must pass with zero skips.

~~~bash
bash <<'BASH'
set -euo pipefail
project="crownfalcon-step40-$(date +%s)-$$"
test_path=plugins/islamdev/core/tests/Feature/Tenancy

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
printf 'Disposable project %s\n' "$project"
compose config --quiet
compose up --build -d --wait --wait-timeout 240 app nginx worker-central worker-tenant

compose run --rm -T tests vendor/bin/pest --compact --fail-on-skipped \
    "$test_path/ServerAwareMaintenanceTest.php" < /dev/null
compose run --rm -T tests vendor/bin/pest --compact --fail-on-skipped \
    "$test_path/ServerAwareMaintenanceTest.php" "$test_path/TenantMigrationScopeTest.php" \
    "$test_path/Provisioning" "$test_path/Routing/CrossServerRequestRoutingTest.php" < /dev/null

compose down --volumes --remove-orphans
test -z "$(docker ps -aq --filter "label=com.docker.compose.project=$project")"
test -z "$(docker volume ls -q --filter "label=com.docker.compose.project=$project")"
test -z "$(docker network ls -q --filter "label=com.docker.compose.project=$project")"
printf 'PASS: disposable Step 40 project removed\n'
trap - EXIT
BASH
~~~

Run the full serial regression and lifecycle checks in a separate disposable project. Expect zero skips and the infrastructure completion message. If the script retains a failed project, use the cleanup command it prints for that project.

~~~bash
bash tests/Support/check-infrastructure.sh --skip-build
git diff --check
git status --short
~~~

## Review handoff

Provide the test diff, map entry, focused and related results, full serial and lifecycle results, and disposable resource cleanup confirmation.
