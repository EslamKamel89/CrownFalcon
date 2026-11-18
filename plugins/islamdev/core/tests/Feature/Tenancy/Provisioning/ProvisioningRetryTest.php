<?php

use Illuminate\Database\Events\QueryExecuted;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Str;
use IslamDev\Core\Tenancy\Models\Tenant;
use IslamDev\Core\Tenancy\Services\TenantProvisioner;
use IslamDev\Core\Tenancy\Services\TenantProvisioningFailed;
use IslamDev\Core\Tests\Helpers\ProvisioningProbe as Probe;
use Ramsey\Uuid\Uuid;
use Stancl\Tenancy\Events\CreatingDomain;

it('retries the same service after a phase failure without touching predating resources', function (string $stage, string $phase) {
    $survivor = $this->tenantFixtures->create();
    $survivorPdo = Probe::connect($survivor);
    $survivorPdo->exec("CREATE TABLE step28_survivor (marker text); INSERT INTO step28_survivor VALUES ('keep')");
    $candidate = Probe::reserve($this->tenantFixtures);
    $label = Probe::label();
    $path = Probe::migration();
    $service = app(TenantProvisioner::class);
    $armed = true;
    $failure = null;
    $pdo = null;

    try {
        if ($stage === 'role') {
            DB::connection('provisioning')->unprepared('CREATE ROLE "'.$candidate->tenancy_db_username.'"');
        } elseif ($stage === 'database') {
            DB::connection('provisioning')->unprepared('CREATE DATABASE "'.$candidate->tenancy_db_name.'"');
        }
        $before = Probe::snapshot();
        DB::listen(function (QueryExecuted $event) use ($stage, &$armed): void {
            if ($armed && $stage === 'vector' && $event->connectionName === 'provisioning_tenant'
                && str_contains($event->sql, 'CREATE EXTENSION')) {
                $armed = false;
                throw new RuntimeException('step28-secret-SQL vector failure');
            }
        });
        Event::listen(CreatingDomain::class, function () use ($stage, &$armed): void {
            if ($armed && $stage === 'registry') {
                $armed = false;
                throw new RuntimeException('step28-secret-SQL registry failure');
            }
        });
        config(['step8.fail_migration' => $stage === 'migration', 'step8.migration_entered' => false]);
        Str::createUuidsUsing(fn () => Uuid::fromString($candidate->id));

        try {
            $service->provision($label);
        } catch (TenantProvisioningFailed $exception) {
            $failure = $exception;
        }

        expect($failure)->toBeInstanceOf(TenantProvisioningFailed::class);
        expect($failure?->phase)->toBe($phase);
        expect($failure?->getPrevious())->toBeNull();
        expect($failure?->cleanupWarning)->toBeNull();
        expect($failure?->getMessage())->not->toContain('step28-secret-SQL', config('database.connections.provisioning.password'));
        expect(Probe::snapshot())->toBe($before);
        expect($survivorPdo->query('SELECT marker FROM step28_survivor')->fetchColumn())->toBe('keep');
        if ($stage === 'migration') {
            expect(config('step8.migration_entered'))->toBeTrue();
        }
        if (in_array($stage, ['vector', 'registry'], true)) {
            expect($armed)->toBeFalse();
        }
        Probe::assertCentralAndUnlocked($label);

        $armed = false;
        config(['step8.fail_migration' => false]);
        if ($stage === 'role') {
            DB::connection('provisioning')->unprepared('DROP ROLE "'.$candidate->tenancy_db_username.'"');
        } elseif ($stage === 'database') {
            DB::connection('provisioning')->unprepared('DROP DATABASE "'.$candidate->tenancy_db_name.'"');
        }

        $created = $service->provision($label);

        expect($created->created)->toBeTrue();
        expect($created->tenantId)->toBe($candidate->id);
        $tenant = Tenant::query()->findOrFail($created->tenantId);
        $this->assertDatabaseHas('domains', ['domain' => $label, 'tenant_id' => $candidate->id], 'central');
        $pdo = Probe::connect($tenant);
        expect($pdo->query('SELECT value FROM step8_probe WHERE id = 1')->fetchColumn())->toBe('preserve-me');
        $history = $pdo->query('SELECT * FROM migrations ORDER BY id')->fetchAll(PDO::FETCH_ASSOC);
        $createdSnapshot = Probe::snapshot();
        $reused = $service->provision($label);
        expect(get_object_vars($reused))->toBe([
            'tenantId' => $created->tenantId,
            'database' => $created->database,
            'created' => false,
        ]);
        expect(Probe::snapshot())->toBe($createdSnapshot);
        expect($pdo->query('SELECT * FROM migrations ORDER BY id')->fetchAll(PDO::FETCH_ASSOC))->toBe($history);
        expect($pdo->query('SELECT value FROM step8_probe WHERE id = 1')->fetchColumn())->toBe('preserve-me');
        expect($survivorPdo->query('SELECT marker FROM step28_survivor')->fetchColumn())->toBe('keep');
        Probe::assertCentralAndUnlocked($label);
    } finally {
        $armed = false;
        config(['step8.fail_migration' => false]);
        Str::createUuidsNormally();
        $pdo = null;
        $survivorPdo = null;
        try {
            $this->tenantFixtures->cleanup();
        } finally {
            if (is_file($path)) {
                unlink($path);
            }
        }
    }
})->with([
    'predating role' => ['role', 'role creation'],
    'predating database' => ['database', 'database creation'],
    'extension SQL executed then listener failed' => ['vector', 'vector setup'],
    'migration threw after schema/data SQL' => ['migration', 'tenant migrations'],
    'domain callback rolled registration back' => ['registry', 'registry write'],
]);

