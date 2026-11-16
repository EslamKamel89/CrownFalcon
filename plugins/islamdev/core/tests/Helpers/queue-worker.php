<?php

use Illuminate\Contracts\Console\Kernel;
use Illuminate\Queue\Events\JobAttempted;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Redis;
use Illuminate\Support\Facades\Storage;
use Stancl\Tenancy\CacheManager;
use Stancl\Tenancy\Resolvers\DomainTenantResolver;
use Symfony\Component\Console\Input\ArrayInput;

require dirname(__DIR__).'/bootstrap.php';
$app = require dirname(__DIR__, 5).'/bootstrap/app.php';
$kernel = $app->make(Kernel::class);
$kernel->bootstrap();
$environment = $argv[6] ?? 'testing';
if (! in_array($environment, ['testing', 'local'], true)) {
    throw new RuntimeException('Invalid compatibility worker environment.');
}
$app->instance('env', $environment);
config(['app.env' => $environment]);
// Read the arguments passed when this PHP script was launched.
//
// $argv is PHP's array of command-line arguments.
// Its first element is the script's filename.
//
// Example:
// php plugins/islamdev/core/tests/Helpers/queue-worker.php tenant probe_queue step11_a1b2c3d4e5f6 6 3
//
// The variables would contain:
// $script     = plugins/islamdev/core/tests/Helpers/queue-worker.php
// $connection = tenant
// $queue      = probe_queue
// $run        = step11_a1b2c3d4e5f6
// $attempts   = 6
// $tries      = 3
//
// $attempts is the total number of job attempts this worker should process.
// $tries is the maximum number of attempts allowed for each individual job.
[$script, $connection, $queue, $run, $attempts, $tries] = $argv;
if (! in_array($connection, ['central', 'tenant'], true) || ! preg_match('/\Astep11_[a-f0-9]{12}\z/', $run)) {
    throw new RuntimeException('Invalid test worker arguments.');
}
$storage = storage_path();
$root = Storage::disk('local')->path('');
$prefix = Redis::connection('sessions')->client()->getOption(\Redis::OPT_PREFIX);
$queuePrefix = Redis::connection('queue')->client()->getOption(\Redis::OPT_PREFIX);
Event::listen(JobAttempted::class, function (JobAttempted $event) use ($run, $storage, $root, $prefix, $queuePrefix): void {
    $restored = ! tenancy()->initialized
        && tenancy()->tenant === null
        && DB::getDefaultConnection() === 'central'
        && DomainTenantResolver::$currentDomain === null
        && tenancy()->getBootstrappersUsing === null
        && ! (app('cache') instanceof CacheManager)
        && storage_path() === $storage
        && Storage::disk('local')->path('') === $root
        && Redis::connection('sessions')->client()->getOption(\Redis::OPT_PREFIX) === $prefix
        && Redis::connection('queue')->client()->getOption(\Redis::OPT_PREFIX) === $queuePrefix
        && ! Auth::guard()->hasUser()
        && app('session')->driver()->get('step11_user') === null;
    file_put_contents('/work/'.$run.'.jsonl', json_encode([
        'restored' => $restored,
        'environment' => app()->environment(),
        'pid' => getmypid(),
        'uuid' => $event->job->uuid(),
        'attempt' => $event->job->attempts(),
        'exception' => $event->exception === null ? null : $event->exception::class,
    ], JSON_THROW_ON_ERROR)."\n", FILE_APPEND | LOCK_EX);
});
$input = new ArrayInput([
    'command' => 'queue:work',
    'connection' => $connection,
    '--queue' => $queue,
    '--max-jobs' => (int) $attempts,
    '--max-time' => 30,
    '--sleep' => 1,
    '--tries' => (int) $tries,
    '--backoff' => 3,
    '--timeout' => 60,
    '--no-interaction' => true,
]);
$status = $kernel->handle($input);
$kernel->terminate($input, $status);
exit($status);
