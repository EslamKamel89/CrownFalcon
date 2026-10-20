<?php

declare(strict_types=1);

use Illuminate\Contracts\Console\Kernel;
use Illuminate\Database\DatabaseManager;
use Illuminate\Foundation\Application;
use Illuminate\Foundation\Bootstrap\RegisterProviders;

require dirname(__DIR__) . '/bootstrap.php';

$mode = $argv[1] ?? '';
$cachePath = getenv('APP_CONFIG_CACHE');

if (
    ! in_array($mode, ['inspect', 'cache', 'invalidate-cache'], true)
    || ! is_string($cachePath)
    || preg_match('#\A/work/core-localization-[a-f0-9]{24}/config\.php\z#', $cachePath) !== 1
    || ! is_dir(dirname($cachePath))
) {
    throw new RuntimeException('Invalid localization probe mode or private cache path.');
}

if ($mode === 'invalidate-cache') {
    if (! is_file($cachePath)) {
        throw new RuntimeException('Expected private cached configuration.');
    }

    $configuration = require $cachePath;
    $configuration['app']['supported_locales']['ar']['rtl'] = 'rtl';

    if (file_put_contents($cachePath, '<?php return ' . var_export($configuration, true) . ';', LOCK_EX) === false) {
        throw new RuntimeException('Could not write invalid private cache fixture.');
    }

    echo json_encode(['invalid_cache_created' => true], JSON_THROW_ON_ERROR) . PHP_EOL;
    exit(0);
}

$app = require dirname(__DIR__, 5) . '/bootstrap/app.php';

$app->beforeBootstrapping(RegisterProviders::class, function (Application $application): void {
    $guard = function (DatabaseManager $database) use ($application): void {
        $drivers = array_unique(array_column($application->make('config')->get('database.connections'), 'driver'));

        foreach ($drivers as $driver) {
            $database->extend($driver, function (array $configuration, string $name): never {
                throw new RuntimeException("Localization boot attempted database access through {$name}.");
            });
        }
    };

    $application->resolving('db', $guard);

    if ($application->resolved('db')) {
        $guard($application->make('db'));
    }
});

try {
    $kernel = $app->make(Kernel::class);
    $kernel->bootstrap();
} catch (\Throwable $exception) {
    fwrite(STDERR, $exception::class . ': ' . $exception->getMessage() . PHP_EOL);

    exit(1);
}
if ($mode === 'cache') {
    if ($kernel->call('config:cache', ['--no-interaction' => true]) !== 0 || ! is_file($cachePath)) {
        throw new RuntimeException('Private localization configuration cache failed: ' . $kernel->output());
    }

    echo json_encode(['cache_created' => true], JSON_THROW_ON_ERROR) . PHP_EOL;
    exit(0);
}

$config = $app->make('config');
$translator = $app->make('translator');

echo json_encode([
    'cached' => $app->configurationIsCached(),
    'locale' => $app->getLocale(),
    'fallback' => $translator->getFallback(),
    'locales' => array_keys($config->get('app.supported_locales')),
    'arabic_rtl' => $config->get('app.supported_locales.ar.rtl'),
    'saved' => $translator->get('core::messages.saved'),
], JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE) . PHP_EOL;
