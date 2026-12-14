# Step 28 — Test provisioning retries, concurrency, and cleanup

Manual implementation instructions only. Step 27 is accepted. Create the four files below and update their navigation entries plus the missing existing Probe entry; do not change application code, existing tests/helpers, discovery, dependencies or infrastructure. This guide does not complete Step 28 or advance tracking documents.

## 1. Preparation

Work from `/Users/eslamkamel/Documents/my_projects/livewire/CrownFalcon`. Preserve existing changes. Confirm versions before applying:

```bash
git status --short
composer show laravel/framework
composer show stancl/tenancy
composer show pestphp/pest
composer show symfony/process
composer show laravel/pint
```

Inspected baseline: Laravel 13.30.1, Pest 5.1.3; Step 27 service and Step 26 helpers/tests are present. `.ai/rules` is absent. Boost documentation was consulted for transaction events and Pest datasets. Existing command failure/concurrency tests remain unchanged: the new tests exercise direct-service contracts and state reuse, not another command rendering matrix. All database and subprocess activity runs on the isolated Docker stack, serially, through the existing safety bootstrap. Real connections and lifecycle/query listeners deliberately inject failures; event fakes would bypass the behavior under test.

Navigation discrepancy: the existing `ProvisioningProbe.php` helper is absent from the map. Its actual source was inspected directly. The map command below adds its concise responsibility alongside the four new files without changing that helper.

Create the new test skeletons with Artisan, then move and replace them with the complete contents below. Stop if a destination already exists; compare rather than overwrite user work. The fixture is a permanent subprocess test entry point, not temporary diagnostic PHP.

```bash
php artisan make:test --help --no-interaction
bash <<'BASH'
set -euo pipefail
for name in ProvisioningRetryTest ProvisioningRecoveryTest ProvisioningServiceConcurrencyTest; do
    test ! -e "tests/Feature/$name.php"
    test ! -e "plugins/islamdev/core/tests/Feature/Tenancy/Provisioning/$name.php"
    php artisan make:test --pest "$name" --no-interaction
    mv "tests/Feature/$name.php" "plugins/islamdev/core/tests/Feature/Tenancy/Provisioning/$name.php"
done
test ! -e plugins/islamdev/core/tests/Fixtures/Tenancy/provision-service.php
mkdir -p plugins/islamdev/core/tests/Fixtures/Tenancy
BASH
```

## 2. Replace the generated `plugins/islamdev/core/tests/Feature/Tenancy/Provisioning/ProvisioningRetryTest.php` completely

```php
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
```

## 3. Replace the generated `plugins/islamdev/core/tests/Feature/Tenancy/Provisioning/ProvisioningRecoveryTest.php` completely

