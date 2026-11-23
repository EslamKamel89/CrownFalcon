<?php

use Illuminate\Contracts\Console\Kernel;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use IslamDev\Core\Tenancy\Services\TenantProvisioner;
use IslamDev\Core\Tenancy\Services\TenantProvisioningFailed;
use Ramsey\Uuid\Uuid;

$root = dirname(__DIR__, 6);
require $root.'/tests/bootstrap.php';
$app = require $root.'/bootstrap/app.php';
$app->make(Kernel::class)->bootstrap();

if (count($argv) !== 3 || ! Str::isUuid($argv[2]) || ! app()->environment('testing')
    || DB::getDefaultConnection() !== 'central'
    || config('database.connections.central.host') !== 'postgres'
    || config('database.connections.central.database') !== 'crownfalcon_test'
    || config('database.connections.provisioning.host') !== 'postgres'
    || filled(config('database.connections.central.url'))) {
    throw new RuntimeException('Invalid isolated provisioning subprocess context.');
}

$status = 0;
try {
    Str::createUuidsUsing(fn () => Uuid::fromString($argv[2]));
    $result = app(TenantProvisioner::class)->provision($argv[1]);
    $output = [
        'tenantId' => $result->tenantId,
        'database' => $result->database,
        'created' => $result->created,
        'central' => ! tenancy()->initialized && DB::getDefaultConnection() === 'central',
        'connectionsClosed' => array_intersect(
            ['provisioning_restricted', 'provisioning_tenant', 'provisioning_admin'], array_keys(DB::getConnections()),
        ) === [],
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

echo json_encode($output, JSON_THROW_ON_ERROR).PHP_EOL;
exit($status);
