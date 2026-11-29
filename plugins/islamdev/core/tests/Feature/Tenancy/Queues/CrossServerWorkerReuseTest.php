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
