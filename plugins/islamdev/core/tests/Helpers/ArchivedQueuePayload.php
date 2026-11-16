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