it('rejects an outer central transaction without disturbing it and permits a later call', function () {
    $candidate = Probe::reserve($this->tenantFixtures);
    $label = Probe::label();
    $service = app(TenantProvisioner::class);
    $central = DB::connection('central');
    $before = Probe::snapshot();
    $pdo = $central->getPdo();
    $failure = null;

    $central->beginTransaction();
    try {
        try {
            $service->provision($label);
        } catch (TenantProvisioningFailed $exception) {
            $failure = $exception;
        }
        expect($failure?->phase)->toBe('central context');
        expect($central->transactionLevel())->toBe(1);
        expect($central->getPdo())->toBe($pdo);
        expect($pdo->inTransaction())->toBeTrue();
        expect(Probe::snapshot())->toBe($before);
        expect(DB::getDefaultConnection())->toBe('central');
        expect(tenancy()->initialized)->toBeFalse();
    } finally {
        $central->rollBack();
    }

    try {
        Str::createUuidsUsing(fn () => Uuid::fromString($candidate->id));
        expect($service->provision($label)->tenantId)->toBe($candidate->id);
        Probe::assertCentralAndUnlocked($label);
    } finally {
        Str::createUuidsNormally();
    }
});

it('rejects reentry without resetting the active attempt or changing its caller context', function () {
    $candidate = Probe::reserve($this->tenantFixtures);
    $label = Probe::label();
    $service = app(TenantProvisioner::class);
    $armed = true;
    $failure = null;
    $samePdo = false;
    $sameContext = false;
    Event::listen(CreatingDomain::class, function () use ($service, $label, &$armed, &$failure, &$samePdo, &$sameContext): void {
        if (! $armed) {
            return;
        }
        $armed = false;
        $pdo = DB::connection('central')->getPdo();
        $level = DB::connection('central')->transactionLevel();
        try {
            $service->provision($label);
        } catch (TenantProvisioningFailed $exception) {
            $failure = $exception;
        }
        $samePdo = DB::connection('central')->getPdo() === $pdo;
        $sameContext = DB::getDefaultConnection() === 'central'
            && ! tenancy()->initialized && DB::connection('central')->transactionLevel() === $level;
    });

    try {
        Str::createUuidsUsing(fn () => Uuid::fromString($candidate->id));
        $created = $service->provision($label);
        expect($failure?->phase)->toBe('attempt context');
        expect($samePdo)->toBeTrue();
        expect($sameContext)->toBeTrue();
        expect($created->created)->toBeTrue();
        expect($created->tenantId)->toBe($candidate->id);
        $snapshot = Probe::snapshot();
        expect($service->provision($label)->created)->toBeFalse();
        expect(Probe::snapshot())->toBe($snapshot);
        Probe::assertCentralAndUnlocked($label);
    } finally {
        $armed = false;
        Str::createUuidsNormally();
    }
});
