<?php

use Illuminate\Contracts\Console\Kernel;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use IslamDev\Core\Tenancy\Services\TenantDatabaseServerResolver;

$root = dirname(__DIR__, 6);
require $root.'/tests/bootstrap.php';
$cache = getenv('APP_CONFIG_CACHE');
$mode = $argv[1] ?? '';
if (! is_string($cache) || preg_match('/\A\/work\/step30-[a-f0-9]{16}\/config\.php\z/', $cache) !== 1
    || ! in_array($mode, ['build', 'resolve', 'unknown', 'invalid'], true)
    || is_link(dirname($cache)) || realpath(dirname($cache)) !== dirname($cache)) {
    throw new RuntimeException('Invalid isolated configuration fixture context.');
}
$app = require $root.'/bootstrap/app.php';
$app->make(Kernel::class)->bootstrap();
if (! app()->environment('testing') || DB::getDefaultConnection() !== 'central'
    || config('database.connections.central.host') !== 'postgres'
    || config('database.connections.central.database') !== 'crownfalcon_test'
    || config('database.connections.provisioning.host') !== 'postgres'
    || filled(config('database.connections.central.url'))
    || $app->getCachedConfigPath() !== $cache) {
    throw new RuntimeException('Unsafe loaded configuration in fixture.');
}

$status = 0;
try {
    if ($mode === 'build') {
        if ($app->configurationIsCached() || file_exists($cache)) {
            throw new RuntimeException('Refusing to replace an existing fixture cache.');
        }
        $status = Artisan::call('config:cache', ['--no-interaction' => true]);
        $output = ['built' => $status === 0 && is_file($cache)];
    } else {
        $connections = DB::getConnections();
        $database = config('database');
        if ($mode === 'invalid') {
            config(['tenant_servers.servers.primary.url' => 'pgsql://step30-private@other.invalid/db']);
        }
        try {
            $result = app(TenantDatabaseServerResolver::class)->resolve($mode === 'unknown' ? 'missing' : null);
            $output = [
                'cached' => $app->configurationIsCached(),
                'id' => $result['id'],
                'host' => $result['connection']['host'],
                'port' => $result['connection']['port'],
                'tenantCredentialKeysAbsent' => array_intersect(
                    ['database', 'username', 'password'], array_keys($result['connection']),
                ) === [],
                'cachedCredentials' => $result['administrator']['username'] === 'step30-cached-admin'
                    && $result['administrator']['password'] === 'step30-cached-password',
                'runtimeCredentials' => $result['administrator']['username'] === 'step30-runtime-admin'
                    && $result['administrator']['password'] === 'step30-runtime-password',
                'legacyCredentials' => $result['administrator']['username'] === config('database.connections.provisioning.username')
                    && $result['administrator']['password'] === config('database.connections.provisioning.password'),
            ];
        } catch (InvalidArgumentException $exception) {
            $message = $exception->getMessage();
            if (! in_array($message, [
                'Invalid tenant database server configuration.',
                'Tenant database server is not configured.',
            ], true)) {
                throw new RuntimeException('Unexpected error text in configuration fixture.');
            }
            $output = ['cached' => $app->configurationIsCached(), 'error' => $message, 'previous' => $exception->getPrevious() !== null];
        }
        $output['unchanged'] = DB::getConnections() === $connections && config('database') === $database
            && DB::getDefaultConnection() === 'central' && ! tenancy()->initialized;
    }
} catch (Throwable) {
    $status = 1;
    $output = ['error' => 'Configuration subprocess failed; no sensitive output was emitted.'];
}

echo json_encode($output, JSON_THROW_ON_ERROR).PHP_EOL;
exit($status);
