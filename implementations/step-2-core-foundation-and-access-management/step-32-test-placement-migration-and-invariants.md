# Step 32 — Test placement migration and invariants

Approved scope: [Step 32](../../docs/features/step-2-core-foundation-and-access-management/implementation.md#step-32--test-placement-migration-and-invariants). Step 31 is accepted. This guide adds permanent tests for its existing behavior. Apply only the two new test files and their map entries. Do not change application code, historical migrations, existing tests/helpers, infrastructure, dependencies, discovery or progress documents. Generating this guide does not complete the step or the pair.

## 1. Preparation

Work from `/Users/eslamkamel/Documents/my_projects/livewire/CrownFalcon`. Preserve existing staged, unstaged and untracked work, including Step 31 and its progress records.

```bash
git status --short
composer show laravel/framework
composer show stancl/tenancy
composer show pestphp/pest
composer show laravel/pint
php artisan make:test --help --no-interaction
```

Inspected versions: Laravel 13.30.1, Stancl Tenancy 3.10.1, Pest 5.1.3 and Pint 1.30.5. `.ai/rules` is absent; check again before applying. Boost documentation on transactions, model events, quiet saves and Pest expectations was consulted. Installed Laravel's migrator and transaction implementation confirm PostgreSQL schema transactions and nested savepoints. No preceding application defect was identified during preparation; runtime results below remain to be obtained after application.

Current behavior is defined by the applied [Step 31 guide](step-31-persist-tenant-server-assignments.md). `primary` is the stable historical identity, independent of the mutable configured default. A configured alias used below points at the same isolated endpoint for validation only; it does not represent a second physical PostgreSQL instance. Actual multi-server infrastructure and routing retain their scheduled later steps.

Reuse the existing guarded `Tests\TestCase`, fixture ownership/cleanup and Core test discovery. Do not add RefreshDatabase or change environment guards. The new upgrade tests first provision real isolated tenants, then reconstruct the pre-Step-31 central shape by removing only the new migration within an owned central transaction. They execute the real migrator and roll that outer transaction back in `finally`. Tenant databases remain outside that transaction, so their independent identities, history and contents are checked separately. Serial execution and paused fixture workers are required. No root playground or new subprocess fixture is needed.

Create skeletons with Artisan; stop if any source or destination already exists:

```bash
bash <<'BASH'
set -euo pipefail
for name in TenantServerAssignmentTest TenantServerAssignmentMigrationTest; do
    test ! -e "tests/Feature/$name.php"
    test ! -e "plugins/islamdev/core/tests/Feature/Tenancy/Platform/$name.php"
    php artisan make:test --pest "$name" --no-interaction
    mv "tests/Feature/$name.php" "plugins/islamdev/core/tests/Feature/Tenancy/Platform/$name.php"
done
BASH
```

## 2. Replace `plugins/islamdev/core/tests/Feature/Tenancy/Platform/TenantServerAssignmentTest.php` completely

```php
<?php

use Illuminate\Database\Events\QueryExecuted;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;
use IslamDev\Core\Tenancy\Models\Tenant;
use IslamDev\Core\Tenancy\Services\TenantProvisioner;
use IslamDev\Core\Tenancy\Services\TenantProvisioningFailed;
use IslamDev\Core\Tenancy\Services\TenantServerAssignment;
use IslamDev\Core\Tests\Helpers\ProvisioningProbe as Probe;

/** Check public error fields without exposing a connection/configuration array. */
function assignment32Failure(callable $operation, string $class, string $message): void
{
    $failure = null;
    try {
        $operation();
    } catch (Throwable $exception) {
        $failure = $exception;
    }

    expect($failure)->toBeInstanceOf($class);
    expect($failure->getMessage())->toBe($message);
    expect($failure->getPrevious())->toBeNull();
}

beforeEach(function () {
    $this->assignment32Configuration = [
        'tenant_servers' => config('tenant_servers'),
        'tenancy.database.central_connection' => config('tenancy.database.central_connection'),
        'tenancy.database.template_tenant_connection' => config('tenancy.database.template_tenant_connection'),
        'database.connections.central' => config('database.connections.central'),
        'database.connections.provisioning' => config('database.connections.provisioning'),
    ];
    config(['tenant_servers.servers.secondary' => config('tenant_servers.servers.primary')]);
});

afterEach(function () {
    config($this->assignment32Configuration);
});

it('resolves explicit assignments without mutation, SQL or default substitution', function () {
    config(['tenant_servers.default' => 'secondary']);
    $configuration = hash('sha256', serialize([config('tenant_servers'), config('tenancy.database'), config('database.connections.central'), config('database.connections.provisioning')]));
    $connections = DB::getConnections();
    $queries = 0;
    DB::listen(function (QueryExecuted $event) use (&$queries): void {
        $queries++;
    });
    $assignments = app(TenantServerAssignment::class);

    expect($assignments->validate('primary'))->toBe('primary');
    expect($assignments->validate('secondary'))->toBe('secondary');
    expect($assignments->currentServerId())->toBe('primary');
    $assignments->assertCurrentServer('primary');

    expect($queries)->toBe(0);
    expect(hash('sha256', serialize([config('tenant_servers'), config('tenancy.database'), config('database.connections.central'), config('database.connections.provisioning')])))->toBe($configuration);
    expect(DB::getConnections())->toBe($connections);
    expect(DB::getDefaultConnection())->toBe('central');
    expect(tenancy()->initialized)->toBeFalse();
});

it('requires a nonempty string assignment before consulting a default', function (mixed $value) {
    assignment32Failure(
        fn () => app(TenantServerAssignment::class)->validate($value),
        LogicException::class,
        'Tenant database server assignment is required.',
    );
})->with([
    'null' => [null], 'empty' => [''], 'integer' => [123],
    'false' => [false], 'array' => [['primary']],
]);

it('refuses malformed and unknown explicit assignments', function (string $value) {
    assignment32Failure(
        fn () => app(TenantServerAssignment::class)->validate($value),
        InvalidArgumentException::class,
        'Tenant database server is not configured.',
    );
})->with([
    'unknown' => ['retired'], 'uppercase' => ['Primary'], 'whitespace' => [' primary'],
    'numeric prefix' => ['1primary'], 'too long' => [str_repeat('a', 64)],
]);

it('distinguishes an unknown assignment from configured but unsupported routing', function (string $id, string $class, string $message) {
    assignment32Failure(fn () => app(TenantServerAssignment::class)->assertCurrentServer($id), $class, $message);
})->with([
    'unknown' => ['retired', InvalidArgumentException::class, 'Tenant database server is not configured.'],
    'configured secondary' => ['secondary', LogicException::class, 'Tenant database server routing is not available.'],
]);

it('rejects legacy destinations that cannot honor the historical assignment', function (string $key, mixed $value) {
    config([$key => $value]);

    assignment32Failure(
        fn () => app(TenantServerAssignment::class)->currentServerId(),
        LogicException::class,
        'Tenant database server does not match the current connections.',
    );
})->with([
    'central name' => ['tenancy.database.central_connection', 'other'],
    'custom template' => ['tenancy.database.template_tenant_connection', 'other'],
    'malformed central settings' => ['database.connections.central', null],
    'central host' => ['database.connections.central.host', 'different.example.invalid'],
    'administrator host' => ['database.connections.provisioning.host', 'different.example.invalid'],
    'central port' => ['database.connections.central.port', 5544],
    'malformed port' => ['database.connections.provisioning.port', '5432extra'],
    'driver' => ['database.connections.central.driver', 'mysql'],
    'charset' => ['database.connections.central.charset', 'latin1'],
    'schema' => ['database.connections.central.search_path', 'private'],
    'prefix' => ['database.connections.central.prefix', 'other_'],
    'SSL' => ['database.connections.provisioning.sslmode', 'require'],
    'replica routing' => ['database.connections.central.read', ['host' => 'replica.example.invalid']],
    'PDO options' => ['database.connections.provisioning.options', []],
]);

it('accepts the explicit central template and normalized legacy ports', function () {
    config([
        'tenancy.database.template_tenant_connection' => 'central',
        'database.connections.central.port' => '05432',
        'database.connections.provisioning.port' => 5432,
    ]);

    expect(app(TenantServerAssignment::class)->currentServerId())->toBe('primary');
});

it('reads repaired loaded configuration on the same assignment service', function () {
    $assignments = app(TenantServerAssignment::class);
    expect($assignments->currentServerId())->toBe('primary');
    $original = config('database.connections.central.host');
    config(['database.connections.central.host' => 'different.example.invalid']);
    assignment32Failure(
        fn () => $assignments->currentServerId(), LogicException::class,
        'Tenant database server does not match the current connections.',
    );
    config(['database.connections.central.host' => $original]);

    expect($assignments->currentServerId())->toBe('primary');
});

it('redacts both endpoint arguments in argument-bearing error traces', function () {
    $original = ini_get('zend.exception_ignore_args');
    expect(ini_set('zend.exception_ignore_args', '0'))->not->toBeFalse();
    $failure = null;
    try {
        config(['database.connections.central.host' => 'different.example.invalid']);
        try {
            app(TenantServerAssignment::class)->currentServerId();
        } catch (LogicException $exception) {
            $failure = $exception;
        }
        expect($failure)->toBeInstanceOf(LogicException::class);
        expect($failure->getMessage())->toBe('Tenant database server does not match the current connections.');
        expect($failure->getPrevious())->toBeNull();
        $frames = array_values(array_filter(
            $failure->getTrace(), fn (array $frame): bool => ($frame['function'] ?? null) === 'assertEndpoint',
        ));
        expect($frames)->toHaveCount(1);
        expect($frames[0]['args'][0])->toBeInstanceOf(SensitiveParameterValue::class);
        expect($frames[0]['args'][1])->toBeInstanceOf(SensitiveParameterValue::class);
    } finally {
        if ($original !== false) {
            ini_set('zend.exception_ignore_args', $original);
        }
    }
});

it('rejects new registry models without a valid explicit assignment', function (mixed $id, string $class, string $message) {
    $candidate = Probe::reserve($this->tenantFixtures);
    $candidate->server_id = $id;
    $before = Probe::snapshot();

    assignment32Failure(fn () => $candidate->save(), $class, $message);

    expect(Probe::snapshot())->toBe($before);
    $this->assertDatabaseMissing('tenants', ['id' => $candidate->id], 'central');
})->with([
    'missing' => [null, LogicException::class, 'Tenant database server assignment is required.'],
    'empty' => ['', LogicException::class, 'Tenant database server assignment is required.'],
    'unconfigured' => ['retired', InvalidArgumentException::class, 'Tenant database server is not configured.'],
]);

it('persists primary independently of default changes and reuses the same healthy tenant', function () {
    config(['tenant_servers.default' => 'secondary']);
    $label = Probe::label();
    $tenant = $this->tenantFixtures->create($label);
    $row = DB::connection('central')->table('tenants')->where('id', $tenant->id)->first();
    expect($row->server_id)->toBe('primary');
    expect(array_key_exists('server_id', json_decode($row->data ?? '{}', true, 512, JSON_THROW_ON_ERROR)))->toBeFalse();
    expect($tenant->fresh()->serverId())->toBe('primary');
    $runtime = $tenant->database()->connection();
    expect($runtime['username'])->toBe($tenant->tenancy_db_username);
    expect(hash('sha256', $runtime['password']))->toBe(hash('sha256', $tenant->tenancy_db_password));
    expect(array_key_exists('server_id', $runtime))->toBeFalse();
    expect(array_key_exists('administrator', $runtime))->toBeFalse();
    $before = Probe::snapshot();

    $result = app(TenantProvisioner::class)->provision($label);

    expect($result->created)->toBeFalse();
    expect($result->tenantId)->toBe($tenant->id);
    expect(Probe::snapshot())->toBe($before);
    Probe::assertCentralAndUnlocked($label);
});

it('rejects reassignment through model and database write paths', function (string $mode) {
    $tenant = $this->tenantFixtures->create();
    $before = Probe::snapshot();
    $failure = null;
    try {
        DB::connection('central')->transaction(function () use ($tenant, $mode): void {
            if ($mode === 'model') {
                $tenant->server_id = 'secondary';
                $tenant->save();
            } elseif ($mode === 'quiet') {
                $tenant->server_id = 'secondary';
                $tenant->saveQuietly();
            } elseif ($mode === 'eloquent bulk') {
                Tenant::query()->whereKey($tenant->id)->update(['server_id' => 'secondary']);
            } else {
                DB::connection('central')->table('tenants')->where('id', $tenant->id)->update(['server_id' => 'secondary']);
            }
        });
    } catch (Throwable $exception) {
        $failure = $exception;
    }

    if ($mode === 'model') {
        expect($failure)->toBeInstanceOf(LogicException::class);
        expect($failure->getMessage())->toBe('Tenant database server assignment cannot be changed.');
        expect($failure->getPrevious())->toBeNull();
    } else {
        expect($failure)->toBeInstanceOf(QueryException::class);
        expect($failure->errorInfo[0] ?? null)->toBe('23514');
    }
    expect(Probe::snapshot())->toBe($before);
    expect($tenant->fresh()->serverId())->toBe('primary');
})->with(['model', 'quiet', 'eloquent bulk', 'query builder']);

it('allows ordinary metadata updates and unchanged assignment writes', function () {
    $tenant = $this->tenantFixtures->create();
    $tenant->server_id = 'primary';
    $tenant->setAttribute('step32_note', 'kept');
    $tenant->save();
    $tenant->refresh();

    expect($tenant->serverId())->toBe('primary');
    expect($tenant->getAttribute('step32_note'))->toBe('kept');
    expect(DB::connection('central')->table('tenants')->where('id', $tenant->id)->update(['server_id' => 'primary']))->toBe(1);
});

it('refuses removed stored assignments before any tenant SQL and recovers after restoration', function () {
    $tenant = $this->tenantFixtures->create();
    $before = Probe::snapshot();
    $registry = config('tenant_servers');
    config(['tenant_servers.default' => 'secondary']);
    $servers = config('tenant_servers.servers');
    unset($servers['primary']);
    config(['tenant_servers.servers' => $servers]);
    $queries = 0;
    DB::listen(function (QueryExecuted $event) use (&$queries): void {
        $queries++;
    });

    assignment32Failure(fn () => $tenant->database(), InvalidArgumentException::class, 'Tenant database server is not configured.');
    expect($queries)->toBe(0);
    expect(tenancy()->initialized)->toBeFalse();
    expect(DB::getDefaultConnection())->toBe('central');
    assignment32Failure(fn () => $tenant->save(), InvalidArgumentException::class, 'Tenant database server is not configured.');
    expect(Probe::snapshot())->toBe($before);
    config(['tenant_servers' => $registry]);
    expect($tenant->serverId())->toBe('primary');
    expect(Probe::connect($tenant)->query('SELECT current_database()')->fetchColumn())->toBe($tenant->tenancy_db_name);
});

it('refuses configured unsupported placement before using the legacy endpoint', function () {
    $tenant = Probe::reserve($this->tenantFixtures);
    $tenant->server_id = 'secondary';
    $queries = 0;
    DB::listen(function (QueryExecuted $event) use (&$queries): void {
        $queries++;
    });

    assignment32Failure(fn () => $tenant->database(), LogicException::class, 'Tenant database server routing is not available.');

    expect($queries)->toBe(0);
    expect(DB::getDefaultConnection())->toBe('central');
});

it('rejects provisioning configuration mismatches before creating resources', function () {
    $before = Probe::snapshot();
    $host = config('database.connections.provisioning.host');
    $label = Probe::label();
    config(['database.connections.provisioning.host' => 'different.example.invalid']);
    $failure = null;
    try {
        app(TenantProvisioner::class)->provision($label);
    } catch (TenantProvisioningFailed $exception) {
        $failure = $exception;
    } finally {
        config(['database.connections.provisioning.host' => $host]);
    }

    expect($failure)->toBeInstanceOf(TenantProvisioningFailed::class);
    expect($failure->phase)->toBe('configuration');
    expect($failure->getMessage())->toBe('Tenant creation failed during configuration; existing tenants were not rebuilt.');
    expect($failure->getPrevious())->toBeNull();
    expect($failure->cleanupWarning)->toBeNull();
    expect(Probe::snapshot())->toBe($before);
    Probe::assertCentralAndUnlocked($label);
});
```


## 3. Replace `plugins/islamdev/core/tests/Feature/Tenancy/Platform/TenantServerAssignmentMigrationTest.php` completely

```php
<?php

use Illuminate\Database\Events\MigrationStarted;
use Illuminate\Database\Events\QueryExecuted;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;
use IslamDev\Core\Tenancy\Models\Tenant;
use IslamDev\Core\Tests\Helpers\ProvisioningProbe as Probe;

function placementMigration32Name(): string
{
    return '2026_11_22_000031_add_server_assignment_to_tenants_table';
}

function placementMigration32Instance(): Migration
{
    return require base_path('plugins/islamdev/core/database/migrations/central/'.placementMigration32Name().'.php');
}

/** Compare all registry fields without disclosing credentials or the intentional new column. */
function placementMigration32Registry(): string
{
    $central = DB::connection('central');
    $tenants = $central->table('tenants')->orderBy('id')->get()->map(function (object $row): array {
        $values = (array) $row;
        unset($values['server_id']);

        return $values;
    })->all();

    return hash('sha256', serialize([
        $tenants,
        $central->table('domains')->orderBy('id')->get()->all(),
    ]));
}

/** Run the actual central migrator and report failure without dumping its output. */
function placementMigration32Run(): void
{
    expect(Artisan::call('migrate', [
        '--database' => 'central',
        '--path' => [base_path('plugins/islamdev/core/database/migrations/central/'.placementMigration32Name().'.php')],
        '--realpath' => true,
        '--force' => true,
        '--no-interaction' => true,
    ]))->toBe(0);
}

/** Require ownership of an outer transaction before reconstructing historical metadata. */
function placementMigration32Downgrade(): void
{
    require base_path('tests/bootstrap.php');
    expect(config('database.connections.central.host'))->toBe('postgres');
    expect(config('database.connections.central.database'))->toBe('crownfalcon_test');
    expect(DB::getDefaultConnection())->toBe('central');
    expect(tenancy()->initialized)->toBeFalse();
    expect(DB::connection('central')->transactionLevel())->toBe(1);
    placementMigration32Instance()->down();
    expect(DB::connection('central')->table('migrations')->where('migration', placementMigration32Name())->delete())->toBe(1);
    expect(Schema::connection('central')->hasColumn('tenants', 'server_id'))->toBeFalse();
}

beforeEach(function () {
    $this->placementMigration32Configuration = config('tenant_servers');
    config(['tenant_servers.servers.secondary' => config('tenant_servers.servers.primary')]);
});

afterEach(function () {
    config(['tenant_servers' => $this->placementMigration32Configuration]);
});

it('upgrades real tenants without changing identities credentials contents or historical migration records', function () {
    $tenants = [$this->tenantFixtures->create(), $this->tenantFixtures->create()];
    $central = DB::connection('central');
    expect($central->transactionLevel())->toBe(0);
    $registry = placementMigration32Registry();
    $originalHistory = $central->table('migrations')->orderBy('id')->get()->all();
    $originalHistoryHash = hash('sha256', serialize($originalHistory));
    $baselineResources = Probe::snapshot();
    $databases = [];
    $roles = [];
    $handles = [];
    $tenantHistory = [];
    foreach ($tenants as $index => $tenant) {
        $pdo = Probe::connect($tenant);
        $pdo->exec('CREATE TABLE step32_preservation (marker text NOT NULL)');
        $pdo->prepare('INSERT INTO step32_preservation VALUES (?)')->execute(['keep-'.$index]);
        $handles[$index] = $pdo;
        $databases[$index] = DB::connection('provisioning')->table('pg_database')->where('datname', $tenant->tenancy_db_name)->value('oid');
        $roles[$index] = DB::connection('provisioning')->table('pg_roles')->where('rolname', $tenant->tenancy_db_username)->value('oid');
        $tenantHistory[$index] = hash('sha256', serialize($pdo->query('SELECT * FROM migrations ORDER BY id')->fetchAll(PDO::FETCH_ASSOC)));
    }
    $started = [];
    Event::listen(MigrationStarted::class, function (MigrationStarted $event) use (&$started): void {
        $started[] = $event->name;
    });
    $central->beginTransaction();
    try {
        placementMigration32Downgrade();
        expect(placementMigration32Registry())->toBe($registry);
        $oldHistory = hash('sha256', $central->table('migrations')->orderBy('id')->get()->toJson());
        config(['tenant_servers.default' => 'secondary']);

        placementMigration32Run();

        expect($started)->toBe([placementMigration32Name()]);
        expect(placementMigration32Registry())->toBe($registry);
        expect(hash('sha256', $central->table('migrations')->where('migration', '!=', placementMigration32Name())->orderBy('id')->get()->toJson()))->toBe($oldHistory);
        expect($central->table('migrations')->where('migration', placementMigration32Name())->count())->toBe(1);
        foreach ($tenants as $index => $tenant) {
            $restored = Tenant::query()->findOrFail($tenant->id);
            expect($restored->serverId())->toBe('primary');
            expect($handles[$index]->query('SELECT marker FROM step32_preservation')->fetchColumn())->toBe('keep-'.$index);
            expect(hash('sha256', serialize($handles[$index]->query('SELECT * FROM migrations ORDER BY id')->fetchAll(PDO::FETCH_ASSOC))))->toBe($tenantHistory[$index]);
            expect(DB::connection('provisioning')->table('pg_database')->where('datname', $tenant->tenancy_db_name)->value('oid'))->toBe($databases[$index]);
            expect(DB::connection('provisioning')->table('pg_roles')->where('rolname', $tenant->tenancy_db_username)->value('oid'))->toBe($roles[$index]);
            $fresh = Probe::connect($restored);
            expect($fresh->query('SELECT marker FROM step32_preservation')->fetchColumn())->toBe('keep-'.$index);
            $fresh = null;
        }
        expect(Probe::snapshot())->toBe($baselineResources);
        $after = hash('sha256', $central->table('migrations')->orderBy('id')->get()->toJson());
        $started = [];

        placementMigration32Run();

        expect($started)->toBe([]);
        expect(hash('sha256', $central->table('migrations')->orderBy('id')->get()->toJson()))->toBe($after);
        expect(Probe::snapshot())->toBe($baselineResources);
    } finally {
        $handles = [];
        $pdo = null;
        $fresh = null;
        $central->rollBack(0);
    }
    expect(Schema::connection('central')->hasColumn('tenants', 'server_id'))->toBeTrue();
    expect(hash('sha256', serialize($central->table('migrations')->orderBy('id')->get()->all())))->toBe($originalHistoryHash);
    expect(Probe::snapshot())->toBe($baselineResources);
});

it('preserves historical metadata when placement upgrade configuration is rejected', function (string $kind, string $class, string $message) {
    $tenant = $this->tenantFixtures->create();
    $central = DB::connection('central');
    expect($central->transactionLevel())->toBe(0);
    $before = Probe::snapshot();
    $registry = placementMigration32Registry();
    $originalHistory = hash('sha256', $central->table('migrations')->orderBy('id')->get()->toJson());
    $central->beginTransaction();
    try {
        placementMigration32Downgrade();
        $history = hash('sha256', $central->table('migrations')->orderBy('id')->get()->toJson());
        config(['tenant_servers.default' => 'secondary']);
        if ($kind === 'removed') {
            $servers = config('tenant_servers.servers');
            unset($servers['primary']);
            config(['tenant_servers.servers' => $servers]);
        } elseif ($kind === 'mismatch') {
            config(['tenant_servers.servers.primary.host' => 'different.example.invalid']);
        } else {
            config(['tenant_servers.servers.primary.driver' => 'mysql']);
        }
        $failure = null;
        try {
            placementMigration32Run();
        } catch (Throwable $exception) {
            $failure = $exception;
        }

        expect($failure)->toBeInstanceOf($class);
        expect($failure->getMessage())->toBe($message);
        expect($failure->getPrevious())->toBeNull();
        expect(Schema::connection('central')->hasColumn('tenants', 'server_id'))->toBeFalse();
        expect(placementMigration32Registry())->toBe($registry);
        expect(hash('sha256', $central->table('migrations')->orderBy('id')->get()->toJson()))->toBe($history);
        expect($central->table('migrations')->where('migration', placementMigration32Name())->count())->toBe(0);
    } finally {
        config(['tenant_servers' => $this->placementMigration32Configuration]);
        $central->rollBack(0);
    }
    expect(hash('sha256', $central->table('migrations')->orderBy('id')->get()->toJson()))->toBe($originalHistory);
    expect(Probe::snapshot())->toBe($before);
    expect($tenant->fresh()->serverId())->toBe('primary');
})->with([
    'removed historical ID' => ['removed', InvalidArgumentException::class, 'Tenant database server is not configured.'],
    'endpoint mismatch' => ['mismatch', LogicException::class, 'Tenant database server does not match the current connections.'],
    'invalid definition' => ['invalid', InvalidArgumentException::class, 'Invalid tenant database server configuration.'],
]);

it('rolls back partial schema and backfill changes when a later migration statement fails', function () {
    $this->tenantFixtures->create();
    $central = DB::connection('central');
    expect($central->transactionLevel())->toBe(0);
    $before = Probe::snapshot();
    $registry = placementMigration32Registry();
    $armed = false;
    DB::listen(function (QueryExecuted $event) use (&$armed): void {
        if ($armed && $event->connectionName === 'central'
            && str_contains($event->sql, 'ADD CONSTRAINT tenants_server_id_format_check')) {
            $armed = false;
            throw new RuntimeException('Step 32 late migration failure.');
        }
    });
    $central->beginTransaction();
    try {
        placementMigration32Downgrade();
        $history = hash('sha256', $central->table('migrations')->orderBy('id')->get()->toJson());
        $armed = true;
        $failure = null;
        try {
            placementMigration32Run();
        } catch (RuntimeException $exception) {
            $failure = $exception;
        }

        expect($armed)->toBeFalse();
        expect($failure)->toBeInstanceOf(RuntimeException::class);
        expect($failure->getMessage())->toBe('Step 32 late migration failure.');
        expect(Schema::connection('central')->hasColumn('tenants', 'server_id'))->toBeFalse();
        expect(placementMigration32Registry())->toBe($registry);
        expect(hash('sha256', $central->table('migrations')->orderBy('id')->get()->toJson()))->toBe($history);
        placementMigration32Run();
        expect(Probe::snapshot())->toBe($before);
    } finally {
        $armed = false;
        $central->rollBack(0);
    }
    expect(Probe::snapshot())->toBe($before);
});

it('requires explicit well formed server IDs even for inserts bypassing model events', function (bool $supply, mixed $value, string $sqlState) {
    $id = (string) Str::uuid();
    $values = ['id' => $id];
    if ($supply) {
        $values['server_id'] = $value;
    }
    $before = Probe::snapshot();
    $failure = null;
    try {
        DB::connection('central')->transaction(function () use ($values): void {
            DB::connection('central')->table('tenants')->insert($values);
        });
    } catch (QueryException $exception) {
        $failure = $exception;
    }

    expect($failure)->toBeInstanceOf(QueryException::class);
    expect($failure->errorInfo[0] ?? null)->toBe($sqlState);
    $this->assertDatabaseMissing('tenants', ['id' => $id], 'central');
    expect(Probe::snapshot())->toBe($before);
})->with([
    'omitted without default' => [false, null, '23502'],
    'explicit null' => [true, null, '23502'],
    'empty' => [true, '', '23514'],
    'uppercase' => [true, 'Primary', '23514'],
    'leading digit' => [true, '1primary', '23514'],
    'trailing whitespace' => [true, 'primary ', '23514'],
    'over maximum length' => [true, str_repeat('a', 64), '22001'],
]);
```

## 4. Maintain the navigation map after application

Do not edit `CODEBASE_MAP.json` while generating this guide. After applying the tests, add these exact repository-relative keys to its existing flat object, preserving every unaffected entry:

```json
{
  "plugins/islamdev/core/tests/Feature/Tenancy/Platform/TenantServerAssignmentTest.php": {
    "summary": "Tests explicit assignment validation, historical endpoint compatibility and redacted errors, physical placement persistence, required new assignments, immutable model/quiet/bulk writes, no fallback and provisioning integration."
  },
  "plugins/islamdev/core/tests/Feature/Tenancy/Platform/TenantServerAssignmentMigrationTest.php": {
    "summary": "Tests real-tenant placement upgrade and repeat safety, preserved central records and independent tenant database/login identities/history/contents, rejected and partially failed upgrade rollback, and required well-formed raw insert assignments."
  }
}
```

The snippet supplies entries to merge, not replacement contents for the map. Existing Step 31 entries match the affected responsibilities inspected for this guide; no unrelated map corrections are required. Validate the map after application:

```bash
python3 - <<'PYMAP'
import json
from pathlib import Path, PurePosixPath

def unique(pairs):
    result = {}
    for key, value in pairs:
        if key in result:
            raise ValueError(f'Duplicate JSON key: {key}')
        result[key] = value
    return result

mapping = json.loads(Path('CODEBASE_MAP.json').read_text(), object_pairs_hook=unique)
assert isinstance(mapping, dict)
for name, metadata in mapping.items():
    path = PurePosixPath(name)
    assert name and not path.is_absolute() and chr(92) not in name
    assert '..' not in path.parts and str(path) == name
    assert Path(name).is_file(), name
    assert isinstance(metadata, dict), name
print('PASS: map JSON, unique relative file keys, existing references and metadata objects')
PYMAP
```

## 5. Format and inspect

```bash
vendor/bin/pint --dirty --format agent
php -l plugins/islamdev/core/tests/Feature/Tenancy/Platform/TenantServerAssignmentTest.php
php -l plugins/islamdev/core/tests/Feature/Tenancy/Platform/TenantServerAssignmentMigrationTest.php
shasum -a 256 plugins/islamdev/core/tests/Fixtures/Queues/BeforeCore/LocalQueueProbe.php plugins/islamdev/core/tests/Fixtures/Queues/BeforeCore/QueueProbeJob.php
git diff --check
git status --short
```

The frozen hashes must remain `a51f9d47431bf32007557d7e5e21919845714f3bb3a450dc431ccee5c611173f` and `fd189756199b60f8f7859e982935ee09a8f822da96c0f33635a8df8a53b7a7e7`, respectively. Inspect formatter changes to existing dirty Step 31 files separately; preserve user changes. No temporary Artisan skeleton should remain under root `tests/Feature/`.

## 6. Run isolated serial verification

Run from the repository root after saving both tests and map entries. Use a fresh unique project so copied source cannot retain an older file. The inherited Compose stack supplies all database/Redis targets, marker files and actual testing environment. Never run these tests against development data, in parallel, or with weakened guards.

```bash
bash <<'BASH'
set -euo pipefail
npm ci
npm run build
step32_project="crownfalcon-step32-$(date +%s)-$$"
compose() {
    docker compose -p "${step32_project:?}" -f docker-compose.testing.yaml "$@"
}
cleanup() {
    result=$?
    trap - EXIT
    if [ "$result" -eq 0 ]; then
        compose down --volumes --remove-orphans
    else
        compose down --remove-orphans || true
        printf 'Retained isolated project %s for diagnosis. Later remove only its volumes with:\n' "$step32_project" >&2
        printf 'docker compose -p %s -f docker-compose.testing.yaml down --volumes --remove-orphans\n' "$step32_project" >&2
    fi
    exit "$result"
}
trap cleanup EXIT
printf 'Disposable project %s\n' "$step32_project"
compose config --quiet
compose up --build -d --wait --wait-timeout 240 app nginx worker-central worker-tenant
compose run --rm tests vendor/bin/pest --compact --fail-on-skipped \
    plugins/islamdev/core/tests/Feature/Tenancy/Platform/TenantServerAssignmentTest.php < /dev/null
compose run --rm tests vendor/bin/pest --compact --fail-on-skipped \
    plugins/islamdev/core/tests/Feature/Tenancy/Platform/TenantServerAssignmentMigrationTest.php < /dev/null
compose run --rm tests vendor/bin/pest --compact --fail-on-skipped \
    plugins/islamdev/core/tests/Feature/Tenancy/Platform/ConfigurationContractTest.php \
    plugins/islamdev/core/tests/Feature/Tenancy/Platform/TenantDatabaseServerResolverTest.php \
    plugins/islamdev/core/tests/Feature/Tenancy/Platform/TenantDatabaseServerConfigurationCacheTest.php \
    plugins/islamdev/core/tests/Feature/Tenancy/Platform/TenantServerAssignmentTest.php \
    plugins/islamdev/core/tests/Feature/Tenancy/Platform/TenantServerAssignmentMigrationTest.php \
    plugins/islamdev/core/tests/Feature/Tenancy/Provisioning \
    plugins/islamdev/core/tests/Feature/Tenancy/CentralMigrationCompatibilityTest.php \
    plugins/islamdev/core/tests/Feature/Tenancy/TenantMigrationScopeTest.php \
    plugins/islamdev/core/tests/Feature/Tenancy/Queues/QueueOwnershipTest.php < /dev/null
BASH
```

Expect every focused and combined run to exit zero without skips. Record actual test/assertion totals; commands in this guide are not passing evidence. The rollback tests require actual PostgreSQL DDL and real nested migration transactions; do not replace them with SQLite, mocked schemas or manually toggled success flags. Failed SQL assertions execute inside rollback-owning transaction closures so PostgreSQL's aborted-transaction state does not contaminate the next assertion. No server configuration is changed on disk or in the environment.

The migration tests intentionally call `down()` **only inside their isolated central outer transaction**, remove its history entry in the same transaction and run the real migration again. `finally` rolls the outer transaction back, restoring the original schema, trigger, data and history before inherited fixture cleanup. A query-listener failure after the real format-constraint statement proves partial schema/backfill changes roll back and the same migration can subsequently succeed. The fingerprint excludes only `server_id` when comparing legacy registry contents; full post-upgrade resource snapshots and unchanged historical migration rows remain asserted. Independent PDO reads and fresh restricted logins check real tenant contents, while OID checks detect database/login recreation. PostgreSQL sequence counters are not transactional and are not treated as preserved business data.

The inherited fixture owner records every created tenant and removes only its generated database/login/domain/registry resources during teardown. Configuration and trace INI settings are restored. No test creates a real second server or a new cleanup policy. A process kill cannot execute `finally`; the disposable-project teardown remains the recovery boundary. Never reuse a failed project's central schema for another test run.

After focused checks pass, run the complete serial suite/infrastructure check:

```bash
bash tests/Support/check-infrastructure.sh --skip-build
git diff --check
git status --short
```

This script creates its own project, checks fresh setup, persistence, worker/container recreation and failed-startup prevention, then runs `php artisan test --compact --fail-on-skipped`. It removes its disposable volumes on success and prints its exact cleanup command on failure. Do not append `--no-interaction` to a Pest or test command. No additional build is needed for this second project because the preceding build completed.

If the build cannot fetch its configured fonts, resolve network access and rerun it; do not change dependencies or remove font configuration. If tests fail, retain output and the exact disposable project name, diagnose, then use only that project's printed cleanup command. Do not prune global Docker resources. After any test edit, rerun that focused file, then the affected combined checks. Do not weaken assertions or silently expand Step 32 into application fixes; report a confirmed Step 31 defect for correction/review first.

## 7. Review handoff

Provide both new files in full, the map diff and `git status --short`; ordinary `git diff` omits untracked additions. Include focused, combined and complete serial results with actual totals and skips, build/formatter/syntax/whitespace output, frozen hashes and cleanup confirmation for both unique projects. Confirm no application/configuration/infrastructure/discovery edits, root skeletons or playground changes were made. Avoid configuration dumps, passwords, raw registry rows or cached PHP.

Acceptance requires permanent proof of deterministic primary backfill without relocating data, unchanged tenant and domain records/credentials, retained database/login identities and tenant history/contents, repeat migration safety, safe rollback after configuration or late-statement failures, explicit new placement, immutable assignment across model/quiet/bulk paths, and controlled removed/unsupported assignment failures without fallback. The paired behavior must still pass the existing provisioning, migration, configuration and isolation regressions.

Do not mark the pair complete or advance tracking documents merely because these instructions exist. Wait for the applied diff and verification review. Step 33's real two-server infrastructure is a separate subsequent request.
