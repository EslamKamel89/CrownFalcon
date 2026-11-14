<?php

use Illuminate\Support\Facades\Bus;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Queue;
use IslamDev\Core\Tests\Helpers\QueueProbe;
use IslamDev\Core\Tests\Helpers\QueueProbeJob;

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
