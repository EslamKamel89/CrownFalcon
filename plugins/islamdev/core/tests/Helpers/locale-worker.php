<?php

use Illuminate\Contracts\Console\Kernel;
use Illuminate\Queue\Events\JobAttempted;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use IslamDev\Core\Localization\Services\LocaleConfiguration;
use IslamDev\Core\Localization\Services\LocaleContext;
use Symfony\Component\Console\Input\ArrayInput;

require dirname(__DIR__) . '/bootstrap.php';

[$script, $run, $count, $thirdMode] = $argv;
if (
    preg_match('/\Alocale12_[a-f0-9]{12}\z/', $run) !== 1
    || ! ctype_digit($count) || (int) $count < 1 || (int) $count > 10
    || ! in_array($thirdMode, ['enabled', 'disabled'], true)
) {
    throw new RuntimeException('Invalid locale worker arguments.');
}

$app = require dirname(__DIR__, 5) . '/bootstrap/app.php';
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
    $written = file_put_contents('/work/' . $run . '.jsonl', json_encode([
        'type' => 'attempt',
        'pid' => getmypid(),
        'locale' => app()->getLocale(),
        'config' => config('app.locale'),
        'translator' => app('translator')->getLocale(),
        'central' => ! tenancy()->initialized && DB::getDefaultConnection() === 'central',
        'baseline' => $baseline,
        'message' => __('core::messages.welcome', ['application' => 'CrownFalcon']),
        'exception' => $event->exception === null ? null : $event->exception->getMessage(),
    ], JSON_THROW_ON_ERROR) . "\n", FILE_APPEND | LOCK_EX);

    if ($written === false) {
        throw new RuntimeException('Could not record locale attempt teardown.');
    }
});

$input = new ArrayInput([
    'command' => 'queue:work',
    'connection' => 'central',
    '--queue' => $run,
    '--max-jobs' => (int) $count,
    '--max-time' => 30,
    '--sleep' => 1,
    '--tries' => 1,
    '--timeout' => 20,
    '--no-interaction' => true,
]);
$status = $kernel->handle($input);
$kernel->terminate($input, $status);
exit($status);
