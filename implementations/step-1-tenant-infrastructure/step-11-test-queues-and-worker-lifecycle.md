# Step 11 — Unified Test Stack, Queues, and Worker Lifecycle

Implement manually from the repository root. Scope: [Step 11](../../docs/features/tenant-infrastructure/implementation.md#step-11--tenant-aware-queues-and-worker-lifecycle-tests). Steps 1–10 are prerequisites. Do not change the development Compose file or generate Step 12.

Use **one** `docker-compose.testing.yaml`. It mirrors development's images, service names, PHP entrypoint, Nginx configuration, Redis persistence, worker users, queue commands, health checks, and shutdown timing. Test-only differences: isolated project/network/volumes, credentials, an application copy, and a Pest runner. Main `.env` behavior remains inherited. Run serially; do not run two suites against these shared test services.

Workers remain stopped during ordinary tests. Bounded subprocess workers exercise real Laravel and Stancl queue behavior; a separate lifecycle test below starts and replaces the actual Compose worker services. No queue fakes or replacement tenancy implementation.

## 1. Replace the testing stack

Before editing, remove the **old test stack only**:

```bash
docker compose -f docker-compose.testing.yaml down --volumes --remove-orphans
```

Replace `docker-compose.testing.yaml` completely:

```yaml
name: crownfalcon-tests

x-php: &php
  image: crownfalcon-php:testing
  working_dir: /var/www/html
  env_file: [.env]
  environment: &test-environment
    APP_ENV: testing
    TEST_STACK: crownfalcon-tests
    DB_HOST: postgres
    DB_PORT: "5432"
    DB_DATABASE: crownfalcon_test
    DB_USERNAME: crownfalcon_test_app
    DB_PASSWORD: test-app-password
    POSTGRES_PASSWORD: test-admin-password
    DB_URL: ""
    DB_SSLMODE: disable
    REDIS_HOST: redis
    REDIS_PORT: "6379"
    REDIS_PASSWORD: "null"
    MAIL_MAILER: array
    BROADCAST_CONNECTION: "null"
    COMPOSER_HOME: /tmp/composer
  volumes:
    - .:/source:ro
    - test_app:/var/www/html
    - test_work:/work
  entrypoint: [bash, /source/docker/php/test-entrypoint.sh]
  networks: [application]

services:
  app:
    <<: *php
    build:
      context: ./docker/php
      dockerfile: Dockerfile
    command: [php-fpm]
    depends_on:
      postgres:
        condition: service_healthy
      redis:
        condition: service_healthy
    healthcheck:
      test: [CMD, php, -r, "exit(@fsockopen('127.0.0.1', 9000) ? 0 : 1);"]
      interval: 5s
      timeout: 3s
      retries: 30
      start_period: 30s

  postgres:
    image: pgvector/pgvector:0.8.6-pg18-trixie
    environment:
      POSTGRES_USER: postgres
      POSTGRES_DB: postgres
      POSTGRES_PASSWORD: test-admin-password
      PLATFORM_DB_DATABASE: crownfalcon_test
      PLATFORM_DB_USERNAME: crownfalcon_test_app
      PLATFORM_DB_PASSWORD: test-app-password
    volumes:
      - postgres_data:/var/lib/postgresql
      - ./docker/postgres/10-create-platform.sh:/docker-entrypoint-initdb.d/10-create-platform.sh:ro
    healthcheck:
      test: [CMD-SHELL, "pg_isready -h 127.0.0.1 -U postgres -d postgres"]
      interval: 5s
      timeout: 5s
      retries: 20
      start_period: 10s
    networks: [application]

  redis:
    image: redis:7.4.11-alpine
    command: [redis-server, --appendonly, "yes", --appendfsync, everysec]
    volumes:
      - redis_data:/data
    healthcheck:
      test: [CMD, redis-cli, ping]
      interval: 5s
      timeout: 5s
      retries: 20
    networks: [application]

  nginx:
    image: nginx:1.28.0
    volumes:
      - test_app:/var/www/html:ro
      - ./docker/nginx/default.conf:/etc/nginx/conf.d/default.conf:ro
    depends_on: [app]
    networks: [application]

  worker-central:
    <<: *php
    profiles: [workers]
    pull_policy: never
    init: true
    user: www-data
    command: [php, artisan, "queue:work", central, "--queue=platform", "--sleep=1", "--tries=3", "--backoff=3", "--timeout=60", "--max-time=3600", --no-interaction]
    depends_on:
      app:
        condition: service_healthy
      redis:
        condition: service_healthy
    restart: unless-stopped
    stop_grace_period: 75s

  worker-tenant:
    <<: *php
    profiles: [workers]
    pull_policy: never
    init: true
    user: www-data
    command: [php, artisan, "queue:work", tenant, "--queue=tenants", "--sleep=1", "--tries=3", "--backoff=3", "--timeout=60", "--max-time=3600", --no-interaction]
    depends_on:
      app:
        condition: service_healthy
      redis:
        condition: service_healthy
    restart: unless-stopped
    stop_grace_period: 75s

  tests:
    <<: *php
    profiles: [tests]
    user: www-data
    command: [php, vendor/bin/pest, --compact]
    depends_on:
      app:
        condition: service_healthy

networks:
  application:
    internal: true

volumes:
  postgres_data:
  redis_data:
  test_app:
  test_work:
```

No published test ports or fixed container names. Service names can match development because the projects have different networks and volumes. Keep the project name above; do not override it to the development project.

Replace `docker/php/test-entrypoint.sh` completely:

```bash
#!/usr/bin/env bash
set -euo pipefail

if [[ "${TEST_STACK:-}" != "crownfalcon-tests" || "${APP_ENV:-}" != "testing" ]]; then
    echo 'Refusing to start outside the isolated test stack.' >&2
    exit 1
fi

if [[ "${1:-}" == "php-fpm" ]]; then
    mkdir -p /var/www/html /work
    tar -C /source \
        --exclude='./.git' --exclude='./.env*' --exclude='./auth.json' \
        --exclude='./node_modules' --exclude='./storage' \
        --exclude='./bootstrap/cache' --exclude='./public/hot' \
        --exclude='./public/storage' --exclude='./.phpunit.cache' \
        -cf - . | tar -C /var/www/html -xf -
    cd /var/www/html
    mkdir -p bootstrap/cache storage/framework/cache/data storage/framework/sessions \
        storage/framework/views storage/logs storage/app/private storage/app/public
    : > .env
    printf 'crownfalcon-tests\n' > /work/test-environment
    chown -R www-data:www-data /var/www/html /work
fi

cd /var/www/html
php tests/bootstrap.php
exec app-entrypoint "$@"
```

The wrapper prepares the isolated copy, then delegates to the **same** `app-entrypoint` used in development. Its Composer checks and central migrations still gate PHP-FPM readiness. Workers skip that initialization exactly as they do in development. Assets already built in `public/build` are copied for Step 12; no build is required for the focused tests here.

The copy is refreshed when the app starts, not for every Pest command. After editing source, stop test workers and recreate the test app before rerunning. If you delete or rename source files, reset only `test_app`/the disposable stack to avoid stale copied files. Never recreate the app while tests are running.

### Update the safety guard

In `tests/bootstrap.php`, replace the entire `$expected = [...]` block with:

```php
$expected = [
    'APP_ENV' => 'testing',
    'TEST_STACK' => 'crownfalcon-tests',
    'DB_CONNECTION' => 'central',
    'DB_HOST' => 'postgres',
    'DB_PORT' => '5432',
    'DB_DATABASE' => 'crownfalcon_test',
    'DB_USERNAME' => 'crownfalcon_test_app',
    'DB_URL' => '',
    'REDIS_HOST' => 'redis',
];
```

Keep all workspace, marker, blank `.env`, and cached-configuration checks beneath it unchanged.

In `tests/TestCase.php`, replace **both** `'postgres-test'` expected strings with `'postgres'`, and the `'redis-test'` expected string with `'redis'`. Keep every other assertion and fixture/migration operation unchanged.

In `tests/Unit/TenantInfrastructure/Platform/TestEnvironmentTest.php`, replace its complete `with([...])` dataset with:

```php
->with([
    'development environment' => ['APP_ENV', 'local'],
    'wrong Compose stack' => ['TEST_STACK', 'crownfalcon'],
    'SQLite fallback' => ['DB_CONNECTION', 'sqlite'],
    'external PostgreSQL target' => ['DB_HOST', 'host.docker.internal'],
    'development database' => ['DB_DATABASE', 'crownfalcon_platform'],
    'administrator login' => ['DB_USERNAME', 'postgres'],
    'database URL override' => ['DB_URL', 'pgsql://postgres@postgres/postgres'],
    'external Redis target' => ['REDIS_HOST', 'host.docker.internal'],
]);
```

Retain the two existing test bodies, including the secret-redaction assertion. The service hostname alone no longer distinguishes test from development: project isolation, restricted test identity, the environment marker, and the disposable workspace do.

### First checkpoint — existing tests

```bash
docker compose -f docker-compose.testing.yaml config --quiet
docker compose -f docker-compose.testing.yaml up -d --build --wait app nginx
docker compose -f docker-compose.testing.yaml run --rm tests php artisan test --compact
```

Expected: Steps 7–10 still pass; Nginx's deferred placeholder remains skipped. If app initialization fails, inspect `docker compose -f docker-compose.testing.yaml logs app` and fix it before proceeding. A complete existing `vendor/` is needed in the source copy; the internal network intentionally prevents runtime dependency downloads.

## 2. Add queue fixtures and a bounded real-worker runner

Generate the test files through the development app:

```bash
docker compose exec app php artisan make:test TenantInfrastructure/Queues/QueueIsolationTest --pest --no-interaction
docker compose exec app php artisan make:test TenantInfrastructure/Queues/QueueFailureTest --pest --no-interaction
docker compose exec app php artisan make:test TenantInfrastructure/Queues/WorkerLifecycleTest --pest --no-interaction
```

Create `tests/Support/QueueProbeJob.php` with these complete contents. This test-only job is autoloaded by the existing `Tests\\` development namespace and available in the copied application; do not change `LocalQueueProbe`.

```php
<?php

namespace Tests\Support;

use App\Models\User;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use RuntimeException;

final class QueueProbeJob implements ShouldQueue
{
    use Queueable;

    public function __construct(
        public string $run,
        public int $record,
        public ?string $expectedTenant,
        public string $failure = '',
    ) {}

    public function handle(): void
    {
        if (! app()->environment('testing') || ! preg_match('/\Astep11_[a-f0-9]{12}\z/', $this->run)) {
            throw new RuntimeException('Test queue job outside its isolated environment.');
        }
        $actual = tenancy()->initialized ? (string) tenant()->getTenantKey() : null;
        if ($actual !== $this->expectedTenant) {
            throw new RuntimeException('Wrong queue tenant context.');
        }
        $marker = $actual ?? 'central';
        if (Cache::get($this->run) !== $marker || Storage::disk('local')->get($this->run.'/seed.txt') !== $marker) {
            throw new RuntimeException('Wrong cache or filesystem context.');
        }
        if (app('session')->driver()->get('step11_user') !== null || Auth::guard()->hasUser()) {
            throw new RuntimeException('Previous job leaked session or authentication state.');
        }
        app('session')->driver()->put('step11_user', $marker);
        Auth::guard()->setUser(User::factory()->make(['id' => 987654]));

        if ($this->failure === 'always') {
            throw new RuntimeException('Intentional terminal Step 11 failure.');
        }

        DB::table($this->run)->updateOrInsert(['id' => $this->record], [
            'marker' => $marker,
            'database_name' => DB::selectOne('SELECT current_database() AS name')->name,
            'attempts' => $this->attempts(),
            'worker' => gethostname().':'.getmypid(),
        ]);
        if ($this->failure === 'once' && $this->attempts() === 1) {
            throw new RuntimeException('Intentional retry after an idempotent write.');
        }
    }
}
```

Create `tests/Support/QueueProbe.php` completely:

```php
<?php

namespace Tests\Support;

use App\Models\Tenant;
use Illuminate\Support\Facades\Bus;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Redis;
use Illuminate\Support\Facades\Storage;
use PHPUnit\Framework\Assert;
use Symfony\Component\Process\Process;

final class QueueProbe
{
    public readonly string $run;

    /** @var array<string, string> */
    public array $queues;

    /** @param array<Tenant> $tenants */
    public function __construct(private array $tenants, bool $defaultQueues = false)
    {
        require base_path('tests/bootstrap.php');
        $this->run = 'step11_'.bin2hex(random_bytes(6));
        $this->queues = [
            'central' => $defaultQueues ? 'platform' : $this->run.'_central',
            'tenant' => $defaultQueues ? 'tenants' : $this->run.'_tenant',
        ];
        foreach ($this->queues as $connection => $queue) {
            Assert::assertSame(0, Queue::connection($connection)->size($queue), 'Queue must be empty before this test.');
        }
        foreach ([null, ...$tenants] as $tenant) {
            ProvisioningProbe::connect($tenant)->exec('CREATE TABLE "'.$this->run.'" (id integer PRIMARY KEY, marker text, database_name text, attempts integer, worker text)');
            $this->within($tenant, function () use ($tenant): void {
                $marker = $tenant?->id ?? 'central';
                Cache::put($this->run, $marker, 1800);
                Storage::disk('local')->put($this->run.'/seed.txt', $marker);
            });
        }
    }

    public function within(?Tenant $tenant, callable $callback): mixed
    {
        tenancy()->end();
        try {
            if ($tenant !== null) {
                tenancy()->initialize($tenant);
            }

            return $callback();
        } finally {
            tenancy()->end();
        }
    }

    public function dispatch(?Tenant $tenant, string $connection, int $record, string $failure = ''): void
    {
        $this->within($tenant, function () use ($tenant, $connection, $record, $failure): void {
            Bus::dispatch((new QueueProbeJob($this->run, $record, $connection === 'central' ? null : $tenant?->id, $failure))
                ->onConnection($connection)->onQueue($this->queues[$connection]));
        });
    }

    /** @return array<array<string, mixed>> */
    public function payloads(string $connection): array
    {
        return array_map(
            fn (string $payload): array => json_decode($payload, true, flags: JSON_THROW_ON_ERROR),
            Redis::connection('queue')->lrange('queues:'.$this->queues[$connection], 0, -1),
        );
    }

    /** @return array<array<string, mixed>> */
    public function work(string $connection, int $attempts, int $tries = 3): array
    {
        $journal = '/work/'.$this->run.'.jsonl';
        if (is_file($journal)) {
            unlink($journal);
        }
        $process = new Process([
            PHP_BINARY, 'tests/Support/queue-worker.php', $connection,
            $this->queues[$connection], $this->run, (string) $attempts, (string) $tries,
        ], base_path(), timeout: 90);
        $process->run();
        Assert::assertTrue($process->isSuccessful(), $process->getOutput().$process->getErrorOutput());
        Assert::assertFileExists($journal);
        $rows = array_map(fn (string $line): array => json_decode($line, true, flags: JSON_THROW_ON_ERROR), file($journal, FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES));
        Assert::assertCount($attempts, $rows, 'Worker did not process every expected attempt.');
        foreach ($rows as $row) {
            Assert::assertTrue($row['restored'], json_encode($row));
        }
        Assert::assertCount(1, array_unique(array_column($rows, 'pid')), 'Expected one reused worker process.');

        return $rows;
    }

    /** @return array<array<string, mixed>> */
    public function rows(?Tenant $tenant = null): array
    {
        return ProvisioningProbe::connect($tenant)->query('SELECT * FROM "'.$this->run.'" ORDER BY id')->fetchAll(\PDO::FETCH_ASSOC);
    }

    public function failed(): \Illuminate\Support\Collection
    {
        return DB::connection('central')->table('failed_jobs')
            ->whereIn('queue', array_values($this->queues))->where('payload', 'like', '%'.$this->run.'%')->get();
    }

    public static function waitUntil(callable $condition, string $message, int $seconds = 90): void
    {
        $deadline = microtime(true) + $seconds;
        do {
            clearstatcache();
            if ($condition()) {
                return;
            }
            usleep(100000);
        } while (microtime(true) < $deadline);
        Assert::fail($message);
    }

    public function cleanup(): void
    {
        tenancy()->end();
        foreach ($this->queues as $connection => $queue) {
            Queue::connection($connection)->clear($queue);
        }
        DB::connection('central')->table('failed_jobs')->whereIn('uuid', $this->failed()->pluck('uuid'))->delete();
        foreach ([null, ...$this->tenants] as $tenant) {
            $this->within($tenant, function (): void {
                Cache::forget($this->run);
                Storage::disk('local')->deleteDirectory($this->run);
            });
            ProvisioningProbe::connect($tenant)->exec('DROP TABLE IF EXISTS "'.$this->run.'"');
        }
        $journal = '/work/'.$this->run.'.jsonl';
        if (is_file($journal)) {
            unlink($journal);
        }
    }
}
```

Create `tests/Support/queue-worker.php` completely. It observes the real worker **after** the application's `JobAttempted` cleanup listener; it does not perform cleanup on behalf of the worker.

```php
<?php

use Illuminate\Contracts\Console\Kernel;
use Illuminate\Queue\Events\JobAttempted;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Redis;
use Illuminate\Support\Facades\Storage;
use Stancl\Tenancy\Resolvers\DomainTenantResolver;
use Symfony\Component\Console\Input\ArrayInput;

require dirname(__DIR__).'/bootstrap.php';
$app = require dirname(__DIR__, 2).'/bootstrap/app.php';
$kernel = $app->make(Kernel::class);
$kernel->bootstrap();
[$script, $connection, $queue, $run, $attempts, $tries] = $argv;
if (! in_array($connection, ['central', 'tenant'], true) || ! preg_match('/\Astep11_[a-f0-9]{12}\z/', $run)) {
    throw new RuntimeException('Invalid test worker arguments.');
}
$storage = storage_path();
$root = Storage::disk('local')->path('');
$prefix = Redis::connection('sessions')->client()->getOption(\Redis::OPT_PREFIX);
$queuePrefix = Redis::connection('queue')->client()->getOption(\Redis::OPT_PREFIX);
Event::listen(JobAttempted::class, function (JobAttempted $event) use ($run, $storage, $root, $prefix, $queuePrefix): void {
    $restored = ! tenancy()->initialized
        && tenancy()->tenant === null
        && DB::getDefaultConnection() === 'central'
        && DomainTenantResolver::$currentDomain === null
        && tenancy()->getBootstrappersUsing === null
        && ! (app('cache') instanceof \Stancl\Tenancy\CacheManager)
        && storage_path() === $storage
        && Storage::disk('local')->path('') === $root
        && Redis::connection('sessions')->client()->getOption(\Redis::OPT_PREFIX) === $prefix
        && Redis::connection('queue')->client()->getOption(\Redis::OPT_PREFIX) === $queuePrefix
        && ! Auth::guard()->hasUser()
        && app('session')->driver()->get('step11_user') === null;
    file_put_contents('/work/'.$run.'.jsonl', json_encode([
        'restored' => $restored,
        'pid' => getmypid(),
        'uuid' => $event->job->uuid(),
        'attempt' => $event->job->attempts(),
        'exception' => $event->exception === null ? null : $event->exception::class,
    ], JSON_THROW_ON_ERROR)."\n", FILE_APPEND | LOCK_EX);
});
$input = new ArrayInput([
    'command' => 'queue:work', 'connection' => $connection, '--queue' => $queue,
    '--max-jobs' => (int) $attempts, '--max-time' => 30, '--sleep' => 1,
    '--tries' => (int) $tries, '--backoff' => 3, '--timeout' => 60, '--no-interaction' => true,
]);
$status = $kernel->handle($input);
$kernel->terminate($input, $status);
exit($status);
```

## 3. Test payloads, isolation, and transaction boundaries

Replace `tests/Feature/TenantInfrastructure/Queues/QueueIsolationTest.php` completely:

```php
<?php

use Illuminate\Support\Facades\Bus;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Queue;
use Tests\Support\QueueProbe;
use Tests\Support\QueueProbeJob;

it('runs A then B in one worker and keeps central jobs dispatched from A central', function () {
    $a = $this->tenantFixtures->create();
    $b = $this->tenantFixtures->create();
    $probe = new QueueProbe([$a, $b]);
    try {
        $probe->dispatch($a, 'tenant', 1);
        $probe->dispatch($b, 'tenant', 2);
        $probe->dispatch($a, 'central', 3);
        expect(array_column($probe->payloads('tenant'), 'tenant_id'))->toBe([$a->id, $b->id]);
        expect($probe->payloads('central')[0])->not->toHaveKey('tenant_id');

        $probe->work('tenant', 2);
        expect($probe->rows())->toBe([]);
        expect(Queue::connection('central')->size($probe->queues['central']))->toBe(1);
        $probe->work('central', 1);
        foreach ([[$a, 1, $a->id, $a->tenancy_db_name], [$b, 2, $b->id, $b->tenancy_db_name], [null, 3, 'central', 'crownfalcon_test']] as [$tenant, $id, $marker, $database]) {
            $rows = $probe->rows($tenant);
            expect($rows)->toHaveCount(1);
            expect((int) $rows[0]['id'])->toBe($id);
            expect($rows[0]['marker'])->toBe($marker);
            expect($rows[0]['database_name'])->toBe($database);
        }
        expect($probe->failed())->toHaveCount(0);
    } finally {
        $probe->cleanup();
    }
});

it('publishes jobs only after commit and discards rolled-back jobs', function (string $connection) {
    $tenant = $connection === 'tenant' ? $this->tenantFixtures->create() : null;
    $probe = new QueueProbe($tenant === null ? [] : [$tenant]);
    try {
        $probe->within($tenant, function () use ($probe, $tenant, $connection): void {
            $database = DB::connection();
            foreach ([false, true] as $commit) {
                $database->beginTransaction();
                try {
                    Bus::dispatch((new QueueProbeJob($probe->run, 1, $tenant?->id))
                        ->onConnection($connection)->onQueue($probe->queues[$connection]));
                    expect(Queue::connection($connection)->size($probe->queues[$connection]))->toBe(0);
                    if ($commit) {
                        $database->commit();
                    } else {
                        $database->rollBack();
                        expect(Queue::connection($connection)->size($probe->queues[$connection]))->toBe(0);
                    }
                } finally {
                    if ($database->transactionLevel() > 0) {
                        $database->rollBack();
                    }
                }
            }
        });
        expect(Queue::connection($connection)->size($probe->queues[$connection]))->toBe(1);
        $probe->work($connection, 1);
        expect($probe->rows($tenant))->toHaveCount(1);
        expect($probe->failed())->toHaveCount(0);
    } finally {
        $probe->cleanup();
    }
})->with(['central', 'tenant']);

it('refuses tenant dispatch without tenancy and keeps the queue empty', function () {
    $probe = new QueueProbe([]);
    try {
        expect(fn () => $probe->dispatch(null, 'tenant', 1))->toThrow(LogicException::class);
        expect(Queue::connection('tenant')->size($probe->queues['tenant']))->toBe(0);
        expect($probe->rows())->toBe([]);
    } finally {
        $probe->cleanup();
    }
});
```

Refresh the copied code and run this checkpoint:

```bash
docker compose -f docker-compose.testing.yaml stop worker-central worker-tenant
docker compose -f docker-compose.testing.yaml up -d --force-recreate --wait app
docker compose -f docker-compose.testing.yaml run --rm tests php vendor/bin/pest tests/Feature/TenantInfrastructure/Queues/QueueIsolationTest.php --compact
```

Expected: real queued writes reach only their intended databases; central and tenant queues stay separate; rollback publishes nothing. The worker observer must report restored state after every attempt.

## 4. Test retries, terminal failures, and invalid tenants

Replace `tests/Feature/TenantInfrastructure/Queues/QueueFailureTest.php` completely:

```php
<?php

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Queue;
use Tests\Support\QueueProbe;

it('retries an idempotent write and records terminal failure centrally without poisoning later jobs', function () {
    $a = $this->tenantFixtures->create();
    $b = $this->tenantFixtures->create();
    $probe = new QueueProbe([$a, $b]);
    try {
        $probe->dispatch($a, 'tenant', 1, 'once');
        $probe->dispatch($a, 'tenant', 2, 'always');
        $probe->dispatch($b, 'tenant', 3);
        $journal = $probe->work('tenant', 6);
        expect(array_filter($journal, fn (array $row): bool => $row['exception'] !== null))->toHaveCount(4);
        $rows = $probe->rows($a);
        expect($rows)->toHaveCount(1);
        expect((int) $rows[0]['id'])->toBe(1);
        expect((int) $rows[0]['attempts'])->toBe(2);
        expect($probe->rows($b))->toHaveCount(1);
        expect($probe->rows())->toBe([]);
        $failed = $probe->failed();
        expect($failed)->toHaveCount(1);
        expect($failed[0]->connection)->toBe('tenant');
        expect(json_decode($failed[0]->payload, true)['tenant_id'])->toBe($a->id);
        expect($failed[0]->exception)->toContain('Intentional terminal Step 11 failure');
        expect(Queue::connection('tenant')->size($probe->queues['tenant']))->toBe(0);
    } finally {
        $probe->cleanup();
    }
});

it('fails missing or unresolvable tenant payloads before writes and processes the next healthy job', function (string $kind) {
    $tenant = $this->tenantFixtures->create();
    $probe = new QueueProbe([$tenant]);
    try {
        $probe->dispatch($tenant, 'tenant', 1);
        $payload = $probe->payloads('tenant')[0];
        Queue::connection('tenant')->clear($probe->queues['tenant']);
        if ($kind === 'missing') {
            unset($payload['tenant_id']);
        } else {
            $payload['tenant_id'] = (string) \Illuminate\Support\Str::uuid();
        }
        Queue::connection('tenant')->pushRaw(json_encode($payload, JSON_THROW_ON_ERROR), $probe->queues['tenant']);
        $probe->dispatch($tenant, 'tenant', 2);

        $journal = $probe->work('tenant', 2, tries: 1);
        expect($journal[0]['exception'])->not->toBeNull();
        expect($journal[1]['exception'])->toBeNull();
        expect($probe->rows())->toBe([]);
        $rows = $probe->rows($tenant);
        expect($rows)->toHaveCount(1);
        expect((int) $rows[0]['id'])->toBe(2);
        expect($probe->failed())->toHaveCount(1);
    } finally {
        $probe->cleanup();
    }
})->with(['missing', 'unresolvable']);

it('does not fall back to central data on broken tenant credentials', function () {
    $broken = $this->tenantFixtures->create();
    $healthy = $this->tenantFixtures->create();
    $probe = new QueueProbe([$broken, $healthy]);
    $password = $broken->tenancy_db_password;
    try {
        $probe->dispatch($broken, 'tenant', 1);
        $probe->dispatch($healthy, 'tenant', 2);
        DB::connection('central')->table('tenants')->where('id', $broken->id)
            ->update(['tenancy_db_password' => 'step11-wrong-password']);
        $journal = $probe->work('tenant', 2, tries: 1);
        expect($journal[0]['exception'])->not->toBeNull();
        expect($journal[1]['exception'])->toBeNull();
        expect($probe->rows())->toBe([]);
        expect($probe->rows($broken))->toBe([]);
        expect($probe->rows($healthy))->toHaveCount(1);
        expect($probe->failed())->toHaveCount(1);
    } finally {
        DB::connection('central')->table('tenants')->where('id', $broken->id)->update(['tenancy_db_password' => $password]);
        $probe->cleanup();
    }
});
```

Refresh the app copy as in the previous checkpoint, then:

```bash
docker compose -f docker-compose.testing.yaml run --rm tests php vendor/bin/pest tests/Feature/TenantInfrastructure/Queues/QueueFailureTest.php --compact
```

Expected: the deliberate failures are recorded, retries preserve one row, all attempt observers report restored state, and healthy work continues. Tests temporarily forge only their own queued payloads or fixture credentials and restore them in `finally`.

## 5. Exercise the actual Compose workers and replacement

Replace `tests/Feature/TenantInfrastructure/Queues/WorkerLifecycleTest.php` completely:

```php
<?php

use Illuminate\Support\Facades\Queue;
use Tests\Support\QueueProbe;

it('processes pending platform and tenant jobs after worker creation and replacement', function () {
    if (getenv('STEP11_LIFECYCLE') !== '1') {
        $this->markTestSkipped('Run the Step 11 lifecycle command to control the actual Compose workers.');
    }
    $tenant = $this->tenantFixtures->create();
    $probe = new QueueProbe([$tenant], defaultQueues: true);
    try {
        foreach (['central', 'tenant'] as $connection) {
            expect(config('queue.connections.'.$connection.'.retry_after'))->toBeGreaterThan(60);
            $probe->dispatch($tenant, $connection, 1);
            expect(Queue::connection($connection)->size($probe->queues[$connection]))->toBe(1);
        }
        file_put_contents('/work/step11-ready', 'ready');
        QueueProbe::waitUntil(fn (): bool => count($probe->rows()) === 1 && count($probe->rows($tenant)) === 1, 'Compose workers did not process initial jobs.');
        $centralWorker = $probe->rows()[0]['worker'];
        $tenantWorker = $probe->rows($tenant)[0]['worker'];
        file_put_contents('/work/step11-initial-complete', 'ready');
        QueueProbe::waitUntil(fn (): bool => is_file('/work/step11-workers-stopped'), 'Host did not stop workers.');
        $probe->dispatch($tenant, 'central', 2);
        $probe->dispatch($tenant, 'tenant', 2);
        foreach (['central', 'tenant'] as $connection) {
            expect(Queue::connection($connection)->size($probe->queues[$connection]))->toBe(1);
        }
        file_put_contents('/work/step11-replacement-ready', 'ready');
        QueueProbe::waitUntil(fn (): bool => count($probe->rows()) === 2 && count($probe->rows($tenant)) === 2, 'Replacement workers did not process pending jobs.');
        expect($probe->rows()[1]['worker'])->not->toBe($centralWorker);
        expect($probe->rows($tenant)[1]['worker'])->not->toBe($tenantWorker);
        foreach (['central', 'tenant'] as $connection) {
            QueueProbe::waitUntil(fn (): bool => Queue::connection($connection)->size($probe->queues[$connection]) === 0, 'Worker did not acknowledge its jobs.');
        }
        expect($probe->failed())->toHaveCount(0);
    } finally {
        $probe->cleanup();
    }
});
```

Refresh the app copy, then run the following **single block from the host**. It starts Pest, waits for the test's readiness markers, controls the two real workers, and returns Pest's exit status. No Docker socket is mounted in containers. The test project must not contain unrelated jobs; the test refuses nonempty default queues before starting.

```bash
bash <<'SH'
set -euo pipefail
compose() { docker compose -f docker-compose.testing.yaml "$@"; }
compose stop worker-central worker-tenant
compose exec -T app rm -f /work/step11-ready /work/step11-initial-complete /work/step11-workers-stopped /work/step11-replacement-ready
runner_pid=''
finish() {
    compose stop worker-central worker-tenant >/dev/null 2>&1 || true
    if [[ -n "$runner_pid" ]]; then
        kill "$runner_pid" 2>/dev/null || true
        docker stop -t 10 crownfalcon-tests-lifecycle >/dev/null 2>&1 || true
    fi
}
trap finish EXIT
compose run --name crownfalcon-tests-lifecycle --rm -T -e STEP11_LIFECYCLE=1 tests php vendor/bin/pest tests/Feature/TenantInfrastructure/Queues/WorkerLifecycleTest.php --compact &
runner_pid=$!
wait_marker() {
    local marker="$1"
    local deadline=$((SECONDS + 120))
    until compose exec -T app test -f "/work/$marker"; do
        if ! kill -0 "$runner_pid" 2>/dev/null || (( SECONDS >= deadline )); then
            echo "Lifecycle test did not reach $marker" >&2
            return 1
        fi
        sleep 1
    done
}
wait_marker step11-ready
compose up -d worker-central worker-tenant
wait_marker step11-initial-complete
compose stop worker-central worker-tenant
compose exec -T app touch /work/step11-workers-stopped
wait_marker step11-replacement-ready
compose up -d --force-recreate worker-central worker-tenant
wait "$runner_pid"
runner_pid=''
SH
```

Expected: a passing lifecycle test, different worker identities after replacement, no lost pending jobs, and both worker services stopped afterward. Startup ordering is enforced by the same app-health dependency as development. Step 12 adds cold-start failure and complete persistence checks.

## 6. Final verification and repeatability

First verify that the final resolved test configuration still matches the development runtime settings. Run this read-only check from the host (Python 3 required); it prints no environment values or credentials:

```bash
python3 <<'PYTHON'
import json
import subprocess

def services(path):
    return json.loads(subprocess.check_output([
        'docker', 'compose', '-f', path, '--profile', '*', 'config', '--format', 'json'
    ], text=True))['services']

dev = services('docker-compose.yaml')
test = services('docker-compose.testing.yaml')
assert set(test) == {'app', 'postgres', 'redis', 'nginx', 'worker-central', 'worker-tenant', 'tests'}
for name in ['postgres', 'redis', 'nginx']:
    assert test[name]['image'] == dev[name]['image'], name + ': image drift'
for name in ['app', 'postgres', 'redis']:
    assert test[name]['healthcheck'] == dev[name]['healthcheck'], name + ': health check drift'
assert test['app']['build'] == dev['app']['build'], 'PHP build drift'
assert all(test[name]['image'] == test['app']['image'] for name in ['tests', 'worker-central', 'worker-tenant']), 'PHP image mismatch within test stack'
assert test['redis']['command'] == dev['redis']['command'], 'Redis persistence command drift'
for name in ['worker-central', 'worker-tenant']:
    for key in ['command', 'user', 'init', 'restart', 'stop_grace_period', 'depends_on']:
        assert test[name][key] == dev[name][key], name + ': ' + key + ' drift'
for name, service in test.items():
    assert not service.get('ports'), name + ': unexpected published ports'
    assert not service.get('container_name'), name + ': fixed service container name'
print('PASS: test services match development runtime settings and publish no ports')
PYTHON
```


Format the manually implemented PHP files, refresh the isolated copy, and run focused tests twice followed by the full suite:

```bash
docker compose exec app vendor/bin/pint --dirty --format agent
docker compose -f docker-compose.testing.yaml stop worker-central worker-tenant
docker compose -f docker-compose.testing.yaml up -d --force-recreate --wait app
docker compose -f docker-compose.testing.yaml run --rm tests php vendor/bin/pest tests/Feature/TenantInfrastructure/Queues --compact
docker compose -f docker-compose.testing.yaml run --rm tests php vendor/bin/pest tests/Feature/TenantInfrastructure/Queues --compact
docker compose -f docker-compose.testing.yaml run --rm tests php artisan test --compact
```

Run Section 5 again after this refresh. The ordinary suite explicitly skips the host-controlled lifecycle test and the Step 12 Nginx placeholder; the dedicated lifecycle run must execute and pass. Do not count either skip as coverage.

Normal test shutdown, preserving data for restart checks:

```bash
docker compose -f docker-compose.testing.yaml --profile workers --profile tests down
```

Destructive **test-only** reset, when finished or after an interrupted run:

```bash
docker compose -f docker-compose.testing.yaml --profile workers --profile tests down --volumes --remove-orphans
```

Update `tests/commands.md` to these complete contents so the old argument convention cannot accidentally be reused:

````markdown
# Testing

All tests use `docker-compose.testing.yaml`; never run them in the development app.

```bash
docker compose -f docker-compose.testing.yaml up -d --build --wait app nginx
docker compose -f docker-compose.testing.yaml run --rm tests php artisan test --compact
```

After changing source, stop test workers and refresh the app copy before rerunning:

```bash
docker compose -f docker-compose.testing.yaml stop worker-central worker-tenant
docker compose -f docker-compose.testing.yaml up -d --force-recreate --wait app
```

Run serially. Ordinary runs intentionally skip the host-controlled worker lifecycle test and the deferred Nginx test. Run the lifecycle block in the Step 11 implementation separately; Step 12 will add real Nginx verification using this same Compose file.

Normal shutdown preserves test volumes:

```bash
docker compose -f docker-compose.testing.yaml --profile workers --profile tests down
```

To delete disposable test data and copied code:

```bash
docker compose -f docker-compose.testing.yaml --profile workers --profile tests down --volumes --remove-orphans
```
````

## Completion handoff

Send the diff, existing-suite regression result, focused queue results, full-suite result, and the dedicated lifecycle result. Confirm that development data was untouched. Keep deliberate job failures distinguishable from failed assertions.

Coverage added: Stancl payloads and tenant initialization; separate queues; A/B/central database, cache, file, session and auth boundaries; after-commit/rollback; missing context; malformed tenant payloads; broken credentials; retry idempotency; central failed-job recording; cleanup after every attempt; and pending jobs processed by replacement Compose workers.

This file supplies implementation instructions, not runtime evidence. Do not mark Step 11 complete until the developer implements and verifies it. Step 12 uses this same stack for Nginx, shared builds, cold startup, persistence, and final regression.

Sources: [Stancl queue recommendations](https://tenancyforlaravel.com/docs/v3/queues/), [Laravel queue workers and events](https://laravel.com/docs/13.x/queues), and [Docker Compose profiles](https://docs.docker.com/compose/how-tos/profiles/). APIs were checked against installed Laravel 13.30.1 and Stancl Tenancy 3.10.1.
