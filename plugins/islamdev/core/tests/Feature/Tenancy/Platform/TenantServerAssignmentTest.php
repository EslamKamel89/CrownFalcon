<?php

use Illuminate\Database\Events\QueryExecuted;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;
use IslamDev\Core\Tenancy\Models\Tenant;
use IslamDev\Core\Tenancy\Services\TenantProvisioner;
use IslamDev\Core\Tenancy\Services\TenantProvisioningFailed;
use IslamDev\Core\Tenancy\Services\TenantServerAssignment;
use IslamDev\Core\Tests\Helpers\ProvisioningProbe as Probe;

/** Check public error fields without exposing a connection/configuration array. */
function assignment32Failure(callable $operation, string $class, string $message): void
{
    $failure = null;
    try {
        $operation();
    } catch (Throwable $exception) {
        $failure = $exception;
    }

    expect($failure)->toBeInstanceOf($class);
    expect($failure->getMessage())->toBe($message);
    expect($failure->getPrevious())->toBeNull();
}

beforeEach(function () {
    $this->assignment32Configuration = [
        'tenant_servers' => config('tenant_servers'),
        'tenancy.database.central_connection' => config('tenancy.database.central_connection'),
        'tenancy.database.template_tenant_connection' => config('tenancy.database.template_tenant_connection'),
        'database.connections.central' => config('database.connections.central'),
        'database.connections.provisioning' => config('database.connections.provisioning'),
    ];
    config(['tenant_servers.servers.secondary' => config('tenant_servers.servers.primary')]);
});

afterEach(function () {
    config($this->assignment32Configuration);
});

it('resolves explicit assignments without mutation, SQL or default substitution', function () {
    config(['tenant_servers.default' => 'secondary']);
    $configuration = hash('sha256', serialize([config('tenant_servers'), config('tenancy.database'), config('database.connections.central'), config('database.connections.provisioning')]));
    $connections = DB::getConnections();
    $queries = 0;
    DB::listen(function (QueryExecuted $event) use (&$queries): void {
        $queries++;
    });
    $assignments = app(TenantServerAssignment::class);

    expect($assignments->validate('primary'))->toBe('primary');
    expect($assignments->validate('secondary'))->toBe('secondary');
    expect($assignments->currentServerId())->toBe('primary');

    expect($queries)->toBe(0);
    expect(hash('sha256', serialize([config('tenant_servers'), config('tenancy.database'), config('database.connections.central'), config('database.connections.provisioning')])))->toBe($configuration);
    expect(DB::getConnections())->toBe($connections);
    expect(DB::getDefaultConnection())->toBe('central');
    expect(tenancy()->initialized)->toBeFalse();
});

it('requires a nonempty string assignment before consulting a default', function (mixed $value) {
    assignment32Failure(
        fn () => app(TenantServerAssignment::class)->validate($value),
        LogicException::class,
        'Tenant database server assignment is required.',
    );
})->with([
    'null' => [null], 'empty' => [''], 'integer' => [123],
    'false' => [false], 'array' => [['primary']],
]);

it('refuses malformed and unknown explicit assignments', function (string $value) {
    assignment32Failure(
        fn () => app(TenantServerAssignment::class)->validate($value),
        InvalidArgumentException::class,
        'Tenant database server is not configured.',
    );
})->with([
    'unknown' => ['retired'], 'uppercase' => ['Primary'], 'whitespace' => [' primary'],
    'numeric prefix' => ['1primary'], 'too long' => [str_repeat('a', 64)],
]);

it('requires an explicit configured assignment for runtime configuration', function (mixed $id, string $class, string $message) {
    config(['tenant_servers.default' => 'secondary']);
    $tenant = new Tenant;
    $tenant->server_id = $id;

    assignment32Failure(fn () => $tenant->database(), $class, $message);

    expect(config('database.connections.tenant'))->toBeNull();
    expect(DB::getDefaultConnection())->toBe('central');
})->with([
    'missing' => [null, LogicException::class, 'Tenant database server assignment is required.'],
    'unknown' => ['retired', InvalidArgumentException::class, 'Tenant database server is not configured.'],
]);

it('rejects legacy destinations that cannot honor the historical assignment', function (string $key, mixed $value) {
    config([$key => $value]);

    assignment32Failure(
        fn () => app(TenantServerAssignment::class)->currentServerId(),
        LogicException::class,
        'Tenant database server does not match the current connections.',
    );
})->with([
    'central name' => ['tenancy.database.central_connection', 'other'],
    'custom template' => ['tenancy.database.template_tenant_connection', 'other'],
    'malformed central settings' => ['database.connections.central', null],
    'central host' => ['database.connections.central.host', 'different.example.invalid'],
    'administrator host' => ['database.connections.provisioning.host', 'different.example.invalid'],
    'central port' => ['database.connections.central.port', 5544],
    'malformed port' => ['database.connections.provisioning.port', '5432extra'],
    'driver' => ['database.connections.central.driver', 'mysql'],
    'charset' => ['database.connections.central.charset', 'latin1'],
    'schema' => ['database.connections.central.search_path', 'private'],
    'prefix' => ['database.connections.central.prefix', 'other_'],
    'SSL' => ['database.connections.provisioning.sslmode', 'require'],
    'replica routing' => ['database.connections.central.read', ['host' => 'replica.example.invalid']],
    'PDO options' => ['database.connections.provisioning.options', []],
]);

