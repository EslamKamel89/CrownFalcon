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
        'options' => [PDO::ATTR_TIMEOUT => 5],
    ];
    expect($result)->toBe([
        'id' => $expectedId,
        'connection' => $template,
        'administrator' => [
            'driver' => 'pgsql', 'url' => null, 'host' => $host, 'port' => $port,
            'charset' => 'utf8', 'prefix' => '', 'search_path' => 'public', 'sslmode' => 'require',
            'options' => [PDO::ATTR_TIMEOUT => 5],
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
