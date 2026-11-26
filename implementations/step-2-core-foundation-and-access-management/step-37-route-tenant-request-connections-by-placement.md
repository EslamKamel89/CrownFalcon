# Step 37 — Route tenant request connections by placement

[Approved Step 37 plan](../../docs/features/step-2-core-foundation-and-access-management/implementation.md#step-37--route-tenant-request-connections-by-placement)

Apply after Step 36. Keep pre-existing provisioner edits separate. The Core bootstrapper uses Stancl’s connection lifecycle directly because Stancl’s local database existence check uses the legacy template manager. The request middleware already opens the selected restricted connection before dispatch. Step 38 covers cross-server request isolation and Step 39 integrates maintenance.

The code uses the installed Stancl 3.10.1 and Laravel 13.30.1 interfaces. [Stancl tenancy bootstrappers](https://tenancyforlaravel.com/docs/v3/tenancy-bootstrappers/)

## Create `plugins/islamdev/core/src/Tenancy/Services/TenantRuntimeConnectionResolver.php`

~~~php
<?php

namespace IslamDev\Core\Tenancy\Services;

use IslamDev\Core\Tenancy\Models\Tenant;
use LogicException;
use SensitiveParameter;

final class TenantRuntimeConnectionResolver
{
    public function __construct(
        private TenantDatabaseServerResolver $servers,
        private TenantServerAssignment $assignments,
    ) {}

    /**
     * Resolve the assigned endpoint and restricted credentials without connecting.
     *
     * @return array<string, mixed>
     */
    public function resolve(#[SensitiveParameter] Tenant $tenant): array
    {
        $serverId = $tenant->serverId();

        if ($serverId === TenantServerAssignment::LEGACY_SERVER_ID) {
            $this->assignments->currentServerId();
        }

        if (! in_array($tenant->getInternal('db_connection'), [null, 'central'], true)) {
            throw new LogicException('Tenant database connection override is not supported.');
        }

        $credentials = [];
        foreach (['database' => 'name', 'username' => 'username', 'password' => 'password'] as $option => $key) {
            $attribute = "tenancy_db_{$key}";
            $value = $tenant->getAttribute($attribute);

            if (! is_string($value) || $value === '') {
                throw new LogicException("Database configuration for {$attribute} is not set.");
            }

            $credentials[$option] = $value;
        }

        return array_merge($this->servers->resolve($serverId)['connection'], $credentials);
    }
}
~~~

## Create `plugins/islamdev/core/src/Tenancy/Models/TenantDatabaseConfig.php`

~~~php
<?php

namespace IslamDev\Core\Tenancy\Models;

use SensitiveParameter;
use Stancl\Tenancy\DatabaseConfig;

final class TenantDatabaseConfig extends DatabaseConfig
{
    /**
     * @param  array<string, mixed>  $runtimeConnection
     */
    public function __construct(
        #[SensitiveParameter] Tenant $tenant,
        #[SensitiveParameter] private array $runtimeConnection,
    ) {
        parent::__construct($tenant);
    }

    /**
     * @return array<string, mixed>
     */
    public function connection(): array
    {
        return $this->runtimeConnection;
    }
}
~~~

## Replace completely `plugins/islamdev/core/src/Tenancy/Models/Tenant.php`

~~~php
<?php

namespace IslamDev\Core\Tenancy\Models;

use Illuminate\Database\Eloquent\Attributes\Hidden;
use IslamDev\Core\Tenancy\Services\TenantRuntimeConnectionResolver;
use IslamDev\Core\Tenancy\Services\TenantServerAssignment;
use LogicException;
use Stancl\Tenancy\Contracts\TenantWithDatabase;
use Stancl\Tenancy\Database\Concerns\HasDomains;
use Stancl\Tenancy\Database\Models\Tenant as BaseTenant;
use Stancl\Tenancy\DatabaseConfig;

/**
 * Tenant database credentials are intentionally stored without encryption
 * to simplify local development and debugging. Keep them hidden from model
 * serialization. Revisit encryption before production deployment.
 */
#[Hidden(['tenancy_db_name', 'tenancy_db_username', 'tenancy_db_password', 'data'])]
class Tenant extends BaseTenant implements TenantWithDatabase
{
    use HasDomains;

    public static function getCustomColumns(): array
    {
        return ['id', 'created_at', 'updated_at', 'server_id', 'tenancy_db_name', 'tenancy_db_username', 'tenancy_db_password'];
    }

    /**
     * Require explicit configured placement whenever a registry model is saved.
     * Existing assignments cannot be edited, even to another configured server.
     * Stops before saving; the database trigger also protects bulk/quiet updates.
     */
    protected static function booted(): void
    {
        static::saving(function (self $tenant): void {
            if ($tenant->exists && $tenant->isDirty('server_id')) {
                throw new LogicException('Tenant database server assignment cannot be changed.');
            }

            $tenant->serverId();
        });
    }

    /**
     * Return this tenant's explicit configured server ID, without any fallback.
     * Missing/removed assignments stop with safe errors. Does not connect or save.
     */
    public function serverId(): string
    {
        return app(TenantServerAssignment::class)->validate($this->getAttribute('server_id'));
    }

    /**
     * Return Stancl configuration for the assigned endpoint and restricted login.
     */
    public function database(): DatabaseConfig
    {
        return new TenantDatabaseConfig(
            $this,
            app(TenantRuntimeConnectionResolver::class)->resolve($this),
        );
    }
}
~~~

## Replace completely `plugins/islamdev/core/src/Tenancy/Services/TenantServerAssignment.php`

~~~php
<?php

namespace IslamDev\Core\Tenancy\Services;

use LogicException;
use SensitiveParameter;

final class TenantServerAssignment
{
    public const string LEGACY_SERVER_ID = 'primary';

    public function __construct(private TenantDatabaseServerResolver $servers) {}

    /**
     * Validate a stored or explicitly supplied assignment, without a default.
     * Returns its ID, such as primary. Missing values stop with a fixed error;
     * unknown IDs and invalid registry settings use the resolver's safe errors.
     * Reads loaded configuration only; does not connect, save or move a tenant.
     */
    public function validate(#[SensitiveParameter] mixed $serverId): string
    {
        if (! is_string($serverId) || $serverId === '') {
            throw new LogicException('Tenant database server assignment is required.');
        }

        return $this->servers->resolve($serverId)['id'];
    }

    /**
     * Identify the existing single-server destination without using the default ID.
     * Returns primary only when its endpoint matches both existing connections.
     * A custom runtime template, URL or unsupported routing option is refused.
     * Reads settings only; never opens a connection or changes credentials.
     *
     * Steps: resolve primary; validate the legacy template; compare each endpoint;
     * return its stable ID, or STOP before registry/resource changes.
     */
    public function currentServerId(): string
    {
        $server = $this->servers->resolve(self::LEGACY_SERVER_ID);

        if (config('tenancy.database.central_connection') !== 'central'
            || ! in_array(config('tenancy.database.template_tenant_connection'), [null, 'central'], true)) {
            throw new LogicException('Tenant database server does not match the current connections.');
        }

        foreach (['central', 'provisioning'] as $name) {
            $this->assertEndpoint(config("database.connections.{$name}"), $server['connection']);
        }

        return $server['id'];
    }

    /**
     * Compare one legacy connection with the credential-free endpoint.
     * Reject unsupported destination overrides and any difference. Arguments may
     * contain secrets; errors and argument-bearing traces must not expose them.
     *
     * @param  array<string, mixed>  $expected
     */
    private function assertEndpoint(#[SensitiveParameter] mixed $actual, #[SensitiveParameter] array $expected): void
    {
        if (! is_array($actual)
            || array_diff(array_keys($actual), [
                'driver', 'url', 'host', 'port', 'database', 'username', 'password',
                'charset', 'prefix', 'prefix_indexes', 'search_path', 'sslmode',
            ]) !== []
            || ! in_array($actual['url'] ?? null, [null, ''], true)) {
            throw new LogicException('Tenant database server does not match the current connections.');
        }

        foreach ($expected as $key => $value) {
            if ($key === 'url') {
                continue;
            }

            $candidate = $actual[$key] ?? null;
            if ($key === 'port' && (is_int($candidate)
                || (is_string($candidate) && preg_match('/\A[0-9]{1,5}\z/', $candidate) === 1))) {
                $candidate = (int) $candidate;
            }

            if ($candidate !== $value) {
                throw new LogicException('Tenant database server does not match the current connections.');
            }
        }
    }
}
~~~

## Create `plugins/islamdev/core/src/Tenancy/Bootstrappers/TenantDatabaseBootstrapper.php`

~~~php
<?php

namespace IslamDev\Core\Tenancy\Bootstrappers;

use Illuminate\Database\DatabaseManager as LaravelDatabaseManager;
use LogicException;
use SensitiveParameter;
use Stancl\Tenancy\Contracts\TenancyBootstrapper;
use Stancl\Tenancy\Contracts\Tenant;
use Stancl\Tenancy\Contracts\TenantWithDatabase;
use Stancl\Tenancy\Database\DatabaseManager;

final class TenantDatabaseBootstrapper implements TenancyBootstrapper
{
    public function __construct(
        private DatabaseManager $tenancyDatabase,
        private LaravelDatabaseManager $database,
    ) {}

    public function bootstrap(#[SensitiveParameter] Tenant $tenant): void
    {
        if (! $tenant instanceof TenantWithDatabase) {
            throw new LogicException('Tenant database configuration is required.');
        }

        $this->purgeTenantConnectionVariants();
        $this->tenancyDatabase->connectToTenant($tenant);
    }

    public function revert(): void
    {
        $this->purgeTenantConnectionVariants();
        $this->tenancyDatabase->reconnectToCentral();
    }

    private function purgeTenantConnectionVariants(): void
    {
        $this->database->purge('tenant::read');
        $this->database->purge('tenant::write');
    }
}
~~~

## Replace completely `config/tenancy.php`

~~~php
<?php

declare(strict_types=1);

use IslamDev\Core\CoreServiceProvider;
use IslamDev\Core\Tenancy\Bootstrappers\TenantDatabaseBootstrapper;
use IslamDev\Core\Tenancy\Models\Tenant;
use Stancl\Tenancy\Bootstrappers\CacheTenancyBootstrapper;
use Stancl\Tenancy\Bootstrappers\FilesystemTenancyBootstrapper;
use Stancl\Tenancy\Bootstrappers\QueueTenancyBootstrapper;
use Stancl\Tenancy\Bootstrappers\RedisTenancyBootstrapper;
use Stancl\Tenancy\Database\Models\Domain;
use Stancl\Tenancy\TenantDatabaseManagers\MySQLDatabaseManager;
use Stancl\Tenancy\TenantDatabaseManagers\PostgreSQLDatabaseManager;
use Stancl\Tenancy\TenantDatabaseManagers\SQLiteDatabaseManager;
use Stancl\Tenancy\UUIDGenerator;

return [
    'tenant_model' => Tenant::class,
    'id_generator' => UUIDGenerator::class,

    'domain_model' => Domain::class,

    /**
     * The list of domains hosting your central app.
     *
     * Only relevant if you're using the domain or subdomain identification middleware.
     */
    'central_domains' => [
        env('PLATFORM_DOMAIN', 'localhost'),
    ],

    /**
     * Tenancy bootstrappers are executed when tenancy is initialized.
     * Their responsibility is making Laravel features tenant-aware.
     *
     * To configure their behavior, see the config keys below.
     */
    'bootstrappers' => [
        TenantDatabaseBootstrapper::class,
        CacheTenancyBootstrapper::class,
        FilesystemTenancyBootstrapper::class,
        QueueTenancyBootstrapper::class,
        RedisTenancyBootstrapper::class, // Note: phpredis is needed
    ],

    /**
     * Database tenancy config. Used by TenantDatabaseBootstrapper.
     */
    'database' => [
        'central_connection' => env('DB_CONNECTION', 'central'),

        /**
         * Connection used as a "template" for the dynamically created tenant database connection.
         * Note: don't name your template connection tenant. That name is reserved by package.
         */
        'template_tenant_connection' => null,

        /**
         * Tenant database names are created like this:
         * prefix + tenant_id + suffix.
         */
        'prefix' => 'tenant',
        'suffix' => '',

        /**
         * TenantDatabaseManagers are classes that handle the creation & deletion of tenant databases.
         */
        'managers' => [
            'sqlite' => SQLiteDatabaseManager::class,
            'mysql' => MySQLDatabaseManager::class,
            'mariadb' => MySQLDatabaseManager::class,
            'pgsql' => PostgreSQLDatabaseManager::class,

        /**
         * Use this database manager for MySQL to have a DB user created for each tenant database.
         * You can customize the grants given to these users by changing the $grants property.
         */
            // 'mysql' => Stancl\Tenancy\TenantDatabaseManagers\PermissionControlledMySQLDatabaseManager::class,

        /**
         * Disable the pgsql manager above, and enable the one below if you
         * want to separate tenant DBs by schemas rather than databases.
         */
            // 'pgsql' => Stancl\Tenancy\TenantDatabaseManagers\PostgreSQLSchemaManager::class, // Separate by schema instead of database
        ],
    ],

    /**
     * Cache tenancy config. Used by CacheTenancyBootstrapper.
     *
     * This works for all Cache facade calls, cache() helper
     * calls and direct calls to injected cache stores.
     *
     * Each key in cache will have a tag applied on it. This tag is used to
     * scope the cache both when writing to it and when reading from it.
     *
     * You can clear cache selectively by specifying the tag.
     */
    'cache' => [
        'tag_base' => 'tenant', // This tag_base, followed by the tenant_id, will form a tag that will be applied on each cache call.
    ],

    /**
     * Filesystem tenancy config. Used by FilesystemTenancyBootstrapper.
     * https://tenancyforlaravel.com/docs/v3/tenancy-bootstrappers/#filesystem-tenancy-boostrapper.
     */
    'filesystem' => [
        /**
         * Each disk listed in the 'disks' array will be suffixed by the suffix_base, followed by the tenant_id.
         */
        'suffix_base' => 'tenant',
        'disks' => [
            'local',
            // 'public',
            // 's3',
        ],

        /**
         * Use this for local disks.
         *
         * See https://tenancyforlaravel.com/docs/v3/tenancy-bootstrappers/#filesystem-tenancy-boostrapper
         */
        'root_override' => [
            // Disks whose roots should be overridden after storage_path() is suffixed.
            'local' => '%storage_path%/app/private/',
            // 'public' => '%storage_path%/app/public/',
        ],

        /**
         * Should storage_path() be suffixed.
         *
         * Note: Disabling this will likely break local disk tenancy. Only disable this if you're using an external file storage service like S3.
         *
         * For the vast majority of applications, this feature should be enabled. But in some
         * edge cases, it can cause issues (like using Passport with Vapor - see #196), so
         * you may want to disable this if you are experiencing these edge case issues.
         */
        'suffix_storage_path' => true,

        /**
         * By default, asset() calls are made multi-tenant too. You can use global_asset() and mix()
         * for global, non-tenant-specific assets. However, you might have some issues when using
         * packages that use asset() calls inside the tenant app. To avoid such issues, you can
         * disable asset() helper tenancy and explicitly use tenant_asset() calls in places
         * where you want to use tenant-specific assets (product images, avatars, etc).
         */
        'asset_helper_tenancy' => false,
    ],

    /**
     * Redis tenancy config. Used by RedisTenancyBootstrapper.
     *
     * Note: You need phpredis to use Redis tenancy.
     *
     * Note: You don't need to use this if you're using Redis only for cache.
     * Redis tenancy is only relevant if you're making direct Redis calls,
     * either using the Redis facade or by injecting it as a dependency.
     */
    'redis' => [
        'prefix_base' => 'crownfalcon:tenant:', // Each key in Redis will be prepended by this prefix_base, followed by the tenant id.
        'prefixed_connections' => [ // Redis connections whose keys are prefixed, to separate one tenant's keys from another.
            // 'default',
            'sessions',
        ],
    ],

    /**
     * Features are classes that provide additional functionality
     * not needed for tenancy to be bootstrapped. They are run
     * regardless of whether tenancy has been initialized.
     *
     * See the documentation page for each class to
     * understand which ones you want to enable.
     */
    'features' => [
        // Stancl\Tenancy\Features\UserImpersonation::class,
        // Stancl\Tenancy\Features\TelescopeTags::class,
        // Stancl\Tenancy\Features\UniversalRoutes::class,
        // Stancl\Tenancy\Features\TenantConfig::class, // https://tenancyforlaravel.com/docs/v3/features/tenant-config
        // Stancl\Tenancy\Features\CrossDomainRedirect::class, // https://tenancyforlaravel.com/docs/v3/features/cross-domain-redirect
        // Stancl\Tenancy\Features\ViteBundler::class,
    ],

    /**
     * Should tenancy routes be registered.
     *
     * Tenancy routes include tenant asset routes. By default, this route is
     * enabled. But it may be useful to disable them if you use external
     * storage (e.g. S3 / Dropbox) or have a custom asset controller.
     */
    'routes' => false,

    /**
     * Parameters used by the tenants:migrate command.
     */
    'migration_parameters' => [
        '--force' => true, // This needs to be true to run migrations in production.
        '--path' => [CoreServiceProvider::tenantMigrationPath()],
        '--realpath' => true,
    ],

    /**
     * Parameters used by the tenants:seed command.
     */
    'seeder_parameters' => [
        '--class' => 'DatabaseSeeder', // root seeder class
        // '--force' => true, // This needs to be true to seed tenant databases in production
    ],
];
~~~

## Replace completely `plugins/islamdev/core/tests/Feature/Tenancy/Platform/TenantServerAssignmentTest.php`

~~~php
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
~~~

## Update the codebase map

In CODEBASE_MAP.json, add the three new PHP paths with their namespaces, classes, inheritance or interfaces, promoted properties and method signatures. Describe the resolver’s restricted settings, the Stancl configuration adapter and the database bootstrapper’s lifecycle. Remove HasDatabase from the tenant model’s traits and describe its placement-aware database configuration. Remove assertCurrentServer from the assignment service’s methods. Update the config/tenancy.php entry for the Core bootstrapper and update the assignment test entry for secondary runtime configuration. Check the changed entries against the files above.

~~~bash
python3 - <<'PY'
import json
from pathlib import Path, PurePosixPath

def unique(pairs):
    result = {}
    for name, value in pairs:
        assert name not in result, f"Duplicate key {name}"
        result[name] = value
    return result

entries = json.loads(Path("CODEBASE_MAP.json").read_text(), object_pairs_hook=unique)
assert isinstance(entries, dict)
for name, metadata in entries.items():
    path = PurePosixPath(name)
    assert name == path.as_posix() and not path.is_absolute(), name
    assert chr(92) not in name and ".." not in path.parts, name
    assert Path(name).is_file() and isinstance(metadata, dict), name
PY
~~~

## Verify in a disposable Compose project

From the repository root, use PHP 8.4, installed Composer dependencies, Node, Docker Compose and the project’s usual local environment file. Format the Step 37 paths explicitly so Pint skips unrelated local edits.

~~~bash
vendor/bin/pint --format agent \
    config/tenancy.php \
    plugins/islamdev/core/src/Tenancy/Bootstrappers/TenantDatabaseBootstrapper.php \
    plugins/islamdev/core/src/Tenancy/Models/Tenant.php \
    plugins/islamdev/core/src/Tenancy/Models/TenantDatabaseConfig.php \
    plugins/islamdev/core/src/Tenancy/Services/TenantRuntimeConnectionResolver.php \
    plugins/islamdev/core/src/Tenancy/Services/TenantServerAssignment.php \
    plugins/islamdev/core/tests/Feature/Tenancy/Platform/TenantServerAssignmentTest.php
npm ci && npm run build
~~~

Run the existing assignment, routing, state recovery, queue and provisioning regressions. Then provision one tenant per server and reach both through the existing Nginx test route with the default server still set to primary. A successful secondary response requires a real connection to the secondary-only database using that tenant’s restricted login. The smoke check ends with a central health request.

~~~bash
bash <<'BASH'
set -euo pipefail
project="crownfalcon-step37-$(date +%s)-$$"
test_path=plugins/islamdev/core/tests/Feature/Tenancy

compose() {
    docker compose -p "${project:?}" -f docker-compose.testing.yaml "$@"
}

cleanup() {
    result=$?
    trap - EXIT
    compose down --volumes --remove-orphans || result=1
    exit "$result"
}

trap cleanup EXIT
printf 'Disposable project %s\n' "$project"
compose config --quiet
compose up --build -d --wait --wait-timeout 240 app nginx worker-central worker-tenant

compose run --rm -T tests vendor/bin/pest --compact --fail-on-skipped \
    "$test_path/Platform/TenantServerAssignmentTest.php" \
    "$test_path/Routing" "$test_path/Isolation/StateRecoveryTest.php" \
    "$test_path/Queues" "$test_path/Provisioning/ServerAwareProvisioningTest.php" < /dev/null

compose exec -T --user www-data app php artisan tenants:create-local cf-step37-primary --server=primary --no-interaction < /dev/null
compose exec -T --user www-data app php artisan tenants:create-local cf-step37-secondary --server=secondary --no-interaction < /dev/null

compose exec -T --user www-data app php <<'PHP'
<?php

use Illuminate\Contracts\Console\Kernel;
use IslamDev\Core\Tenancy\Models\Tenant;
use PHPUnit\Framework\Assert;
use Tests\Support\NginxProbe;

require 'tests/bootstrap.php';
$app = require 'bootstrap/app.php';
$app->make(Kernel::class)->bootstrap();

Assert::assertSame('primary', config('tenant_servers.default'));
NginxProbe::ready();

foreach (['primary', 'secondary'] as $server) {
    $label = "cf-step37-{$server}";
    $tenant = Tenant::query()
        ->whereHas('domains', fn ($query) => $query->where('domain', $label))
        ->sole();

    Assert::assertSame($server, $tenant->serverId());
    $response = NginxProbe::request($label.'.'.config('domains.platform'), '/test/context');
    Assert::assertSame(200, $response->status());
    Assert::assertSame($tenant->getTenantKey(), $response->json('tenant_id'));
    Assert::assertSame($tenant->tenancy_db_name, $response->json('database'));

    echo "PASS: {$server} tenant reached its assigned database through Nginx\n";
}

Assert::assertSame(200, NginxProbe::request(config('domains.platform'), '/up')->status());
echo "PASS: central health route after tenant requests\n";
PHP

compose down --volumes --remove-orphans
test -z "$(docker ps -aq --filter "label=com.docker.compose.project=$project")"
test -z "$(docker volume ls -q --filter "label=com.docker.compose.project=$project")"
test -z "$(docker network ls -q --filter "label=com.docker.compose.project=$project")"
printf 'PASS: disposable Step 37 project removed\n'
trap - EXIT
BASH
~~~

Expect the focused suite to pass with zero skips, both tenant requests and the central health request to pass, and all disposable project resources to be removed. Run the existing full serial regression and lifecycle checks in their own disposable project.

~~~bash
bash tests/Support/check-infrastructure.sh --skip-build
git diff --check
git status --short
~~~

## Review handoff

Provide the Step 37 diff, including the three new PHP files and changed map entries. Include focused and full regression results, the Nginx smoke output and disposable-project cleanup confirmation.
