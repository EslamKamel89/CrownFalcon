# Step 44 — Test outages and recovery without fallback

Implement the [approved Step 44 plan](../../docs/features/step-2-core-foundation-and-access-management/implementation.md#step-44--test-outages-and-recovery-without-fallback) after accepting Step 43. Add a permanent Compose integration check and run the existing queue, routing, provisioning, and maintenance regressions. Run the outage check separately from Pest so a stopped service cannot affect unrelated tests.

The test starts one Redis worker against a healthy secondary, keeps it alive while secondary is stopped, and uses the same process after recovery. The existing testing bootstrap guards each invocation. The generated migration and probe data live in the disposable project's volumes.

## Create `tests/Support/check-tenant-server-outage.php`

~~~php
<?php

declare(strict_types=1);

use Illuminate\Contracts\Console\Kernel;
use Illuminate\Queue\Events\JobAttempted;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Redis;
use IslamDev\Core\Tenancy\Models\Tenant;
use IslamDev\Core\Tenancy\Services\TenantDatabaseUnavailable;
use IslamDev\Core\Tests\Helpers\CrossServerQueueProbeJob;
use IslamDev\Core\Tests\Helpers\ProvisioningProbe;
use IslamDev\Core\Tests\Helpers\QueueProbe;
use PHPUnit\Framework\Assert;
use Stancl\Tenancy\Database\Models\Domain;
use Symfony\Component\Console\Input\ArrayInput;
use Tests\Support\NginxProbe;

require dirname(__DIR__).'/bootstrap.php';

function outageCreate(string $label, string $server): int
{
    return Artisan::call('tenants:create-local', [
        'subdomain' => $label,
        '--server' => $server,
        '--no-interaction' => true,
    ]);
}

function outageTenant(string $label): Tenant
{
    $tenant = Domain::query()->where('domain', $label)->first()?->tenant;
    Assert::assertInstanceOf(Tenant::class, $tenant);

    return $tenant;
}

function outageConnect(#[SensitiveParameter] Tenant $tenant, string $server): PDO
{
    [$host, $port] = match ($server) {
        'primary' => ['postgres', '5432'],
        'secondary' => [getenv('TEST_SECONDARY_DB_HOST'), getenv('TEST_SECONDARY_DB_PORT')],
    };

    return new PDO(
        "pgsql:host={$host};port={$port};dbname={$tenant->tenancy_db_name};sslmode=disable",
        $tenant->tenancy_db_username,
        $tenant->tenancy_db_password,
        [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION, PDO::ATTR_TIMEOUT => 3],
    );
}

function outageRequest(string $label, Tenant $tenant): void
{
    $response = NginxProbe::request($label.'.'.config('domains.platform'), '/test/context');
    Assert::assertSame(200, $response->status());
    Assert::assertSame($tenant->getTenantKey(), $response->json('tenant_id'));
    Assert::assertSame($tenant->tenancy_db_name, $response->json('database'));
}

function outageDispatch(Tenant $tenant, string $queue, int $sequence): void
{
    $tenant->run(fn () => Queue::connection('tenant')->push(
        new CrossServerQueueProbeJob($queue, $sequence, $tenant->id, 'ar'),
        '',
        $queue,
    ));
}

/** @return list<array<string, mixed>> */
function outageAttempts(string $journal): array
{
    return array_map(
        static fn (string $line): array => json_decode($line, true, flags: JSON_THROW_ON_ERROR),
        file($journal, FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES) ?: [],
    );
}

/** @param list<int> $expected */
function outageAssertWrites(PDO $connection, string $table, array $expected, ?Tenant $tenant = null): void
{
    $rows = $connection->query('SELECT * FROM "'.$table.'" ORDER BY id')->fetchAll(PDO::FETCH_ASSOC);
    Assert::assertSame($expected, array_map('intval', array_column($rows, 'id')));
    if ($tenant !== null) {
        Assert::assertSame(array_fill(0, count($expected), $tenant->tenancy_db_name), array_column($rows, 'database_name'));
        Assert::assertSame(array_fill(0, count($expected), $tenant->tenancy_db_username), array_column($rows, 'username'));
    }
}

function outageMigrate(Tenant $tenant): int
{
    return Artisan::call('tenants:migrate', [
        '--tenants' => [$tenant->id],
        '--no-interaction' => true,
    ]);
}

function outageHasMigration(PDO $connection, string $identity): bool
{
    $query = $connection->prepare('SELECT count(*) FROM migrations WHERE migration = ?');
    $query->execute([$identity]);

    return (int) $query->fetchColumn() === 1;
}

try {
    Assert::assertCount(3, $argv);
    [, $phase, $token] = $argv;
    Assert::assertMatchesRegularExpression('/\A[a-f0-9]{12}\z/', $token);
    $app = require dirname(__DIR__, 2).'/bootstrap/app.php';
    $kernel = $app->make(Kernel::class);
    $kernel->bootstrap();

    $primaryLabel = 'outage44-'.$token.'-a';
    $secondaryLabel = 'outage44-'.$token.'-b';
    $retryLabel = 'outage44-'.$token.'-retry';
    $queue = 'locale12_'.$token;
    $statePath = '/work/outage44-'.$token.'.json';
    $journal = '/work/outage44-'.$token.'-attempts.jsonl';
    $safeMessage = 'The assigned tenant database is unavailable.';

    if ($phase === 'worker') {
        Assert::assertFileExists($statePath);
        Assert::assertFileDoesNotExist($journal);

        Event::listen(JobAttempted::class, function (JobAttempted $event) use ($journal): void {
            $record = [
                'pid' => getmypid(),
                'uuid' => $event->job->uuid(),
                'tenant' => $event->job->payload()['tenant_id'] ?? null,
                'exception' => $event->exception?->getMessage(),
                'restored' => ! tenancy()->initialized
                    && tenancy()->tenant === null
                    && tenancy()->getBootstrappersUsing === null
                    && DB::getDefaultConnection() === 'central'
                    && config('database.connections.tenant') === null
                    && array_intersect(['tenant', 'tenant::read', 'tenant::write'], array_keys(DB::getConnections())) === [],
            ];
            Assert::assertNotFalse(file_put_contents($journal, json_encode($record, JSON_THROW_ON_ERROR)."\n", FILE_APPEND | LOCK_EX));
        });

        $input = new ArrayInput([
            'command' => 'queue:work',
            'connection' => 'tenant',
            '--queue' => $queue,
            '--max-jobs' => 4,
            '--max-time' => 150,
            '--sleep' => 1,
            '--tries' => 1,
            '--timeout' => 20,
            '--no-interaction' => true,
        ]);
        $status = $kernel->handle($input);
        $kernel->terminate($input, $status);
        Assert::assertSame(0, $status);
        Assert::assertFileExists($journal);
        Assert::assertCount(4, outageAttempts($journal));
        echo "PASS: one worker completed four attempts\n";
        exit(0);
    }

    if ($phase === 'prepare') {
        Assert::assertFileDoesNotExist($statePath);
        Assert::assertSame(0, Queue::connection('tenant')->size($queue));
        NginxProbe::ready();
        foreach ([$primaryLabel => 'primary', $secondaryLabel => 'secondary'] as $label => $server) {
            Assert::assertFalse(Domain::query()->where('domain', $label)->exists());
            Assert::assertSame(0, outageCreate($label, $server));
            $tenant = outageTenant($label);
            Assert::assertSame($server, $tenant->serverId());
            outageRequest($label, $tenant);
        }

        $primary = outageTenant($primaryLabel);
        $secondary = outageTenant($secondaryLabel);
        foreach ([outageConnect($primary, 'primary'), outageConnect($secondary, 'secondary'), ProvisioningProbe::connect()] as $connection) {
            $connection->exec('CREATE TABLE "'.$queue.'" (id integer PRIMARY KEY, database_name text NOT NULL, username text NOT NULL)');
        }

        $migration = ProvisioningProbe::migration();
        outageDispatch($secondary, $queue, 1);
        outageDispatch($secondary, $queue, 2);
        $stagedPayload = Redis::connection('queue')->rpop('queues:'.$queue);
        Assert::assertIsString($stagedPayload);
        Assert::assertSame($secondary->id, json_decode($stagedPayload, true, flags: JSON_THROW_ON_ERROR)['tenant_id']);
        Assert::assertSame(1, Queue::connection('tenant')->size($queue));

        Assert::assertNotFalse(file_put_contents($statePath, json_encode([
            'staged_payload' => $stagedPayload,
            'migration' => pathinfo($migration, PATHINFO_FILENAME),
            'primary_snapshot' => ProvisioningProbe::snapshot(),
            'secondary_id' => $secondary->id,
        ], JSON_THROW_ON_ERROR)));
        echo "PASS: healthy tenants and baseline job prepared\n";
        exit(0);
    }

    Assert::assertFileExists($statePath);
    $state = json_decode(file_get_contents($statePath), true, flags: JSON_THROW_ON_ERROR);
    $primary = outageTenant($primaryLabel);
    $secondary = outageTenant($secondaryLabel);
    $primaryDatabase = outageConnect($primary, 'primary');
    $centralDatabase = ProvisioningProbe::connect();
    Assert::assertSame($state['secondary_id'], $secondary->id);
    Assert::assertSame('secondary', $secondary->serverId());

    if ($phase === 'baseline') {
        QueueProbe::waitUntil(fn (): bool => is_file($journal) && count(outageAttempts($journal)) >= 1, 'The worker did not finish its healthy secondary attempt.', 30);
        $attempts = outageAttempts($journal);
        Assert::assertCount(1, $attempts);
        Assert::assertSame($secondary->id, $attempts[0]['tenant']);
        Assert::assertNull($attempts[0]['exception']);
        Assert::assertTrue($attempts[0]['restored']);
        outageAssertWrites(outageConnect($secondary, 'secondary'), $queue, [1], $secondary);
        echo "PASS: worker used secondary before the outage\n";
        exit(0);
    }

    if ($phase === 'outage') {
        $response = NginxProbe::request($secondaryLabel.'.'.config('domains.platform'), '/test/context');
        Assert::assertSame(500, $response->status());
        Assert::assertSame($safeMessage, $response->body());
        outageRequest($primaryLabel, $primary);

        Assert::assertNotSame(0, outageCreate($retryLabel, 'secondary'));
        Assert::assertStringContainsString('administrator connection', Artisan::output());
        Assert::assertFalse(Domain::query()->where('domain', $retryLabel)->exists());
        ProvisioningProbe::assertCentralAndUnlocked($retryLabel);
        Assert::assertSame($state['primary_snapshot'], ProvisioningProbe::snapshot());

        try {
            outageMigrate($secondary);
            Assert::fail('Secondary maintenance should have failed during initialization.');
        } catch (TenantDatabaseUnavailable $exception) {
            Assert::assertSame($safeMessage, $exception->getMessage());
            Assert::assertNull($exception->getPrevious());
        }
        Assert::assertFalse(tenancy()->initialized);
        Assert::assertSame('central', DB::getDefaultConnection());
        Assert::assertNull(config('database.connections.tenant'));
        Assert::assertFalse(outageHasMigration($primaryDatabase, $state['migration']));
        Assert::assertFalse(outageHasMigration($centralDatabase, $state['migration']));
        Assert::assertSame(0, outageMigrate($primary));
        Assert::assertTrue(outageHasMigration($primaryDatabase, $state['migration']));
        Assert::assertFalse(outageHasMigration($centralDatabase, $state['migration']));

        Queue::connection('tenant')->pushRaw($state['staged_payload'], $queue);
        outageDispatch($primary, $queue, 3);
        QueueProbe::waitUntil(fn (): bool => count(outageAttempts($journal)) >= 3, 'The worker did not finish the outage attempts.', 35);
        $attempts = outageAttempts($journal);
        Assert::assertCount(3, $attempts);
        Assert::assertSame([$secondary->id, $secondary->id, $primary->id], array_column($attempts, 'tenant'));
        Assert::assertSame([null, $safeMessage, null], array_column($attempts, 'exception'));
        Assert::assertSame([true, true, true], array_column($attempts, 'restored'));
        Assert::assertCount(1, array_unique(array_column($attempts, 'pid')));
        $failed = DB::connection('central')->table('failed_jobs')->where('queue', $queue)->get();
        Assert::assertCount(1, $failed);
        Assert::assertSame($attempts[1]['uuid'], $failed[0]->uuid);
        Assert::assertSame('tenant', $failed[0]->connection);
        Assert::assertStringContainsString($safeMessage, $failed[0]->exception);
        outageAssertWrites($primaryDatabase, $queue, [3], $primary);
        outageAssertWrites($centralDatabase, $queue, []);
        Assert::assertSame($state['primary_snapshot'], ProvisioningProbe::snapshot());

        echo "PASS: secondary failures stayed isolated and the original worker processed primary\n";
        exit(0);
    }

    if ($phase === 'recover') {
        $secondaryDatabase = outageConnect($secondary, 'secondary');
        outageRequest($secondaryLabel, $secondary);
        outageAssertWrites($secondaryDatabase, $queue, [1], $secondary);
        Assert::assertFalse(outageHasMigration($secondaryDatabase, $state['migration']));
        Assert::assertSame(0, outageMigrate($secondary));
        Assert::assertTrue(outageHasMigration($secondaryDatabase, $state['migration']));
        Assert::assertSame(0, outageCreate($secondaryLabel, 'secondary'));
        Assert::assertSame($secondary->id, outageTenant($secondaryLabel)->id);
        Assert::assertSame(0, outageCreate($retryLabel, 'secondary'));
        $retried = outageTenant($retryLabel);
        Assert::assertSame('secondary', $retried->serverId());
        outageRequest($retryLabel, $retried);

        outageDispatch($secondary, $queue, 4);
        QueueProbe::waitUntil(fn (): bool => count(outageAttempts($journal)) >= 4, 'The worker did not finish the recovery attempt.', 35);
        $attempts = outageAttempts($journal);
        Assert::assertCount(4, $attempts);
        Assert::assertSame($secondary->id, $attempts[3]['tenant']);
        Assert::assertNull($attempts[3]['exception']);
        Assert::assertTrue($attempts[3]['restored']);
        Assert::assertCount(1, array_unique(array_column($attempts, 'pid')));
        $handlerEvents = array_filter(outageAttempts('/work/'.$queue.'.jsonl'), fn (array $event): bool => $event['type'] === 'output');
        Assert::assertSame([1, 3, 4], array_column($handlerEvents, 'sequence'));
        Assert::assertSame(0, Queue::connection('tenant')->size($queue));
        outageAssertWrites($secondaryDatabase, $queue, [1, 4], $secondary);
        outageAssertWrites($primaryDatabase, $queue, [3], $primary);
        outageAssertWrites($centralDatabase, $queue, []);
        Assert::assertFalse(outageHasMigration($centralDatabase, $state['migration']));

        echo "PASS: maintenance, requests, provisioning retry, and the original worker recovered on secondary\n";
        exit(0);
    }

    throw new LogicException('Unsupported outage test phase.');
} catch (Throwable $exception) {
    fwrite(STDERR, $exception::class.': '.$exception->getMessage().PHP_EOL);
    exit(1);
}
~~~

The prepare phase stages the exact secondary payload while tenancy can initialize. During the outage the test releases those existing bytes to Redis, as it would for already queued work. The staged payload uses the application's ordinary tenant identity and dispatch path.

## Create `tests/Support/check-tenant-server-outage.sh`

~~~bash
#!/usr/bin/env bash
set -euo pipefail
cd "$(dirname "$0")/../.."

project="crownfalcon-step44-outage-$(date +%s)-$$"
token="$(openssl rand -hex 6)"
worker_log="$(mktemp -t crownfalcon-step44-worker.XXXXXXXX)"
worker_process=

compose() {
    docker compose -p "${project:?}" -f docker-compose.testing.yaml "$@"
}

cleanup() {
    local result=$?
    trap - EXIT
    if [[ "$result" -ne 0 ]]; then
        cat "$worker_log"
        compose logs --no-color --tail 40 app postgres-secondary || true
    fi
    compose down --volumes --remove-orphans || result=1
    if [[ -n "$worker_process" ]]; then
        kill "$worker_process" 2>/dev/null || true
        wait "$worker_process" 2>/dev/null || true
    fi
    rm -f "$worker_log"
    exit "$result"
}

phase() {
    local operation="$1" expected="$2" output
    output="$(compose exec -T --user www-data app php tests/Support/check-tenant-server-outage.php "$operation" "$token" 2>&1)" ||
        { printf '%s\n' "$output"; return 1; }
    printf '%s\n' "$output"
    [[ "$output" == *"$expected"* ]]
}

trap cleanup EXIT
trap 'exit 130' INT
trap 'exit 143' TERM
printf 'Disposable outage project %s\n' "$project"
compose config --quiet
compose up --no-build -d --wait --wait-timeout 240 app nginx worker-central worker-tenant

app_before="$(compose ps -q app)"
primary_before="$(compose ps -q postgres)"
[[ -n "$app_before" && -n "$primary_before" ]]
phase prepare 'PASS: healthy tenants and baseline job prepared'

compose exec -T --user www-data app php tests/Support/check-tenant-server-outage.php worker "$token" >"$worker_log" 2>&1 &
worker_process=$!
phase baseline 'PASS: worker used secondary before the outage'

compose stop postgres-secondary
test -z "$(compose ps --status running -q postgres-secondary)"
test "$(compose ps -q app)" = "$app_before"
test "$(compose ps -q postgres)" = "$primary_before"
kill -0 "$worker_process"
phase outage 'PASS: secondary failures stayed isolated and the original worker processed primary'

compose up --no-build -d --wait --wait-timeout 90 postgres-secondary
test "$(compose ps -q app)" = "$app_before"
test "$(compose ps -q postgres)" = "$primary_before"
kill -0 "$worker_process"
phase recover 'PASS: maintenance, requests, provisioning retry, and the original worker recovered on secondary'

wait "$worker_process"
worker_process=
cat "$worker_log"
rg -F 'PASS: one worker completed four attempts' "$worker_log"

compose down --volumes --remove-orphans
test -z "$(docker ps -aq --filter "label=com.docker.compose.project=$project")"
test -z "$(docker volume ls -q --filter "label=com.docker.compose.project=$project")"
test -z "$(docker network ls -q --filter "label=com.docker.compose.project=$project")"
rm -f "$worker_log"
trap - EXIT INT TERM
printf 'PASS: removed %s\n' "$project"
~~~

## Update `CODEBASE_MAP.json`

Merge these two entries into the existing top-level object. Preserve unrelated entries.

~~~json
{
  "tests/Support/check-tenant-server-outage.php": {
    "summary": "Runs guarded tenant provisioning, HTTP, maintenance, and real queue outage phases and verifies database writes and recovery across the two PostgreSQL clusters.",
    "functions": [
      {"name": "outageCreate", "parameters": [{"name": "label", "type": "string"}, {"name": "server", "type": "string"}], "returns": "int"},
      {"name": "outageTenant", "parameters": [{"name": "label", "type": "string"}], "returns": "Tenant"},
      {"name": "outageConnect", "parameters": [{"name": "tenant", "type": "Tenant"}, {"name": "server", "type": "string"}], "returns": "PDO"},
      {"name": "outageRequest", "parameters": [{"name": "label", "type": "string"}, {"name": "tenant", "type": "Tenant"}], "returns": "void"},
      {"name": "outageDispatch", "parameters": [{"name": "tenant", "type": "Tenant"}, {"name": "queue", "type": "string"}, {"name": "sequence", "type": "int"}], "returns": "void"},
      {"name": "outageAttempts", "parameters": [{"name": "journal", "type": "string"}], "returns": "array"},
      {"name": "outageAssertWrites", "parameters": [{"name": "connection", "type": "PDO"}, {"name": "table", "type": "string"}, {"name": "expected", "type": "array"}, {"name": "tenant", "type": "?Tenant", "default": "null"}], "returns": "void"},
      {"name": "outageMigrate", "parameters": [{"name": "tenant", "type": "Tenant"}], "returns": "int"},
      {"name": "outageHasMigration", "parameters": [{"name": "connection", "type": "PDO"}, {"name": "identity", "type": "string"}], "returns": "bool"}
    ]
  },
  "tests/Support/check-tenant-server-outage.sh": {
    "summary": "Orchestrates secondary shutdown and recovery around one live worker and removes the disposable two-server Compose project."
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

## Format and verify

From the repository root, use PHP 8.4, installed Composer dependencies, Node, Docker Compose, and the local environment file. Use the existing testing image. If it is missing, build it with `docker compose -f docker-compose.testing.yaml build app`.

~~~bash
vendor/bin/pint --dirty --format agent
vendor/bin/pint --format agent tests/Support/check-tenant-server-outage.php
php -l tests/Support/check-tenant-server-outage.php
bash -n tests/Support/check-tenant-server-outage.sh
npm ci
npm run build
bash tests/Support/check-tenant-server-outage.sh
~~~

Expect five PASS observations covering preparation, the initial secondary job, isolation and primary continuation during the outage, recovery on the original server, and completion of four attempts by one worker. The runner then reports project removal.

Run the focused and full serial regressions against fresh, healthy projects. Both runs must pass with zero skips.

~~~bash
bash <<'BASH'
set -euo pipefail
project="crownfalcon-step44-focused-$(date +%s)-$$"
test_path=plugins/islamdev/core/tests/Feature

compose() {
    docker compose -p "${project:?}" -f docker-compose.testing.yaml "$@"
}

cleanup() {
    local result=$?
    trap - EXIT
    compose down --volumes --remove-orphans || result=1
    exit "$result"
}

start() {
    printf 'Disposable regression project %s\n' "$project"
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

trap cleanup EXIT
trap 'exit 130' INT
trap 'exit 143' TERM
start
compose run --rm -T tests vendor/bin/pest --compact --fail-on-skipped \
    "$test_path/Tenancy/Platform/TwoServerFixtureSafetyTest.php" \
    "$test_path/Tenancy/Provisioning" "$test_path/Tenancy/Routing" \
    "$test_path/Tenancy/Queues" "$test_path/Tenancy/ServerAwareMaintenanceTest.php" < /dev/null
remove_project

project="crownfalcon-step44-serial-$(date +%s)-$$"
start
compose run --rm -T tests vendor/bin/pest --compact --fail-on-skipped < /dev/null
remove_project
trap - EXIT INT TERM
BASH
git diff --check
git status --short
~~~

If cleanup is interrupted, use `docker compose -p "<printed disposable project>" -f docker-compose.testing.yaml down --volumes --remove-orphans` with the exact project printed by the affected run.

## Review handoff

Provide the two test files and map diff, the outage phase output, focused and serial results, and disposable cleanup confirmation. Keep Step 44 current until the diff and verification are accepted.
