<?php

use Illuminate\Database\Connection;
use Illuminate\Database\Events\ConnectionEstablished;
use Illuminate\Database\Events\QueryExecuted;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;
use IslamDev\Core\Tenancy\Models\Tenant;
use IslamDev\Core\Tenancy\Services\TenantProvisioner;
use IslamDev\Core\Tenancy\Services\TenantProvisioningFailed;
use IslamDev\Core\Tests\Helpers\ProvisioningProbe as Probe;
use IslamDev\Core\Tests\Helpers\TenantFixtures;
use IslamDev\Core\Tests\Helpers\TenantMigrationScopeProbe;
use Ramsey\Uuid\Uuid;
use Symfony\Component\Process\Process;

/** @return array{primary: PDO, secondary: PDO} */
function step36Administrators(): array
{
    require base_path('tests/bootstrap.php');

    $admins = [];
    foreach ([
        'primary' => ['postgres', '5432', 'postgres', getenv('POSTGRES_PASSWORD')],
        'secondary' => [
            getenv('TEST_SECONDARY_DB_HOST'),
            getenv('TEST_SECONDARY_DB_PORT'),
            getenv('TEST_SECONDARY_DB_USERNAME'),
            getenv('TEST_SECONDARY_DB_PASSWORD'),
        ],
    ] as $server => [$host, $port, $username, $password]) {
        try {
            $admins[$server] = new PDO(
                "pgsql:host={$host};port={$port};dbname=postgres;sslmode=disable;connect_timeout=3",
                $username,
                $password,
                [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION],
            );
        } catch (PDOException) {
            throw new RuntimeException("Required PostgreSQL fixture server is unavailable: {$server}.");
        }
    }

    $identityQuery = 'SELECT system_identifier::text FROM pg_control_system()';
    $primaryId = $admins['primary']->query($identityQuery)->fetchColumn();
    $secondaryId = $admins['secondary']->query($identityQuery)->fetchColumn();
    expect($primaryId)->toMatch('/\A[0-9]+\z/');
    expect($secondaryId)->toMatch('/\A[0-9]+\z/')->not->toBe($primaryId);

    return $admins;
}

/** @return array{databases: list<string>, roles: list<string>} */
function step36Catalog(PDO $administrator): array
{
    return [
        'databases' => $administrator->query('SELECT datname FROM pg_database ORDER BY datname')->fetchAll(PDO::FETCH_COLUMN),
        'roles' => $administrator->query('SELECT rolname FROM pg_roles ORDER BY rolname')->fetchAll(PDO::FETCH_COLUMN),
    ];
}

/** @return array{int, int} */
function step36ResourceCounts(PDO $administrator, Tenant $tenant): array
{
    $query = $administrator->prepare(
        'SELECT (SELECT count(*) FROM pg_database WHERE datname = ?) AS databases,
                (SELECT count(*) FROM pg_roles WHERE rolname = ?) AS roles',
    );
    $query->execute([$tenant->tenancy_db_name, $tenant->tenancy_db_username]);
    $counts = $query->fetch(PDO::FETCH_ASSOC);

    return [(int) $counts['databases'], (int) $counts['roles']];
}

/** @param array{primary: PDO, secondary: PDO} $admins */
function step36Reserve(TenantFixtures $fixtures, string $server, array $admins): Tenant
{
    $candidate = new Tenant;
    $candidate->id = (string) Str::uuid();
    $candidate->server_id = $server;
    $suffix = str_replace('-', '', $candidate->id);
    $candidate->tenancy_db_name = 'cf_t_'.$suffix;
    $candidate->tenancy_db_username = 'cf_u_'.$suffix;

    foreach ($admins as $administrator) {
        expect(step36ResourceCounts($administrator, $candidate))->toBe([0, 0]);
    }
    expect(Tenant::query()->whereKey($candidate->id)->exists())->toBeFalse();
    $fixtures->remember($candidate);

    return $candidate;
}

function step36WithCandidate(Tenant $candidate, Closure $operation): mixed
{
    Str::createUuidsUsing(fn () => Uuid::fromString($candidate->id));

    try {
        return $operation();
    } finally {
        Str::createUuidsNormally();
    }
}

function step36Restricted(Tenant $tenant): PDO
{
    $host = match ($tenant->server_id) {
        'primary' => 'postgres',
        'secondary' => getenv('TEST_SECONDARY_DB_HOST'),
        default => throw new RuntimeException('Unexpected placement for the restricted fixture connection.'),
    };
    $database = $tenant->tenancy_db_name;

    try {
        return new PDO(
            "pgsql:host={$host};port=5432;dbname={$database};sslmode=disable;connect_timeout=3",
            $tenant->tenancy_db_username,
            $tenant->tenancy_db_password,
            [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION],
        );
    } catch (PDOException) {
        throw new RuntimeException('Could not connect as the restricted fixture login.');
    }
}

