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
