<?php

declare(strict_types=1);

use Illuminate\Contracts\Console\Kernel;
use Illuminate\Queue\Events\JobAttempted;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use IslamDev\Core\Security\Permissions\ScopedPermissionRegistrar;
use Symfony\Component\Console\Input\ArrayInput;

require dirname(__DIR__).'/bootstrap.php';

$run = $argv[1] ?? '';
$connections = explode(',', $argv[2] ?? '');

if (
    preg_match('/\Apermission56_[a-f0-9]{12}\z/', $run) !== 1
    || count($connections) > 10
    || array_diff($connections, ['central', 'tenant']) !== []
) {
    throw new RuntimeException('Invalid permission worker arguments.');
}

$app = require dirname(__DIR__, 5).'/bootstrap/app.php';
$kernel = $app->make(Kernel::class);
$kernel->bootstrap();

config(['permission.cache.store' => 'redis', 'permission.cache.key' => $run]);
$registrar = $app->make(ScopedPermissionRegistrar::class);
$registrar->initializeCache();

Event::listen(JobAttempted::class, static function (JobAttempted $event) use ($run, $registrar): void {
    $written = file_put_contents('/work/'.$run.'.jsonl', json_encode([
        'type' => 'attempt',
        'pid' => getmypid(),
        'connection' => $event->connectionName,
        'central' => ! tenancy()->initialized && tenancy()->tenant === null && DB::getDefaultConnection() === 'central',
        'key' => $registrar->cacheKey,
        'exception' => $event->exception?->getMessage(),
    ], JSON_THROW_ON_ERROR)."\n", FILE_APPEND | LOCK_EX);

    if ($written === false) {
        throw new RuntimeException('Could not record the permission worker teardown.');
    }
});

foreach ($connections as $connection) {
    $input = new ArrayInput([
        'command' => 'queue:work',
        'connection' => $connection,
        '--queue' => $run,
        '--once' => true,
        '--sleep' => 0,
        '--tries' => 1,
        '--no-interaction' => true,
    ]);

    $status = $kernel->handle($input);
    $kernel->terminate($input, $status);

    if ($status !== 0) {
        exit($status);
    }
}
