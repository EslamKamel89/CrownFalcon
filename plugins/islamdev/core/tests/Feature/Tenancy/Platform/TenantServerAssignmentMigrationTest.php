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
