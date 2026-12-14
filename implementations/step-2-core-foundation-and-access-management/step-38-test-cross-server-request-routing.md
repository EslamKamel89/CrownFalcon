# Step 38 — Test cross-server request routing

[Approved Step 38 plan](../../docs/features/step-2-core-foundation-and-access-management/implementation.md#step-38--test-cross-server-request-routing)

Apply after Step 37. The tests send requests through the real tenant middleware in one Laravel application. The secondary fixture has an independently seeded database and restricted login with matching names on primary. That database makes a wrong-host connection observable even when authentication succeeds. Independent PDO reads verify where the writes landed. Use the serial disposable Compose stack for these tests.

## Create plugins/islamdev/core/tests/Feature/Tenancy/Routing/CrossServerRequestRoutingTest.php

~~~php
<?php

use Illuminate\Database\Connection;
use Illuminate\Database\Events\ConnectionEstablished;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Exceptions;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Facades\Schema;
use IslamDev\Core\Tenancy\Models\Tenant;
use IslamDev\Core\Tests\Helpers\ProvisioningProbe;
use IslamDev\Core\Tests\Helpers\RequestProbe;
use IslamDev\Core\Tests\Helpers\TenantFixtures;
use Stancl\Tenancy\Database\Models\Domain;

function step38Tenant(TenantFixtures $fixtures, string $server): Tenant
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

    return $tenant;
}

function step38Restricted(
    #[SensitiveParameter] Tenant $login,
    string $server,
    string $database,
): PDO {
    [$host, $port] = match ($server) {
        'primary' => ['postgres', '5432'],
        'secondary' => [getenv('TEST_SECONDARY_DB_HOST'), getenv('TEST_SECONDARY_DB_PORT')],
        default => throw new LogicException('Unsupported fixture endpoint.'),
    };

    return new PDO(
        "pgsql:host={$host};port={$port};dbname={$database};sslmode=disable;connect_timeout=3",
        $login->tenancy_db_username,
        $login->tenancy_db_password,
        [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION],
    );
}

