# Step 30 — Test server configuration resolution

Approved scope: [Step 30](../../docs/features/step-2-core-foundation-and-access-management/implementation.md#step-30--test-server-configuration-resolution). Step 29 is accepted. Create only the two test files and permanent subprocess fixture below, plus their map entries. Do not change application/configuration code, dependencies, test discovery, infrastructure or tracking documents. Generating this guide does not complete Step 30.

## 1. Preparation

Work from `/Users/eslamkamel/Documents/my_projects/livewire/CrownFalcon`. Preserve existing staged Step 29 changes. Confirm installed versions:

```bash
git status --short
composer show laravel/framework
composer show pestphp/pest
composer show symfony/process
composer show laravel/pint
```

Inspected versions: Laravel 13.30.1, Pest 5.1.3 and Symfony Process 8.1.6. `.ai/rules` is absent. Current source implements the approved resolver; no application defect requiring a preceding correction was identified. Boost documentation was consulted for configuration caching and typed datasets. These tests extend the existing Core configuration-contract coverage without changing it. All test processes retain the actual guarded testing environment and database/Redis targets. Synthetic server endpoints/credentials are configuration-only and are never used for connectivity or provisioning.

Create skeletons with Artisan, then move and replace them completely below. Stop if any destination already exists:

```bash
php artisan make:test --help --no-interaction
bash <<'BASH'
set -euo pipefail
for name in TenantDatabaseServerResolverTest TenantDatabaseServerConfigurationCacheTest; do
    test ! -e "tests/Feature/$name.php"
    test ! -e "plugins/islamdev/core/tests/Feature/Tenancy/Platform/$name.php"
    php artisan make:test --pest "$name" --no-interaction
    mv "tests/Feature/$name.php" "plugins/islamdev/core/tests/Feature/Tenancy/Platform/$name.php"
done
test ! -e plugins/islamdev/core/tests/Fixtures/Tenancy/resolve-server.php
BASH
```

## 2. Replace `plugins/islamdev/core/tests/Feature/Tenancy/Platform/TenantDatabaseServerResolverTest.php` completely

```php
<?php

use Illuminate\Database\Events\QueryExecuted;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\DB;
use IslamDev\Core\Tenancy\Services\TenantDatabaseServerResolver;

beforeEach(function () {
    $primary = [
        'driver' => 'pgsql',
        'url' => null,
        'host' => 'first.example.invalid',
        'port' => '5432',
        'charset' => 'utf8',
        'search_path' => 'public',
        'sslmode' => 'require',
        'administrator' => [
            'database' => 'postgres',
            'username' => 'first_admin',
            'password' => 'first-secret-password',
        ],
    ];
    $secondary = $primary;
    $secondary['host'] = 'second.example.invalid';
    $secondary['port'] = 5544;
    $secondary['administrator']['username'] = 'second_admin';
    $secondary['administrator']['password'] = 'second-secret-password';
    config([
        'tenant_servers' => ['default' => 'primary', 'servers' => ['primary' => $primary, 'secondary' => $secondary]],
        'database.connections.central.url' => null,
        'database.connections.provisioning.url' => null,
    ]);
});

it('returns exactly the selected server with a credential-free tenant template', function (?string $id, string $expectedId, string $host, int $port, string $username, string $password) {
    $connections = DB::getConnections();
    $database = config('database');
    $registry = config('tenant_servers');
    $queries = 0;
    DB::listen(function (QueryExecuted $event) use (&$queries): void {
        $queries++;
    });

    $result = app(TenantDatabaseServerResolver::class)->resolve($id);

    $template = [
        'driver' => 'pgsql', 'url' => null, 'host' => $host, 'port' => $port,
        'charset' => 'utf8', 'prefix' => '', 'search_path' => 'public', 'sslmode' => 'require',
    ];
    expect($result)->toBe([
        'id' => $expectedId,
        'connection' => $template,
        'administrator' => [
            'driver' => 'pgsql', 'url' => null, 'host' => $host, 'port' => $port,
            'charset' => 'utf8', 'prefix' => '', 'search_path' => 'public', 'sslmode' => 'require',
            'database' => 'postgres', 'username' => $username, 'password' => $password,
        ],
    ]);
    expect($queries)->toBe(0);
    expect(DB::getConnections())->toBe($connections);
    expect(config('database'))->toBe($database);
    expect(config('tenant_servers'))->toBe($registry);
    expect(DB::getDefaultConnection())->toBe('central');
    expect(tenancy()->initialized)->toBeFalse();
})->with([
    'default' => [null, 'primary', 'first.example.invalid', 5432, 'first_admin', 'first-secret-password'],
    'explicit primary' => ['primary', 'primary', 'first.example.invalid', 5432, 'first_admin', 'first-secret-password'],
    'explicit secondary' => ['secondary', 'secondary', 'second.example.invalid', 5544, 'second_admin', 'second-secret-password'],
]);

it('never falls back for an unknown or malformed explicit server ID', function (string $id) {
    $before = config('tenant_servers');
    $connections = DB::getConnections();
    $failure = null;

    try {
        app(TenantDatabaseServerResolver::class)->resolve($id);
    } catch (InvalidArgumentException $exception) {
        $failure = $exception;
    }

    expect($failure)->toBeInstanceOf(InvalidArgumentException::class);
    expect($failure?->getMessage())->toBe('Tenant database server is not configured.');
    expect($failure?->getPrevious())->toBeNull();
    expect(config('tenant_servers'))->toBe($before);
    expect(DB::getConnections())->toBe($connections);
})->with(['unknown', '', 'Primary', '1primary', 'primary.example', ' primary', str_repeat('a', 64)]);

it('uses current loaded configuration across successful and rejected calls on one instance', function () {
    $resolver = app(TenantDatabaseServerResolver::class);
    expect($resolver->resolve()['id'])->toBe('primary');
    config(['tenant_servers.default' => 'secondary']);
    expect($resolver->resolve()['id'])->toBe('secondary');
    $configuration = config('tenant_servers');
    unset($configuration['servers']['primary']);
    config(['tenant_servers' => $configuration]);

    expect(fn () => $resolver->resolve('primary'))->toThrow(InvalidArgumentException::class, 'Tenant database server is not configured.');
    expect($resolver->resolve()['id'])->toBe('secondary');
    config(['tenant_servers.servers.secondary.host' => 'updated.example.invalid']);
    expect($resolver->resolve()['connection']['host'])->toBe('updated.example.invalid');
});

it('rejects invalid registry definitions without rewriting settings or opening connections', function (string $path, mixed $value, bool $remove) {
    $configuration = config('tenant_servers');
    if ($path === '') {
        $configuration = $value;
    } elseif ($remove) {
        Arr::forget($configuration, $path);
    } else {
        data_set($configuration, $path, $value);
    }
    config(['tenant_servers' => $configuration]);
    $connections = DB::getConnections();
    $failure = null;

    try {
        app(TenantDatabaseServerResolver::class)->resolve('primary');
    } catch (InvalidArgumentException $exception) {
        $failure = $exception;
    }

    expect($failure)->toBeInstanceOf(InvalidArgumentException::class);
    expect($failure?->getMessage())->toBe('Invalid tenant database server configuration.');
    expect($failure?->getPrevious())->toBeNull();
    expect(config('tenant_servers'))->toBe($configuration);
    expect(DB::getConnections())->toBe($connections);
    expect(DB::getDefaultConnection())->toBe('central');
    expect(tenancy()->initialized)->toBeFalse();
})->with([
    'missing root' => ['', null, false],
    'scalar root' => ['', 'invalid', false],
    'empty root' => ['', [], false],
    'missing default' => ['default', null, true],
    'unknown default' => ['default', 'missing', false],
    'nontext default' => ['default', 1, false],
    'empty default' => ['default', '', false],
    'invalid default spelling' => ['default', 'Primary', false],
    'missing servers' => ['servers', null, true],
    'empty servers' => ['servers', [], false],
    'scalar servers' => ['servers', false, false],
    'unknown root key' => ['fallback', 'secondary', false],
    'numeric server key' => ['servers.12', [], false],
    'uppercase server key' => ['servers.Invalid', [], false],
    'scalar definition' => ['servers.primary', 'invalid', false],
    'missing driver' => ['servers.primary.driver', null, true],
    'wrong driver' => ['servers.primary.driver', 'mysql', false],
    'missing URL key' => ['servers.primary.url', null, true],
    'URL override' => ['servers.primary.url', 'pgsql://synthetic-secret@other.invalid/db', false],
    'false URL' => ['servers.primary.url', false, false],
    'missing host' => ['servers.primary.host', null, true],
    'empty host' => ['servers.primary.host', '', false],
    'nontext host' => ['servers.primary.host', [], false],
    'host DSN fragment' => ['servers.primary.host', 'first;dbname=other', false],
    'host list' => ['servers.primary.host', 'first,second', false],
    'host socket' => ['servers.primary.host', '/tmp/postgres', false],
    'host whitespace' => ['servers.primary.host', ' first.example.invalid', false],
    'host empty label' => ['servers.primary.host', 'first..invalid', false],
    'host leading hyphen' => ['servers.primary.host', '-first.invalid', false],
    'host null byte' => ['servers.primary.host', "first\0invalid", false],
    'host too long' => ['servers.primary.host', str_repeat('a', 254), false],
    'missing port' => ['servers.primary.port', null, true],
    'zero port' => ['servers.primary.port', 0, false],
    'negative port' => ['servers.primary.port', -1, false],
    'large port' => ['servers.primary.port', 65536, false],
    'decimal port' => ['servers.primary.port', 5432.5, false],
    'boolean port' => ['servers.primary.port', true, false],
    'null port' => ['servers.primary.port', null, false],
    'port DSN fragment' => ['servers.primary.port', '5432;dbname=other', false],
    'empty port' => ['servers.primary.port', '', false],
    'six digit text port' => ['servers.primary.port', '005432', false],
    'wrong charset' => ['servers.primary.charset', 'latin1', false],
    'missing charset' => ['servers.primary.charset', null, true],
    'wrong schema' => ['servers.primary.search_path', 'private', false],
    'missing schema' => ['servers.primary.search_path', null, true],
    'wrong SSL mode' => ['servers.primary.sslmode', 'invalid', false],
    'missing SSL mode' => ['servers.primary.sslmode', null, true],
    'read routing' => ['servers.primary.read', ['host' => 'other.invalid'], false],
    'write routing' => ['servers.primary.write', ['host' => 'other.invalid'], false],
    'driver options' => ['servers.primary.options', [], false],
    'template credentials' => ['servers.primary.password', 'synthetic-secret', false],
    'missing administrator' => ['servers.primary.administrator', null, true],
    'scalar administrator' => ['servers.primary.administrator', 'invalid', false],
    'administrator URL' => ['servers.primary.administrator.url', 'pgsql://other.invalid/db', false],
    'missing administrator database' => ['servers.primary.administrator.database', null, true],
    'empty administrator database' => ['servers.primary.administrator.database', '', false],
    'database DSN fragment' => ['servers.primary.administrator.database', 'postgres;host=other', false],
    'database too long' => ['servers.primary.administrator.database', str_repeat('a', 64), false],
    'missing administrator username' => ['servers.primary.administrator.username', null, true],
    'blank administrator username' => ['servers.primary.administrator.username', '   ', false],
    'nontext administrator username' => ['servers.primary.administrator.username', 123, false],
    'missing administrator password' => ['servers.primary.administrator.password', null, true],
    'blank administrator password' => ['servers.primary.administrator.password', '   ', false],
    'nontext administrator password' => ['servers.primary.administrator.password', false, false],
    'password null byte' => ['servers.primary.administrator.password', "secret\0password", false],
    'invalid inactive server' => ['servers.secondary.administrator.password', '', false],
]);

it('rejects legacy URL overrides rather than resolving a different endpoint', function (string $connection, mixed $url) {
    $before = config('tenant_servers');
    config(["database.connections.{$connection}.url" => $url]);
    $failure = null;

    try {
        app(TenantDatabaseServerResolver::class)->resolve();
    } catch (InvalidArgumentException $exception) {
        $failure = $exception;
    }

    expect($failure?->getMessage())->toBe('Invalid tenant database server configuration.');
    expect($failure?->getPrevious())->toBeNull();
    expect(config('tenant_servers'))->toBe($before);
    expect(config("database.connections.{$connection}.url"))->toBe($url);
})->with(['central', 'provisioning'])->with(['pgsql://synthetic-secret@other.invalid/db', false, 0]);

it('accepts supported endpoint values and preserves meaningful credential spaces', function (string $host, mixed $port, string $sslmode) {
    config([
        'tenant_servers.servers.primary.host' => $host,
        'tenant_servers.servers.primary.port' => $port,
        'tenant_servers.servers.primary.sslmode' => $sslmode,
        'tenant_servers.servers.primary.url' => '',
        'tenant_servers.servers.primary.administrator.password' => '  meaningful password  ',
        'database.connections.central.url' => '',
        'database.connections.provisioning.url' => '',
    ]);

    $result = app(TenantDatabaseServerResolver::class)->resolve();

    expect($result['connection']['host'])->toBe($host);
    expect($result['connection']['port'])->toBe((int) $port);
    expect($result['connection']['sslmode'])->toBe($sslmode);
    expect($result['connection']['url'])->toBeNull();
    expect($result['administrator']['password'])->toBe('  meaningful password  ');
})->with([
    ['localhost', 1, 'disable'],
    ['127.0.0.1', '5432', 'allow'],
    ['::1', 65535, 'prefer'],
    ['2001:db8::1', '5544', 'require'],
    ['database.example.invalid', 5432, 'verify-ca'],
    ['postgres-secondary', '05432', 'verify-full'],
]);

it('redacts configuration secrets from errors and argument-bearing traces', function (string $target) {
    $originalIni = ini_get('zend.exception_ignore_args');
    $failure = null;
    config([
        'tenant_servers.servers.primary.administrator.username' => 'step30-private-admin',
        'tenant_servers.servers.primary.administrator.password' => 'step30-private-password',
    ]);
    try {
        ini_set('zend.exception_ignore_args', '0');
        expect(ini_get('zend.exception_ignore_args'))->toBe('0');
        if ($target === 'password') {
            config(['tenant_servers.servers.primary.administrator.password' => "step30-private-password\0"]);
        } elseif ($target === 'definition') {
            config(['tenant_servers.servers.primary.host' => 'bad;host=step30-private-host']);
        } elseif ($target === 'keys') {
            config(['tenant_servers.servers.primary.options' => ['password' => 'step30-private-password']]);
        }
        try {
            app(TenantDatabaseServerResolver::class)->resolve($target === 'request' ? 'step30-private-request' : null);
        } catch (InvalidArgumentException $exception) {
            $failure = $exception;
        }
        expect($failure)->toBeInstanceOf(InvalidArgumentException::class);
        expect($failure?->getPrevious())->toBeNull();
        $trace = json_encode($failure?->getTrace(), JSON_PARTIAL_OUTPUT_ON_ERROR);
        expect($failure?->getMessage())->not->toContain('step30-private');
        expect($trace)->not->toContain('step30-private');
    } finally {
        ini_set('zend.exception_ignore_args', $originalIni === false ? '1' : $originalIni);
    }
})->with(['password', 'definition', 'keys', 'request']);
```

## 3. Create `plugins/islamdev/core/tests/Fixtures/Tenancy/resolve-server.php`

This permanent fixture runs only in the guarded testing workspace. It never returns a connection array or credential value. The `build` mode invokes Laravel's actual config-cache command with an owned custom path; all reads use fresh booted application processes.

```php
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
```

## 4. Replace `plugins/islamdev/core/tests/Feature/Tenancy/Platform/TenantDatabaseServerConfigurationCacheTest.php` completely

```php
<?php

use Illuminate\Support\Facades\DB;
use Symfony\Component\Process\Process;

it('keeps cached server settings across environment changes and rejects invalid resolution without fallback', function () {
    require base_path('tests/bootstrap.php');
    $workspace = '/work/step30-'.bin2hex(random_bytes(8));
    expect(mkdir($workspace, 0700))->toBeTrue();
    $cache = $workspace.'/config.php';
    $environment = [
        'APP_CONFIG_CACHE' => $cache,
        'TENANT_DB_DEFAULT_SERVER' => 'primary',
        'TENANT_DB_PRIMARY_ADMIN_DATABASE' => 'postgres',
        'TENANT_DB_PRIMARY_ADMIN_USERNAME' => 'step30-cached-admin',
        'TENANT_DB_PRIMARY_ADMIN_PASSWORD' => 'step30-cached-password',
    ];
    $changed = [
        'TENANT_DB_DEFAULT_SERVER' => 'removed-default',
        'TENANT_DB_PRIMARY_ADMIN_USERNAME' => 'step30-runtime-admin',
        'TENANT_DB_PRIMARY_ADMIN_PASSWORD' => 'step30-runtime-password',
    ];
    $database = config('database');
    $registry = config('tenant_servers');
    $connections = DB::getConnections();
    $run = static function (string $mode, array $overrides = []) use ($environment): array {
        $child = new Process([
            PHP_BINARY,
            base_path('plugins/islamdev/core/tests/Fixtures/Tenancy/resolve-server.php'),
            $mode,
        ], base_path(), array_replace($environment, $overrides));
        $child->setTimeout(60);
        try {
            expect($child->run())->toBe(0, $child->getOutput().$child->getErrorOutput());
            return json_decode(trim($child->getOutput()), true, 512, JSON_THROW_ON_ERROR);
        } finally {
            if ($child->isRunning()) {
                $child->stop(2);
            }
        }
    };

    try {
        $expected = [
            'cached' => false,
            'id' => 'primary',
            'host' => 'postgres',
            'port' => 5432,
            'tenantCredentialKeysAbsent' => true,
            'cachedCredentials' => true,
            'runtimeCredentials' => false,
            'legacyCredentials' => false,
            'unchanged' => true,
        ];
        expect($run('resolve'))->toBe($expected);
        expect($run('build'))->toBe(['built' => true]);
        expect(is_file($cache))->toBeTrue();
        expect(is_file(base_path('bootstrap/cache/config.php')))->toBeFalse();

        $expected['cached'] = true;
        expect($run('resolve', $changed))->toBe($expected);
        expect($run('unknown', $changed))->toBe([
            'cached' => true,
            'error' => 'Tenant database server is not configured.',
            'previous' => false,
            'unchanged' => true,
        ]);
        expect($run('invalid', $changed))->toBe([
            'cached' => true,
            'error' => 'Invalid tenant database server configuration.',
            'previous' => false,
            'unchanged' => true,
        ]);

        expect(unlink($cache))->toBeTrue();
        expect($run('resolve', $changed))->toBe([
            'cached' => false,
            'error' => 'Invalid tenant database server configuration.',
            'previous' => false,
            'unchanged' => true,
        ]);
        $expected['cached'] = false;
        $expected['cachedCredentials'] = false;
        $expected['runtimeCredentials'] = true;
        expect($run('resolve', array_replace($changed, ['TENANT_DB_DEFAULT_SERVER' => 'primary'])))->toBe($expected);
        expect($run('resolve', ['TENANT_DB_PRIMARY_ADMIN_PASSWORD' => '']))->toBe([
            'cached' => false,
            'error' => 'Invalid tenant database server configuration.',
            'previous' => false,
            'unchanged' => true,
        ]);
        $expected['runtimeCredentials'] = false;
        $expected['legacyCredentials'] = true;
        expect($run('resolve', [
            'TENANT_DB_PRIMARY_ADMIN_USERNAME' => false,
            'TENANT_DB_PRIMARY_ADMIN_PASSWORD' => false,
        ]))->toBe($expected);
        expect(config('database'))->toBe($database);
        expect(config('tenant_servers'))->toBe($registry);
        expect(DB::getConnections())->toBe($connections);
        expect(is_file(base_path('bootstrap/cache/config.php')))->toBeFalse();
    } finally {
        if (is_file($cache)) {
            expect(unlink($cache))->toBeTrue();
        }
        expect(rmdir($workspace))->toBeTrue();
    }
    expect(is_dir($workspace))->toBeFalse();
});
```

The fixture does not bypass `tests/bootstrap.php`. Its custom cache path is confined to one owned private directory under `/work`; the ordinary `bootstrap/cache/config.php` stays absent. Each child checks the actual loaded central/admin test targets after boot, including cached mode. Only optional resolver settings change between child environments; actual APP_ENV, database, Redis and workspace guards remain testing. The cache contains configuration secrets even though credentials here are synthetic: no test prints/reads its source into output, and cleanup removes it on every exit path. No temporary `playground.php` is needed.

The final two uncached child calls distinguish an explicitly empty administrator password override (invalid) from an unset override (legacy `POSTGRES_PASSWORD` compatibility input). Symfony Process environment values of `false` remove only the optional override variables in those children. No real secret values are printed, and the parent's environment/configuration remains unchanged.

## 5. Maintain `CODEBASE_MAP.json`

After applying all three files, run the update below. None of them introduces a named class/function declaration; concise file responsibilities suffice. Preserve unaffected entries and do not record passing results or implementation status in the map.

```bash
python3 <<'PYTHON'
import json
from pathlib import Path, PurePosixPath


def unique_object(items):
    result = {}
    for key, value in items:
        if key in result:
            raise ValueError(f'Duplicate map key: {key}')
        result[key] = value
    return result


path = Path('CODEBASE_MAP.json')
metadata = json.loads(path.read_text(), object_pairs_hook=unique_object)
updates = {
    'plugins/islamdev/core/tests/Feature/Tenancy/Platform/TenantDatabaseServerResolverTest.php': {
        'summary': 'Tests explicit/default server resolution, strict registry and endpoint validation, credential separation, no fallback or side effects, current configuration reads and safe errors/traces.'
    },
    'plugins/islamdev/core/tests/Feature/Tenancy/Platform/TenantDatabaseServerConfigurationCacheTest.php': {
        'summary': 'Uses fresh guarded processes and an owned cache to verify cached server settings, runtime environment precedence, no fallback, empty versus unset administrator overrides and cleanup.'
    },
    'plugins/islamdev/core/tests/Fixtures/Tenancy/resolve-server.php': {
        'summary': 'Guarded subprocess fixture building an owned custom config cache or resolving servers and returning only safe result/error booleans without credentials.'
    },
}
for file, entry in updates.items():
    metadata[file] = {**metadata.get(file, {}), **entry}
for file, entry in metadata.items():
    relative = PurePosixPath(file)
    if (relative.is_absolute() or '..' in relative.parts or chr(92) in file
            or str(relative) != file or not isinstance(entry, dict) or not Path(file).is_file()):
        raise ValueError(f'Invalid map entry: {file}')
path.write_text(json.dumps(metadata, ensure_ascii=False, indent=2) + chr(10))
print('Three test/fixture entries updated; map validated.')
PYTHON
```

## 6. Format and inspect

Protect the frozen historical queue fixtures while formatting:

```bash
bash <<'BASH'
set -euo pipefail
step30_format_backup="$(mktemp -d /tmp/crownfalcon-step30-format.XXXXXX)"
fixture_dir=plugins/islamdev/core/tests/Fixtures/Queues/BeforeCore
cp -p "$fixture_dir/LocalQueueProbe.php" "$step30_format_backup/LocalQueueProbe.php"
cp -p "$fixture_dir/QueueProbeJob.php" "$step30_format_backup/QueueProbeJob.php"
restore_fixtures() {
    result=$?
    trap - EXIT
    cp -p "$step30_format_backup/LocalQueueProbe.php" "$fixture_dir/LocalQueueProbe.php"
    cp -p "$step30_format_backup/QueueProbeJob.php" "$fixture_dir/QueueProbeJob.php"
    rm -- "$step30_format_backup/LocalQueueProbe.php" "$step30_format_backup/QueueProbeJob.php"
    rmdir "$step30_format_backup"
    exit "$result"
}
trap restore_fixtures EXIT
vendor/bin/pint --dirty --format agent
BASH

php -l plugins/islamdev/core/tests/Feature/Tenancy/Platform/TenantDatabaseServerResolverTest.php
php -l plugins/islamdev/core/tests/Feature/Tenancy/Platform/TenantDatabaseServerConfigurationCacheTest.php
php -l plugins/islamdev/core/tests/Fixtures/Tenancy/resolve-server.php
shasum -a 256 plugins/islamdev/core/tests/Fixtures/Queues/BeforeCore/LocalQueueProbe.php plugins/islamdev/core/tests/Fixtures/Queues/BeforeCore/QueueProbeJob.php
git diff --check
```

Expected fixture hashes, respectively: `a51f9d47431bf32007557d7e5e21919845714f3bb3a450dc431ccee5c611173f` and `fd189756199b60f8f7859e982935ee09a8f822da96c0f33635a8df8a53b7a7e7`. Diagnose any mismatch without resetting user changes. Expect all three PHP files to pass syntax checks and no whitespace errors. Review any unrelated Pint changes separately.

## 7. Run isolated serial verification

Save all test/map files before starting a fresh disposable Compose project. Do not reuse older copied-source volumes. All child processes inherit actual APP_ENV=testing, the expected database/Redis targets and marker; synthetic settings are only the resolver's optional configuration. Run from the repository root:

```bash
bash <<'BASH'
set -euo pipefail
npm ci
npm run build
step30_project="crownfalcon-step30-$(date +%s)-$$"
compose() {
    docker compose -p "${step30_project:?}" -f docker-compose.testing.yaml "$@"
}
cleanup() {
    result=$?
    trap - EXIT
    if [[ $result -eq 0 ]]; then
        compose down --volumes --remove-orphans
    else
        compose down --remove-orphans || true
        printf 'Retained test project %s. Diagnose before removing its volumes:\n' "$step30_project" >&2
        printf 'docker compose -p %s -f docker-compose.testing.yaml down --volumes --remove-orphans\n' "$step30_project" >&2
    fi
    exit "$result"
}
trap cleanup EXIT
printf 'Disposable test project %s\n' "$step30_project"
compose config --quiet
compose up --build -d --wait --wait-timeout 240 app nginx worker-central worker-tenant

compose run --rm tests vendor/bin/pest --compact --fail-on-skipped \
    plugins/islamdev/core/tests/Feature/Tenancy/Platform/TenantDatabaseServerResolverTest.php
compose run --rm tests vendor/bin/pest --compact --fail-on-skipped \
    plugins/islamdev/core/tests/Feature/Tenancy/Platform/TenantDatabaseServerConfigurationCacheTest.php
compose run --rm tests vendor/bin/pest --compact --fail-on-skipped \
    plugins/islamdev/core/tests/Feature/Tenancy/Platform/ConfigurationContractTest.php \
    plugins/islamdev/core/tests/Feature/Tenancy/Platform/TenantDatabaseServerResolverTest.php \
    plugins/islamdev/core/tests/Feature/Tenancy/Platform/TenantDatabaseServerConfigurationCacheTest.php \
    plugins/islamdev/core/tests/Feature/Tenancy/Provisioning \
    plugins/islamdev/core/tests/Feature/Tenancy/TenantMigrationScopeTest.php \
    plugins/islamdev/core/tests/Feature/Tenancy/CentralMigrationCompatibilityTest.php \
    plugins/islamdev/core/tests/Feature/Tenancy/Queues/QueueOwnershipTest.php
BASH
```

Expect both focused files and the combined configuration/provisioning/migration/queue regressions to pass with zero skips. Record actual test/assertion totals. Resolver tests require exact result shape, strict invalid-definition errors, no changes to loaded settings/context/connections, no SQL through Laravel, and safe messages/argument-bearing traces. The cache test requires successful uncached and cached fresh-process reads, cache precedence over changed environment, safe errors for unknown IDs and invalid cached configuration, changed behavior after removing the cache, and empty-versus-unset credential overrides. Each child must emit valid JSON without boot-output contamination. Do not weaken these assertions to accept partial output.

The parent application and existing safety bootstrap remain uncached. Configuration caching is confined to each test's uniquely owned `/work/step30-.../config.php`, removed in finally along with its private directory. The parent process never adopts the child's cached configuration or changes its own environment. Subprocesses have bounded timeouts and are stopped on exceptional exit. The error-trace test restores its PHP INI setting in finally. No actual tenant or second-server resources are created by the new tests; inherited setup and existing combined regressions still use isolated testing infrastructure.

These tests prove configuration behavior, not two-server connectivity or tenant placement. Persisted assignments, runtime/provisioning integration and two-server infrastructure remain later steps. If a test identifies a real Step 29 defect, preserve the failure evidence for review rather than weakening assertions, adding skips or changing application code silently in this testing step.

After focused checks pass, run the existing complete serial suite/infrastructure verification:

```bash
bash tests/Support/check-infrastructure.sh --skip-build
git diff --check
git status --short
```

The script owns another disposable project and includes `php artisan test --compact --fail-on-skipped`. Do not append `--no-interaction` to the test command; prior runs forwarded it to Pest. Expect all infrastructure and full-suite checks to pass without skips. Record actual totals; no passing runtime result is claimed by this guide.

On failure, keep the failing output and the printed project name. The focused-run trap stops services and retains only its volumes for diagnosis; the infrastructure script supplies its own cleanup instructions. Remove only the explicitly named disposable project's volumes after diagnosis. Do not run tenant checks or drop resources in the development project. If source changes are needed, rerun in a fresh disposable project so copied source is current. Rerun any changed test's focused file before the combined/full regression checks.

## 8. Review handoff

Provide both new test files and the permanent fixture in full, the map diff and `git status --short`; ordinary `git diff` omits untracked additions. Include focused/combined and full serial infrastructure output, actual totals/skips, syntax/formatter/whitespace and frozen-fixture hashes, plus cleanup confirmation for project volumes and the owned `/work/step30-...` cache directory. Mention deviations or any retained diagnostic project. Do not share cached PHP, configuration dumps or passwords. Confirm no temporary root skeleton, playground change or child process remains.

Stop for review. Do not update progress pointers or mark Steps 29–30 complete until the actual test diff and required results are accepted. Step 31 remains unstarted until the pair is accepted and the next guide is requested.
