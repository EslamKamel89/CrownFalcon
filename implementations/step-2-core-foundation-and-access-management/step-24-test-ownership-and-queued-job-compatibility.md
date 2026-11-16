# Step 24 — Test ownership and queued-job compatibility

Implement [Step 24 of the Core plan](../../docs/features/step-2-core-foundation-and-access-management/implementation.md#step-24--test-ownership-and-queued-job-compatibility). Step 23 was accepted on 2026-11-14 following diff review and developer-confirmed passing checks. Apply this testing step manually and return the diff and verification results before requesting Step 25.

Add frozen pre-move job definitions, a fixture capture utility, its generated serialized-command archive, a payload adapter, and two feature files. Extend the two existing test worker helpers with an optional environment argument. Their default stays `testing`. The extra `local` mode is available only after the existing isolated testing bootstrap validates the actual process environment and workspace. It lets the local-only diagnostic job execute under its existing restriction in the isolated test infrastructure.

The worker tests combine archived old-class commands and new Core jobs on real Redis queues and PostgreSQL databases. They cover central and tenant work, retries, terminal failure, and cleanup in a reused worker. The registration test checks the project's command and listener ownership. Existing provisioning, missing-tenant, broken-credentials, worker restart, migration-path, and locale tests remain regression coverage.

Inspected versions are Laravel 13.30.1, Stancl Tenancy 3.10.1, Package Tools 1.93.3, and Pest 5.1.3. Boost documentation and installed queue serialization/event code were consulted. [Queue job events](https://laravel.com/docs/13.x/queues#job-events) · [Laravel package commands](https://laravel.com/docs/13.x/packages#commands)

## 1. Prepare the test files

From the repository root with the development app running:

```bash
docker compose -f docker-compose.yaml exec -T app composer show --direct --no-interaction
docker compose -f docker-compose.yaml exec -T app php artisan make:class --help --no-interaction
docker compose -f docker-compose.yaml exec -T app php artisan make:test --help --no-interaction
docker compose -f docker-compose.yaml exec -T app php artisan make:class ArchivedQueuePayload --no-interaction
docker compose -f docker-compose.yaml exec -T app php artisan make:test --pest QueuedJobCompatibilityTest --no-interaction
docker compose -f docker-compose.yaml exec -T app php artisan make:test --pest QueueOwnershipTest --no-interaction
mkdir -p plugins/islamdev/core/tests/Fixtures/Queues/BeforeCore
mv app/ArchivedQueuePayload.php plugins/islamdev/core/tests/Helpers/ArchivedQueuePayload.php
mv tests/Feature/QueuedJobCompatibilityTest.php plugins/islamdev/core/tests/Feature/Tenancy/Queues/QueuedJobCompatibilityTest.php
mv tests/Feature/QueueOwnershipTest.php plugins/islamdev/core/tests/Feature/Tenancy/Queues/QueueOwnershipTest.php
```

Save all supplied file contents before generating the archive or running tests. Core's existing test namespace and Pest discovery cover these paths.

## 2. Freeze the pre-move class definitions

These two files are copied from Git revision `30b82110d11b4b39142716e5828bd55a7e85f713`, before Step 23 moved the implementations. Preserve their original namespaces and bodies. They are loaded only by the separate fixture-capture process before any application boot or compatibility-class loading.

Create `plugins/islamdev/core/tests/Fixtures/Queues/BeforeCore/LocalQueueProbe.php` with the complete contents below.

```php
<?php

namespace App\Jobs;

use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Support\Facades\DB;
use RuntimeException;

class LocalQueueProbe implements ShouldQueue {
    use Queueable;

    /**
     * Create a new job instance.
     */
    public function __construct(
        public string $run,
        public int $recordId,
        public string $value,
        public ?string $expectedTenant,
        public bool $failOnce = false,
        public bool $alwaysFail = false,
    ) {
    }

    /**
     * Execute the job.
     */
    public function handle(): void {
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

        DB::table('step6_' . $this->run)->updateOrInsert(
            ['id' => $this->recordId],
            ['value' => $this->value, 'attempts' => $this->attempts()],
        );

        if ($this->failOnce && $this->attempts() === 1) {
            throw new RuntimeException('Intentional retry after an idempotent write.');
        }
    }
}
```

Create `plugins/islamdev/core/tests/Fixtures/Queues/BeforeCore/QueueProbeJob.php` with the complete contents below.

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
        // Identify the row this job should create or update.
        public int $record,
        // The tenant ID this job expects to run under.
        //
        // "?string" means a string or null is allowed.
        // null means the job must run in the central/platform context.
        public ?string $expectedTenant,
        // Select whether this job deliberately fails:
        //
        // ''       = normal execution
        // 'always' = fail on every attempt
        // 'once'   = fail on the first attempt, then succeed on retry
        public string $failure = '',
    ) {}

    public function handle(): void
    {
        static $workerIdentity;
        $workerIdentity ??= gethostname().':'.getmypid().':'.bin2hex(random_bytes(8));
        if (! app()->environment('testing') || ! preg_match('/\Astep11_[a-f0-9]{12}\z/', $this->run)) {
            throw new RuntimeException('Test queue job outside its isolated environment.');
        }
        // This job does not initialize tenancy itself.
        // Stancl should already have initialized it from the queue payload.
        $actual = tenancy()->initialized ? (string) tenant()->getTenantKey() : null;
        if ($actual !== $this->expectedTenant) {
            throw new RuntimeException('Wrong queue tenant context.');
        }
        // Tenant jobs use their tenant ID; central jobs use "central".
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
            'worker' => $workerIdentity,
        ]);
        if ($this->failure === 'once' && $this->attempts() === 1) {
            throw new RuntimeException('Intentional retry after an idempotent write.');
        }
    }
}
```

## 3. Capture and commit serialized commands

The utility below serializes the frozen classes with deterministic scalar fixture values. It performs no application bootstrap, queue dispatch, handler execution, or database access. Tests load the saved archive and substitute only owned run IDs, tenant IDs, queue/connection names, record numbers, and failure controls. The historical class name and serialization structure stay in the saved bytes. Current Laravel creates the queue envelope, whose command body is then replaced by the archived body.

Generate the archive once while implementing this step and include it in the diff. Test runs never regenerate it from the current compatibility classes. The archive represents commands reconstructed from the pinned pre-move source with the installed framework serializer. It is separate from a queue dump captured during an earlier deployment.

Create `plugins/islamdev/core/tests/Helpers/capture-legacy-jobs.php` with the complete contents below.

```php
<?php