```php
<?php

use Illuminate\Database\Events\QueryExecuted;
use Illuminate\Database\Events\TransactionCommitted;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Str;
use IslamDev\Core\Tenancy\Models\Tenant;
use IslamDev\Core\Tenancy\Services\TenantProvisioner;
use IslamDev\Core\Tenancy\Services\TenantProvisioningFailed;
use IslamDev\Core\Tests\Helpers\ProvisioningProbe as Probe;
use Ramsey\Uuid\Uuid;
use Stancl\Tenancy\Events\CreatingDomain;
use Stancl\Tenancy\Events\EndingTenancy;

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
        expect($failure?->getMessage())->not->toContain('step28-secret-SQL', config('database.connections.provisioning.password'));
        expect(array_keys(DB::getConnections()))->not->toContain('tenant', 'provisioning_tenant', 'provisioning');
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
    $service = app(TenantProvisioner::class);
    $before = Probe::snapshot();
    $armed = true;
    $failure = null;
    Event::listen(EndingTenancy::class, function () use (&$armed): void {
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
        expect(array_keys(DB::getConnections()))->not->toContain('tenant', 'provisioning_tenant', 'provisioning');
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
    $service = app(TenantProvisioner::class);
    $armed = true;
    $failEnding = false;
    $failure = null;
    Event::listen(TransactionCommitted::class, function (TransactionCommitted $event) use ($label, $mode, &$armed, &$failEnding): void {
        if (! $armed || $event->connectionName !== 'central') {
            return;
        }
        $armed = false;
        if ($mode === 'restoration') {
            $failEnding = true;
        } else {
            $statement = $event->connection->getPdo()->prepare(
                'SELECT CASE WHEN pg_advisory_unlock(73401, hashtext(?)) THEN 1 ELSE 0 END'
            );
            $statement->execute([$label]);
            expect((int) $statement->fetchColumn())->toBe(1);
        }
    });
    Event::listen(EndingTenancy::class, function () use (&$failEnding): void {
        if ($failEnding) {
            $failEnding = false;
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
        expect($failEnding)->toBeFalse();
        expect($failure?->phase)->toBe($phase);
        expect($failure?->cleanupWarning)->toContain($phase);
        expect($failure?->getPrevious())->toBeNull();
        expect(array_keys(DB::getConnections()))->not->toContain('tenant', 'provisioning_tenant', 'provisioning');
        Probe::assertCentralAndUnlocked($label);
        $this->assertDatabaseHas('domains', ['domain' => $label, 'tenant_id' => $candidate->id], 'central');
        $snapshot = Probe::snapshot();
        expect($service->provision($label)->created)->toBeFalse();
        expect(Probe::snapshot())->toBe($snapshot);
        Probe::assertCentralAndUnlocked($label);
    } finally {
        $armed = false;
        $failEnding = false;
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
    $originalPassword = config('database.connections.provisioning.password');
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

        config(['database.connections.provisioning.password' => '']);
        $freshFailure = null;
        try {
            $service->provision($label);
        } catch (TenantProvisioningFailed $exception) {
            $freshFailure = $exception;
        }
        expect($freshFailure?->phase)->toBe('configuration');
        expect($freshFailure?->cleanupWarning)->toBeNull();
        config(['database.connections.provisioning.password' => $originalPassword]);
        expect(Probe::snapshot())->toBe($afterRetry);
        Probe::assertCentralAndUnlocked($label);
    } finally {
        $armed = false;
        $blocker = null;
        config(['database.connections.provisioning.password' => $originalPassword]);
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
```

## 4. Create `plugins/islamdev/core/tests/Fixtures/Tenancy/provision-service.php`

```php
<?php

use Illuminate\Contracts\Http\Kernel;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use IslamDev\Core\Tenancy\Services\TenantProvisioner;
use IslamDev\Core\Tenancy\Services\TenantProvisioningFailed;
use Ramsey\Uuid\Uuid;

$root = dirname(__DIR__, 6);
require $root.'/tests/bootstrap.php';
$app = require $root.'/bootstrap/app.php';
$app->make(Kernel::class)->bootstrap();

if (count($argv) !== 3 || ! Str::isUuid($argv[2]) || ! app()->environment('testing')
    || DB::getDefaultConnection() !== 'central'
    || config('database.connections.central.host') !== 'postgres'
    || config('database.connections.central.database') !== 'crownfalcon_test'
    || config('database.connections.provisioning.host') !== 'postgres'
    || filled(config('database.connections.central.url'))) {
    throw new RuntimeException('Invalid isolated provisioning subprocess context.');
}

$status = 0;
try {
    Str::createUuidsUsing(fn () => Uuid::fromString($argv[2]));
    $result = app(TenantProvisioner::class)->provision($argv[1]);
    $output = [
        'tenantId' => $result->tenantId,
        'database' => $result->database,
        'created' => $result->created,
        'central' => ! tenancy()->initialized && DB::getDefaultConnection() === 'central',
        'connectionsClosed' => array_intersect(
            ['tenant', 'provisioning_tenant', 'provisioning'], array_keys(DB::getConnections()),
        ) === [],
    ];
} catch (TenantProvisioningFailed $exception) {
    $status = 1;
    $output = ['phase' => $exception->phase, 'message' => $exception->getMessage(), 'warning' => $exception->cleanupWarning];
} catch (Throwable) {
    $status = 1;
    $output = ['message' => 'Provisioning subprocess failed before returning a safe result.'];
} finally {
    Str::createUuidsNormally();
}

echo json_encode($output, JSON_THROW_ON_ERROR).PHP_EOL;
exit($status);
```

## 5. Replace the generated `plugins/islamdev/core/tests/Feature/Tenancy/Provisioning/ProvisioningServiceConcurrencyTest.php` completely