function step38CreatePrimaryShadow(TenantFixtures $fixtures, #[SensitiveParameter] Tenant $secondary): void
{
    require base_path('tests/bootstrap.php');

    $shadow = clone $secondary;
    $shadow->server_id = 'primary';
    $database = $shadow->tenancy_db_name;
    $role = $shadow->tenancy_db_username;
    $admin = DB::connection('provisioning');
    expect($admin->getConfig('host'))->toBe('postgres');
    expect($admin->getConfig('port'))->toEqual('5432');
    expect($admin->table('pg_database')->where('datname', $database)->exists())->toBeFalse();
    expect($admin->table('pg_roles')->where('rolname', $role)->exists())->toBeFalse();

    // Track the unused names before DDL so partial creation is cleaned up.
    // Cleanup filters the central delete by server and cannot delete the secondary registration.
    $fixtures->remember($shadow);
    $pdo = $admin->getPdo();
    $password = $pdo->quote($shadow->tenancy_db_password);
    if ($password === false) {
        throw new RuntimeException('Could not quote the fixture login password.');
    }

    $pdo->exec('CREATE ROLE "'.$role.'" LOGIN NOSUPERUSER NOCREATEDB NOCREATEROLE NOREPLICATION NOBYPASSRLS PASSWORD '.$password);
    $pdo->exec('CREATE DATABASE "'.$database.'" OWNER "'.$role.'"');
    $pdo->exec('REVOKE ALL ON DATABASE "'.$database.'" FROM PUBLIC');
}

function step38Seed(PDO $pdo, string $table, string $marker): void
{
    expect($table)->toMatch('/\Astep9_[a-f0-9]{12}\z/');
    $pdo->exec('CREATE TABLE "'.$table.'" (marker text NOT NULL)');
    $pdo->prepare('INSERT INTO "'.$table.'" (marker) VALUES (?)')->execute([$marker]);
}

function step38Routes(string $table): void
{
    $handler = function () use ($table) {
        config(['step38.controller_entered' => true]);

        $before = DB::table($table)->value('marker');
        if (request()->isMethod('POST')) {
            DB::table($table)->update(['marker' => request()->string('marker')->toString()]);
        }

        return response()->json([
            'tenant' => tenancy()->initialized ? tenancy()->tenant->getTenantKey() : null,
            'database' => DB::selectOne('SELECT current_database() AS name')->name,
            'login' => DB::selectOne('SELECT current_user AS name')->name,
            'before' => $before,
            'after' => DB::table($table)->value('marker'),
        ]);
    };

    Route::domain(config('domains.platform'))->match(['GET', 'POST'], '/__step38/marker', $handler);
    Route::domain('{tenant}.'.config('domains.platform'))->match(['GET', 'POST'], '/__step38/marker', $handler);
}

function step38AssertCentral(): void
{
    RequestProbe::assertCentral();
    expect(config('database.connections.tenant'))->toBeNull();
    expect(DB::getConnections())->not->toHaveKey('tenant');
}

function step38AssertDenied(#[SensitiveParameter] Tenant $login, string $database): void
{
    try {
        step38Restricted($login, 'primary', $database);
    } catch (PDOException $exception) {
        expect(str_contains($exception->getMessage(), 'permission denied for database'))->toBeTrue();

        return;
    }

    throw new RuntimeException('A restricted fixture login connected to another tenant database.');
}

it('routes consecutive primary secondary and central requests to their own databases', function () {
    $primary = step38Tenant($this->tenantFixtures, 'primary');
    $secondary = step38Tenant($this->tenantFixtures, 'secondary');
    step38CreatePrimaryShadow($this->tenantFixtures, $secondary);
    expect(config('tenant_servers.default'))->toBe('primary');

    $table = RequestProbe::table();
    step38Routes($table);
    $primaryPdo = step38Restricted($primary, 'primary', $primary->tenancy_db_name);
    $secondaryPdo = step38Restricted($secondary, 'secondary', $secondary->tenancy_db_name);
    $shadowPdo = step38Restricted($secondary, 'primary', $secondary->tenancy_db_name);
    $centralPdo = ProvisioningProbe::connect();

    $connections = [];
    Event::listen(ConnectionEstablished::class, function (ConnectionEstablished $event) use (&$connections): void {
        if ($event->connection->getName() === 'tenant') {
            $connections[] = $event->connection;
        }
    });

    try {
        step38Seed($centralPdo, $table, 'central');
        step38Seed($primaryPdo, $table, 'primary');
        step38Seed($secondaryPdo, $table, 'secondary');
        step38Seed($shadowPdo, $table, 'shadow');

        foreach ([
            [$primary, 'primary', $primary->tenancy_db_name, $primary->tenancy_db_username],
            [$secondary, 'secondary', $secondary->tenancy_db_name, $secondary->tenancy_db_username],
            [null, 'central', config('database.connections.central.database'), config('database.connections.central.username')],
        ] as [$tenant, $marker, $database, $login]) {
            $this->postJson(RequestProbe::url('/__step38/marker', $tenant), ['marker' => $marker.'-written'])
                ->assertOk()
                ->assertJsonPath('tenant', $tenant?->id)
                ->assertJsonPath('database', $database)
                ->assertJsonPath('login', $login)
                ->assertJsonPath('before', $marker)
                ->assertJsonPath('after', $marker.'-written');

            step38AssertCentral();
        }

        foreach ([
            [$primaryPdo, 'primary-written'],
            [$secondaryPdo, 'secondary-written'],
            [$centralPdo, 'central-written'],
            [$shadowPdo, 'shadow'],
        ] as [$pdo, $marker]) {
            expect($pdo->query('SELECT marker FROM "'.$table.'"')->fetchColumn())->toBe($marker);
        }

        expect($connections)->toHaveCount(2);
        expect($connections[0])->not->toBe($connections[1]);

        foreach ($connections as $connection) {
            expect($connection)->toBeInstanceOf(Connection::class);
            expect($connection->getRawPdo())->toBeNull();
            expect($connection->getRawReadPdo())->toBeNull();
        }

        step38AssertDenied($primary, $secondary->tenancy_db_name);
        step38AssertDenied($secondary, $primary->tenancy_db_name);
    } finally {
        RequestProbe::dropCentralTable($table);
    }
});

it('routes a historical primary tenant after placement backfill with a secondary default', function () {
    $tenant = step38Tenant($this->tenantFixtures, 'primary');
    $url = RequestProbe::url('/__step38/marker', $tenant);
    $table = RequestProbe::table();
    step38Seed(step38Restricted($tenant, 'primary', $tenant->tenancy_db_name), $table, 'historical');
    step38Routes($table);

    $migration = require base_path('plugins/islamdev/core/database/migrations/central/2026_11_22_000031_add_server_assignment_to_tenants_table.php');
    $central = DB::connection('central');
    $default = config('tenant_servers.default');
    expect($central->transactionLevel())->toBe(0);
    $central->beginTransaction();

    try {
        $migration->down();
        expect(Schema::connection('central')->hasColumn('tenants', 'server_id'))->toBeFalse();
        config(['tenant_servers.default' => 'secondary']);
        $migration->up();

        expect($central->table('tenants')->where('id', $tenant->id)->value('server_id'))->toBe('primary');
        $this->getJson($url)
            ->assertOk()
            ->assertJsonPath('tenant', $tenant->id)
            ->assertJsonPath('database', $tenant->tenancy_db_name)
            ->assertJsonPath('login', $tenant->tenancy_db_username)
            ->assertJsonPath('before', 'historical');
        step38AssertCentral();
    } finally {
        $central->rollBack(0);
        config(['tenant_servers.default' => $default]);
    }
});

it('fails a bad secondary assignment before dispatch without opening an alternate connection', function (
    string $fault,
    string $exception,
    array $expectedConnections,
) {
    $tenant = step38Tenant($this->tenantFixtures, 'secondary');
    $url = RequestProbe::url('/__step38/marker', $tenant);
    $table = RequestProbe::table();
    step38Seed(step38Restricted($tenant, 'secondary', $tenant->tenancy_db_name), $table, 'recovered');
    step38Routes($table);
    $registry = config('tenant_servers');
    $broken = $registry;
    match ($fault) {
        'unknown' => $broken['servers'] = array_diff_key($broken['servers'], ['secondary' => true]),
        'invalid' => $broken['servers']['secondary']['host'] = 'invalid host',
        'unavailable' => $broken['servers']['secondary'] = array_replace(
            $broken['servers']['secondary'],
            ['host' => '127.0.0.1', 'port' => 1],
        ),
    };

    $connections = [];
    Event::listen(ConnectionEstablished::class, function (ConnectionEstablished $event) use (&$connections): void {
        if ($event->connection->getName() !== 'central') {
            $connections[] = [
                $event->connection->getName(),
                $event->connection->getConfig('host'),
                $event->connection->getConfig('port'),
            ];
        }
    });
    Exceptions::fake();

    try {
        config(['tenant_servers' => $broken, 'step38.controller_entered' => false]);
        $this->getJson($url)->assertInternalServerError();
        Exceptions::assertReported($exception);
        expect(config('step38.controller_entered'))->toBeFalse();
        expect($connections)->toBe($expectedConnections);
        step38AssertCentral();
    } finally {
        config(['tenant_servers' => $registry]);
    }

    $this->getJson($url)->assertOk()->assertJsonPath('before', 'recovered');
    step38AssertCentral();
})->with([
    'unknown server' => ['unknown', InvalidArgumentException::class, []],
    'invalid endpoint' => ['invalid', InvalidArgumentException::class, []],
    'unavailable endpoint' => ['unavailable', PDOException::class, [['tenant', '127.0.0.1', 1]]],
]);
~~~

## Update CODEBASE_MAP.json

Add the following entry beside the other Tenancy routing tests. The test functions are local to the suite. Keep the test entry at file-summary level, consistent with the adjacent request test entries.

~~~json
"plugins/islamdev/core/tests/Feature/Tenancy/Routing/CrossServerRequestRoutingTest.php": {
  "summary": "Exercises primary, secondary and central request reads and writes with a matching primary shadow, restricted login isolation, historical placement backfill, and failure without fallback."
}
~~~

Validate unique relative paths, existing files and object-valued metadata after the change.

~~~bash
python3 - <<'PY'
import json
from pathlib import Path, PurePosixPath

def unique(pairs):
    result = dict(pairs)
    assert len(result) == len(pairs), "Duplicate JSON object key"
    return result

entries = json.loads(Path("CODEBASE_MAP.json").read_text(), object_pairs_hook=unique)
assert isinstance(entries, dict)
for name, entry in entries.items():
    path = PurePosixPath(name)
    assert name == path.as_posix() and not path.is_absolute(), name
    assert chr(92) not in name and ".." not in path.parts, name
    assert Path(name).is_file() and isinstance(entry, dict), name
PY
~~~

## Verify in disposable Compose projects

From the repository root, use PHP 8.4, installed Composer dependencies, Node, npm, Docker Compose and the usual local environment file.

~~~bash
vendor/bin/pint --format agent plugins/islamdev/core/tests/Feature/Tenancy/Routing/CrossServerRequestRoutingTest.php
php -l plugins/islamdev/core/tests/Feature/Tenancy/Routing/CrossServerRequestRoutingTest.php
npm ci && npm run build
~~~

Run the focused suite, then the related routing, isolation, placement and provisioning regressions. Expect five focused cases and zero skips in both runs. The trap owns only the named disposable project.

~~~bash
bash <<'BASH'
set -euo pipefail
project="crownfalcon-step38-$(date +%s)-$$"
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
    "$test_path/Routing/CrossServerRequestRoutingTest.php" < /dev/null
compose run --rm -T tests vendor/bin/pest --compact --fail-on-skipped \
    "$test_path/Routing" "$test_path/Isolation" "$test_path/Platform" \
    "$test_path/Provisioning/ServerAwareProvisioningTest.php" < /dev/null

compose down --volumes --remove-orphans
test -z "$(docker ps -aq --filter "label=com.docker.compose.project=$project")"
test -z "$(docker volume ls -q --filter "label=com.docker.compose.project=$project")"
test -z "$(docker network ls -q --filter "label=com.docker.compose.project=$project")"
printf 'PASS: disposable Step 38 project removed\n'
trap - EXIT
BASH
~~~

Run the full serial suite and lifecycle checks. The infrastructure script uses its own disposable project. Expect zero skips and the infrastructure completion message. If it retains a project after failure, use the cleanup command it prints for that project.

~~~bash
bash tests/Support/check-infrastructure.sh --skip-build
git diff --check
git status --short
~~~

## Review handoff

Provide the new test file, affected map entry, focused and combined results, full serial and lifecycle results, and disposable cleanup confirmation. The focused HTTP cases provide same-application request and database evidence.
