# Step 42 — Test cross-server worker reuse

Implement the [approved Step 42 plan](../../docs/features/step-2-core-foundation-and-access-management/implementation.md#step-42--test-cross-server-worker-reuse) after Step 41. Use the testing Compose stack with both PostgreSQL clusters and Redis. The worker runs five ordered jobs on their named connections in one PHP process. The secondary job pair uses a real Laravel batch with one success and one intentional failure, followed by central work and a return to primary. Run the existing frozen payload compatibility cases alongside the new regression. [Laravel job batching](https://laravel.com/framework/docs/13.x/queues#job-batching)

The test provisions its own tenants and reads back writes through PDO connections pinned to the fixture hosts. It checks translated output during the failing job, central teardown after every attempt, and the failed job UUID in both central bookkeeping tables.

## Create `plugins/islamdev/core/tests/Helpers/CrossServerQueueProbeJob.php`

~~~php
<?php

declare(strict_types=1);

namespace IslamDev\Core\Tests\Helpers;

use Illuminate\Bus\Batchable;
use Illuminate\Support\Facades\DB;
use IslamDev\Core\Localization\Services\LocaleContext;

final class CrossServerQueueProbeJob extends LocaleLifecycleProbeJob
{
    use Batchable;

    public function handle(LocaleContext $locales): void
    {
        require base_path('tests/bootstrap.php');

        if (tenancy()->initialized) {
            DB::connection('tenant::read')->selectOne('SELECT 1');
            DB::connection('tenant::write')->selectOne('SELECT 1');
        }

        parent::handle($locales);

        $identity = DB::selectOne('SELECT current_database() AS database_name, current_user AS username');

        DB::table($this->run)->insert([
            'id' => $this->sequence,
            'database_name' => $identity->database_name,
            'username' => $identity->username,
        ]);
    }
}
~~~

## Replace completely `plugins/islamdev/core/tests/Helpers/locale-worker.php`

~~~php
<?php

use Illuminate\Contracts\Console\Kernel;
use Illuminate\Queue\Events\JobAttempted;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use IslamDev\Core\Localization\Services\LocaleConfiguration;
use IslamDev\Core\Localization\Services\LocaleContext;
use Symfony\Component\Console\Input\ArrayInput;

require dirname(__DIR__).'/bootstrap.php';

[$script, $run, $connectionSequence, $thirdMode] = $argv;
$connections = explode(',', $connectionSequence);
if (
    preg_match('/\Alocale12_[a-f0-9]{12}\z/', $run) !== 1
    || count($connections) > 10
    || array_diff($connections, ['central', 'tenant']) !== []
    || ! in_array($thirdMode, ['enabled', 'disabled'], true)
) {
    throw new RuntimeException('Invalid locale worker arguments.');
}

$app = require dirname(__DIR__, 5).'/bootstrap/app.php';
$kernel = $app->make(Kernel::class);
$kernel->bootstrap();
$locales = $app->make(LocaleContext::class);
$baseline = $locales->defaultLocale();
$registry = config('app.supported_locales');
if ($thirdMode === 'enabled') {
    $registry['pt_BR'] = ['label' => 'Portuguese (Brazil)', 'native' => 'Português (Brasil)', 'rtl' => false];
} else {
    unset($registry['pt_BR']);
}
config(['app.supported_locales' => $registry]);
LocaleConfiguration::validate($registry, $baseline, config('app.fallback_locale'));
app('translator')->addPath(base_path('plugins/islamdev/core/tests/Fixtures/Localization/lang'));

Event::listen(JobAttempted::class, function (JobAttempted $event) use ($run, $baseline): void {
    $written = file_put_contents('/work/'.$run.'.jsonl', json_encode([
        'type' => 'attempt',
        'pid' => getmypid(),
        'locale' => app()->getLocale(),
        'config' => config('app.locale'),
        'translator' => app('translator')->getLocale(),
        'central' => ! tenancy()->initialized && DB::getDefaultConnection() === 'central',
        'database_restored' => tenancy()->tenant === null
            && tenancy()->getBootstrappersUsing === null
            && config('database.connections.tenant') === null
            && array_intersect(['tenant', 'tenant::read', 'tenant::write'], array_keys(DB::getConnections())) === [],
        'connection' => $event->connectionName,
        'uuid' => $event->job->uuid(),
        'baseline' => $baseline,
        'message' => __('core::messages.welcome', ['application' => 'CrownFalcon']),
        'exception' => $event->exception === null ? null : $event->exception->getMessage(),
    ], JSON_THROW_ON_ERROR)."\n", FILE_APPEND | LOCK_EX);

    if ($written === false) {
        throw new RuntimeException('Could not record locale attempt teardown.');
    }
});

foreach ($connections as $connection) {
    $input = new ArrayInput([
        'command' => 'queue:work',
        'connection' => $connection,
        '--queue' => $run,
        '--once' => true,
        '--sleep' => 0,
        '--tries' => 1,
        '--no-interaction' => true,
    ]);
    $status = $kernel->handle($input);
    $kernel->terminate($input, $status);

    if ($status !== 0) {
        exit($status);
    }
}
~~~

## Create `plugins/islamdev/core/tests/Feature/Tenancy/Queues/CrossServerWorkerReuseTest.php`

~~~php
<?php

use Illuminate\Bus\Batch;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Bus;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Redis;
use IslamDev\Core\Tenancy\Models\Tenant;
use IslamDev\Core\Tests\Helpers\CrossServerQueueProbeJob;
use IslamDev\Core\Tests\Helpers\ProvisioningProbe;
use IslamDev\Core\Tests\Helpers\TenantFixtures;
use Stancl\Tenancy\Database\Models\Domain;
use Symfony\Component\Process\Process;

function step42ProvisionTenant(TenantFixtures $fixtures, string $server): Tenant
{
    $label = ProvisioningProbe::label();
    expect(Domain::query()->where('domain', $label)->exists())->toBeFalse();

    $status = Artisan::call('tenants:create-local', [
        'subdomain' => $label,
        '--server' => $server,
        '--no-interaction' => true,
    ]);
    $tenant = Domain::query()->where('domain', $label)->first()?->tenant;
    if ($tenant instanceof Tenant) {
        $fixtures->remember($tenant);
    }

    expect($status)->toBe(0);
    expect($tenant)->toBeInstanceOf(Tenant::class);
    expect($tenant->serverId())->toBe($server);

    return $tenant;
}

function step42ConnectToTenant(#[SensitiveParameter] Tenant $tenant, string $server): PDO
{
    [$host, $port] = match ($server) {
        'primary' => ['postgres', '5432'],
        'secondary' => [getenv('TEST_SECONDARY_DB_HOST'), getenv('TEST_SECONDARY_DB_PORT')],
    };

    return new PDO(
        "pgsql:host={$host};port={$port};dbname={$tenant->tenancy_db_name};sslmode=disable;connect_timeout=3",
        $tenant->tenancy_db_username,
        $tenant->tenancy_db_password,
        [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION],
    );
}

it('reuses one worker across both servers and central through a localized batch failure', function (): void {
    $primary = step42ProvisionTenant($this->tenantFixtures, 'primary');
    $secondary = step42ProvisionTenant($this->tenantFixtures, 'secondary');
    $run = 'locale12_'.bin2hex(random_bytes(6));
    $journal = '/work/'.$run.'.jsonl';
    $readers = [
        'primary' => step42ConnectToTenant($primary, 'primary'),
        'secondary' => step42ConnectToTenant($secondary, 'secondary'),
        'central' => ProvisioningProbe::connect(),
    ];
    $created = [];
    $central = DB::connection('central');
    $centralDatabase = config('database.connections.central.database');
    $centralUsername = config('database.connections.central.username');
    $queue = Queue::connection('central');
    $connections = ['tenant', 'tenant', 'tenant', 'central', 'tenant'];
    expect($queue->size($run))->toBe(0);
    expect(is_file($journal))->toBeFalse();

    try {
        foreach ($readers as $name => $reader) {
            $reader->exec('CREATE TABLE "'.$run.'" (id integer PRIMARY KEY, database_name text NOT NULL, username text NOT NULL)');
            $created[] = $name;
        }

        $primary->run(function () use ($primary, $run): void {
            Queue::connection('tenant')->push(new CrossServerQueueProbeJob($run, 1, $primary->id, 'ar'), '', $run);
        });
        $batch = $secondary->run(function () use ($secondary, $run): Batch {
            return Bus::batch([
                new CrossServerQueueProbeJob($run, 2, $secondary->id, 'pt_BR'),
                new CrossServerQueueProbeJob($run, 3, $secondary->id, 'ar', fail: true),
            ])->name($run)->onConnection('tenant')->onQueue($run)->allowFailures()->dispatch();
        });
        $secondary->run(function () use ($run): void {
            Queue::connection('central')->push(new CrossServerQueueProbeJob($run, 4, null, null), '', $run);
        });
        $primary->run(function () use ($primary, $run): void {
            Queue::connection('tenant')->push(new CrossServerQueueProbeJob($run, 5, $primary->id, 'ar'), '', $run);
        });

        $payloads = array_map(
            fn (string $payload): array => json_decode($payload, true, flags: JSON_THROW_ON_ERROR),
            Redis::connection('queue')->lrange('queues:'.$run, 0, -1),
        );
        expect($payloads)->toHaveCount(5);
        expect(array_map(fn (array $payload): ?string => $payload['tenant_id'] ?? null, $payloads))
            ->toBe([$primary->id, $secondary->id, $secondary->id, null, $primary->id]);

        $worker = new Process([
            PHP_BINARY,
            base_path('plugins/islamdev/core/tests/Helpers/locale-worker.php'),
            $run,
            implode(',', $connections),
            'enabled',
        ], base_path(), ['APP_LOCALE' => 'en', 'APP_FALLBACK_LOCALE' => 'en'], timeout: 60);
        $worker->mustRun();

        $this->assertFileExists($journal);
        $events = array_map(
            fn (string $line): array => json_decode($line, true, flags: JSON_THROW_ON_ERROR),
            file($journal, FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES),
        );
        expect($events)->toHaveCount(15);
        expect(array_unique(array_column($events, 'pid')))->toHaveCount(1);
        $outputs = array_values(array_filter($events, fn (array $row): bool => $row['type'] === 'output'));
        $callbacks = array_values(array_filter($events, fn (array $row): bool => $row['type'] === 'callback-restored'));
        $attempts = array_values(array_filter($events, fn (array $row): bool => $row['type'] === 'attempt'));
        expect(array_column($outputs, 'sequence'))->toBe([1, 2, 3, 4, 5]);
        expect(array_column($outputs, 'tenant'))->toBe([$primary->id, $secondary->id, $secondary->id, null, $primary->id]);
        expect(array_column($outputs, 'database'))->toBe([
            $primary->tenancy_db_name, $secondary->tenancy_db_name, $secondary->tenancy_db_name,
            $centralDatabase, $primary->tenancy_db_name,
        ]);
        expect(array_column($outputs, 'before'))->toBe(array_fill(0, 5, 'en'));
        expect(array_column($outputs, 'active'))->toBe(['ar', 'pt_BR', 'ar', 'en', 'ar']);
        expect(array_column($outputs, 'message'))->toBe([
            'مرحبًا بك في CrownFalcon.', 'Olá, CrownFalcon.', 'مرحبًا بك في CrownFalcon.',
            'Welcome to CrownFalcon.', 'مرحبًا بك في CrownFalcon.',
        ]);
        expect(array_column($callbacks, 'locale'))->toBe(array_fill(0, 5, 'en'));
        expect(array_column($attempts, 'uuid'))->toBe(array_column($payloads, 'uuid'));
        expect(array_column($attempts, 'connection'))->toBe($connections);
        expect(array_column($attempts, 'exception'))->toBe([null, null, 'Intentional locale lifecycle failure.', null, null]);
        foreach ($attempts as $attempt) {
            expect($attempt['central'])->toBeTrue();
            expect($attempt['database_restored'])->toBeTrue();
            expect($attempt['locale'])->toBe('en');
            expect($attempt['config'])->toBe('en');
            expect($attempt['translator'])->toBe('en');
        }

        $destinations = [
            'primary' => [[1, 5], $primary->tenancy_db_name, $primary->tenancy_db_username],
            'secondary' => [[2], $secondary->tenancy_db_name, $secondary->tenancy_db_username],
            'central' => [[4], $centralDatabase, $centralUsername],
        ];
        foreach ($destinations as $name => [$ids, $database, $username]) {
            $rows = $readers[$name]->query('SELECT * FROM "'.$run.'" ORDER BY id')->fetchAll(PDO::FETCH_ASSOC);
            expect(array_map('intval', array_column($rows, 'id')))->toBe($ids);
            expect(array_column($rows, 'database_name'))->toBe(array_fill(0, count($ids), $database));
            expect(array_column($rows, 'username'))->toBe(array_fill(0, count($ids), $username));
        }

        $failed = $central->table('failed_jobs')->where('queue', $run)->get();
        expect($failed)->toHaveCount(1);
        expect($failed[0]->uuid)->toBe($payloads[2]['uuid']);
        expect($failed[0]->connection)->toBe('tenant');
        expect($failed[0]->exception)->toContain('Intentional locale lifecycle failure.');

        $batchRow = $central->table('job_batches')->where('id', $batch->id)->first();
        expect($batchRow)->not->toBeNull();
        expect((int) $batchRow->total_jobs)->toBe(2);
        expect((int) $batchRow->pending_jobs)->toBe(1);
        expect((int) $batchRow->failed_jobs)->toBe(1);
        expect(json_decode($batchRow->failed_job_ids, true, flags: JSON_THROW_ON_ERROR))->toBe([$failed[0]->uuid]);
        expect($batchRow->cancelled_at)->toBeNull();
        expect($queue->size($run))->toBe(0);
    } finally {
        tenancy()->end();

        try {
            $queue->clear($run);
            $central->table('failed_jobs')->where('queue', $run)->delete();
            $central->table('job_batches')->where('name', $run)->delete();
            foreach ($created as $name) {
                $readers[$name]->exec('DROP TABLE "'.$run.'"');
            }
        } finally {
            if (is_file($journal)) {
                unlink($journal);
            }
        }
    }
});
~~~

## Update `CODEBASE_MAP.json`

Merge these entries into the existing top-level object. Replace the summary for the existing worker helper and preserve unrelated entries.

~~~json
{
  "plugins/islamdev/core/tests/Feature/Tenancy/Queues/CrossServerWorkerReuseTest.php": {
    "summary": "Verifies cross-server and central Redis job reuse, localized failure recovery, exact database writes, connection teardown, and central failed-job and batch bookkeeping.",
    "functions": [
      {
        "name": "step42ProvisionTenant",
        "parameters": [
          {"name": "fixtures", "type": "TenantFixtures"},
          {"name": "server", "type": "string"}
        ],
        "returns": "Tenant"
      },
      {
        "name": "step42ConnectToTenant",
        "parameters": [
          {"name": "tenant", "type": "Tenant"},
          {"name": "server", "type": "string"}
        ],
        "returns": "PDO"
      }
    ]
  },
  "plugins/islamdev/core/tests/Helpers/CrossServerQueueProbeJob.php": {
    "summary": "Extends the locale probe with real batch participation, tenant read and write connections, and destination writes that capture the executing database and login.",
    "namespace": "IslamDev\\Core\\Tests\\Helpers",
    "classes": [
      {
        "name": "CrossServerQueueProbeJob",
        "kind": "class",
        "final": true,
        "extends": "LocaleLifecycleProbeJob",
        "methods": [
          {
            "name": "handle",
            "visibility": "public",
            "parameters": [
              {"name": "locales", "type": "LocaleContext"}
            ],
            "returns": "void"
          }
        ]
      }
    ]
  },
  "plugins/islamdev/core/tests/Helpers/locale-worker.php": {
    "summary": "Processes jobs on their named connections in one reused worker process and records job identity, locale restoration, and tenant database teardown."
  }
}
~~~

~~~bash
python3 - <<'PYTHON'
import json
from pathlib import Path, PurePosixPath

def unique(pairs):
    result = {}
    for key, value in pairs:
        assert key not in result, key
        result[key] = value
    return result

entries = json.loads(Path("CODEBASE_MAP.json").read_text(), object_pairs_hook=unique)
assert isinstance(entries, dict)
for key, metadata in entries.items():
    path = PurePosixPath(key)
    assert key == path.as_posix() and not path.is_absolute(), key
    assert ".." not in path.parts and chr(92) not in key, key
    assert Path(key).is_file() and isinstance(metadata, dict), key
PYTHON
~~~

## Format and build

From the repository root, use PHP 8.4, installed Composer dependencies, Node, Docker Compose, and the normal local environment file. The existing Core test namespace autoloads the new job.

~~~bash
vendor/bin/pint --dirty --format agent
vendor/bin/pint --format agent \
    plugins/islamdev/core/tests/Helpers/CrossServerQueueProbeJob.php \
    plugins/islamdev/core/tests/Helpers/locale-worker.php \
    plugins/islamdev/core/tests/Feature/Tenancy/Queues/CrossServerWorkerReuseTest.php
php -l plugins/islamdev/core/tests/Helpers/CrossServerQueueProbeJob.php
php -l plugins/islamdev/core/tests/Helpers/locale-worker.php
php -l plugins/islamdev/core/tests/Feature/Tenancy/Queues/CrossServerWorkerReuseTest.php
npm ci
npm run build
~~~

## Verify in disposable Compose projects

The first run must pass the new case and the four frozen-payload cases. The related run exercises the entire queue directory and locale lifecycle. Both runs must have zero skips. The new case expects five attempts from one PID, with writes to primary for jobs 1 and 5, secondary for job 2, and central for job 4. Job 3 must produce localized output, leave no destination row, and have the same failure UUID in the two central bookkeeping tables.

The script uses prebuilt Compose images. If `crownfalcon-php:testing` is missing, build it with `docker compose -f docker-compose.testing.yaml build app` before running the checks. The lifecycle phase locally aligns the old seven-migration assertion with the eight central migrations in this checkout. The edit takes place only in the disposable application's copied source. Each phase checks its success message because the bootstrap's exception handler can print a failure and return zero.

~~~bash
bash <<'BASH'
set -euo pipefail
project="crownfalcon-step42-focused-$(date +%s)-$$"
test_path=plugins/islamdev/core/tests/Feature

compose() {
    docker compose -p "${project:?}" -f docker-compose.testing.yaml "$@"
}

cleanup() {
    result=$?
    trap - EXIT
    compose down --volumes --remove-orphans || result=1
    exit "$result"
}

start() {
    printf 'Disposable project %s\n' "$project"
    compose config --quiet
    compose up --no-build -d --wait --wait-timeout 240 app nginx worker-central worker-tenant
}

remove_project() {
    compose down --volumes --remove-orphans
    test -z "$(docker ps -aq --filter "label=com.docker.compose.project=$project")"
    test -z "$(docker volume ls -q --filter "label=com.docker.compose.project=$project")"
    test -z "$(docker network ls -q --filter "label=com.docker.compose.project=$project")"
    printf 'PASS: removed %s\n' "$project"
}

check_phase() {
    local expected="$1" output
    shift
    output="$("$@" 2>&1)" || { printf '%s\n' "$output"; return 1; }
    printf '%s\n' "$output"
    [[ "$output" == *"$expected"* ]]
}

trap cleanup EXIT
trap 'exit 130' INT
trap 'exit 143' TERM
start
compose run --rm -T tests vendor/bin/pest --compact --fail-on-skipped \
    "$test_path/Tenancy/Queues/CrossServerWorkerReuseTest.php" \
    "$test_path/Tenancy/Queues/QueuedJobCompatibilityTest.php" < /dev/null
compose run --rm -T tests vendor/bin/pest --compact --fail-on-skipped \
    "$test_path/Tenancy/Queues" "$test_path/Localization/LocaleLifecycleTest.php" < /dev/null
remove_project

project="crownfalcon-step42-lifecycle-$(date +%s)-$$"
start
compose exec -T app sed -i \
    's/assertCount(7, /assertCount(8, /; s/Expected the seven historical central migrations./Expected eight central migrations including placement./' \
    tests/Support/infrastructure-check.php
check_phase 'PASS: two tenants, repeat creation' \
    compose exec -T --user www-data app php tests/Support/infrastructure-check.php prepare
central_before="$(compose ps -q worker-central)"
tenant_before="$(compose ps -q worker-tenant)"
compose down --remove-orphans
start
central_after="$(compose ps -q worker-central)"
tenant_after="$(compose ps -q worker-tenant)"
[[ -n "$central_before" && -n "$central_after" && "$central_before" != "$central_after" ]]
[[ -n "$tenant_before" && -n "$tenant_after" && "$tenant_before" != "$tenant_after" ]]
check_phase 'PASS: recreated Compose workers' \
    compose exec -T --user www-data app php tests/Support/infrastructure-check.php verify
check_phase 'PASS: initialization failure' \
    compose run --rm -T --no-deps app php tests/Support/infrastructure-check.php failure
remove_project

project="crownfalcon-step42-serial-$(date +%s)-$$"
start
compose run --rm -T tests vendor/bin/pest --compact --fail-on-skipped < /dev/null
remove_project
trap - EXIT INT TERM
BASH
git diff --check
git status --short
~~~

The serial suite must pass with zero skips. Preserve failure output and check the copied stack or targeted test before retrying. If cleanup is interrupted, use `docker compose -p "<printed disposable project>" -f docker-compose.testing.yaml down --volumes --remove-orphans` with the exact printed project name.

## Review handoff

Provide the applied test and map diff, focused and full test counts, lifecycle output, and disposable cleanup confirmation. Keep Step 42 current until the diff and evidence are accepted.
