<?php

use Illuminate\Contracts\Console\Kernel;
use Illuminate\Queue\Events\JobAttempted;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use IslamDev\Core\Localization\Services\LocaleConfiguration;
use IslamDev\Core\Localization\Services\LocaleContext;
use Symfony\Component\Console\Input\ArrayInput;

require dirname(__DIR__).'/bootstrap.php';

[$script, $run, $connectionSequence, $thirdMode] = $argv;
$connections = explode(',', $connectionSequence);
if (
    preg_match('/\Alocale12_[a-f0-9]{12}\z/', $run) !== 1
    || count($connections) > 10
    || array_diff($connections, ['central', 'tenant']) !== []
    || ! in_array($thirdMode, ['enabled', 'disabled'], true)
) {
    throw new RuntimeException('Invalid locale worker arguments.');
}

$app = require dirname(__DIR__, 5).'/bootstrap/app.php';
$kernel = $app->make(Kernel::class);
$kernel->bootstrap();
$locales = $app->make(LocaleContext::class);
$baseline = $locales->defaultLocale();
$registry = config('app.supported_locales');
if ($thirdMode === 'enabled') {
    $registry['pt_BR'] = ['label' => 'Portuguese (Brazil)', 'native' => 'Português (Brasil)', 'rtl' => false];
} else {
    unset($registry['pt_BR']);
}
config(['app.supported_locales' => $registry]);
LocaleConfiguration::validate($registry, $baseline, config('app.fallback_locale'));
app('translator')->addPath(base_path('plugins/islamdev/core/tests/Fixtures/Localization/lang'));

Event::listen(JobAttempted::class, function (JobAttempted $event) use ($run, $baseline): void {
    $written = file_put_contents('/work/'.$run.'.jsonl', json_encode([
        'type' => 'attempt',
        'pid' => getmypid(),
        'locale' => app()->getLocale(),
        'config' => config('app.locale'),
        'translator' => app('translator')->getLocale(),
        'central' => ! tenancy()->initialized && DB::getDefaultConnection() === 'central',
        'database_restored' => tenancy()->tenant === null
            && tenancy()->getBootstrappersUsing === null
            && config('database.connections.tenant') === null
            && array_intersect(['tenant', 'tenant::read', 'tenant::write'], array_keys(DB::getConnections())) === [],
        'connection' => $event->connectionName,
        'uuid' => $event->job->uuid(),
        'baseline' => $baseline,
        'message' => __('core::messages.welcome', ['application' => 'CrownFalcon']),
        'exception' => $event->exception === null ? null : $event->exception->getMessage(),
    ], JSON_THROW_ON_ERROR)."\n", FILE_APPEND | LOCK_EX);

    if ($written === false) {
        throw new RuntimeException('Could not record locale attempt teardown.');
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
