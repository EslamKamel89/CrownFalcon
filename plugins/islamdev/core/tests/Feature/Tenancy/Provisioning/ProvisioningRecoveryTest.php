<?php

use Illuminate\Database\Events\QueryExecuted;
use Illuminate\Database\Events\TransactionCommitted;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Str;
use IslamDev\Core\Tenancy\Models\Tenant;
use IslamDev\Core\Tenancy\Services\TenantDatabaseServerResolver;
use IslamDev\Core\Tenancy\Services\TenantMigrationPaths;
use IslamDev\Core\Tenancy\Services\TenantProvisioner;
use IslamDev\Core\Tenancy\Services\TenantProvisioningFailed;
use IslamDev\Core\Tests\Helpers\ProvisioningProbe as Probe;
use Ramsey\Uuid\Uuid;
use Stancl\Tenancy\Events\CreatingDomain;

function provisioningRecoveryService(Closure $beforeRestore): TenantProvisioner
{
    return new class(app(TenantMigrationPaths::class), app(TenantDatabaseServerResolver::class), $beforeRestore) extends TenantProvisioner
    {
        public function __construct(
            TenantMigrationPaths $migrationPaths,
            TenantDatabaseServerResolver $servers,
            private Closure $beforeRestore,
        ) {
            parent::__construct($migrationPaths, $servers);
        }

        protected function restoreCentral(): void
        {
            ($this->beforeRestore)();
            parent::restoreCentral();
        }
    };
}

it('preserves a committed registration when reporting its failure and reconciles the next call', function (string $mode, string $warning) {
    $candidate = Probe::reserve($this->tenantFixtures);
    $label = Probe::label();
    $path = Probe::migration();
    $service = app(TenantProvisioner::class);
    $armed = true;
    $failure = null;
    $pdo = null;
    Event::listen(TransactionCommitted::class, function (TransactionCommitted $event) use ($mode, &$armed): void {
        if (! $armed || $event->connectionName !== 'central') {
            return;
        }
        $armed = false;
        if ($mode === 'lost session') {
            $row = $event->connection->selectOne('SELECT pg_backend_pid() AS pid, current_database() AS database');
            if ($row->database !== 'crownfalcon_test') {
                throw new RuntimeException('Unsafe backend termination target.');
            }
            $stopped = DB::connection('provisioning')->selectOne(
                'SELECT CASE WHEN pg_terminate_backend(?::integer) THEN 1 ELSE 0 END AS stopped',
                [(int) $row->pid],
            );
            expect((int) $stopped->stopped)->toBe(1);
        }
        throw new RuntimeException('step28-secret-SQL after commit');
    });

    try {
        Str::createUuidsUsing(fn () => Uuid::fromString($candidate->id));
        try {
            $service->provision($label);
        } catch (TenantProvisioningFailed $exception) {
            $failure = $exception;
        }
        expect($armed)->toBeFalse();
        expect($failure)->toBeInstanceOf(TenantProvisioningFailed::class);
        expect($failure?->phase)->toBe('registry write');
        expect($failure?->cleanupWarning)->toContain($warning);
        expect($failure?->getPrevious())->toBeNull();
        expect($failure?->getMessage())->not->toContain('step28-secret-SQL', config('tenant_servers.servers.primary.administrator.password'));
        expect(array_keys(DB::getConnections()))->not->toContain('provisioning_restricted', 'provisioning_tenant', 'provisioning_admin');
        Probe::assertCentralAndUnlocked($label);
        $this->assertDatabaseHas('domains', ['domain' => $label, 'tenant_id' => $candidate->id], 'central');
        $tenant = Tenant::query()->findOrFail($candidate->id);
        $pdo = Probe::connect($tenant);
        expect($pdo->query('SELECT value FROM step8_probe WHERE id = 1')->fetchColumn())->toBe('preserve-me');
        $history = $pdo->query('SELECT * FROM migrations ORDER BY id')->fetchAll(PDO::FETCH_ASSOC);
        $beforeRetry = Probe::snapshot();

        $result = $service->provision($label);

        expect(get_object_vars($result))->toBe([
            'tenantId' => $candidate->id,
            'database' => $candidate->tenancy_db_name,
            'created' => false,
        ]);
        expect(Probe::snapshot())->toBe($beforeRetry);
        expect($pdo->query('SELECT * FROM migrations ORDER BY id')->fetchAll(PDO::FETCH_ASSOC))->toBe($history);
        expect($pdo->query('SELECT value FROM step8_probe WHERE id = 1')->fetchColumn())->toBe('preserve-me');
        Probe::assertCentralAndUnlocked($label);
    } finally {
        $armed = false;
        Str::createUuidsNormally();
        $pdo = null;
        try {
            $this->tenantFixtures->cleanup();
        } finally {
            if (is_file($path)) {
                unlink($path);
            }
        }
    }
})->with([
    'callback failure after commit' => ['callback', 'Registration exists'],
    'uncertain registry after own central session is lost' => ['lost session', 'Registry outcome is uncertain'],
]);