declare(strict_types=1);

use App\Jobs\LocalQueueProbe;
use Tests\Support\QueueProbeJob;

require dirname(__DIR__, 5).'/vendor/autoload.php';

if (class_exists(LocalQueueProbe::class, false) || class_exists(QueueProbeJob::class, false)) {
    throw new RuntimeException('Capture requires a fresh process with no loaded compatibility classes.');
}
$directory = dirname(__DIR__).'/Fixtures/Queues/BeforeCore';
require $directory.'/LocalQueueProbe.php';
require $directory.'/QueueProbeJob.php';
$tenant = '11111111-1111-4111-8111-111111111111';
$jobs = [
    'local' => new LocalQueueProbe('0123456789ab', 1, 'legacy-value', $tenant),
    'test' => new QueueProbeJob('step11_0123456789ab', 1, $tenant),
];
$archive = ['source_revision' => '30b82110d11b4b39142716e5828bd55a7e85f713'];
foreach ($jobs as $kind => $job) {
    $file = $kind === 'local' ? 'LocalQueueProbe.php' : 'QueueProbeJob.php';
    $job->onConnection('tenant')->onQueue('legacy-fixture');
    $archive[$kind] = [
        'class' => $job::class,
        'source_sha256' => hash_file('sha256', $directory.'/'.$file),
        'command' => serialize($job),
    ];
}
echo json_encode($archive, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR).PHP_EOL;
```

After saving the utility and frozen sources, generate `plugins/islamdev/core/tests/Fixtures/Queues/BeforeCore/payloads.json` from the repository root. This is a fixture-generation command, and its output is the complete generated archive to commit.

```bash
bash <<'BASH'
set -euo pipefail
fixture=plugins/islamdev/core/tests/Fixtures/Queues/BeforeCore/payloads.json
test ! -e "$fixture"
capture_tmp="$(mktemp "${TMPDIR:-/tmp}/crownfalcon-step24-payloads.XXXXXX")"
trap 'rm -f "$capture_tmp"' EXIT
docker compose -f docker-compose.yaml exec -T app php plugins/islamdev/core/tests/Helpers/capture-legacy-jobs.php > "$capture_tmp"
mv "$capture_tmp" "$fixture"
BASH
```

Expect exit status zero and a JSON archive containing both old class names, source hashes, and serialized command bodies. If generation fails, resolve the cause before testing. Keep an existing archive intact when rerunning later verification.

## 4. Adapt the saved command bytes to owned test resources

Create `plugins/islamdev/core/tests/Helpers/ArchivedQueuePayload.php` with the complete contents below.

```php
<?php