```php
<?php

use Illuminate\Support\Facades\DB;
use IslamDev\Core\Tenancy\Services\TenantProvisioner;
use IslamDev\Core\Tests\Helpers\ProvisioningProbe as Probe;
use Stancl\Tenancy\Database\Models\Domain;
use Symfony\Component\Process\Process;

it('serializes two direct-service processes into one migrated tenant and one reusable result', function () {
    $label = Probe::label();
    $candidates = [Probe::reserve($this->tenantFixtures), Probe::reserve($this->tenantFixtures)];
    $before = Probe::snapshot();
    $tenantCount = DB::connection('central')->table('tenants')->count();
    $domainCount = DB::connection('central')->table('domains')->count();
    $path = Probe::migration();
    $lock = Probe::connect();
    $children = [];
    $released = false;
    $acquired = false;
    $pdo = null;

    try {
        $lock->prepare('SELECT pg_advisory_lock(73401, hashtext(?))')->execute([$label]);
        $acquired = true;
        foreach ($candidates as $candidate) {
            $child = new Process([
                PHP_BINARY,
                base_path('plugins/islamdev/core/tests/Fixtures/Tenancy/provision-service.php'),
                $label,
                $candidate->id,
            ], base_path());
            $child->setTimeout(90);
            $child->start();
            $children[] = $child;
        }
        $deadline = microtime(true) + 20;
        $waiting = 0;
        do {
            $waiting = (int) DB::connection('provisioning')->selectOne(
                "SELECT count(*) AS total FROM pg_locks WHERE locktype = 'advisory' AND classid = 73401::oid AND objid = (hashtext(?)::bigint & 4294967295)::oid AND objsubid = 2 AND database = (SELECT oid FROM pg_database WHERE datname = 'crownfalcon_test') AND NOT granted",
                [$label],
            )->total;
            if ($waiting === 2) {
                break;
            }
            foreach ($children as $child) {
                expect($child->isRunning())->toBeTrue($child->getOutput().$child->getErrorOutput());
            }
            usleep(50000);
        } while (microtime(true) < $deadline);
        expect($waiting)->toBe(2);
        $lock->prepare('SELECT pg_advisory_unlock(73401, hashtext(?))')->execute([$label]);
        $released = true;
        $results = [];
        foreach ($children as $child) {
            expect($child->wait())->toBe(0, $child->getOutput().$child->getErrorOutput());
            $results[] = json_decode(trim($child->getOutput()), true, 512, JSON_THROW_ON_ERROR);
        }

        $flags = array_column($results, 'created');
        sort($flags);
        expect($flags)->toBe([false, true]);
        expect($results[0]['tenantId'])->toBe($results[1]['tenantId']);
        expect($results[0]['database'])->toBe($results[1]['database']);
        foreach ($results as $result) {
            expect($result['central'])->toBeTrue();
            expect($result['connectionsClosed'])->toBeTrue();
        }
        expect([$candidates[0]->id, $candidates[1]->id])->toContain($results[0]['tenantId']);
        $domains = Domain::query()->where('domain', $label)->get();
        expect($domains)->toHaveCount(1);
        $tenant = $domains->first()->tenant;
        expect($tenant->id)->toBe($results[0]['tenantId']);
        expect(DB::connection('central')->table('tenants')->count())->toBe($tenantCount + 1);
        expect(DB::connection('central')->table('domains')->count())->toBe($domainCount + 1);
        $after = Probe::snapshot();
        expect(array_values(array_diff($after['databases'], $before['databases'])))->toBe([$tenant->tenancy_db_name]);
        expect(array_values(array_diff($after['roles'], $before['roles'])))->toBe([$tenant->tenancy_db_username]);
        $pdo = Probe::connect($tenant);
        expect($pdo->query('SELECT value FROM step8_probe WHERE id = 1')->fetchColumn())->toBe('preserve-me');
        $statement = $pdo->prepare('SELECT count(*) FROM migrations WHERE migration = ?');
        $statement->execute([pathinfo($path, PATHINFO_FILENAME)]);
        expect((int) $statement->fetchColumn())->toBe(1);
        $history = $pdo->query('SELECT * FROM migrations ORDER BY id')->fetchAll(PDO::FETCH_ASSOC);
        $retry = app(TenantProvisioner::class)->provision($label);
        expect($retry->created)->toBeFalse();
        expect($retry->tenantId)->toBe($tenant->id);
        expect(Probe::snapshot())->toBe($after);
        expect($pdo->query('SELECT * FROM migrations ORDER BY id')->fetchAll(PDO::FETCH_ASSOC))->toBe($history);
        Probe::assertCentralAndUnlocked($label);
    } finally {
        $pdo = null;
        try {
            foreach ($children as $child) {
                if ($child->isRunning()) {
                    $child->stop(2);
                }
            }
        } finally {
            try {
                if ($acquired && ! $released) {
                    $lock->prepare('SELECT pg_advisory_unlock(73401, hashtext(?))')->execute([$label]);
                }
            } finally {
                $lock = null;
                try {
                    $this->tenantFixtures->cleanup();
                } finally {
                    if (is_file($path)) {
                        unlink($path);
                    }
                }
            }
        }
    }
    expect(Probe::snapshot())->toBe($before);
});
```

