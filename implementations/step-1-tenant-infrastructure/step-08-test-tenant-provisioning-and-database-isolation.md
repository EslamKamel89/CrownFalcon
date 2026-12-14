# Step 8 — Tenant Provisioning and Database Isolation Tests

Implement manually from the repository root. This file contains instructions, not completed implementation or passing results. Follow [Step 8 of the plan](../../docs/features/tenant-infrastructure/implementation.md#step-8--tenant-provisioning-and-database-isolation-tests).

Use the existing isolated testing Compose stack, Laravel 13.30.1, Stancl 3.10.1, and installed Pest 5. Keep main `.env` inheritance and the existing test-only connection overrides. Do not change dependencies, provisioning behavior, production migrations, or development data. Run this suite sequentially; its concurrency test starts two command processes inside a single test.

## 1. Finish the recorded Step 7 follow-ups

In `tests/bootstrap.php`, replace this exact line:

```php
throw new RuntimeException("Unsafe test environment: {$name}!={$actualValue}");
```

with:

```php
throw new RuntimeException("Unsafe test environment: {$name}");
```

Append the following test to `tests/Unit/TenantInfrastructure/Platform/TestEnvironmentTest.php`, after the existing dataset (do not add another PHP opening tag):

```php
it('does not expose a rejected database URL password', function () {
    $secret = 'step8-secret-that-must-not-appear';
    $process = new Process(
        [PHP_BINARY, 'tests/bootstrap.php'],
        dirname(__DIR__, 4),
        ['DB_URL' => 'pgsql://postgres:'.$secret.'@postgres/postgres'],
    );
    $process->run();

    expect($process->isSuccessful())->toBeFalse();
    expect($process->getOutput().$process->getErrorOutput())
        ->toContain('Unsafe test environment: DB_URL')
        ->not->toContain($secret);
});
```

Generate the new test files:

```bash
docker compose exec app php artisan make:test TenantInfrastructure/Platform/ConfigurationContractTest --pest --no-interaction
docker compose exec app php artisan make:test TenantInfrastructure/Provisioning/CreateLocalTenantTest --pest --no-interaction
docker compose exec app php artisan make:test TenantInfrastructure/Provisioning/ProvisioningFailureTest --pest --no-interaction
docker compose exec app php artisan make:test TenantInfrastructure/Provisioning/ConcurrentProvisioningTest --pest --no-interaction
```

Replace their generated contents with the complete files below. The two support classes live in the existing `tests/Support` directory.

Replace `tests/Feature/TenantInfrastructure/Platform/ConfigurationContractTest.php` with this complete content:

```php
<?php

it('uses the required infrastructure backends from the inherited configuration', function () {
    expect(config('cache.default'))->toBe('redis');
    expect(config('cache.stores.redis.connection'))->toBe('cache');
    expect(config('cache.stores.redis.lock_connection'))->toBe('cache');
    expect(config('session.driver'))->toBe('redis');
    expect(config('session.connection'))->toBe('sessions');
    expect(config('session.store'))->toBe('sessions');
    expect(config('session.domain'))->toBeNull();
    expect(config('queue.default'))->toBe('central');
    expect(config('queue.connections.central.driver'))->toBe('redis');
    expect(config('queue.connections.central.central'))->toBeTrue();
    expect(config('queue.connections.tenant.driver'))->toBe('redis');
    expect(config('queue.connections.central.connection'))->toBe('queue');
    expect(config('queue.connections.tenant.connection'))->toBe('queue');
    expect(config('tenancy.redis.prefixed_connections'))->not->toContain('queue');
    expect(config('database.redis.options.persistent'))->toBeFalse();
});
```

These assertions deliberately fail if `.env` changes an infrastructure requirement. They do not pin `PLATFORM_DOMAIN`, app name, or prefixes. Repair an incompatible setting or explicitly revise its contract; do not hide a failure with test-only overrides.

Verify the follow-ups immediately:

```bash
docker compose -f docker-compose.testing.yaml run --rm tests vendor/bin/pest tests/Unit/TenantInfrastructure/Platform --compact
docker compose -f docker-compose.testing.yaml run --rm tests vendor/bin/pest tests/Feature/TenantInfrastructure/Platform --compact
```

## 2. Extend the existing fixture helper

This preserves `create()` and `cleanup()` for Step 7 and adds explicit ownership for failure/concurrency tests. `remember()` must only receive resources created or reserved by the current test. Cleanup never discovers resources by sweeping a prefix.

Replace `tests/Support/TenantFixtures.php` with this complete content:

```php
<?php

namespace Tests\Support;

use App\Models\Tenant;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use RuntimeException;
use Stancl\Tenancy\Database\Models\Domain;

class TenantFixtures
{
    /** @var array<string, array{database: string, role: string}> */
    private array $owned = [];

    public function create(?string $label = null): Tenant
    {
        $label ??= 'test-'.bin2hex(random_bytes(6));
        if (Domain::query()->where('domain', $label)->exists()) {
            throw new RuntimeException('Fixture label already exists; refusing to adopt it.');
        }
        $exit = Artisan::call('tenants:create-local', ['subdomain' => $label]);
        $tenant = Domain::query()->where('domain', $label)->first()?->tenant;
        if ($tenant instanceof Tenant) {
            $this->remember($tenant);
        }
        if ($exit !== 0 || ! $tenant instanceof Tenant) {
            throw new RuntimeException('Test tenant creation failed: '.Artisan::output());
        }

        return $tenant;
    }

    public function remember(Tenant $tenant): void
    {
        $this->owned[(string) $tenant->getTenantKey()] = [
            'database' => $tenant->tenancy_db_name,
            'role' => $tenant->tenancy_db_username,
        ];
    }

    public function cleanup(): void
    {
        require base_path('tests/bootstrap.php');
        tenancy()->end();
        DB::purge('tenant');
        DB::purge('provisioning_tenant');
        $admin = DB::connection('provisioning');
        foreach ($this->owned as $id => $resource) {
            $database = $resource['database'];
            $role = $resource['role'];
            if (! preg_match('/\Acf_t_[a-f0-9]{32}\z/', $database)
                || ! preg_match('/\Acf_u_[a-f0-9]{32}\z/', $role)) {
                throw new RuntimeException('Refusing to clean up unexpected fixture identifiers.');
            }
            $admin->unprepared('DROP DATABASE IF EXISTS "'.$database.'" WITH (FORCE)');
            $admin->unprepared('DROP ROLE IF EXISTS "'.$role.'"');
            DB::connection('central')->table('domains')->where('tenant_id', $id)->delete();
            DB::connection('central')->table('tenants')->where('id', $id)->delete();
            unset($this->owned[$id]);
        }
    }
}
```

Create `tests/Support/ProvisioningProbe.php` with this complete content:

```php
<?php

namespace Tests\Support;

use App\Models\Tenant;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use PDO;
use PHPUnit\Framework\Assert;
use Ramsey\Uuid\Uuid;
use RuntimeException;

final class ProvisioningProbe
{
    public static function label(): string
    {
        return 'probe-'.bin2hex(random_bytes(6));
    }

    /** @return array{tenants: string, domains: string, databases: array, roles: array} */
    public static function snapshot(): array
    {
        return [
            'tenants' => hash('sha256', DB::connection('central')->table('tenants')->orderBy('id')->get()->toJson()),
            'domains' => hash('sha256', DB::connection('central')->table('domains')->orderBy('id')->get()->toJson()),
            'databases' => DB::connection('provisioning')->table('pg_database')->orderBy('datname')->pluck('datname')->all(),
            'roles' => DB::connection('provisioning')->table('pg_roles')->orderBy('rolname')->pluck('rolname')->all(),
        ];
    }

    public static function connect(?Tenant $tenant = null, ?string $database = null): PDO
    {
        $c = $tenant?->database()->connection() ?? config('database.connections.central');

        return new PDO(
            "pgsql:host={$c['host']};port={$c['port']};dbname=".($database ?? $c['database']).";sslmode={$c['sslmode']};connect_timeout=5",
            $c['username'],
            $c['password'],
            [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION],
        );
    }

    public static function assertCentralAndUnlocked(string $label): void
    {
        Assert::assertFalse(tenancy()->initialized);
        Assert::assertSame('central', DB::getDefaultConnection());
        $pdo = self::connect();
        $query = $pdo->prepare('SELECT CASE WHEN pg_try_advisory_lock(73401, hashtext(?)) THEN 1 ELSE 0 END');
        $query->execute([$label]);
        $locked = (int) $query->fetchColumn() === 1;
        try {
            Assert::assertTrue($locked, 'Provisioning left its advisory lock held by another connection.');
        } finally {
            if ($locked) {
                $pdo->prepare('SELECT pg_advisory_unlock(73401, hashtext(?))')->execute([$label]);
            }
        }
    }

    public static function reserve(TenantFixtures $fixtures): Tenant
    {
        $tenant = new Tenant;
        $tenant->id = (string) Str::uuid();
        $suffix = str_replace('-', '', $tenant->id);
        $tenant->tenancy_db_name = 'cf_t_'.$suffix;
        $tenant->tenancy_db_username = 'cf_u_'.$suffix;
        $tenant->tenancy_db_password = bin2hex(random_bytes(32));
        $fixtures->remember($tenant);

        return $tenant;
    }

    public static function attempt(string $label, ?Tenant $candidate = null): int
    {
        if ($candidate !== null) {
            Str::createUuidsUsing(fn () => Uuid::fromString($candidate->id));
        }
        try {
            return Artisan::call('tenants:create-local', ['subdomain' => $label, '--no-interaction' => true]);
        } finally {
            if ($candidate !== null) {
                Str::createUuidsNormally();
            }
        }
    }

    public static function migration(): string
    {
        require base_path('tests/bootstrap.php');
        $directory = database_path('migrations/tenant');
        if (! is_dir($directory) && ! mkdir($directory, 0777, true) && ! is_dir($directory)) {
            throw new RuntimeException('Cannot create test migration directory.');
        }
        $path = $directory.'/2099_01_01_000000_step8_'.bin2hex(random_bytes(6)).'.php';
        $code = <<<'PHP'
<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    public function up(): void
    {
        config(['step8.migration_entered' => true]);
        DB::statement('CREATE TABLE step8_probe (id integer PRIMARY KEY, value text NOT NULL)');
        DB::table('step8_probe')->insert(['id' => 1, 'value' => 'preserve-me']);
        if (config('step8.fail_migration', false)) {
            throw new RuntimeException('Intentional Step 8 migration failure');
        }
    }

    public function down(): void
    {
        DB::statement('DROP TABLE IF EXISTS step8_probe');
    }
};
PHP;
        if (file_put_contents($path, $code) === false) {
            throw new RuntimeException('Cannot write test migration.');
        }

        return $path;
    }
}
```

Temporary migration files are written only into the runner's application copy and removed in `finally`. They exercise the actual tenant migration directory without adding production tables. Real tenancy events remain enabled. Helpers snapshot state before assertions; teardown is a fallback and must not hide a failed cleanup assertion.

## 3. Test creation, boundaries, and permissions

Replace `tests/Feature/TenantInfrastructure/Provisioning/CreateLocalTenantTest.php` with this complete content:

```php
<?php

use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Stancl\Tenancy\Database\Models\Domain;
use Tests\Support\ProvisioningProbe as Probe;

it('creates a registered restricted tenant and applies only tenant migrations', function () {
    $path = Probe::migration();
    $label = Probe::label();
    try {
        $tenant = $this->tenantFixtures->create($label);
        $pdo = Probe::connect($tenant);
        expect(Domain::query()->where('domain', $label)->value('tenant_id'))->toBe($tenant->id);
        expect($tenant->id)->toBeUuid();
        expect($pdo->query('SELECT current_database()')->fetchColumn())->toBe($tenant->tenancy_db_name);
        expect($pdo->query('SELECT current_user')->fetchColumn())->toBe($tenant->tenancy_db_username);
        expect((float) $pdo->query("SELECT '[1,2,3]'::vector <-> '[1,2,4]'::vector")->fetchColumn())->toBe(1.0);
        expect($pdo->query('SELECT value FROM step8_probe WHERE id = 1')->fetchColumn())->toBe('preserve-me');
        $query = $pdo->prepare('SELECT count(*) FROM migrations WHERE migration = ?');
        $query->execute([pathinfo($path, PATHINFO_FILENAME)]);
        expect((int) $query->fetchColumn())->toBe(1);
        foreach (['users', 'sessions', 'cache', 'jobs', 'tenants', 'domains', 'roles', 'permissions'] as $table) {
            $query = $pdo->prepare('SELECT to_regclass(?)');
            $query->execute(['public.'.$table]);
            expect($query->fetchColumn())->toBeNull();
        }
        expect(DB::connection('central')->selectOne("SELECT to_regclass('public.step8_probe') AS name")->name)->toBeNull();
        $flags = $pdo->query('SELECT CASE WHEN rolcanlogin AND NOT (rolsuper OR rolcreatedb OR rolcreaterole OR rolreplication OR rolbypassrls) THEN 1 ELSE 0 END FROM pg_roles WHERE rolname = current_user')->fetchColumn();
        expect((int) $flags)->toBe(1);
        $row = DB::connection('central')->table('tenants')->where('id', $tenant->id)->first();
        expect($row->tenancy_db_password)->toBe($tenant->tenancy_db_password);
        $visible = $tenant->fresh()->toArray();
        foreach (['tenancy_db_name', 'tenancy_db_username', 'tenancy_db_password', 'data'] as $hidden) {
            expect(array_key_exists($hidden, $visible))->toBeFalse();
        }
        expect($tenant->toJson())->not->toContain($tenant->tenancy_db_password);
        $before = Probe::snapshot();
        expect(Probe::attempt($label))->toBe(0);
        expect(Probe::snapshot())->toBe($before);
        expect($pdo->query('SELECT value FROM step8_probe WHERE id = 1')->fetchColumn())->toBe('preserve-me');
        Probe::assertCentralAndUnlocked($label);
    } finally {
        unlink($path);
    }
});

it('accepts valid label boundaries', function (string $label) {
    $tenant = $this->tenantFixtures->create($label);
    expect(Domain::query()->where('domain', $label)->value('tenant_id'))->toBe($tenant->id);
    Probe::assertCentralAndUnlocked($label);
})->with(['one letter' => 'a', 'one digit' => '7', 'internal hyphen' => 'a-7', 'maximum length' => str_repeat('a', 63)]);

it('rejects invalid or reserved labels without allocating resources', function (string $label) {
    $before = Probe::snapshot();
    expect(Probe::attempt($label))->toBe(1);
    expect(Artisan::output())->toContain('non-reserved subdomain label');
    expect(Probe::snapshot())->toBe($before);
})->with(['', 'Acme', '-acme', 'acme-', 'a.b', 'a_b', 'a b', 'é', str_repeat('a', 64), 'www', 'admin', 'api', 'mail', 'assets', 'vite']);

it('allows tenant creation in each supported environment', function (string $environment) {
    $original = app('env');
    try {
        app()->instance('env', $environment);
        $tenant = $this->tenantFixtures->create();
        expect(Probe::connect($tenant)->query('SELECT current_database()')->fetchColumn())->toBe($tenant->tenancy_db_name);
    } finally {
        app()->instance('env', $original);
    }
})->with(['local', 'testing']);

it('rejects production without changing resources', function () {
    $before = Probe::snapshot();
    $environment = app('env');
    try {
        app()->instance('env', 'production');
        expect(Probe::attempt(Probe::label()))->toBe(1);
        expect(Artisan::output())->toContain('only in local/testing');
    } finally {
        app()->instance('env', $environment);
    }
    expect(Probe::snapshot())->toBe($before);
});

it('rejects creation from an initialized tenant context without switching it', function () {
    $tenant = $this->tenantFixtures->create();
    $before = Probe::snapshot();
    try {
        tenancy()->initialize($tenant);
        expect(Probe::attempt(Probe::label()))->toBe(1);
        expect(Artisan::output())->toContain('central context');
        expect(tenancy()->tenant->id)->toBe($tenant->id);
    } finally {
        tenancy()->end();
    }
    expect(Probe::snapshot())->toBe($before);
});

it('rejects a noncentral default connection even without initialized tenancy', function () {
    $before = Probe::snapshot();
    try {
        DB::setDefaultConnection('pgsql');
        expect(Probe::attempt(Probe::label()))->toBe(1);
        expect(Artisan::output())->toContain('central context');
    } finally {
        DB::setDefaultConnection('central');
    }
    expect(Probe::snapshot())->toBe($before);
});

it('rejects invalid provisioning configuration before creating resources', function (string $key, mixed $value) {
    $before = Probe::snapshot();
    $original = config($key);
    $label = Probe::label();
    try {
        config([$key => $value]);
        expect(Probe::attempt($label))->toBe(1);
        expect(Artisan::output())->toContain('failed during configuration');
    } finally {
        config([$key => $original]);
    }
    expect(Probe::snapshot())->toBe($before);
    Probe::assertCentralAndUnlocked($label);
})->with([
    'missing administrator password' => ['database.connections.provisioning.password', ''],
    'DB URL override' => ['database.connections.central.url', 'pgsql://unused.invalid/unused'],
]);

it('denies cross-tenant and platform connections using tenant credentials', function () {
    $a = $this->tenantFixtures->create();
    $b = $this->tenantFixtures->create();
    foreach ([[$a, $b->tenancy_db_name], [$b, $a->tenancy_db_name], [$a, config('database.connections.central.database')]] as [$tenant, $database]) {
        $message = '';
        try {
            Probe::connect($tenant, $database);
        } catch (PDOException $exception) {
            $message = $exception->getMessage();
        }
        expect($message)->toContain('permission denied for database');
    }
});

it('denies database and role creation using the tenant login', function (string $kind) {
    $tenant = $this->tenantFixtures->create();
    $pdo = Probe::connect($tenant);
    $name = 'step8_denied_'.bin2hex(random_bytes(6));
    $state = null;
    try {
        $pdo->exec('CREATE '.$kind.' "'.$name.'"');
    } catch (PDOException $exception) {
        $state = $exception->getCode();
    } finally {
        DB::connection('provisioning')->unprepared('DROP '.$kind.' IF EXISTS "'.$name.'"');
    }
    expect($state)->toBe('42501');
})->with(['DATABASE', 'ROLE']);
```

Run the creation suite now:

```bash
docker compose -f docker-compose.testing.yaml run --rm tests vendor/bin/pest tests/Feature/TenantInfrastructure/Provisioning/CreateLocalTenantTest.php --compact
```

## 4. Test rejection and recovery

Replace `tests/Feature/TenantInfrastructure/Provisioning/ProvisioningFailureTest.php` with this complete content:

```php
<?php

use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Stancl\Tenancy\Events\CreatingDomain;
use Tests\Support\ProvisioningProbe as Probe;

it('refuses inconsistent credentials without rebuilding an existing tenant', function (string $column, string $badValue) {
    $label = Probe::label();
    $tenant = $this->tenantFixtures->create($label);
    $original = $tenant->getAttribute($column);
    $pdo = Probe::connect($tenant);
    $pdo->exec("CREATE TABLE step8_existing (value text); INSERT INTO step8_existing VALUES ('keep')");
    try {
        DB::connection('central')->table('tenants')->where('id', $tenant->id)->update([$column => $badValue]);
        $before = Probe::snapshot();
        expect(Probe::attempt($label))->toBe(1);
        expect(Artisan::output())->toContain('existing tenant health check');
        expect(Probe::snapshot())->toBe($before);
        expect($pdo->query('SELECT value FROM step8_existing')->fetchColumn())->toBe('keep');
        Probe::assertCentralAndUnlocked($label);
    } finally {
        DB::connection('central')->table('tenants')->where('id', $tenant->id)->update([$column => $original]);
    }
    expect(Probe::attempt($label))->toBe(0);
})->with([
    'missing password' => ['tenancy_db_password', ''],
    'incorrect password' => ['tenancy_db_password', 'incorrect-password'],
    'database mismatch' => ['tenancy_db_name', 'wrong_database'],
    'username mismatch' => ['tenancy_db_username', 'wrong_role'],
]);

it('refuses unsafe role privileges without silently repairing them', function (string $flag, string $column) {
    $label = Probe::label();
    $tenant = $this->tenantFixtures->create($label);
    $role = $tenant->tenancy_db_username;
    $admin = DB::connection('provisioning');
    $admin->unprepared('ALTER ROLE "'.$role.'" '.$flag);
    try {
        $before = Probe::snapshot();
        expect(Probe::attempt($label))->toBe(1);
        expect(Probe::snapshot())->toBe($before);
        expect((int) $admin->selectOne('SELECT CASE WHEN '.$column.' THEN 1 ELSE 0 END AS flag FROM pg_roles WHERE rolname = ?', [$role])->flag)->toBe(1);
        Probe::assertCentralAndUnlocked($label);
    } finally {
        $admin->unprepared('ALTER ROLE "'.$role.'" NO'.$flag);
    }
    expect(Probe::attempt($label))->toBe(0);
})->with([
    'superuser' => ['SUPERUSER', 'rolsuper'],
    'create database' => ['CREATEDB', 'rolcreatedb'],
    'create role' => ['CREATEROLE', 'rolcreaterole'],
    'replication' => ['REPLICATION', 'rolreplication'],
    'bypass RLS' => ['BYPASSRLS', 'rolbypassrls'],
]);

it('refuses public database access without changing existing grants', function () {
    $label = Probe::label();
    $tenant = $this->tenantFixtures->create($label);
    $database = $tenant->tenancy_db_name;
    $admin = DB::connection('provisioning');
    $admin->unprepared('GRANT CONNECT ON DATABASE "'.$database.'" TO PUBLIC');
    try {
        $before = Probe::snapshot();
        expect(Probe::attempt($label))->toBe(1);
        expect(Probe::snapshot())->toBe($before);
        $grant = $admin->selectOne("SELECT count(*) AS total FROM pg_database d, LATERAL aclexplode(d.datacl) a WHERE d.datname = ? AND a.grantee = 0 AND a.privilege_type = 'CONNECT'", [$database]);
        expect((int) $grant->total)->toBe(1);
        Probe::assertCentralAndUnlocked($label);
    } finally {
        $admin->unprepared('REVOKE ALL ON DATABASE "'.$database.'" FROM PUBLIC');
    }
    expect(Probe::attempt($label))->toBe(0);
});

it('refuses inherited role membership without deleting it', function () {
    $label = Probe::label();
    $tenant = $this->tenantFixtures->create($label);
    $other = $this->tenantFixtures->create();
    $role = $tenant->tenancy_db_username;
    $parent = $other->tenancy_db_username;
    $admin = DB::connection('provisioning');
    $admin->unprepared('GRANT "'.$parent.'" TO "'.$role.'"');
    try {
        $before = Probe::snapshot();
        expect(Probe::attempt($label))->toBe(1);
        expect(Probe::snapshot())->toBe($before);
        $members = $admin->selectOne('SELECT count(*) AS total FROM pg_auth_members WHERE member = (SELECT oid FROM pg_roles WHERE rolname = ?) AND roleid = (SELECT oid FROM pg_roles WHERE rolname = ?)', [$role, $parent]);
        expect((int) $members->total)->toBe(1);
        Probe::assertCentralAndUnlocked($label);
    } finally {
        $admin->unprepared('REVOKE "'.$parent.'" FROM "'.$role.'"');
    }
    expect(Probe::attempt($label))->toBe(0);
});

it('refuses incorrect database ownership without rebuilding the database', function () {
    $label = Probe::label();
    $tenant = $this->tenantFixtures->create($label);
    $admin = DB::connection('provisioning');
    $admin->unprepared('ALTER DATABASE "'.$tenant->tenancy_db_name.'" OWNER TO postgres');
    try {
        $before = Probe::snapshot();
        expect(Probe::attempt($label))->toBe(1);
        expect(Probe::snapshot())->toBe($before);
        $owner = $admin->selectOne('SELECT pg_get_userbyid(datdba) AS name FROM pg_database WHERE datname = ?', [$tenant->tenancy_db_name]);
        expect($owner->name)->toBe('postgres');
        Probe::assertCentralAndUnlocked($label);
    } finally {
        $admin->unprepared('ALTER DATABASE "'.$tenant->tenancy_db_name.'" OWNER TO "'.$tenant->tenancy_db_username.'"');
    }
    expect(Probe::attempt($label))->toBe(0);
});

it('refuses an existing tenant without vector rather than repairing it', function () {
    $label = Probe::label();
    $tenant = $this->tenantFixtures->create($label);
    $c = config('database.connections.provisioning');
    $admin = new PDO("pgsql:host={$c['host']};port={$c['port']};dbname={$tenant->tenancy_db_name};sslmode={$c['sslmode']}", $c['username'], $c['password'], [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]);
    $admin->exec('DROP EXTENSION vector');
    try {
        $before = Probe::snapshot();
        expect(Probe::attempt($label))->toBe(1);
        expect(Probe::snapshot())->toBe($before);
        expect((int) $admin->query("SELECT count(*) FROM pg_extension WHERE extname = 'vector'")->fetchColumn())->toBe(0);
        Probe::assertCentralAndUnlocked($label);
    } finally {
        $admin->exec('CREATE EXTENSION vector');
        $admin = null;
    }
    expect(Probe::attempt($label))->toBe(0);
});

it('refuses a missing existing database without recreating it', function () {
    $label = Probe::label();
    $tenant = $this->tenantFixtures->create($label);
    DB::connection('provisioning')->unprepared('DROP DATABASE "'.$tenant->tenancy_db_name.'"');
    $before = Probe::snapshot();
    expect(Probe::attempt($label))->toBe(1);
    expect(Probe::snapshot())->toBe($before);
    Probe::assertCentralAndUnlocked($label);
});

it('refuses pending migrations on an existing tenant without applying them', function () {
    $label = Probe::label();
    $tenant = $this->tenantFixtures->create($label);
    $path = Probe::migration();
    try {
        $before = Probe::snapshot();
        expect(Probe::attempt($label))->toBe(1);
        expect(Artisan::output())->toContain('existing tenant health check');
        expect(Probe::snapshot())->toBe($before);
        expect(Probe::connect($tenant)->query("SELECT to_regclass('public.step8_probe')")->fetchColumn())->toBeNull();
        Probe::assertCentralAndUnlocked($label);
    } finally {
        unlink($path);
    }
    expect(Probe::attempt($label))->toBe(0);
});

it('preserves a preexisting conflicting resource and removes only its new resources', function (string $kind) {
    $candidate = Probe::reserve($this->tenantFixtures);
    $name = $kind === 'ROLE' ? $candidate->tenancy_db_username : $candidate->tenancy_db_name;
    DB::connection('provisioning')->unprepared('CREATE '.$kind.' "'.$name.'"');
    $before = Probe::snapshot();
    $label = Probe::label();
    expect(Probe::attempt($label, $candidate))->toBe(1);
    expect(Artisan::output())->toContain($kind === 'ROLE' ? 'role creation' : 'database creation');
    expect(Probe::snapshot())->toBe($before);
    Probe::assertCentralAndUnlocked($label);
})->with(['ROLE', 'DATABASE']);

it('cleans new resources if vector setup fails after its SQL executes', function () {
    $candidate = Probe::reserve($this->tenantFixtures);
    $before = Probe::snapshot();
    $label = Probe::label();
    $entered = false;
    $fail = true;
    DB::listen(function (\Illuminate\Database\Events\QueryExecuted $event) use (&$entered, &$fail): void {
        if ($fail && $event->connectionName === 'provisioning_tenant' && str_contains($event->sql, 'CREATE EXTENSION')) {
            $entered = true;
            throw new RuntimeException('Intentional vector setup failure');
        }
    });
    try {
        expect(Probe::attempt($label, $candidate))->toBe(1);
        expect($entered)->toBeTrue();
        expect(Artisan::output())->toContain('vector setup');
        expect(Probe::snapshot())->toBe($before);
        Probe::assertCentralAndUnlocked($label);
    } finally {
        $fail = false;
    }
    $this->tenantFixtures->create($label);
});

it('rolls back resources after a real tenant migration throws', function () {
    $survivor = $this->tenantFixtures->create();
    $pdo = Probe::connect($survivor);
    $pdo->exec("CREATE TABLE step8_survivor (value text); INSERT INTO step8_survivor VALUES ('keep')");
    $candidate = Probe::reserve($this->tenantFixtures);
    $before = Probe::snapshot();
    $label = Probe::label();
    $path = Probe::migration();
    try {
        config(['step8.fail_migration' => true, 'step8.migration_entered' => false]);
        expect(Probe::attempt($label, $candidate))->toBe(1);
        expect(config('step8.migration_entered'))->toBeTrue();
        expect(Artisan::output())->toContain('tenant migrations');
        expect(Probe::snapshot())->toBe($before);
        expect($pdo->query('SELECT value FROM step8_survivor')->fetchColumn())->toBe('keep');
        Probe::assertCentralAndUnlocked($label);
    } finally {
        config(['step8.fail_migration' => false]);
        unlink($path);
    }
    $this->tenantFixtures->create($label);
    Probe::assertCentralAndUnlocked($label);
});

it('rolls back the tenant registry and database when domain registration fails', function () {
    $candidate = Probe::reserve($this->tenantFixtures);
    $before = Probe::snapshot();
    $label = Probe::label();
    $entered = false;
    $fail = true;
    Event::listen(CreatingDomain::class, function () use (&$entered, &$fail): void {
        if ($fail) {
            $entered = true;
            throw new RuntimeException('Intentional domain registration failure');
        }
    });
    try {
        expect(Probe::attempt($label, $candidate))->toBe(1);
        expect($entered)->toBeTrue();
        expect(Artisan::output())->toContain('registry write');
        expect(Probe::snapshot())->toBe($before);
        Probe::assertCentralAndUnlocked($label);
    } finally {
        $fail = false;
    }
    $this->tenantFixtures->create($label);
});
```

Run failure tests before adding concurrency:

```bash
docker compose -f docker-compose.testing.yaml run --rm tests vendor/bin/pest tests/Feature/TenantInfrastructure/Provisioning/ProvisioningFailureTest.php --compact
```

## 5. Test competing creation commands

The parent temporarily holds the command's advisory lock, starts two real Artisan processes, waits until PostgreSQL reports both are blocked on that lock, and releases it. This proves concurrent contention rather than relying on process timing alone. Polling is bounded; it is not a fixed delay used as proof of success.

Replace `tests/Feature/TenantInfrastructure/Provisioning/ConcurrentProvisioningTest.php` with this complete content:

```php
<?php

use Illuminate\Support\Facades\DB;
use Stancl\Tenancy\Database\Models\Domain;
use Symfony\Component\Process\Process;
use Tests\Support\ProvisioningProbe as Probe;

it('serializes competing commands into one tenant without orphan resources', function () {
    $label = Probe::label();
    $before = Probe::snapshot();
    $lock = Probe::connect();
    $lock->prepare('SELECT pg_advisory_lock(73401, hashtext(?))')->execute([$label]);
    $children = [];
    $released = false;
    try {
        foreach ([1, 2] as $number) {
            $child = new Process([PHP_BINARY, 'artisan', 'tenants:create-local', $label, '--no-interaction'], base_path());
            $child->setTimeout(45);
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
        foreach ($children as $child) {
            expect($child->wait())->toBe(0, $child->getOutput().$child->getErrorOutput());
        }
        $domains = Domain::query()->where('domain', $label)->get();
        expect($domains)->toHaveCount(1);
        $tenant = $domains->first()->tenant;
        $this->tenantFixtures->remember($tenant);
        $after = Probe::snapshot();
        expect(array_values(array_diff($after['databases'], $before['databases'])))->toBe([$tenant->tenancy_db_name]);
        expect(array_values(array_diff($after['roles'], $before['roles'])))->toBe([$tenant->tenancy_db_username]);
        $this->tenantFixtures->cleanup();
        expect(Probe::snapshot())->toBe($before);
        Probe::assertCentralAndUnlocked($label);
    } finally {
        if (! $released) {
            $lock->prepare('SELECT pg_advisory_unlock(73401, hashtext(?))')->execute([$label]);
        }
        foreach ($children as $child) {
            if ($child->isRunning()) {
                $child->stop(2);
            }
        }
        $tenant = Domain::query()->where('domain', $label)->first()?->tenant;
        if ($tenant !== null) {
            $this->tenantFixtures->remember($tenant);
        }
    }
});
```

## 6. Final verification and handoff

```bash
docker compose -f docker-compose.testing.yaml run --rm tests vendor/bin/pest tests/Feature/TenantInfrastructure/Provisioning/ConcurrentProvisioningTest.php --compact
docker compose -f docker-compose.testing.yaml run --rm tests vendor/bin/pest tests/Feature/TenantInfrastructure/Provisioning --compact
docker compose -f docker-compose.testing.yaml run --rm tests vendor/bin/pest tests/Feature/TenantInfrastructure/Provisioning --compact
docker compose exec app vendor/bin/pint --dirty --format agent
docker compose -f docker-compose.testing.yaml run --rm tests vendor/bin/pest --compact
```

Expected: every command passes. The two provisioning runs use the same live test database service. All owned database/role/registry resources must be removed between runs; temporary migration files exist only in the disposable application copy. Existing Step 7 tests and example tests must still pass.

If a test exposes a provisioning defect, stop and share the failure and diff. Do not weaken its assertion or rebuild existing development tenants. The command's stale “Browser access remains disabled until Step 4” success message is preexisting; these tests verify actual provisioning behavior and do not assert that obsolete wording.

After collecting results, discard only the test stack:

```bash
docker compose -f docker-compose.testing.yaml down --volumes
```

Do not use this cleanup command against development Compose. If a process is interrupted before normal cleanup, this test-only shutdown removes residual test databases/roles with their disposable storage. A timeout or residual-resource assertion is a failed check, not successful verification.

| Scope | Coverage |
| --- | --- |
| Step 7 review follow-ups | Redacted guard error and configuration contract assertions |
| Registry, restricted login, database ownership through connection, pgvector | Creation and permission tests |
| Real tenant migrations without platform tables | Temporary tenant migration and table assertions |
| Plaintext credentials hidden from serialization | Creation test |
| Accepted/rejected labels and reserved names | Boundary datasets |
| Production, tenant context, noncentral default, invalid configuration | Rejection tests and unchanged snapshots |
| Repeat creation preserves records and credentials | Creation test rerun and snapshot |
| Unhealthy credentials, elevated privileges, public grants, role membership, ownership, missing database/vector, pending migrations | Failure tests |
| Role/database conflicts preserve preexisting resources | Failure collision dataset |
| Vector setup, migration, and registry failures clean only owned new resources | Failure tests with snapshots, survivor data, and retry |
| Central restoration and lock release | Independent connection lock checks |
| Cross-tenant/platform connection denial and tenant role privileges | Real PostgreSQL permission tests |
| Concurrent same-label creation | Two real processes and observed PostgreSQL lock contention |

Provide the diff, focused results, both consecutive provisioning runs, concurrency result, and complete-suite result. Include any changes made by Pint. These are proposed tests until you run them successfully; leave Step 8 incomplete until review and verification finish. No Step 9 implementation is included.

References: [Laravel console tests](https://laravel.com/framework/docs/13.x/console-tests), [Laravel UUID test controls](https://laravel.com/framework/docs/13.x/strings#method-str-uuid), [Stancl testing](https://tenancyforlaravel.com/docs/v3/testing/), [PostgreSQL advisory lock observations](https://www.postgresql.org/docs/18/view-pg-locks.html). Keep Stancl events and real bootstrappers active; no blanket event, queue, or database mocks are introduced.