/** @param list<Connection> $opened */
function step36ObserveConnections(array &$opened): void
{
    Event::listen(ConnectionEstablished::class, static function (ConnectionEstablished $event) use (&$opened): void {
        if (in_array($event->connection->getName(), ['provisioning_admin', 'provisioning_tenant', 'provisioning_restricted'], true)) {
            $opened[] = $event->connection;
        }
    });
}

/**
 * @param  list<Connection>  $opened
 * @param  list<string>  $expectedNames
 */
function step36AssertClosed(array $opened, array $expectedNames): void
{
    expect(array_map(fn (Connection $connection): string => $connection->getName(), $opened))->toBe($expectedNames);
    foreach ($opened as $connection) {
        expect($connection->getRawPdo())->toBeNull();
        expect($connection->getRawReadPdo())->toBeNull();
        expect(DB::getConnections())->not->toHaveKey($connection->getName());
    }
}

it('provisions and migrates only on the selected PostgreSQL server', function (string $server, string $other) {
    $admins = step36Administrators();
    $paths = new TenantMigrationScopeProbe;
    $opened = [];
    step36ObserveConnections($opened);

    try {
        $candidate = step36Reserve($this->tenantFixtures, $server, $admins);
        $label = Probe::label();
        $paths->migration('core', 'core');
        $paths->migration('eligible', 'extra');
        $paths->migration('ineligible', 'excluded');
        $paths->resolver->additionalByTenant[$candidate->id] = [$paths->path('eligible')];

        $exit = step36WithCandidate($candidate, fn (): int => Artisan::call('tenants:create-local', [
            'subdomain' => $label,
            '--server' => $server,
            '--no-interaction' => true,
        ]));

        expect($exit)->toBe(0, Artisan::output());
        $this->assertDatabaseHas('tenants', ['id' => $candidate->id, 'server_id' => $server], 'central');
        $this->assertDatabaseHas('domains', ['domain' => $label, 'tenant_id' => $candidate->id], 'central');
        expect(step36ResourceCounts($admins[$server], $candidate))->toBe([1, 1]);
        expect(step36ResourceCounts($admins[$other], $candidate))->toBe([0, 0]);
        step36AssertClosed($opened, ['provisioning_admin', 'provisioning_tenant', 'provisioning_restricted']);
        Probe::assertCentralAndUnlocked($label);

        $tenant = Tenant::query()->findOrFail($candidate->id);
        $pdo = step36Restricted($tenant);
        expect($pdo->query('SELECT current_user')->fetchColumn())->toBe($tenant->tenancy_db_username);
        $history = $pdo->query('SELECT migration FROM migrations ORDER BY id')->fetchAll(PDO::FETCH_COLUMN);
        expect($history)->toContain($paths->identity('core'), $paths->identity('extra'));
        expect($history)->not->toContain($paths->identity('excluded'));
        foreach (['core', 'extra'] as $name) {
            $table = $paths->table($name);
            expect($pdo->query('SELECT marker FROM '.$table)->fetchColumn())->toBe('preserve-me');
            $owner = $pdo->prepare('SELECT tableowner FROM pg_tables WHERE schemaname = ? AND tablename = ?');
            $owner->execute(['public', $table]);
            expect($owner->fetchColumn())->toBe($tenant->tenancy_db_username);
            expect(Schema::connection('central')->hasTable($table))->toBeFalse();
        }

        $paths->migration('eligible', 'pending');
        $opened = [];
        expect(fn () => app(TenantProvisioner::class)->provision($label, $server))
            ->toThrow(TenantProvisioningFailed::class, 'existing tenant health check');
        expect($pdo->query('SELECT migration FROM migrations ORDER BY id')->fetchAll(PDO::FETCH_COLUMN))->toBe($history);
        $pending = $pdo->prepare('SELECT to_regclass(?)');
        $pending->execute(['public.'.$paths->table('pending')]);
        expect($pending->fetchColumn())->toBeNull();
        step36AssertClosed($opened, ['provisioning_admin', 'provisioning_restricted']);
        Probe::assertCentralAndUnlocked($label);
    } finally {
        unset($pending, $owner, $pdo);
        $paths->cleanup();
    }
})->with([
    'primary' => ['primary', 'secondary'],
    'secondary' => ['secondary', 'primary'],
]);

