<?php

use Illuminate\Support\Facades\Queue;
use IslamDev\Core\Tenancy\Jobs\LocalQueueProbe;
use IslamDev\Core\Tests\Helpers\ArchivedQueuePayload;
use IslamDev\Core\Tests\Helpers\ProvisioningProbe;
use IslamDev\Core\Tests\Helpers\QueueProbe;
use IslamDev\Core\Tests\Helpers\QueueProbeJob;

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
            ? LocalQueueProbe::class
            : QueueProbeJob::class;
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
