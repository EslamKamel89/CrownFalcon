<?php

use Illuminate\Contracts\Console\Kernel;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Redis;
use Illuminate\Support\Facades\Storage;
use IslamDev\Core\CoreServiceProvider;
use IslamDev\Core\Tenancy\Models\Tenant;
use IslamDev\Core\Tests\Helpers\CentralMigrationProbe;
use IslamDev\Core\Tests\Helpers\ProvisioningProbe;
use IslamDev\Core\Tests\Helpers\QueueProbe;
use IslamDev\Core\Tests\Helpers\TenantFixtures;
use PHPUnit\Framework\Assert;
use Symfony\Component\Process\Process;
use Tests\Support\NginxProbe;

require dirname(__DIR__).'/bootstrap.php';
$app = require dirname(__DIR__, 2).'/bootstrap/app.php';
$app->make(Kernel::class)->bootstrap();
$phase = $argv[1] ?? '';
$statePath = '/work/step12.json';

function step12Within(?Tenant $tenant, callable $callback): mixed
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

function step12Paused(): void
{
    QueueProbe::waitUntil(
        fn (): bool => is_file('/work/worker-central-paused') && is_file('/work/worker-tenant-paused'),
        'Both Compose workers must be paused.',
    );
    Assert::assertFileDoesNotExist('/work/step11-workers-enabled');
}

if ($phase === 'failure') {
    Assert::assertFalse(@fsockopen('127.0.0.1', 9000, timeout: 2));
    $process = new Process(['app-entrypoint', 'php-fpm'], base_path(), [
        'DB_PASSWORD' => 'step12-intentionally-invalid-password',
    ], timeout: 120);
    $process->run();
    Assert::assertFalse($process->isSuccessful(), 'Invalid credentials must stop app startup.');
    Assert::assertStringContainsString('SQLSTATE', $process->getOutput().$process->getErrorOutput());
    Assert::assertFalse(@fsockopen('127.0.0.1', 9000, timeout: 2), 'PHP-FPM must not serve after initialization fails.');
    echo "PASS: initialization failure prevents PHP-FPM readiness\n";
    exit(0);
}

if ($phase === 'prepare') {
    Assert::assertFileDoesNotExist($statePath, 'Use a fresh disposable project.');
    step12Paused();
    $migrator = app('migrator');
    Assert::assertContains(CoreServiceProvider::centralMigrationPath(), $migrator->paths());
    $files = $migrator->getMigrationFiles([
        ...$migrator->paths(),
        database_path('migrations'),
    ]);
    Assert::assertSame([
        ...CentralMigrationProbe::MIGRATIONS,
        '2026_11_22_000031_add_server_assignment_to_tenants_table',
        '2026_12_01_000032_add_language_to_central_users_table',
    ], array_keys($files));
    $ran = $migrator->getRepository()->getRan();
    Assert::assertNotEmpty($ran);
    Assert::assertSame([], array_values(array_diff(array_keys($files), $ran)), 'Startup left pending central migrations.');
    Assert::assertSame(0, DB::table('users')->count(), 'Startup must not seed users.');
    Assert::assertSame(0, Artisan::call('db:seed', ['--no-interaction' => true]));
    Assert::assertSame(1, DB::table('users')->where('email', 'admin@gmail.com')->count());
    echo "PASS: automatic central migrations and manual seeding\n";

    $fixtures = new TenantFixtures;
    $tenants = [$fixtures->create(), $fixtures->create()];
    $probe = new QueueProbe($tenants, defaultQueues: true);
    $run = $probe->run;
    $registry = ProvisioningProbe::snapshot();
    foreach ([null, ...$tenants] as $tenant) {
        $marker = $tenant?->id ?? 'central';
        ProvisioningProbe::connect($tenant)->prepare('INSERT INTO "'.$run.'" (id, marker) VALUES (0, ?)')->execute([$marker]);
        step12Within($tenant, function () use ($run, $marker): void {
            Redis::connection('sessions')->set($run, $marker);
        });
        if ($tenant !== null) {
            Assert::assertSame(0, Artisan::call('tenants:create-local', [
                'subdomain' => $tenant->domains()->value('domain'), '--no-interaction' => true,
            ]));
        }
        Assert::assertSame($marker, ProvisioningProbe::connect($tenant)->query('SELECT marker FROM "'.$run.'" WHERE id = 0')->fetchColumn());
        $probe->dispatch($tenant, $tenant === null ? 'central' : 'tenant', 1);
    }
    Assert::assertSame($registry, ProvisioningProbe::snapshot(), 'Healthy repeat creation changed registry or resources.');
    $state = ['run' => $run, 'tenants' => array_map(fn (Tenant $tenant): string => $tenant->id, $tenants), 'registry' => $registry, 'migrations' => $ran];
    Assert::assertNotFalse(file_put_contents($statePath, json_encode($state, JSON_THROW_ON_ERROR)));
    Assert::assertSame(1, Queue::connection('central')->size('platform'));
    Assert::assertSame(2, Queue::connection('tenant')->size('tenants'));
    echo "PASS: two tenants, repeat creation, database/Redis/private-file markers and pending jobs prepared\n";
    exit(0);
}