it('keeps the migration failure phase when restoration also fails and retries restoration before unlock', function () {
    $candidate = Probe::reserve($this->tenantFixtures);
    $label = Probe::label();
    $path = Probe::migration();
    $before = Probe::snapshot();
    $armed = true;
    $failure = null;
    $service = provisioningRecoveryService(function () use (&$armed): void {
        if ($armed) {
            $armed = false;
            throw new RuntimeException('step28-secret-SQL restoration failure');
        }
    });

    try {
        Str::createUuidsUsing(fn () => Uuid::fromString($candidate->id));
        config(['step8.fail_migration' => true]);
        try {
            $service->provision($label);
        } catch (TenantProvisioningFailed $exception) {
            $failure = $exception;
        }
        expect($armed)->toBeFalse();
        expect($failure?->phase)->toBe('tenant migrations');
        expect($failure?->cleanupWarning)->toContain('restoration');
        expect($failure?->getPrevious())->toBeNull();
        expect($failure?->cleanupWarning)->not->toContain('step28-secret-SQL');
        expect(array_keys(DB::getConnections()))->not->toContain('provisioning_restricted', 'provisioning_tenant', 'provisioning_admin');
        expect(Probe::snapshot())->toBe($before);
        Probe::assertCentralAndUnlocked($label);
        config(['step8.fail_migration' => false]);
        expect($service->provision($label)->created)->toBeTrue();
        Probe::assertCentralAndUnlocked($label);
    } finally {
        $armed = false;
        config(['step8.fail_migration' => false]);
        Str::createUuidsNormally();
        try {
            $this->tenantFixtures->cleanup();
        } finally {
            if (is_file($path)) {
                unlink($path);
            }
        }
    }
});

it('reports a final teardown phase without deleting a successfully registered tenant', function (string $mode, string $phase) {
    $candidate = Probe::reserve($this->tenantFixtures);
    $label = Probe::label();
    $armed = true;
    $failRestoring = false;
    $failure = null;
    Event::listen(TransactionCommitted::class, function (TransactionCommitted $event) use ($label, $mode, &$armed, &$failRestoring): void {
        if (! $armed || $event->connectionName !== 'central') {
            return;
        }
        $armed = false;
        if ($mode === 'restoration') {
            $failRestoring = true;
        } else {
            $statement = $event->connection->getPdo()->prepare(
                'SELECT CASE WHEN pg_advisory_unlock(73401, hashtext(?)) THEN 1 ELSE 0 END'
            );
            $statement->execute([$label]);
            expect((int) $statement->fetchColumn())->toBe(1);
        }
    });
    $service = provisioningRecoveryService(function () use (&$failRestoring): void {
        if ($failRestoring) {
            $failRestoring = false;
            throw new RuntimeException('step28-secret-SQL final restoration failure');
        }
    });

    try {
        Str::createUuidsUsing(fn () => Uuid::fromString($candidate->id));
        try {
            $service->provision($label);
        } catch (TenantProvisioningFailed $exception) {
            $failure = $exception;
        }
        expect($armed)->toBeFalse();
        expect($failRestoring)->toBeFalse();
        expect($failure?->phase)->toBe($phase);
        expect($failure?->cleanupWarning)->toContain($phase);
        expect($failure?->getPrevious())->toBeNull();
        expect(array_keys(DB::getConnections()))->not->toContain('provisioning_restricted', 'provisioning_tenant', 'provisioning_admin');
        Probe::assertCentralAndUnlocked($label);
        $this->assertDatabaseHas('domains', ['domain' => $label, 'tenant_id' => $candidate->id], 'central');
        $snapshot = Probe::snapshot();
        expect($service->provision($label)->created)->toBeFalse();
        expect(Probe::snapshot())->toBe($snapshot);
        Probe::assertCentralAndUnlocked($label);
    } finally {
        $armed = false;
        $failRestoring = false;
        Str::createUuidsNormally();
    }
})->with([
    'restoration failed after registration' => ['restoration', 'central restoration'],
    'lock unexpectedly released before final unlock' => ['unlock', 'label unlock'],
]);

