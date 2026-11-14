<?php

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Str;
use IslamDev\Core\Tests\Helpers\QueueProbe;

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
            $payload['tenant_id'] = (string) Str::uuid();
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