namespace IslamDev\Core\Tests\Helpers;

use Illuminate\Support\Facades\Bus;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Redis;
use IslamDev\Core\Tenancy\Jobs\LocalQueueProbe;
use IslamDev\Core\Tenancy\Models\Tenant;
use PHPUnit\Framework\Assert;

final class ArchivedQueuePayload
{
    /** @return array<string, mixed> */
    private static function fixture(string $kind): array
    {
        Assert::assertContains($kind, ['local', 'test']);
        $directory = base_path('plugins/islamdev/core/tests/Fixtures/Queues/BeforeCore');
        Assert::assertFileExists($directory.'/payloads.json');
        $archive = json_decode(file_get_contents($directory.'/payloads.json'), true, flags: JSON_THROW_ON_ERROR);
        Assert::assertSame('30b82110d11b4b39142716e5828bd55a7e85f713', $archive['source_revision']);
        $hashes = [
            'local' => 'a51f9d47431bf32007557d7e5e21919845714f3bb3a450dc431ccee5c611173f',
            'test' => 'fd189756199b60f8f7859e982935ee09a8f822da96c0f33635a8df8a53b7a7e7',
        ];
        $source = $kind === 'local' ? 'LocalQueueProbe.php' : 'QueueProbeJob.php';
        Assert::assertSame($hashes[$kind], hash_file('sha256', $directory.'/'.$source));
        Assert::assertSame($hashes[$kind], $archive[$kind]['source_sha256']);
        Assert::assertSame(
            $kind === 'local' ? 'App\Jobs\LocalQueueProbe' : 'Tests\Support\QueueProbeJob',
            $archive[$kind]['class'],
        );

        return $archive[$kind];
    }

    public static function job(string $kind, QueueProbe $probe, int $record, ?string $tenantId, string $failure): LocalQueueProbe|QueueProbeJob
    {
        Assert::assertContains($kind, ['local', 'test']);

        return $kind === 'local'
            ? new LocalQueueProbe(substr($probe->run, 7), $record, 'new-value', $tenantId, $failure === 'once', $failure === 'always')
            : new QueueProbeJob($probe->run, $record, $tenantId, $failure);
    }

    public static function dispatchNew(string $kind, QueueProbe $probe, ?Tenant $tenant, string $connection, int $record): void
    {
        $probe->within($tenant, function () use ($kind, $probe, $tenant, $connection, $record): void {
            Bus::dispatch(self::job($kind, $probe, $record, $connection === 'tenant' ? $tenant?->id : null, '')
                ->onConnection($connection)->onQueue($probe->queues[$connection]));
        });
    }

    public static function dispatchArchived(string $kind, QueueProbe $probe, ?Tenant $tenant, string $connection, int $record, string $failure): void
    {
        $fixture = self::fixture($kind);
        $expectedTenant = $connection === 'tenant' ? $tenant?->id : null;
        $command = strtr($fixture['command'], [
            serialize('0123456789ab') => serialize(substr($probe->run, 7)),
            serialize('step11_0123456789ab') => serialize($probe->run),
            serialize('11111111-1111-4111-8111-111111111111') => serialize($expectedTenant),
            serialize('tenant') => serialize($connection),
            serialize('legacy-fixture') => serialize($probe->queues[$connection]),
            serialize('record').serialize(1) => serialize('record').serialize($record),
            serialize('recordId').serialize(1) => serialize('recordId').serialize($record),
            serialize('failure').serialize('') => serialize('failure').serialize($failure),
            serialize('failOnce').serialize(false) => serialize('failOnce').serialize($failure === 'once'),
            serialize('alwaysFail').serialize(false) => serialize('alwaysFail').serialize($failure === 'always'),
        ]);
        Assert::assertStringStartsWith('O:'.strlen($fixture['class']).':"'.$fixture['class'].'":', $command);

        $probe->within($tenant, function () use ($kind, $probe, $connection, $record, $expectedTenant, $command, $fixture, $failure): void {
            $queue = Queue::connection($connection);
            $before = $queue->size($probe->queues[$connection]);
            Bus::dispatch(self::job($kind, $probe, $record, $expectedTenant, '')
                ->onConnection($connection)->onQueue($probe->queues[$connection]));
            Assert::assertSame($before + 1, $queue->size($probe->queues[$connection]));
            $raw = Redis::connection('queue')->rpop('queues:'.$probe->queues[$connection]);
            Assert::assertIsString($raw);
            $payload = json_decode($raw, true, flags: JSON_THROW_ON_ERROR);
            Assert::assertSame($expectedTenant, $payload['tenant_id'] ?? null);
            $payload['maxTries'] = $failure === 'always' ? 1 : null;
            $payload['displayName'] = $fixture['class'];
            $payload['data']['commandName'] = $fixture['class'];
            $payload['data']['command'] = $command;
            $queue->pushRaw(json_encode($payload, JSON_THROW_ON_ERROR), $probe->queues[$connection]);
            Assert::assertSame($before + 1, $queue->size($probe->queues[$connection]));
        });
    }

