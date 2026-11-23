<?php

use Illuminate\Contracts\Console\Kernel;
use Illuminate\Database\Connection;
use Illuminate\Database\Events\ConnectionEstablished;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Str;
use IslamDev\Core\Tenancy\Services\TenantProvisioner;
use IslamDev\Core\Tenancy\Services\TenantProvisioningFailed;
use Ramsey\Uuid\Uuid;

$root = dirname(__DIR__, 6);
require $root.'/tests/bootstrap.php';
$app = require $root.'/bootstrap/app.php';
$app->make(Kernel::class)->bootstrap();

$server = $argv[3] ?? null;
if (! in_array(count($argv), [3, 4], true)
    || ! in_array($server, [null, 'primary', 'secondary'], true)
    || ! Str::isUuid($argv[2]) || ! app()->environment('testing')
    || DB::getDefaultConnection() !== 'central'
    || config('database.connections.central.host') !== 'postgres'
    || config('database.connections.central.database') !== 'crownfalcon_test'
    || config('database.connections.provisioning.host') !== 'postgres'
    || filled(config('database.connections.central.url'))) {
    throw new RuntimeException('Invalid isolated provisioning subprocess context.');
}

$operationNames = ['provisioning_restricted', 'provisioning_tenant', 'provisioning_admin'];
$opened = [];
Event::listen(ConnectionEstablished::class, static function (ConnectionEstablished $event) use ($operationNames, &$opened): void {
    if (in_array($event->connection->getName(), $operationNames, true)) {
        $opened[] = $event->connection;
    }
});

$status = 0;
try {
    Str::createUuidsUsing(fn () => Uuid::fromString($argv[2]));
    $result = app(TenantProvisioner::class)->provision($argv[1], $server);
    $output = [
        'tenantId' => $result->tenantId,
        'database' => $result->database,
        'created' => $result->created,
    ];
} catch (TenantProvisioningFailed $exception) {
    $status = 1;
    $output = ['phase' => $exception->phase, 'message' => $exception->getMessage(), 'warning' => $exception->cleanupWarning];
} catch (Throwable) {
    $status = 1;
    $output = ['message' => 'Provisioning subprocess failed before returning a safe result.'];
} finally {
    Str::createUuidsNormally();
}

$output['central'] = ! tenancy()->initialized && DB::getDefaultConnection() === 'central';
$output['connectionsOpened'] = array_map(fn (Connection $connection): string => $connection->getName(), $opened);
$output['connectionsClosed'] = array_intersect($operationNames, array_keys(DB::getConnections())) === []
    && array_all($opened, fn (Connection $connection): bool => $connection->getRawPdo() === null && $connection->getRawReadPdo() === null);

echo json_encode($output, JSON_THROW_ON_ERROR).PHP_EOL;
exit($status);