Both subprocess candidate identities are reserved for cleanup **before** either process starts. No arbitrary existing registration is adopted during teardown. The parent deliberately holds the label lock until PostgreSQL reports two waiting backends, then releases it. Real polling is required here; sleeps are bounded coordination rather than simulated timing. If child output is polluted, retain the output and diagnose instead of accepting a partial JSON fragment.

## 6. Maintain `CODEBASE_MAP.json`

After saving all four files, run this exact update. The three Pest files and executable fixture have no named class/function declarations; concise responsibility entries are sufficient. The existing Probe entry records its existing public API. Preserve unrelated entries and do not record completion/test outcomes in the map.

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
    'plugins/islamdev/core/tests/Feature/Tenancy/Provisioning/ProvisioningRetryTest.php': {
        'summary': 'Tests same-instance failure/retry across creation, extension, migration and registry phases, predating-resource preservation, transaction rejection and reentry.'
    },
    'plugins/islamdev/core/tests/Feature/Tenancy/Provisioning/ProvisioningRecoveryTest.php': {
        'summary': 'Tests committed and uncertain registry preservation, primary and teardown failure phases, blocked database/role cleanup, safe warnings and attempt-state reset.'
    },
    'plugins/islamdev/core/tests/Feature/Tenancy/Provisioning/ProvisioningServiceConcurrencyTest.php': {
        'summary': 'Coordinates two real direct-service processes behind one label lock and verifies one migrated registration, safe reuse, closed connections and owned cleanup.'
    },
    'plugins/islamdev/core/tests/Fixtures/Tenancy/provision-service.php': {
        'summary': 'Guarded subprocess fixture invoking the real provisioning service with a reserved UUID and returning safe JSON result/context information.'
    },
    'plugins/islamdev/core/tests/Helpers/ProvisioningProbe.php': {
        'summary': 'Provides provisioning labels, owned candidates, registry/resource snapshots, isolated connections, lock/context assertions, command attempts and temporary migration fixtures.',
        'namespace': 'IslamDev\\Core\\Tests\\Helpers',
        'classes': [{
            'name': 'ProvisioningProbe', 'kind': 'class', 'final': True,
            'methods': [
                {'name': 'label', 'visibility': 'public', 'static': True, 'returns': 'string'},
                {'name': 'snapshot', 'visibility': 'public', 'static': True, 'returns': 'array'},
                {'name': 'connect', 'visibility': 'public', 'static': True,
                 'parameters': [{'name': 'tenant', 'type': '?Tenant', 'optional': True, 'default': 'null'},
                                {'name': 'database', 'type': '?string', 'optional': True, 'default': 'null'}], 'returns': 'PDO'},
                {'name': 'assertCentralAndUnlocked', 'visibility': 'public', 'static': True,
                 'parameters': [{'name': 'label', 'type': 'string'}], 'returns': 'void'},
                {'name': 'reserve', 'visibility': 'public', 'static': True,
                 'parameters': [{'name': 'fixtures', 'type': 'TenantFixtures'}], 'returns': 'Tenant'},
                {'name': 'attempt', 'visibility': 'public', 'static': True,
                 'parameters': [{'name': 'label', 'type': 'string'},
                                {'name': 'candidate', 'type': '?Tenant', 'optional': True, 'default': 'null'}], 'returns': 'int'},
                {'name': 'migration', 'visibility': 'public', 'static': True, 'returns': 'string'},
            ],
        }],
    },
}
for file, entry in updates.items():
    metadata[file] = {**metadata.get(file, {}), **entry}