it('accepts the explicit central template and normalized legacy ports', function () {
    config([
        'tenancy.database.template_tenant_connection' => 'central',
        'database.connections.central.port' => '05432',
        'database.connections.provisioning.port' => 5432,
    ]);

    expect(app(TenantServerAssignment::class)->currentServerId())->toBe('primary');
});

it('reads repaired loaded configuration on the same assignment service', function () {
    $assignments = app(TenantServerAssignment::class);
    expect($assignments->currentServerId())->toBe('primary');
    $original = config('database.connections.central.host');
    config(['database.connections.central.host' => 'different.example.invalid']);
    assignment32Failure(
        fn () => $assignments->currentServerId(), LogicException::class,
        'Tenant database server does not match the current connections.',
    );
    config(['database.connections.central.host' => $original]);

    expect($assignments->currentServerId())->toBe('primary');
});

it('redacts both endpoint arguments in argument-bearing error traces', function () {
    $original = ini_get('zend.exception_ignore_args');
    expect(ini_set('zend.exception_ignore_args', '0'))->not->toBeFalse();
    $failure = null;
    try {
        config(['database.connections.central.host' => 'different.example.invalid']);
        try {
            app(TenantServerAssignment::class)->currentServerId();
        } catch (LogicException $exception) {
            $failure = $exception;
        }
        expect($failure)->toBeInstanceOf(LogicException::class);
        expect($failure->getMessage())->toBe('Tenant database server does not match the current connections.');
        expect($failure->getPrevious())->toBeNull();
        $frames = array_values(array_filter(
            $failure->getTrace(), fn (array $frame): bool => ($frame['function'] ?? null) === 'assertEndpoint',
        ));
        expect($frames)->toHaveCount(1);
        expect($frames[0]['args'][0])->toBeInstanceOf(SensitiveParameterValue::class);
        expect($frames[0]['args'][1])->toBeInstanceOf(SensitiveParameterValue::class);
    } finally {
        if ($original !== false) {
            ini_set('zend.exception_ignore_args', $original);
        }
    }
});

it('rejects new registry models without a valid explicit assignment', function (mixed $id, string $class, string $message) {
    $candidate = Probe::reserve($this->tenantFixtures);
    $candidate->server_id = $id;
    $before = Probe::snapshot();

    assignment32Failure(fn () => $candidate->save(), $class, $message);

    expect(Probe::snapshot())->toBe($before);
    $this->assertDatabaseMissing('tenants', ['id' => $candidate->id], 'central');
})->with([
    'missing' => [null, LogicException::class, 'Tenant database server assignment is required.'],
    'empty' => ['', LogicException::class, 'Tenant database server assignment is required.'],
    'unconfigured' => ['retired', InvalidArgumentException::class, 'Tenant database server is not configured.'],
]);

it('persists primary independently of default changes and reuses the same healthy tenant', function () {
    $label = Probe::label();
    $tenant = $this->tenantFixtures->create($label);
    config(['tenant_servers.default' => 'secondary']);
    $row = DB::connection('central')->table('tenants')->where('id', $tenant->id)->first();
    expect($row->server_id)->toBe('primary');
    expect(array_key_exists('server_id', json_decode($row->data ?? '{}', true, 512, JSON_THROW_ON_ERROR)))->toBeFalse();
    expect($tenant->fresh()->serverId())->toBe('primary');
    $runtime = $tenant->database()->connection();
    expect($runtime['username'])->toBe($tenant->tenancy_db_username);
    expect(hash('sha256', $runtime['password']))->toBe(hash('sha256', $tenant->tenancy_db_password));
    expect(array_key_exists('server_id', $runtime))->toBeFalse();
    expect(array_key_exists('administrator', $runtime))->toBeFalse();
    $before = Probe::snapshot();

    $result = app(TenantProvisioner::class)->provision($label);

    expect($result->created)->toBeFalse();
    expect($result->tenantId)->toBe($tenant->id);
    expect(Probe::snapshot())->toBe($before);
    Probe::assertCentralAndUnlocked($label);
});