    public static function localTable(QueueProbe $probe): string
    {
        Assert::assertMatchesRegularExpression('/\Astep11_[a-f0-9]{12}\z/', $probe->run);

        return 'step6_'.substr($probe->run, 7);
    }

    /** @return list<array<string, mixed>> */
    public static function rows(string $kind, QueueProbe $probe, ?Tenant $tenant): array
    {
        if ($kind === 'test') {
            return $probe->rows($tenant);
        }

        return ProvisioningProbe::connect($tenant)->query('SELECT * FROM "'.self::localTable($probe).'" ORDER BY id')->fetchAll(\PDO::FETCH_ASSOC);
    }
}
```

## 5. Extend the existing worker helper for the local-only fixture

The default worker environment remains `testing`. The optional `local` value changes the booted application environment inside the child process after the existing safety bootstrap has verified `APP_ENV=testing`, the isolated Compose stack, and its private workspace. It changes neither the process environment variables nor the database/Redis targets. The journal records the selected application environment and the existing restoration observations. Existing callers keep their current arguments.

Replace `plugins/islamdev/core/tests/Helpers/QueueProbe.php` with the complete contents below.

```php
<?php

namespace IslamDev\Core\Tests\Helpers;

use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Bus;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Redis;
use Illuminate\Support\Facades\Storage;
use IslamDev\Core\Tenancy\Models\Tenant;
use PHPUnit\Framework\Assert;
use Symfony\Component\Process\Process;
use Tests\Support\QueueProbeJob;

final class QueueProbe
{
    // Store this test run's unique identifier.
    public readonly string $run;

    // Map Laravel queue connection names to actual queue names.
    //
    // Example:
    // [
    //     'central' => 'step11_a1b2c3d4e5f6_central',
    //     'tenant'  => 'step11_a1b2c3d4e5f6_tenant',
    // ]
    //
    // A connection is configured in config/queue.php.
    // A queue is the named list of jobs consumed through that connection.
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
            // Require the queue to contain no existing jobs.
            //
            // Queue::connection() selects the Laravel queue connection.
            // size() checks the selected Redis queue's job count.
            //
            // This is especially important for default queues: the test
            // must not start by adopting unrelated pending work.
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

    // Dispatch one verification job.
    //
    // $tenant specifies the context active during dispatch.
    // $connection selects "central" or "tenant".
    // $record identifies the verification row.
    // $failure selects normal execution, "once", or "always" failure.
    public function dispatch(?Tenant $tenant, string $connection, int $record, string $failure = ''): void
    {
        $this->within($tenant, function () use ($tenant, $connection, $record, $failure): void {
            Bus::dispatch((new QueueProbeJob($this->run, $record, $connection === 'central' ? null : $tenant?->id, $failure))
                ->onConnection($connection)->onQueue($this->queues[$connection]));
        });
    }

    // Return decoded payloads currently waiting in the selected ready queue.
    //
    // This reads the normal pending Redis list. It does not include the
    // separate delayed or reserved collections.
    /** @return array<array<string, mixed>> */
    public function payloads(string $connection): array
    {
        return array_map(
            fn (string $payload): array => json_decode($payload, true, flags: JSON_THROW_ON_ERROR),
            Redis::connection('queue')->lrange('queues:'.$this->queues[$connection], 0, -1),
        );
    }