for file, entry in metadata.items():
    relative = PurePosixPath(file)
    if (relative.is_absolute() or '..' in relative.parts or chr(92) in file
            or str(relative) != file or not isinstance(entry, dict) or not Path(file).is_file()):
        raise ValueError(f'Invalid map entry: {file}')
path.write_text(json.dumps(metadata, ensure_ascii=False, indent=2) + chr(10))
print('Five navigation entries updated; map validated.')
PYTHON
```

## 7. Format and inspect

Protect the frozen historical queue fixtures while formatting:

```bash
bash <<'BASH'
set -euo pipefail
step28_format_backup="$(mktemp -d /tmp/crownfalcon-step28-format.XXXXXX)"
fixture_dir=plugins/islamdev/core/tests/Fixtures/Queues/BeforeCore
cp -p "$fixture_dir/LocalQueueProbe.php" "$step28_format_backup/LocalQueueProbe.php"
cp -p "$fixture_dir/QueueProbeJob.php" "$step28_format_backup/QueueProbeJob.php"
restore_fixtures() {
    result=$?
    trap - EXIT
    cp -p "$step28_format_backup/LocalQueueProbe.php" "$fixture_dir/LocalQueueProbe.php"
    cp -p "$step28_format_backup/QueueProbeJob.php" "$fixture_dir/QueueProbeJob.php"
    rm -- "$step28_format_backup/LocalQueueProbe.php" "$step28_format_backup/QueueProbeJob.php"
    rmdir "$step28_format_backup"
    exit "$result"
}
trap restore_fixtures EXIT
vendor/bin/pint --dirty --format agent
BASH

php -l plugins/islamdev/core/tests/Feature/Tenancy/Provisioning/ProvisioningRetryTest.php
php -l plugins/islamdev/core/tests/Feature/Tenancy/Provisioning/ProvisioningRecoveryTest.php
php -l plugins/islamdev/core/tests/Feature/Tenancy/Provisioning/ProvisioningServiceConcurrencyTest.php
php -l plugins/islamdev/core/tests/Fixtures/Tenancy/provision-service.php
shasum -a 256 plugins/islamdev/core/tests/Fixtures/Queues/BeforeCore/LocalQueueProbe.php plugins/islamdev/core/tests/Fixtures/Queues/BeforeCore/QueueProbeJob.php
git diff --check
```

Expected fixture hashes, respectively: `a51f9d47431bf32007557d7e5e21919845714f3bb3a450dc431ccee5c611173f` and `fd189756199b60f8f7859e982935ee09a8f822da96c0f33635a8df8a53b7a7e7`. Diagnose any mismatch without resetting user changes. Expect all four PHP files to pass syntax checks and no whitespace errors. Review any unrelated Pint changes separately.

## 8. Verify on a fresh isolated stack

Save all files and map changes before starting. The stack uses fresh copied source, the existing safety bootstrap and serial execution. The individual files run first, followed by the combined provisioning/migration/queue regression. Run from the repository root:

```bash
bash <<'BASH'
set -euo pipefail
npm ci
npm run build
step28_project="crownfalcon-step28-$(date +%s)-$$"
compose() {
    docker compose -p "${step28_project:?}" -f docker-compose.testing.yaml "$@"
}
cleanup() {
    result=$?
    trap - EXIT
    if [[ $result -eq 0 ]]; then
        compose down --volumes --remove-orphans
    else
        compose down --remove-orphans || true
        printf 'Retained test project %s. Diagnose before removing its volumes:\n' "$step28_project" >&2
        printf 'docker compose -p %s -f docker-compose.testing.yaml down --volumes --remove-orphans\n' "$step28_project" >&2
    fi
    exit "$result"
}
trap cleanup EXIT
printf 'Disposable test project %s\n' "$step28_project"
compose config --quiet
compose up --build -d --wait --wait-timeout 240 app nginx worker-central worker-tenant

