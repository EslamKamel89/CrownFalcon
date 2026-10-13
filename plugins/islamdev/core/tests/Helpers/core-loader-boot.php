<?php

declare(strict_types=1);

use Illuminate\Contracts\Console\Kernel;
use Illuminate\Database\DatabaseManager;
use Illuminate\Foundation\Application;
use Illuminate\Foundation\Bootstrap\RegisterProviders;
use IslamDev\Core\CoreServiceProvider;
use Spatie\LaravelPackageTools\PackageServiceProvider;

require dirname(__DIR__, 5) . '/tests/bootstrap.php';

$mode = $argv[1] ?? '';

if (! in_array($mode, ['inspect', 'cache'], true)) {
    throw new RuntimeException('Unknown Core loader probe mode.');
}

$configCache = getenv('APP_CONFIG_CACHE');

if (! is_string($configCache) || ! str_starts_with($configCache, '/work/core-loader-')) {
    throw new RuntimeException('Core loader probes require a private testing cache path.');
}

$app = require dirname(__DIR__, 5) . '/bootstrap/app.php';

$app->beforeBootstrapping(RegisterProviders::class, function (Application $application): void {
    $guard = function (DatabaseManager $database) use ($application): void {
        $drivers = array_unique(array_column(
            $application->make('config')->get('database.connections'),
            'driver',
        ));

        foreach ($drivers as $driver) {
            $database->extend($driver, function (array $configuration, string $name): never {
                throw new RuntimeException("Core loader boot attempted database access through {$name}.");
            });
        }
    };

    $application->resolving('db', $guard);

    if ($application->resolved('db')) {
        $guard($application->make('db'));
    }
});

$kernel = $app->make(Kernel::class);
$kernel->bootstrap();

if ($mode === 'cache') {
    $exitCode = $kernel->call('config:cache', ['--no-interaction' => true]);

    if ($exitCode !== 0 || ! is_file($configCache)) {
        throw new RuntimeException('Private config:cache failed: ' . $kernel->output());
    }

    echo json_encode(['cache_created' => true], JSON_THROW_ON_ERROR) . PHP_EOL;

    exit(0);
}

$provider = $app->getProvider(CoreServiceProvider::class);

if (! $provider instanceof CoreServiceProvider) {
    throw new RuntimeException('Core was not registered during application boot.');
}

$package = (new ReflectionProperty(PackageServiceProvider::class, 'package'))->getValue($provider);
$explicitProviders = require $app->bootstrapPath('providers.php');
$configuredProviders = $app->make('config')->get('app.providers', []);
$countCore = static fn(array $providers): int => count(array_filter(
    $providers,
    static fn(string $providerClass): bool => $providerClass === CoreServiceProvider::class,
));

$resolved = $app->make(CoreServiceProvider::class, ['app' => $app]);

if (! $resolved instanceof CoreServiceProvider) {
    throw new RuntimeException('The container could not resolve a Core class.');
}

if (class_exists('Nwidart\\Modules\\LaravelModulesServiceProvider')) {
    throw new RuntimeException('The obsolete Nwidart loader is still autoloadable.');
}

echo json_encode([
    'booted' => $app->isBooted(),
    'cached' => $app->configurationIsCached(),
    'package_name' => $package->name,
    'explicit_registrations' => $countCore($explicitProviders),
    'configured_registrations' => $countCore($configuredProviders),
    'registered_instances' => count($app->getProviders(CoreServiceProvider::class)),
], JSON_THROW_ON_ERROR) . PHP_EOL;