it('uses the creation default and keeps stored placement on omitted and explicit retries', function () {
    $admins = step36Administrators();
    $candidate = step36Reserve($this->tenantFixtures, 'secondary', $admins);
    $label = Probe::label();
    $service = app(TenantProvisioner::class);
    $originalDefault = config('tenant_servers.default');
    $opened = [];
    step36ObserveConnections($opened);

    try {
        config(['tenant_servers.default' => 'secondary']);
        $created = step36WithCandidate($candidate, fn () => $service->provision($label));
        expect($created->created)->toBeTrue();
        expect($created->tenantId)->toBe($candidate->id);
        $this->assertDatabaseHas('tenants', ['id' => $candidate->id, 'server_id' => 'secondary'], 'central');
        expect(step36ResourceCounts($admins['secondary'], $candidate))->toBe([1, 1]);
        expect(step36ResourceCounts($admins['primary'], $candidate))->toBe([0, 0]);
        step36AssertClosed($opened, ['provisioning_admin', 'provisioning_tenant', 'provisioning_restricted']);
        $before = array_map('step36Catalog', $admins);
        $registry = Probe::snapshot();

        config(['tenant_servers.default' => 'primary']);
        foreach ([null, 'secondary'] as $selection) {
            $opened = [];
            $retry = $selection === null ? $service->provision($label) : $service->provision($label, $selection);

            expect($retry->created)->toBeFalse();
            expect($retry->tenantId)->toBe($created->tenantId);
            expect($retry->database)->toBe($created->database);
            step36AssertClosed($opened, ['provisioning_admin', 'provisioning_restricted']);
            Probe::assertCentralAndUnlocked($label);
        }

        $opened = [];
        expect(fn () => $service->provision($label, 'primary'))
            ->toThrow(TenantProvisioningFailed::class, 'server assignment');
        step36AssertClosed($opened, []);
        Probe::assertCentralAndUnlocked($label);
        expect(array_map('step36Catalog', $admins))->toBe($before);
        expect(Probe::snapshot())->toBe($registry);
    } finally {
        config(['tenant_servers.default' => $originalDefault]);
    }
});

it('rejects the losing server selection when two processes contend for one central label', function () {
    $admins = step36Administrators();
    $label = Probe::label();
    $candidates = [
        'primary' => step36Reserve($this->tenantFixtures, 'primary', $admins),
        'secondary' => step36Reserve($this->tenantFixtures, 'secondary', $admins),
    ];
    $before = array_map('step36Catalog', $admins);
    $central = DB::connection('central');
    $tenantCount = $central->table('tenants')->count();
    $domainCount = $central->table('domains')->count();
    $lock = Probe::connect();
    $children = [];
    $held = false;

    try {
        $lock->prepare('SELECT pg_advisory_lock(73401, hashtext(?))')->execute([$label]);
        $held = true;
        foreach ($candidates as $server => $candidate) {
            $child = new Process([
                PHP_BINARY,
                base_path('plugins/islamdev/core/tests/Fixtures/Tenancy/provision-service.php'),
                $label,
                $candidate->id,
                $server,
            ], base_path());
            $child->setTimeout(90);
            $child->start();
            $children[$server] = $child;
        }

        $waiters = $admins['primary']->prepare(<<<'SQL'
            SELECT count(*) FROM pg_locks
            WHERE locktype = 'advisory' AND classid = 73401::oid
              AND objid = (hashtext(?)::bigint & 4294967295)::oid AND objsubid = 2
              AND database = (SELECT oid FROM pg_database WHERE datname = 'crownfalcon_test')
              AND NOT granted
            SQL);
        $deadline = microtime(true) + 20;
        do {
            $waiters->execute([$label]);
            $waiting = (int) $waiters->fetchColumn();
            if ($waiting === 2) {
                break;
            }
            foreach ($children as $child) {
                expect($child->isRunning())->toBeTrue('A provisioning child exited before both reached the lock.');
            }
            usleep(50000);
        } while (microtime(true) < $deadline);

        expect($waiting)->toBe(2);
        expect(array_map('step36Catalog', $admins))->toBe($before);
        $unlock = $lock->prepare('SELECT CASE WHEN pg_advisory_unlock(73401, hashtext(?)) THEN 1 ELSE 0 END');
        $unlock->execute([$label]);
        expect((int) $unlock->fetchColumn())->toBe(1);
        $held = false;

        $results = [];
        $exits = [];
        foreach ($children as $server => $child) {
            $exits[$server] = $child->wait();
            $results[$server] = json_decode(trim($child->getOutput()), true, 512, JSON_THROW_ON_ERROR);
        }

        $domain = $central->table('domains')->where('domain', $label)->sole();
        $tenant = Tenant::query()->findOrFail($domain->tenant_id);
        $winner = $tenant->server_id;
        expect(array_keys($candidates))->toContain($winner);
        $loser = $winner === 'primary' ? 'secondary' : 'primary';
        expect($exits)->toBe(['primary' => $winner === 'primary' ? 0 : 1, 'secondary' => $winner === 'secondary' ? 0 : 1]);
        expect($results[$winner]['created'])->toBeTrue();
        expect($results[$winner]['tenantId'])->toBe($candidates[$winner]->id);
        expect($tenant->id)->toBe($candidates[$winner]->id);
        expect($results[$winner]['database'])->toBe($tenant->tenancy_db_name);
        expect($results[$winner]['connectionsOpened'])->toBe(['provisioning_admin', 'provisioning_tenant', 'provisioning_restricted']);
        expect($results[$loser]['phase'])->toBe('server assignment');
        expect($results[$loser]['connectionsOpened'])->toBe([]);
        foreach ($results as $result) {
            expect($result['central'])->toBeTrue();
            expect($result['connectionsClosed'])->toBeTrue();
        }
        expect($central->table('tenants')->count())->toBe($tenantCount + 1);
        expect($central->table('domains')->count())->toBe($domainCount + 1);
        $this->assertDatabaseMissing('tenants', ['id' => $candidates[$loser]->id], 'central');
        expect(step36Catalog($admins[$loser]))->toBe($before[$loser]);
        $after = step36Catalog($admins[$winner]);
        expect(array_values(array_diff($after['databases'], $before[$winner]['databases'])))->toBe([$tenant->tenancy_db_name]);
        expect(array_values(array_diff($after['roles'], $before[$winner]['roles'])))->toBe([$tenant->tenancy_db_username]);
        expect(array_diff($before[$winner]['databases'], $after['databases']))->toBe([]);
        expect(array_diff($before[$winner]['roles'], $after['roles']))->toBe([]);
        Probe::assertCentralAndUnlocked($label);
    } finally {
        try {
            foreach ($children as $child) {
                if ($child->isRunning()) {
                    $child->stop(2);
                }
            }
        } finally {
            unset($unlock);
            if ($held) {
                $lock->prepare('SELECT pg_advisory_unlock(73401, hashtext(?))')->execute([$label]);
            }
            $lock = null;
        }
    }
});