it('rejects reassignment through model and database write paths', function (string $mode) {
    $tenant = $this->tenantFixtures->create();
    $before = Probe::snapshot();
    $failure = null;
    try {
        DB::connection('central')->transaction(function () use ($tenant, $mode): void {
            if ($mode === 'model') {
                $tenant->server_id = 'secondary';
                $tenant->save();
            } elseif ($mode === 'quiet') {
                $tenant->server_id = 'secondary';
                $tenant->saveQuietly();
            } elseif ($mode === 'eloquent bulk') {
                Tenant::query()->whereKey($tenant->id)->update(['server_id' => 'secondary']);
            } else {
                DB::connection('central')->table('tenants')->where('id', $tenant->id)->update(['server_id' => 'secondary']);
            }
        });
    } catch (Throwable $exception) {
        $failure = $exception;
    }

    if ($mode === 'model') {
        expect($failure)->toBeInstanceOf(LogicException::class);
        expect($failure->getMessage())->toBe('Tenant database server assignment cannot be changed.');
        expect($failure->getPrevious())->toBeNull();
    } else {
        expect($failure)->toBeInstanceOf(QueryException::class);
        expect($failure->errorInfo[0] ?? null)->toBe('23514');
    }
    expect(Probe::snapshot())->toBe($before);
    expect($tenant->fresh()->serverId())->toBe('primary');
})->with(['model', 'quiet', 'eloquent bulk', 'query builder']);

it('allows ordinary metadata updates and unchanged assignment writes', function () {
    $tenant = $this->tenantFixtures->create();
    $tenant->server_id = 'primary';
    $tenant->setAttribute('step32_note', 'kept');
    $tenant->save();
    $tenant->refresh();

    expect($tenant->serverId())->toBe('primary');
    expect($tenant->getAttribute('step32_note'))->toBe('kept');
    expect(DB::connection('central')->table('tenants')->where('id', $tenant->id)->update(['server_id' => 'primary']))->toBe(1);
});

it('refuses removed stored assignments before any tenant SQL and recovers after restoration', function () {
    $tenant = $this->tenantFixtures->create();
    $before = Probe::snapshot();
    $registry = config('tenant_servers');
    config(['tenant_servers.default' => 'secondary']);
    $servers = config('tenant_servers.servers');
    unset($servers['primary']);
    config(['tenant_servers.servers' => $servers]);
    $queries = 0;
    DB::listen(function (QueryExecuted $event) use (&$queries): void {
        $queries++;
    });

    assignment32Failure(fn () => $tenant->database(), InvalidArgumentException::class, 'Tenant database server is not configured.');
    expect($queries)->toBe(0);
    expect(tenancy()->initialized)->toBeFalse();
    expect(DB::getDefaultConnection())->toBe('central');
    assignment32Failure(fn () => $tenant->save(), InvalidArgumentException::class, 'Tenant database server is not configured.');
    expect(Probe::snapshot())->toBe($before);
    config(['tenant_servers' => $registry]);
    expect($tenant->serverId())->toBe('primary');
    expect(Probe::connect($tenant)->query('SELECT current_database()')->fetchColumn())->toBe($tenant->tenancy_db_name);
});

it('builds restricted runtime settings for configured secondary placement', function () {
    $tenant = Probe::reserve($this->tenantFixtures);
    $tenant->server_id = 'secondary';
    config([
        'tenant_servers.servers.secondary.host' => 'secondary.example.invalid',
        'tenant_servers.servers.secondary.port' => '6543',
    ]);
    $connections = DB::getConnections();
    $queries = 0;
    DB::listen(function (QueryExecuted $event) use (&$queries): void {
        $queries++;
    });

    $runtime = $tenant->database()->connection();

    expect($runtime['host'])->toBe('secondary.example.invalid');
    expect($runtime['port'])->toBe(6543);
    expect($runtime['url'])->toBeNull();
    expect($runtime['database'])->toBe($tenant->tenancy_db_name);
    expect($runtime['username'])->toBe($tenant->tenancy_db_username);
    expect(hash_equals($tenant->tenancy_db_password, $runtime['password']))->toBeTrue();
    expect(array_key_exists('administrator', $runtime))->toBeFalse();
    expect($queries)->toBe(0);
    expect(DB::getConnections())->toBe($connections);
    expect(config('database.connections.tenant'))->toBeNull();
    expect(DB::getDefaultConnection())->toBe('central');
});

it('rejects an invalid configured provisioning endpoint before creating resources', function () {
    $before = Probe::snapshot();
    $host = config('tenant_servers.servers.primary.host');
    $label = Probe::label();
    config(['tenant_servers.servers.primary.host' => 'invalid host']);
    $failure = null;
    try {
        app(TenantProvisioner::class)->provision($label);
    } catch (TenantProvisioningFailed $exception) {
        $failure = $exception;
    } finally {
        config(['tenant_servers.servers.primary.host' => $host]);
    }

    expect($failure)->toBeInstanceOf(TenantProvisioningFailed::class);
    expect($failure->phase)->toBe('configuration');
    expect($failure->getMessage())->toBe('Tenant creation failed during configuration; existing tenants were not rebuilt.');
    expect($failure->getPrevious())->toBeNull();
    expect($failure->cleanupWarning)->toBeNull();
    expect(Probe::snapshot())->toBe($before);
    Probe::assertCentralAndUnlocked($label);
});