it('preserves an owned database and login when cleanup is blocked and does not sweep them on retry', function () {
    $candidate = Probe::reserve($this->tenantFixtures);
    $label = Probe::label();
    $service = app(TenantProvisioner::class);
    $before = Probe::snapshot();
    $blocker = null;
    $armed = true;
    $failure = null;
    $originalPassword = config('tenant_servers.servers.primary.administrator.password');
    DB::listen(function (QueryExecuted $event) use ($candidate, &$armed, &$blocker): void {
        if (! $armed || $event->connectionName !== 'provisioning_tenant' || ! str_contains($event->sql, 'CREATE EXTENSION')) {
            return;
        }
        $armed = false;
        $c = config('database.connections.provisioning');
        $blocker = new PDO(
            "pgsql:host={$c['host']};port={$c['port']};dbname={$candidate->tenancy_db_name};sslmode={$c['sslmode']};connect_timeout=5",
            $c['username'], $c['password'], [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION],
        );
        throw new RuntimeException('step28-secret-SQL vector failure with active connection');
    });

    try {
        Str::createUuidsUsing(fn () => Uuid::fromString($candidate->id));
        try {
            $service->provision($label);
        } catch (TenantProvisioningFailed $exception) {
            $failure = $exception;
        }
        expect($armed)->toBeFalse();
        expect($failure?->phase)->toBe('vector setup');
        expect($failure?->cleanupWarning)->toContain('Cleanup incomplete', $candidate->tenancy_db_name, $candidate->tenancy_db_username);
        expect($failure?->cleanupWarning)->not->toContain('step28-secret-SQL', $originalPassword);
        expect($failure?->getPrevious())->toBeNull();
        Probe::assertCentralAndUnlocked($label);
        $leftovers = Probe::snapshot();
        expect($leftovers['tenants'])->toBe($before['tenants']);
        expect($leftovers['domains'])->toBe($before['domains']);
        expect(array_values(array_diff($leftovers['databases'], $before['databases'])))->toBe([$candidate->tenancy_db_name]);
        expect(array_values(array_diff($leftovers['roles'], $before['roles'])))->toBe([$candidate->tenancy_db_username]);
        $blocker = null;

        Str::createUuidsNormally();
        $next = Probe::reserve($this->tenantFixtures);
        Str::createUuidsUsing(fn () => Uuid::fromString($next->id));
        $result = $service->provision($label);
        expect($result->created)->toBeTrue();
        expect($result->tenantId)->toBe($next->id);
        $afterRetry = Probe::snapshot();
        expect($afterRetry['databases'])->toContain($candidate->tenancy_db_name, $next->tenancy_db_name);
        expect($afterRetry['roles'])->toContain($candidate->tenancy_db_username, $next->tenancy_db_username);
        $this->assertDatabaseMissing('tenants', ['id' => $candidate->id], 'central');
        $this->assertDatabaseHas('domains', ['domain' => $label, 'tenant_id' => $next->id], 'central');

        config(['tenant_servers.servers.primary.administrator.password' => '']);
        $freshFailure = null;
        try {
            $service->provision($label);
        } catch (TenantProvisioningFailed $exception) {
            $freshFailure = $exception;
        }
        expect($freshFailure?->phase)->toBe('configuration');
        expect($freshFailure?->cleanupWarning)->toBeNull();
        config(['tenant_servers.servers.primary.administrator.password' => $originalPassword]);
        expect(Probe::snapshot())->toBe($afterRetry);
        Probe::assertCentralAndUnlocked($label);
    } finally {
        $armed = false;
        $blocker = null;
        config(['tenant_servers.servers.primary.administrator.password' => $originalPassword]);
        Str::createUuidsNormally();
        $this->tenantFixtures->cleanup();
    }
});

it('warns only about the owned login when the database was removed but a role dependency prevents cleanup', function () {
    $survivor = $this->tenantFixtures->create();
    $c = config('database.connections.provisioning');
    $survivorAdmin = new PDO(
        "pgsql:host={$c['host']};port={$c['port']};dbname={$survivor->tenancy_db_name};sslmode={$c['sslmode']};connect_timeout=5",
        $c['username'], $c['password'], [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION],
    );
    $survivorAdmin->exec("CREATE TABLE step28_dependency (marker text); INSERT INTO step28_dependency VALUES ('keep')");
    $candidate = Probe::reserve($this->tenantFixtures);
    $label = Probe::label();
    $before = Probe::snapshot();
    $armed = true;
    $failure = null;
    Event::listen(CreatingDomain::class, function () use ($candidate, &$survivorAdmin, &$armed): void {
        if ($armed) {
            $armed = false;
            $survivorAdmin->exec('ALTER TABLE step28_dependency OWNER TO "'.$candidate->tenancy_db_username.'"');
            throw new RuntimeException('step28-secret-SQL registry failure with dependency');
        }
    });

    try {
        Str::createUuidsUsing(fn () => Uuid::fromString($candidate->id));
        try {
            app(TenantProvisioner::class)->provision($label);
        } catch (TenantProvisioningFailed $exception) {
            $failure = $exception;
        }
        expect($armed)->toBeFalse();
        expect($failure?->phase)->toBe('registry write');
        expect($failure?->cleanupWarning)->toContain('Cleanup incomplete', 'role '.$candidate->tenancy_db_username);
        expect($failure?->cleanupWarning)->not->toContain($candidate->tenancy_db_name, 'step28-secret-SQL');
        $after = Probe::snapshot();
        expect($after['databases'])->toBe($before['databases']);
        expect($after['tenants'])->toBe($before['tenants']);
        expect($after['domains'])->toBe($before['domains']);
        expect(array_values(array_diff($after['roles'], $before['roles'])))->toBe([$candidate->tenancy_db_username]);
        expect($survivorAdmin->query('SELECT marker FROM step28_dependency')->fetchColumn())->toBe('keep');
        Probe::assertCentralAndUnlocked($label);
    } finally {
        $armed = false;
        Str::createUuidsNormally();
        try {
            $survivorAdmin->exec('ALTER TABLE step28_dependency OWNER TO "'.$survivor->tenancy_db_username.'"');
        } finally {
            $survivorAdmin = null;
            $this->tenantFixtures->cleanup();
        }
    }
});