if ($phase !== 'verify') {
    throw new RuntimeException('Use prepare, verify, or failure.');
}

step12Paused();
$state = json_decode(file_get_contents($statePath), true, flags: JSON_THROW_ON_ERROR);
$run = $state['run'];
Assert::assertMatchesRegularExpression('/\Astep11_[a-f0-9]{12}\z/', $run);
$tenants = array_map(fn (string $id): Tenant => Tenant::findOrFail($id), $state['tenants']);
Assert::assertSame($state['registry'], ProvisioningProbe::snapshot());
Assert::assertSame($state['migrations'], app('migrator')->getRepository()->getRan());
Assert::assertSame(1, DB::table('users')->where('email', 'admin@gmail.com')->count());
NginxProbe::ready();
foreach ([null, ...$tenants] as $tenant) {
    $marker = $tenant?->id ?? 'central';
    Assert::assertSame($marker, ProvisioningProbe::connect($tenant)->query('SELECT marker FROM "'.$run.'" WHERE id = 0')->fetchColumn());
    step12Within($tenant, function () use ($run, $marker): void {
        Assert::assertSame($marker, Cache::get($run));
        Assert::assertSame($marker, Redis::connection('sessions')->get($run));
        Assert::assertSame($marker, Storage::disk('local')->get($run.'/seed.txt'));
    });
    $host = ($tenant === null ? '' : $tenant->domains()->value('domain').'.').config('domains.platform');
    $response = NginxProbe::request($host, $tenant === null ? '/up' : '/test/context');
    Assert::assertSame(200, $response->status(), $host);
    if ($tenant !== null) {
        Assert::assertSame($tenant->id, $response->json('tenant_id'));
        Assert::assertSame($tenant->tenancy_db_name, $response->json('database'));
    }
}
Assert::assertSame(1, Queue::connection('central')->size('platform'));
Assert::assertSame(2, Queue::connection('tenant')->size('tenants'));
echo "PASS: PostgreSQL, Redis, private files and pending jobs survived container recreation\n";

try {
    touch('/work/step11-workers-enabled');
    QueueProbe::waitUntil(function () use ($run, $tenants): bool {
        foreach ([null, ...$tenants] as $tenant) {
            if ((int) ProvisioningProbe::connect($tenant)->query('SELECT count(*) FROM "'.$run.'" WHERE id = 1')->fetchColumn() !== 1) {
                return false;
            }
        }

        return true;
    }, 'Recreated workers did not process all persisted jobs.');
    foreach ([null, ...$tenants] as $tenant) {
        $row = ProvisioningProbe::connect($tenant)->query('SELECT * FROM "'.$run.'" WHERE id = 1')->fetch(PDO::FETCH_ASSOC);
        Assert::assertSame($tenant?->id ?? 'central', $row['marker']);
        Assert::assertSame($tenant?->tenancy_db_name ?? config('database.connections.central.database'), $row['database_name']);
        Assert::assertSame(1, (int) $row['attempts']);
    }
    QueueProbe::waitUntil(fn (): bool => Queue::connection('central')->size('platform') === 0 && Queue::connection('tenant')->size('tenants') === 0, 'Queues did not drain.');
    Assert::assertSame(0, DB::table('failed_jobs')->where('payload', 'like', '%'.$run.'%')->count());
    echo "PASS: recreated Compose workers processed persisted platform and tenant jobs in their own contexts\n";
} finally {
    if (is_file('/work/step11-workers-enabled')) {
        unlink('/work/step11-workers-enabled');
    }
    Cache::forever('illuminate:queue:restart', 'step12-stop-'.bin2hex(random_bytes(6)));
    step12Paused();
}
