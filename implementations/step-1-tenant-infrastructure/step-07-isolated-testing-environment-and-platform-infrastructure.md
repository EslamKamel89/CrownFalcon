# Step 7 — Isolated Testing Environment and Platform Infrastructure

Implement manually from the repository root. This file is instructions, not evidence of passing tests. Scope: [Step 7](../../docs/features/tenant-infrastructure/implementation.md#step-7--isolated-testing-environment-and-platform-infrastructure).

Use the installed Laravel 13, Pest 5, and Stancl Tenancy 3 packages. No dependency changes. Steps 8–11 add the remaining feature coverage; Nginx and full startup/persistence checks belong to Steps 9 and 12.

## 1. Create the isolated stack

Create `docker-compose.testing.yaml` with this complete content. Always use this file alone, never merge it with development Compose. There are no published ports, development networks, or shared writable application mounts. Passwords below belong only to disposable test services.

```yaml
name: crownfalcon-tests

services:
    tests:
        build:
            context: ./docker/php
        working_dir: /work/app
        entrypoint: ["bash", "/source/docker/php/test-entrypoint.sh"]
        command: ["vendor/bin/pest", "--compact"]
        environment:
            APP_NAME: CrownFalconTests
            APP_ENV: testing
            APP_DEBUG: "true"
            APP_URL: http://localhost
            PLATFORM_DOMAIN: localhost
            APP_KEY: "base64:AAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAA="
            APP_MAINTENANCE_DRIVER: file
            BCRYPT_ROUNDS: "4"
            LOG_CHANNEL: stderr
            DB_CONNECTION: central
            DB_HOST: postgres-test
            DB_PORT: "5432"
            DB_DATABASE: crownfalcon_test
            DB_USERNAME: crownfalcon_test_app
            DB_PASSWORD: test-app-password
            POSTGRES_PASSWORD: test-admin-password
            DB_URL: ""
            DB_SSLMODE: disable
            CACHE_STORE: redis
            CACHE_PREFIX: crownfalcon-test-cache
            SESSION_DRIVER: redis
            SESSION_CONNECTION: sessions
            SESSION_STORE: sessions
            SESSION_DOMAIN: "null"
            SESSION_SECURE_COOKIE: "false"
            QUEUE_CONNECTION: central
            REDIS_CLIENT: phpredis
            REDIS_HOST: redis-test
            REDIS_PORT: "6379"
            REDIS_PASSWORD: "null"
            REDIS_PREFIX: "crownfalcon-test:"
            REDIS_PERSISTENT: "false"
            MAIL_MAILER: array
            BROADCAST_CONNECTION: "null"
        volumes:
            - .:/source:ro
        tmpfs:
            - /work
        depends_on:
            postgres-test:
                condition: service_healthy
            redis-test:
                condition: service_healthy
        networks: [testing]

    postgres-test:
        image: pgvector/pgvector:0.8.6-pg18-trixie
        environment:
            POSTGRES_USER: postgres
            POSTGRES_DB: postgres
            POSTGRES_PASSWORD: test-admin-password
            PLATFORM_DB_DATABASE: crownfalcon_test
            PLATFORM_DB_USERNAME: crownfalcon_test_app
            PLATFORM_DB_PASSWORD: test-app-password
        volumes:
            - ./docker/postgres/10-create-platform.sh:/docker-entrypoint-initdb.d/10-create-platform.sh:ro
        tmpfs:
            - /var/lib/postgresql
        healthcheck:
            test: ["CMD-SHELL", "pg_isready -h 127.0.0.1 -U postgres -d postgres"]
            interval: 2s
            timeout: 3s
            retries: 30
        networks: [testing]

    redis-test:
        image: redis:7.4.11-alpine
        command: ["redis-server", "--save", "", "--appendonly", "no"]
        tmpfs:
            - /data
        healthcheck:
            test: ["CMD", "redis-cli", "ping"]
            interval: 2s
            timeout: 3s
            retries: 30
        networks: [testing]

networks:
    testing:
        internal: true
```

Create `docker/php/test-entrypoint.sh`:

```bash
#!/usr/bin/env bash
set -euo pipefail

mkdir -p /work/app
# Copy code and installed dependencies, excluding development state and credentials.
tar -C /source \
    --exclude='./.git' --exclude='./.env*' --exclude='./auth.json' \
    --exclude='./node_modules' --exclude='./storage' \
    --exclude='./bootstrap/cache' --exclude='./public/build' \
    --exclude='./public/hot' --exclude='./public/storage' \
    --exclude='./.phpunit.cache' \
    -cf - . | tar -C /work/app -xf -

cd /work/app
mkdir -p bootstrap/cache storage/framework/cache/data storage/framework/sessions \
    storage/framework/views storage/logs storage/app/private storage/app/public
printf 'crownfalcon-tests\n' > /work/test-environment
php tests/bootstrap.php
exec php "$@"
```

The existing development `vendor/` must be installed. Each test container copies the checkout into disposable storage, including dependencies, and excludes development `.env`, compiled assets, caches, and private files. No host permissions or executable bit change is needed for this Bash entrypoint.

## 2. Guard the test environment before Laravel boots

Create `tests/bootstrap.php`:

```php
<?php

declare(strict_types=1);

$expected = [
    'APP_ENV' => 'testing',
    'DB_CONNECTION' => 'central',
    'DB_HOST' => 'postgres-test',
    'DB_PORT' => '5432',
    'DB_DATABASE' => 'crownfalcon_test',
    'DB_USERNAME' => 'crownfalcon_test_app',
    'DB_URL' => '',
    'REDIS_HOST' => 'redis-test',
];

foreach ($expected as $name => $value) {
    if (getenv($name) !== $value) {
        throw new RuntimeException("Unsafe test environment: {$name}");
    }
}

if (realpath(dirname(__DIR__)) !== '/work/app'
    || @file_get_contents('/work/test-environment') !== "crownfalcon-tests\n"
    || is_file(dirname(__DIR__).'/bootstrap/cache/config.php')
    || is_file(dirname(__DIR__).'/.env')
    || is_file(dirname(__DIR__).'/.env.testing')) {
    throw new RuntimeException('Unsafe test workspace. Use the testing Compose file.');
}

require_once dirname(__DIR__).'/vendor/autoload.php';
```

Replace all of `phpunit.xml`:

```xml
<?xml version="1.0" encoding="UTF-8"?>
<phpunit xmlns:xsi="http://www.w3.org/2001/XMLSchema-instance"
         xsi:noNamespaceSchemaLocation="vendor/phpunit/phpunit/phpunit.xsd"
         bootstrap="tests/bootstrap.php"
         colors="true">
    <testsuites>
        <testsuite name="Unit">
            <directory>tests/Unit</directory>
        </testsuite>
        <testsuite name="Feature">
            <directory>tests/Feature</directory>
        </testsuite>
    </testsuites>
    <source>
        <include>
            <directory>app</directory>
        </include>
    </source>
</phpunit>
```

Compose supplies test environment values. Do not add forced XML overrides that hide unsafe command-line environment values. Direct test execution outside the isolated runner intentionally fails.

Create `tests/Pest.php`:

```php
<?php

pest()->extend(Tests\TestCase::class)->in('Feature');
```

Preserve both existing example tests.

## 3. Add minimal tenant fixture ownership and cleanup

Create `tests/Support/TenantFixtures.php`. This helper uses the existing provisioning command; it does not replace Stancl or test every provisioning branch yet.

```php
<?php

namespace Tests\Support;

use App\Models\Tenant;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use RuntimeException;
use Stancl\Tenancy\Database\Models\Domain;

final class TenantFixtures
{
    /** @var array<string, array{database: string, role: string}> */
    private array $owned = [];

    public function create(): Tenant
    {
        $label = 'test-'.bin2hex(random_bytes(6));
        $exit = Artisan::call('tenants:create-local', ['subdomain' => $label]);
        $domain = Domain::query()->where('domain', $label)->first();
        $tenant = $domain?->tenant;

        if ($tenant instanceof Tenant) {
            $this->owned[(string) $tenant->getTenantKey()] = [
                'database' => $tenant->tenancy_db_name,
                'role' => $tenant->tenancy_db_username,
            ];
        }

        if ($exit !== 0 || ! $tenant instanceof Tenant) {
            throw new RuntimeException('Test tenant creation failed: '.Artisan::output());
        }

        return $tenant;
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

Replace all of `tests/TestCase.php`:

```php
<?php

namespace Tests;

use Illuminate\Foundation\Testing\TestCase as BaseTestCase;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Tests\Support\TenantFixtures;

abstract class TestCase extends BaseTestCase
{
    protected TenantFixtures $tenantFixtures;

    protected function setUp(): void
    {
        require __DIR__.'/bootstrap.php';
        parent::setUp();

        $this->assertSame('testing', app()->environment());
        $this->assertSame('central', DB::getDefaultConnection());
        $this->assertSame('postgres-test', config('database.connections.central.host'));
        $this->assertSame('crownfalcon_test', config('database.connections.central.database'));
        $this->assertEmpty(config('database.connections.central.url'));
        $this->assertSame('postgres-test', config('database.connections.provisioning.host'));
        foreach (['default', 'cache', 'sessions', 'queue'] as $connection) {
            $this->assertSame('redis-test', config("database.redis.{$connection}.host"));
        }

        $this->tenantFixtures = new TenantFixtures;
        $this->withoutVite();
        $this->assertSame(0, Artisan::call('migrate', [
            '--database' => 'central',
            '--no-interaction' => true,
        ]), Artisan::output());
    }

    protected function tearDown(): void
    {
        try {
            if (isset($this->tenantFixtures)) {
                $this->tenantFixtures->cleanup();
            }
        } finally {
            parent::tearDown();
        }
    }
}
```

Migrations apply pending changes; no `migrate:fresh`, global database transaction, or `RefreshDatabase` is used. Tests own their records. Whole-stack removal below discards all test-only services after verification.

## 4. Add platform and test-environment checks

Generate the two test files using the existing app container, then replace their contents with the complete code below:

```bash
docker compose exec app php artisan make:test PlatformInfrastructureTest --pest --no-interaction
docker compose exec app php artisan make:test TestEnvironmentTest --pest --unit --no-interaction
```

Replace `tests/Feature/PlatformInfrastructureTest.php`:

```php
<?php

use App\Models\User;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Redis;
use Illuminate\Support\Facades\Schema;

it('connects to the platform database as its restricted application role', function () {
    $identity = DB::selectOne('SELECT current_database() AS database, current_user AS username');

    expect($identity->database)->toBe('crownfalcon_test')
        ->and($identity->username)->toBe('crownfalcon_test_app');
});

it('applies platform migrations and preserves records when migrations run again', function () {
    foreach (['users', 'sessions', 'cache', 'jobs', 'failed_jobs', 'job_batches', 'tenants', 'domains', 'roles', 'permissions'] as $table) {
        expect(Schema::connection('central')->hasTable($table))->toBeTrue();
    }
    $user = User::factory()->create();

    try {
        expect(Artisan::call('migrate', ['--database' => 'central', '--no-interaction' => true]))->toBe(0);
        expect(User::find($user->id)?->email)->toBe($user->email);
    } finally {
        $user->delete();
    }
});

it('executes a vector query in the platform database', function () {
    $result = DB::selectOne("SELECT '[1,2,3]'::vector <-> '[1,2,4]'::vector AS distance");

    expect((float) $result->distance)->toBe(1.0);
});

it('denies database and role creation to the platform login', function (string $kind) {
    $name = 'test_denied_'.bin2hex(random_bytes(6));
    $pdo = DB::connection('central')->getPdo();
    $sqlState = null;

    try {
        $pdo->exec('CREATE '.$kind.' "'.$name.'"');
    } catch (PDOException $exception) {
        $sqlState = $exception->getCode();
    } finally {
        DB::connection('provisioning')->unprepared('DROP '.$kind.' IF EXISTS "'.$name.'"');
    }

    expect($sqlState)->toBe('42501');
})->with(['DATABASE', 'ROLE']);

it('connects to separate real Redis databases and removes its probe keys', function () {
    $key = 'step7:'.bin2hex(random_bytes(6));
    $connections = ['default', 'cache', 'sessions', 'queue'];

    try {
        foreach ($connections as $connection) {
            Redis::connection($connection)->set($key, $connection);
        }
        foreach ($connections as $connection) {
            expect(Redis::connection($connection)->get($key))->toBe($connection);
        }
    } finally {
        foreach ($connections as $connection) {
            Redis::connection($connection)->del($key);
        }
    }

    foreach ($connections as $connection) {
        expect((int) Redis::connection($connection)->exists($key))->toBe(0);
    }
});

it('cleans owned tenant resources after successful and exceptional fixture use', function (bool $fail) {
    $tenant = $this->tenantFixtures->create();
    $id = (string) $tenant->getTenantKey();
    $database = $tenant->tenancy_db_name;
    $role = $tenant->tenancy_db_username;
    $caught = false;

    try {
        tenancy()->initialize($tenant);
        expect(DB::selectOne('SELECT current_database() AS name')->name)->toBe($database);
        if ($fail) {
            throw new RuntimeException('Intentional fixture consumer failure');
        }
    } catch (RuntimeException $exception) {
        if ($exception->getMessage() !== 'Intentional fixture consumer failure') {
            throw $exception;
        }
        $caught = true;
    } finally {
        $this->tenantFixtures->cleanup();
    }

    expect($caught)->toBe($fail)
        ->and(tenancy()->initialized)->toBeFalse()
        ->and(DB::getDefaultConnection())->toBe('central');
    expect(DB::connection('central')->table('tenants')->where('id', $id)->exists())->toBeFalse();
    expect(DB::connection('central')->table('domains')->where('tenant_id', $id)->exists())->toBeFalse();
    expect(DB::connection('provisioning')->select('SELECT 1 FROM pg_database WHERE datname = ?', [$database]))->toBe([]);
    expect(DB::connection('provisioning')->select('SELECT 1 FROM pg_roles WHERE rolname = ?', [$role]))->toBe([]);
})->with([false, true]);
```

Replace `tests/Unit/TestEnvironmentTest.php`:

```php
<?php

use Symfony\Component\Process\Process;

it('rejects unsafe test configuration before loading the application', function (string $name, string $value) {
    $process = new Process(
        [PHP_BINARY, 'tests/bootstrap.php'],
        dirname(__DIR__, 2),
        [$name => $value],
    );
    $process->run();

    expect($process->isSuccessful())->toBeFalse();
    expect($process->getOutput().$process->getErrorOutput())->toContain('Unsafe test environment: '.$name);
})->with([
    'development environment' => ['APP_ENV', 'local'],
    'SQLite fallback' => ['DB_CONNECTION', 'sqlite'],
    'development PostgreSQL' => ['DB_HOST', 'postgres'],
    'development database' => ['DB_DATABASE', 'crownfalcon_platform'],
    'administrator login' => ['DB_USERNAME', 'postgres'],
    'database URL override' => ['DB_URL', 'pgsql://postgres@postgres/postgres'],
    'development Redis' => ['REDIS_HOST', 'redis'],
]);
```

## 5. Run and verify

All commands below run from the repository root. Do not run the tests using the development `app` service. Do not run these suites in parallel yet.

```bash
docker compose -f docker-compose.testing.yaml build tests
docker compose -f docker-compose.testing.yaml run --rm tests vendor/bin/pest tests/Unit/TestEnvironmentTest.php --compact
docker compose -f docker-compose.testing.yaml run --rm tests vendor/bin/pest tests/Feature/PlatformInfrastructureTest.php --compact
docker compose -f docker-compose.testing.yaml run --rm tests vendor/bin/pest tests/Feature/PlatformInfrastructureTest.php --compact
docker compose -f docker-compose.testing.yaml run --rm tests vendor/bin/pest --compact
```

Expected: every run passes, including the preserved example tests. Both platform runs use the same live test PostgreSQL service, proving rerun safety. The Redis probe cleans its keys; fixture checks prove database/role/registry cleanup on both successful and exceptional use. Nginx and a frontend build are not required; Vite is disabled only inside the Laravel test base class.

Verify rejection through the actual runner:

```bash
docker compose -f docker-compose.testing.yaml run --rm -e DB_HOST=postgres tests vendor/bin/pest --compact
```

Expected: nonzero exit with `Unsafe test environment: DB_HOST`, before Laravel boots or migrations run. This is the one deliberately failing command.

Format the PHP files you added/changed using the existing development container:

```bash
docker compose exec app vendor/bin/pint --dirty --format agent
```

Then repeat the full test command above. Share any formatter changes in the review diff. If Step 6's `bootQueue()` still lacks its `: void` return type, retain that already-recorded review follow-up; it is not silently fixed by this step.

Inspect the test stack and development stack separately:

```bash
docker compose -f docker-compose.testing.yaml ps
docker compose ps
```

Expected: only test services use the `crownfalcon-tests` project; no host ports are published by it. Confirm your existing platform/tenant pages and development records remain available and unchanged. The test runner has only a read-only source mount, no development network membership, and an application copy containing no development `.env` or storage.

After verification, remove only the disposable test stack:

```bash
docker compose -f docker-compose.testing.yaml down
```

The test services use temporary storage, so this discards their data. Do not run development volume-deletion commands. For a failed test run, inspect output first, then use the same test-only shutdown command. Start the next test run with `run --rm` as above; Compose starts healthy dependencies automatically.

## Completion and review handoff

Provide the code diff, focused results, both consecutive platform runs, complete-suite result, deliberate rejection result, and confirmation that development data remained unchanged. Step 7 is complete only after review and passing verification; do not generate Step 8 yet.

| Accepted behavior | Test/check in this step |
| --- | --- |
| Named central PostgreSQL connection and restricted login | Platform identity test |
| Central migrations and preservation on repeat migration | Platform migration test |
| Platform pgvector | Vector query test |
| Platform role cannot create databases or roles | Permission denial dataset |
| Real, separate Redis test connections | Redis probe test |
| Safe test targets without SQLite/development fallback | Bootstrap guard and rejection dataset |
| Owned temporary tenant resources cleaned after success/failure | Fixture cleanup dataset |
| Repeatable suite without development mutations | Two consecutive runs and isolation checks |
| Routing/assets, full provisioning boundaries, cache/session/files, jobs, startup/persistence | Remain explicitly assigned to Steps 8–12 |

On the later authorized documentation update, record this coverage and actual results in the feature plan. Do not mark unimplemented test scopes as covered.

References: [Laravel testing](https://laravel.com/framework/docs/13.x/testing), [Pest configuration](https://pestphp.com/docs/configuring-tests), [Stancl testing](https://tenancyforlaravel.com/docs/v3/testing/). Stancl warns against blanket event fakes and in-memory SQLite/default-connection refresh strategies with automatic multi-database tenancy.
