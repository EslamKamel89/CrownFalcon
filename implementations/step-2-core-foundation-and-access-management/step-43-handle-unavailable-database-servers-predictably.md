# Step 43 — Handle unavailable database servers predictably

Implement the [approved Step 43 plan](../../docs/features/step-2-core-foundation-and-access-management/implementation.md#step-43--handle-unavailable-database-servers-predictably) after Step 42.

Set a five-second PostgreSQL connection-attempt timeout on validated server templates. Both restricted runtime and provisioning connections inherit it. The timeout applies to connection establishment. It does not impose a deadline on running SQL or on the entire provisioning operation. [PHP 8.4 PDO PostgreSQL connection implementation](https://raw.githubusercontent.com/php/php-src/PHP-8.4/ext/pdo_pgsql/pgsql_driver.c)

Open the restricted tenant connection during the database bootstrap. Requests that previously opened it in middleware continue to fail before dispatch. Worker attempts now fail before deserializing or running a job against an unavailable assigned database. Keep the existing HTTP 500 status and provide fixed text in both response formats, including with debug enabled. The safe exception carries no previous exception. The existing worker lifecycle keeps its retry and failed-job handling. Provisioning retains its phase-aware error, cleanup, health checks and immutable registry placement.

Apply the production files and the existing regression adjustments below together. Step 44 owns the permanent outage and recovery cases.

## Create `plugins/islamdev/core/src/Tenancy/Services/TenantDatabaseUnavailable.php`

~~~php
<?php

declare(strict_types=1);

namespace IslamDev\Core\Tenancy\Services;

use RuntimeException;

final class TenantDatabaseUnavailable extends RuntimeException
{
    public function __construct()
    {
        parent::__construct('The assigned tenant database is unavailable.');
    }
}
~~~

## Replace completely `plugins/islamdev/core/src/Tenancy/Services/TenantDatabaseServerResolver.php`

~~~php
<?php

namespace IslamDev\Core\Tenancy\Services;

use InvalidArgumentException;
use PDO;
use SensitiveParameter;

final class TenantDatabaseServerResolver
{
    /**
     * Resolve one configured PostgreSQL server without opening a connection.
     *
     * Input: an optional stable server ID; null selects the configured default.
     * Configuration must contain a valid default, nonempty registry and valid
     * definitions for every server. Unknown IDs never fall back. Empty URL values
     * are required on registry and legacy central/provisioning connections.
     *
     * Output: internal configuration containing a credential-free tenant template
     * and a separate administrator connection, including its secret password.
     * Never serialize/log this result or persist administrator data on a tenant.
     * Does not assign tenants, connect, mutate configuration or cache results.
     *
     * Steps: validate registry/default; reject legacy URL overrides; validate every
     * definition; select explicit/default ID; return only that validated server.
     *
     * @return array{
     *     id: string,
     *     connection: array{driver: string, url: null, host: string, port: int, charset: string, prefix: string, search_path: string, sslmode: string, options: array<int, int>},
     *     administrator: array{driver: string, url: null, host: string, port: int, charset: string, prefix: string, search_path: string, sslmode: string, options: array<int, int>, database: string, username: string, password: string}
     * }
     *
     * @throws InvalidArgumentException With caller-safe text, without configuration values.
     */
    public function resolve(#[SensitiveParameter] ?string $serverId = null): array
    {
        // Read Laravel's loaded settings, which also works when configuration is cached.
        $configuration = config('tenant_servers');

        // Stop if the configuration file did not provide a settings list.
        if (! is_array($configuration)) {
            $this->invalid();
        }

        // Require both expected sections and reject unrecognized top-level settings.
        $this->validateKeys($configuration, ['default', 'servers']);
        // This ID is used only when the caller does not request a particular server.
        $default = $configuration['default'];
        // Keep the server definitions indexed by their stable IDs, such as primary.
        $servers = $configuration['servers'];

        // Require a valid default ID that actually appears in a nonempty server list.
        if (! $this->isIdentifier($default) || ! is_array($servers) || $servers === []
            || ! array_key_exists($default, $servers)) {
            $this->invalid();
        }

        // Check the existing platform and administrator connections for hidden URL overrides.
        foreach (['central', 'provisioning'] as $connection) {
            // A URL can override host and login settings, so only an absent or empty URL is allowed.
            if (! in_array(config("database.connections.{$connection}.url"), [null, ''], true)) {
                $this->invalid();
            }
        }

        $resolved = [];
        // Validate every server, including servers that are not being selected today.
        foreach ($servers as $id => $definition) {
            // Reject names that cannot serve as stable server IDs.
            if (! $this->isIdentifier($id)) {
                $this->invalid();
            }
            // Store a checked, consistently shaped definition under its original ID.
            $resolved[$id] = $this->normalize($id, $definition);
        }

        // Use the default only for a missing request; an empty or unknown request is not a fallback.
        $selected = $serverId ?? $default;
        // Refuse a bad or unknown selection instead of silently choosing another server.
        if (! $this->isIdentifier($selected) || ! array_key_exists($selected, $resolved)) {
            throw new InvalidArgumentException('Tenant database server is not configured.');
        }

        // Return settings only; this does not connect to the server or assign a tenant.
        return $resolved[$selected];
    }

    /**
     * Validate and normalize one definition, keeping administrator credentials separate.
     * The definition is sensitive; invalid values are never included in errors.
     *
     * @return array{id: string, connection: array<string, mixed>, administrator: array<string, mixed>}
     */
    private function normalize(string $id, #[SensitiveParameter] mixed $definition): array
    {
        // Each server must provide named settings rather than a single value.
        if (! is_array($definition)) {
            $this->invalid();
        }
        // Require the supported fields and reject extra routing options that could change the destination.
        $this->validateKeys($definition, ['driver', 'url', 'host', 'port', 'charset', 'search_path', 'sslmode', 'administrator']);

        // Support PostgreSQL with no URL override, UTF-8 text, the public schema and a known SSL mode.
        if ($definition['driver'] !== 'pgsql' || ! in_array($definition['url'], [null, ''], true)
            || $definition['charset'] !== 'utf8' || $definition['search_path'] !== 'public'
            || ! in_array($definition['sslmode'], ['disable', 'allow', 'prefer', 'require', 'verify-ca', 'verify-full'], true)) {
            $this->invalid();
        }

        // Require an actual host value without trimming or silently rewriting it.
        $host = $this->stringValue($definition['host']);
        // Accept one IP address or hostname; reject host lists, sockets and extra connection instructions.
        if (strlen($host) > 253 || (filter_var($host, FILTER_VALIDATE_IP) === false
            && preg_match('/\A[a-zA-Z0-9](?:[a-zA-Z0-9-]{0,61}[a-zA-Z0-9])?(?:\.[a-zA-Z0-9](?:[a-zA-Z0-9-]{0,61}[a-zA-Z0-9])?)*\z/', $host) !== 1)) {
            $this->invalid();
        }

        // Environment variables often supply the port as text rather than a number.
        $port = $definition['port'];
        // Accept only a whole-number port from 1 to 65535, with at most five digits when supplied as text.
        if ((! is_int($port) && (! is_string($port) || preg_match('/\A[0-9]{1,5}\z/', $port) !== 1))
            || (int) $port < 1 || (int) $port > 65535) {
            $this->invalid();
        }

        // Keep the server administrator's login separate from every tenant's restricted login.
        $administrator = $definition['administrator'];
        // Administrator access needs its own named settings.
        if (! is_array($administrator)) {
            $this->invalid();
        }
        // Require exactly the administrator database, login name and password.
        $this->validateKeys($administrator, ['database', 'username', 'password']);
        // This is the administrator's initial connection database, usually postgres, not a tenant database.
        $database = $this->stringValue($administrator['database']);
        // Allow a simple database name up to 63 characters, excluding connection-string fragments.
        if (preg_match('/\A[a-zA-Z_][a-zA-Z0-9_-]{0,62}\z/', $database) !== 1) {
            $this->invalid();
        }
        // Require a nonempty administrator login name.
        $username = $this->stringValue($administrator['username']);
        // Require a nonempty password while preserving its exact characters.
        $password = $this->stringValue($administrator['password']);

        // Build a tenant connection template without any database name or login credentials.
        $connection = [
            // Use PostgreSQL for this server.
            'driver' => 'pgsql',
            // Prevent a connection URL from replacing these explicit settings.
            'url' => null,
            // Use the single host that passed validation.
            'host' => $host,
            // Return the validated port as a number, even if configuration supplied text.
            'port' => (int) $port,
            // Use the character encoding supported by this contract.
            'charset' => 'utf8',
            // Keep table names unchanged by adding no automatic prefix.
            'prefix' => '',
            // Look for tables in the public schema inside the selected database.
            'search_path' => 'public',
            // Preserve the configured SSL policy after checking that it is supported.
            'sslmode' => $definition['sslmode'],
            'options' => [PDO::ATTR_TIMEOUT => 5],
        ];

        // Return the stable identity and keep tenant and administrator settings in separate sections.
        return [
            'id' => $id,
            'connection' => $connection,
            // Reuse the endpoint settings, adding administrator credentials only to this separate section.
            'administrator' => array_merge($connection, [
                'database' => $database,
                'username' => $username,
                'password' => $password,
            ]),
        ];
    }

    private function isIdentifier(mixed $value): bool
    {
        // IDs must start with a lowercase letter and use up to 63 lowercase letters, digits, underscores or hyphens.
        return is_string($value) && preg_match('/\A[a-z][a-z0-9_-]{0,62}\z/', $value) === 1;
    }

    /**
     * Require exactly the supported keys, regardless of their order.
     *
     * @param  array<array-key, mixed>  $values
     * @param  list<string>  $keys
     */
    private function validateKeys(#[SensitiveParameter] array $values, array $keys): void
    {
        // Reject both extra fields and missing fields; the order of fields does not matter.
        if (array_diff(array_keys($values), $keys) !== [] || array_diff($keys, array_keys($values)) !== []) {
            $this->invalid();
        }
    }

    private function stringValue(#[SensitiveParameter] mixed $value): string
    {
        // Reject nontext values, blank text and hidden null characters that can break connection settings.
        if (! is_string($value) || trim($value) === '' || str_contains($value, "\0")) {
            $this->invalid();
        }

        // Preserve the original text, including meaningful spaces in a password.
        return $value;
    }

    private function invalid(): never
    {
        // Report a fixed message without revealing a host, login, password or rejected value.
        throw new InvalidArgumentException('Invalid tenant database server configuration.');
    }
}
~~~

## Replace completely `plugins/islamdev/core/src/Tenancy/Services/TenantServerAssignment.php`

Compare the legacy endpoint using its routing settings. The generated PDO options apply to new assigned connections. Legacy central and provisioning configuration still rejects arbitrary extra settings.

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
            if (in_array($key, ['url', 'options'], true)) {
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

## Replace completely `plugins/islamdev/core/src/Tenancy/Services/TenantRuntimeConnectionResolver.php`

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
     * @return array{
     *     driver: string,
     *     url: null,
     *     host: string,
     *     port: int,
     *     charset: string,
     *     prefix: string,
     *     search_path: string,
     *     sslmode: string,
     *     options: array<int, int>,
     *     database: string,
     *     username: string,
     *     password: string
     * }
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

## Replace completely `plugins/islamdev/core/src/Tenancy/Models/TenantDatabaseConfig.php`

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
     * @return array{
     *     driver: string,
     *     url: null,
     *     host: string,
     *     port: int,
     *     charset: string,
     *     prefix: string,
     *     search_path: string,
     *     sslmode: string,
     *     options: array<int, int>,
     *     database: string,
     *     username: string,
     *     password: string
     * }
     */
    public function connection(): array
    {
        return $this->runtimeConnection;
    }
}
~~~

## Replace completely `plugins/islamdev/core/src/Tenancy/Bootstrappers/TenantDatabaseBootstrapper.php`

~~~php
<?php

namespace IslamDev\Core\Tenancy\Bootstrappers;

use Illuminate\Database\DatabaseManager as LaravelDatabaseManager;
use IslamDev\Core\Tenancy\Services\TenantDatabaseUnavailable;
use LogicException;
use PDOException;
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
        try {
            $this->tenancyDatabase->connectToTenant($tenant);
            $this->database->connection('tenant')->getPdo();
        } catch (LogicException|PDOException) {
            $this->revert();

            throw new TenantDatabaseUnavailable;
        }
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

## Replace completely `plugins/islamdev/core/src/Tenancy/Http/Middleware/HandleTenantRequests.php`

~~~php
<?php

namespace IslamDev\Core\Tenancy\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Illuminate\Routing\Router;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Session;
use IslamDev\Core\Localization\Services\LocaleContext;
use IslamDev\Core\Tenancy\Services\TenantDatabaseUnavailable;
use Stancl\Tenancy\Contracts\TenantCouldNotBeIdentifiedException;
use Stancl\Tenancy\Middleware\InitializeTenancyBySubdomain;
use Stancl\Tenancy\Resolvers\DomainTenantResolver;
use Symfony\Component\HttpFoundation\Response;

class HandleTenantRequests
{
    public function __construct(
        private Router $router,
        private LocaleContext $locales,
    ) {}

    public function handle(Request $request, Closure $next): Response
    {
        $this->locales->reset();
        $this->forgetRequestState();
        tenancy()->end();
        DomainTenantResolver::$currentDomain = null;

        try {
            $platform = config('domains.platform');
            $host = $request->getHost();

            if ($host === $platform) {
                return $next($request);
            }

            $pattern = '/\A[a-z0-9](?:[a-z0-9-]{0,61}[a-z0-9])?\.'
                .preg_quote($platform, '/').'\z/';

            if (preg_match($pattern, $host) !== 1) {
                return $this->notFound();
            }

            // Match without dispatching; only the configured Livewire endpoints may be shared.
            $route = $this->router->getRoutes()->match($request);

            if (
                $route->getDomain() !== '{tenant}.'.$platform
                && ! $route->named('tenant-aware.livewire.update', 'tenant-aware.livewire.script')
            ) {
                return $this->notFound();
            }

            return app(InitializeTenancyBySubdomain::class)->handle(
                $request,
                $next,
            );
        } catch (TenantDatabaseUnavailable $exception) {
            report($exception);

            if ($request->is('api/*') || $request->expectsJson()) {
                return response()->json(['message' => $exception->getMessage()], 500);
            }

            return response($exception->getMessage(), 500, [
                'Content-Type' => 'text/plain; charset=utf-8',
            ]);
        } catch (TenantCouldNotBeIdentifiedException) {
            return $this->notFound();
        } finally {
            try {
                tenancy()->end();
            } finally {
                try {
                    DomainTenantResolver::$currentDomain = null;
                    $this->forgetRequestState();
                } finally {
                    $this->locales->reset();
                }
            }
        }
    }

    private function forgetRequestState(): void
    {
        app('session')->forgetDrivers();
        app()->forgetInstance('session.store');
        Session::clearResolvedInstance('session');
        Auth::forgetGuards();
    }

    private function notFound(): Response
    {
        return response('Not Found', 404, [
            'Content-Type' => 'text/plain; charset=utf-8',
        ]);
    }
}
~~~

## Replace completely `plugins/islamdev/core/tests/Feature/Tenancy/Platform/TenantDatabaseServerResolverTest.php`

~~~php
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
~~~

## Replace completely `plugins/islamdev/core/tests/Feature/Tenancy/Routing/CrossServerRequestRoutingTest.php`

~~~php
<?php

use Illuminate\Database\Connection;
use Illuminate\Database\Events\ConnectionEstablished;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Exceptions;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Facades\Schema;
use IslamDev\Core\Tenancy\Models\Tenant;
use IslamDev\Core\Tenancy\Services\TenantDatabaseUnavailable;
use IslamDev\Core\Tests\Helpers\ProvisioningProbe;
use IslamDev\Core\Tests\Helpers\RequestProbe;
use IslamDev\Core\Tests\Helpers\TenantFixtures;
use Stancl\Tenancy\Database\Models\Domain;

function step38Tenant(TenantFixtures $fixtures, string $server): Tenant
{
    $label = ProvisioningProbe::label();
    expect(Domain::query()->where('domain', $label)->exists())->toBeFalse();

    $exit = Artisan::call('tenants:create-local', [
        'subdomain' => $label,
        '--server' => $server,
        '--no-interaction' => true,
    ]);
    $tenant = Domain::query()->where('domain', $label)->first()?->tenant;

    if ($tenant instanceof Tenant) {
        $fixtures->remember($tenant);
    }

    expect($exit)->toBe(0);
    expect($tenant)->toBeInstanceOf(Tenant::class);
    expect($tenant->serverId())->toBe($server);

    return $tenant;
}

function step38Restricted(
    #[SensitiveParameter] Tenant $login,
    string $server,
    string $database,
): PDO {
    [$host, $port] = match ($server) {
        'primary' => ['postgres', '5432'],
        'secondary' => [getenv('TEST_SECONDARY_DB_HOST'), getenv('TEST_SECONDARY_DB_PORT')],
        default => throw new LogicException('Unsupported fixture endpoint.'),
    };

    return new PDO(
        "pgsql:host={$host};port={$port};dbname={$database};sslmode=disable;connect_timeout=3",
        $login->tenancy_db_username,
        $login->tenancy_db_password,
        [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION],
    );
}

function step38CreatePrimaryShadow(TenantFixtures $fixtures, #[SensitiveParameter] Tenant $secondary): void
{
    require base_path('tests/bootstrap.php');

    $shadow = clone $secondary;
    $shadow->server_id = 'primary';
    $database = $shadow->tenancy_db_name;
    $role = $shadow->tenancy_db_username;
    $admin = DB::connection('provisioning');
    expect($admin->getConfig('host'))->toBe('postgres');
    expect($admin->getConfig('port'))->toEqual('5432');
    expect($admin->table('pg_database')->where('datname', $database)->exists())->toBeFalse();
    expect($admin->table('pg_roles')->where('rolname', $role)->exists())->toBeFalse();

    // Track the unused names before DDL so partial creation is cleaned up.
    // Cleanup filters the central delete by server and cannot delete the secondary registration.
    $fixtures->remember($shadow);
    $pdo = $admin->getPdo();
    $password = $pdo->quote($shadow->tenancy_db_password);
    if ($password === false) {
        throw new RuntimeException('Could not quote the fixture login password.');
    }

    $pdo->exec('CREATE ROLE "'.$role.'" LOGIN NOSUPERUSER NOCREATEDB NOCREATEROLE NOREPLICATION NOBYPASSRLS PASSWORD '.$password);
    $pdo->exec('CREATE DATABASE "'.$database.'" OWNER "'.$role.'"');
    $pdo->exec('REVOKE ALL ON DATABASE "'.$database.'" FROM PUBLIC');
}

function step38Seed(PDO $pdo, string $table, string $marker): void
{
    expect($table)->toMatch('/\Astep9_[a-f0-9]{12}\z/');
    $pdo->exec('CREATE TABLE "'.$table.'" (marker text NOT NULL)');
    $pdo->prepare('INSERT INTO "'.$table.'" (marker) VALUES (?)')->execute([$marker]);
}

function step38Routes(string $table): void
{
    $handler = function () use ($table) {
        config(['step38.controller_entered' => true]);

        $before = DB::table($table)->value('marker');
        if (request()->isMethod('POST')) {
            DB::table($table)->update(['marker' => request()->string('marker')->toString()]);
        }

        return response()->json([
            'tenant' => tenancy()->initialized ? tenancy()->tenant->getTenantKey() : null,
            'database' => DB::selectOne('SELECT current_database() AS name')->name,
            'login' => DB::selectOne('SELECT current_user AS name')->name,
            'before' => $before,
            'after' => DB::table($table)->value('marker'),
        ]);
    };

    Route::domain(config('domains.platform'))->match(['GET', 'POST'], '/__step38/marker', $handler);
    Route::domain('{tenant}.'.config('domains.platform'))->match(['GET', 'POST'], '/__step38/marker', $handler);
}

function step38AssertCentral(): void
{
    RequestProbe::assertCentral();
    expect(config('database.connections.tenant'))->toBeNull();
    expect(DB::getConnections())->not->toHaveKey('tenant');
}

function step38AssertDenied(#[SensitiveParameter] Tenant $login, string $database): void
{
    try {
        step38Restricted($login, 'primary', $database);
    } catch (PDOException $exception) {
        expect(str_contains($exception->getMessage(), 'permission denied for database'))->toBeTrue();

        return;
    }

    throw new RuntimeException('A restricted fixture login connected to another tenant database.');
}

it('routes consecutive primary secondary and central requests to their own databases', function () {
    $primary = step38Tenant($this->tenantFixtures, 'primary');
    $secondary = step38Tenant($this->tenantFixtures, 'secondary');
    step38CreatePrimaryShadow($this->tenantFixtures, $secondary);
    expect(config('tenant_servers.default'))->toBe('primary');

    $table = RequestProbe::table();
    step38Routes($table);
    $primaryPdo = step38Restricted($primary, 'primary', $primary->tenancy_db_name);
    $secondaryPdo = step38Restricted($secondary, 'secondary', $secondary->tenancy_db_name);
    $shadowPdo = step38Restricted($secondary, 'primary', $secondary->tenancy_db_name);
    $centralPdo = ProvisioningProbe::connect();

    $connections = [];
    Event::listen(ConnectionEstablished::class, function (ConnectionEstablished $event) use (&$connections): void {
        if ($event->connection->getName() === 'tenant') {
            $connections[] = $event->connection;
        }
    });

    try {
        step38Seed($centralPdo, $table, 'central');
        step38Seed($primaryPdo, $table, 'primary');
        step38Seed($secondaryPdo, $table, 'secondary');
        step38Seed($shadowPdo, $table, 'shadow');

        foreach ([
            [$primary, 'primary', $primary->tenancy_db_name, $primary->tenancy_db_username],
            [$secondary, 'secondary', $secondary->tenancy_db_name, $secondary->tenancy_db_username],
            [null, 'central', config('database.connections.central.database'), config('database.connections.central.username')],
        ] as [$tenant, $marker, $database, $login]) {
            $this->postJson(RequestProbe::url('/__step38/marker', $tenant), ['marker' => $marker.'-written'])
                ->assertOk()
                ->assertJsonPath('tenant', $tenant?->id)
                ->assertJsonPath('database', $database)
                ->assertJsonPath('login', $login)
                ->assertJsonPath('before', $marker)
                ->assertJsonPath('after', $marker.'-written');

            step38AssertCentral();
        }

        foreach ([
            [$primaryPdo, 'primary-written'],
            [$secondaryPdo, 'secondary-written'],
            [$centralPdo, 'central-written'],
            [$shadowPdo, 'shadow'],
        ] as [$pdo, $marker]) {
            expect($pdo->query('SELECT marker FROM "'.$table.'"')->fetchColumn())->toBe($marker);
        }

        expect($connections)->toHaveCount(2);
        expect($connections[0])->not->toBe($connections[1]);

        foreach ($connections as $connection) {
            expect($connection)->toBeInstanceOf(Connection::class);
            expect($connection->getRawPdo())->toBeNull();
            expect($connection->getRawReadPdo())->toBeNull();
        }

        step38AssertDenied($primary, $secondary->tenancy_db_name);
        step38AssertDenied($secondary, $primary->tenancy_db_name);
    } finally {
        RequestProbe::dropCentralTable($table);
    }
});

it('routes a historical primary tenant after placement backfill with a secondary default', function () {
    $tenant = step38Tenant($this->tenantFixtures, 'primary');
    $url = RequestProbe::url('/__step38/marker', $tenant);
    $table = RequestProbe::table();
    step38Seed(step38Restricted($tenant, 'primary', $tenant->tenancy_db_name), $table, 'historical');
    step38Routes($table);

    $migration = require base_path('plugins/islamdev/core/database/migrations/central/2026_11_22_000031_add_server_assignment_to_tenants_table.php');
    $central = DB::connection('central');
    $default = config('tenant_servers.default');
    expect($central->transactionLevel())->toBe(0);
    $central->beginTransaction();

    try {
        $migration->down();
        expect(Schema::connection('central')->hasColumn('tenants', 'server_id'))->toBeFalse();
        config(['tenant_servers.default' => 'secondary']);
        $migration->up();

        expect($central->table('tenants')->where('id', $tenant->id)->value('server_id'))->toBe('primary');
        $this->getJson($url)
            ->assertOk()
            ->assertJsonPath('tenant', $tenant->id)
            ->assertJsonPath('database', $tenant->tenancy_db_name)
            ->assertJsonPath('login', $tenant->tenancy_db_username)
            ->assertJsonPath('before', 'historical');
        step38AssertCentral();
    } finally {
        $central->rollBack(0);
        config(['tenant_servers.default' => $default]);
    }
});

it('fails a bad secondary assignment before dispatch without opening an alternate connection', function (
    string $fault,
    array $expectedConnections,
) {
    $tenant = step38Tenant($this->tenantFixtures, 'secondary');
    $url = RequestProbe::url('/__step38/marker', $tenant);
    $table = RequestProbe::table();
    step38Seed(step38Restricted($tenant, 'secondary', $tenant->tenancy_db_name), $table, 'recovered');
    step38Routes($table);
    $registry = config('tenant_servers');
    $broken = $registry;
    match ($fault) {
        'unknown' => $broken['servers'] = array_diff_key($broken['servers'], ['secondary' => true]),
        'invalid' => $broken['servers']['secondary']['host'] = 'invalid host',
        'unavailable' => $broken['servers']['secondary'] = array_replace(
            $broken['servers']['secondary'],
            ['host' => '127.0.0.1', 'port' => 1],
        ),
    };

    $connections = [];
    Event::listen(ConnectionEstablished::class, function (ConnectionEstablished $event) use (&$connections): void {
        if ($event->connection->getName() !== 'central') {
            $connections[] = [
                $event->connection->getName(),
                $event->connection->getConfig('host'),
                $event->connection->getConfig('port'),
            ];
        }
    });
    Exceptions::fake();

    try {
        config(['tenant_servers' => $broken, 'step38.controller_entered' => false]);
        $this->getJson($url)->assertInternalServerError()
            ->assertExactJson(['message' => 'The assigned tenant database is unavailable.']);
        Exceptions::assertReported(TenantDatabaseUnavailable::class);
        expect(config('step38.controller_entered'))->toBeFalse();
        expect($connections)->toBe($expectedConnections);
        step38AssertCentral();
    } finally {
        config(['tenant_servers' => $registry]);
    }

    $this->getJson($url)->assertOk()->assertJsonPath('before', 'recovered');
    step38AssertCentral();
})->with([
    'unknown server' => ['unknown', []],
    'invalid endpoint' => ['invalid', []],
    'unavailable endpoint' => ['unavailable', [['tenant', '127.0.0.1', 1]]],
]);
~~~

## Replace completely `plugins/islamdev/core/tests/Feature/Tenancy/Routing/RequestIsolationTest.php`

~~~php
<?php

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Exceptions;
use IslamDev\Core\Tenancy\Services\TenantDatabaseUnavailable;
use IslamDev\Core\Tests\Helpers\RequestProbe as Probe;

it('isolates consecutive A B and platform requests in the same application', function () {
    $a = $this->tenantFixtures->create();
    $b = $this->tenantFixtures->create();
    $table = Probe::table();
    Probe::routes($table);
    $ids = [$a->id, $b->id];
    sort($ids);
    try {
        Probe::seed($table, 'central');
        Probe::seed($table, 'tenant-a', $a);
        Probe::seed($table, 'tenant-b', $b);
        foreach ([[$a, 'tenant-a'], [$b, 'tenant-b'], [null, 'central'], [$a, 'tenant-a']] as [$tenant, $marker]) {
            $this->getJson(Probe::url('/__step9/context', $tenant))
                ->assertOk()
                ->assertJsonPath('tenant', $tenant?->id)
                ->assertJsonPath('database', $tenant?->tenancy_db_name ?? config('database.connections.central.database'))
                ->assertJsonPath('marker', $marker)
                ->assertJsonPath('user_connection', $tenant === null ? 'central' : 'tenant')
                ->assertJsonPath('registry_connection', 'central')
                ->assertJsonPath('domain_connection', 'central')
                ->assertJsonPath('registry_ids', $ids);
            Probe::assertCentral();
        }
    } finally {
        Probe::dropCentralTable($table);
    }
});

it('restores central context after a tenant controller throws', function () {
    $tenant = $this->tenantFixtures->create();
    $table = Probe::table();
    Probe::routes($table);
    Exceptions::fake();
    try {
        Probe::seed($table, 'central');
        $this->getJson(Probe::url('/__step9/throw', $tenant))->assertInternalServerError();
        Exceptions::assertReported(fn (RuntimeException $exception): bool => $exception->getMessage() === 'Intentional Step 9 controller failure');
        Probe::assertCentral();
        $this->getJson(Probe::url('/__step9/context'))->assertOk()->assertJsonPath('marker', 'central');
        Probe::assertCentral();
    } finally {
        Probe::dropCentralTable($table);
    }
});

it('fails before the controller on broken tenant credentials and recovers for the next request', function (string $password) {
    $broken = $this->tenantFixtures->create();
    $healthy = $this->tenantFixtures->create();
    $original = $broken->tenancy_db_password;
    $table = Probe::table();
    Probe::routes($table);
    Exceptions::fake();
    try {
        Probe::seed($table, 'central');
        Probe::seed($table, 'healthy', $healthy);
        DB::connection('central')->table('tenants')->where('id', $broken->id)->update(['tenancy_db_password' => $password]);
        config(['step9.controller_entered' => false]);
        $this->getJson(Probe::url('/__step9/context', $broken))->assertInternalServerError();
        expect(config('step9.controller_entered'))->toBeFalse();
        Exceptions::assertReported(TenantDatabaseUnavailable::class);
        Probe::assertCentral();
        $this->getJson(Probe::url('/__step9/context', $healthy))->assertOk()->assertJsonPath('marker', 'healthy');
        Probe::assertCentral();
        $this->getJson(Probe::url('/__step9/context'))->assertOk()->assertJsonPath('marker', 'central');
        Probe::assertCentral();
    } finally {
        DB::connection('central')->table('tenants')->where('id', $broken->id)->update(['tenancy_db_password' => $original]);
        Probe::dropCentralTable($table);
    }
})->with(['missing password' => '', 'invalid password' => 'step9-wrong-password']);
~~~

## Replace completely `plugins/islamdev/core/tests/Helpers/core-routing-boot.php`

~~~php
<?php

declare(strict_types=1);

use Illuminate\Contracts\Console\Kernel as ConsoleKernel;
use Illuminate\Contracts\Http\Kernel as HttpKernel;
use Illuminate\Filesystem\Filesystem;
use Illuminate\Foundation\Application;
use Illuminate\Foundation\Bootstrap\RegisterProviders;
use Illuminate\Foundation\Console\RouteCacheCommand;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Exceptions;
use Illuminate\Support\Facades\Facade;
use Illuminate\Testing\TestResponse;
use IslamDev\Core\Tenancy\Models\Tenant;
use IslamDev\Core\Tenancy\Services\TenantDatabaseUnavailable;
use IslamDev\Core\Tests\Fixtures\RoutingPackage\src\RoutingFixtureProvider;
use IslamDev\Core\Tests\Helpers\RequestProbe;
use PHPUnit\Framework\Assert;
use Stancl\Tenancy\Tenancy;

require dirname(__DIR__).'/bootstrap.php';

$mode = $argv[1] ?? '';
$cache = getenv('APP_ROUTES_CACHE');
if (
    ! in_array($mode, ['uncached', 'cache', 'cached'], true)
    || ! is_string($cache)
    || preg_match('#\A/work/core-routing-[a-f0-9]{24}/routes\.php\z#', $cache) !== 1
) {
    throw new RuntimeException('Unsafe routing probe arguments.');
}

function step20Application(): Application
{
    $application = require dirname(__DIR__, 5).'/bootstrap/app.php';
    $application->afterBootstrapping(RegisterProviders::class, function (Application $app): void {
        $app->register(RoutingFixtureProvider::class);
    });
    $application->make(ConsoleKernel::class)->bootstrap();

    return $application;
}

$app = step20Application();
RequestProbe::assertCentral();

if ($mode === 'cache') {
    Assert::assertFileDoesNotExist($cache);
    $command = new class(new Filesystem) extends RouteCacheCommand
    {
        protected function getFreshApplication(): Application
        {
            $application = step20Application();
            Assert::assertFalse($application->make(Tenancy::class)->initialized);
            Facade::clearResolvedInstances();
            Facade::setFacadeApplication($this->laravel);

            return $application;
        }
    };
    $kernel = $app->make(ConsoleKernel::class);
    $kernel->registerCommand($command);
    Assert::assertSame(0, $kernel->call('route:cache', ['--no-interaction' => true]), $kernel->output());
    Assert::assertFileExists($cache);
    echo json_encode(['cache_created' => true], JSON_THROW_ON_ERROR).PHP_EOL;
    exit(0);
}

Assert::assertSame($mode === 'cached', $app->routesAreCached());
$ids = array_slice($argv, 2);
Assert::assertCount(2, $ids);
$a = Tenant::query()->findOrFail($ids[0]);
$b = Tenant::query()->findOrFail($ids[1]);
Assert::assertNotSame($a->id, $b->id);
$centralDatabase = config('database.connections.central.database');
$registryCount = Tenant::query()->count();
$routes = $app->make('router')->getRoutes();
$manifest = [];
foreach ([
    'platform.home',
    'tenant.home',
    'routing-fixture.platform.context',
    'routing-fixture.tenant.context',
    'tenant-aware.livewire.update',
    'tenant-aware.livewire.script',
] as $name) {
    $matches = array_values(array_filter($routes->getRoutes(), fn ($route): bool => $route->getName() === $name));
    Assert::assertCount(1, $matches, $name);
    $manifest[$name] = [$matches[0]->uri(), $matches[0]->getDomain(), $matches[0]->methods()];
}
Assert::assertSame(config('domains.platform'), parse_url(route('routing-fixture.platform.context'), PHP_URL_HOST));
Assert::assertSame('/__step20/context', parse_url(route('routing-fixture.platform.context'), PHP_URL_PATH));
$tenantUrl = route('routing-fixture.tenant.context', ['tenant' => $a->domains()->value('domain')]);
Assert::assertSame($a->domains()->value('domain').'.'.config('domains.platform'), parse_url($tenantUrl, PHP_URL_HOST));
Assert::assertSame('/__step20/context', parse_url($tenantUrl, PHP_URL_PATH));

$http = $app->make(HttpKernel::class);
$visit = function (string $url) use ($http): TestResponse {
    $request = Request::create($url, 'GET', server: ['HTTP_ACCEPT' => 'application/json']);
    $response = $http->handle($request);
    $http->terminate($request, $response);
    RequestProbe::assertCentral();
    Assert::assertNull(tenancy()->getBootstrappersUsing);

    return TestResponse::fromBaseResponse($response);
};

$results = [];
foreach (['a' => $a, 'b' => $b, 'platform' => null, 'a-again' => $a] as $label => $tenant) {
    $response = $visit(RequestProbe::url('/__step20/context', $tenant));
    $response->assertOk()->assertExactJson([
        'route' => $tenant === null ? 'routing-fixture.platform.context' : 'routing-fixture.tenant.context',
        'tenant' => $tenant?->id,
        'database' => $tenant?->tenancy_db_name ?? $centralDatabase,
        'registry_connection' => 'central',
        'domain_connection' => 'central',
        'registry_count' => $registryCount,
    ]);
    $results[$label] = $response->json();
    $home = $visit(RequestProbe::url('/', $tenant))->assertOk();
    if ($tenant !== null) {
        $home->assertSee((string) $tenant->id);
    }
}

$platform = config('domains.platform');
$visit('http://missing-'.bin2hex(random_bytes(6)).'.'.$platform.'/__step20/context')->assertNotFound();
$visit('http://nested.invalid.'.$platform.'/__step20/context')->assertNotFound();
$visit(RequestProbe::url('/admin/login', $a))->assertNotFound();

$original = $a->tenancy_db_password;
Exceptions::fake();
try {
    foreach (['', 'step20-invalid-password'] as $password) {
        DB::connection('central')->table('tenants')->where('id', $a->id)->update(['tenancy_db_password' => $password]);
        config(['step20.controller_entered' => false]);
        $visit(RequestProbe::url('/__step20/context', $a))->assertInternalServerError();
        Assert::assertFalse(config('step20.controller_entered'));
        Exceptions::assertReported(TenantDatabaseUnavailable::class);
        $visit(RequestProbe::url('/__step20/context', $b))->assertOk()
            ->assertJsonPath('tenant', $b->id)->assertJsonPath('database', $b->tenancy_db_name);
        $visit(RequestProbe::url('/__step20/context'))->assertOk()
            ->assertJsonPath('tenant', null)->assertJsonPath('database', $centralDatabase);
    }
} finally {
    DB::connection('central')->table('tenants')->where('id', $a->id)->update(['tenancy_db_password' => $original]);
}
$visit(RequestProbe::url('/__step20/context', $a))->assertOk()->assertJsonPath('tenant', $a->id);
echo json_encode(['manifest' => $manifest, 'requests' => $results, 'recovered' => true], JSON_THROW_ON_ERROR).PHP_EOL;
~~~

## Replace completely `plugins/islamdev/core/tests/Feature/Tenancy/ServerAwareMaintenanceTest.php`

~~~php
<?php

use Illuminate\Console\Command;
use Illuminate\Database\Connection;
use Illuminate\Database\Events\ConnectionEstablished;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use IslamDev\Core\Tenancy\Models\Tenant;
use IslamDev\Core\Tenancy\Services\TenantDatabaseUnavailable;
use IslamDev\Core\Tenancy\Services\TenantProvisioner;
use IslamDev\Core\Tenancy\Services\TenantProvisioningFailed;
use IslamDev\Core\Tests\Helpers\ProvisioningProbe;
use IslamDev\Core\Tests\Helpers\TenantFixtures;
use IslamDev\Core\Tests\Helpers\TenantMigrationScopeProbe;
use Stancl\Tenancy\Database\Models\Domain;
use Stancl\Tenancy\Events\MigratingDatabase;
use Stancl\Tenancy\Events\RollingBackDatabase;

/** @return array{Tenant, string} */
function step40Tenant(TenantFixtures $fixtures, string $server): array
{
    $label = ProvisioningProbe::label();
    expect(Domain::query()->where('domain', $label)->exists())->toBeFalse();
    $exit = Artisan::call('tenants:create-local', [
        'subdomain' => $label,
        '--server' => $server,
        '--no-interaction' => true,
    ]);
    $tenant = Domain::query()->where('domain', $label)->first()?->tenant;

    if ($tenant instanceof Tenant) {
        $fixtures->remember($tenant);
    }

    expect($exit)->toBe(0);
    expect($tenant)->toBeInstanceOf(Tenant::class);
    expect($tenant->serverId())->toBe($server);

    return [$tenant, $label];
}

function step40Restricted(#[SensitiveParameter] Tenant $tenant, string $server): PDO
{
    [$host, $port] = match ($server) {
        'primary' => ['postgres', '5432'],
        'secondary' => [getenv('TEST_SECONDARY_DB_HOST'), getenv('TEST_SECONDARY_DB_PORT')],
        default => throw new LogicException('Unsupported maintenance fixture server.'),
    };

    return new PDO(
        "pgsql:host={$host};port={$port};dbname={$tenant->tenancy_db_name};sslmode=disable;connect_timeout=3",
        $tenant->tenancy_db_username,
        $tenant->tenancy_db_password,
        [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION],
    );
}

function step40SecondaryAdministrator(): PDO
{
    require base_path('tests/bootstrap.php');

    return new PDO(
        'pgsql:host='.getenv('TEST_SECONDARY_DB_HOST').';port='.getenv('TEST_SECONDARY_DB_PORT').';dbname=postgres;sslmode=disable;connect_timeout=3',
        getenv('TEST_SECONDARY_DB_USERNAME'),
        getenv('TEST_SECONDARY_DB_PASSWORD'),
        [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION],
    );
}

function step40Owner(PDO $connection, string $table): ?string
{
    $query = $connection->prepare('SELECT tableowner FROM pg_tables WHERE schemaname = ? AND tablename = ?');
    $query->execute(['public', $table]);
    $owner = $query->fetchColumn();

    return $owner === false ? null : $owner;
}

function step40Recorded(PDO $connection, string $migration): bool
{
    $query = $connection->prepare('SELECT 1 FROM migrations WHERE migration = ?');
    $query->execute([$migration]);

    return $query->fetchColumn() !== false;
}

function step40AssertCaller(?Tenant $caller): void
{
    expect(tenancy()->initialized)->toBe($caller !== null);
    expect(tenancy()->tenant?->getTenantKey())->toBe($caller?->getTenantKey());
    expect(DB::getDefaultConnection())->toBe($caller === null ? 'central' : 'tenant');
    expect(DB::selectOne('SELECT current_database() AS name')->name)
        ->toBe($caller?->tenancy_db_name ?? config('database.connections.central.database'));

    if ($caller === null) {
        expect(config('database.connections.tenant'))->toBeNull();
        expect(DB::getConnections())->not->toHaveKey('tenant');
    }
}

it('uses the complete eligible path set on each assigned server and keeps central migrations separate', function () {
    $probe = new TenantMigrationScopeProbe;

    try {
        [$primary, $primaryLabel] = step40Tenant($this->tenantFixtures, 'primary');
        [$secondary, $secondaryLabel] = step40Tenant($this->tenantFixtures, 'secondary');
        $probe->resolver->additionalByTenant[(string) $secondary->id] = [$probe->path('eligible')];

        $probe->migration('core', 'shared');
        $probe->migration('eligible', 'extra');
        $probe->migration('ineligible', 'excluded');
        $probe->migration('central', 'platform');
        $primaryPdo = step40Restricted($primary, 'primary');
        $secondaryPdo = step40Restricted($secondary, 'secondary');
        $central = $probe->centralConnection();
        $centralPdo = DB::connection($central)->getPdo();
        $provisioner = app(TenantProvisioner::class);

        expect(Artisan::call('migrate', [
            '--database' => $central,
            '--path' => [$probe->path('central')],
            '--realpath' => true,
            '--force' => true,
            '--no-interaction' => true,
        ]))->toBe(Command::SUCCESS);
        expect(step40Owner($centralPdo, $probe->table('platform')))->toBe('crownfalcon_test_app');
        expect(step40Recorded($centralPdo, $probe->identity('platform')))->toBeTrue();

        // Apply the shared path first so the second directory is the only pending path for B.
        $extraPaths = $probe->resolver->additionalByTenant[(string) $secondary->id];
        unset($probe->resolver->additionalByTenant[(string) $secondary->id]);
        expect($probe->command('tenants:migrate', $secondary))->toBe(Command::SUCCESS);
        $probe->resolver->additionalByTenant[(string) $secondary->id] = $extraPaths;

        expect(step40Recorded($secondaryPdo, $probe->identity('shared')))->toBeTrue();
        expect(step40Recorded($secondaryPdo, $probe->identity('extra')))->toBeFalse();
        expect(fn () => $provisioner->provision($secondaryLabel))
            ->toThrow(TenantProvisioningFailed::class, 'existing tenant health check');
        ProvisioningProbe::assertCentralAndUnlocked($secondaryLabel);

        tenancy()->initialize($primary);
        expect($probe->command('tenants:migrate', $secondary))->toBe(Command::SUCCESS);
        step40AssertCaller($primary);
        tenancy()->end();

        expect(step40Owner($secondaryPdo, $probe->table('shared')))->toBe($secondary->tenancy_db_username);
        expect(step40Owner($secondaryPdo, $probe->table('extra')))->toBe($secondary->tenancy_db_username);
        expect(step40Recorded($secondaryPdo, $probe->identity('extra')))->toBeTrue();
        expect(step40Owner($primaryPdo, $probe->table('shared')))->toBeNull();
        expect(step40Owner($primaryPdo, $probe->table('extra')))->toBeNull();
        expect($provisioner->provision($secondaryLabel)->created)->toBeFalse();

        expect(fn () => $provisioner->provision($primaryLabel))
            ->toThrow(TenantProvisioningFailed::class, 'existing tenant health check');
        expect($probe->command('tenants:migrate', $primary))->toBe(Command::SUCCESS);
        step40AssertCaller(null);
        expect($provisioner->provision($primaryLabel)->created)->toBeFalse();

        expect(step40Owner($primaryPdo, $probe->table('shared')))->toBe($primary->tenancy_db_username);
        expect(step40Recorded($primaryPdo, $probe->identity('shared')))->toBeTrue();
        expect(step40Recorded($primaryPdo, $probe->identity('extra')))->toBeFalse();
        expect(step40Recorded($centralPdo, $probe->identity('shared')))->toBeFalse();
        expect(step40Recorded($centralPdo, $probe->identity('extra')))->toBeFalse();

        foreach ([$primaryPdo, $secondaryPdo, $centralPdo] as $connection) {
            expect(step40Owner($connection, $probe->table('excluded')))->toBeNull();
            expect(step40Recorded($connection, $probe->identity('excluded')))->toBeFalse();
        }

        foreach ([$primaryPdo, $secondaryPdo] as $connection) {
            expect(step40Owner($connection, $probe->table('platform')))->toBeNull();
            expect(step40Recorded($connection, $probe->identity('platform')))->toBeFalse();
        }

        expect(step40Owner($centralPdo, $probe->table('shared')))->toBeNull();
        expect(step40Owner($centralPdo, $probe->table('extra')))->toBeNull();
        expect(step40Owner($primaryPdo, $probe->table('extra')))->toBeNull();
        ProvisioningProbe::assertCentralAndUnlocked($primaryLabel);
    } finally {
        unset($connection, $primaryPdo, $secondaryPdo, $centralPdo);
        $probe->cleanup();
    }
});

it('rejects empty selection before attempting tenant maintenance', function (string $command) {
    $probe = new TenantMigrationScopeProbe;

    try {
        [$tenant] = step40Tenant($this->tenantFixtures, 'secondary');
        $before = $probe->snapshot($tenant);
        $probe->migration('core', 'pending');

        Event::fake([MigratingDatabase::class, RollingBackDatabase::class]);
        expect(Artisan::call($command, ['--no-interaction' => true]))->toBe(Command::INVALID);
        expect(Artisan::output())->toContain('Supply at least one tenant ID with --tenants.');
        Event::assertNotDispatched(MigratingDatabase::class);
        Event::assertNotDispatched(RollingBackDatabase::class);
        step40AssertCaller(null);
        expect($probe->snapshot($tenant))->toBe($before);
    } finally {
        $probe->cleanup();
    }
})->with(['tenants:migrate', 'tenants:rollback', 'tenants:migrate-fresh']);

it('refuses failed maintenance without fallback and restores the caller', function (string $fault, bool $tenantCaller) {
    $probe = new TenantMigrationScopeProbe;
    $registry = config('tenant_servers');
    $connectRevoked = false;

    try {
        [$primary] = step40Tenant($this->tenantFixtures, 'primary');
        [$secondary, $label] = step40Tenant($this->tenantFixtures, 'secondary');
        $caller = $tenantCaller ? $primary : null;
        $primaryPdo = step40Restricted($primary, 'primary');
        $secondaryPdo = step40Restricted($secondary, 'secondary');
        $probe->migration('core', 'pending');
        $database = $secondary->tenancy_db_name;
        $role = $secondary->tenancy_db_username;
        expect($database)->toMatch('/\Acf_t_[a-f0-9]{32}\z/');
        expect($role)->toMatch('/\Acf_u_[a-f0-9]{32}\z/');

        if ($fault === 'unknown') {
            $broken = $registry;
            unset($broken['servers']['secondary']);
            config(['tenant_servers' => $broken]);
        } else {
            $administrator = step40SecondaryAdministrator();
            $administrator->exec('REVOKE CONNECT ON DATABASE "'.$database.'" FROM "'.$role.'"');
            $connectRevoked = true;
            $privilege = $administrator->prepare("SELECT has_database_privilege(?, ?, 'CONNECT')");
            $privilege->execute([$role, $database]);
            expect($privilege->fetchColumn())->toBeFalse();
        }

        if ($caller !== null) {
            tenancy()->initialize($caller);
            step40AssertCaller($caller);
        }

        $opened = [];
        Event::listen(ConnectionEstablished::class, function (ConnectionEstablished $event) use (&$opened): void {
            if (in_array($event->connection->getName(), ['tenant', 'provisioning_admin', 'provisioning_restricted'], true)) {
                $opened[] = $event->connection;
            }
        });

        expect(fn () => $probe->command('tenants:migrate', $secondary))
            ->toThrow(TenantDatabaseUnavailable::class, 'The assigned tenant database is unavailable.');

        if ($caller !== null) {
            $restored = array_pop($opened);
            expect($restored?->getConfig('database'))->toBe($caller->tenancy_db_name);
        }

        expect(array_map(static fn (Connection $connection): string => $connection->getName(), $opened))
            ->toBe($fault === 'unknown' ? [] : ['tenant']);
        foreach ($opened as $connection) {
            expect($connection->getConfig('host'))->toBe(getenv('TEST_SECONDARY_DB_HOST'));
            expect($connection->getRawPdo())->toBeNull();
        }

        step40AssertCaller($caller);
        tenancy()->end();
        $opened = [];

        $phase = $fault === 'unknown' ? 'configuration' : 'existing tenant health check';
        expect(fn () => app(TenantProvisioner::class)->provision($label))
            ->toThrow(TenantProvisioningFailed::class, $phase);
        expect(array_map(static fn (Connection $connection): string => $connection->getName(), $opened))
            ->toBe($fault === 'unknown' ? [] : ['provisioning_admin', 'provisioning_restricted']);
        foreach ($opened as $connection) {
            expect($connection->getConfig('host'))->toBe(getenv('TEST_SECONDARY_DB_HOST'));
            expect($connection->getRawPdo())->toBeNull();
        }

        step40AssertCaller(null);
        ProvisioningProbe::assertCentralAndUnlocked($label);
        expect(step40Owner($primaryPdo, $probe->table('pending')))->toBeNull();
        expect(step40Owner($secondaryPdo, $probe->table('pending')))->toBeNull();
        expect(step40Recorded($primaryPdo, $probe->identity('pending')))->toBeFalse();
        expect(step40Recorded($secondaryPdo, $probe->identity('pending')))->toBeFalse();

        if ($connectRevoked) {
            $administrator->exec('GRANT CONNECT ON DATABASE "'.$database.'" TO "'.$role.'"');
            $connectRevoked = false;
        }
        config(['tenant_servers' => $registry]);

        expect($probe->command('tenants:migrate', $secondary))->toBe(Command::SUCCESS);
        expect(app(TenantProvisioner::class)->provision($label)->created)->toBeFalse();
        expect(step40Owner($secondaryPdo, $probe->table('pending')))->toBe($secondary->tenancy_db_username);
        expect(step40Owner($primaryPdo, $probe->table('pending')))->toBeNull();
        step40AssertCaller(null);
    } finally {
        config(['tenant_servers' => $registry]);
        try {
            if ($connectRevoked) {
                $administrator->exec('GRANT CONNECT ON DATABASE "'.$database.'" TO "'.$role.'"');
            }
        } finally {
            unset($primaryPdo, $secondaryPdo, $administrator);
            $probe->cleanup();
        }
    }
})->with([
    'unknown placement from central' => ['unknown', false],
    'unknown placement from primary' => ['unknown', true],
    'revoked connect from central' => ['privileges', false],
    'revoked connect from primary' => ['privileges', true],
]);
~~~

## Update `CODEBASE_MAP.json`

Add this entry to the top-level object.

~~~json
{
  "plugins/islamdev/core/src/Tenancy/Services/TenantDatabaseUnavailable.php": {
    "summary": "Carries a caller-safe failure for connection or configuration errors during assigned tenant database initialization.",
    "namespace": "IslamDev\\Core\\Tenancy\\Services",
    "classes": [
      {
        "name": "TenantDatabaseUnavailable",
        "kind": "class",
        "final": true,
        "extends": "RuntimeException",
        "methods": [
          {"name": "__construct", "visibility": "public"}
        ]
      }
    ]
  }
}
~~~

Update the existing summaries for these paths and preserve their declaration metadata.

| Path | Summary |
| --- | --- |
| `plugins/islamdev/core/src/Tenancy/Bootstrappers/TenantDatabaseBootstrapper.php` | Opens the assigned tenant connection during initialization and purges tenant connections on failure and teardown. |
| `plugins/islamdev/core/src/Tenancy/Services/TenantDatabaseServerResolver.php` | Validates configured PostgreSQL servers and returns assigned endpoint and administrator settings with a bounded connection timeout. |
| `plugins/islamdev/core/src/Tenancy/Http/Middleware/HandleTenantRequests.php` | Routes and isolates tenant requests and renders a fixed response when tenant database initialization fails. |

The existing standalone routing helper is an index gap. Add its file entry because this step updates its failure contract.

~~~json
{
  "plugins/islamdev/core/tests/Helpers/core-routing-boot.php": {
    "summary": "Runs isolated Core boot and routing checks in a separate Laravel process, including safe tenant database failures and request recovery."
  }
}
~~~

~~~bash
python3 - <<'PYTHON'
import json
from pathlib import Path, PurePosixPath

def unique(pairs):
    result = {}
    for key, value in pairs:
        assert key not in result, key
        result[key] = value
    return result

entries = json.loads(Path("CODEBASE_MAP.json").read_text(), object_pairs_hook=unique)
assert isinstance(entries, dict)
for key, metadata in entries.items():
    path = PurePosixPath(key)
    assert key == path.as_posix() and not path.is_absolute(), key
    assert ".." not in path.parts and chr(92) not in key, key
    assert Path(key).is_file() and isinstance(metadata, dict), key
PYTHON
~~~

## Format and build

From the repository root, use PHP 8.4, installed Composer dependencies, Node, Docker Compose, and the local environment file.

~~~bash
vendor/bin/pint --dirty --format agent
vendor/bin/pint --format agent plugins/islamdev/core/src/Tenancy/Services/TenantDatabaseUnavailable.php
php -l plugins/islamdev/core/src/Tenancy/Services/TenantDatabaseUnavailable.php
git diff --check
npm ci
npm run build
~~~

## Prepare the temporary outage check

Back up the existing playground in the shell you will use for verification.

~~~bash
export step43_playground_backup="$(mktemp -t crownfalcon-step43-playground.XXXXXXXX)"
cp -p playground.php "${step43_playground_backup:?}"
cmp playground.php "$step43_playground_backup"
printf 'Playground backup %s\n' "$step43_playground_backup"
~~~

### Temporarily replace `playground.php` completely

The probe uses the running stack after secondary is stopped. The job sequence has a secondary attempt followed by a primary attempt in the same worker process. The project cleanup removes the temporary tenants, queues, and journal.

~~~php
<?php

declare(strict_types=1);

use Illuminate\Contracts\Console\Kernel;
use Illuminate\Database\Events\ConnectionEstablished;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Queue;
use IslamDev\Core\Tenancy\Models\Tenant;
use IslamDev\Core\Tenancy\Services\TenantDatabaseUnavailable;
use IslamDev\Core\Tests\Helpers\LocaleLifecycleProbeJob;
use PHPUnit\Framework\Assert;
use Stancl\Tenancy\Database\Models\Domain;
use Symfony\Component\Process\Process;
use Tests\Support\NginxProbe;

require __DIR__.'/tests/bootstrap.php';

$app = require __DIR__.'/bootstrap/app.php';
$app->make(Kernel::class)->bootstrap();

function step43Create(string $label, string $server): int
{
    return Artisan::call('tenants:create-local', [
        'subdomain' => $label,
        '--server' => $server,
        '--no-interaction' => true,
    ]);
}

function step43Tenant(string $label): Tenant
{
    $tenant = Domain::query()->where('domain', $label)->first()?->tenant;
    Assert::assertInstanceOf(Tenant::class, $tenant);

    return $tenant;
}

function step43Request(string $label, Tenant $tenant): void
{
    $response = NginxProbe::request($label.'.'.config('domains.platform'), '/test/context');
    Assert::assertSame(200, $response->status());
    Assert::assertSame($tenant->id, $response->json('tenant_id'));
    Assert::assertSame($tenant->tenancy_db_name, $response->json('database'));
}

try {
    [, $phase, $token] = $argv;
    Assert::assertMatchesRegularExpression('/\A[a-f0-9]{12}\z/', $token);
    $primaryLabel = 'step43-'.$token.'-a';
    $secondaryLabel = 'step43-'.$token.'-b';
    $retryLabel = 'step43-'.$token.'-retry';
    $run = 'locale12_'.$token;

    if ($phase === 'prepare') {
        NginxProbe::ready();
        foreach ([$primaryLabel => 'primary', $secondaryLabel => 'secondary'] as $label => $server) {
            Assert::assertFalse(Domain::query()->where('domain', $label)->exists());
            Assert::assertSame(0, step43Create($label, $server));
            step43Request($label, step43Tenant($label));
        }
        foreach ([$secondaryLabel, $primaryLabel] as $index => $label) {
            $tenant = step43Tenant($label);
            $tenant->run(fn () => Queue::connection('tenant')->push(
                new LocaleLifecycleProbeJob($run, $index + 1, $tenant->id, 'ar'),
                '',
                $run,
            ));
        }

        echo "PASS: healthy endpoints and both queued jobs prepared\n";
        exit(0);
    }

    $primary = step43Tenant($primaryLabel);
    $secondary = step43Tenant($secondaryLabel);

    if ($phase === 'outage') {
        $response = NginxProbe::request($secondaryLabel.'.'.config('domains.platform'), '/test/context');
        Assert::assertSame(500, $response->status());
        Assert::assertSame('The assigned tenant database is unavailable.', $response->body());
        step43Request($primaryLabel, $primary);

        $hosts = [];
        Event::listen(ConnectionEstablished::class, function (ConnectionEstablished $event) use (&$hosts): void {
            if ($event->connection->getName() === 'provisioning_admin') {
                $hosts[] = $event->connection->getConfig('host');
            }
        });
        Assert::assertNotSame(0, step43Create($retryLabel, 'secondary'));
        Assert::assertStringContainsString('administrator connection', Artisan::output());
        Assert::assertSame([getenv('TEST_SECONDARY_DB_HOST')], $hosts);
        Assert::assertFalse(Domain::query()->where('domain', $retryLabel)->exists());
        Assert::assertSame('secondary', $secondary->fresh()->serverId());

        $worker = new Process([
            PHP_BINARY,
            base_path('plugins/islamdev/core/tests/Helpers/locale-worker.php'),
            $run,
            'tenant,tenant',
            'disabled',
        ], base_path(), ['APP_LOCALE' => 'en', 'APP_FALLBACK_LOCALE' => 'en'], timeout: 30);
        $worker->mustRun();
        $journal = '/work/'.$run.'.jsonl';
        Assert::assertFileExists($journal);
        $events = array_map(
            fn (string $line): array => json_decode($line, true, flags: JSON_THROW_ON_ERROR),
            file($journal, FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES),
        );
        $attempts = array_values(array_filter($events, fn (array $event): bool => $event['type'] === 'attempt'));
        $outputs = array_values(array_filter($events, fn (array $event): bool => $event['type'] === 'output'));
        Assert::assertSame(['The assigned tenant database is unavailable.', null], array_column($attempts, 'exception'));
        Assert::assertSame([true, true], array_column($attempts, 'database_restored'));
        Assert::assertSame([true, true], array_column($attempts, 'central'));
        Assert::assertCount(1, array_unique(array_column($attempts, 'pid')));
        Assert::assertSame([2], array_column($outputs, 'sequence'));
        Assert::assertSame([$primary->tenancy_db_name], array_column($outputs, 'database'));
        Assert::assertSame(
            1,
            DB::connection('central')->table('failed_jobs')->where('uuid', $attempts[0]['uuid'])->count(),
        );

        echo "PASS: secondary request, provisioning, and job failed safely, and primary request and job succeeded\n";
        exit(0);
    }

    Assert::assertSame('recover', $phase);
    step43Request($secondaryLabel, $secondary);
    Assert::assertSame(0, step43Create($secondaryLabel, 'secondary'));
    Assert::assertSame($secondary->id, step43Tenant($secondaryLabel)->id);
    Assert::assertSame(0, step43Create($retryLabel, 'secondary'));
    $retried = step43Tenant($retryLabel);
    Assert::assertSame('secondary', $retried->serverId());
    step43Request($retryLabel, $retried);

    echo "PASS: the original secondary tenant and explicitly retried provisioning recovered\n";
} catch (Throwable $exception) {
    fwrite(STDERR, $exception::class.': '.$exception->getMessage().PHP_EOL);
    exit(1);
}
~~~

### Run the focused, outage and full-suite checks

Run from the repository root in the shell with the exported backup. Use prebuilt testing images. If the testing PHP image is missing, build it with `docker compose -f docker-compose.testing.yaml build app`.

The focused and full serial suites must pass with zero skips. The playground must print all three PASS messages and exit zero. The shell restores the exact original playground before starting a fresh regression project. If interrupted before restoration, copy the printed backup over `playground.php` and remove only the printed project with `docker compose -p "<printed disposable project>" -f docker-compose.testing.yaml down --volumes --remove-orphans`.

~~~bash
bash <<'BASH'
set -euo pipefail
: "${step43_playground_backup:?Set the playground backup before verification}"
test -f "$step43_playground_backup"
project="crownfalcon-step43-focused-$(date +%s)-$$"
test_path=plugins/islamdev/core/tests/Feature
token="$(openssl rand -hex 6)"

compose() {
    docker compose -p "${project:?}" -f docker-compose.testing.yaml "$@"
}

restore_playground() {
    if [[ -f "$step43_playground_backup" ]]; then
        cp -p "$step43_playground_backup" playground.php &&
            cmp playground.php "$step43_playground_backup" &&
            rm "$step43_playground_backup"
    fi
}

cleanup() {
    result=$?
    trap - EXIT
    restore_playground || result=1
    compose down --volumes --remove-orphans || result=1
    exit "$result"
}

start() {
    printf 'Disposable project %s\n' "$project"
    compose config --quiet
    compose up --no-build -d --wait --wait-timeout 240 app nginx worker-central worker-tenant
}

remove_project() {
    compose down --volumes --remove-orphans
    test -z "$(docker ps -aq --filter "label=com.docker.compose.project=$project")"
    test -z "$(docker volume ls -q --filter "label=com.docker.compose.project=$project")"
    test -z "$(docker network ls -q --filter "label=com.docker.compose.project=$project")"
    printf 'PASS: removed %s\n' "$project"
}

probe() {
    local phase="$1" expected="$2" output
    output="$(compose exec -T --user www-data app php playground.php "$phase" "$token" 2>&1)" ||
        { printf '%s\n' "$output"; return 1; }
    printf '%s\n' "$output"
    [[ "$output" == *"$expected"* ]]
}

trap cleanup EXIT
trap 'exit 130' INT
trap 'exit 143' TERM
start

compose run --rm -T tests vendor/bin/pest --compact --fail-on-skipped \
    "$test_path/Tenancy/Platform" "$test_path/Tenancy/Routing" \
    "$test_path/Tenancy/Isolation" "$test_path/Tenancy/Provisioning" \
    "$test_path/Tenancy/Queues" "$test_path/Tenancy/ServerAwareMaintenanceTest.php" \
    "$test_path/Localization/LocaleLifecycleTest.php" < /dev/null

probe prepare 'PASS: healthy endpoints'
compose stop postgres-secondary
probe outage 'PASS: secondary request, provisioning, and job failed safely'
compose up --no-build -d --wait --wait-timeout 90 postgres-secondary
probe recover 'PASS: the original secondary tenant'
remove_project
restore_playground

project="crownfalcon-step43-serial-$(date +%s)-$$"
start
compose run --rm -T tests vendor/bin/pest --compact --fail-on-skipped < /dev/null
remove_project
trap - EXIT INT TERM
BASH
git diff --check
git status --short
~~~

## Review handoff

Provide the applied production and existing regression diffs, map updates, focused and full-suite results, the three outage-check observations, and playground and Compose cleanup confirmation. Keep Step 43 current until its implementation and immediate checks are accepted.
