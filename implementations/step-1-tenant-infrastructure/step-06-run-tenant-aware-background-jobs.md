# Step 6 — Run tenant-aware background jobs

Implements [Step 6 of the approved plan](../../docs/features/tenant-infrastructure/implementation.md#step-6--run-tenant-aware-background-jobs). Apply manually from the repository root. Steps 1–5 must pass first.

Stancl attaches `tenant_id`, resolves tenants, and initializes tenancy. Laravel supplies Redis queues, retries, failed-job storage, and workers. The only additional hooks reject tenant jobs dispatched without tenant context and clean up after retryable exceptions, which Stancl 3.10's success/terminal-failure listeners do not cover.

No Horizon, custom queue driver, tenant resolver, or additional Redis server is needed. Keep the existing plaintext credentials and shared User model.

## 1. Configure queues and confirm payloads

In `.env` and `.env.example`, replace `QUEUE_CONNECTION=database` with:

```dotenv
QUEUE_CONNECTION=central
```

In `docker-compose.yaml`, change the app environment's `QUEUE_CONNECTION: database` to:

```yaml
            QUEUE_CONNECTION: central
```

In `config/queue.php`, replace:

```php
    'default' => env('QUEUE_CONNECTION', 'database'),
```

with:

```php
    'default' => env('QUEUE_CONNECTION', 'central'),
```

Insert these two complete entries immediately after `'connections' => [`:

```php
        'central' => [
            'driver' => 'redis',
            'connection' => 'queue',
            'queue' => 'platform',
            'retry_after' => 90,
            'block_for' => 2,
            'after_commit' => true,
            'central' => true,
        ],

        'tenant' => [
            'driver' => 'redis',
            'connection' => 'queue',
            'queue' => 'tenants',
            'retry_after' => 90,
            'block_for' => 2,
            'after_commit' => true,
            'central' => false,
        ],
```

Keep all other queue entries, batching, and failed-job configuration unchanged. Their database connection remains central. Existing pending database jobs are not migrated or deleted; the new workers process only the two Redis connections.

In `config/tenancy.php`, replace the commented queue bootstrapper line inside `'bootstrappers'` with:

```php
        \Stancl\Tenancy\Bootstrappers\QueueTenancyBootstrapper::class,
```

Keep the other four enabled bootstrappers and their order. Keep only `sessions` in `tenancy.redis.prefixed_connections`: the existing Redis `queue` connection must not receive a tenant prefix.

### Queue lifecycle hooks

In `app/Providers/TenancyServiceProvider.php`, add these imports alongside the existing imports, once each:

```php
use Illuminate\Queue\Events\JobAttempted;
use Illuminate\Queue\Events\JobProcessing;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Session;
use LogicException;
use Stancl\Tenancy\Resolvers\DomainTenantResolver;
```

Insert the following complete block **inside `boot()`**, immediately after `$this->makeTenancyMiddlewareHighestPriority();`:

```php
        Queue::createPayloadUsing(function (string $connection): array {
            if ($connection === 'tenant' && ! tenancy()->initialized) {
                throw new LogicException('Initialize tenancy before dispatching to the tenant queue.');
            }

            return [];
        });

        Queue::before(function (JobProcessing $event): void {
            if ($event->connectionName === 'tenant' && ! tenancy()->initialized) {
                throw new LogicException('A tenant queue job must have a resolvable tenant.');
            }
        });

        Event::listen(JobAttempted::class, function (JobAttempted $event): void {
            if (! in_array($event->connectionName, ['central', 'tenant'], true)) {
                return;
            }

            try {
                tenancy()->end();
            } finally {
                DomainTenantResolver::$currentDomain = null;
                app('session')->forgetDrivers();
                app()->forgetInstance('session.store');
                Session::clearResolvedInstance('session');
                Auth::forgetGuards();
            }
        });
```

Stancl's listener runs before the application `Queue::before` check. The application does not write `tenant_id` or look up tenants itself. `JobAttempted` runs after each worker attempt, including exceptions and terminal failures, so cleanup finishes before the next job. These hooks apply to the two asynchronous connections; they do not change synchronous dispatch semantics.

The default queue is deliberately central. Tenant code must select `onConnection('tenant')` while tenancy is initialized. Use `onConnection('central')` for platform jobs, including those dispatched inside tenant requests. Dispatch after transaction commit; make business jobs idempotent because retries can repeat side effects.

Run:

```bash
docker compose up -d --force-recreate app
docker compose restart nginx
docker compose exec app php artisan config:clear --no-interaction
docker compose exec app php artisan event:clear --no-interaction
docker compose exec app php artisan config:show queue --no-interaction
```

Expected: default `central`; central and tenant queue connections both use Redis connection `queue`, different queue names, and `retry_after=90`. Resolve configuration/startup errors before proceeding.

## 2. Add workers using the existing PHP image

In `docker-compose.yaml`, insert this line directly below `app:` and before its `build:` entry:

```yaml
        image: crownfalcon-php:local
```

Change the app's `environment:` line to this YAML anchor, preserving its entire existing mapping:

```yaml
        environment: &app-environment
```

Insert this healthcheck inside `app`, immediately before its `depends_on:` entry:

```yaml
        healthcheck:
            test: ["CMD", "php", "-r", "exit(@fsockopen('127.0.0.1', 9000) ? 0 : 1);"]
            interval: 5s
            timeout: 3s
            retries: 30
            start_period: 30s
```

PHP-FPM starts only after the existing entrypoint finishes Composer setup and central migrations. Workers wait for that healthcheck instead of rerunning setup.

Insert these complete services immediately before the top-level `networks:` block. Both are indented under `services`, like `app` and `redis`:

```yaml
    worker-central:
        image: crownfalcon-php:local
        init: true
        user: www-data
        working_dir: /var/www/html
        environment: *app-environment
        volumes:
            - .:/var/www/html
        command: ["php", "artisan", "queue:work", "central", "--queue=platform", "--sleep=1", "--tries=3", "--backoff=3", "--timeout=60", "--max-time=3600", "--no-interaction"]
        depends_on:
            app:
                condition: service_healthy
            redis:
                condition: service_healthy
        restart: unless-stopped
        stop_grace_period: 75s
        networks:
            - application

    worker-tenant:
        image: crownfalcon-php:local
        init: true
        user: www-data
        working_dir: /var/www/html
        environment: *app-environment
        volumes:
            - .:/var/www/html
        command: ["php", "artisan", "queue:work", "tenant", "--queue=tenants", "--sleep=1", "--tries=3", "--backoff=3", "--timeout=60", "--max-time=3600", "--no-interaction"]
        depends_on:
            app:
                condition: service_healthy
            redis:
                condition: service_healthy
        restart: unless-stopped
        stop_grace_period: 75s
        networks:
            - application
```

The worker timeout is shorter than the 90-second retry interval. Docker provides restart supervision; each worker handles one context category. Job-specific timeouts must also remain below `retry_after`.

Build and start:

```bash
docker compose build app
docker compose up -d app redis nginx worker-central worker-tenant
docker compose restart nginx
docker compose ps
docker compose logs --tail=30 worker-central worker-tenant
```

Expected: app healthy, both workers running, no missing dependencies or database errors. The existing PHP entrypoint skips its PHP-FPM initialization block for worker commands.

After changing job code, restart the workers so they load it:

```bash
docker compose restart worker-central worker-tenant
```

Do not clear Redis or cache to restart workers.

## 3. Add one local verification job

This job writes only to uniquely named verification tables. It is not a business feature and refuses production execution.

Generate:

```bash
docker compose exec app php artisan make:job LocalQueueProbe --no-interaction
```

Replace **all contents** of `app/Jobs/LocalQueueProbe.php` with:

```php
<?php

namespace App\Jobs;

use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Support\Facades\DB;
use RuntimeException;

class LocalQueueProbe implements ShouldQueue
{
    use Queueable;

    public function __construct(
        public string $run,
        public int $recordId,
        public string $value,
        public ?string $expectedTenant,
        public bool $failOnce = false,
        public bool $alwaysFail = false,
    ) {}

    public function handle(): void
    {
        if (! app()->environment('local') || preg_match('/\A[a-f0-9]{12}\z/', $this->run) !== 1) {
            throw new RuntimeException('This verification job is local-only.');
        }

        $actualTenant = tenancy()->initialized ? (string) tenancy()->tenant->getTenantKey() : null;

        if ($actualTenant !== $this->expectedTenant) {
            throw new RuntimeException('Unexpected tenant context.');
        }

        if ($this->alwaysFail) {
            throw new RuntimeException('Intentional terminal verification failure.');
        }

        DB::table('step6_'.$this->run)->updateOrInsert(
            ['id' => $this->recordId],
            ['value' => $this->value, 'attempts' => $this->attempts()],
        );

        if ($this->failOnce && $this->attempts() === 1) {
            throw new RuntimeException('Intentional retry after an idempotent write.');
        }
    }
}
```

Format and reload workers:

```bash
docker compose exec app vendor/bin/pint --dirty --format agent
docker compose restart worker-central worker-tenant
```

## 4. Verify with real Redis and disposable tenants

Run this whole command from the host. It creates two fresh tenants with unique labels, creates temporary tables, dispatches real jobs, and runs bounded Laravel workers on unique queues. The normal worker containers do not consume these verification queues.

Cleanup deletes only the generated tenant databases/roles/registry rows, temporary central table, and this run's queue/failed-job data. It never deletes existing tenants or Docker volumes. Let the command finish; on interruption, retain its printed identifiers for inspection rather than performing a blanket reset.

```bash
docker compose exec -T --user www-data app php <<'PHP'
<?php
require 'vendor/autoload.php';
$app = require 'bootstrap/app.php';
$app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();

use App\Jobs\LocalQueueProbe;
use App\Models\Tenant;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Queue\Events\JobAttempted;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Redis;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Storage;

function check(bool $condition, string $message): void
{
    if (! $condition) {
        throw new RuntimeException($message);
    }
    echo "PASS: {$message}\n";
}

function work(string $connection, string $queue): void
{
    $exit = Artisan::call('queue:work', [
        'connection' => $connection,
        '--queue' => $queue,
        '--stop-when-empty' => true,
        '--max-time' => 30,
        '--tries' => 2,
        '--backoff' => 0,
        '--timeout' => 15,
        '--sleep' => 1,
        '--no-interaction' => true,
    ]);
    echo Artisan::output();
    check($exit === 0, "bounded {$connection} worker exited normally");
    check(Queue::connection($connection)->size($queue) === 0, "{$queue} drained");
}

function createProbeTable(string $table): void
{
    Schema::create($table, function (Blueprint $blueprint): void {
        $blueprint->integer('id')->primary();
        $blueprint->string('value');
        $blueprint->integer('attempts');
    });
}

check(app()->environment('local'), 'local verification only');
check(DB::getDefaultConnection() === 'central', 'starts centrally');
$run = bin2hex(random_bytes(6));
$table = 'step6_'.$run;
$tenantQueue = 'step6_t_'.$run;
$centralQueue = 'step6_c_'.$run;
$tenants = [];
$audits = [];
$root = Storage::disk('local')->path('');
$prefix = Redis::connection('sessions')->client()->getOption(\Redis::OPT_PREFIX);
$central = DB::connection('central');
$centralTableCreated = false;
echo "Verification run: {$run}; queues: {$tenantQueue}, {$centralQueue}\n";

Event::listen(JobAttempted::class, function (JobAttempted $event) use (&$audits, $tenantQueue, $centralQueue, $root, $prefix): void {
    if (! in_array($event->job->getQueue(), [$tenantQueue, $centralQueue], true)) {
        return;
    }
    $audits[] = ! tenancy()->initialized
        && tenancy()->tenant === null
        && DB::getDefaultConnection() === 'central'
        && Storage::disk('local')->path('') === $root
        && Redis::connection('sessions')->client()->getOption(\Redis::OPT_PREFIX) === $prefix
        && ! (app('cache') instanceof Stancl\Tenancy\CacheManager);
});

try {
    foreach (['a', 'b'] as $key) {
        $label = 'q6'.$key.'-'.$run;
        check(! Tenant::whereHas('domains', fn ($q) => $q->where('domain', $label))->exists(), 'verification label is unused');
        $exit = Artisan::call('tenants:create-local', ['subdomain' => $label]);
        echo Artisan::output();
        check($exit === 0, "created {$label}");
        $tenant = Tenant::whereHas('domains', fn ($q) => $q->where('domain', $label))->firstOrFail();
        $tenants[$key] = $tenant;
        echo "Owned resources: {$label}, {$tenant->tenancy_db_name}, {$tenant->tenancy_db_username}\n";
        try {
            tenancy()->initialize($tenant);
            createProbeTable($table);
        } finally {
            tenancy()->end();
        }
    }
    createProbeTable($table);
    $centralTableCreated = true;

    $refused = false;
    try {
        Queue::connection('tenant')->push(new LocalQueueProbe($run, 99, 'must not run', null), '', $tenantQueue);
    } catch (LogicException) {
        $refused = true;
    }
    check($refused && Queue::connection('tenant')->size($tenantQueue) === 0, 'tenant dispatch without tenancy is refused');

    foreach (['a' => 'A', 'b' => 'B'] as $key => $value) {
        try {
            tenancy()->initialize($tenants[$key]);
            Queue::connection('tenant')->push(new LocalQueueProbe($run, 1, $value, (string) $tenants[$key]->getTenantKey(), $key === 'a'), '', $tenantQueue);
            if ($key === 'a') {
                Queue::connection('central')->push(new LocalQueueProbe($run, 1, 'CENTRAL', null), '', $centralQueue);
                Queue::connection('tenant')->push(new LocalQueueProbe($run, 2, 'never written', (string) $tenants[$key]->getTenantKey(), false, true), '', $tenantQueue);

                // Use a normal Stancl payload, then simulate its tenant disappearing.
                $payload = json_decode(Queue::connection('tenant')->createPayload(new LocalQueueProbe($run, 3, 'never written', null), $tenantQueue), true, flags: JSON_THROW_ON_ERROR);
                check($payload['tenant_id'] === $tenants[$key]->getTenantKey(), 'Stancl supplies tenant identity');
                $payload['tenant_id'] = (string) Illuminate\Support\Str::uuid();
                Queue::connection('tenant')->pushRaw(json_encode($payload, JSON_THROW_ON_ERROR), $tenantQueue);
            }
        } finally {
            tenancy()->end();
        }
    }

    work('tenant', $tenantQueue);
    work('central', $centralQueue);
    check(count($audits) >= 7 && ! in_array(false, $audits, true), 'central database/cache/filesystem/Redis state restored after every attempt');

    foreach (['a' => 'A', 'b' => 'B'] as $key => $expected) {
        try {
            tenancy()->initialize($tenants[$key]);
            $rows = DB::table($table)->get();
            check($rows->count() === 1 && $rows[0]->id === 1 && $rows[0]->value === $expected, "{$key} has only its own record");
            check($rows[0]->attempts === ($key === 'a' ? 2 : 1), "{$key} retry count is correct");
        } finally {
            tenancy()->end();
        }
    }
    $rows = $central->table($table)->get();
    check($rows->count() === 1 && $rows[0]->value === 'CENTRAL', 'platform job dispatched inside A wrote only centrally');
    $failed = $central->table('failed_jobs')->where('connection', 'tenant')->where('queue', $tenantQueue)->get();
    check($failed->count() === 2, 'terminal and missing-tenant jobs recorded centrally');
    check($failed->contains(fn ($job) => str_contains($job->exception, 'Intentional terminal verification failure')), 'terminal failure was the expected failure');
    check($failed->contains(fn ($job) => str_contains($job->exception, 'TenantCouldNotBeIdentifiedById')), 'missing tenant refused by Stancl');
    echo "PASS: Step 6 queue isolation and retry verification\n";
} finally {
    tenancy()->end();
    Queue::connection('tenant')->clear($tenantQueue);
    Queue::connection('central')->clear($centralQueue);
    $central->table('failed_jobs')->whereIn('queue', [$tenantQueue, $centralQueue])->delete();
    if ($centralTableCreated) {
        Schema::connection('central')->drop($table);
    }
    $admin = DB::connection('provisioning');
    foreach ($tenants as $tenant) {
        $quote = static fn (string $name): string => '"'.str_replace('"', '""', $name).'"';
        $admin->unprepared('DROP DATABASE '.$quote($tenant->tenancy_db_name));
        $admin->unprepared('DROP ROLE '.$quote($tenant->tenancy_db_username));
        $tenant->domains()->delete();
        $tenant->delete();
    }
    echo "Removed this run's queues, failed-job rows, tables, tenant databases, roles, and registry rows.\n";
}
PHP
```

Expected: all `PASS` checks, two expected failed jobs inspected and removed, and cleanup completed. Intentional exceptions may appear in application logs. Rerun the complete command once to confirm it starts cleanly and uses new resources.

Do not substitute `Queue::fake()`: these checks depend on actual payload generation, Redis storage, worker events, and database switching.

## 5. Verify pending jobs survive a real worker restart

This separate check uses the actual platform worker container. Stop it first:

```bash
docker compose stop worker-central
```

Prepare a single central verification table and pending job:

```bash
docker compose exec -T --user www-data app php <<'PHP'
<?php
require 'vendor/autoload.php';
$app = require 'bootstrap/app.php';
$app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();
if (! app()->environment('local')) {
    throw new RuntimeException('Local only');
}
$table = 'step6_fffffffffff6';
if (Illuminate\Support\Facades\Schema::connection('central')->hasTable($table)) {
    throw new RuntimeException('Previous restart verification table exists; inspect it before rerunning.');
}
Illuminate\Support\Facades\Schema::connection('central')->create($table, function (Illuminate\Database\Schema\Blueprint $table): void {
    $table->integer('id')->primary();
    $table->string('value');
    $table->integer('attempts');
});
Illuminate\Support\Facades\Queue::connection('central')->push(new App\Jobs\LocalQueueProbe('fffffffffff6', 1, 'survived restart', null));
echo "Queued restart probe while the worker is stopped.\n";
PHP
```

Replace the stopped worker container while its job is still pending, without touching Redis:

```bash
docker compose up -d --force-recreate worker-central
```

Verify and clean up the central table:

```bash
docker compose exec -T --user www-data app php <<'PHP'
<?php
require 'vendor/autoload.php';
$app = require 'bootstrap/app.php';
$app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();
if (! app()->environment('local')) {
    throw new RuntimeException('Local only');
}
$table = 'step6_fffffffffff6';
$deadline = microtime(true) + 30;
do {
    $row = Illuminate\Support\Facades\DB::connection('central')->table($table)->where('id', 1)->first();
    if ($row && $row->value === 'survived restart') {
        Illuminate\Support\Facades\Schema::connection('central')->drop($table);
        echo "PASS: queued job survived worker replacement and completed; table removed.\n";
        exit(0);
    }
    usleep(250000);
} while (microtime(true) < $deadline);
throw new RuntimeException('Probe did not finish. Inspect worker logs and failed_jobs; preserve the table until resolved.');
PHP
```

The queue remains in the existing persistent Redis volume. If this check fails, inspect `docker compose logs --tail=50 worker-central` and the central failed-job entry before retrying; do not delete the table while its job is still pending.

## 6. Browser regression and handoff

Confirm platform login and both existing tenant pages still work, including shared assets. Re-run the Step 5 isolation verification because jobs now share its bootstrappers. Keep the original tenants and their records intact.

Provide:

- The implementation diff.
- App/worker startup output and both worker logs.
- Section 4 output from two successful runs.
- Section 5 restart result and browser/Step 5 regression confirmation.

Normal startup is `docker compose up -d`; build the app image again after Dockerfile changes. Restart both workers after changing PHP job code. Normal shutdown is `docker compose down`, without `-v`.

The dedicated isolated Pest environment remains the planned follow-up after tenant infrastructure. This step's checks use disposable resources within the development stack, not an unconfigured database-resetting test suite.

Step 6 is not complete until the developer's implementation and results are reviewed. Only this Markdown file is generated; no application or tracking files are changed by generation.

References: [Stancl queues](https://tenancyforlaravel.com/docs/v3/queues/), [Stancl bootstrappers](https://tenancyforlaravel.com/docs/v3/tenancy-bootstrappers/), [Laravel queues](https://laravel.com/framework/docs/13.x/queues), and [Compose startup order](https://docs.docker.com/compose/how-tos/startup-order/). Based on installed Stancl Tenancy 3.10.1 and Laravel 13.30.1.
