<?php

declare(strict_types=1);

use Illuminate\Contracts\Console\Kernel;
use Illuminate\Contracts\Queue\Factory;
use Illuminate\Database\DatabaseManager;
use Illuminate\Queue\CallQueuedClosure;
use IslamDev\Core\Tenancy\TenantConnections;
use IslamDev\Core\Tenancy\TenantDatabase;
use IslamDev\Core\Tenancy\TenantRegistry;

if (! preg_match('/^cf-test-[a-f0-9]{20}$/D', (string) getenv('CF_TEST_PROJECT')) || getenv('APP_ENV') !== 'testing') {
    throw new RuntimeException('Disposable test project required.');
}

require 'vendor/autoload.php';
$app = require 'bootstrap/app.php';
$app->make(Kernel::class)->bootstrap();
restore_exception_handler();

$a = '00000000-0000-4000-8000-00000000000a';
$b = '00000000-0000-4000-8000-00000000000b';
$phase = $argv[1];
if ($phase === 'register') {
    $credentials = json_decode(stream_get_contents(STDIN), true, flags: JSON_THROW_ON_ERROR);
    $registry = $app->make(TenantRegistry::class);
    $registry->register($a, 'trial-a', 'primary', $credentials['A']);
    $registry->register($b, 'trial-b', 'secondary', $credentials['B']);
    $registry->register('00000000-0000-4000-8000-00000000000c', 'missing-db', 'primary', $credentials['C']);
    echo "[PASS] Registered A and B\n";
    exit;
}

$queue = $app->make(Factory::class)->connection('redis');
$attempts = match ($phase) {
    'first' => [$a => 'A Atlas'],
    'outage' => [$b => 'unavailable', $a => 'A Atlas'],
    'retry' => [$b => 'B Atlas'],
};
$identity = $app->storagePath('framework/tenant-worker-id');
foreach ($attempts as $id => $expected) {
    $marker = $app->storagePath("framework/$phase-$id");
    $job = CallQueuedClosure::create(static function (TenantConnections $tenants, DatabaseManager $db) use ($id, $marker): void {
        $handle = null;
        try {
            $result = $tenants->run($id, static function (TenantDatabase $scope) use ($db, &$handle): string {
                $handle = $scope->connection;
                if ($db->getDefaultConnection() !== 'central') {
                    throw new LogicException('Worker default changed.');
                }

                return $handle->table('trial_records')->where('id', 42)->value('title');
            });
        } catch (RuntimeException $error) {
            if ($error->getMessage() !== 'Tenant connection unavailable.') {
                throw $error;
            }
            $result = 'unavailable';
        }
        if ($handle?->getRawPdo() !== null || $db->getDefaultConnection() !== 'central'
            || array_keys($db->getConnections()) !== ['central'] || $db->connection('central')->transactionLevel() !== 0) {
            throw new LogicException('Worker retained tenant state.');
        }
        file_put_contents($marker, json_encode([gethostname().':'.getmypid(), $result], JSON_THROW_ON_ERROR), LOCK_EX);
    });
    $queue->pushOn('tenant', $job);
    for ($i = 0; $i < 150 && ! is_file($marker); $i++) {
        usleep(100000);
    }
    if (! is_file($marker)) {
        throw new RuntimeException("Worker failed during $phase.");
    }
    [$worker, $actual] = json_decode(file_get_contents($marker), true, flags: JSON_THROW_ON_ERROR);
    if ($phase === 'first') {
        file_put_contents($identity, $worker);
    }
    if ($actual !== $expected || $worker !== file_get_contents($identity)) {
        throw new RuntimeException("Unexpected tenant result or changed worker during $phase.");
    }
    echo "[PASS] Same worker $phase: $actual\n";
}