it('cleans the failed attempt on its selected server and preserves resources on both servers', function () {
    $admins = step36Administrators();
    $candidate = step36Reserve($this->tenantFixtures, 'secondary', $admins);
    $control = step36Reserve($this->tenantFixtures, 'secondary', $admins);
    $label = Probe::label();
    $controlLabel = Probe::label();
    $role = $candidate->tenancy_db_username;
    $database = $candidate->tenancy_db_name;
    $ownsPrimaryRole = false;
    $ownsPrimaryDatabase = false;
    $paths = new TenantMigrationScopeProbe;

    try {
        $service = app(TenantProvisioner::class);
        step36WithCandidate($control, fn () => $service->provision($controlLabel, 'secondary'));
        $admins['primary']->exec('CREATE ROLE "'.$role.'" NOLOGIN');
        $ownsPrimaryRole = true;
        $admins['primary']->exec('CREATE DATABASE "'.$database.'" OWNER "'.$role.'"');
        $ownsPrimaryDatabase = true;
        $paths->migration('eligible', 'fails', fails: true);
        $paths->resolver->additionalByTenant[$candidate->id] = [$paths->path('eligible')];
        $enteredMigration = false;
        $table = $paths->table('fails');
        Event::listen(QueryExecuted::class, static function (QueryExecuted $event) use ($table, &$enteredMigration): void {
            if ($event->connectionName === 'provisioning_restricted' && str_contains($event->sql, 'CREATE TABLE '.$table.' ')) {
                $enteredMigration = true;
            }
        });
        $opened = [];
        step36ObserveConnections($opened);
        $before = array_map('step36Catalog', $admins);
        $registry = Probe::snapshot();

        expect(fn () => step36WithCandidate($candidate, fn () => $service->provision($label, 'secondary')))
            ->toThrow(TenantProvisioningFailed::class, 'tenant migrations');

        expect($enteredMigration)->toBeTrue();
        step36AssertClosed($opened, ['provisioning_admin', 'provisioning_tenant', 'provisioning_restricted']);
        expect(step36ResourceCounts($admins['secondary'], $candidate))->toBe([0, 0]);
        expect(step36ResourceCounts($admins['primary'], $candidate))->toBe([1, 1]);
        expect(step36ResourceCounts($admins['secondary'], $control))->toBe([1, 1]);
        $this->assertDatabaseMissing('domains', ['domain' => $label], 'central');
        expect(array_map('step36Catalog', $admins))->toBe($before);
        expect(Probe::snapshot())->toBe($registry);
        Probe::assertCentralAndUnlocked($label);
    } finally {
        try {
            $paths->cleanup();
        } finally {
            try {
                if ($ownsPrimaryDatabase) {
                    $admins['primary']->exec('DROP DATABASE "'.$database.'"');
                }
            } finally {
                if ($ownsPrimaryRole) {
                    $admins['primary']->exec('DROP ROLE "'.$role.'"');
                }
            }
        }
    }
});