    // Run a separate worker process and inspect its attempt observations.
    //
    // $attempts is the total number of attempts expected across all jobs.
    // For example, one retrying job can contribute two attempts.
    //
    // $tries is the maximum attempts allowed per job by the worker.
    /** @return array<array<string, mixed>> */
    public function work(string $connection, int $attempts, int $tries = 3, string $environment = 'testing'): array
    {
        Assert::assertContains($environment, ['testing', 'local']);
        $journal = '/work/'.$this->run.'.jsonl';
        if (is_file($journal)) {
            unlink($journal);
        }
        //
        // The command is passed as separate arguments rather than a shell
        // command string.
        //
        // base_path() sets its working directory to the Laravel project.
        // timeout: 90 limits the process's total running time to 90 seconds.
        $process = new Process([
            PHP_BINARY,
            'plugins/islamdev/core/tests/Helpers/queue-worker.php',
            $connection,
            $this->queues[$connection],
            $this->run,
            (string) $attempts,
            (string) $tries,
            $environment,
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

    // Read verification records from a specific database.
    // Passing null reads the central database.
    /** @return array<array<string, mixed>> */
    public function rows(?Tenant $tenant = null): array
    {
        return ProvisioningProbe::connect($tenant)->query('SELECT * FROM "'.$this->run.'" ORDER BY id')->fetchAll(\PDO::FETCH_ASSOC);
    }

    // Find failed-job records belonging to this test run.
    public function failed(): Collection
    {
        return DB::connection('central')->table('failed_jobs')
            ->whereIn('queue', array_values($this->queues))->where('payload', 'like', '%'.$this->run.'%')->get();
    }

    // Repeatedly check a condition until it succeeds or the timeout expires.
    //
    // This is useful when a separate worker/container is still processing.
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

    // Remove the queue probe's resources after the test.
    //
    // Tests should call this from a finally block so it also runs
    // when an assertion or worker operation fails.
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

Replace `plugins/islamdev/core/tests/Helpers/queue-worker.php` with the complete contents below.

```php
<?php

use Illuminate\Contracts\Console\Kernel;
use Illuminate\Queue\Events\JobAttempted;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Redis;
use Illuminate\Support\Facades\Storage;
use Stancl\Tenancy\CacheManager;
use Stancl\Tenancy\Resolvers\DomainTenantResolver;
use Symfony\Component\Console\Input\ArrayInput;

require dirname(__DIR__).'/bootstrap.php';
$app = require dirname(__DIR__, 5).'/bootstrap/app.php';
$kernel = $app->make(Kernel::class);
$kernel->bootstrap();
$environment = $argv[6] ?? 'testing';
if (! in_array($environment, ['testing', 'local'], true)) {
    throw new RuntimeException('Invalid compatibility worker environment.');
}
$app->instance('env', $environment);
config(['app.env' => $environment]);
// Read the arguments passed when this PHP script was launched.
//
// $argv is PHP's array of command-line arguments.
// Its first element is the script's filename.
//
// Example:
// php plugins/islamdev/core/tests/Helpers/queue-worker.php tenant probe_queue step11_a1b2c3d4e5f6 6 3
//
// The variables would contain:
// $script     = plugins/islamdev/core/tests/Helpers/queue-worker.php
// $connection = tenant
// $queue      = probe_queue
// $run        = step11_a1b2c3d4e5f6
// $attempts   = 6
// $tries      = 3
//
// $attempts is the total number of job attempts this worker should process.
// $tries is the maximum number of attempts allowed for each individual job.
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
        && ! (app('cache') instanceof CacheManager)
        && storage_path() === $storage
        && Storage::disk('local')->path('') === $root
        && Redis::connection('sessions')->client()->getOption(\Redis::OPT_PREFIX) === $prefix
        && Redis::connection('queue')->client()->getOption(\Redis::OPT_PREFIX) === $queuePrefix
        && ! Auth::guard()->hasUser()
        && app('session')->driver()->get('step11_user') === null;
    file_put_contents('/work/'.$run.'.jsonl', json_encode([
        'restored' => $restored,
        'environment' => app()->environment(),
        'pid' => getmypid(),
        'uuid' => $event->job->uuid(),
        'attempt' => $event->job->attempts(),
        'exception' => $event->exception === null ? null : $event->exception::class,
    ], JSON_THROW_ON_ERROR)."\n", FILE_APPEND | LOCK_EX);
});
$input = new ArrayInput([
    'command' => 'queue:work',
    'connection' => $connection,
    '--queue' => $queue,
    '--max-jobs' => (int) $attempts,
    '--max-time' => 30,
    '--sleep' => 1,
    '--tries' => (int) $tries,
    '--backoff' => 3,
    '--timeout' => 60,
    '--no-interaction' => true,
]);
$status = $kernel->handle($input);
$kernel->terminate($input, $status);
exit($status);
```

## 6. Run archived and new jobs through reused workers

Create `plugins/islamdev/core/tests/Feature/Tenancy/Queues/QueuedJobCompatibilityTest.php` with the complete contents below.

```php
<?php

use Illuminate\Support\Facades\Queue;
use IslamDev\Core\Tests\Helpers\ArchivedQueuePayload;
use IslamDev\Core\Tests\Helpers\ProvisioningProbe;
use IslamDev\Core\Tests\Helpers\QueueProbe;

it('executes archived and new jobs with retries and terminal failure in one worker', function (string $kind, string $connection): void {
    $a = $this->tenantFixtures->create();
    $b = $this->tenantFixtures->create();
    $probe = new QueueProbe([$a, $b]);
    $table = ArchivedQueuePayload::localTable($probe);
    $contexts = [null, $a, $b];

    try {
        if ($kind === 'local') {
            foreach ($contexts as $tenant) {
                ProvisioningProbe::connect($tenant)->exec('CREATE TABLE "'.$table.'" (id integer PRIMARY KEY, value text NOT NULL, attempts integer NOT NULL)');
            }
        }
        ArchivedQueuePayload::dispatchArchived($kind, $probe, $a, $connection, 1, 'once');
        ArchivedQueuePayload::dispatchNew($kind, $probe, $b, $connection, 2);
        ArchivedQueuePayload::dispatchArchived($kind, $probe, $a, $connection, 3, 'always');
        ArchivedQueuePayload::dispatchNew($kind, $probe, $b, $connection, 4);
        $payloads = $probe->payloads($connection);
        $oldClass = $kind === 'local' ? 'App\Jobs\LocalQueueProbe' : 'Tests\Support\QueueProbeJob';
        $newClass = $kind === 'local'
            ? \IslamDev\Core\Tenancy\Jobs\LocalQueueProbe::class
            : \IslamDev\Core\Tests\Helpers\QueueProbeJob::class;
        expect(array_column(array_column($payloads, 'data'), 'commandName'))->toBe([$oldClass, $newClass, $oldClass, $newClass]);
        foreach ($payloads as $index => $payload) {
            if ($connection === 'tenant') {
                expect($payload['tenant_id'])->toBe($index % 2 === 0 ? $a->id : $b->id);
            } else {
                expect($payload)->not->toHaveKey('tenant_id');
            }
        }

        $environment = $kind === 'local' ? 'local' : 'testing';
        $journal = $probe->work($connection, 5, environment: $environment);
        expect(array_values(array_unique(array_column($journal, 'environment'))))->toBe([$environment]);
        expect(array_filter($journal, fn (array $row): bool => $row['exception'] !== null))->toHaveCount(2);
        expect($journal[2]['uuid'])->toBe($payloads[2]['uuid']);
        expect($journal[2]['exception'])->not->toBeNull();
        expect($journal[3]['uuid'])->toBe($payloads[3]['uuid']);
        expect($journal[3]['exception'])->toBeNull();
        $central = ArchivedQueuePayload::rows($kind, $probe, null);
        $tenantA = ArchivedQueuePayload::rows($kind, $probe, $a);
        $tenantB = ArchivedQueuePayload::rows($kind, $probe, $b);
        if ($connection === 'tenant') {
            expect($central)->toBe([]);
            expect(array_map('intval', array_column($tenantA, 'id')))->toBe([1]);
            expect(array_map('intval', array_column($tenantB, 'id')))->toBe([2, 4]);
            $written = [...$tenantA, ...$tenantB];
        } else {
            expect($tenantA)->toBe([]);
            expect($tenantB)->toBe([]);
            expect(array_map('intval', array_column($central, 'id')))->toBe([1, 2, 4]);
            $written = $central;
        }
        foreach ($written as $row) {
            $id = (int) $row['id'];
            expect((int) $row['attempts'])->toBe($id === 1 ? 2 : 1);
            if ($kind === 'local') {
                expect($row['value'])->toBe($id === 1 ? 'legacy-value' : 'new-value');
            } else {
                $expected = $connection === 'central' ? null : ($id === 1 ? $a : $b);
                expect($row['marker'])->toBe($expected?->id ?? 'central');
                expect($row['database_name'])->toBe($expected?->tenancy_db_name ?? 'crownfalcon_test');
            }
        }
        $failed = $probe->failed();
        expect($failed)->toHaveCount(1);
        expect($failed[0]->connection)->toBe($connection);
        expect(json_decode($failed[0]->payload, true, flags: JSON_THROW_ON_ERROR)['data']['commandName'])->toBe($oldClass);
        expect($failed[0]->exception)->toContain($kind === 'local'
            ? 'Intentional terminal verification failure.'
            : 'Intentional terminal Step 11 failure.');
        expect(Queue::connection($connection)->size($probe->queues[$connection]))->toBe(0);
    } finally {
        try {
            if ($kind === 'local') {
                foreach ($contexts as $tenant) {
                    ProvisioningProbe::connect($tenant)->exec('DROP TABLE IF EXISTS "'.$table.'"');
                }
            }
        } finally {
            $probe->cleanup();
        }
    }
})->with([
    'archived test job centrally' => ['test', 'central'],
    'archived test job for tenants' => ['test', 'tenant'],
    'archived local job centrally' => ['local', 'central'],
    'archived local job for tenants' => ['local', 'tenant'],
]);
```

## 7. Verify registration ownership

The following architecture-level assertions protect a single project-owned command declaration and single registrations of Core's lifecycle callbacks. Raw listeners and payload callbacks are inspected because Laravel's final command map and idempotent cleanup can hide duplicate registration. The checks identify project callbacks by their owning source file and leave Stancl's independent listeners intact. Existing provisioning tests continue exercising the real command interface, restrictions, repeat creation, failure cleanup, and locks.

Create `plugins/islamdev/core/tests/Feature/Tenancy/Queues/QueueOwnershipTest.php` with the complete contents below.

```php
<?php

use Illuminate\Queue\Events\JobAttempted;
use Illuminate\Queue\Events\JobProcessing;
use Illuminate\Queue\Queue as BaseQueue;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Event;
use IslamDev\Core\CoreServiceProvider;
use IslamDev\Core\Tenancy\Console\Commands\CreateLocalTenant;
use IslamDev\Core\Tenancy\Providers\TenancyServiceProvider;
use Spatie\LaravelPackageTools\PackageServiceProvider;
use Stancl\Tenancy\Events\SyncedResourceSaved;
use Stancl\Tenancy\Listeners\UpdateSyncedResource;

it('registers the Core provisioning command once through its package declaration', function (): void {
    $provider = app()->getProvider(CoreServiceProvider::class);
    expect(app()->getProviders(CoreServiceProvider::class))->toHaveCount(1);
    expect(app()->getProviders(TenancyServiceProvider::class))->toHaveCount(1);
    expect(app()->getLoadedProviders())->not->toHaveKey('App\Providers\TenancyServiceProvider');
    $package = (new ReflectionProperty(PackageServiceProvider::class, 'package'))->getValue($provider);
    expect(array_values(array_filter($package->commands, fn (string $class): bool => $class === CreateLocalTenant::class)))
        ->toHaveCount(1);
    $commands = Artisan::all();
    expect($commands['tenants:create-local'])->toBeInstanceOf(CreateLocalTenant::class);
    expect(array_filter($commands, fn ($command): bool => $command instanceof CreateLocalTenant))->toHaveCount(1);
    expect($commands['tenants:create-local']->getDefinition()->getArgument('subdomain')->isRequired())->toBeTrue();
});

it('registers one Core processing cleanup and payload callback per application', function (): void {
    $path = (new ReflectionClass(TenancyServiceProvider::class))->getFileName();
    $owned = static fn ($callback): bool => $callback instanceof Closure
        && (new ReflectionFunction($callback))->getFileName() === $path;
    $listeners = Event::getRawListeners();
    expect(array_filter($listeners[JobProcessing::class] ?? [], $owned))->toHaveCount(1);
    expect(array_filter($listeners[JobAttempted::class] ?? [], $owned))->toHaveCount(1);
    $callbacks = (new ReflectionProperty(BaseQueue::class, 'createPayloadCallbacks'))->getValue();
    expect(array_filter($callbacks, $owned))->toHaveCount(1);
    expect(array_values(array_filter(
        $listeners[SyncedResourceSaved::class] ?? [],
        fn ($listener): bool => $listener === UpdateSyncedResource::class,
    )))->toHaveCount(1);
});
```

## 8. Format and verify

The two frozen source files preserve the pinned historical contents. Format the current helpers and tests, then restore the frozen source contents from section 2 if the formatter rewrites them. Their SHA-256 checks deliberately reject edits to that history. Do not regenerate the archive to hide a changed historical source.

```bash
docker compose -f docker-compose.yaml exec -T app vendor/bin/pint --dirty --format agent
```

After restoring any formatter-only edits to the frozen definitions, run:

```bash
git diff --check

bash <<'BASH'
set -euo pipefail
npm ci
npm run build
step24_project="crownfalcon-step24-$(date +%s)-$$"
compose() {
    docker compose -p "${step24_project:?}" -f docker-compose.testing.yaml "$@"
}
cleanup() {
    result=$?
    trap - EXIT
    if [[ $result -eq 0 ]]; then
        compose down --volumes --remove-orphans
    else
        compose down --remove-orphans || true
        printf 'Retained test project %s. After diagnosis, remove its volumes with:\n' "$step24_project" >&2
        printf 'docker compose -p %s -f docker-compose.testing.yaml down --volumes --remove-orphans\n' "$step24_project" >&2
    fi
    exit "$result"
}
trap cleanup EXIT
printf 'Disposable test project %s\n' "$step24_project"
compose config --quiet
compose up --build -d --wait --wait-timeout 240 app nginx worker-central worker-tenant

compose run --rm tests vendor/bin/pest --compact --fail-on-skipped \
    plugins/islamdev/core/tests/Feature/Tenancy/Queues/QueueOwnershipTest.php \
    plugins/islamdev/core/tests/Feature/Tenancy/Queues/QueuedJobCompatibilityTest.php

compose run --rm tests vendor/bin/pest --compact --fail-on-skipped \
    plugins/islamdev/core/tests/Feature/Tenancy/Queues \
    plugins/islamdev/core/tests/Feature/Tenancy/Provisioning \
    plugins/islamdev/core/tests/Feature/Tenancy/TenantMigrationScopeTest.php \
    plugins/islamdev/core/tests/Feature/Localization/LocaleLifecycleTest.php

compose down --volumes --remove-orphans
trap - EXIT
bash tests/Support/check-infrastructure.sh --skip-build
BASH
```

The new feature files contain two registration cases and four compatibility dataset cases. Each compatibility case uses one worker for five attempts across archived retrying work, archived terminal failure, and new healthy work. The always-failing envelope has `maxTries=1` so it reaches terminal failure before the next healthy ready job. The journal checks both job UUIDs and their failure/success order. Existing failure tests retain the three-attempt terminal retry case. The journal must show one reused PID, the correct environment, and restored context after every attempt. Central work dispatched from a tenant omits tenant identity and writes only centrally; tenant work writes only to its assigned tenant database. Both legacy class names must appear in the actual stored command bodies and in the matching terminal failed-job record. The parent test application remains in `testing` throughout.

The focused cases, surrounding provisioning/worker regressions, fresh-setup/container-recreation checks, and full serial suite must pass without skips. The environment script prints and owns its separate disposable project. On success its volumes are removed. On failure it stops services, retains volumes, and prints the cleanup command. Stop an interrupted testing project before removing only its volumes.

## 9. Execution contract and review handoff

The registration tests and existing provisioning suite establish Core ownership and the unchanged `tenants:create-local` interface. Existing tenant migration tests retain per-operation eligible paths. The compatibility matrix establishes that old serialized command bodies and new Core jobs execute centrally or under explicit payload tenant identity, survive retry, and allow healthy work after terminal failure. Existing missing/unresolvable-tenant and bad-credential cases retain their before-write rejection and recovery checks. Existing restart and locale-worker cases retain worker lifecycle and locale restoration coverage.

The scheduling handoff remains the Step 23 contract. Future scheduled work declares central or tenant targeting, selects eligible tenants, rechecks availability at execution, defines overlap/retry behavior, and restores context after every success and failure. Optional-plugin deactivation and schedule eligibility belong to roadmap milestone 3.

Provide the complete diff including both frozen sources, the capture utility and generated archive, the payload adapter, both updated test helpers, and both new feature files. Include archive-generation results, focused and surrounding regression output, full-suite test/assertion totals and skip count, plus formatting/history restoration, whitespace, and cleanup confirmation. After review and successful verification, Steps 23–24 can be recorded as a completed pair before Step 25 service extraction.
