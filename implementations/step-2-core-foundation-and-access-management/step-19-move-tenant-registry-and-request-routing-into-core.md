# Step 19 — Move tenant registry and request routing into Core

Implement [Step 19 of the Core plan](../../docs/features/step-2-core-foundation-and-access-management/implementation.md#step-19--move-tenant-registry-and-request-routing-into-core) after the accepted Step 18 migration-scope tests. Apply this guide manually. Send the implementation diff and verification results before starting Step 20.

Core takes ownership of the registry model, HTTP tenancy initialization, bootstrap recovery, and the platform and tenant home routes. Stancl's tenant and domain models already use `tenancy.database.central_connection`. Keep that explicit connection contract, the existing registry tables and data, the credential checks, and the Step 17 migration-path resolver. Keep the platform health route, Filament panel, shared Livewire endpoints, and console entry points working at their existing URLs. Session and storage ownership moves in Step 21. The queue hooks and provisioning command move in Step 23. This step updates the command's model import.

The checkout uses Laravel 13.30.1, Stancl Tenancy 3.10.1, Package Tools 1.93.3, Livewire 4.4.3, Filament 5.7.8, and Pest 5.1.3. The route declarations use Package Tools' `hasRoutes()`, which delegates to Laravel's cache-aware route loader. The existing Composer namespaces and Core Pest suite cover all destinations. [Laravel package routes](https://laravel.com/docs/13.x/packages#routes) · [Livewire update route](https://livewire.laravel.com/docs/4.x/installation#customizing-livewires-update-endpoint)

## 1. Prepare the destinations

From the repository root with the development Compose app already running:

```bash
docker compose -f docker-compose.yaml exec -T app composer show --direct --no-interaction
mkdir -p plugins/islamdev/core/tests/Feature/Tenancy/Routing plugins/islamdev/core/resources/views/tenancy
```

The PHP classes, tests, and view below are existing files moved to Core. Create their destinations with the supplied contents and delete the old paths in section 5. Apply sections 2–5 together before booting the app or running Artisan. No migration, seed, dependency change, or asset source change is required.

## 2. Move the registry and request lifecycle into Core

Create `plugins/islamdev/core/src/Tenancy/Models/Tenant.php` with the complete contents below.

```php
<?php

namespace IslamDev\Core\Tenancy\Models;

use Illuminate\Database\Eloquent\Attributes\Hidden;
use LogicException;
use Stancl\Tenancy\Contracts\TenantWithDatabase;
use Stancl\Tenancy\Database\Concerns\HasDatabase;
use Stancl\Tenancy\Database\Concerns\HasDomains;
use Stancl\Tenancy\Database\Models\Tenant as BaseTenant;
use Stancl\Tenancy\DatabaseConfig;

/**
 * Tenant database credentials are intentionally stored without encryption
 * to simplify local development and debugging. Keep them hidden from model
 * serialization. Revisit encryption before production deployment.
 */

#[Hidden(['tenancy_db_name', 'tenancy_db_username', 'tenancy_db_password', 'data'])]
class Tenant extends BaseTenant implements TenantWithDatabase {
    use HasDatabase {
        database as protected databaseConfiguration;
    }
    use HasDomains;

    public static function getCustomColumns(): array {
        return ['id', 'created_at', 'updated_at', 'tenancy_db_name', 'tenancy_db_username', 'tenancy_db_password'];
    }

    public function database(): DatabaseConfig {
        foreach (['tenancy_db_name', 'tenancy_db_username', 'tenancy_db_password'] as $key) {
            if (! is_string($this->getAttribute($key)) || $this->getAttribute($key) === '') {
                throw new LogicException("Database configuration for {$key} is not set.");
            }
        }
        return $this->databaseConfiguration();
    }
}
```

Create `plugins/islamdev/core/src/Tenancy/Http/Middleware/HandleTenantRequests.php` with the complete contents below.

```php
<?php

namespace IslamDev\Core\Tenancy\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Illuminate\Routing\Router;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Session;
use IslamDev\Core\Localization\Services\LocaleContext;
use Stancl\Tenancy\Contracts\TenantCouldNotBeIdentifiedException;
use Stancl\Tenancy\Middleware\InitializeTenancyBySubdomain;
use Stancl\Tenancy\Resolvers\DomainTenantResolver;
use Symfony\Component\HttpFoundation\Response;

class HandleTenantRequests {
    public function __construct(
        private Router $router,
        private LocaleContext $locales,
    ) {
    }

    public function handle(Request $request, Closure $next): Response {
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
                . preg_quote($platform, '/') . '\z/';

            if (preg_match($pattern, $host) !== 1) {
                return $this->notFound();
            }

            // Match without dispatching; only the configured Livewire endpoints may be shared.
            $route = $this->router->getRoutes()->match($request);

            if (
                $route->getDomain() !== '{tenant}.' . $platform
                && ! $route->named('tenant-aware.livewire.update', 'tenant-aware.livewire.script')
            ) {
                return $this->notFound();
            }

            return app(InitializeTenancyBySubdomain::class)->handle(
                $request,
                function (Request $request) use ($next): Response {
                    // Open the connection now so even a page without queries fails on broken credentials.
                    DB::connection('tenant')->getPdo();

                    return $next($request);
                },
            );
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

    private function forgetRequestState(): void {
        app('session')->forgetDrivers();
        app()->forgetInstance('session.store');
        Session::clearResolvedInstance('session');
        Auth::forgetGuards();
    }

    private function notFound(): Response {
        return response('Not Found', 404, [
            'Content-Type' => 'text/plain; charset=utf-8',
        ]);
    }
}
```

Create `plugins/islamdev/core/src/Tenancy/Listeners/BootstrapTenancySafely.php` with the complete contents below.

```php
<?php

namespace IslamDev\Core\Tenancy\Listeners;

use Stancl\Tenancy\Events\BootstrappingTenancy;
use Stancl\Tenancy\Events\TenancyBootstrapped;
use Stancl\Tenancy\Events\TenancyEnded;
use Stancl\Tenancy\Events\TenancyInitialized;
use Throwable;

class BootstrapTenancySafely
{
    public function bootstrap(TenancyInitialized $event): void
    {
        $completed = [];

        try {
            event(new BootstrappingTenancy($event->tenancy));

            foreach ($event->tenancy->getBootstrappers() as $bootstrapper) {
                $bootstrapper->bootstrap($event->tenancy->tenant);
                $completed[] = $bootstrapper::class;
            }

            event(new TenancyBootstrapped($event->tenancy));
        } catch (Throwable $exception) {
            $event->tenancy->getBootstrappersUsing = static fn (): array => $completed;

            throw $exception;
        }
    }

    public function reset(TenancyEnded $event): void
    {
        $event->tenancy->getBootstrappersUsing = null;
    }
}
```

Replace `config/tenancy.php` with the complete contents below.

```php
<?php

declare(strict_types=1);

use IslamDev\Core\Tenancy\Models\Tenant;
use IslamDev\Core\CoreServiceProvider;
use Stancl\Tenancy\Bootstrappers\CacheTenancyBootstrapper;
use Stancl\Tenancy\Bootstrappers\DatabaseTenancyBootstrapper;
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
        DatabaseTenancyBootstrapper::class,
        CacheTenancyBootstrapper::class,
        FilesystemTenancyBootstrapper::class,
        QueueTenancyBootstrapper::class,
        RedisTenancyBootstrapper::class, // Note: phpredis is needed
    ],

    /**
     * Database tenancy config. Used by DatabaseTenancyBootstrapper.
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
```

Replace `app/Console/Commands/CreateLocalTenant.php` with the complete contents below.

```php
<?php

namespace App\Console\Commands;

use IslamDev\Core\Tenancy\Models\Tenant;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use IslamDev\Core\Tenancy\Services\TenantMigrationPaths;
use PDO;
use RuntimeException;
use Stancl\Tenancy\Database\Models\Domain;
use Throwable;

#[Signature('tenants:create-local {subdomain}')]
#[Description('Prepare a local tenant database and restricted login')]
class CreateLocalTenant extends Command
{
    private ?PDO $lock = null;

    private ?PDO $admin = null;

    private ?string $database = null;

    private ?string $role = null;

    private bool $locked = false;

    private bool $databaseCreated = false;

    private bool $roleCreated = false;

    private bool $registered = false;

    private string $phase = 'configuration';

    public function handle(): int
    {
        if (! $this->validateEnvironment()) {
            return self::FAILURE;
        }

        $label = (string) $this->argument('subdomain');

        if (! $this->validateSubdomain($label)) {
            return self::FAILURE;
        }

        if (! $this->validateCentralContext()) {
            return self::FAILURE;
        }

        $this->resetState();

        try {
            $this->validateConfiguration();
            $this->acquireLock($label);
            $this->connectAdministrator();

            $this->phase = 'existing tenant health check';

            if ($this->existingTenantIsHealthy($label)) {
                return self::SUCCESS;
            }

            $tenant = $this->prepareTenant();

            $this->phase = 'role creation';
            $this->createRole($tenant);

            $this->phase = 'database creation';
            $this->createDatabase();
            $this->restrictDatabaseAccess();

            $this->phase = 'vector setup';
            $this->configureTenantAdministratorConnection();
            $this->enableVector();

            $this->phase = 'tenant migrations';
            $this->runTenantMigrations($tenant);

            $this->phase = 'tenant health check';
            $this->checkHealth($tenant, $this->admin);

            $this->phase = 'registry write';
            $this->registerTenant($tenant, $label);

            $this->info(
                "Created {$label}: {$this->database}. Browser access remains disabled until Step 4."
            );

            return self::SUCCESS;
        } catch (Throwable) {
            $this->error(
                "Tenant creation failed during {$this->phase}; existing tenants were not rebuilt."
            );

            $this->restoreCentral();
            DB::purge('provisioning_tenant');
            $this->removeUnregisteredResources();

            return self::FAILURE;
        } finally {
            $this->restoreCentral();
            $this->closeAdministratorConnections();
            $this->releaseLock($label);
        }
    }

    private function validateEnvironment(): bool
    {
        if (! app()->environment(['local', 'testing'])) {
            $this->error('Tenant creation is allowed only in local/testing environments.');

            return false;
        }

        return true;
    }

    private function validateSubdomain(string $label): bool
    {
        if (
            ! preg_match('/\A[a-z0-9](?:[a-z0-9-]{0,61}[a-z0-9])?\z/', $label)
            || in_array($label, ['www', 'admin', 'api', 'mail', 'assets', 'vite'], true)
        ) {
            $this->error(
                'Use a non-reserved subdomain label, 1–63 lowercase letters, digits, or internal hyphens.'
            );

            return false;
        }

        return true;
    }

    private function validateCentralContext(): bool
    {
        if (tenancy()->initialized || DB::getDefaultConnection() !== 'central') {
            $this->error('Run this command from central context.');

            return false;
        }

        return true;
    }

    private function resetState(): void
    {
        $this->lock = null;
        $this->admin = null;
        $this->database = null;
        $this->role = null;
        $this->locked = false;
        $this->databaseCreated = false;
        $this->roleCreated = false;
        $this->registered = false;
        $this->phase = 'configuration';
    }

    private function validateConfiguration(): void
    {
        if (
            blank(config('database.connections.provisioning.password'))
            || filled(config('database.connections.central.url'))
        ) {
            throw new RuntimeException(
                'Administrator password required; central DB_URL must be empty.'
            );
        }
    }

    private function acquireLock(string $label): void
    {
        $this->lock = DB::connection('central')->getPdo();

        $statement = $this->lock->prepare(
            'SELECT pg_advisory_lock(73401, hashtext(?))'
        );

        $statement->execute([$label]);
        $this->locked = true;
    }

    private function releaseLock(string $label): void
    {
        if ($this->locked && $this->lock instanceof PDO) {
            $statement = $this->lock->prepare(
                'SELECT pg_advisory_unlock(73401, hashtext(?))'
            );

            $statement->execute([$label]);
        }
    }

    private function connectAdministrator(): void
    {
        $this->admin = DB::connection('provisioning')->getPdo();
    }

    private function existingTenantIsHealthy(string $label): bool
    {
        $domain = Domain::query()->where('domain', $label)->first();

        if ($domain === null) {
            return false;
        }

        $tenant = $domain->tenant;

        if (! $tenant instanceof Tenant) {
            throw new RuntimeException('Missing tenant registry entry.');
        }

        $this->checkHealth($tenant, $this->admin);

        $this->info(
            "Tenant {$label} already exists and is healthy; no data changed."
        );

        return true;
    }

    private function prepareTenant(): Tenant
    {
        $tenant = new Tenant;
        $tenant->id = (string) Str::uuid();

        $suffix = str_replace('-', '', $tenant->id);

        $this->database = 'cf_t_'.$suffix;
        $this->role = 'cf_u_'.$suffix;

        $tenant->tenancy_db_name = $this->database;
        $tenant->tenancy_db_username = $this->role;
        $tenant->tenancy_db_password = bin2hex(random_bytes(32));

        return $tenant;
    }

    private function createRole(Tenant $tenant): void
    {
        $this->admin->exec(
            'CREATE ROLE '.$this->identifier($this->role)
                .' LOGIN NOSUPERUSER NOCREATEDB NOCREATEROLE NOREPLICATION NOBYPASSRLS PASSWORD '
                .$this->admin->quote($tenant->tenancy_db_password)
        );

        $this->roleCreated = true;
    }

    private function createDatabase(): void
    {
        $this->admin->exec(
            'CREATE DATABASE '.$this->identifier($this->database)
                .' OWNER '.$this->identifier($this->role)
                ." TEMPLATE template0 ENCODING 'UTF8'"
        );

        $this->databaseCreated = true;
    }

    private function restrictDatabaseAccess(): void
    {
        $this->admin->exec(
            'REVOKE ALL ON DATABASE '.$this->identifier($this->database)
                .' FROM PUBLIC'
        );
    }

    private function configureTenantAdministratorConnection(): void
    {
        config([
            'database.connections.provisioning_tenant' => array_replace(
                config('database.connections.provisioning'),
                ['database' => $this->database],
            ),
        ]);

        DB::purge('provisioning_tenant');
    }

    private function enableVector(): void
    {
        $setup = DB::connection('provisioning_tenant');

        $setup->statement('REVOKE CREATE ON SCHEMA public FROM PUBLIC');
        $setup->statement('CREATE EXTENSION IF NOT EXISTS vector');

        DB::purge('provisioning_tenant');
    }

    /**
     * Apply all migrations eligible for the supplied tenant during provisioning.
     *
     * Input: a tenant carrying database credentials; it may not be registered yet.
     * Configuration, eligible files and migration history determine the work performed.
     * Output: no return value on success. Runs against the tenant connection and
     * attempts to restore central context whether execution succeeds or fails.
     *
     * May change the tenant schema and migration history. It does not save the tenant
     * or domain in the central registry.
     *
     * @param  Tenant  $tenant  The prepared tenant whose database should be migrated.
     *
     * @throws RuntimeException If the nested migration command returns a nonzero code.
     *                          Resolver, initialization and migration exceptions may also propagate.
     */
    private function runTenantMigrations(Tenant $tenant): void
    {
        try {
            tenancy()->initialize($tenant);

            $exit = $this->callSilent('migrate', [
                '--database' => 'tenant',
                '--path' => app(TenantMigrationPaths::class)->resolve($tenant),
                '--realpath' => true,
                '--force' => true,
                '--no-interaction' => true,
            ]);

            if ($exit !== self::SUCCESS) {
                throw new RuntimeException('Tenant migration failed.');
            }
        } finally {
            $this->restoreCentral();
        }
    }

    private function registerTenant(Tenant $tenant, string $label): void
    {
        DB::connection('central')->transaction(function () use ($tenant, $label): void {
            $tenant->save();
            $tenant->createDomain($label);
        });

        $this->registered = true;
    }

    /**
     * Verify that an existing or newly prepared tenant is ready for use.
     *
     * Inputs: the tenant and an administrator PDO connection. Stored credentials,
     * database ownership/privileges, tenant connectivity, pgvector and eligible
     * migration history determine whether the checks succeed.
     * Output: no return value if healthy; validation, connection or pending-migration
     * errors propagate to the provisioning caller.
     *
     * Reads resource state without repairing it or applying migrations. Temporarily
     * initializes the tenant and attempts to restore central context afterward.
     *
     * @param  Tenant  $tenant  The tenant whose credentials and database are being checked.
     * @param  PDO  $admin  The administrator connection used to inspect database permissions.
     */
    private function checkHealth(Tenant $tenant, PDO $admin): void
    {
        $configuration = $this->validateTenantCredentials($tenant);

        $this->checkDatabasePermissions(
            $admin,
            $configuration['database'],
            $configuration['username'],
        );

        try {
            tenancy()->initialize($tenant);

            $this->checkTenantConnection($configuration['username']);
            $this->checkPendingMigrations($tenant);
        } finally {
            $this->restoreCentral();
        }
    }

    /**
     * @return array<string, mixed>
     */
    private function validateTenantCredentials(Tenant $tenant): array
    {
        if (! Str::isUuid($tenant->id)) {
            throw new RuntimeException('Invalid tenant identifier.');
        }

        $suffix = str_replace('-', '', $tenant->id);
        $configuration = $tenant->database()->connection();

        if (
            $configuration['database'] !== 'cf_t_'.$suffix
            || $configuration['username'] !== 'cf_u_'.$suffix
        ) {
            throw new RuntimeException('Inconsistent tenant credentials.');
        }

        return $configuration;
    }

    private function checkDatabasePermissions(
        PDO $admin,
        string $database,
        string $username,
    ): void {
        $statement = $admin->prepare(<<<'SQL'
            SELECT count(*) FROM pg_database d JOIN pg_roles r ON r.oid = d.datdba
            WHERE d.datname = ? AND r.rolname = ? AND r.rolcanlogin
              AND NOT (r.rolsuper OR r.rolcreatedb OR r.rolcreaterole OR r.rolreplication OR r.rolbypassrls)
              AND NOT EXISTS (SELECT 1 FROM aclexplode(coalesce(d.datacl, acldefault('d', d.datdba))) acl WHERE acl.grantee = 0)
              AND NOT EXISTS (SELECT 1 FROM pg_auth_members m WHERE m.member = r.oid)
            SQL);

        $statement->execute([$database, $username]);

        if ((int) $statement->fetchColumn() !== 1) {
            throw new RuntimeException('Tenant ownership or permissions are inconsistent.');
        }
    }

    private function checkTenantConnection(string $username): void
    {
        $row = DB::connection('tenant')->selectOne(
            "SELECT current_user, '[1,2,3]'::vector <-> '[1,2,3]'::vector AS distance"
        );

        if ($row->current_user !== $username || (float) $row->distance !== 0.0) {
            throw new RuntimeException('Tenant connection health check failed.');
        }
    }

    /**
     * Check whether every eligible migration has been recorded for this tenant.
     *
     * Input: the tenant used to resolve eligible directories. The caller must already
     * have initialized that tenant's connection and its migration-history table.
     * Output: no return value when none are pending; throws when an eligible filename
     * is missing from history. Resolver and database errors may also propagate.
     *
     * Reads history and filenames only. Does not apply migrations, repair the database,
     * or inspect migrations outside the tenant's eligible directory set.
     *
     * @param  Tenant  $tenant  The tenant whose eligible migration names should be checked.
     *
     * @throws RuntimeException If at least one eligible migration is pending.
     */
    private function checkPendingMigrations(Tenant $tenant): void
    {
        $ran = DB::connection('tenant')
            ->table('migrations')
            ->pluck('migration')
            ->all();

        $files = app('migrator')->getMigrationFiles(
            app(TenantMigrationPaths::class)->resolve($tenant),
        );

        if (array_diff(array_keys($files), $ran) !== []) {
            throw new RuntimeException('Tenant has pending migrations.');
        }
    }

    private function removeUnregisteredResources(): void
    {
        if ($this->registered || ! $this->admin instanceof PDO) {
            return;
        }

        try {
            if ($this->databaseCreated) {
                $this->admin->exec(
                    'DROP DATABASE '.$this->identifier($this->database)
                );
            }

            if ($this->roleCreated) {
                $this->admin->exec(
                    'DROP ROLE '.$this->identifier($this->role)
                );
            }
        } catch (Throwable) {
            $this->error(
                "Cleanup incomplete. Inspect database {$this->database} and role {$this->role}; do not retry by deleting unrelated resources."
            );
        }
    }

    private function restoreCentral(): void
    {
        try {
            tenancy()->end();
        } finally {
            DB::purge('tenant');
            DB::setDefaultConnection('central');
        }
    }

    private function closeAdministratorConnections(): void
    {
        DB::purge('provisioning_tenant');
        DB::purge('provisioning');
    }

    private function identifier(string $value): string
    {
        if (! preg_match('/\Acf_[tu]_[a-f0-9]{32}\z/', $value)) {
            throw new RuntimeException('Unexpected database identifier.');
        }

        return '"'.$value.'"';
    }
}
```

## 3. Register Core routes and request wiring

Core registers `core.platform` and `core.tenant` as explicit middleware groups. Both include `web`, and tenant routes also include Stancl's `ScopeSessions`. The global request middleware still runs before either group. The tenant route domain must use the `{tenant}` parameter under the configured platform domain because the global guard checks that route boundary before resolving the tenant. Keep `platform.home`, `tenant.home`, and both `tenant-aware.livewire.*` route names.

A future package declares its own route files with `hasRoutes()`, uses the appropriate host and middleware group, and chooses package-qualified route names and non-conflicting paths. Declare all deployed routes regardless of the current tenant. Roadmap milestone 3 can attach its availability middleware to that package's tenant routes, after the global tenant initialization and before the route action. It also owns enforcement on subsequent Livewire requests. Mandatory Core routes require only their existing middleware. [Resource registration contract](../../docs/features/step-2-core-foundation-and-access-management/implementation.md#resource-registration-and-availability-contract)

Replace `plugins/islamdev/core/src/CoreServiceProvider.php` with the complete contents below.

```php
<?php

namespace IslamDev\Core;

use Filament\Support\Facades\FilamentView;
use Filament\View\PanelsRenderHook;
use Illuminate\Contracts\Http\Kernel;
use Illuminate\Database\Events\MigrationStarted;
use Illuminate\Foundation\Events\LocaleUpdated;
use Illuminate\Routing\Router;
use Illuminate\Support\Facades\Event;
use IslamDev\Core\Localization\Services\FilamentLocaleDirection;
use IslamDev\Core\Localization\Services\LocaleConfiguration;
use IslamDev\Core\Localization\Services\LocaleContext;
use IslamDev\Core\Localization\Services\LocaleResolver;
use IslamDev\Core\Tenancy\Commands\MigrateTenants;
use IslamDev\Core\Tenancy\Commands\MigrateTenantsFresh;
use IslamDev\Core\Tenancy\Commands\RollbackTenantMigrations;
use IslamDev\Core\Tenancy\Listeners\BootstrapTenancySafely;
use IslamDev\Core\Tenancy\Listeners\EnsureCentralMigrationConnection;
use Override;
use Spatie\LaravelPackageTools\Package;
use Stancl\Tenancy\Commands\Migrate;
use Stancl\Tenancy\Commands\MigrateFresh;
use Stancl\Tenancy\Commands\Rollback;
use Stancl\Tenancy\Events\TenancyEnded;
use Stancl\Tenancy\Events\TenancyInitialized;
use Stancl\Tenancy\Listeners\RevertToCentralContext;
use Stancl\Tenancy\Middleware;

class CoreServiceProvider extends PackageServiceProvider
{
    public const string NAME = 'core';

    /**
     * Locate the central migrations owned by Core so callers can keep platform
     * schema changes separate from tenant schema changes.
     *
     * Takes no arguments. The installed package location determines the returned
     * absolute directory path. It does not check the directory or run migrations.
     *
     * @return string Absolute path to Core's central migration directory.
     */
    public static function centralMigrationPath(): string
    {
        return dirname(__DIR__).'/database/migrations/central';
    }

    /**
     * Locate Core's tenant migration directory for tenant eligibility configuration
     * and tenant database operations.
     *
     * Takes no arguments. The installed package location determines the returned
     * absolute directory path. It does not check eligibility, register the directory
     * with the central migrator, or run migrations.
     *
     * @return string Absolute path to Core's tenant migration directory.
     */
    public static function tenantMigrationPath(): string
    {
        return dirname(__DIR__).'/database/migrations/tenant';
    }

    /**
     * Describe Core's package name and declare its translations, views,
     * and route files so Package Tools can register them during the package lifecycle.
     *
     * Accepts the mutable package definition supplied by Package Tools. Sets its
     * name to core and declares translations, views, and route files. Changes
     * the supplied definition without loading resources or querying tenant state.
     * The eventual resource locations depend on the package's configured base path.
     *
     * @param  Package  $package  The package definition to configure for mandatory Core.
     */
    public function configurePackage(Package $package): void
    {
        $package->name(self::NAME)
            ->hasTranslations()
            ->hasViews()
            ->hasRoutes('platform', 'tenant');
    }

    /**
     * Choose Core's tenant migration commands and shared locale-context service
     * when Package Tools finishes registering the package definition.
     *
     * Takes no arguments and returns no value. Changes the application container:
     * Stancl's existing migrate, rollback and fresh command keys resolve to Core's
     * adapters, and LocaleContext is registered as a shared service. Its application
     * default locale is captured from app.locale when that service is first resolved.
     *
     * Requires the provider's application container. Existing or later container
     * bindings affect which services callers receive. Registration does not resolve
     * the command adapters, select tenants, query their state, or run migrations.
     */
    #[Override]
    public function packageRegistered(): void
    {
        parent::packageRegistered();

        $this->app->singleton(Migrate::class, MigrateTenants::class);
        $this->app->singleton(Rollback::class, RollbackTenantMigrations::class);
        $this->app->singleton(MigrateFresh::class, MigrateTenantsFresh::class);

        $this->app->singleton(LocaleContext::class, fn (): LocaleContext => new LocaleContext(
            $this->app,
            $this->app->make(LocaleResolver::class),
            config('app.locale'),
        ));
    }

    /**
     * Prepare Core's request routing, migrations, and locale-aware presentation during
     * package boot so central schema discovery and panel direction are available.
     *
     * Takes no arguments and returns no value. Depends on the application container,
     * the supported-locale registry, configured default/fallback locales and the
     * current application locale. Invalid locale configuration stops boot; service
     * resolution or translation failures also propagate to the caller. Configuration
     * must be valid even when no tenant is initialized.
     *
     * Registers route middleware groups and tenancy lifecycle listeners without
     * resolving a tenant. Registers Core's central migration directory and its connection guard;
     * it does not execute migrations. Resolves the shared locale context, updates
     * Filament's translated layout direction for the current locale, and registers
     * a listener to update direction after future locale changes. Also registers
     * the Core presentation-styles view for rendering at the panel head-end hook;
     * that view is rendered later when the hook runs.
     *
     * @throws \InvalidArgumentException If supported locale metadata is invalid or
     *                                   the configured default/fallback locale is not enabled.
     */
    #[Override]
    public function bootingPackage(): void
    {
        parent::bootingPackage();

        $this->bootTenancyRouting();

        $this->loadMigrationsFrom(self::centralMigrationPath());
        Event::listen(MigrationStarted::class, EnsureCentralMigrationConnection::class);

        LocaleConfiguration::validate(
            config('app.supported_locales'),
            config('app.locale'),
            config('app.fallback_locale'),
        );

        $this->app->make(LocaleContext::class);

        Event::listen(LocaleUpdated::class, function (LocaleUpdated $event): void {
            $this->app->make(FilamentLocaleDirection::class)->synchronize($event->locale);
        });

        $this->app->make(FilamentLocaleDirection::class)->synchronize($this->app->getLocale());

        FilamentView::registerRenderHook(
            PanelsRenderHook::HEAD_END,
            fn (): string => view('core::components.presentation-styles')->render(),
        );
    }

    private function bootTenancyRouting(): void
    {
        $router = $this->app->make(Router::class);
        $router->middlewareGroup('core.platform', ['web']);
        $router->middlewareGroup('core.tenant', ['web', Middleware\ScopeSessions::class]);

        Event::listen(TenancyInitialized::class, [BootstrapTenancySafely::class, 'bootstrap']);
        Event::listen(TenancyEnded::class, RevertToCentralContext::class);
        Event::listen(TenancyEnded::class, [BootstrapTenancySafely::class, 'reset']);

        $kernel = $this->app->make(Kernel::class);
        $tenancyMiddleware = [
            Middleware\PreventAccessFromCentralDomains::class,
            Middleware\InitializeTenancyByDomain::class,
            Middleware\InitializeTenancyBySubdomain::class,
            Middleware\InitializeTenancyByDomainOrSubdomain::class,
            Middleware\InitializeTenancyByPath::class,
            Middleware\InitializeTenancyByRequestData::class,
        ];

        foreach (array_reverse($tenancyMiddleware) as $middleware) {
            $kernel->prependToMiddlewarePriority($middleware);
        }
    }
}
```

Create `plugins/islamdev/core/routes/platform.php` with the complete contents below.

```php
<?php

use Illuminate\Support\Facades\Route;

Route::domain(config('domains.platform'))
    ->middleware('core.platform')
    ->name('platform.')
    ->group(function (): void {
        Route::view('/', 'core::localization.platform-home')->name('home');
    });
```

Create `plugins/islamdev/core/routes/tenant.php` with the complete contents below.

```php
<?php

declare(strict_types=1);

use Illuminate\Http\Response;
use Illuminate\Support\Facades\Route;

Route::domain('{tenant}.'.config('domains.platform'))
    ->middleware('core.tenant')
    ->where(['tenant' => '[a-z0-9](?:[a-z0-9-]{0,61}[a-z0-9])?'])
    ->name('tenant.')
    ->group(function (): void {
        Route::get('/', function (string $tenant): Response {
            return response()->view('core::tenancy.home', [
                'label' => $tenant,
                'tenantId' => tenancy()->tenant->getTenantKey(),
            ], 200, ['Cache-Control' => 'no-store']);
        })->name('home');
    });
```

Create `plugins/islamdev/core/resources/views/tenancy/home.blade.php` with the complete contents below.

```blade
<!DOCTYPE html>
<html @include('core::components.document-attributes')>

<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>{{ $label }} — CrownFalcon</title>
    @vite(['resources/css/app.css', 'resources/js/app.js'])
</head>

<body>
    <main>
        @include('core::components.language-switcher')
        <h1>{{ $label }}</h1>
        <p>{{ __('core::messages.tenant_id', ['id' => $tenantId]) }}</p>
        <p>{{ __('core::messages.tenant_connected') }}</p>
    </main>
</body>

</html>
```

Replace `bootstrap/app.php` with the complete contents below.

```php
<?php

use App\Http\Middleware\ScopeTenantLivewireSessions;
use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;
use Illuminate\Http\Request;
use Illuminate\Routing\Middleware\SubstituteBindings;
use IslamDev\Core\Localization\Http\Middleware\SetLocale;
use IslamDev\Core\Tenancy\Http\Middleware\HandleTenantRequests;
use Stancl\Tenancy\Middleware\ScopeSessions;

return Application::configure(basePath: dirname(__DIR__))
    ->withRouting(
        commands: __DIR__ . '/../routes/console.php',
        health: '/up',
        then: function (): void {
            if (app()->environment('testing')) {
                require __DIR__ . '/../routes/testing.php';
            }
        }
    )
    ->withMiddleware(function (Middleware $middleware): void {
        $middleware->prepend(HandleTenantRequests::class);
        $middleware->web(append: [SetLocale::class]);
        // order of middleware ScopeSessions::class then ScopeTenantLivewireSessions::class then SetLocale::class then SubstituteBindings::class
        $middleware->prependToPriorityList(SubstituteBindings::class, SetLocale::class);
        $middleware->prependToPriorityList(SetLocale::class, ScopeSessions::class);
        $middleware->prependToPriorityList(SetLocale::class, ScopeTenantLivewireSessions::class);
    })
    ->withExceptions(function (Exceptions $exceptions): void {
        $exceptions->shouldRenderJsonWhen(
            fn(Request $request) => $request->is('api/*') || $request->expectsJson(),
        );
    })->create();
```

Replace `app/Providers/TenancyServiceProvider.php` with the complete contents below.

```php
<?php

declare(strict_types=1);

namespace App\Providers;

use Illuminate\Queue\Events\JobAttempted;
use Illuminate\Queue\Events\JobProcessing;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Session;
use Illuminate\Support\ServiceProvider;
use IslamDev\Core\Localization\Services\LocaleContext;
use LogicException;
use Stancl\JobPipeline\JobPipeline;
use Stancl\Tenancy\Events\SyncedResourceSaved;
use Stancl\Tenancy\Events\TenantCreated;
use Stancl\Tenancy\Listeners\UpdateSyncedResource;
use Stancl\Tenancy\Resolvers\DomainTenantResolver;

class TenancyServiceProvider extends ServiceProvider
{
    public function boot(): void
    {
        Event::listen(TenantCreated::class, JobPipeline::make([])
            ->send(fn (TenantCreated $event) => $event->tenant)
            ->shouldBeQueued(false)
            ->toListener());
        Event::listen(SyncedResourceSaved::class, UpdateSyncedResource::class);

        $this->bootQueue();
    }

    protected function bootQueue(): void
    {
        Queue::createPayloadUsing(function (string $connection): array {
            if ($connection === 'tenant' && ! tenancy()->initialized) {
                throw new LogicException('Initialize tenancy before dispatching to the tenant queue.');
            }
            return [];
        });
        Queue::before(function (JobProcessing $event): void {
            if (! in_array($event->connectionName, ['central', 'tenant'], true)) {
                return;
            }

            app(LocaleContext::class)->reset();

            if ($event->connectionName === 'tenant' && ! tenancy()->initialized) {
                throw new LogicException('A tenant queue job must have a resolvable tenant.');
            }
        });
        Event::listen(JobAttempted::class, function (JobAttempted $event): void {
            if (! in_array($event->connectionName, ['central', 'tenant'], true)) {
                return;
            }
            try {
                tenancy()->end();
            } finally {
                try {
                    DomainTenantResolver::$currentDomain = null;
                    app('session')->forgetDrivers();
                    app()->forgetInstance('session.store');
                    Session::clearResolvedInstance('session');
                    Auth::forgetGuards();
                } finally {
                    app(LocaleContext::class)->reset();
                }
            }
        });
    }
}
```

Keep both existing providers in `bootstrap/providers.php`. Core registers the initialization listener once and registers the central revert listener before the reset listener. The root tenancy provider retains the existing tenant-created pipeline, resource sync listener, and queue hooks. Keep `app/Providers/AppServiceProvider.php` and its shared Livewire route and snapshot wiring in place.

## 4. Relocate existing routing tests and repair consumers

Core's existing feature test case inherits the root test bootstrap and tenant fixtures. The moved tests keep their current assertions. `RequestProbe` moves with them and still uses the shared provisioning probe. The existing testing route fixture stays at the root so the Nginx and localization checks can use it. Update its component import to the moved Core helper. No new assertions or test discovery changes are needed.

Create `plugins/islamdev/core/tests/Helpers/RequestProbe.php` with the complete contents below.

```php
<?php

namespace IslamDev\Core\Tests\Helpers;

use IslamDev\Core\Tenancy\Models\Tenant;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Route;
use PHPUnit\Framework\Assert;
use Stancl\Tenancy\Database\Models\Domain;
use Stancl\Tenancy\Resolvers\DomainTenantResolver;
use Tests\Support\ProvisioningProbe;

final class RequestProbe {
    public static function url(string $path = '/', ?Tenant $tenant = null): string {
        $host = config('domains.platform');
        if ($tenant !== null) {
            $host = $tenant->domains()->value('domain') . '.' . $host;
        }
        return 'http://' . $host . $path;
    }
    public static function assertCentral(): void {
        Assert::assertFalse(tenancy()->initialized);
        Assert::assertSame('central', DB::getDefaultConnection());
        Assert::assertSame('central', (new User)->getConnection()->getName());
        Assert::assertNull(DomainTenantResolver::$currentDomain);
    }
    public static function routes(string $table): void {
        $handler = function () use ($table) {
            config(['step9.controller_entered' => true]);

            return response()->json([
                'tenant' => tenancy()->initialized ? tenancy()->tenant->getTenantKey() : null,
                'database' => DB::selectOne('SELECT current_database() AS name')->name,
                'marker' => DB::table($table)->value('marker'),
                'user_connection' => (new User)->getConnection()->getName(),
                'registry_connection' => (new Tenant)->getConnection()->getName(),
                'registry_ids' => Tenant::query()->orderBy('id')->pluck('id')->all(),
                'domain_connection' => (new Domain)->getConnection()->getName(),
            ]);
        };
        Route::domain(config('domains.platform'))->get('/__step9/context', $handler);
        Route::domain('{tenant}.' . config('domains.platform'))->get('/__step9/context', $handler);
        Route::domain('{tenant}.' . config('domains.platform'))->get('/__step9/throw', function () {
            throw new \RuntimeException('Intentional Step 9 controller failure');
        });
    }
    public static function table(): string {
        return 'step9_' . bin2hex(random_bytes(6));
    }
    public static function seed(string $table, string $marker, ?Tenant $tenant = null): void {
        Assert::assertMatchesRegularExpression('/\Astep9_[a-f0-9]{12}\z/', $table);
        $pdo = ProvisioningProbe::connect($tenant);
        $pdo->exec('CREATE TABLE "' . $table . '" (marker text NOT NULL)');
        $pdo->prepare('INSERT INTO "' . $table . '" (marker) VALUES (?)')->execute([$marker]);
    }
    public static function dropCentralTable(string $table): void {
        Assert::assertMatchesRegularExpression('/\Astep9_[a-f0-9]{12}\z/', $table);
        DB::connection('central')->statement('DROP TABLE IF EXISTS "' . $table . '"');
    }
}
```

Create `plugins/islamdev/core/tests/Helpers/LivewireContextProbe.php` with the complete contents below.

```php
<?php

namespace IslamDev\Core\Tests\Helpers;

use Illuminate\Support\Facades\DB;
use Livewire\Component;

class LivewireContextProbe extends Component
{
    public string $tenantId = '';

    public string $databaseName = '';

    public int $count = 0;

    public function mount(): void
    {
        $this->captureContext();
    }

    public function increment(): void
    {
        $this->captureContext();
        $this->count++;
    }

    private function captureContext(): void
    {
        $this->tenantId = tenancy()->initialized ? (string) tenant()->getTenantKey() : 'central';
        $this->databaseName = DB::selectOne('SELECT current_database() AS name')->name;
    }

    public function render(): string
    {
        return '<div>'.e($this->tenantId).'|'.e($this->databaseName).'|'.$this->count.'</div>';
    }
}
```

Create `plugins/islamdev/core/tests/Feature/Tenancy/Routing/HostRoutingTest.php` with the complete contents below.

```php
<?php

use IslamDev\Core\Tests\Helpers\RequestProbe as Probe;

it('serves the platform home and guest login only on the platform domain', function () {
    $this->get(Probe::url())->assertOk();
    $this->get(Probe::url('/admin/login'))->assertOk();
    $this->get(Probe::url('/up'))->assertOk();
    $this->get(Probe::url('/admin'))->assertRedirect();
    Probe::assertCentral();
});
it('serves dynamically registered tenant home pages with their own identities', function () {
    $a = $this->tenantFixtures->create();
    $this->get(Probe::url('/', $a))->assertOk()->assertSee($a->id);
    Probe::assertCentral();
    $b = $this->tenantFixtures->create();
    $this->get(Probe::url('/', $b))->assertOk()->assertSee($b->id)->assertDontSee($a->id);
    Probe::assertCentral();
});

it('returns 404 for an unregistered subdomain', function () {
    $host = 'unknown-'.bin2hex(random_bytes(6)).'.'.config('domains.platform');
    $this->get('http://'.$host.'/')->assertNotFound();
    Probe::assertCentral();
});

it('rejects hosts outside the single-level platform boundary', function (string $prefix) {
    $host = $prefix.config('domains.platform');
    $this->get('http://'.$host.'/')->assertNotFound();
    Probe::assertCentral();
})->with(['nested' => 'a.b.', 'leading hyphen' => '-bad.', 'trailing hyphen' => 'bad-.', 'too long' => str_repeat('a', 64).'.', 'unrelated' => 'unrelated-']);

it('blocks platform endpoints before tenant dispatch', function () {
    $tenant = $this->tenantFixtures->create();
    foreach ([['GET', '/admin'], ['GET', '/admin/login'], ['POST', '/admin/login'], ['GET', '/up']] as [$method, $path]) {
        $this->call($method, Probe::url($path, $tenant))->assertNotFound();
        Probe::assertCentral();
    }
});

it('rejects unknown tenant paths and unsupported home methods', function () {
    $tenant = $this->tenantFixtures->create();
    $this->get(Probe::url('/does-not-exist', $tenant))->assertNotFound();
    Probe::assertCentral();
    $this->post(Probe::url('/', $tenant))->assertMethodNotAllowed();
    Probe::assertCentral();
});
```

Create `plugins/islamdev/core/tests/Feature/Tenancy/Routing/RequestIsolationTest.php` with the complete contents below.

```php
<?php

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Exceptions;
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
        Exceptions::assertReported(fn(RuntimeException $exception): bool => $exception->getMessage() === 'Intentional Step 9 controller failure');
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
        Exceptions::assertReported(
            $password === '' ? \LogicException::class : \PDOException::class
        );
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
```

Create `plugins/islamdev/core/tests/Feature/Tenancy/Routing/TenantLivewireRoutingTest.php` with the complete contents below.

```php
<?php

use Livewire\Livewire;
use IslamDev\Core\Tests\Helpers\RequestProbe as Probe;

function tenantLivewireSnapshot(string $html): string
{
    expect(preg_match('/wire:snapshot="([^"]+)"/', $html, $matches))->toBe(1);

    return html_entity_decode($matches[1], ENT_QUOTES | ENT_HTML5, 'UTF-8');
}

function tenantLivewirePayload(string $snapshot): array
{
    return ['components' => [[
        'snapshot' => $snapshot,
        'updates' => [],
        'calls' => [['path' => '', 'method' => 'increment', 'params' => []]],
    ]]];
}

it('executes Livewire actions in A B and platform contexts and restores central state', function (): void {
    $a = $this->tenantFixtures->create();
    $b = $this->tenantFixtures->create();

    foreach ([$a, $b, null] as $tenant) {
        $initial = $this->getJson(Probe::url('/test/livewire', $tenant))->assertOk();
        $snapshot = tenantLivewireSnapshot($initial->json('html'));
        $response = $this->postJson(
            Probe::url(Livewire::getUpdateUri(), $tenant),
            tenantLivewirePayload($snapshot),
            ['X-Livewire' => 'true'],
        )->assertOk();
        $updated = json_decode($response->json('components.0.snapshot'), true, flags: JSON_THROW_ON_ERROR);

        expect($updated['data']['tenantId'])->toBe($tenant?->id ?? 'central');
        expect($updated['data']['databaseName'])->toBe($tenant?->tenancy_db_name ?? config('database.connections.central.database'));
        expect($updated['data']['count'])->toBe(1);
        Probe::assertCentral();
    }
});

it('rejects snapshots replayed between tenants or between platform and tenant', function (): void {
    $a = $this->tenantFixtures->create();
    $b = $this->tenantFixtures->create();

    foreach ([[$a, $b], [$a, null], [null, $a]] as [$source, $target]) {
        $initial = $this->getJson(Probe::url('/test/livewire', $source))->assertOk();
        $snapshot = tenantLivewireSnapshot($initial->json('html'));

        $this->postJson(
            Probe::url(Livewire::getUpdateUri(), $target),
            tenantLivewirePayload($snapshot),
            ['X-Livewire' => 'true'],
        )->assertForbidden();
        Probe::assertCentral();
    }
});

it('keeps Livewire unavailable for unknown tenants and invalid hosts', function (): void {
    foreach (['unknown-'.bin2hex(random_bytes(6)).'.', 'a.b.', '-invalid.'] as $prefix) {
        $url = 'http://'.$prefix.config('domains.platform').Livewire::getUpdateUri();

        $this->postJson($url, ['components' => []], ['X-Livewire' => 'true'])->assertNotFound();
        Probe::assertCentral();
    }
});
```

Replace `routes/testing.php` with the complete contents below.

```php
<?php

use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Facades\Validator;
use Livewire\Livewire;
use Stancl\Tenancy\Middleware\ScopeSessions;
use IslamDev\Core\Tests\Helpers\LivewireContextProbe;

if (app()->environment('testing')) {
    Livewire::component('testing.context-probe', LivewireContextProbe::class);
    $livewireProbe = function (): JsonResponse {
        return response()->json([
            'html' => Livewire::mount('testing.context-probe'),
            'csrf_token' => csrf_token(),
        ]);
    };

    $localePage = function (Request $request): Response {
        app('translator')->addNamespace(
            'core-presentation-fixture',
            base_path('plugins/islamdev/core/tests/Fixtures/Localization/lang'),
        );
        view()->addNamespace(
            'core-presentation-fixture',
            base_path('plugins/islamdev/core/tests/Fixtures/Localization'),
        );
        $errors = [];
        $validated = [];
        $status = 200;

        if ($request->isMethod('POST')) {
            $validator = Validator::make(
                $request->only(['name', 'email', 'amount', 'date']),
                [
                    'name' => ['required', 'string', 'max:255'],
                    'email' => ['required', 'email'],
                    'amount' => ['required', 'decimal:2'],
                    'date' => ['required', 'date_format:Y-m-d'],
                ],
                [
                    'required' => __('core::validation.required'),
                    'email' => __('core::validation.email'),
                ],
                __('core::validation.attributes'),
            );
            if ($validator->fails()) {
                $errors = $validator->errors()->messages();
                $status = 422;
            } else {
                $validated = $validator->validated();
            }
        }

        $formValues = [];
        foreach (['name' => '', 'email' => '', 'amount' => '1234.50', 'date' => '2026-10-25'] as $key => $default) {
            $value = $request->input($key, $default);
            $formValues[$key] = is_string($value) ? $value : '';
        }
        $sampleName = $request->query('sampleName', 'CrownFalcon العربية');
        $connection = DB::getDefaultConnection();

        return response()->view(
            'core-presentation-fixture::locale-page',
            [
                'resolvedLocale' => app()->getLocale(),
                'sessionLocale' => $request->session()->get('locale'),
                'sessionId' => $request->session()->getId(),
                'sessionOwner' => $request->session()->get('_tenant_id'),
                'scopeTenantId' => tenancy()->initialized ? tenant()->getTenantKey() : null,
                'scopeDatabase' => config("database.connections.{$connection}.database"),
                'authenticatedUserId' => $request->user()?->getAuthIdentifier(),
                'sampleAmount' => 1234.5,
                'sampleDate' => new DateTimeImmutable('2026-10-25T15:30:00+02:00'),
                'sampleName' => is_string($sampleName) ? $sampleName : '',
                'formValues' => $formValues,
                'validationErrors' => $errors,
                'validatedInput' => $validated,
            ],
            $status,
        );
    };

    Route::domain(config('domains.platform'))
        ->middleware('web')
        ->match(['GET', 'POST'], '/test/locale', $localePage)
        ->name('test.platform.locale');

    Route::domain(config('domains.platform'))
        ->middleware('web')
        ->get('/test/livewire', $livewireProbe)
        ->name('test.platform.livewire');

    Route::domain('{tenant}.' . config('domains.platform'))
        ->middleware([
            'web',
            ScopeSessions::class,
        ])
        ->where(['tenant' => '[a-z0-9](?:[a-z0-9-]{0,61}[a-z0-9])?'])
        ->prefix('test')
        ->name('test.')
        ->group(function () use ($livewireProbe, $localePage): void {
            Route::match(['GET', 'POST'], '/locale', $localePage)->name('locale');
            Route::get('/livewire', $livewireProbe)->name('livewire');
            Route::get('/ping', function () {
                return 'pong';
            })->name('ping');
            Route::get('/context', function () {
                return response()->json([
                    'tenant_id' => tenancy()->tenant->getTenantKey(),
                    'database' => DB::connection('tenant')
                        ->selectOne('SELECT current_database() AS name')->name,

                ]);
            })->name('context');
        });
}
```

Replace `tests/Feature/TenantInfrastructure/Isolation/StateRecoveryTest.php` with the complete contents below.

```php
<?php

use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Exceptions;
use Illuminate\Support\Facades\Redis;
use IslamDev\Core\Tests\Helpers\RequestProbe;
use Stancl\Tenancy\Events\TenancyBootstrapped;
use Tests\Support\StateProbe;

it('clears session and authenticated-user memory after a controller exception', function () {
    $a = $this->tenantFixtures->create();
    $b = $this->tenantFixtures->create();
    $probe = new StateProbe([$a, $b]);
    Exceptions::fake();
    try {
        $cookies = [];
        foreach ([[null, 'central'], [$a, 'A'], [$b, 'B']] as [$tenant, $value]) {
            $response = $probe->visit($this, $tenant, '/__step10/write', method: 'POST', data: ['value' => $value]);
            $response->assertOk();
            $cookies[$value] = $probe->cookies($response);
        }

        $probe->visit($this, $a, '/__step10/fail', $cookies['A'])->assertInternalServerError();
        Exceptions::assertReported(fn(RuntimeException $exception): bool => $exception->getMessage() === 'Intentional Step 10 request failure');

        foreach ([[$b, 'B'], [null, 'central'], [$a, 'A']] as [$tenant, $value]) {
            $probe->visit($this, $tenant, cookies: $cookies[$value])->assertOk()
                ->assertJsonPath('cache', $value)->assertJsonPath('session', $value)
                ->assertJsonPath('file', $value)->assertJsonPath('user', null);
        }
    } finally {
        $probe->cleanup();
    }
});

it('restores completed bootstrappers when Redis initialization fails and recovers on the next request', function () {
    $a = $this->tenantFixtures->create();
    $probe = new StateProbe([$a]);
    $originalPassword = config('database.redis.sessions.password');
    $originalRedis = app('redis');

    Exceptions::fake();

    try {
        $response = $probe->visit(
            $this,
            path: '/__step10/write',
            method: 'POST',
            data: ['value' => 'central'],
        );
        $response->assertOk();
        $cookies = $probe->cookies($response);

        config([
            'database.redis.sessions.password' => 'step10-intentionally-invalid',
        ]);
        app()->forgetInstance('redis');
        Redis::clearResolvedInstance('redis');

        try {
            $probe->visit($this, $a, checkRestored: false)
                ->assertInternalServerError();

            Exceptions::assertReported(\RedisException::class);
            RequestProbe::assertCentral();
        } finally {
            config(['database.redis.sessions.password' => $originalPassword]);
            app()->instance('redis', $originalRedis);
            Redis::clearResolvedInstance('redis');
        }

        $probe->assertRestored();

        $probe->visit(
            $this,
            $a,
            '/__step10/write',
            method: 'POST',
            data: ['value' => 'recovered'],
        )
            ->assertOk()
            ->assertJsonPath('cache', 'recovered')
            ->assertJsonPath('file', 'recovered');

        $probe->visit($this, cookies: $cookies)
            ->assertOk()
            ->assertJsonPath('session', 'central')
            ->assertJsonPath('cache', 'central')
            ->assertJsonPath('file', 'central');
    } finally {
        config(['database.redis.sessions.password' => $originalPassword]);
        app()->instance('redis', $originalRedis);
        Redis::clearResolvedInstance('redis');

        $probe->cleanup();
    }
});
it('restores all state after a final bootstrap listener throws and allows another initialization', function () {
    $a = $this->tenantFixtures->create();
    $b = $this->tenantFixtures->create();
    $probe = new StateProbe([$a, $b]);
    $armed = true;
    Event::listen(TenancyBootstrapped::class, function () use (&$armed): void {
        if ($armed) {
            $armed = false;
            throw new RuntimeException('Intentional Step 10 bootstrap failure');
        }
    });
    Exceptions::fake();
    try {
        $probe->visit($this, $a)->assertInternalServerError();
        Exceptions::assertReported(fn(RuntimeException $exception): bool => $exception->getMessage() === 'Intentional Step 10 bootstrap failure');
        expect($armed)->toBeFalse();
        foreach ([$b, $a, null] as $tenant) {
            $probe->visit($this, $tenant, '/__step10/write', method: 'POST', data: ['value' => 'healthy'])
                ->assertOk()->assertJsonPath('cache', 'healthy')->assertJsonPath('session', 'healthy')
                ->assertJsonPath('file', 'healthy')->assertJsonPath('user', null);
        }
    } finally {
        $armed = false;
        $probe->cleanup();
    }
});
```

### Repair the remaining registry and routing imports

Replace `tests/Support/TenantFixtures.php` with the complete contents below.

```php
<?php

namespace Tests\Support;

use IslamDev\Core\Tenancy\Models\Tenant;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use RuntimeException;
use Stancl\Tenancy\Database\Models\Domain;

class TenantFixtures {
    /** @var array<string, array{database: string, role: string}> */
    private array $owned = [];

    public function create(?string $label = null): Tenant {
        $label ??= 'test-' . bin2hex(random_bytes(6));
        if (Domain::query()->where('domain', $label)->exists()) {
            throw new RuntimeException('Fixture label already exists; refusing to adopt it.');
        }
        $exit = Artisan::call('tenants:create-local', ['subdomain' => $label]);
        $tenant = Domain::query()->where('domain', $label)->first()?->tenant;
        if ($tenant instanceof Tenant) {
            $this->remember($tenant);
        }
        if ($exit !== 0 || ! $tenant instanceof Tenant) {
            throw new RuntimeException('Test tenant creation failed: ' . Artisan::output());
        }

        return $tenant;
    }

    public function remember(Tenant $tenant): void {
        $this->owned[(string) $tenant->getTenantKey()] = [
            'database' => $tenant->tenancy_db_name,
            'role' => $tenant->tenancy_db_username,
        ];
    }

    public function cleanup(): void {
        require base_path('tests/bootstrap.php');
        tenancy()->end();
        DB::purge('tenant');
        DB::purge('provisioning_tenant');
        $admin = DB::connection('provisioning');
        foreach ($this->owned as $id => $resource) {
            $database = $resource['database'];
            $role = $resource['role'];
            if (
                ! preg_match('/\Acf_t_[a-f0-9]{32}\z/', $database)
                || ! preg_match('/\Acf_u_[a-f0-9]{32}\z/', $role)
            ) {
                throw new RuntimeException('Refusing to clean up unexpected fixture identifiers.');
            }
            $admin->unprepared('DROP DATABASE IF EXISTS "' . $database . '" WITH (FORCE)');
            $admin->unprepared('DROP ROLE IF EXISTS "' . $role . '"');
            DB::connection('central')->table('domains')->where('tenant_id', $id)->delete();
            DB::connection('central')->table('tenants')->where('id', $id)->delete();
            unset($this->owned[$id]);
        }
    }
}
```

Replace `tests/Support/ProvisioningProbe.php` with the complete contents below.

```php
<?php

namespace Tests\Support;

use IslamDev\Core\Tenancy\Models\Tenant;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use IslamDev\Core\Tenancy\Services\TenantMigrationPaths;
use PDO;
use PHPUnit\Framework\Assert;
use Ramsey\Uuid\Uuid;
use RuntimeException;

final class ProvisioningProbe
{
    public static function label(): string
    {
        return 'probe-'.bin2hex(random_bytes(6));
    }

    /** @return array{tenants: string, domains: string, databases: array, roles: array} */
    public static function snapshot(): array
    {
        return [
            'tenants' => hash('sha256', DB::connection('central')->table('tenants')->orderBy('id')->get()->toJson()),
            'domains' => hash('sha256', DB::connection('central')->table('domains')->orderBy('id')->get()->toJson()),
            'databases' => DB::connection('provisioning')->table('pg_database')->orderBy('datname')->pluck('datname')->all(),
            'roles' => DB::connection('provisioning')->table('pg_roles')->orderBy('rolname')->pluck('rolname')->all(),
        ];
    }

    public static function connect(?Tenant $tenant = null, ?string $database = null): PDO
    {
        $c = $tenant?->database()->connection() ?? config('database.connections.central');

        return new PDO(
            "pgsql:host={$c['host']};port={$c['port']};dbname=".($database ?? $c['database']).";sslmode={$c['sslmode']};connect_timeout=5",
            $c['username'],
            $c['password'],
            [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION],
        );
    }

    public static function assertCentralAndUnlocked(string $label): void
    {
        Assert::assertFalse(tenancy()->initialized);
        Assert::assertSame('central', DB::getDefaultConnection());
        $pdo = self::connect();
        $query = $pdo->prepare('SELECT CASE WHEN pg_try_advisory_lock(73401, hashtext(?)) THEN 1 ELSE 0 END');
        $query->execute([$label]);
        $locked = (int) $query->fetchColumn() === 1;
        try {
            Assert::assertTrue($locked, 'Provisioning left its advisory lock held by another connection.');
        } finally {
            if ($locked) {
                $pdo->prepare('SELECT pg_advisory_unlock(73401, hashtext(?))')->execute([$label]);
            }
        }
    }

    public static function reserve(TenantFixtures $fixtures): Tenant
    {
        $tenant = new Tenant;
        $tenant->id = (string) Str::uuid();
        $suffix = str_replace('-', '', $tenant->id);
        $tenant->tenancy_db_name = 'cf_t_'.$suffix;
        $tenant->tenancy_db_username = 'cf_u_'.$suffix;
        $tenant->tenancy_db_password = bin2hex(random_bytes(32));
        $fixtures->remember($tenant);

        return $tenant;
    }

    public static function attempt(string $label, ?Tenant $candidate = null): int
    {
        if ($candidate !== null) {
            Str::createUuidsUsing(fn () => Uuid::fromString($candidate->id));
        }
        try {
            return Artisan::call('tenants:create-local', ['subdomain' => $label, '--no-interaction' => true]);
        } finally {
            if ($candidate !== null) {
                Str::createUuidsNormally();
            }
        }
    }

    public static function migration(): string
    {
        require base_path('tests/bootstrap.php');
        $directory = app(TenantMigrationPaths::class)->resolve(new Tenant)[0];
        if (! is_dir($directory) && ! mkdir($directory, 0777, true) && ! is_dir($directory)) {
            throw new RuntimeException('Cannot create test migration directory.');
        }
        $path = $directory.'/2099_01_01_000000_step8_'.bin2hex(random_bytes(6)).'.php';
        $code = <<<'PHP'
<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    public function up(): void
    {
        config(['step8.migration_entered' => true]);
        DB::statement('CREATE TABLE step8_probe (id integer PRIMARY KEY, value text NOT NULL)');
        DB::table('step8_probe')->insert(['id' => 1, 'value' => 'preserve-me']);
        if (config('step8.fail_migration', false)) {
            throw new RuntimeException('Intentional Step 8 migration failure');
        }
    }

    public function down(): void
    {
        DB::statement('DROP TABLE IF EXISTS step8_probe');
    }
};
PHP;
        if (file_put_contents($path, $code) === false) {
            throw new RuntimeException('Cannot write test migration.');
        }

        return $path;
    }
}
```

Replace `tests/Support/StateProbe.php` with the complete contents below.

```php
<?php

namespace Tests\Support;

use IslamDev\Core\Tenancy\Models\Tenant;
use App\Models\User;
use Filament\Facades\Filament;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Redis;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Facades\Session;
use Illuminate\Support\Facades\Storage;
use Illuminate\Testing\TestResponse;
use PHPUnit\Framework\Assert;
use Stancl\Tenancy\Middleware\ScopeSessions;
use Tests\TestCase;


final class StateProbe {
    /**
     * Unique identifier used to separate this test's resources.
     */
    public readonly string $run;
    /**
     * Relative private-file path shared across the tested contexts.
     */
    public readonly string $file;
    /**
     * Session IDs grouped by tenant ID or the central context.
     * Example:
     * [
     *     'central' => ['session-id-1' => true],
     *     'tenant-uuid-a' => ['session-id-2' => true],
     *     'tenant-uuid-b' => ['session-id-3' => true],
     * ]
     *
     * @var array<string, array<string, true>>
     */
    private array $sessions = [];
    /**
     * Original storage paths and Redis prefixes used to verify restoration.
     *
     * Example:
     * [
     *     0 => '/var/www/html/storage',
     *     1 => '/var/www/html/storage/app/private/',
     *     2 => '/var/www/html/storage/app/public/',
     *     3 => 'crownfalcon-database-',
     *     4 => 'crownfalcon-database-',
     * ]
     *
     * @var array{
     *     0: string,
     *     1: string,
     *     2: string,
     *     3: string,
     *     4: string
     * }
     */
    private array $baseline;


    /**
     * Creates unique test resource names, records the original storage paths
     * and Redis prefixes, and registers platform and tenant test routes.
     *
     * The routes exercise cache, session, private-file, and authentication
     * behavior, including deliberate failures to verify state cleanup.
     *
     * @param array<Tenant> $tenants Tenants whose test resources will be cleaned up.
     */
    public function __construct(private array $tenants) {
        $this->run = 'step10_' . bin2hex(random_bytes(6));
        $this->file = $this->run . '/same.txt';
        $this->baseline = [
            storage_path(),
            Storage::disk('local')->path(''),
            Storage::disk('public')->path(''),
            Redis::connection('sessions')->client()->getOption(\Redis::OPT_PREFIX),
            Redis::connection('queue')->client()->getOption(\Redis::OPT_PREFIX),
        ];

        foreach ([config('domains.platform'), '{tenant}.' . config('domains.platform')] as $index => $domain) {
            Route::domain($domain)
                ->middleware($index === 0 ? ['web'] : ['web', ScopeSessions::class])
                ->match(['GET', 'POST'], '/__step10/{operation}', function (Request $request) {
                    $this->rememberSession($request->session()->getId());
                    $operation = $request->route('operation');
                    $guard = Auth::guard(Filament::getPanel('admin')->getAuthGuard());

                    if ($operation === 'write') {
                        $value = $request->input('value');
                        abort_unless(is_string($value), 422);
                        Cache::put($this->run, $value, 600);
                        $request->session()->put('step10_value', $value);
                        Storage::disk('local')->put($this->file, $value);
                    } elseif ($operation === 'clear') {
                        abort_unless(tenancy()->initialized, 403);
                        Cache::flush();
                    } elseif ($operation === 'fail') {
                        $guard->setUser(User::factory()->make(['id' => 987654]));
                        throw new \RuntimeException('Intentional Step 10 request failure');
                    } elseif ($operation === 'login') {
                        abort_if(tenancy()->initialized, 404);
                        abort_unless($guard->attempt($request->only('email', 'password')), 422);
                        $request->session()->regenerate();
                        $this->rememberSession($request->session()->getId());
                    }

                    return response()->json([
                        'cache' => Cache::get($this->run),
                        'session' => $request->session()->get('step10_value'),
                        'file' => Storage::disk('local')->exists($this->file)
                            ? Storage::disk('local')->get($this->file) : null,
                        'path' => Storage::disk('local')->path($this->file),
                        'user' => $guard->id(),
                        'session_id' => $request->session()->getId(),
                    ]);
                });
        }
    }

    /**
     * Sends a platform or tenant test request, validates any session cookie,
     * tracks its session ID for cleanup, and optionally checks state restoration.
     *
     * @param array<string, string> $cookies Request cookie names and values.
     * @param array<string, mixed> $data Request input values.
     */
    public function visit(
        TestCase $test,
        ?Tenant $tenant = null,
        string $path = '/__step10/read',
        array $cookies = [],
        string $method = 'GET',
        array $data = [],
        bool $checkRestored = true,
    ): TestResponse {
        $response = $test->call($method, RequestProbe::url($path, $tenant), $data, $cookies, [], [
            'HTTP_ACCEPT' => 'application/json',
        ]);
        $name = config('session.cookie');
        if ($cookie = $response->getCookie($name, false)) {
            Assert::assertEmpty($cookie->getDomain(), 'Session cookies must be host-only.');
            Assert::assertTrue($cookie->isHttpOnly());
            Assert::assertSame('/', $cookie->getPath());
            $this->sessions[$tenant?->id ?? 'central'][$response->getCookie($name)->getValue()] = true;
        }
        if ($checkRestored) {
            $this->assertRestored();
        }

        return $response;
    }

    /** @return array<string, string> */
    public function cookies(TestResponse $response): array {
        $name = config('session.cookie');
        $cookie = $response->getCookie($name, false);
        Assert::assertNotNull($cookie, 'Expected a real encrypted session cookie.');

        return [$name => $cookie->getValue()];
    }

    public function within(?Tenant $tenant, callable $callback): mixed {
        tenancy()->end();
        try {
            if ($tenant !== null) {
                tenancy()->initialize($tenant);
            }

            return $callback();
        } finally {
            tenancy()->end();
            $this->forgetSession();
        }
    }

    /** @param array<string, mixed> $values */
    public function seedSession(?Tenant $tenant, string $id, array $values): void {
        $this->within($tenant, function () use ($id, $values): void {
            $this->forgetSession();
            $store = app('session')->driver();
            $store->setId($id);
            $store->start();
            $store->put($values);
            $store->save();
            $this->rememberSession($id);
        });
    }

    public function assertRestored(): void {
        RequestProbe::assertCentral();
        Assert::assertSame($this->baseline, [
            storage_path(),
            Storage::disk('local')->path(''),
            Storage::disk('public')->path(''),
            Redis::connection('sessions')->client()->getOption(\Redis::OPT_PREFIX),
            Redis::connection('queue')->client()->getOption(\Redis::OPT_PREFIX),
        ]);
        Assert::assertNotInstanceOf(\Stancl\Tenancy\CacheManager::class, app('cache'));
        Assert::assertNull(tenancy()->getBootstrappersUsing);
        Assert::assertFalse(Auth::guard(Filament::getPanel('admin')->getAuthGuard())->hasUser());
        Assert::assertNull(app('session')->driver()->get('step10_value'));
    }

    public function cleanup(): void {
        foreach ([null, ...$this->tenants] as $tenant) {
            $this->within($tenant, function () use ($tenant): void {
                if ($tenant === null) {
                    Cache::forget($this->run);
                } else {
                    Cache::flush();
                }
                Storage::disk('local')->deleteDirectory($this->run);
                $this->forgetSession();
                foreach (array_keys($this->sessions[$tenant?->id ?? 'central'] ?? []) as $id) {
                    app('session')->driver()->getHandler()->destroy($id);
                }
            });
        }
        Storage::disk('public')->deleteDirectory($this->run);
    }

    private function rememberSession(string $id): void {
        $this->sessions[tenancy()->tenant?->getTenantKey() ?? 'central'][$id] = true;
    }

    private function forgetSession(): void {
        app('session')->forgetDrivers();
        app()->forgetInstance('session.store');
        Session::clearResolvedInstance('session');
        Auth::forgetGuards();
    }
}
```

Replace `tests/Support/QueueProbe.php` with the complete contents below.

```php
<?php

namespace Tests\Support;

use IslamDev\Core\Tenancy\Models\Tenant;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Bus;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Redis;
use Illuminate\Support\Facades\Storage;
use PHPUnit\Framework\Assert;
use Symfony\Component\Process\Process;

final class QueueProbe
{
    // Store this test run's unique identifier.
    public readonly string $run;

    // Map Laravel queue connection names to actual queue names.
    //
    // Example:
    // [
    //     'central' => 'step11_a1b2c3d4e5f6_central',
    //     'tenant'  => 'step11_a1b2c3d4e5f6_tenant',
    // ]
    //
    // A connection is configured in config/queue.php.
    // A queue is the named list of jobs consumed through that connection.
    /** @var array<string, string> */
    public array $queues;

    /** @param array<Tenant> $tenants */
    public function __construct(private array $tenants, bool $defaultQueues = false)
    {
        require base_path('tests/bootstrap.php');
        $this->run = 'step11_'.bin2hex(random_bytes(6));
        $this->queues = [
            'central' => $defaultQueues ? 'platform' : $this->run.'_central',
            'tenant' => $defaultQueues ? 'tenants' : $this->run.'_tenant',
        ];
        foreach ($this->queues as $connection => $queue) {
            // Require the queue to contain no existing jobs.
            //
            // Queue::connection() selects the Laravel queue connection.
            // size() checks the selected Redis queue's job count.
            //
            // This is especially important for default queues: the test
            // must not start by adopting unrelated pending work.
            Assert::assertSame(0, Queue::connection($connection)->size($queue), 'Queue must be empty before this test.');
        }
        foreach ([null, ...$tenants] as $tenant) {
            ProvisioningProbe::connect($tenant)->exec('CREATE TABLE "'.$this->run.'" (id integer PRIMARY KEY, marker text, database_name text, attempts integer, worker text)');
            $this->within($tenant, function () use ($tenant): void {
                $marker = $tenant?->id ?? 'central';
                Cache::put($this->run, $marker, 1800);
                Storage::disk('local')->put($this->run.'/seed.txt', $marker);
            });
        }
    }

    public function within(?Tenant $tenant, callable $callback): mixed
    {
        tenancy()->end();
        try {
            if ($tenant !== null) {
                tenancy()->initialize($tenant);
            }

            return $callback();
        } finally {
            tenancy()->end();
        }
    }

    // Dispatch one verification job.
    //
    // $tenant specifies the context active during dispatch.
    // $connection selects "central" or "tenant".
    // $record identifies the verification row.
    // $failure selects normal execution, "once", or "always" failure.
    public function dispatch(?Tenant $tenant, string $connection, int $record, string $failure = ''): void
    {
        $this->within($tenant, function () use ($tenant, $connection, $record, $failure): void {
            Bus::dispatch((new QueueProbeJob($this->run, $record, $connection === 'central' ? null : $tenant?->id, $failure))
                ->onConnection($connection)->onQueue($this->queues[$connection]));
        });
    }

    // Return decoded payloads currently waiting in the selected ready queue.
    //
    // This reads the normal pending Redis list. It does not include the
    // separate delayed or reserved collections.
    /** @return array<array<string, mixed>> */
    public function payloads(string $connection): array
    {
        return array_map(
            fn (string $payload): array => json_decode($payload, true, flags: JSON_THROW_ON_ERROR),
            Redis::connection('queue')->lrange('queues:'.$this->queues[$connection], 0, -1),
        );
    }

    // Run a separate worker process and inspect its attempt observations.
    //
    // $attempts is the total number of attempts expected across all jobs.
    // For example, one retrying job can contribute two attempts.
    //
    // $tries is the maximum attempts allowed per job by the worker.
    /** @return array<array<string, mixed>> */
    public function work(string $connection, int $attempts, int $tries = 3): array
    {
        $journal = '/work/'.$this->run.'.jsonl';
        if (is_file($journal)) {
            unlink($journal);
        }
        //
        // The command is passed as separate arguments rather than a shell
        // command string.
        //
        // base_path() sets its working directory to the Laravel project.
        // timeout: 90 limits the process's total running time to 90 seconds.
        $process = new Process([
            PHP_BINARY,
            'tests/Support/queue-worker.php',
            $connection,
            $this->queues[$connection],
            $this->run,
            (string) $attempts,
            (string) $tries,
        ], base_path(), timeout: 90);
        $process->run();
        Assert::assertTrue($process->isSuccessful(), $process->getOutput().$process->getErrorOutput());
        Assert::assertFileExists($journal);
        $rows = array_map(fn (string $line): array => json_decode($line, true, flags: JSON_THROW_ON_ERROR), file($journal, FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES));
        Assert::assertCount($attempts, $rows, 'Worker did not process every expected attempt.');
        foreach ($rows as $row) {
            Assert::assertTrue($row['restored'], json_encode($row));
        }
        Assert::assertCount(1, array_unique(array_column($rows, 'pid')), 'Expected one reused worker process.');

        return $rows;
    }

    // Read verification records from a specific database.
    // Passing null reads the central database.
    /** @return array<array<string, mixed>> */
    public function rows(?Tenant $tenant = null): array
    {
        return ProvisioningProbe::connect($tenant)->query('SELECT * FROM "'.$this->run.'" ORDER BY id')->fetchAll(\PDO::FETCH_ASSOC);
    }

    // Find failed-job records belonging to this test run.
    public function failed(): Collection
    {
        return DB::connection('central')->table('failed_jobs')
            ->whereIn('queue', array_values($this->queues))->where('payload', 'like', '%'.$this->run.'%')->get();
    }

    // Repeatedly check a condition until it succeeds or the timeout expires.
    //
    // This is useful when a separate worker/container is still processing.
    public static function waitUntil(callable $condition, string $message, int $seconds = 90): void
    {
        $deadline = microtime(true) + $seconds;
        do {
            clearstatcache();
            if ($condition()) {
                return;
            }
            usleep(100000);
        } while (microtime(true) < $deadline);
        Assert::fail($message);
    }

    // Remove the queue probe's resources after the test.
    //
    // Tests should call this from a finally block so it also runs
    // when an assertion or worker operation fails.
    public function cleanup(): void
    {
        tenancy()->end();
        foreach ($this->queues as $connection => $queue) {
            Queue::connection($connection)->clear($queue);
        }
        DB::connection('central')->table('failed_jobs')->whereIn('uuid', $this->failed()->pluck('uuid'))->delete();
        foreach ([null, ...$this->tenants] as $tenant) {
            $this->within($tenant, function (): void {
                Cache::forget($this->run);
                Storage::disk('local')->deleteDirectory($this->run);
            });
            ProvisioningProbe::connect($tenant)->exec('DROP TABLE IF EXISTS "'.$this->run.'"');
        }
        $journal = '/work/'.$this->run.'.jsonl';
        if (is_file($journal)) {
            unlink($journal);
        }
    }
}
```

Replace `tests/Support/infrastructure-check.php` with the complete contents below.

```php
<?php

use IslamDev\Core\Tenancy\Models\Tenant;
use Illuminate\Contracts\Console\Kernel;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Redis;
use Illuminate\Support\Facades\Storage;
use IslamDev\Core\CoreServiceProvider;
use PHPUnit\Framework\Assert;
use Symfony\Component\Process\Process;
use Tests\Support\NginxProbe;
use Tests\Support\ProvisioningProbe;
use Tests\Support\QueueProbe;
use Tests\Support\TenantFixtures;

require dirname(__DIR__).'/bootstrap.php';
$app = require dirname(__DIR__, 2).'/bootstrap/app.php';
$app->make(Kernel::class)->bootstrap();
$phase = $argv[1] ?? '';
$statePath = '/work/step12.json';

function step12Within(?Tenant $tenant, callable $callback): mixed
{
    tenancy()->end();
    try {
        if ($tenant !== null) {
            tenancy()->initialize($tenant);
        }

        return $callback();
    } finally {
        tenancy()->end();
    }
}

function step12Paused(): void
{
    QueueProbe::waitUntil(
        fn (): bool => is_file('/work/worker-central-paused') && is_file('/work/worker-tenant-paused'),
        'Both Compose workers must be paused.',
    );
    Assert::assertFileDoesNotExist('/work/step11-workers-enabled');
}

if ($phase === 'failure') {
    Assert::assertFalse(@fsockopen('127.0.0.1', 9000, timeout: 2));
    $process = new Process(['app-entrypoint', 'php-fpm'], base_path(), [
        'DB_PASSWORD' => 'step12-intentionally-invalid-password',
    ], timeout: 120);
    $process->run();
    Assert::assertFalse($process->isSuccessful(), 'Invalid credentials must stop app startup.');
    Assert::assertStringContainsString('SQLSTATE', $process->getOutput().$process->getErrorOutput());
    Assert::assertFalse(@fsockopen('127.0.0.1', 9000, timeout: 2), 'PHP-FPM must not serve after initialization fails.');
    echo "PASS: initialization failure prevents PHP-FPM readiness\n";
    exit(0);
}

if ($phase === 'prepare') {
    Assert::assertFileDoesNotExist($statePath, 'Use a fresh disposable project.');
    step12Paused();
    $migrator = app('migrator');
    Assert::assertContains(CoreServiceProvider::centralMigrationPath(), $migrator->paths());
    $files = $migrator->getMigrationFiles([
        ...$migrator->paths(),
        database_path('migrations'),
    ]);
    Assert::assertCount(7, $files, 'Expected the seven historical central migrations.');
    $ran = $migrator->getRepository()->getRan();
    Assert::assertNotEmpty($ran);
    Assert::assertSame([], array_values(array_diff(array_keys($files), $ran)), 'Startup left pending central migrations.');
    Assert::assertSame(0, DB::table('users')->count(), 'Startup must not seed users.');
    Assert::assertSame(0, Artisan::call('db:seed', ['--no-interaction' => true]));
    Assert::assertSame(1, DB::table('users')->where('email', 'admin@gmail.com')->count());
    echo "PASS: automatic central migrations and manual seeding\n";

    $fixtures = new TenantFixtures;
    $tenants = [$fixtures->create(), $fixtures->create()];
    $probe = new QueueProbe($tenants, defaultQueues: true);
    $run = $probe->run;
    $registry = ProvisioningProbe::snapshot();
    foreach ([null, ...$tenants] as $tenant) {
        $marker = $tenant?->id ?? 'central';
        ProvisioningProbe::connect($tenant)->prepare('INSERT INTO "'.$run.'" (id, marker) VALUES (0, ?)')->execute([$marker]);
        step12Within($tenant, function () use ($run, $marker): void {
            Redis::connection('sessions')->set($run, $marker);
        });
        if ($tenant !== null) {
            Assert::assertSame(0, Artisan::call('tenants:create-local', [
                'subdomain' => $tenant->domains()->value('domain'), '--no-interaction' => true,
            ]));
        }
        Assert::assertSame($marker, ProvisioningProbe::connect($tenant)->query('SELECT marker FROM "'.$run.'" WHERE id = 0')->fetchColumn());
        $probe->dispatch($tenant, $tenant === null ? 'central' : 'tenant', 1);
    }
    Assert::assertSame($registry, ProvisioningProbe::snapshot(), 'Healthy repeat creation changed registry or resources.');
    $state = ['run' => $run, 'tenants' => array_map(fn (Tenant $tenant): string => $tenant->id, $tenants), 'registry' => $registry, 'migrations' => $ran];
    Assert::assertNotFalse(file_put_contents($statePath, json_encode($state, JSON_THROW_ON_ERROR)));
    Assert::assertSame(1, Queue::connection('central')->size('platform'));
    Assert::assertSame(2, Queue::connection('tenant')->size('tenants'));
    echo "PASS: two tenants, repeat creation, database/Redis/private-file markers and pending jobs prepared\n";
    exit(0);
}

if ($phase !== 'verify') {
    throw new RuntimeException('Use prepare, verify, or failure.');
}

step12Paused();
$state = json_decode(file_get_contents($statePath), true, flags: JSON_THROW_ON_ERROR);
$run = $state['run'];
Assert::assertMatchesRegularExpression('/\Astep11_[a-f0-9]{12}\z/', $run);
$tenants = array_map(fn (string $id): Tenant => Tenant::findOrFail($id), $state['tenants']);
Assert::assertSame($state['registry'], ProvisioningProbe::snapshot());
Assert::assertSame($state['migrations'], app('migrator')->getRepository()->getRan());
Assert::assertSame(1, DB::table('users')->where('email', 'admin@gmail.com')->count());
NginxProbe::ready();
foreach ([null, ...$tenants] as $tenant) {
    $marker = $tenant?->id ?? 'central';
    Assert::assertSame($marker, ProvisioningProbe::connect($tenant)->query('SELECT marker FROM "'.$run.'" WHERE id = 0')->fetchColumn());
    step12Within($tenant, function () use ($run, $marker): void {
        Assert::assertSame($marker, Cache::get($run));
        Assert::assertSame($marker, Redis::connection('sessions')->get($run));
        Assert::assertSame($marker, Storage::disk('local')->get($run.'/seed.txt'));
    });
    $host = ($tenant === null ? '' : $tenant->domains()->value('domain').'.').config('domains.platform');
    $response = NginxProbe::request($host, $tenant === null ? '/up' : '/test/context');
    Assert::assertSame(200, $response->status(), $host);
    if ($tenant !== null) {
        Assert::assertSame($tenant->id, $response->json('tenant_id'));
        Assert::assertSame($tenant->tenancy_db_name, $response->json('database'));
    }
}
Assert::assertSame(1, Queue::connection('central')->size('platform'));
Assert::assertSame(2, Queue::connection('tenant')->size('tenants'));
echo "PASS: PostgreSQL, Redis, private files and pending jobs survived container recreation\n";

try {
    touch('/work/step11-workers-enabled');
    QueueProbe::waitUntil(function () use ($run, $tenants): bool {
        foreach ([null, ...$tenants] as $tenant) {
            if ((int) ProvisioningProbe::connect($tenant)->query('SELECT count(*) FROM "'.$run.'" WHERE id = 1')->fetchColumn() !== 1) {
                return false;
            }
        }

        return true;
    }, 'Recreated workers did not process all persisted jobs.');
    foreach ([null, ...$tenants] as $tenant) {
        $row = ProvisioningProbe::connect($tenant)->query('SELECT * FROM "'.$run.'" WHERE id = 1')->fetch(PDO::FETCH_ASSOC);
        Assert::assertSame($tenant?->id ?? 'central', $row['marker']);
        Assert::assertSame($tenant?->tenancy_db_name ?? config('database.connections.central.database'), $row['database_name']);
        Assert::assertSame(1, (int) $row['attempts']);
    }
    QueueProbe::waitUntil(fn (): bool => Queue::connection('central')->size('platform') === 0 && Queue::connection('tenant')->size('tenants') === 0, 'Queues did not drain.');
    Assert::assertSame(0, DB::table('failed_jobs')->where('payload', 'like', '%'.$run.'%')->count());
    echo "PASS: recreated Compose workers processed persisted platform and tenant jobs in their own contexts\n";
} finally {
    if (is_file('/work/step11-workers-enabled')) {
        unlink('/work/step11-workers-enabled');
    }
    Cache::forever('illuminate:queue:restart', 'step12-stop-'.bin2hex(random_bytes(6)));
    step12Paused();
}
```

Replace `tests/Feature/TenantInfrastructure/Isolation/CacheIsolationTest.php` with the complete contents below.

```php
<?php

use Tests\Support\StateProbe;
use IslamDev\Core\Tenancy\Models\Tenant;

it('isolates identical cache keys and preserves other caches and sessions when one tenant is cleared', function () {
    /* @var Tenant $a */
    $a = $this->tenantFixtures->create();
    /* @var Tenant $b */
    $b = $this->tenantFixtures->create();
    $probe = new StateProbe([$a, $b]);
    try {
        $contexts = [[null, 'central'], [$a, 'A'], [$b, 'B']];
        $cookies = [];
        foreach ($contexts as [$tenant, $value]) {
            $response = $probe->visit($this, $tenant, '/__step10/write', method: 'POST', data: ['value' => $value]);
            $response->assertOk()->assertJsonPath('cache', $value);
            $cookies[$value] = $probe->cookies($response);
        }

        $probe->visit($this, $a, '/__step10/clear', $cookies['A'], 'POST')->assertOk()->assertJsonPath('cache', null);

        foreach ($contexts as [$tenant, $value]) {
            $probe->visit($this, $tenant, cookies: $cookies[$value])->assertOk()
                ->assertJsonPath('cache', $value === 'A' ? null : $value)
                ->assertJsonPath('session', $value)
                ->assertJsonPath('file', $value);
        }
    } finally {
        $probe->cleanup();
    }
});

it('isolates the same logical lock across contexts and retains ownership through cache clearing', function () {
    $a = $this->tenantFixtures->create();
    $b = $this->tenantFixtures->create();
    $probe = new StateProbe([$a, $b]);
    $locks = [];
    try {
        foreach ([null, $a, $b] as $tenant) {
            $probe->within($tenant, function () use ($probe, &$locks): void {
                $lock = context_lock($probe->run, 120);
                $locks[] = $lock;
                expect($lock->get())->toBeTrue();
                expect(context_lock($probe->run, 120)->get())->toBeFalse();
                expect(context_lock($probe->run, 120)->release())->toBeFalse();
            });
        }
        $probe->within($a, function () use ($probe): void {
            \Illuminate\Support\Facades\Cache::flush();
            expect(context_lock($probe->run, 120)->get())->toBeFalse();
        });
        foreach ([null, $a, $b] as $index => $tenant) {
            expect($locks[$index]->release())->toBeTrue();
            $probe->within($tenant, function () use ($probe): void {
                expect(context_lock($probe->run)->get(fn(): string => 'acquired'))->toBe('acquired');
            });
        }
        $probe->assertRestored();
    } finally {
        foreach ($locks as $lock) {
            $lock->release();
        }
        $probe->cleanup();
    }
});

it('rejects a context lock without a bounded positive lifetime', function (int $seconds) {
    expect(fn() => context_lock('invalid-lifetime', $seconds))->toThrow(InvalidArgumentException::class);
})->with([0, -1]);
```

Replace `plugins/islamdev/core/tests/Helpers/CentralMigrationProbe.php` with the complete contents below.

```php
<?php

namespace IslamDev\Core\Tests\Helpers;

use IslamDev\Core\Tenancy\Models\Tenant;
use Illuminate\Filesystem\Filesystem;
use Illuminate\Support\Facades\DB;
use IslamDev\Core\CoreServiceProvider;
use IslamDev\Core\Tenancy\Services\TenantMigrationPaths;
use RuntimeException;
use Symfony\Component\Process\Process;
use Throwable;

final class CentralMigrationProbe
{
    public const array MIGRATIONS = [
        '0001_01_01_000000_create_users_table',
        '0001_01_01_000001_create_cache_table',
        '0001_01_01_000002_create_jobs_table',
        '2019_09_15_000010_create_tenants_table',
        '2019_09_15_000020_create_domains_table',
        '2026_09_07_090946_create_permission_tables',
        '2026_09_14_105556_add_database_credentials_to_tenants_table',
    ];

    private string $token;

    private string $directory;

    private string $sentinelPath;

    private string $wrongSchemaPath;

    private bool $ownsSentinel = false;

    private bool $ownsDirectory = false;

    /** @var list<string> */
    private array $ownedDatabases = [];

    public function __construct()
    {
        require base_path('tests/bootstrap.php');

        if (config('database.connections.provisioning.host') !== 'postgres'
            || config('database.connections.provisioning.database') !== 'postgres'
            || config('database.connections.provisioning.username') !== 'postgres'
            || config('database.connections.central.database') !== 'crownfalcon_test'
            || config('database.connections.central.username') !== 'crownfalcon_test_app') {
            throw new RuntimeException('Migration probes require the isolated PostgreSQL test configuration.');
        }

        $this->token = bin2hex(random_bytes(12));
        $this->directory = '/work/core-migrations16-'.$this->token;
        $this->sentinelPath = app(TenantMigrationPaths::class)->resolve(new Tenant)[0].'/2099_01_01_000016_core16_'.$this->token.'.php';
        $this->wrongSchemaPath = CoreServiceProvider::centralMigrationPath().'/2099_01_01_000017_core16_'.$this->token.'.php';

        if (file_exists($this->sentinelPath) || file_exists($this->wrongSchemaPath)) {
            throw new RuntimeException('Refusing to adopt an existing migration fixture.');
        }

        try {
            if (! mkdir($this->directory, 0700)) {
                throw new RuntimeException('Could not create the migration probe workspace.');
            }
            $this->ownsDirectory = true;

            $this->ownsSentinel = true;
            if (! copy(base_path('plugins/islamdev/core/tests/Fixtures/Migrations/tenant-sentinel.php'), $this->sentinelPath)) {
                throw new RuntimeException('Could not install the tenant-only migration sentinel.');
            }

            foreach (['cf_core16_'.$this->token, 'cf_core16_'.$this->token.'_tenant'] as $database) {
                if (DB::connection('provisioning')->table('pg_database')->where('datname', $database)->exists()) {
                    throw new RuntimeException('Refusing to adopt an existing probe database.');
                }

                DB::connection('provisioning')->unprepared('CREATE DATABASE "'.$database.'" OWNER "crownfalcon_test_app"');
                $this->ownedDatabases[] = $database;
            }
        } catch (Throwable $exception) {
            $this->cleanup();
            throw $exception;
        }
    }

    /** @return array{mode: string, passed: bool} */
    public function run(string $mode): array
    {
        $process = new Process(
            [PHP_BINARY, base_path('plugins/islamdev/core/tests/Helpers/central-migration-boot.php'), $mode, $this->token],
            base_path(),
            [
                'APP_CONFIG_CACHE' => $this->directory.'/config.php',
                'APP_SERVICES_CACHE' => $this->directory.'/services.php',
                'APP_PACKAGES_CACHE' => $this->directory.'/packages.php',
                'APP_ROUTES_CACHE' => $this->directory.'/routes.php',
                'APP_EVENTS_CACHE' => $this->directory.'/events.php',
            ],
        );
        $process->setTimeout(90);
        $process->mustRun();

        $result = json_decode($process->getOutput(), true, 512, JSON_THROW_ON_ERROR);

        if (! is_array($result) || array_keys($result) !== ['mode', 'passed']
            || ! is_string($result['mode']) || ! is_bool($result['passed'])) {
            throw new RuntimeException('Invalid migration probe result.');
        }

        return $result;
    }

    public function cleanup(): void
    {
        $failure = null;

        foreach ($this->ownedDatabases as $index => $database) {
            try {
                if (! preg_match('/\Acf_core16_[a-f0-9]{24}(?:_tenant)?\z/', $database)) {
                    throw new RuntimeException('Refusing unsafe database cleanup.');
                }

                DB::connection('provisioning')->unprepared('DROP DATABASE "'.$database.'" WITH (FORCE)');
                unset($this->ownedDatabases[$index]);

                if (DB::connection('provisioning')->table('pg_database')->where('datname', $database)->exists()) {
                    throw new RuntimeException('Probe database survived cleanup.');
                }
            } catch (Throwable $exception) {
                $failure ??= $exception;
            }
        }

        foreach ([$this->wrongSchemaPath, ...($this->ownsSentinel ? [$this->sentinelPath] : [])] as $path) {
            if (is_file($path) && ! unlink($path)) {
                $failure ??= new RuntimeException('Could not remove an owned migration fixture.');
            }
        }
        $this->ownsSentinel = false;

        if ($this->ownsDirectory) {
            if (! (new Filesystem)->deleteDirectory($this->directory)) {
                $failure ??= new RuntimeException('Could not remove the migration probe workspace.');
            } else {
                $this->ownsDirectory = false;
            }
        }

        if ($failure !== null) {
            throw $failure;
        }
    }
}
```

Replace `plugins/islamdev/core/tests/Helpers/central-migration-boot.php` with the complete contents below.

```php
<?php

declare(strict_types=1);

use IslamDev\Core\Tenancy\Models\Tenant;
use App\Models\User;
use Illuminate\Contracts\Console\Kernel;
use Illuminate\Database\Events\MigrationStarted;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Schema;
use IslamDev\Core\CoreServiceProvider;
use IslamDev\Core\Tenancy\Services\TenantMigrationPaths;
use IslamDev\Core\Tests\Helpers\CentralMigrationProbe;
use PHPUnit\Framework\Assert;

require dirname(__DIR__).'/bootstrap.php';

$mode = $argv[1] ?? '';
$token = $argv[2] ?? '';
$guardModes = ['guard-default', 'guard-explicit', 'guard-path', 'guard-credential', 'guard-rollback', 'guard-schema'];

if (! in_array($mode, ['fresh', 'upgrade', ...$guardModes], true)
    || ! preg_match('/\A[a-f0-9]{24}\z/', $token)
    || realpath('/work/core-migrations16-'.$token) !== '/work/core-migrations16-'.$token) {
    throw new RuntimeException('Invalid migration probe invocation.');
}

$app = require dirname(__DIR__, 5).'/bootstrap/app.php';
$app->make(Kernel::class)->bootstrap();

Assert::assertSame('crownfalcon_test', config('database.connections.central.database'));
Assert::assertSame('postgres', config('database.connections.central.host'));
Assert::assertSame('central', config('tenancy.database.central_connection'));
Assert::assertSame('central', DB::getDefaultConnection());

$centralDatabase = 'cf_core16_'.$token;
$tenantDatabase = $centralDatabase.'_tenant';

foreach ([$centralDatabase, $tenantDatabase] as $database) {
    $owner = DB::connection('provisioning')->selectOne(
        'SELECT pg_get_userbyid(datdba) AS owner FROM pg_database WHERE datname = ?',
        [$database],
    );
    Assert::assertSame('crownfalcon_test_app', $owner?->owner);
}

$central = config('database.connections.central');
config([
    'database.connections.central.database' => $centralDatabase,
    'database.connections.tenant' => [...$central, 'database' => $tenantDatabase],
    'permission.cache.store' => 'array',
]);
DB::purge('central');
DB::purge('tenant');

Assert::assertSame($centralDatabase, DB::connection('central')->selectOne('SELECT current_database() AS name')->name);
Assert::assertSame($tenantDatabase, DB::connection('tenant')->selectOne('SELECT current_database() AS name')->name);
Assert::assertSame([], Schema::connection('central')->getTableListing('public', false));
Assert::assertSame([], Schema::connection('tenant')->getTableListing('public', false));

$started = [];
Event::listen(MigrationStarted::class, function (MigrationStarted $event) use (&$started): void {
    $started[] = [
        'name' => $event->name,
        'method' => $event->method,
        'file' => (new ReflectionClass($event->migration))->getFileName(),
    ];
});

/** @param array<string, mixed> $options */
function core16Migrate(array $options = []): void
{
    Assert::assertSame(0, Artisan::call('migrate', [
        '--database' => 'central',
        '--force' => true,
        '--no-interaction' => true,
        ...$options,
    ]), Artisan::output());
}

/** @return array{tables: list<string>, columns: array<string, list<string>>, rows: array<string, list<array<string, mixed>>>} */
function core16Snapshot(string $connection): array
{
    $tables = Schema::connection($connection)->getTableListing('public', false);
    sort($tables);
    $columns = [];
    $rows = [];

    foreach ($tables as $table) {
        $columns[$table] = Schema::connection($connection)->getColumnListing($table);
        $rows[$table] = DB::connection($connection)->table($table)->get()
            ->map(fn (object $row): array => (array) $row)
            ->sortBy(fn (array $row): string => json_encode($row, JSON_THROW_ON_ERROR))
            ->values()->all();
    }

    return ['tables' => $tables, 'columns' => $columns, 'rows' => $rows];
}

function core16SeedHistory(): void
{
    $user = User::factory()->create(['name' => 'Pre-Core user', 'email' => 'before-core@example.test']);
    $time = '2026-10-27 12:00:00';
    DB::table('password_reset_tokens')->insert(['email' => $user->email, 'token' => 'old-reset-token', 'created_at' => $time]);
    DB::table('sessions')->insert(['id' => 'old-session', 'user_id' => $user->id, 'payload' => 'old-session-data', 'last_activity' => 1793102400]);
    DB::table('cache')->insert(['key' => 'old-cache', 'value' => 'old-value', 'expiration' => 2000000000]);
    DB::table('cache_locks')->insert(['key' => 'old-lock', 'owner' => 'old-owner', 'expiration' => 2000000000]);
    DB::table('jobs')->insert(['queue' => 'old-queue', 'payload' => '{"historical":true}', 'attempts' => 0, 'available_at' => 1793102400, 'created_at' => 1793102400]);
    DB::table('job_batches')->insert(['id' => 'old-batch', 'name' => 'Old batch', 'total_jobs' => 1, 'pending_jobs' => 1, 'failed_jobs' => 0, 'failed_job_ids' => '[]', 'created_at' => 1793102400]);
    DB::table('failed_jobs')->insert(['uuid' => '00000000-0000-4000-8000-000000000016', 'connection' => 'central', 'queue' => 'old-queue', 'payload' => '{}', 'exception' => 'Historical fixture', 'failed_at' => $time]);
    DB::table('tenants')->insert([
        'id' => 'pre-core-tenant', 'data' => '{"label":"preserve"}',
        'created_at' => $time, 'updated_at' => $time,
        'tenancy_db_name' => 'historic_database', 'tenancy_db_username' => 'historic_role',
        'tenancy_db_password' => 'opaque-historical-fixture-value',
    ]);
    DB::table('domains')->insert(['domain' => 'pre-core-domain', 'tenant_id' => 'pre-core-tenant', 'created_at' => $time, 'updated_at' => $time]);
    DB::table('permissions')->insert(['id' => 16, 'name' => 'historical.permission', 'guard_name' => 'web']);
    DB::table('roles')->insert(['id' => 16, 'name' => 'Historical role', 'guard_name' => 'web']);
    DB::table('model_has_permissions')->insert(['permission_id' => 16, 'model_type' => $user->getMorphClass(), 'model_id' => $user->id]);
    DB::table('model_has_roles')->insert(['role_id' => 16, 'model_type' => $user->getMorphClass(), 'model_id' => $user->id]);
    DB::table('role_has_permissions')->insert(['permission_id' => 16, 'role_id' => 16]);
}

$historicalPath = base_path('plugins/islamdev/core/tests/Fixtures/Migrations/BeforeCore/database/migrations');
$options = $mode === 'upgrade' ? ['--path' => [$historicalPath], '--realpath' => true] : [];
core16Migrate($options);

Assert::assertSame(CentralMigrationProbe::MIGRATIONS, DB::connection('central')->table('migrations')->orderBy('migration')->pluck('migration')->all());
Assert::assertSame(CentralMigrationProbe::MIGRATIONS, array_column($started, 'name'));
$expectedPath = realpath($mode === 'upgrade' ? $historicalPath : CoreServiceProvider::centralMigrationPath());
foreach ($started as $event) {
    Assert::assertSame('up', $event['method']);
    Assert::assertSame($expectedPath, dirname($event['file']));
}

$tables = [
    'users', 'password_reset_tokens', 'sessions', 'cache', 'cache_locks',
    'jobs', 'job_batches', 'failed_jobs', 'tenants', 'domains', 'permissions',
    'roles', 'model_has_permissions', 'model_has_roles', 'role_has_permissions', 'migrations',
];
sort($tables);
Assert::assertSame($tables, core16Snapshot('central')['tables']);
Assert::assertTrue(Schema::connection('central')->hasColumns('tenants', ['tenancy_db_name', 'tenancy_db_username', 'tenancy_db_password']));
Assert::assertSame(0, DB::connection('central')->table('users')->count());

if ($mode === 'fresh') {
    $before = core16Snapshot('central');
    $started = [];
    core16Migrate();
    Assert::assertSame([], $started, 'Repeat migration executed a migration body.');
    Assert::assertSame($before, core16Snapshot('central'));
} else {
    core16SeedHistory();
    $before = core16Snapshot('central');

    if ($mode === 'upgrade') {
        $started = [];
        core16Migrate();
        Assert::assertSame([], $started, 'The Core path reran a historical migration.');
        Assert::assertSame($before, core16Snapshot('central'));
        core16Migrate();
        Assert::assertSame([], $started);
        Assert::assertSame($before, core16Snapshot('central'));
        Assert::assertSame('before-core@example.test', DB::connection('central')->table('users')->value('email'));
    } else {
        $sentinelPath = app(TenantMigrationPaths::class)->resolve(new Tenant)[0].'/2099_01_01_000016_core16_'.$token.'.php';
        $sentinelName = basename($sentinelPath, '.php');
        Assert::assertTrue(is_file($sentinelPath));
        core16Migrate(['--database' => 'tenant', '--path' => [$sentinelPath], '--realpath' => true]);
        Assert::assertSame('tenant-preserved', DB::connection('tenant')->table('core16_tenant_only')->value('marker'));
        Assert::assertFalse(Schema::connection('central')->hasTable('core16_tenant_only'));
        Assert::assertSame($before, core16Snapshot('central'));

        $credential = '2026_09_14_105556_add_database_credentials_to_tenants_table';
        $command = 'migrate';
        $attempt = ['--database' => 'tenant'];

        switch ($mode) {
            case 'guard-default':
                $attempt = [];
                break;
            case 'guard-path':
                $attempt['--path'] = [CoreServiceProvider::centralMigrationPath()];
                $attempt['--realpath'] = true;
                break;
            case 'guard-credential':
                $attempt['--path'] = [CoreServiceProvider::centralMigrationPath().'/'.$credential.'.php'];
                $attempt['--realpath'] = true;
                break;
            case 'guard-rollback':
                DB::connection('tenant')->table('migrations')->insert(['migration' => $credential, 'batch' => 2]);
                $command = 'migrate:rollback';
                $attempt['--path'] = [CoreServiceProvider::centralMigrationPath().'/'.$credential.'.php'];
                $attempt['--realpath'] = true;
                break;
            case 'guard-schema':
                $wrongPath = CoreServiceProvider::centralMigrationPath().'/2099_01_01_000017_core16_'.$token.'.php';
                if (! copy(base_path('plugins/islamdev/core/tests/Fixtures/Migrations/wrong-schema.php'), $wrongPath)) {
                    throw new RuntimeException('Could not install the wrong-schema migration fixture.');
                }
                $attempt = ['--database' => 'central', '--path' => [$wrongPath], '--realpath' => true];
                break;
        }

        $tenantBefore = core16Snapshot('tenant');
        DB::setDefaultConnection('tenant');
        $rejected = false;

        try {
            Artisan::call($command, [...$attempt, '--force' => true, '--no-interaction' => true]);
        } catch (LogicException $exception) {
            Assert::assertSame(
                'Core central migrations require the central connection for both schema execution and migration history.',
                $exception->getMessage(),
            );
            $rejected = true;
        }

        Assert::assertTrue($rejected, 'Unsafe migration command was not rejected.');
        Assert::assertSame('tenant', DB::getDefaultConnection());
        Assert::assertSame($before, core16Snapshot('central'));
        Assert::assertSame($tenantBefore, core16Snapshot('tenant'));
        DB::setDefaultConnection('central');
        core16Migrate(['--database' => 'tenant', '--path' => [$sentinelPath], '--realpath' => true]);
        Assert::assertSame($tenantBefore, core16Snapshot('tenant'));
        Assert::assertSame('central', DB::getDefaultConnection());
        Assert::assertTrue(DB::connection('tenant')->table('migrations')->where('migration', $sentinelName)->exists());
    }
}

Assert::assertFalse(Schema::connection('central')->hasTable('core16_tenant_only'));
Assert::assertSame(0, DB::connection('central')->table('migrations')->where('migration', 'like', '%core16_%')->count());
DB::purge('tenant');
DB::purge('central');
echo json_encode(['mode' => $mode, 'passed' => true], JSON_THROW_ON_ERROR).PHP_EOL;
```

Replace `plugins/islamdev/core/tests/Helpers/TenantMigrationScopeProbe.php` with the complete contents below.

```php
<?php

namespace IslamDev\Core\Tests\Helpers;

use IslamDev\Core\Tenancy\Models\Tenant;
use Closure;
use Illuminate\Filesystem\Filesystem;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use IslamDev\Core\CoreServiceProvider;
use IslamDev\Core\Tenancy\Services\TenantMigrationPaths;
use PHPUnit\Framework\Assert;
use RuntimeException;
use Tests\Support\ProvisioningProbe;
use Tests\Support\TenantFixtures;
use Throwable;

final class TenantMigrationScopeProbe
{
    public readonly TenantMigrationTestPaths $resolver;

    private string $token;

    private string $workspace;

    private TenantFixtures $fixtures;

    private TenantMigrationPaths $originalResolver;

    private mixed $originalCentralConnection;

    private bool $ownsWorkspace = false;

    private bool $ownsCentralDatabase = false;

    /** @var list<string> */
    private array $ownedFiles = [];

    /** @var array<string, string> */
    private array $labels = [];

    public function __construct()
    {
        require base_path('tests/bootstrap.php');

        if (config('database.connections.central.database') !== 'crownfalcon_test'
            || config('database.connections.central.username') !== 'crownfalcon_test_app'
            || config('database.connections.provisioning.host') !== 'postgres'
            || config('database.connections.provisioning.database') !== 'postgres'
            || config('database.connections.provisioning.username') !== 'postgres'
            || DB::getDefaultConnection() !== 'central' || tenancy()->initialized) {
            throw new RuntimeException('Tenant migration probes require the isolated central testing context.');
        }

        $this->token = bin2hex(random_bytes(6));
        $this->workspace = '/work/core-migrations18-'.$this->token;
        $this->fixtures = new TenantFixtures;
        $this->originalResolver = app(TenantMigrationPaths::class);
        $this->originalCentralConnection = config('database.connections.core18_central');
        $this->resolver = new TenantMigrationTestPaths(app(Filesystem::class));

        if (file_exists($this->workspace)) {
            throw new RuntimeException('Refusing to adopt an existing migration workspace.');
        }

        try {
            if (! mkdir($this->workspace, 0700)) {
                throw new RuntimeException('Could not create the migration workspace.');
            }
            $this->ownsWorkspace = true;

            foreach (['eligible', 'ineligible', 'duplicate', 'legacy', 'central'] as $area) {
                if (! mkdir($this->path($area), 0700)) {
                    throw new RuntimeException('Could not create a test migration directory.');
                }
            }

            app()->instance(TenantMigrationPaths::class, $this->resolver);
        } catch (Throwable $exception) {
            $this->cleanup();
            throw $exception;
        }
    }

    public function path(string $area): string
    {
        if ($area === 'core') {
            return CoreServiceProvider::tenantMigrationPath();
        }

        if (! in_array($area, ['eligible', 'ineligible', 'duplicate', 'legacy', 'central'], true)) {
            throw new RuntimeException('Unknown migration fixture area.');
        }

        return $this->workspace.'/'.$area;
    }

    public function table(string $name): string
    {
        $this->validateName($name);

        return 'core18_'.$this->token.'_'.$name;
    }

    public function identity(string $name): string
    {
        $this->validateName($name);

        return '2099_01_01_180000_core18_'.$this->token.'_'.$name;
    }

    public function migration(string $area, string $name, bool $fails = false): string
    {
        $path = $this->path($area).'/'.$this->identity($name).'.php';
        $template = <<<'PHP'
<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    public function up(): void
    {
        DB::statement('CREATE TABLE ' . __TABLE__ . ' (marker text NOT NULL)');
        DB::table(__TABLE__)->insert(['marker' => 'preserve-me']);

        if (__FAILS__) {
            throw new RuntimeException('Controlled Step 18 migration failure.');
        }
    }

    public function down(): void
    {
        DB::statement('DROP TABLE IF EXISTS ' . __TABLE__);
    }
};
PHP;
        $code = str_replace(
            ['__TABLE__', '__FAILS__'],
            [var_export($this->table($name), true), $fails ? 'true' : 'false'],
            $template,
        );
        $handle = fopen($path, 'x');

        if ($handle === false) {
            throw new RuntimeException('Refusing to replace an existing migration fixture.');
        }

        $this->ownedFiles[] = $path;
        try {
            if (fwrite($handle, $code) !== strlen($code)) {
                throw new RuntimeException('Could not write the complete migration fixture.');
            }
        } finally {
            fclose($handle);
        }

        return $path;
    }

    public function moveIntoCore(string $path): string
    {
        if (! in_array($path, $this->ownedFiles, true) || dirname($path) !== $this->path('legacy')) {
            throw new RuntimeException('Only an owned legacy migration may be moved.');
        }

        $destination = $this->path('core').'/'.basename($path);
        if (file_exists($destination)) {
            throw new RuntimeException('Refusing to replace a Core migration.');
        }
        $before = file_get_contents($path);
        if (! rename($path, $destination)) {
            throw new RuntimeException('Could not move the historical migration fixture.');
        }
        $this->ownedFiles[] = $destination;
        Assert::assertSame($before, file_get_contents($destination));

        return $destination;
    }

    public function remove(string $path): void
    {
        if (! in_array($path, $this->ownedFiles, true) || ! is_file($path) || ! unlink($path)) {
            throw new RuntimeException('Could not remove an owned migration fixture.');
        }
    }

    public function create(bool $extra = false): Tenant
    {
        $candidate = ProvisioningProbe::reserve($this->fixtures);
        $label = ProvisioningProbe::label();
        $this->labels[(string) $candidate->id] = $label;

        if ($extra) {
            $this->resolver->additionalByTenant[(string) $candidate->id] = [$this->path('eligible')];
        }

        Assert::assertFalse($candidate->exists);
        Assert::assertSame(0, ProvisioningProbe::attempt($label, $candidate), Artisan::output());

        return Tenant::query()->findOrFail($candidate->id);
    }

    public function label(Tenant $tenant): string
    {
        return $this->labels[(string) $tenant->id];
    }

    /** @param array<string, mixed> $options */
    public function command(string $command, Tenant $tenant, array $options = []): int
    {
        $defaults = $command === 'tenants:migrate-fresh' ? [] : ['--force' => true];

        return Artisan::call($command, [
            '--tenants' => [$tenant->id],
            '--no-interaction' => true,
            ...$defaults,
            ...$options,
        ]);
    }

    public function within(Tenant $tenant, Closure $callback): mixed
    {
        $originalTenant = tenancy()->initialized ? tenancy()->tenant : null;
        $originalConnection = DB::getDefaultConnection();

        try {
            tenancy()->initialize($tenant);

            return $callback();
        } finally {
            try {
                tenancy()->end();
                DB::purge('tenant');
                if ($originalTenant !== null) {
                    tenancy()->initialize($originalTenant);
                }
            } finally {
                DB::setDefaultConnection($originalConnection);
            }
        }
    }

    /** @return array{tables: list<string>, rows: array<string, list<array<string, mixed>>>} */
    public function snapshot(Tenant $tenant): array
    {
        return $this->within($tenant, fn (): array => $this->snapshotConnection('tenant'));
    }

    /** @return array{tables: list<string>, rows: array<string, list<array<string, mixed>>>} */
    public function snapshotConnection(string $connection): array
    {
        $tables = Schema::connection($connection)->getTableListing('public', false);
        sort($tables);
        $rows = [];

        foreach ($tables as $table) {
            $rows[$table] = DB::connection($connection)->table($table)->get()
                ->map(fn (object $row): array => (array) $row)
                ->sortBy(fn (array $row): string => json_encode($row, JSON_THROW_ON_ERROR))
                ->values()->all();
        }

        return ['tables' => $tables, 'rows' => $rows];
    }

    public function hasTable(Tenant $tenant, string $name): bool
    {
        return $this->within($tenant, fn (): bool => Schema::connection('tenant')->hasTable($this->table($name)));
    }

    /** @return list<array<string, mixed>> */
    public function history(Tenant $tenant): array
    {
        return $this->within($tenant, fn (): array => DB::connection('tenant')->table('migrations')
            ->orderBy('id')->get()->map(fn (object $row): array => (array) $row)->all());
    }

    public function centralConnection(): string
    {
        if (! $this->ownsCentralDatabase) {
            $database = 'cf_core18_'.$this->token;
            if (DB::connection('provisioning')->table('pg_database')->where('datname', $database)->exists()) {
                throw new RuntimeException('Refusing to adopt an existing central probe database.');
            }
            DB::connection('provisioning')->unprepared('CREATE DATABASE "'.$database.'" OWNER "crownfalcon_test_app"');
            $this->ownsCentralDatabase = true;
            config(['database.connections.core18_central' => array_replace(
                config('database.connections.central'),
                ['database' => $database],
            )]);
            DB::purge('core18_central');
        }

        return 'core18_central';
    }

    public function cleanup(): void
    {
        $failure = null;
        app()->instance(TenantMigrationPaths::class, $this->originalResolver);

        try {
            $this->fixtures->cleanup();
        } catch (Throwable $exception) {
            $failure = $exception;
        }

        try {
            DB::purge('core18_central');
            if ($this->ownsCentralDatabase) {
                DB::connection('provisioning')->unprepared('DROP DATABASE "cf_core18_'.$this->token.'" WITH (FORCE)');
                $this->ownsCentralDatabase = false;
            }
        } catch (Throwable $exception) {
            $failure ??= $exception;
        } finally {
            config(['database.connections.core18_central' => $this->originalCentralConnection]);
        }

        foreach ($this->ownedFiles as $path) {
            if (is_file($path) && ! unlink($path)) {
                $failure ??= new RuntimeException('Could not remove an owned tenant migration fixture.');
            }
        }
        $this->ownedFiles = [];

        if ($this->ownsWorkspace) {
            if (! (new Filesystem)->deleteDirectory($this->workspace)) {
                $failure ??= new RuntimeException('Could not remove the migration workspace.');
            } else {
                $this->ownsWorkspace = false;
            }
        }

        if ($failure !== null) {
            throw $failure;
        }
    }

    private function validateName(string $name): void
    {
        if (! preg_match('/\A[a-z][a-z0-9_]{0,15}\z/', $name)) {
            throw new RuntimeException('Invalid migration fixture name.');
        }
    }
}
```

Replace `plugins/islamdev/core/tests/Feature/Tenancy/TenantMigrationScopeTest.php` with the complete contents below.

```php
<?php

namespace IslamDev\Core\Tests\Feature\Tenancy;

use IslamDev\Core\Tenancy\Models\Tenant;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Schema;
use IslamDev\Core\CoreServiceProvider;
use IslamDev\Core\Tests\Helpers\TenantMigrationScopeProbe;
use LogicException;
use RuntimeException;
use Stancl\Tenancy\Events\DatabaseMigrated;
use Tests\Support\ProvisioningProbe;

it('resolves mandatory Core for an unsaved tenant without optional module state', function () {
    $probe = new TenantMigrationScopeProbe;

    try {
        $tenant = new Tenant;
        expect($tenant->exists)->toBeFalse();
        expect($probe->resolver->resolve($tenant))->toBe([realpath(CoreServiceProvider::tenantMigrationPath())]);
        expect(app('migrator')->paths())->not->toContain(CoreServiceProvider::tenantMigrationPath());
    } finally {
        $probe->cleanup();
    }
});

it('executes distinguishable central and eligible tenant migrations only on their intended databases', function () {
    $probe = new TenantMigrationScopeProbe;

    try {
        $probe->migration('central', 'central');
        $probe->migration('core', 'core');
        $probe->migration('eligible', 'extra');
        $probe->migration('ineligible', 'excluded');
        $central = $probe->centralConnection();

        expect(Artisan::call('migrate', [
            '--database' => $central,
            '--path' => [$probe->path('central')],
            '--realpath' => true,
            '--force' => true,
            '--no-interaction' => true,
        ]))->toBe(0);
        expect(Schema::connection($central)->hasTable($probe->table('central')))->toBeTrue();
        expect(Schema::connection($central)->hasTable($probe->table('core')))->toBeFalse();
        expect(Schema::connection($central)->hasTable($probe->table('extra')))->toBeFalse();
        $centralBefore = $probe->snapshotConnection($central);

        $tenant = $probe->create(true);

        expect($probe->hasTable($tenant, 'core'))->toBeTrue();
        expect($probe->hasTable($tenant, 'extra'))->toBeTrue();
        expect($probe->hasTable($tenant, 'excluded'))->toBeFalse();
        expect($probe->hasTable($tenant, 'central'))->toBeFalse();
        expect(array_column($probe->history($tenant), 'migration'))->toBe([
            $probe->identity('core'), $probe->identity('extra'),
        ]);
        expect($probe->snapshotConnection($central))->toBe($centralBefore);
        expect(Schema::connection('central')->hasTable($probe->table('core')))->toBeFalse();
        expect(Schema::connection('central')->hasTable($probe->table('extra')))->toBeFalse();

        $before = $probe->snapshot($tenant);
        $sharedCentralBefore = $probe->snapshotConnection('central');
        expect($probe->command('tenants:migrate', $tenant))->toBe(0);
        expect($probe->snapshot($tenant))->toBe($before);
        expect($probe->snapshotConnection('central'))->toBe($sharedCentralBefore);
    } finally {
        $probe->cleanup();
    }
});

it('preserves real historical migration rows and data when a legacy tenant file moves into Core', function () {
    $probe = new TenantMigrationScopeProbe;

    try {
        $legacy = $probe->migration('legacy', 'history');
        $tenant = $probe->create();
        expect($probe->within($tenant, fn (): int => Artisan::call('migrate', [
            '--database' => 'tenant',
            '--path' => [$probe->path('legacy')],
            '--realpath' => true,
            '--force' => true,
            '--no-interaction' => true,
        ])))->toBe(0);
        $before = $probe->snapshot($tenant);
        $history = $probe->history($tenant);
        expect(array_column($history, 'migration'))->toContain($probe->identity('history'));
        expect($before['rows'][$probe->table('history')])->toBe([['marker' => 'preserve-me']]);
        $probe->moveIntoCore($legacy);

        expect($probe->command('tenants:migrate', $tenant))->toBe(0);
        expect($probe->command('tenants:migrate', $tenant))->toBe(0);

        expect($probe->history($tenant))->toBe($history);
        expect($probe->snapshot($tenant))->toBe($before);
        expect(ProvisioningProbe::attempt($probe->label($tenant)))->toBe(0);
        ProvisioningProbe::assertCentralAndUnlocked($probe->label($tenant));
    } finally {
        $probe->cleanup();
    }
});

it('detects pending migrations in a second eligible directory and reports healthy only after execution', function () {
    $probe = new TenantMigrationScopeProbe;

    try {
        $probe->migration('core', 'core');
        $tenant = $probe->create(true);
        $probe->migration('eligible', 'pending');
        $probe->migration('ineligible', 'excluded');
        $before = $probe->snapshot($tenant);

        expect(ProvisioningProbe::attempt($probe->label($tenant)))->toBe(1);

        expect(Artisan::output())->toContain('existing tenant health check');
        expect($probe->snapshot($tenant))->toBe($before);
        ProvisioningProbe::assertCentralAndUnlocked($probe->label($tenant));
        expect($probe->command('tenants:migrate', $tenant))->toBe(0);
        expect($probe->hasTable($tenant, 'pending'))->toBeTrue();
        expect($probe->hasTable($tenant, 'excluded'))->toBeFalse();
        expect(ProvisioningProbe::attempt($probe->label($tenant)))->toBe(0);
        ProvisioningProbe::assertCentralAndUnlocked($probe->label($tenant));
    } finally {
        $probe->cleanup();
    }
});

it('normalizes repeated directory aliases without duplicate execution or false identity collisions', function () {
    $probe = new TenantMigrationScopeProbe;

    try {
        $probe->migration('eligible', 'extra');
        $tenant = $probe->create(true);
        $probe->resolver->additionalByTenant[(string) $tenant->id] = [
            $probe->path('eligible'), $probe->path('eligible').'/.',
            CoreServiceProvider::tenantMigrationPath().'/.',
        ];
        $before = $probe->snapshot($tenant);

        expect($probe->resolver->resolve($tenant))->toBe([
            realpath(CoreServiceProvider::tenantMigrationPath()), realpath($probe->path('eligible')),
        ]);
        expect($probe->command('tenants:migrate', $tenant))->toBe(0);

        expect($probe->snapshot($tenant))->toBe($before);
    } finally {
        $probe->cleanup();
    }
});

it('rejects ambiguous identities before migration, rollback or fresh can change a tenant', function (string $command) {
    $probe = new TenantMigrationScopeProbe;

    try {
        $probe->migration('core', 'core');
        $tenant = $probe->create();
        $duplicate = $probe->migration('duplicate', 'core');
        $probe->resolver->additionalByTenant[(string) $tenant->id] = [$probe->path('duplicate')];
        $before = $probe->snapshot($tenant);
        $centralBefore = $probe->snapshotConnection('central');

        expect(fn (): int => $probe->command($command, $tenant))
            ->toThrow(LogicException::class, 'Duplicate eligible tenant migration identity');

        expect($probe->snapshot($tenant))->toBe($before);
        expect($probe->snapshotConnection('central'))->toBe($centralBefore);
        expect(tenancy()->initialized)->toBeFalse();
        expect(DB::getDefaultConnection())->toBe('central');
        $probe->remove($duplicate);
        expect($probe->command('tenants:migrate', $tenant))->toBe(0);
        expect($probe->snapshot($tenant))->toBe($before);
    } finally {
        $probe->cleanup();
    }
})->with(['migrate' => 'tenants:migrate', 'rollback' => 'tenants:rollback', 'fresh before wipe' => 'tenants:migrate-fresh']);

it('rejects central, missing and relative directories supplied as tenant contributions', function (string $kind) {
    $probe = new TenantMigrationScopeProbe;

    try {
        $tenant = new Tenant;
        $tenant->id = 'core18-unsaved';
        $directory = match ($kind) {
            'central' => CoreServiceProvider::centralMigrationPath(),
            'root' => database_path('migrations'),
            'missing' => $probe->path('eligible').'/missing',
            'relative' => 'database/migrations/tenant',
        };
        $probe->resolver->additionalByTenant[(string) $tenant->id] = [$directory];

        expect(fn (): array => $probe->resolver->resolve($tenant))->toThrow(LogicException::class);
    } finally {
        $probe->cleanup();
    }
})->with(['Core central directory' => 'central', 'root central directory' => 'root', 'missing directory' => 'missing', 'relative directory' => 'relative']);

it('rejects a baseline that is not a list containing mandatory Core', function (string $kind) {
    $probe = new TenantMigrationScopeProbe;
    $original = config('tenancy.migration_parameters.--path');

    try {
        config(['tenancy.migration_parameters.--path' => match ($kind) {
            'empty' => [],
            'null' => null,
            'associative' => ['core' => CoreServiceProvider::tenantMigrationPath()],
            'without-core' => [$probe->path('eligible')],
        }]);

        expect(fn (): array => $probe->resolver->resolve(new Tenant))->toThrow(LogicException::class);
    } finally {
        config(['tenancy.migration_parameters.--path' => $original]);
        $probe->cleanup();
    }
})->with(['empty list' => 'empty', 'missing value' => 'null', 'associative array' => 'associative', 'Core omitted' => 'without-core']);

it('resolves each tenant independently in one command and in subsequent calls on the reused application', function () {
    $probe = new TenantMigrationScopeProbe;

    try {
        $tenantA = $probe->create(true);
        $tenantB = $probe->create();
        $probe->migration('core', 'core');
        $probe->migration('eligible', 'extra');
        $probe->migration('ineligible', 'excluded');
        $completed = [];
        Event::listen(DatabaseMigrated::class, function (DatabaseMigrated $event) use (&$completed): void {
            $completed[] = (string) $event->tenant->getTenantKey();
        });

        expect(Artisan::call('tenants:migrate', [
            '--tenants' => [$tenantA->id, $tenantB->id], '--force' => true, '--no-interaction' => true,
        ]))->toBe(0);

        expect($probe->hasTable($tenantA, 'core'))->toBeTrue();
        expect($probe->hasTable($tenantB, 'core'))->toBeTrue();
        expect($probe->hasTable($tenantA, 'extra'))->toBeTrue();
        expect($probe->hasTable($tenantB, 'extra'))->toBeFalse();
        expect($probe->hasTable($tenantA, 'excluded'))->toBeFalse();
        expect($probe->hasTable($tenantB, 'excluded'))->toBeFalse();
        $beforeA = $probe->snapshot($tenantA);
        $beforeB = $probe->snapshot($tenantB);
        expect(Artisan::call('tenants:migrate', [
            '--tenants' => [$tenantB->id, $tenantA->id], '--force' => true, '--no-interaction' => true,
        ]))->toBe(0);
        expect($probe->snapshot($tenantA))->toBe($beforeA);
        expect($probe->snapshot($tenantB))->toBe($beforeB);
        expect($completed)->toBe([$tenantA->id, $tenantB->id, $tenantB->id, $tenantA->id]);
        expect(tenancy()->initialized)->toBeFalse();
        expect(DB::getDefaultConnection())->toBe('central');
    } finally {
        $probe->cleanup();
    }
});

it('restores the caller context after a failing migration and permits a later healthy operation', function (bool $tenantCaller) {
    $probe = new TenantMigrationScopeProbe;

    try {
        $probe->migration('core', 'core');
        $tenantA = $probe->create(true);
        $tenantB = $probe->create();
        $beforeA = $probe->snapshot($tenantA);
        $beforeB = $probe->snapshot($tenantB);
        $failure = $probe->migration('eligible', 'failure', true);
        if ($tenantCaller) {
            tenancy()->initialize($tenantB);
        }

        expect(fn (): int => $probe->command('tenants:migrate', $tenantA))
            ->toThrow(RuntimeException::class, 'Controlled Step 18 migration failure.');

        expect(tenancy()->initialized)->toBe($tenantCaller);
        expect(tenancy()->tenant?->getTenantKey())->toBe($tenantCaller ? $tenantB->id : null);
        expect(DB::getDefaultConnection())->toBe($tenantCaller ? 'tenant' : 'central');
        expect(DB::selectOne('SELECT current_database() AS name')->name)
            ->toBe($tenantCaller ? $tenantB->tenancy_db_name : 'crownfalcon_test');
        expect($probe->snapshot($tenantA))->toBe($beforeA);
        expect($probe->snapshot($tenantB))->toBe($beforeB);
        tenancy()->end();
        $probe->remove($failure);
        $probe->migration('eligible', 'recovery');
        expect($probe->command('tenants:migrate', $tenantA))->toBe(0);
        expect($probe->hasTable($tenantA, 'recovery'))->toBeTrue();
        expect($probe->snapshot($tenantB))->toBe($beforeB);
        expect(tenancy()->initialized)->toBeFalse();
        expect(DB::getDefaultConnection())->toBe('central');
    } finally {
        $probe->cleanup();
    }
})->with(['central caller' => false, 'tenant B caller' => true]);

it('rejects command overrides without changing the selected tenant or central database', function (array $override) {
    $probe = new TenantMigrationScopeProbe;

    try {
        $probe->migration('core', 'core');
        $tenant = $probe->create();
        $before = $probe->snapshot($tenant);
        $centralBefore = $probe->snapshotConnection('central');

        expect(fn (): int => $probe->command('tenants:migrate', $tenant, $override))->toThrow(LogicException::class);

        expect($probe->snapshot($tenant))->toBe($before);
        expect($probe->snapshotConnection('central'))->toBe($centralBefore);
        expect($probe->command('tenants:migrate', $tenant))->toBe(0);
        expect(tenancy()->initialized)->toBeFalse();
        expect(DB::getDefaultConnection())->toBe('central');
    } finally {
        $probe->cleanup();
    }
})->with([
    'central connection' => [['--database' => 'central']],
    'path override' => [['--path' => ['/work/not-eligible'], '--realpath' => true]],
    'schema override' => [['--schema-path' => '/work/not-eligible.sql']],
]);

it('rolls back both eligible directories on the selected tenant and can migrate them again', function () {
    $probe = new TenantMigrationScopeProbe;

    try {
        $probe->migration('core', 'core');
        $probe->migration('eligible', 'extra');
        $tenantA = $probe->create(true);
        $tenantB = $probe->create();
        $beforeB = $probe->snapshot($tenantB);

        expect($probe->command('tenants:rollback', $tenantA))->toBe(0);

        expect($probe->hasTable($tenantA, 'core'))->toBeFalse();
        expect($probe->hasTable($tenantA, 'extra'))->toBeFalse();
        expect($probe->history($tenantA))->toBe([]);
        expect($probe->snapshot($tenantB))->toBe($beforeB);
        expect($probe->command('tenants:migrate', $tenantA))->toBe(0);
        expect($probe->hasTable($tenantA, 'core'))->toBeTrue();
        expect($probe->hasTable($tenantA, 'extra'))->toBeTrue();
        expect($probe->snapshot($tenantB))->toBe($beforeB);
        expect(DB::getDefaultConnection())->toBe('central');
    } finally {
        $probe->cleanup();
    }
});

it('fresh migrates every eligible directory only on the explicitly selected disposable tenant', function () {
    $probe = new TenantMigrationScopeProbe;

    try {
        $probe->migration('core', 'core');
        $probe->migration('eligible', 'extra');
        $probe->migration('ineligible', 'excluded');
        $tenantA = $probe->create(true);
        $tenantB = $probe->create();
        $probe->within($tenantA, fn (): int => DB::connection('tenant')->table($probe->table('core'))->update(['marker' => 'replace-on-fresh']));
        $beforeB = $probe->snapshot($tenantB);
        $centralBefore = $probe->snapshotConnection('central');

        expect($probe->command('tenants:migrate-fresh', $tenantA))->toBe(0);

        $after = $probe->snapshot($tenantA);
        expect($after['rows'][$probe->table('core')])->toBe([['marker' => 'preserve-me']]);
        expect($after['rows'][$probe->table('extra')])->toBe([['marker' => 'preserve-me']]);
        expect($probe->hasTable($tenantA, 'excluded'))->toBeFalse();
        expect($probe->snapshot($tenantB))->toBe($beforeB);
        expect($probe->snapshotConnection('central'))->toBe($centralBefore);
        expect(tenancy()->initialized)->toBeFalse();
        expect(DB::getDefaultConnection())->toBe('central');
    } finally {
        $probe->cleanup();
    }
});
```

Replace `plugins/islamdev/core/tests/Feature/Localization/CoreLocaleRequestsTest.php` with the complete contents below.

```php
<?php

namespace IslamDev\Core\Tests\Feature\Localization;

use IslamDev\Core\Tenancy\Models\Tenant;
use App\Models\User;
use DOMDocument;
use DOMXPath;
use Illuminate\Database\Events\QueryExecuted;
use Illuminate\Support\Facades\DB;
use Illuminate\Testing\TestResponse;
use IslamDev\Core\Tests\Helpers\RequestProbe;
use Tests\Support\StateProbe;
use Tests\TestCase;

/**
 * @param  array<string, string>  $cookies
 */
function step10VisitLocale(
    TestCase $test,
    StateProbe $probe,
    ?Tenant $tenant = null,
    string $query = '',
    array $cookies = [],
): TestResponse {
    app()->setLocale('en');

    return $probe->visit($test, $tenant, '/test/locale' . $query, $cookies);
}

/**
 * @return array<string, array{url: string, label: string, current: bool}>
 */
function step10SelectorLinks(TestResponse $response): array {
    $document = new DOMDocument;
    $document->loadHTML('<?xml encoding="UTF-8">' . $response->getContent(), LIBXML_NOERROR | LIBXML_NOWARNING);
    $xpath = new DOMXPath($document);
    $links = [];

    foreach ($xpath->query('//*[@id="locale-selector"]//nav//a') as $anchor) {
        $url = $anchor->getAttribute('href');
        parse_str(parse_url($url, PHP_URL_QUERY) ?? '', $query);
        $locale = $query['lang'] ?? null;
        expect($locale)->toBeString();
        expect($links)->not->toHaveKey($locale);
        $links[$locale] = [
            'url' => $url,
            'label' => trim($anchor->textContent),
            'current' => $anchor->getAttribute('aria-current') === 'true',
        ];
    }

    return $links;
}

it('renders the application default without reading preference or settings tables', function (): void {
    $probe = new StateProbe([]);
    $queries = [];
    DB::listen(function (QueryExecuted $query) use (&$queries): void {
        $queries[] = $query->sql;
    });

    try {
        step10VisitLocale($this, $probe)
            ->assertOk()
            ->assertViewHas('resolvedLocale', 'en')
            ->assertViewHas('sessionLocale', null)
            ->assertSee('Welcome to CrownFalcon.');
        expect($queries)->toBe([]);
    } finally {
        $probe->cleanup();
    }
});

it('persists a supported selection and ignores invalid query input without overwriting it', function (string $invalidQuery): void {
    $probe = new StateProbe([]);

    try {
        $selected = step10VisitLocale($this, $probe, query: '?lang=ar');
        $selected->assertOk()->assertViewHas('resolvedLocale', 'ar')->assertViewHas('sessionLocale', 'ar');
        $cookies = $probe->cookies($selected);

        step10VisitLocale($this, $probe, cookies: $cookies)
            ->assertOk()->assertViewHas('resolvedLocale', 'ar')->assertViewHas('sessionLocale', 'ar');
        step10VisitLocale($this, $probe, query: $invalidQuery, cookies: $cookies)
            ->assertOk()->assertViewHas('resolvedLocale', 'ar')->assertViewHas('sessionLocale', 'ar');
        step10VisitLocale($this, $probe, query: '?lang=en', cookies: $cookies)
            ->assertOk()->assertViewHas('resolvedLocale', 'en')->assertViewHas('sessionLocale', 'en');
    } finally {
        $probe->cleanup();
    }
})->with([
    'unsupported' => '?lang=zz',
    'array-shaped' => '?lang%5B%5D=en',
    'empty' => '?lang=',
]);

it('skips a stale session preference without silently rewriting it', function (): void {
    $probe = new StateProbe([]);

    try {
        $first = step10VisitLocale($this, $probe);
        $cookies = $probe->cookies($first);
        $probe->seedSession(null, $first->viewData('sessionId'), ['locale' => 'zz']);

        step10VisitLocale($this, $probe, cookies: $cookies)
            ->assertOk()->assertViewHas('resolvedLocale', 'en')->assertViewHas('sessionLocale', 'zz');
    } finally {
        $probe->cleanup();
    }
});

it('builds actual selector links from the registry and preserves host path and query parameters', function (): void {
    $tenant = $this->tenantFixtures->create();
    $probe = new StateProbe([$tenant]);

    try {
        $response = step10VisitLocale($this, $probe, $tenant, '?lang=ar&marker=keep&page=2');
        $response->assertOk();
        $links = step10SelectorLinks($response);
        expect(array_keys($links))->toBe(['en', 'ar']);
        expect($links['ar']['label'])->toBe('العربية');
        expect($links['ar']['current'])->toBeTrue();
        expect($links['en']['current'])->toBeFalse();
        $expectedHost = parse_url(RequestProbe::url('/test/locale', $tenant), PHP_URL_HOST);

        foreach ($links as $code => $link) {
            expect(parse_url($link['url'], PHP_URL_HOST))->toBe($expectedHost);
            expect(parse_url($link['url'], PHP_URL_PATH))->toBe('/test/locale');
            parse_str(parse_url($link['url'], PHP_URL_QUERY), $query);
            expect($query['lang'])->toBe($code);
            expect($query['marker'])->toBe('keep');
            expect($query['page'])->toBe('2');
        }
    } finally {
        $probe->cleanup();
    }
});

it('selects a configured third locale and falls back when it is later disabled', function (): void {
    $originalRegistry = config('app.supported_locales');
    $registry = $originalRegistry;
    $registry['pt_BR'] = ['label' => 'Portuguese (Brazil)', 'native' => 'Português (Brasil)', 'rtl' => false];
    config(['app.supported_locales' => $registry]);
    app('translator')->addPath(base_path('plugins/islamdev/core/tests/Fixtures/Localization/lang'));
    $probe = new StateProbe([]);

    try {
        $response = step10VisitLocale($this, $probe, query: '?lang=pt_BR');
        $response->assertOk()->assertViewHas('resolvedLocale', 'pt_BR')->assertSee('Olá, CrownFalcon.');
        expect(step10SelectorLinks($response)['pt_BR']['label'])->toBe('Português (Brasil)');
        $cookies = $probe->cookies($response);
        step10VisitLocale($this, $probe, cookies: $cookies)
            ->assertOk()->assertViewHas('resolvedLocale', 'pt_BR');

        config(['app.supported_locales' => $originalRegistry]);
        $disabled = step10VisitLocale($this, $probe, cookies: $cookies);
        $disabled->assertOk()->assertViewHas('resolvedLocale', 'en')->assertViewHas('sessionLocale', 'pt_BR');
        expect(step10SelectorLinks($disabled))->not->toHaveKey('pt_BR');
    } finally {
        config(['app.supported_locales' => $originalRegistry]);
        app()->setLocale('en');
        $probe->cleanup();
    }
});

it('keeps platform and tenant choices separate even with the same session ID and replayed cookie', function (): void {
    $a = $this->tenantFixtures->create();
    $b = $this->tenantFixtures->create();
    $probe = new StateProbe([$a, $b]);

    try {
        $selected = step10VisitLocale($this, $probe, $a, '?lang=ar');
        $selected->assertOk()->assertViewHas('sessionOwner', $a->id);
        $cookies = $probe->cookies($selected);
        $id = $selected->viewData('sessionId');
        step10VisitLocale($this, $probe, $b, cookies: $cookies)
            ->assertOk()->assertViewHas('resolvedLocale', 'en')->assertViewHas('sessionLocale', null);
        step10VisitLocale($this, $probe, cookies: $cookies)
            ->assertOk()->assertViewHas('resolvedLocale', 'en')->assertViewHas('sessionLocale', null);

        $probe->seedSession($b, $id, ['locale' => 'en', '_tenant_id' => $b->id]);
        $probe->seedSession(null, $id, ['locale' => 'en']);
        foreach ([[$a, 'ar'], [$b, 'en'], [null, 'en'], [$a, 'ar']] as [$tenant, $locale]) {
            step10VisitLocale($this, $probe, $tenant, cookies: $cookies)
                ->assertOk()->assertViewHas('sessionId', $id)
                ->assertViewHas('resolvedLocale', $locale)->assertViewHas('sessionLocale', $locale);
        }
    } finally {
        $probe->cleanup();
    }
});

it('rejects a foreign tenant session before persisting a query preference', function (): void {
    $a = $this->tenantFixtures->create();
    $b = $this->tenantFixtures->create();
    $probe = new StateProbe([$a, $b]);

    try {
        $response = step10VisitLocale($this, $probe, $a);
        $cookies = $probe->cookies($response);
        $id = $response->viewData('sessionId');
        $probe->seedSession($a, $id, ['locale' => 'en', '_tenant_id' => $b->id]);

        step10VisitLocale($this, $probe, $a, '?lang=ar', $cookies)->assertForbidden();
        $probe->within($a, function () use ($id): void {
            $session = app('session')->driver();
            $session->setId($id);
            $session->start();
            expect($session->get('locale'))->toBe('en');
        });
    } finally {
        $probe->cleanup();
    }
});

it('does not change the authenticated user record when selecting a query language', function (): void {
    $probe = new StateProbe([]);
    $user = User::factory()->create(['password' => 'locale-test-password']);

    try {
        $guest = $probe->visit($this);
        $login = $probe->visit(
            $this,
            path: '/__step10/login',
            cookies: $probe->cookies($guest),
            method: 'POST',
            data: ['email' => $user->email, 'password' => 'locale-test-password'],
        );
        $login->assertOk()->assertJsonPath('user', $user->id);
        $before = $user->fresh()->getAttributes();
        $cookies = $probe->cookies($login);

        step10VisitLocale($this, $probe, query: '?lang=ar', cookies: $cookies)
            ->assertOk()->assertViewHas('sessionLocale', 'ar');
        $probe->visit($this, cookies: $cookies)->assertOk()->assertJsonPath('user', $user->id);
        expect($user->fresh()->getAttributes())->toBe($before);
    } finally {
        $probe->cleanup();
        $user->delete();
    }
});

it('keeps the testing page unavailable for unknown tenants and invalid hosts', function (): void {
    $platform = config('domains.platform');

    foreach (['unknown-' . bin2hex(random_bytes(6)) . '.', 'nested.invalid.', '-invalid.'] as $prefix) {
        $this->get('http://' . $prefix . $platform . '/test/locale')->assertNotFound();
    }
});
```

Replace `plugins/islamdev/core/tests/Feature/Localization/LocaleLifecycleTest.php` with the complete contents below.

```php
<?php

namespace IslamDev\Core\Tests\Feature\Localization;

use Illuminate\Contracts\Debug\ExceptionHandler;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Exceptions;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Route;
use IslamDev\Core\Localization\Services\LocaleContext;
use IslamDev\Core\Tests\Helpers\LocaleLifecycleProbeJob;
use RuntimeException;
use Stancl\Tenancy\Middleware\ScopeSessions;
use Symfony\Component\Process\Process;
use IslamDev\Core\Tests\Helpers\RequestProbe;
use Tests\Support\StateProbe;

function step12AssertNeutral(): void {
    expect(app()->getLocale())->toBe('en');
    expect(config('app.locale'))->toBe('en');
    expect(app('translator')->getLocale())->toBe('en');
    RequestProbe::assertCentral();
}

it('retains its boot default and restores nested localized output including exceptions', function (): void {
    $locales = app(LocaleContext::class);

    try {
        app()->setLocale('ar');
        expect($locales->defaultLocale())->toBe('en');
        expect($locales->scopeDefault())->toBe('en');
        $result = $locales->run('en', function () use ($locales): string {
            try {
                $locales->run('ar', function (): never {
                    expect(__('core::messages.saved'))->toBe('تم حفظ التغييرات بنجاح.');
                    throw new RuntimeException('nested-step12');
                });
            } catch (RuntimeException $exception) {
                expect($exception->getMessage())->toBe('nested-step12');
                expect(app()->getLocale())->toBe('en');
            }

            return __('core::messages.saved');
        });
        expect($result)->toBe('Changes saved successfully.');
        expect(app()->getLocale())->toBe('ar');
        expect(app('translator')->getLocale())->toBe('ar');
    } finally {
        $locales->reset();
    }
    step12AssertNeutral();
});

it('restores third-locale output and validates stale explicit values against the current registry', function (): void {
    $locales = app(LocaleContext::class);
    $original = config('app.supported_locales');
    $registry = $original;
    $registry['pt_BR'] = ['label' => 'Portuguese (Brazil)', 'native' => 'Português (Brasil)', 'rtl' => false];
    config(['app.supported_locales' => $registry]);
    app('translator')->addPath(base_path('plugins/islamdev/core/tests/Fixtures/Localization/lang'));

    try {
        expect($locales->run('pt_BR', fn(): string => __('core::messages.welcome', ['application' => 'CrownFalcon'])))
            ->toBe('Olá, CrownFalcon.');
        step12AssertNeutral();
        config(['app.supported_locales' => $original]);
        expect($locales->run('pt_BR', fn(): string => __('core::messages.saved')))
            ->toBe('Changes saved successfully.');
        expect($locales->run('zz', fn(): string => __('core::messages.saved'), 'ar'))
            ->toBe('تم حفظ التغييرات بنجاح.');
        step12AssertNeutral();
    } finally {
        config(['app.supported_locales' => $original]);
        $locales->reset();
    }
});

it('renders A then B then platform in one application without resetting locale between requests', function (): void {
    $a = $this->tenantFixtures->create();
    $b = $this->tenantFixtures->create();
    $probe = new StateProbe([$a, $b]);

    try {
        $first = $probe->visit($this, $a, '/test/locale?lang=ar');
        $first->assertOk()->assertViewHas('resolvedLocale', 'ar')->assertSee('مرحبًا بك في CrownFalcon.');
        $cookies = $probe->cookies($first);
        step12AssertNeutral();
        $probe->visit($this, $b, '/test/locale')
            ->assertOk()->assertViewHas('resolvedLocale', 'en')->assertSee('Welcome to CrownFalcon.');
        step12AssertNeutral();
        $probe->visit($this, path: '/test/locale')
            ->assertOk()->assertViewHas('resolvedLocale', 'en')->assertSee('Welcome to CrownFalcon.');
        step12AssertNeutral();
        $probe->visit($this, $a, '/test/locale', $cookies)
            ->assertOk()->assertViewHas('resolvedLocale', 'ar');
        step12AssertNeutral();
    } finally {
        $probe->cleanup();
    }
});

it('renders a localized exception before restoring state and handles the next request normally', function (): void {
    $tenant = $this->tenantFixtures->create();
    $probe = new StateProbe([$tenant]);
    Route::domain('{tenant}.' . config('domains.platform'))->middleware(['web', ScopeSessions::class])
        ->get('/test/locale-step12-error', function (): never {
            throw new RuntimeException('step12-http-error');
        });
    app(ExceptionHandler::class)->renderable(function (RuntimeException $exception) {
        if ($exception->getMessage() === 'step12-http-error') {
            return response(__('core::messages.saved'), 500);
        }

        return null;
    });
    Exceptions::fake();

    try {
        $probe->visit($this, $tenant, '/test/locale-step12-error?lang=ar')
            ->assertInternalServerError()->assertSee('تم حفظ التغييرات بنجاح.');
        Exceptions::assertReported(fn(RuntimeException $exception): bool => $exception->getMessage() === 'step12-http-error');
        step12AssertNeutral();
        $probe->visit($this, path: '/test/locale')->assertOk()->assertSee('Welcome to CrownFalcon.');
        step12AssertNeutral();
    } finally {
        $probe->cleanup();
    }
});

it('restores the default after early host rejection and failed tenant initialization', function (): void {
    $tenant = $this->tenantFixtures->create();
    $password = $tenant->tenancy_db_password;
    Exceptions::fake();

    try {
        app()->setLocale('ar');
        $this->get('http://invalid.nested.' . config('domains.platform') . '/test/locale')->assertNotFound();
        step12AssertNeutral();
        DB::connection('central')->table('tenants')->where('id', $tenant->id)
            ->update(['tenancy_db_password' => 'step12-invalid-password']);
        app()->setLocale('ar');
        $this->getJson(RequestProbe::url('/test/locale', $tenant))->assertInternalServerError();
        step12AssertNeutral();
    } finally {
        DB::connection('central')->table('tenants')->where('id', $tenant->id)
            ->update(['tenancy_db_password' => $password]);
    }
});

it('restores locale across tenant central and failed jobs in one real reused worker', function (string $default): void {
    $a = $this->tenantFixtures->create();
    $b = $this->tenantFixtures->create();
    $run = 'locale12_' . bin2hex(random_bytes(6));
    $journal = '/work/' . $run . '.jsonl';
    $process = null;
    $originalRegistry = config('app.supported_locales');
    $registry = $originalRegistry;
    $registry['pt_BR'] = ['label' => 'Portuguese (Brazil)', 'native' => 'Português (Brasil)', 'rtl' => false];
    config(['app.supported_locales' => $registry]);
    $neutralMessage = $default === 'en' ? 'Welcome to CrownFalcon.' : 'مرحبًا بك في CrownFalcon.';

    try {
        expect(Queue::connection('central')->size($run))->toBe(0);
        $cases = [
            [$a, 'tenant', 'ar', false],
            [$b, 'tenant', 'en', false],
            [$a, 'central', null, false],
            [$b, 'tenant', 'pt_BR', false],
            [$a, 'tenant', 'ar', true],
            [null, 'central', null, false],
        ];
        foreach ($cases as $index => [$tenant, $connection, $recipient, $fail]) {
            tenancy()->end();
            if ($tenant !== null) {
                tenancy()->initialize($tenant);
            }
            app()->setLocale($default === 'en' ? 'ar' : 'en');
            Queue::connection($connection)->push(new LocaleLifecycleProbeJob(
                $run,
                $index + 1,
                $connection === 'central' ? null : $tenant?->id,
                $recipient,
                $fail,
            ), '', $run);
        }
        tenancy()->end();
        app(LocaleContext::class)->reset();
        $process = new Process([
            PHP_BINARY,
            base_path('plugins/islamdev/core/tests/Helpers/locale-worker.php'),
            $run,
            '6',
            'enabled',
        ], base_path(), ['APP_LOCALE' => $default, 'APP_FALLBACK_LOCALE' => $default], timeout: 60);
        $process->mustRun();
        $this->assertFileExists($journal);
        $rows = array_map(
            static fn(string $line): array => json_decode($line, true, 512, JSON_THROW_ON_ERROR),
            file($journal, FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES)
        );
        expect($rows)->toHaveCount(18);
        expect(array_unique(array_column($rows, 'pid')))->toHaveCount(1);
        $outputs = array_values(array_filter($rows, static fn(array $row): bool => $row['type'] === 'output'));
        $callbacks = array_values(array_filter($rows, static fn(array $row): bool => $row['type'] === 'callback-restored'));
        $attempts = array_values(array_filter($rows, static fn(array $row): bool => $row['type'] === 'attempt'));
        expect(array_column($outputs, 'sequence'))->toBe([1, 2, 3, 4, 5, 6]);
        expect(array_column($outputs, 'tenant'))->toBe([$a->id, $b->id, null, $b->id, $a->id, null]);
        expect(array_column($outputs, 'database'))->toBe([
            $a->tenancy_db_name,
            $b->tenancy_db_name,
            config('database.connections.central.database'),
            $b->tenancy_db_name,
            $a->tenancy_db_name,
            config('database.connections.central.database'),
        ]);
        expect(array_column($outputs, 'active'))->toBe(['ar', 'en', $default, 'pt_BR', 'ar', $default]);
        expect(array_column($outputs, 'message'))->toBe([
            'مرحبًا بك في CrownFalcon.',
            'Welcome to CrownFalcon.',
            $neutralMessage,
            'Olá, CrownFalcon.',
            'مرحبًا بك في CrownFalcon.',
            $neutralMessage,
        ]);
        expect(array_column($outputs, 'before'))->toBe(array_fill(0, 6, $default));
        expect(array_column($callbacks, 'locale'))->toBe(array_fill(0, 6, $default));
        expect(array_column($attempts, 'exception'))->toBe([null, null, null, null, 'Intentional locale lifecycle failure.', null]);
        foreach ($attempts as $attempt) {
            expect($attempt['locale'])->toBe($default);
            expect($attempt['config'])->toBe($default);
            expect($attempt['translator'])->toBe($default);
            expect($attempt['central'])->toBeTrue();
            expect($attempt['message'])->toBe($neutralMessage);
        }
        expect(DB::connection('central')->table('failed_jobs')->where('queue', $run)->count())->toBe(1);
    } finally {
        if ($process !== null && $process->isRunning()) {
            $process->stop(1);
        }
        tenancy()->end();
        config(['app.supported_locales' => $originalRegistry]);
        app(LocaleContext::class)->reset();
        try {
            Queue::connection('central')->clear($run);
            DB::connection('central')->table('failed_jobs')->where('queue', $run)->delete();
        } finally {
            if (is_file($journal)) {
                unlink($journal);
            }
        }
    }
})->with(['English baseline' => 'en', 'Arabic baseline' => 'ar']);

it('revalidates a queued recipient after its locale was disabled before worker execution', function (): void {
    $tenant = $this->tenantFixtures->create();
    $run = 'locale12_' . bin2hex(random_bytes(6));
    $journal = '/work/' . $run . '.jsonl';
    $original = config('app.supported_locales');
    $registry = $original;
    $registry['pt_BR'] = ['label' => 'Portuguese (Brazil)', 'native' => 'Português (Brasil)', 'rtl' => false];
    config(['app.supported_locales' => $registry]);
    $process = null;

    try {
        tenancy()->initialize($tenant);
        Queue::connection('tenant')->push(new LocaleLifecycleProbeJob($run, 1, $tenant->id, 'pt_BR'), '', $run);
        tenancy()->end();
        config(['app.supported_locales' => $original]);
        $process = new Process([
            PHP_BINARY,
            base_path('plugins/islamdev/core/tests/Helpers/locale-worker.php'),
            $run,
            '1',
            'disabled',
        ], base_path(), ['APP_LOCALE' => 'en', 'APP_FALLBACK_LOCALE' => 'en'], timeout: 60);
        $process->mustRun();
        $this->assertFileExists($journal);
        $rows = array_map(
            static fn(string $line): array => json_decode($line, true, 512, JSON_THROW_ON_ERROR),
            file($journal, FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES)
        );
        expect($rows)->toHaveCount(3);
        expect($rows[0]['active'])->toBe('en');
        expect($rows[0]['message'])->toBe('Welcome to CrownFalcon.');
        expect($rows[1]['locale'])->toBe('en');
        expect($rows[2]['locale'])->toBe('en');
        expect($rows[2]['translator'])->toBe('en');
        expect($rows[2]['central'])->toBeTrue();
        expect($rows[2]['exception'])->toBeNull();
    } finally {
        if ($process !== null && $process->isRunning()) {
            $process->stop(1);
        }
        tenancy()->end();
        config(['app.supported_locales' => $original]);
        app(LocaleContext::class)->reset();
        try {
            Queue::connection('central')->clear($run);
            DB::connection('central')->table('failed_jobs')->where('queue', $run)->delete();
        } finally {
            if (is_file($journal)) {
                unlink($journal);
            }
        }
    }
});
```

Replace `plugins/islamdev/core/tests/Feature/Localization/LocalePresentationTest.php` with the complete contents below.

```php
<?php

namespace IslamDev\Core\Tests\Feature\Localization;

use App\Models\User;
use Carbon\Carbon;
use DateTimeInterface;
use DOMDocument;
use DOMElement;
use DOMXPath;
use InvalidArgumentException;
use IslamDev\Core\Localization\Services\LocaleContext;
use IslamDev\Core\Localization\Services\LocalePresentation;
use RuntimeException;
use IslamDev\Core\Tests\Helpers\RequestProbe;
use Tests\Support\StateProbe;

function step14Document(string $html): DOMXPath {
    $document = new DOMDocument;
    $document->loadHTML('<?xml encoding="UTF-8">' . $html, LIBXML_NOERROR | LIBXML_NOWARNING);

    return new DOMXPath($document);
}

function step14Element(DOMXPath $document, string $expression): DOMElement {
    $nodes = $document->query($expression);
    expect($nodes)->not->toBeFalse();
    expect($nodes->length)->toBe(1);
    $element = $nodes->item(0);
    expect($element)->toBeInstanceOf(DOMElement::class);

    return $element;
}

function step14Text(DOMXPath $document, string $expression): string {
    return trim(step14Element($document, $expression)->textContent);
}

function step14Neutral(): void {
    expect(app()->getLocale())->toBe('en');
    expect(config('app.locale'))->toBe('en');
    expect(app('translator')->getLocale())->toBe('en');
    expect(__('filament-panels::layout.direction'))->toBe('ltr');
    RequestProbe::assertCentral();
}

it('renders document metadata translated text and actual formatting partials', function (
    string $locale,
    string $direction,
    string $welcome,
    string $action,
    string $date,
): void {
    $probe = new StateProbe([]);
    $timezone = config('app.timezone');
    config(['app.timezone' => 'UTC']);

    try {
        $response = $probe->visit($this, path: '/test/locale?lang=' . $locale);
        $document = step14Document($response->getContent());
        $html = step14Element($document, '/html');
        expect($html->getAttribute('lang'))->toBe($locale);
        expect($html->getAttribute('dir'))->toBe($direction);
        expect(step14Text($document, '//*[@id="localized-message"]'))->toBe($welcome);
        expect(step14Text($document, '//*[@id="example-submit"]'))->toBe($action);
        expect(step14Text($document, '//*[@id="display-date"]//time/bdi'))->toBe($date);
        expect(step14Element($document, '//*[@id="display-date"]//time')->getAttribute('datetime'))
            ->toBe('2026-10-25T15:30:00+02:00');
        expect(step14Text($document, '//*[@id="display-amount"]/bdi'))->not->toBe('');
        $response->assertViewHas('sampleAmount', 1234.5);
        $response->assertViewHas('sampleDate', fn(DateTimeInterface $value): bool => $value->format(DATE_ATOM) === '2026-10-25T15:30:00+02:00');
        step14Neutral();
    } finally {
        config(['app.timezone' => $timezone]);
        $probe->cleanup();
    }
})->with([
    'English' => ['en', 'ltr', 'Welcome to CrownFalcon.', 'Validate', '25 October 2026 13:30'],
    'Arabic' => ['ar', 'rtl', 'مرحبًا بك في CrownFalcon.', 'تحقق', '25 أكتوبر 2026 13:30'],
]);

it('uses regional tags and a non-Arabic RTL registry entry even with fallback catalogues', function (): void {
    $original = config('app.supported_locales');
    $registry = $original;
    $registry['pt_BR'] = ['label' => 'Portuguese (Brazil)', 'native' => 'Português (Brasil)', 'rtl' => false];
    $registry['fa'] = ['label' => 'Persian', 'native' => 'فارسی', 'rtl' => true];
    config(['app.supported_locales' => $registry]);
    $probe = new StateProbe([]);

    try {
        $regional = $probe->visit($this, path: '/test/locale?lang=pt_BR');
        $document = step14Document($regional->getContent());
        expect(step14Element($document, '/html')->getAttribute('lang'))->toBe('pt-BR');
        expect(step14Element($document, '/html')->getAttribute('dir'))->toBe('ltr');
        expect(step14Text($document, '//*[@id="display-amount"]/bdi'))->toBe('1.234,50');
        expect(step14Text($document, '//*[@id="active-locale"]'))->toBe('pt_BR');
        $option = step14Element($document, '//*[@id="locale-selector"]//a[@lang="fa"]');
        expect($option->getAttribute('dir'))->toBe('rtl');
        expect(trim($option->textContent))->toBe('فارسی');

        $persian = $probe->visit($this, path: '/test/locale?lang=fa');
        $persianDocument = step14Document($persian->getContent());
        expect(step14Element($persianDocument, '/html')->getAttribute('dir'))->toBe('rtl');
        expect(step14Text($persianDocument, '//*[@id="localized-message"]'))->toBe('Welcome to CrownFalcon.');
        step14Neutral();
    } finally {
        config(['app.supported_locales' => $original]);
        app(LocaleContext::class)->reset();
        $probe->cleanup();
    }
});

it('renders Filament login direction from metadata while preserving unrelated translated labels', function (): void {
    $original = config('app.supported_locales');
    $registry = $original;
    $registry['fa'] = ['label' => 'Persian', 'native' => 'فارسی', 'rtl' => true];
    config(['app.supported_locales' => $registry]);
    $probe = new StateProbe([]);

    try {
        $english = $probe->visit($this, path: '/admin/login?lang=en');
        $english->assertSee('Email address')->assertSee('Sign in');
        expect(step14Element(step14Document($english->getContent()), '/html')->getAttribute('dir'))->toBe('ltr');
        $arabic = $probe->visit($this, path: '/admin/login?lang=ar');
        $arabic->assertSee('البريد الإلكتروني')->assertSee('تسجيل الدخول');
        expect(step14Element(step14Document($arabic->getContent()), '/html')->getAttribute('dir'))->toBe('rtl');
        $persian = $probe->visit($this, path: '/admin/login?lang=fa');
        $document = step14Document($persian->getContent());
        expect(step14Element($document, '/html')->getAttribute('lang'))->toBe('fa');
        expect(step14Element($document, '/html')->getAttribute('dir'))->toBe('rtl');
        $registry['fa']['rtl'] = false;
        config(['app.supported_locales' => $registry]);
        $overridden = $probe->visit($this, path: '/admin/login?lang=fa');
        expect(step14Element(step14Document($overridden->getContent()), '/html')->getAttribute('dir'))->toBe('ltr');
        step14Neutral();
    } finally {
        config(['app.supported_locales' => $original]);
        app(LocaleContext::class)->reset();
        $probe->cleanup();
    }
});

it('formats explicit locales and restores the enclosing locale after display', function (): void {
    $original = config('app.supported_locales');
    $registry = $original;
    $registry['pt_BR'] = ['label' => 'Portuguese (Brazil)', 'native' => 'Português (Brasil)', 'rtl' => false];
    config(['app.supported_locales' => $registry]);
    $presentation = app(LocalePresentation::class);

    try {
        app(LocaleContext::class)->run('ar', function () use ($presentation): void {
            expect($presentation->number(1234.5, 2, 'en'))->toBe('1,234.50');
            expect($presentation->number(1234.5, 2, 'pt_BR'))->toBe('1.234,50');
            expect($presentation->number(12, 0, 'en'))->toBe('12');
            expect($presentation->number(12.5, 3, 'en'))->toBe('12.500');
            expect($presentation->number(-12.5, 2, 'en'))->toBe('-12.50');
            expect($presentation->number(1, 20, 'en'))->toBe('1.00000000000000000000');
            $arabic = strtr($presentation->number(1234.5), [
                '٠' => '0',
                '١' => '1',
                '٢' => '2',
                '٣' => '3',
                '٤' => '4',
                '٥' => '5',
                '٦' => '6',
                '٧' => '7',
                '٨' => '8',
                '٩' => '9',
                '٫' => '.',
                '٬' => ',',
            ]);
            expect(preg_replace('/[\x{061C}\x{200E}\x{200F}]/u', '', $arabic))->toBe('1,234.50');
            expect(app()->getLocale())->toBe('ar');
            expect(__('filament-panels::layout.direction'))->toBe('rtl');
        });
        unset($registry['pt_BR']);
        config(['app.supported_locales' => $registry]);
        expect($presentation->number(1234.5, 2, 'pt_BR'))->toBe('1,234.50');
        step14Neutral();
    } finally {
        config(['app.supported_locales' => $original]);
        app(LocaleContext::class)->reset();
    }
});

it('rejects display values outside the numeric presentation contract', function (int|float $value, int $precision): void {
    expect(fn(): string => app(LocalePresentation::class)->number($value, $precision))
        ->toThrow(InvalidArgumentException::class);
})->with([
    'negative precision' => [1, -1],
    'excessive precision' => [1, 21],
    'positive infinity' => [INF, 2],
    'negative infinity' => [-INF, 2],
    'not a number' => [NAN, 2],
]);

it('uses the application timezone and preserves the callers mutable date and local settings', function (): void {
    $timezone = config('app.timezone');
    $source = Carbon::parse('2026-10-25T00:30:00+02:00')->locale('fr');
    $snapshot = [$source->format('Y-m-d\TH:i:s.uP'), $source->getTimezone()->getName(), $source->locale()];
    $presentation = app(LocalePresentation::class);

    try {
        config(['app.timezone' => 'UTC']);
        expect($presentation->date($source, 'en'))->toBe('24 October 2026');
        expect($presentation->dateTime($source, 'ar'))->toBe('24 أكتوبر 2026 22:30');
        config(['app.timezone' => 'Asia/Dubai']);
        expect($presentation->dateTime($source, 'en'))->toBe('25 October 2026 02:30');
        expect([$source->format('Y-m-d\TH:i:s.uP'), $source->getTimezone()->getName(), $source->locale()])->toBe($snapshot);
        step14Neutral();
    } finally {
        config(['app.timezone' => $timezone]);
    }
});

it('restores Filament direction after a nested localized callback throws', function (): void {
    $context = app(LocaleContext::class);

    $context->run('ar', function () use ($context): void {
        expect(__('filament-panels::layout.direction'))->toBe('rtl');
        expect(fn() => $context->run('en', function (): never {
            expect(__('filament-panels::layout.direction'))->toBe('ltr');
            throw new RuntimeException('step14-nested');
        }))->toThrow(RuntimeException::class, 'step14-nested');
        expect(__('filament-panels::layout.direction'))->toBe('rtl');
        expect(__('filament-panels::layout.actions.logout.label'))->toBe('تسجيل الخروج');
    });
    expect(__('filament-panels::layout.actions.logout.label'))->toBe('Sign out');
    step14Neutral();
});

it('renders translated server validation without accepting invalid form values', function (
    string $locale,
    string $nameError,
    string $emailError,
): void {
    $probe = new StateProbe([]);

    try {
        $response = $probe->visit($this, path: '/test/locale?lang=' . $locale, method: 'POST', data: [
            'name' => '',
            'email' => 'invalid',
            'amount' => '1234.50',
            'date' => '2026-10-25',
        ]);
        $response->assertUnprocessable()->assertViewHas('validatedInput', []);
        $document = step14Document($response->getContent());
        expect(step14Text($document, '//*[@id="error-name"]'))->toBe($nameError);
        expect(step14Text($document, '//*[@id="error-email"]'))->toBe($emailError);
        step14Neutral();
    } finally {
        $probe->cleanup();
    }
})->with([
    'English validation' => ['en', 'The name field is required.', 'The email address field must be a valid email address.'],
    'Arabic validation' => ['ar', 'حقل الاسم مطلوب.', 'يجب أن يكون حقل البريد الإلكتروني عنوان بريد إلكتروني صالحًا.'],
]);

it('keeps valid machine decimals and dates unchanged under an Arabic interface', function (): void {
    $probe = new StateProbe([]);
    $payload = ['name' => 'CrownFalcon', 'email' => 'example@example.test', 'amount' => '1234.50', 'date' => '2026-10-25'];

    try {
        $response = $probe->visit($this, path: '/test/locale?lang=ar', method: 'POST', data: $payload);
        $response->assertOk()->assertViewHas('validatedInput', $payload);
        $document = step14Document($response->getContent());
        expect(step14Element($document, '//*[@id="example-amount"]')->getAttribute('value'))->toBe('1234.50');
        expect(step14Element($document, '//*[@id="example-date"]')->getAttribute('value'))->toBe('2026-10-25');
        step14Neutral();
    } finally {
        $probe->cleanup();
    }
});

it('follows the real selector link without losing authentication or changing the user record', function (): void {
    $probe = new StateProbe([]);
    $user = User::factory()->create(['password' => 'step14-password']);

    try {
        $guest = $probe->visit($this);
        $login = $probe->visit($this, path: '/__step10/login', cookies: $probe->cookies($guest), method: 'POST', data: [
            'email' => $user->email,
            'password' => 'step14-password',
        ]);
        $login->assertOk()->assertJsonPath('user', $user->id);
        $before = $user->fresh()->getAttributes();
        $page = $probe->visit($this, path: '/test/locale?lang=en&marker=keep', cookies: $probe->cookies($login));
        $link = step14Element(step14Document($page->getContent()), '//*[@id="locale-selector"]//a[@lang="ar"]');
        $url = $link->getAttribute('href');
        expect(parse_url($url, PHP_URL_HOST))->toBe(parse_url(RequestProbe::url(), PHP_URL_HOST));
        expect(parse_url($url, PHP_URL_PATH))->toBe('/test/locale');
        parse_str(parse_url($url, PHP_URL_QUERY), $query);
        expect($query['lang'])->toBe('ar');
        expect($query['marker'])->toBe('keep');
        $path = parse_url($url, PHP_URL_PATH) . '?' . parse_url($url, PHP_URL_QUERY);

        $selected = $probe->visit($this, path: $path, cookies: $probe->cookies($page));
        $selected->assertViewHas('authenticatedUserId', $user->id)->assertViewHas('sessionLocale', 'ar');
        expect(step14Element(step14Document($selected->getContent()), '/html')->getAttribute('dir'))->toBe('rtl');
        expect($user->fresh()->getAttributes())->toBe($before);
        step14Neutral();
    } finally {
        $probe->cleanup();
        $user->delete();
    }
});

it('keeps tenant direction and database scope when switching and revisiting the selector', function (): void {
    $tenant = $this->tenantFixtures->create();
    $probe = new StateProbe([$tenant]);

    try {
        $first = $probe->visit($this, $tenant, '/test/locale?lang=en');
        $url = step14Element(step14Document($first->getContent()), '//*[@id="locale-selector"]//a[@lang="ar"]')->getAttribute('href');
        expect(parse_url($url, PHP_URL_HOST))->toBe(parse_url(RequestProbe::url('/test/locale', $tenant), PHP_URL_HOST));
        $selected = $probe->visit($this, $tenant, parse_url($url, PHP_URL_PATH) . '?' . parse_url($url, PHP_URL_QUERY), $probe->cookies($first));
        $selected->assertViewHas('scopeTenantId', $tenant->id)->assertViewHas('scopeDatabase', $tenant->tenancy_db_name);
        expect(step14Element(step14Document($selected->getContent()), '/html')->getAttribute('dir'))->toBe('rtl');
        $again = $probe->visit($this, $tenant, '/test/locale', $probe->cookies($selected));
        expect(step14Element(step14Document($again->getContent()), '/html')->getAttribute('dir'))->toBe('rtl');
        $central = $probe->visit($this, path: '/test/locale');
        $central->assertViewHas('scopeTenantId', null);
        expect(step14Element(step14Document($central->getContent()), '/html')->getAttribute('dir'))->toBe('ltr');
        step14Neutral();
    } finally {
        $probe->cleanup();
    }
});

it('escapes mixed text and selector metadata while preserving isolated text content', function (): void {
    $original = config('app.supported_locales');
    $registry = $original;
    $dangerous = '<script>alert("step14")</script>';
    $registry['en']['native'] = $dangerous;
    config(['app.supported_locales' => $registry]);
    $probe = new StateProbe([]);

    try {
        $response = $probe->visit($this, path: '/test/locale?lang=ar&sampleName=' . rawurlencode($dangerous));
        $response->assertDontSee($dangerous, false);
        $document = step14Document($response->getContent());
        expect(step14Text($document, '//*[@id="mixed-name"]/bdi[1]'))->toBe($dangerous);
        expect(step14Text($document, '//*[@id="locale-selector"]//a[@lang="en"]/bdi'))->toBe($dangerous);
        expect(step14Element($document, '//*[@id="mixed-name"]/bdi[2]')->getAttribute('dir'))->toBe('ltr');
    } finally {
        config(['app.supported_locales' => $original]);
        app(LocaleContext::class)->reset();
        $probe->cleanup();
    }
});
```

## 5. Remove the old paths and format

Delete exactly the superseded files and placeholders below. Keep the root Nginx boundary test and the rest of the root isolation, provisioning, and queue suites. The live migration helpers above follow the new model namespace. Historical migration fixtures remain as recorded.

```bash
rm -- \
  app/Models/Tenant.php \
  app/Http/Middleware/HandleTenantRequests.php \
  app/Listeners/BootstrapTenancySafely.php \
  routes/web.php \
  routes/tenant.php \
  resources/views/tenant/home.blade.php \
  tests/Support/RequestProbe.php \
  tests/Support/LivewireContextProbe.php \
  tests/Feature/TenantInfrastructure/Routing/HostRoutingTest.php \
  tests/Feature/TenantInfrastructure/Routing/RequestIsolationTest.php \
  tests/Feature/TenantInfrastructure/Routing/TenantLivewireRoutingTest.php \
  plugins/islamdev/core/src/Tenancy/Models/.gitkeep \
  plugins/islamdev/core/src/Tenancy/Http/Middleware/.gitkeep \
  plugins/islamdev/core/routes/.gitkeep

docker compose -f docker-compose.yaml exec -T app vendor/bin/pint --dirty --format agent
git diff --check
```

Check for live references to the old class and route paths. Expect no matches. Historical Markdown is outside this search.

```bash
rg -n 'App\\Models\\Tenant\b|App\\Http\\Middleware\\HandleTenantRequests\b|App\\Listeners\\BootstrapTenancySafely\b|Tests\\Support\\(RequestProbe|LivewireContextProbe)\b|routes/(web|tenant)\.php' \
  app bootstrap config routes tests plugins/islamdev/core -g '*.php'
```

## 6. Verify in an isolated testing project

Run from the repository root. The fresh Compose project avoids stale source copies when moved files disappear from their old paths. The build supplies assets for the real Nginx checks. This script removes only the disposable project and its volumes after success. On failure it stops the services and retains that project's volumes for diagnosis.

```bash
bash <<'BASH'
set -euo pipefail
npm ci
npm run build

step19_project="crownfalcon-step19-$(date +%s)-$$"

compose() {
    docker compose -p "$step19_project" -f docker-compose.testing.yaml "$@"
}

cleanup() {
    result=$?
    trap - EXIT
    if [[ $result -eq 0 ]]; then
        compose down --volumes --remove-orphans
    else
        compose down --remove-orphans || true
        printf 'Retained failed test project %s. After diagnosis, remove it with:\n' "$step19_project" >&2
        printf 'docker compose -p %s -f docker-compose.testing.yaml down --volumes --remove-orphans\n' "$step19_project" >&2
    fi
    exit "$result"
}
trap cleanup EXIT
printf 'Disposable project: %s\n' "$step19_project"

compose config --quiet
compose up --build -d --wait --wait-timeout 240 app nginx worker-central worker-tenant

compose run --rm tests vendor/bin/pest --compact --fail-on-skipped \
    --filter='HostRoutingTest|RequestIsolationTest|TenantLivewireRoutingTest|StateRecoveryTest|SessionIsolationTest|CoreLocaleRequestsTest|LocaleLifecycleTest|LocalePresentationTest|NginxBoundaryTest'

compose exec -T --user www-data -e APP_ROUTES_CACHE=/tmp/crownfalcon-step19-routes.php app bash -euc '
    trap "php artisan route:clear --no-interaction" EXIT
    php artisan route:cache --no-interaction
    php artisan route:list -v --name=platform.home --no-interaction
    php artisan route:list -v --name=tenant.home --no-interaction
    php artisan route:list -v --name=tenant-aware.livewire --no-interaction
    vendor/bin/pest --compact --fail-on-skipped \
        --filter="HostRoutingTest|RequestIsolationTest"
'

compose run --rm tests vendor/bin/pest --compact --fail-on-skipped
BASH
```

Expected results:

- The focused tests pass. The platform home and admin entry points work on the platform host. Two registered subdomains resolve to their own tenants and databases. Unknown, malformed, and unrelated hosts return 404. A tenant cannot reach platform handlers.
- Broken credentials fail before the handler runs. The partial-bootstrap cases restore the completed bootstrappers and clear context. A subsequent tenant or platform request in the same application succeeds. Livewire updates still work for platform and tenant contexts, and cross-context snapshot replay remains forbidden.
- `route:cache` succeeds from a fresh CLI boot without a tenant. The cached list contains one `platform.home`, one `tenant.home`, and the two shared named Livewire routes. The existing host and request-isolation tests also pass using that cache. The temporary cache is cleared before the full serial suite.
- The full suite passes without skips, including the registry, migration, provisioning, isolation, queue, and Nginx regressions.

Send the implementation diff, focused test output, cache build and route-list output, cached test output, and full-suite result for review. Resolve failures before requesting Step 20. Its dedicated test-only package contribution and cached/uncached parity coverage complete the pair.