compose run --rm tests vendor/bin/pest --compact --fail-on-skipped \
    plugins/islamdev/core/tests/Feature/Tenancy/Provisioning/ProvisioningRetryTest.php
compose run --rm tests vendor/bin/pest --compact --fail-on-skipped \
    plugins/islamdev/core/tests/Feature/Tenancy/Provisioning/ProvisioningRecoveryTest.php
compose run --rm tests vendor/bin/pest --compact --fail-on-skipped \
    plugins/islamdev/core/tests/Feature/Tenancy/Provisioning/ProvisioningServiceConcurrencyTest.php

compose run --rm tests vendor/bin/pest --compact --fail-on-skipped \
    plugins/islamdev/core/tests/Feature/Tenancy/Provisioning \
    plugins/islamdev/core/tests/Feature/Tenancy/TenantMigrationScopeTest.php \
    plugins/islamdev/core/tests/Feature/Tenancy/CentralMigrationCompatibilityTest.php \
    plugins/islamdev/core/tests/Feature/Tenancy/Queues/QueueOwnershipTest.php
BASH
```

Expect the three focused files and combined regressions to pass with zero skips. The new files define **15 dataset-expanded cases**: seven retry/entry cases, seven recovery cases and one coordinated direct-service concurrency case. Do not infer a runtime result from this count; record actual test/assertion totals.

The retry matrix proves failure-phase sanitization, resource preservation and subsequent same-instance creation/reuse. Recovery tests exercise committed and uncertain registry outcomes, restoration/unlock errors, blocked database deletion, dependency-blocked role deletion, warning ownership and stale-warning reset. The uncertain-registry test terminates only its own central backend after commit, identified from that connection and checked against the isolated database name. No shared PostgreSQL service is stopped. The concurrency case waits for two real blocked backends before releasing the parent lock, then requires exactly one created result and one reused result with the same identity, one migrated tenant, no extra database/login and final cleanup back to the initial snapshot.

No temporary playground or additional test dependency is required. These tests retain the existing bootstrap and do not change actual APP_ENV or database/Redis targets. Listeners are test-local and use one-shot flags, disabled in finally before fixture teardown. UUID hooks/configuration and held PDO connections are restored or released; nested cleanup attempts removal of owned migration files even if resource cleanup fails. The owned fixture helper reserves candidate database/login identities before provisioning and before subprocess launch, so partial failures remain cleanable. Root teardown remains idempotent.

These are representative real failures, not an exhaustive simulation of process death, every network acknowledgement loss, administrator disconnect failures or overlapping tenancy within one process. Preserve the service's documented recovery limits. If a failure reveals an application defect, retain the evidence and return to the Step 27 implementation for review; do not weaken the assertion, skip the test or silently change production code in this testing step.

After focused checks pass, run the existing complete serial suite/infrastructure verification:

```bash
bash tests/Support/check-infrastructure.sh --skip-build
git diff --check
git status --short
```

The script owns another disposable project and includes `php artisan test --compact --fail-on-skipped`. Do not append `--no-interaction` to the test command; prior runs forwarded it to Pest. Expect all infrastructure and full-suite checks to pass without skips. Record actual totals; no passing runtime result is claimed by this guide.

On failure, keep the failing output and the printed project name. The focused-run trap stops services and retains only its volumes for diagnosis; the infrastructure script supplies its own cleanup instructions. Remove only the explicitly named disposable project's volumes after diagnosis. Do not run tenant checks or drop resources in the development project. If source changes are needed, rerun in a fresh disposable project so copied source is current. Rerun any changed test's focused file before the combined/full regression checks.

## 9. Review handoff

Supply all four new files in full, the map diff, and `git status --short`; ordinary `git diff` omits untracked files. Include per-file and combined test output, full serial infrastructure/full-suite totals/skips, formatter/syntax/whitespace and frozen-fixture hashes, plus project/volume cleanup confirmation. Identify any retained diagnostic project and any deviation from this guide. Confirm no generated root test skeleton, temporary migration, subprocess, held PDO or playground change remains.

Do not update progress documents or mark the pair complete merely because these instructions were generated. Stop for review of the actual Step 28 diff and verification evidence. Step 29 server configuration remains unstarted until the pair is accepted and the next guide is requested.
