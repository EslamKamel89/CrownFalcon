# Step 17 — Establish the tenant migration path

Implement [Step 17 of the Core plan](../../docs/features/step-2-core-foundation-and-access-management/implementation.md#step-17--establish-the-tenant-migration-path). Prerequisite: reviewed and verified Steps 15–16. This guide is implementation instructions, not completed work. Apply the files manually, run the checks, then supply the diff and results. Step 18 adds permanent new coverage.

## 1. Scope and preparation

The current tenant directory contains only `database/migrations/tenant/.gitkeep`; there are no production tenant migration bodies to move. Central migrations and their identities remain unchanged. Create Core's empty tenant directory, replace the three production path consumers, and relocate the live temporary-fixture references. Leave frozen pre-Core fixtures and completed implementation documents untouched.

The resolver is specific to database operations. Its default eligibility is the configured Core baseline; its protected `eligiblePaths()` method is the future tenant-specific extension point. The public, final `resolve()` method normalizes paths and validates identities on every call. It accepts an unsaved tenant and does not query optional-module state. Core remains first; additional eligible directories retain the order supplied by the extension. Laravel still orders migration execution by historical migration name; dependency orchestration and activation setup belong to roadmap milestone 3.

Command integration replaces Stancl's container bindings, preserving its command names and inherited migrate/rollback options. It deliberately rejects command-line `--path` overrides and non-tenant `--database` overrides: the resolver owns the complete eligible set. Explicit schema-dump overrides are rejected as well. Do not add optional-state tables, package scanning, authentication schema, server selection, or provisioning-service extraction. Ordinary low-level Laravel migration commands remain privileged tools; this step does not make arbitrary `migrate --path` invocations an eligibility API.

**Inspected versions:** Laravel 13.30.1, Stancl Tenancy 3.10.1, Spatie Package Tools 1.93.3, Pest 5.1.3. Boost `search-docs` is unavailable in this session; API behavior was checked against these installed sources: Stancl `Commands/Migrate.php`, `Rollback.php`, `MigrateFresh.php`, `Concerns/DealsWithMigrations.php`, `Concerns/HasATenantsOption.php`, `Tenancy.php`; Laravel `MigrateCommand.php`, `RollbackCommand.php`, `BaseCommand.php`, `Migrator.php`; and container bindings. Stancl's loop lacks a `finally`, reads configured paths before the loop, and ignores nested migration return codes. The adapters below resolve inside each tenant operation, restore context on failure, and propagate nonzero results.

**Upstream adaptation:** Inspected Aureus [shared provider at revision `438ceae32b6cd381cfca3d4731c48a7318bb2fb1`](https://github.com/aureuserp/aureuserp/blob/438ceae32b6cd381cfca3d4731c48a7318bb2fb1/plugins/webkul/plugin-manager/src/PackageServiceProvider.php). It registers migration contributions using package/global installed-state gates. Retain package ownership, but do not copy its global migration registration for tenant paths or installed-state eligibility. The referenced `aureuserp/dev-docs` repository returned 404 during this preparation; no fresh documentation-repository verification is claimed. [Stancl's migration documentation](https://tenancyforlaravel.com/docs/v3/migrations/) confirms multiple configured directories; the installed code uses the singular `--path` option, despite the prose's `--paths` spelling.

`.ai/rules/` does not exist in this checkout. Follow the current provider/command conventions and the Laravel and testing skills. No dependency or lock-file change is needed.

Run from the repository root, using the existing development container only for generation/help/formatting:

```bash
docker compose -f docker-compose.yaml exec -T app composer show --direct
docker compose -f docker-compose.yaml exec -T app php artisan make:class --help --no-interaction
docker compose -f docker-compose.yaml exec -T app php artisan make:trait --help --no-interaction
docker compose -f docker-compose.yaml exec -T app php artisan make:class TenantMigrationPaths --no-interaction
docker compose -f docker-compose.yaml exec -T app php artisan make:class MigrateTenants --no-interaction
docker compose -f docker-compose.yaml exec -T app php artisan make:class RollbackTenantMigrations --no-interaction
docker compose -f docker-compose.yaml exec -T app php artisan make:class MigrateTenantsFresh --no-interaction
docker compose -f docker-compose.yaml exec -T app php artisan make:trait 'App\RunsTenantMigrations' --no-interaction
mkdir -p plugins/islamdev/core/src/Tenancy/Services plugins/islamdev/core/src/Tenancy/Commands/Concerns plugins/islamdev/core/database/migrations/tenant
mv app/TenantMigrationPaths.php plugins/islamdev/core/src/Tenancy/Services/TenantMigrationPaths.php
mv app/MigrateTenants.php plugins/islamdev/core/src/Tenancy/Commands/MigrateTenants.php
mv app/RollbackTenantMigrations.php plugins/islamdev/core/src/Tenancy/Commands/RollbackTenantMigrations.php
mv app/MigrateTenantsFresh.php plugins/islamdev/core/src/Tenancy/Commands/MigrateTenantsFresh.php
mv app/RunsTenantMigrations.php plugins/islamdev/core/src/Tenancy/Commands/Concerns/RunsTenantMigrations.php
mv database/migrations/tenant/.gitkeep plugins/islamdev/core/database/migrations/tenant/.gitkeep
```

The moved `.gitkeep` remains empty. If the root tenant directory now contains additional migrations, stop and reconcile them before continuing; preserve their exact filenames and contents when moving them. Do not run application/migration checks until all replacements below are saved. The existing autoload mapping already covers the new classes.

## 2. Shared eligible path resolver

Create/replace the complete file `plugins/islamdev/core/src/Tenancy/Services/TenantMigrationPaths.php`:

```php
<?php

namespace IslamDev\Core\Tenancy\Services;

use Illuminate\Filesystem\Filesystem;
use IslamDev\Core\CoreServiceProvider;
use LogicException;
use Stancl\Tenancy\Contracts\Tenant;

class TenantMigrationPaths {
    public function __construct(private Filesystem $files) {
    }

    /** @return list<string> */
    final public function resolve(Tenant $tenant): array {
        $directories = $this->eligiblePaths($tenant);
        $paths = [];
        $identities = [];
        $core = realpath(CoreServiceProvider::tenantMigrationPath());
        $central = realpath(CoreServiceProvider::centralMigrationPath());
        $root = realpath(database_path('migrations'));

        if ($core === false || $central === false || $directories === []) {
            throw new LogicException('Tenant migration directories are not configured correctly.');
        }

        foreach ($directories as $directory) {
            if (! is_string($directory) || ! str_starts_with($directory, DIRECTORY_SEPARATOR)) {
                throw new LogicException('Tenant migration paths must be absolute directories.');
            }

            $path = realpath($directory);

            if ($path === false || ! is_dir($path) || ! is_readable($path)) {
                throw new LogicException('Tenant migration directory does not exist or is unreadable.');
            }

            if ($path === $root || $path === $central || str_starts_with($path, $central . DIRECTORY_SEPARATOR)) {
                throw new LogicException('Central migration directories are not eligible for tenant operations.');
            }

            if (in_array($path, $paths, true)) {
                continue;
            }

            $paths[] = $path;

            foreach ($this->files->glob($path . '/*_*.php') as $file) {
                $identity = basename($file, '.php');

                if (isset($identities[$identity])) {
                    throw new LogicException('Duplicate eligible tenant migration identity: ' . $identity);
                }

                $identities[$identity] = $file;
            }
        }

        if (! in_array($core, $paths, true)) {
            throw new LogicException('Core must remain eligible for every tenant migration operation.');
        }

        return [$core, ...array_values(array_filter($paths, fn(string $path): bool => $path !== $core))];
    }

    /** @return list<string> */
    protected function eligiblePaths(Tenant $tenant): array {
        $paths = config('tenancy.migration_parameters.--path');

        if (! is_array($paths) || ! array_is_list($paths)) {
            throw new LogicException('Configure the Core tenant migration path baseline as a list.');
        }

        return $paths;
    }
}
```

## 3. Tenant command adapters

The shared trait restores the caller’s tenancy/default connection after each operation and restores command input options before a reused command returns. Fresh resolves and validates the full path set **before** wiping a tenant database. Like Stancl, an omitted `--tenants` selects all tenants; destructive fresh remains an operator-only operation. The original final `MigrateFresh` cannot be subclassed, so its existing container key is rebound to a Core command with the same public options.

Create/replace the complete file `plugins/islamdev/core/src/Tenancy/Commands/Concerns/RunsTenantMigrations.php`:

```php
<?php

namespace IslamDev\Core\Tenancy\Commands\Concerns;

use Illuminate\Support\Facades\DB;
use IslamDev\Core\Tenancy\Services\TenantMigrationPaths;
use LogicException;
use Stancl\Tenancy\Contracts\Tenant;

trait RunsTenantMigrations {
    /**
     * @param callable(list<string>): int $operation
     * @param class-string $startingEvent
     * @param class-string $completedEvent
     */
    private function runTenantMigrations(callable $operation, string $startingEvent, string $completedEvent): int {
        $options = $this->options();
        $originalTenant = tenancy()->initialized ? tenancy()->tenant : null;
        $originalConnection = DB::getDefaultConnection();

        try {
            if (! empty($options['path']) || ! empty($options['schema-path'])) {
                throw new LogicException('Tenant migration paths are owned by the eligible path resolver; path and schema overrides are not supported.');
            }

            if (! empty($options['database']) && $options['database'] !== 'tenant') {
                throw new LogicException('Tenant migration commands require the tenant connection.');
            }

            foreach (config('tenancy.migration_parameters', []) as $parameter => $value) {
                $name = ltrim($parameter, '-');

                if (in_array($name, ['path', 'realpath', 'database', 'schema-path'], true)) {
                    continue;
                }

                if ($this->getDefinition()->hasOption($name) && ! $this->input->hasParameterOption($parameter)) {
                    $this->input->setOption($name, $value);
                }
            }

            $selected = $this->option('tenants');
            $tenants = $selected ?: tenancy()->query()->cursor();

            foreach ($tenants as $selection) {
                $tenant = $selection instanceof Tenant ? $selection : tenancy()->find($selection);

                if (! $tenant instanceof Tenant) {
                    throw new LogicException('A selected tenant could not be found.');
                }

                try {
                    tenancy()->initialize($tenant);
                    $paths = $this->laravel->make(TenantMigrationPaths::class)->resolve($tenant);
                    $this->line('Tenant: ' . $tenant->getTenantKey());
                    event(new $startingEvent($tenant));
                    $status = $operation($paths);

                    if ($status !== self::SUCCESS) {
                        return $status;
                    }

                    event(new $completedEvent($tenant));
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

            return self::SUCCESS;
        } finally {
            foreach ($options as $name => $value) {
                $this->input->setOption($name, $value);
            }
        }
    }
}
```

Create/replace the complete file `plugins/islamdev/core/src/Tenancy/Commands/MigrateTenants.php`:

```php
<?php

namespace IslamDev\Core\Tenancy\Commands;

use Illuminate\Database\Console\Migrations\MigrateCommand;
use IslamDev\Core\Tenancy\Commands\Concerns\RunsTenantMigrations;
use Stancl\Tenancy\Commands\Migrate;
use Stancl\Tenancy\Events\DatabaseMigrated;
use Stancl\Tenancy\Events\MigratingDatabase;

class MigrateTenants extends Migrate {
    use RunsTenantMigrations;

    public function handle(): int {
        return $this->runTenantMigrations(
            function (array $paths): int {
                $this->input->setOption('database', 'tenant');
                $this->input->setOption('path', $paths);
                $this->input->setOption('realpath', true);

                return MigrateCommand::handle();
            },
            MigratingDatabase::class,
            DatabaseMigrated::class,
        );
    }
}
```

Create/replace the complete file `plugins/islamdev/core/src/Tenancy/Commands/RollbackTenantMigrations.php`:

```php
<?php

namespace IslamDev\Core\Tenancy\Commands;

use Illuminate\Database\Console\Migrations\RollbackCommand;
use IslamDev\Core\Tenancy\Commands\Concerns\RunsTenantMigrations;
use Stancl\Tenancy\Commands\Rollback;
use Stancl\Tenancy\Events\DatabaseRolledBack;
use Stancl\Tenancy\Events\RollingBackDatabase;

class RollbackTenantMigrations extends Rollback {
    use RunsTenantMigrations;

    public function handle(): int {
        return $this->runTenantMigrations(
            function (array $paths): int {
                $this->input->setOption('database', 'tenant');
                $this->input->setOption('path', $paths);
                $this->input->setOption('realpath', true);

                return RollbackCommand::handle();
            },
            RollingBackDatabase::class,
            DatabaseRolledBack::class,
        );
    }
}
```

Create/replace the complete file `plugins/islamdev/core/src/Tenancy/Commands/MigrateTenantsFresh.php`:

```php
<?php

namespace IslamDev\Core\Tenancy\Commands;

use Illuminate\Console\Command;
use IslamDev\Core\Tenancy\Commands\Concerns\RunsTenantMigrations;
use Stancl\Tenancy\Events\DatabaseMigrated;
use Stancl\Tenancy\Events\MigratingDatabase;

class MigrateTenantsFresh extends Command {
    use RunsTenantMigrations;

    protected $signature = 'tenants:migrate-fresh {--tenants=*} {--drop-views} {--step}';

    protected $description = 'Drop all tables and re-run all eligible migrations for tenant(s)';

    public function handle(): int {
        return $this->runTenantMigrations(
            function (array $paths): int {
                $status = $this->call('db:wipe', [
                    '--database' => 'tenant',
                    '--drop-views' => $this->option('drop-views'),
                    '--force' => true,
                ]);

                if ($status !== self::SUCCESS) {
                    return $status;
                }

                return $this->call('migrate', [
                    '--database' => 'tenant',
                    '--path' => $paths,
                    '--realpath' => true,
                    '--step' => $this->option('step'),
                    '--force' => true,
                ]);
            },
            MigratingDatabase::class,
            DatabaseMigrated::class,
        );
    }
}
```

## 4. Register the adapters and Core baseline

Stancl already registers these three command container keys. Replace their bindings in Core; do not register a second set of commands or add tenant paths to `loadMigrationsFrom()`. Keep the existing central listener unchanged.

Replace the complete file `plugins/islamdev/core/src/CoreServiceProvider.php`:

```php
<?php

namespace IslamDev\Core;

use Filament\Support\Facades\FilamentView;
use Filament\View\PanelsRenderHook;
use Illuminate\Database\Events\MigrationStarted;
use Illuminate\Foundation\Events\LocaleUpdated;
use Illuminate\Support\Facades\Event;
use IslamDev\Core\Localization\Services\FilamentLocaleDirection;
use IslamDev\Core\Localization\Services\LocaleConfiguration;
use IslamDev\Core\Localization\Services\LocaleContext;
use IslamDev\Core\Localization\Services\LocaleResolver;
use IslamDev\Core\Tenancy\Commands\MigrateTenants;
use IslamDev\Core\Tenancy\Commands\MigrateTenantsFresh;
use IslamDev\Core\Tenancy\Commands\RollbackTenantMigrations;
use IslamDev\Core\Tenancy\Listeners\EnsureCentralMigrationConnection;
use Stancl\Tenancy\Commands\Migrate;
use Stancl\Tenancy\Commands\MigrateFresh;
use Stancl\Tenancy\Commands\Rollback;
use Override;
use Spatie\LaravelPackageTools\Package;

class CoreServiceProvider extends PackageServiceProvider {
    public const string NAME = 'core';

    public static function centralMigrationPath(): string {
        return dirname(__DIR__) . '/database/migrations/central';
    }

    public static function tenantMigrationPath(): string {
        return dirname(__DIR__) . '/database/migrations/tenant';
    }

    public function configurePackage(Package $package): void {
        $package->name(self::NAME)->hasTranslations()->hasViews();
    }

    #[Override]
    public function packageRegistered(): void {
        parent::packageRegistered();

        $this->app->singleton(Migrate::class, MigrateTenants::class);
        $this->app->singleton(Rollback::class, RollbackTenantMigrations::class);
        $this->app->singleton(MigrateFresh::class, MigrateTenantsFresh::class);

        $this->app->singleton(LocaleContext::class, fn(): LocaleContext => new LocaleContext(
            $this->app,
            $this->app->make(LocaleResolver::class),
            config('app.locale'),
        ));
    }

    #[Override]
    public function bootingPackage(): void {
        parent::bootingPackage();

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
            fn(): string => view('core::components.presentation-styles')->render(),
        );
    }
}
```

Replace the complete file `config/tenancy.php`:

```php
<?php

declare(strict_types=1);

use App\Models\Tenant;
use IslamDev\Core\CoreServiceProvider;
use Stancl\Tenancy\Bootstrappers\CacheTenancyBootstrapper;
use Stancl\Tenancy\Bootstrappers\DatabaseTenancyBootstrapper;
use Stancl\Tenancy\Bootstrappers\FilesystemTenancyBootstrapper;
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
        Stancl\Tenancy\Bootstrappers\QueueTenancyBootstrapper::class,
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

Replace the complete file `app/Console/Commands/CreateLocalTenant.php`:

```php
<?php

namespace App\Console\Commands;

use App\Models\Tenant;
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
class CreateLocalTenant extends Command {
    private ?PDO $lock = null;

    private ?PDO $admin = null;

    private ?string $database = null;

    private ?string $role = null;

    private bool $locked = false;

    private bool $databaseCreated = false;

    private bool $roleCreated = false;

    private bool $registered = false;

    private string $phase = 'configuration';

    public function handle(): int {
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

    private function validateEnvironment(): bool {
        if (! app()->environment(['local', 'testing'])) {
            $this->error('Tenant creation is allowed only in local/testing environments.');

            return false;
        }

        return true;
    }

    private function validateSubdomain(string $label): bool {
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

    private function validateCentralContext(): bool {
        if (tenancy()->initialized || DB::getDefaultConnection() !== 'central') {
            $this->error('Run this command from central context.');

            return false;
        }

        return true;
    }

    private function resetState(): void {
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

    private function validateConfiguration(): void {
        if (
            blank(config('database.connections.provisioning.password'))
            || filled(config('database.connections.central.url'))
        ) {
            throw new RuntimeException(
                'Administrator password required; central DB_URL must be empty.'
            );
        }
    }

    private function acquireLock(string $label): void {
        $this->lock = DB::connection('central')->getPdo();

        $statement = $this->lock->prepare(
            'SELECT pg_advisory_lock(73401, hashtext(?))'
        );

        $statement->execute([$label]);
        $this->locked = true;
    }

    private function releaseLock(string $label): void {
        if ($this->locked && $this->lock instanceof PDO) {
            $statement = $this->lock->prepare(
                'SELECT pg_advisory_unlock(73401, hashtext(?))'
            );

            $statement->execute([$label]);
        }
    }

    private function connectAdministrator(): void {
        $this->admin = DB::connection('provisioning')->getPdo();
    }

    private function existingTenantIsHealthy(string $label): bool {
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

    private function prepareTenant(): Tenant {
        $tenant = new Tenant;
        $tenant->id = (string) Str::uuid();

        $suffix = str_replace('-', '', $tenant->id);

        $this->database = 'cf_t_' . $suffix;
        $this->role = 'cf_u_' . $suffix;

        $tenant->tenancy_db_name = $this->database;
        $tenant->tenancy_db_username = $this->role;
        $tenant->tenancy_db_password = bin2hex(random_bytes(32));

        return $tenant;
    }

    private function createRole(Tenant $tenant): void {
        $this->admin->exec(
            'CREATE ROLE ' . $this->identifier($this->role)
                . ' LOGIN NOSUPERUSER NOCREATEDB NOCREATEROLE NOREPLICATION NOBYPASSRLS PASSWORD '
                . $this->admin->quote($tenant->tenancy_db_password)
        );

        $this->roleCreated = true;
    }

    private function createDatabase(): void {
        $this->admin->exec(
            'CREATE DATABASE ' . $this->identifier($this->database)
                . ' OWNER ' . $this->identifier($this->role)
                . " TEMPLATE template0 ENCODING 'UTF8'"
        );

        $this->databaseCreated = true;
    }

    private function restrictDatabaseAccess(): void {
        $this->admin->exec(
            'REVOKE ALL ON DATABASE ' . $this->identifier($this->database)
                . ' FROM PUBLIC'
        );
    }

    private function configureTenantAdministratorConnection(): void {
        config([
            'database.connections.provisioning_tenant' => array_replace(
                config('database.connections.provisioning'),
                ['database' => $this->database],
            ),
        ]);

        DB::purge('provisioning_tenant');
    }

    private function enableVector(): void {
        $setup = DB::connection('provisioning_tenant');

        $setup->statement('REVOKE CREATE ON SCHEMA public FROM PUBLIC');
        $setup->statement('CREATE EXTENSION IF NOT EXISTS vector');

        DB::purge('provisioning_tenant');
    }

    private function runTenantMigrations(Tenant $tenant): void {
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

    private function registerTenant(Tenant $tenant, string $label): void {
        DB::connection('central')->transaction(function () use ($tenant, $label): void {
            $tenant->save();
            $tenant->createDomain($label);
        });

        $this->registered = true;
    }

    private function checkHealth(Tenant $tenant, PDO $admin): void {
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
    private function validateTenantCredentials(Tenant $tenant): array {
        if (! Str::isUuid($tenant->id)) {
            throw new RuntimeException('Invalid tenant identifier.');
        }

        $suffix = str_replace('-', '', $tenant->id);
        $configuration = $tenant->database()->connection();

        if (
            $configuration['database'] !== 'cf_t_' . $suffix
            || $configuration['username'] !== 'cf_u_' . $suffix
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

    private function checkTenantConnection(string $username): void {
        $row = DB::connection('tenant')->selectOne(
            "SELECT current_user, '[1,2,3]'::vector <-> '[1,2,3]'::vector AS distance"
        );

        if ($row->current_user !== $username || (float) $row->distance !== 0.0) {
            throw new RuntimeException('Tenant connection health check failed.');
        }
    }

    private function checkPendingMigrations(Tenant $tenant): void {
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

    private function removeUnregisteredResources(): void {
        if ($this->registered || ! $this->admin instanceof PDO) {
            return;
        }

        try {
            if ($this->databaseCreated) {
                $this->admin->exec(
                    'DROP DATABASE ' . $this->identifier($this->database)
                );
            }

            if ($this->roleCreated) {
                $this->admin->exec(
                    'DROP ROLE ' . $this->identifier($this->role)
                );
            }
        } catch (Throwable) {
            $this->error(
                "Cleanup incomplete. Inspect database {$this->database} and role {$this->role}; do not retry by deleting unrelated resources."
            );
        }
    }

    private function restoreCentral(): void {
        try {
            tenancy()->end();
        } finally {
            DB::purge('tenant');
            DB::setDefaultConnection('central');
        }
    }

    private function closeAdministratorConnections(): void {
        DB::purge('provisioning_tenant');
        DB::purge('provisioning');
    }

    private function identifier(string $value): string {
        if (! preg_match('/\Acf_[tu]_[a-f0-9]{32}\z/', $value)) {
            throw new RuntimeException('Unexpected database identifier.');
        }

        return '"' . $value . '"';
    }
}
```

## 5. Update live temporary-migration fixtures

These are compatibility edits to existing helpers, not new Step 18 coverage. Use an unsaved tenant to resolve the Core baseline without a registry lookup. Core remains the first returned path. Leave `tests/Support/infrastructure-check.php` unchanged: its migration discovery is central-only. Leave the frozen `Fixtures/Migrations/BeforeCore/` tree untouched.

Replace the complete file `tests/Support/ProvisioningProbe.php`:

```php
<?php

namespace Tests\Support;

use App\Models\Tenant;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use PDO;
use PHPUnit\Framework\Assert;
use Ramsey\Uuid\Uuid;
use IslamDev\Core\Tenancy\Services\TenantMigrationPaths;
use RuntimeException;

final class ProvisioningProbe {
    public static function label(): string {
        return 'probe-' . bin2hex(random_bytes(6));
    }
    /** @return array{tenants: string, domains: string, databases: array, roles: array} */
    public static function snapshot(): array {
        return [
            'tenants' => hash('sha256', DB::connection('central')->table('tenants')->orderBy('id')->get()->toJson()),
            'domains' => hash('sha256', DB::connection('central')->table('domains')->orderBy('id')->get()->toJson()),
            'databases' => DB::connection('provisioning')->table('pg_database')->orderBy('datname')->pluck('datname')->all(),
            'roles' => DB::connection('provisioning')->table('pg_roles')->orderBy('rolname')->pluck('rolname')->all(),
        ];
    }

    public static function connect(?Tenant $tenant = null, ?string $database = null): PDO {
        $c = $tenant?->database()->connection() ?? config('database.connections.central');
        return new PDO(
            "pgsql:host={$c['host']};port={$c['port']};dbname=" . ($database ?? $c['database']) . ";sslmode={$c['sslmode']};connect_timeout=5",
            $c['username'],
            $c['password'],
            [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION],
        );
    }
    public static function assertCentralAndUnlocked(string $label): void {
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
    public static function reserve(TenantFixtures $fixtures): Tenant {
        $tenant = new Tenant;
        $tenant->id = (string) Str::uuid();
        $suffix = str_replace('-', '', $tenant->id);
        $tenant->tenancy_db_name = 'cf_t_' . $suffix;
        $tenant->tenancy_db_username = 'cf_u_' . $suffix;
        $tenant->tenancy_db_password = bin2hex(random_bytes(32));
        $fixtures->remember($tenant);

        return $tenant;
    }
    public static function attempt(string $label, ?Tenant $candidate = null): int {
        if ($candidate !== null) {
            Str::createUuidsUsing(fn() => Uuid::fromString($candidate->id));
        }
        try {
            return Artisan::call('tenants:create-local', ['subdomain' => $label, '--no-interaction' => true]);
        } finally {
            if ($candidate !== null) {
                Str::createUuidsNormally();
            }
        }
    }
    public static function migration(): string {
        require base_path('tests/bootstrap.php');
        $directory = app(TenantMigrationPaths::class)->resolve(new Tenant)[0];
        if (! is_dir($directory) && ! mkdir($directory, 0777, true) && ! is_dir($directory)) {
            throw new RuntimeException('Cannot create test migration directory.');
        }
        $path = $directory . '/2099_01_01_000000_step8_' . bin2hex(random_bytes(6)) . '.php';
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

Replace the complete file `plugins/islamdev/core/tests/Helpers/CentralMigrationProbe.php`:

```php
<?php

namespace IslamDev\Core\Tests\Helpers;

use App\Models\Tenant;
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

Replace the complete file `plugins/islamdev/core/tests/Helpers/central-migration-boot.php`:

```php
<?php

declare(strict_types=1);

use App\Models\Tenant;
use App\Models\User;
use Illuminate\Contracts\Console\Kernel;
use Illuminate\Database\Events\MigrationStarted;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Schema;
use IslamDev\Core\CoreServiceProvider;
use IslamDev\Core\Tests\Helpers\CentralMigrationProbe;
use IslamDev\Core\Tenancy\Services\TenantMigrationPaths;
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


## 6. Immediate verification in the isolated testing project

First format the implementation and compatibility edits. No dependency refresh is required. Inspect the diff before proceeding; it must not rewrite central migrations or frozen fixtures.

```bash
docker compose -f docker-compose.yaml exec -T app vendor/bin/pint --dirty --format agent
git diff --check
git diff --stat
```

Use the following temporary `playground.php` only for the new path-set/command contracts that the existing tests do not cover. Existing provisioning and central-compatibility tests remain responsible for their established behavior. Permanent coverage belongs to Step 18.

Before replacing the playground, preserve the developer's current contents and uncommitted changes. Run this in the same terminal that will run verification below:

```bash
step17_backup="$(mktemp "${TMPDIR:-/tmp}/crownfalcon-step17-playground.XXXXXX")"
cp -p playground.php "${step17_backup:?Missing playground backup}"
printf 'Playground backup: %s\n' "$step17_backup"
```

Temporarily replace the complete repository-root file `playground.php` with:

```php
<?php

declare(strict_types=1);

use App\Models\Tenant;
use Illuminate\Contracts\Console\Kernel;
use Illuminate\Filesystem\Filesystem;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use IslamDev\Core\CoreServiceProvider;
use IslamDev\Core\Tenancy\Commands\MigrateTenants;
use IslamDev\Core\Tenancy\Commands\MigrateTenantsFresh;
use IslamDev\Core\Tenancy\Commands\RollbackTenantMigrations;
use IslamDev\Core\Tenancy\Services\TenantMigrationPaths;
use PHPUnit\Framework\Assert;
use Stancl\Tenancy\Commands\Migrate;
use Stancl\Tenancy\Commands\MigrateFresh;
use Stancl\Tenancy\Commands\Rollback;
use Stancl\Tenancy\Contracts\Tenant as TenantContract;
use Tests\Support\ProvisioningProbe;
use Tests\Support\TenantFixtures;

require __DIR__ . '/plugins/islamdev/core/tests/bootstrap.php';

$app = require __DIR__ . '/bootstrap/app.php';
$app->make(Kernel::class)->bootstrap();

Assert::assertSame('testing', app()->environment());
Assert::assertSame('central', DB::getDefaultConnection());
Assert::assertSame('crownfalcon_test', config('database.connections.central.database'));
Assert::assertInstanceOf(MigrateTenants::class, app(Migrate::class));
Assert::assertInstanceOf(RollbackTenantMigrations::class, app(Rollback::class));
Assert::assertInstanceOf(MigrateTenantsFresh::class, app(MigrateFresh::class));
Assert::assertNotContains(CoreServiceProvider::tenantMigrationPath(), app('migrator')->paths());
Assert::assertSame(
    [realpath(CoreServiceProvider::tenantMigrationPath())],
    app(TenantMigrationPaths::class)->resolve(new Tenant),
);

$workspace = '/work/core-migrations17-' . bin2hex(random_bytes(12));
$fixtures = new TenantFixtures;
$labelA = ProvisioningProbe::label();
$labelB = ProvisioningProbe::label();
$originalBinding = app(TenantMigrationPaths::class);

if (! mkdir($workspace, 0700)) {
    throw new RuntimeException('Could not create Step 17 workspace.');
}

/** @return string */
function step17Migration(string $directory, string $identity, string $table, bool $fail = false): string {
    if (! preg_match('/\Acore17_[a-z0-9_]+\z/', $table)) {
        throw new RuntimeException('Invalid temporary table name.');
    }

    $path = $directory . '/' . $identity . '.php';
    if (file_exists($path)) {
        throw new RuntimeException('Refusing to replace an existing temporary migration.');
    }

    $statement = $fail
        ? 'throw new RuntimeException("Step 17 controlled migration failure");'
        : 'DB::statement("CREATE TABLE ' . $table . ' (value text)");';
    $code = '<?php' . PHP_EOL
        . 'use Illuminate\Database\Migrations\Migration;' . PHP_EOL
        . 'use Illuminate\Support\Facades\DB;' . PHP_EOL
        . 'return new class extends Migration {' . PHP_EOL
        . 'public function up(): void { ' . $statement . ' }' . PHP_EOL
        . 'public function down(): void { DB::statement("DROP TABLE IF EXISTS ' . $table . '"); }' . PHP_EOL
        . '};' . PHP_EOL;

    if (file_put_contents($path, $code) === false) {
        throw new RuntimeException('Could not write Step 17 migration.');
    }

    return $path;
}

/** @param array<string, mixed> $options */
function step17Call(string $command, array $options): void {
    Assert::assertSame(0, Artisan::call($command, ['--no-interaction' => true, ...$options]), Artisan::output());
    Assert::assertFalse(tenancy()->initialized);
    Assert::assertSame('central', DB::getDefaultConnection());
}

function step17HasTable(Tenant $tenant, string $table): bool {
    try {
        tenancy()->initialize($tenant);

        return Schema::connection('tenant')->hasTable($table);
    } finally {
        tenancy()->end();
        DB::purge('tenant');
        DB::setDefaultConnection('central');
    }
}

try {
    foreach (['eligible', 'ineligible', 'duplicate'] as $directory) {
        if (! mkdir($workspace . '/' . $directory, 0700)) {
            throw new RuntimeException('Could not create Step 17 migration directories.');
        }
    }

    $first = '2099_01_01_000017_core17_first';
    $second = '2099_01_01_000018_core17_second';
    step17Migration($workspace . '/eligible', $first, 'core17_first');
    step17Migration($workspace . '/ineligible', '2099_01_01_000019_core17_excluded', 'core17_excluded');

    $resolver = new class(app(Filesystem::class), $workspace) extends TenantMigrationPaths {
        public bool $enabled = true;
        public bool $duplicate = false;
        public bool $central = false;

        public function __construct(Filesystem $files, private string $workspace) {
            parent::__construct($files);
        }

        /** @return list<string> */
        protected function eligiblePaths(TenantContract $tenant): array {
            return [
                ...parent::eligiblePaths($tenant),
                ...($this->enabled ? [$this->workspace . '/eligible', $this->workspace . '/eligible/.'] : []),
                ...($this->duplicate ? [$this->workspace . '/duplicate'] : []),
                ...($this->central ? [CoreServiceProvider::centralMigrationPath()] : []),
            ];
        }
    };
    app()->instance(TenantMigrationPaths::class, $resolver);
    Assert::assertCount(2, $resolver->resolve(new Tenant));

    $candidate = ProvisioningProbe::reserve($fixtures);
    Assert::assertFalse($candidate->exists);
    Assert::assertCount(2, $resolver->resolve($candidate));
    Assert::assertSame(0, ProvisioningProbe::attempt($labelA, $candidate), Artisan::output());
    $tenantA = Tenant::query()->findOrFail($candidate->id);
    Assert::assertTrue(step17HasTable($tenantA, 'core17_first'));
    Assert::assertFalse(step17HasTable($tenantA, 'core17_excluded'));

    $resolver->enabled = false;
    $tenantB = $fixtures->create($labelB);
    Assert::assertCount(1, $resolver->resolve($tenantB));
    Assert::assertFalse(step17HasTable($tenantB, 'core17_first'));
    $resolver->enabled = true;

    step17Migration($workspace . '/eligible', $second, 'core17_second');
    Assert::assertSame(1, ProvisioningProbe::attempt($labelA));
    Assert::assertStringContainsString('existing tenant health check', Artisan::output());
    ProvisioningProbe::assertCentralAndUnlocked($labelA);
    Assert::assertFalse(step17HasTable($tenantA, 'core17_second'));

    step17Call('tenants:migrate', ['--tenants' => [$tenantA->id], '--force' => true]);
    Assert::assertTrue(step17HasTable($tenantA, 'core17_second'));
    Assert::assertFalse(step17HasTable($tenantB, 'core17_second'));
    Assert::assertFalse(Schema::connection('central')->hasTable('core17_first'));
    Assert::assertFalse(Schema::connection('central')->hasTable('core17_second'));
    Assert::assertSame(0, ProvisioningProbe::attempt($labelA), Artisan::output());

    step17Call('tenants:migrate', ['--tenants' => [$tenantA->id], '--force' => true]);
    step17Call('tenants:rollback', ['--tenants' => [$tenantA->id], '--force' => true]);
    Assert::assertFalse(step17HasTable($tenantA, 'core17_second'));
    Assert::assertTrue(step17HasTable($tenantA, 'core17_first'));
    step17Call('tenants:migrate', ['--tenants' => [$tenantA->id], '--force' => true]);

    $duplicate = step17Migration($workspace . '/duplicate', $first, 'core17_duplicate');
    $resolver->duplicate = true;
    $rejected = false;
    try {
        $resolver->resolve($tenantA);
    } catch (LogicException $exception) {
        Assert::assertStringContainsString('Duplicate eligible tenant migration identity', $exception->getMessage());
        $rejected = true;
    }
    Assert::assertTrue($rejected);
    $resolver->duplicate = false;
    Assert::assertTrue(unlink($duplicate));

    $resolver->central = true;
    $rejected = false;
    try {
        $resolver->resolve($tenantA);
    } catch (LogicException $exception) {
        Assert::assertStringContainsString('Central migration directories', $exception->getMessage());
        $rejected = true;
    }
    Assert::assertTrue($rejected);
    $resolver->central = false;

    foreach ([
        ['--database' => 'central'],
        ['--path' => [$workspace . '/ineligible'], '--realpath' => true],
        ['--schema-path' => '/work/not-an-eligible-schema.sql'],
    ] as $override) {
        $rejected = false;
        try {
            Artisan::call('tenants:migrate', [
                '--tenants' => [$tenantA->id],
                '--force' => true,
                '--no-interaction' => true,
                ...$override,
            ]);
        } catch (LogicException) {
            $rejected = true;
        }
        Assert::assertTrue($rejected, 'Unsafe migration override was accepted.');
        Assert::assertFalse(tenancy()->initialized);
        Assert::assertSame('central', DB::getDefaultConnection());
    }
    step17Call('tenants:migrate', ['--tenants' => [$tenantA->id], '--force' => true]);

    $failure = step17Migration($workspace . '/eligible', '2099_01_01_000020_core17_failure', 'core17_failure', true);
    $rejected = false;
    try {
        Artisan::call('tenants:migrate', ['--tenants' => [$tenantA->id], '--force' => true, '--no-interaction' => true]);
    } catch (RuntimeException $exception) {
        Assert::assertSame('Step 17 controlled migration failure', $exception->getMessage());
        $rejected = true;
    }
    Assert::assertTrue($rejected);
    Assert::assertFalse(tenancy()->initialized);
    Assert::assertSame('central', DB::getDefaultConnection());
    Assert::assertTrue(unlink($failure));
    step17Call('tenants:migrate', ['--tenants' => [$tenantA->id], '--force' => true]);

    // Destructive only to the disposable, explicitly selected tenant A.
    step17Call('tenants:migrate-fresh', ['--tenants' => [$tenantA->id]]);
    Assert::assertTrue(step17HasTable($tenantA, 'core17_first'));
    Assert::assertTrue(step17HasTable($tenantA, 'core17_second'));
    Assert::assertFalse(step17HasTable($tenantA, 'core17_excluded'));
    Assert::assertFalse(step17HasTable($tenantB, 'core17_first'));

    $resolver->enabled = false;
    step17Call('tenants:migrate', ['--tenants' => [$tenantB->id], '--force' => true]);
    Assert::assertFalse(step17HasTable($tenantB, 'core17_second'));
    Assert::assertCount(1, $resolver->resolve($tenantB));
    echo 'PASS: Core baseline, unsaved provisioning, multiple paths, pending checks, tenant scope switching, rollback, duplicate rejection, central exclusion, failure restoration and fresh delegation' . PHP_EOL;
} finally {
    app()->instance(TenantMigrationPaths::class, $originalBinding);
    try {
        $fixtures->cleanup();
    } finally {
        if (! (new Filesystem)->deleteDirectory($workspace)) {
            throw new RuntimeException('Could not clean the Step 17 migration workspace.');
        }
    }
}
```

Run the following block in that same terminal after saving every file. It creates a uniquely named disposable testing project, copies the final source through the app's established startup, runs serial checks, restores the exact playground backup on both success and failure, and refreshes the restored playground in the testing copy. It does not run migrations on development data. The full suite is the final regression check; include its output with the review handoff.

```bash
(
    set -euo pipefail
    : "${step17_backup:?Create the playground backup before continuing}"
    test -f "$step17_backup"
    step17_project="crownfalcon-step17-$(date +%s)-$$"
    step17_compose() {
        docker compose -p "${step17_project:?Missing Step 17 project}" -f docker-compose.testing.yaml "$@"
    }
    step17_restore() {
        restore_status=$?
        trap - EXIT HUP INT TERM
        if cp -p "$step17_backup" playground.php; then
            if step17_compose ps --status running --services | rg -qx app; then
                if ! step17_compose cp playground.php app:/var/www/html/playground.php; then
                    printf 'Playground restored on host; refresh the testing copy before further checks.\n' >&2
                    restore_status=1
                fi
            fi
            rm -f "$step17_backup"
        else
            printf 'Restore playground manually from %s\n' "$step17_backup" >&2
            restore_status=1
        fi
        if [ "$restore_status" -eq 0 ]; then
            step17_compose down --volumes --remove-orphans
        else
            printf 'Retained disposable project for diagnosis: %s\n' "$step17_project" >&2
            printf 'Cleanup only this testing project: docker compose -p %s -f docker-compose.testing.yaml down --volumes --remove-orphans\n' "$step17_project" >&2
        fi
        exit "$restore_status"
    }
    trap step17_restore EXIT
    trap 'exit 130' INT
    trap 'exit 143' HUP TERM

    printf 'Step 17 testing project: %s\n' "$step17_project"
    npm ci
    npm run build
    step17_compose config --quiet
    step17_compose up --build -d --wait --wait-timeout 240
    step17_compose run --rm tests php playground.php
    step17_compose run --rm tests php artisan test --compact plugins/islamdev/core/tests/Feature/Tenancy/CentralMigrationCompatibilityTest.php --fail-on-skipped
    step17_compose run --rm tests php artisan test --compact plugins/islamdev/core/tests/Feature/PackageLoading tests/Feature/TenantInfrastructure/Platform tests/Feature/TenantInfrastructure/Provisioning --fail-on-skipped
    step17_compose run --rm tests php artisan test --compact --fail-on-skipped
)
```

Expected: the playground prints its `PASS` line and exits 0; all focused tests and the complete serial suite pass with no skipped tests. The eight Step 16 cases still preserve central history and reject wrong central migration connections. Existing provisioning tests still prove rollback/cleanup, existing-data preservation, pending-migration detection and concurrency through the moved directory. New permanent assertions for Step 17 remain Step 18 work.

If source changes after testing startup, recreate the disposable project before rerunning this block so the copied source and moved paths agree. Back up the restored playground again before installing the temporary contents for a rerun. Do not copy only new files over an old testing tree after a directory move: that can leave stale tenant migration files behind.

If the terminal or test container is forcibly killed before cleanup, restore `playground.php` from the printed backup path if it still exists. Do not reset it from Git. The unique testing project's volumes contain any surviving `/work/core-migrations17-*` workspace and owned test tenants; use the exact printed project cleanup command to remove those disposable volumes. Never run an unscoped development `down --volumes`, delete unrelated databases/roles, or weaken the safety bootstrap to make a check pass.

After the playground has been restored:

```bash
git diff --check
git status --short
git diff -- app/Console/Commands/CreateLocalTenant.php config/tenancy.php plugins/islamdev/core/src/CoreServiceProvider.php tests/Support/ProvisioningProbe.php plugins/islamdev/core/tests/Helpers/CentralMigrationProbe.php plugins/islamdev/core/tests/Helpers/central-migration-boot.php
```

## 7. Review handoff and completion boundary

Provide the full implementation diff, including newly added Core classes and moved `.gitkeep`, the printed testing-project name, playground output/exit status, focused and complete-suite results, Pint result, and confirmation that the exact playground backup was restored. Do not include the temporary playground as feature code. Preserve any pre-existing playground diff.

Acceptance requires Core-only production eligibility without optional state, a shared fresh resolution for provisioning/migration execution/pending checks, multiple-path support without consumer changes, duplicate identity rejection, central path exclusion, safe repeats, and restored context after failures. The temporary check provides immediate evidence; it does not complete the implementation/testing pair. Leave `docs/CURRENT_FEATURE.md`, the feature progress records, central migrations, historical fixtures and earlier step guides unchanged. Wait for review before requesting Step 18.
