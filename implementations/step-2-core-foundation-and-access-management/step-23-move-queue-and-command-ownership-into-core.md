# Step 23 — Move queue and command ownership into Core

Implement [Step 23 of the Core plan](../../docs/features/step-2-core-foundation-and-access-management/implementation.md#step-23--move-queue-and-command-ownership-into-core). Step 22 and the Steps 21–22 pair were accepted on 2026-11-14 with developer-confirmed passing checks. Apply this implementation manually and supply the diff and verification results before starting Step 24.

Move the existing provisioning command, local queue verification job, remaining tenancy provider hooks, infrastructure application tests, and their application helpers into Core. Preserve the command's signature, output, local/testing guard, advisory lock, provisioning algorithm, migration resolver, and cleanup. Preserve queue configuration, event ordering, named queues, retries, and worker restoration. Step 25 extracts the provisioning service.

Retain compatibility classes at both serialized job names, `App\Jobs\LocalQueueProbe` and `Tests\Support\QueueProbeJob`. Their implementations move to Core, while the old classes extend the new classes without overrides. Both jobs currently serialize public constructor and queue state. Keep those property names and visibility, constructor signatures, traits, and handler behavior. Existing payloads can resolve their old classes and new callers can use the Core classes. Step 24 adds permanent archived-payload coverage before considering any future compatibility-class retirement.

The checked versions are Laravel 13.30.1, Stancl Tenancy 3.10.1, Package Tools 1.93.3, Pest 5.1.3, and Pint 1.30.5. Boost documentation and installed Package Tools/Stancl source were consulted for command declarations and queue lifecycle behavior. [Laravel package commands](https://laravel.com/docs/13.x/packages#commands) · [Queue job events](https://laravel.com/docs/13.x/queues#job-events)

## 1. Prepare a coordinated move

From the repository root with the development app running, stop the development workers before editing their classes and registrations. Clear the generated caches while the old provider and command paths exist. Retain the development volumes and pending jobs.

```bash
docker compose -f docker-compose.yaml exec -T app composer show --direct --no-interaction
docker compose -f docker-compose.yaml stop worker-central worker-tenant
docker compose -f docker-compose.yaml exec -T app php artisan config:clear --no-interaction
docker compose -f docker-compose.yaml exec -T app php artisan route:clear --no-interaction
docker compose -f docker-compose.yaml exec -T app php artisan clear-compiled --no-interaction
mkdir -p plugins/islamdev/core/tests/Feature/Tenancy/Provisioning plugins/islamdev/core/tests/Feature/Tenancy/Queues plugins/islamdev/core/tests/Feature/Tenancy/Platform
```

Apply sections 2–6 together before running Artisan again. All destination classes and test bodies move from existing files, so create their destinations directly using the complete contents below. Existing Core PSR-4 and Pest discovery cover these paths. Composer manifest and dependency versions remain the installed baseline.

## 2. Move the command and local job

Core declares `CreateLocalTenant` through `hasCommands()`. Its body below is copied from the current command with its namespace changed. Both migration execution and health checks continue calling `TenantMigrationPaths::resolve()`.

Create `plugins/islamdev/core/src/Tenancy/Console/Commands/CreateLocalTenant.php` with the complete contents below.

```php
<?php

namespace IslamDev\Core\Tenancy\Console\Commands;

use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use IslamDev\Core\Tenancy\Models\Tenant;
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

Create `plugins/islamdev/core/src/Tenancy/Jobs/LocalQueueProbe.php` with the complete contents below.

```php
<?php

namespace IslamDev\Core\Tenancy\Jobs;

use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Support\Facades\DB;
use RuntimeException;

class LocalQueueProbe implements ShouldQueue {
    use Queueable;

    /**
     * Create a new job instance.
     */
    public function __construct(
        public string $run,
        public int $recordId,
        public string $value,
        public ?string $expectedTenant,
        public bool $failOnce = false,
        public bool $alwaysFail = false,
    ) {
    }

    /**
     * Execute the job.
     */
    public function handle(): void {
        if (! app()->environment('local') || preg_match('/\A[a-f0-9]{12}\z/', $this->run) !== 1) {
            throw new RuntimeException('This verification job is local-only.');
        }

        $actualTenant = tenancy()->initialized ? (string) tenancy()->tenant->getTenantKey() : null;

        if ($actualTenant !== $this->expectedTenant) {
            throw new RuntimeException('Unexpected tenant context.');
        }

        if ($this->alwaysFail) {
            throw new RuntimeException('Intentional terminal verification failure.');
        }

        DB::table('step6_' . $this->run)->updateOrInsert(
            ['id' => $this->recordId],
            ['value' => $this->value, 'attempts' => $this->attempts()],
        );

        if ($this->failOnce && $this->attempts() === 1) {
            throw new RuntimeException('Intentional retry after an idempotent write.');
        }
    }
}
```

Replace `app/Jobs/LocalQueueProbe.php` with the complete contents below.

```php
<?php

namespace App\Jobs;

use IslamDev\Core\Tenancy\Jobs\LocalQueueProbe as CoreLocalQueueProbe;

/**
 * Preserve the serialized class name for pending, delayed, reserved, and retryable legacy jobs.
 */
class LocalQueueProbe extends CoreLocalQueueProbe
{
}
```

## 3. Move provider hooks and declare the package command

The tenancy provider keeps its registration slot after the panel provider. Its tenant-created pipeline, resource-sync listener, payload guard, processing guard, and final cleanup hooks move together. The existing Core provider still owns request initialization and safe bootstrap listeners. Keep one registration of each provider.

Create `plugins/islamdev/core/src/Tenancy/Providers/TenancyServiceProvider.php` with the complete contents below.

```php
<?php

declare(strict_types=1);

namespace IslamDev\Core\Tenancy\Providers;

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

Replace `bootstrap/providers.php` with the complete contents below.

```php
<?php

use App\Providers\Filament\AdminPanelProvider;
use IslamDev\Core\Tenancy\Providers\TenancyServiceProvider;
use IslamDev\Core\CoreServiceProvider;
use IslamDev\Core\Tenancy\Providers\LivewireServiceProvider;
use Spatie\Permission\PermissionServiceProvider;

return [
    CoreServiceProvider::class,
    LivewireServiceProvider::class,
    AdminPanelProvider::class,
    TenancyServiceProvider::class,
    PermissionServiceProvider::class,
];
```

Replace `plugins/islamdev/core/src/CoreServiceProvider.php` with the complete contents below.

```php
<?php

namespace IslamDev\Core;

use Filament\Support\Facades\FilamentView;
use Filament\View\PanelsRenderHook;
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
use IslamDev\Core\Tenancy\Console\Commands\CreateLocalTenant;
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
use Stancl\Tenancy\Middleware\ScopeSessions;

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
     * Describe Core's package name and declare translations, views, routes, and
     * the provisioning command through the Package Tools lifecycle.
     *
     * Accepts the mutable package definition supplied by Package Tools. Sets its
     * name to core and declares translations, views, routes, and the command. Changes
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
            ->hasRoutes('platform', 'tenant')
            ->hasCommands(CreateLocalTenant::class);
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
        $router->middlewareGroup('core.tenant', ['web', ScopeSessions::class]);

        Event::listen(TenancyInitialized::class, [BootstrapTenancySafely::class, 'bootstrap']);
        Event::listen(TenancyEnded::class, RevertToCentralContext::class);
        Event::listen(TenancyEnded::class, [BootstrapTenancySafely::class, 'reset']);
    }
}
```

## 4. Move application helpers and retain queued test-job compatibility

Move provisioning, tenant-fixture, queue-probe, and worker-job implementations into Core. Keep root environment bootstrap, Docker/Compose checks, Nginx tooling, and the test runner wiring available at their existing entry points.

`QueueProbe` intentionally imports the legacy `Tests\Support\QueueProbeJob` compatibility class for its existing dispatch method. This preserves the dispatched job identity and makes the existing worker/failure/restart regressions exercise the old serialized name. The moved `QueueIsolationTest` uses the new Core job directly in its existing commit/rollback cases, exercising newly namespaced work as well. The Core job is extensible so the final legacy class can inherit it.

Create `plugins/islamdev/core/tests/Helpers/ProvisioningProbe.php` with the complete contents below.

```php
<?php

namespace IslamDev\Core\Tests\Helpers;

use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use IslamDev\Core\Tenancy\Models\Tenant;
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

Create `plugins/islamdev/core/tests/Helpers/TenantFixtures.php` with the complete contents below.

```php
<?php

namespace IslamDev\Core\Tests\Helpers;

use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use IslamDev\Core\Tenancy\Models\Tenant;
use RuntimeException;
use Stancl\Tenancy\Database\Models\Domain;

class TenantFixtures
{
    /** @var array<string, array{database: string, role: string}> */
    private array $owned = [];

    public function create(?string $label = null): Tenant
    {
        $label ??= 'test-'.bin2hex(random_bytes(6));
        if (Domain::query()->where('domain', $label)->exists()) {
            throw new RuntimeException('Fixture label already exists; refusing to adopt it.');
        }
        $exit = Artisan::call('tenants:create-local', ['subdomain' => $label]);
        $tenant = Domain::query()->where('domain', $label)->first()?->tenant;
        if ($tenant instanceof Tenant) {
            $this->remember($tenant);
        }
        if ($exit !== 0 || ! $tenant instanceof Tenant) {
            throw new RuntimeException('Test tenant creation failed: '.Artisan::output());
        }

        return $tenant;
    }

    public function remember(Tenant $tenant): void
    {
        $this->owned[(string) $tenant->getTenantKey()] = [
            'database' => $tenant->tenancy_db_name,
            'role' => $tenant->tenancy_db_username,
        ];
    }

    public function cleanup(): void
    {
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
            $admin->unprepared('DROP DATABASE IF EXISTS "'.$database.'" WITH (FORCE)');
            $admin->unprepared('DROP ROLE IF EXISTS "'.$role.'"');
            DB::connection('central')->table('domains')->where('tenant_id', $id)->delete();
            DB::connection('central')->table('tenants')->where('id', $id)->delete();
            unset($this->owned[$id]);
        }
    }
}
```

Create `plugins/islamdev/core/tests/Helpers/QueueProbeJob.php` with the complete contents below.

```php
<?php

namespace IslamDev\Core\Tests\Helpers;

use App\Models\User;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use RuntimeException;

class QueueProbeJob implements ShouldQueue
{
    use Queueable;

    public function __construct(
        public string $run,
        // Identify the row this job should create or update.
        public int $record,
        // The tenant ID this job expects to run under.
        //
        // "?string" means a string or null is allowed.
        // null means the job must run in the central/platform context.
        public ?string $expectedTenant,
        // Select whether this job deliberately fails:
        //
        // ''       = normal execution
        // 'always' = fail on every attempt
        // 'once'   = fail on the first attempt, then succeed on retry
        public string $failure = '',
    ) {}

    public function handle(): void
    {
        static $workerIdentity;
        $workerIdentity ??= gethostname().':'.getmypid().':'.bin2hex(random_bytes(8));
        if (! app()->environment('testing') || ! preg_match('/\Astep11_[a-f0-9]{12}\z/', $this->run)) {
            throw new RuntimeException('Test queue job outside its isolated environment.');
        }
        // This job does not initialize tenancy itself.
        // Stancl should already have initialized it from the queue payload.
        $actual = tenancy()->initialized ? (string) tenant()->getTenantKey() : null;
        if ($actual !== $this->expectedTenant) {
            throw new RuntimeException('Wrong queue tenant context.');
        }
        // Tenant jobs use their tenant ID; central jobs use "central".
        $marker = $actual ?? 'central';
        if (Cache::get($this->run) !== $marker || Storage::disk('local')->get($this->run.'/seed.txt') !== $marker) {
            throw new RuntimeException('Wrong cache or filesystem context.');
        }
        if (app('session')->driver()->get('step11_user') !== null || Auth::guard()->hasUser()) {
            throw new RuntimeException('Previous job leaked session or authentication state.');
        }
        app('session')->driver()->put('step11_user', $marker);
        Auth::guard()->setUser(User::factory()->make(['id' => 987654]));

        if ($this->failure === 'always') {
            throw new RuntimeException('Intentional terminal Step 11 failure.');
        }

        DB::table($this->run)->updateOrInsert(['id' => $this->record], [
            'marker' => $marker,
            'database_name' => DB::selectOne('SELECT current_database() AS name')->name,
            'attempts' => $this->attempts(),
            'worker' => $workerIdentity,
        ]);
        if ($this->failure === 'once' && $this->attempts() === 1) {
            throw new RuntimeException('Intentional retry after an idempotent write.');
        }
    }
}
```

Replace `tests/Support/QueueProbeJob.php` with the complete contents below.

```php
<?php

namespace Tests\Support;

use IslamDev\Core\Tests\Helpers\QueueProbeJob as CoreQueueProbeJob;

/**
 * Retain the serialized name used by existing test jobs and infrastructure restart checks.
 */
final class QueueProbeJob extends CoreQueueProbeJob
{
}
```

Create `plugins/islamdev/core/tests/Helpers/QueueProbe.php` with the complete contents below.

```php
<?php

namespace IslamDev\Core\Tests\Helpers;

use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Bus;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Redis;
use Illuminate\Support\Facades\Storage;
use IslamDev\Core\Tenancy\Models\Tenant;
use PHPUnit\Framework\Assert;
use Symfony\Component\Process\Process;
use Tests\Support\QueueProbeJob;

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
            'plugins/islamdev/core/tests/Helpers/queue-worker.php',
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

Create `plugins/islamdev/core/tests/Helpers/queue-worker.php` with the complete contents below.

```php
<?php

use Illuminate\Contracts\Console\Kernel;
use Illuminate\Queue\Events\JobAttempted;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Redis;
use Illuminate\Support\Facades\Storage;
use Stancl\Tenancy\CacheManager;
use Stancl\Tenancy\Resolvers\DomainTenantResolver;
use Symfony\Component\Console\Input\ArrayInput;

require dirname(__DIR__).'/bootstrap.php';
$app = require dirname(__DIR__, 5).'/bootstrap/app.php';
$kernel = $app->make(Kernel::class);
$kernel->bootstrap();
// Read the arguments passed when this PHP script was launched.
//
// $argv is PHP's array of command-line arguments.
// Its first element is the script's filename.
//
// Example:
// php plugins/islamdev/core/tests/Helpers/queue-worker.php tenant probe_queue step11_a1b2c3d4e5f6 6 3
//
// The variables would contain:
// $script     = plugins/islamdev/core/tests/Helpers/queue-worker.php
// $connection = tenant
// $queue      = probe_queue
// $run        = step11_a1b2c3d4e5f6
// $attempts   = 6
// $tries      = 3
//
// $attempts is the total number of job attempts this worker should process.
// $tries is the maximum number of attempts allowed for each individual job.
[$script, $connection, $queue, $run, $attempts, $tries] = $argv;
if (! in_array($connection, ['central', 'tenant'], true) || ! preg_match('/\Astep11_[a-f0-9]{12}\z/', $run)) {
    throw new RuntimeException('Invalid test worker arguments.');
}
$storage = storage_path();
$root = Storage::disk('local')->path('');
$prefix = Redis::connection('sessions')->client()->getOption(\Redis::OPT_PREFIX);
$queuePrefix = Redis::connection('queue')->client()->getOption(\Redis::OPT_PREFIX);
Event::listen(JobAttempted::class, function (JobAttempted $event) use ($run, $storage, $root, $prefix, $queuePrefix): void {
    $restored = ! tenancy()->initialized
        && tenancy()->tenant === null
        && DB::getDefaultConnection() === 'central'
        && DomainTenantResolver::$currentDomain === null
        && tenancy()->getBootstrappersUsing === null
        && ! (app('cache') instanceof CacheManager)
        && storage_path() === $storage
        && Storage::disk('local')->path('') === $root
        && Redis::connection('sessions')->client()->getOption(\Redis::OPT_PREFIX) === $prefix
        && Redis::connection('queue')->client()->getOption(\Redis::OPT_PREFIX) === $queuePrefix
        && ! Auth::guard()->hasUser()
        && app('session')->driver()->get('step11_user') === null;
    file_put_contents('/work/'.$run.'.jsonl', json_encode([
        'restored' => $restored,
        'pid' => getmypid(),
        'uuid' => $event->job->uuid(),
        'attempt' => $event->job->attempts(),
        'exception' => $event->exception === null ? null : $event->exception::class,
    ], JSON_THROW_ON_ERROR)."\n", FILE_APPEND | LOCK_EX);
});
$input = new ArrayInput([
    'command' => 'queue:work',
    'connection' => $connection,
    '--queue' => $queue,
    '--max-jobs' => (int) $attempts,
    '--max-time' => 30,
    '--sleep' => 1,
    '--tries' => (int) $tries,
    '--backoff' => 3,
    '--timeout' => 60,
    '--no-interaction' => true,
]);
$status = $kernel->handle($input);
$kernel->terminate($input, $status);
exit($status);
```

Replace `tests/Support/queue-worker.php` with the complete contents below.

```php
<?php

require dirname(__DIR__, 2).'/plugins/islamdev/core/tests/Helpers/queue-worker.php';
```

## 5. Move remaining infrastructure application tests and update consumers

Move the provisioning and queue suites, plus the two database/Redis configuration and platform integration tests. Keep test assertions, fixture safety, concurrency waits, worker startup gates, and cleanup behavior. Environment-level Unit tests and the real Nginx boundary tests stay with the root environment tooling.

Create `plugins/islamdev/core/tests/Feature/Tenancy/Provisioning/CreateLocalTenantTest.php` with the complete contents below.

```php
<?php

use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Stancl\Tenancy\Database\Models\Domain;
use IslamDev\Core\Tests\Helpers\ProvisioningProbe as Probe;

it('creates a registered restricted tenant and applies only tenant migrations', function () {
    $path = Probe::migration();
    $label = Probe::label();
    try {
        $tenant = $this->tenantFixtures->create($label);
        $pdo = Probe::connect($tenant);
        expect(Domain::query()->where('domain', $label)->value('tenant_id'))->toBe($tenant->id);
        expect($tenant->id)->toBeUuid();
        expect($pdo->query('SELECT current_database()')->fetchColumn())->toBe($tenant->tenancy_db_name);
        expect($pdo->query('SELECT current_user')->fetchColumn())->toBe($tenant->tenancy_db_username);
        expect((float) $pdo->query("SELECT '[1,2,3]'::vector <-> '[1,2,4]'::vector")->fetchColumn())->toBe(1.0);
        expect($pdo->query('SELECT value FROM step8_probe WHERE id = 1')->fetchColumn())->toBe('preserve-me');
        $query = $pdo->prepare('SELECT count(*) FROM migrations WHERE migration = ?');
        $query->execute([pathinfo($path, PATHINFO_FILENAME)]);
        expect((int) $query->fetchColumn())->toBe(1);
        foreach (['users', 'sessions', 'cache', 'jobs', 'tenants', 'domains', 'roles', 'permissions'] as $table) {
            $query = $pdo->prepare('SELECT to_regclass(?)');
            $query->execute(['public.' . $table]);
            expect($query->fetchColumn())->toBeNull();
        }
        expect(DB::connection('central')->selectOne("SELECT to_regclass('public.step8_probe') AS name")->name)->toBeNull();
        $flags = $pdo->query('SELECT CASE WHEN rolcanlogin AND NOT (rolsuper OR rolcreatedb OR rolcreaterole OR rolreplication OR rolbypassrls) THEN 1 ELSE 0 END FROM pg_roles WHERE rolname = current_user')->fetchColumn();
        expect((int) $flags)->toBe(1);
        $row = DB::connection('central')->table('tenants')->where('id', $tenant->id)->first();
        expect($row->tenancy_db_password)->toBe($tenant->tenancy_db_password);
        $visible = $tenant->fresh()->toArray();
        foreach (['tenancy_db_name', 'tenancy_db_username', 'tenancy_db_password', 'data'] as $hidden) {
            expect(array_key_exists($hidden, $visible))->toBeFalse();
        }
        expect($tenant->toJson())->not->toContain($tenant->tenancy_db_password);
        $before = Probe::snapshot();
        expect(Probe::attempt($label))->toBe(0);
        expect(Probe::snapshot())->toBe($before);
        expect($pdo->query('SELECT value FROM step8_probe WHERE id = 1')->fetchColumn())->toBe('preserve-me');
        Probe::assertCentralAndUnlocked($label);
    } finally {
        unlink($path);
    }
});

it('accepts valid label boundaries', function (string $label) {
    $tenant = $this->tenantFixtures->create($label);
    expect(Domain::query()->where('domain', $label)->value('tenant_id'))->toBe($tenant->id);
    Probe::assertCentralAndUnlocked($label);
})->with(['one letter' => 'a', 'one digit' => '7', 'internal hyphen' => 'a-7', 'maximum length' => str_repeat('a', 63)]);


it('rejects invalid or reserved labels without allocating resources', function (string $label) {
    $before = Probe::snapshot();
    expect(Probe::attempt($label))->toBe(1);
    expect(Artisan::output())->toContain('non-reserved subdomain label');
    expect(Probe::snapshot())->toBe($before);
})->with(['', 'Acme', '-acme', 'acme-', 'a.b', 'a_b', 'a b', 'é', str_repeat('a', 64), 'www', 'admin', 'api', 'mail', 'assets', 'vite']);

it('allows tenant creation in each supported environment', function (string $environment) {
    $original = app('env');
    try {
        app()->instance('env', $environment);
        $tenant = $this->tenantFixtures->create();
        expect(Probe::connect($tenant)->query('SELECT current_database()')->fetchColumn())->toBe($tenant->tenancy_db_name);
    } finally {
        app()->instance('env', $original);
    }
})->with(['local', 'testing']);

it('rejects production without changing resources', function () {
    $before = Probe::snapshot();
    $environment = app('env');
    try {
        app()->instance('env', 'production');
        expect(Probe::attempt(Probe::label()))->toBe(1);
        expect(Artisan::output())->toContain('only in local/testing');
    } finally {
        app()->instance('env', $environment);
    }
    expect(Probe::snapshot())->toBe($before);
});

it('rejects creation from an initialized tenant context without switching it', function () {
    $tenant = $this->tenantFixtures->create();
    $before = Probe::snapshot();
    try {
        tenancy()->initialize($tenant);
        expect(Probe::attempt(Probe::label()))->toBe(1);
        expect(Artisan::output())->toContain('central context');
        expect(tenancy()->tenant->id)->toBe($tenant->id);
    } finally {
        tenancy()->end();
    }
    expect(Probe::snapshot())->toBe($before);
});


it('rejects a noncentral default connection even without initialized tenancy', function () {
    $before = Probe::snapshot();
    try {
        DB::setDefaultConnection('pgsql');
        expect(Probe::attempt(Probe::label()))->toBe(1);
        expect(Artisan::output())->toContain('central context');
    } finally {
        DB::setDefaultConnection('central');
    }
    expect(Probe::snapshot())->toBe($before);
});

it('rejects invalid provisioning configuration before creating resources', function (string $key, mixed $value) {
    $before = Probe::snapshot();
    $original = config($key);
    $label = Probe::label();
    try {
        config([$key => $value]);
        expect(Probe::attempt($label))->toBe(1);
        expect(Artisan::output())->toContain('failed during configuration');
    } finally {
        config([$key => $original]);
    }
    expect(Probe::snapshot())->toBe($before);
    Probe::assertCentralAndUnlocked($label);
})->with([
    'missing administrator password' => ['database.connections.provisioning.password', ''],
    'DB URL override' => ['database.connections.central.url', 'pgsql://unused.invalid/unused'],
]);

it('denies cross-tenant and platform connections using tenant credentials', function () {
    $a = $this->tenantFixtures->create();
    $b = $this->tenantFixtures->create();
    foreach ([[$a, $b->tenancy_db_name], [$b, $a->tenancy_db_name], [$a, config('database.connections.central.database')]] as [$tenant, $database]) {
        $message = '';
        try {
            Probe::connect($tenant, $database);
        } catch (PDOException $exception) {
            $message = $exception->getMessage();
        }
        expect($message)->toContain('permission denied for database');
    }
});
it('denies database and role creation using the tenant login', function (string $kind) {
    $tenant = $this->tenantFixtures->create();
    $pdo = Probe::connect($tenant);
    $name = 'step8_denied_' . bin2hex(random_bytes(6));
    $state = null;
    try {
        $pdo->exec('CREATE ' . $kind . ' "' . $name . '"');
    } catch (PDOException $exception) {
        $state = $exception->getCode();
    } finally {
        DB::connection('provisioning')->unprepared('DROP ' . $kind . ' IF EXISTS "' . $name . '"');
    }
    expect($state)->toBe('42501');
})->with(['DATABASE', 'ROLE']);
```

Create `plugins/islamdev/core/tests/Feature/Tenancy/Provisioning/ProvisioningFailureTest.php` with the complete contents below.

```php
<?php

use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Stancl\Tenancy\Events\CreatingDomain;
use IslamDev\Core\Tests\Helpers\ProvisioningProbe as Probe;

it('refuses inconsistent credentials without rebuilding an existing tenant', function (string $column, string $badValue) {
    $label = Probe::label();
    $tenant = $this->tenantFixtures->create($label);
    $original = $tenant->getAttribute($column);
    $pdo = Probe::connect($tenant);
    $pdo->exec("CREATE TABLE step8_existing (value text); INSERT INTO step8_existing VALUES ('keep')");
    try {
        DB::connection('central')->table('tenants')->where('id', $tenant->id)->update([$column => $badValue]);
        $before = Probe::snapshot();
        expect(Probe::attempt($label))->toBe(1);
        expect(Artisan::output())->toContain('existing tenant health check');
        expect(Probe::snapshot())->toBe($before);
        expect($pdo->query('SELECT value FROM step8_existing')->fetchColumn())->toBe('keep');
        Probe::assertCentralAndUnlocked($label);
    } finally {
        DB::connection('central')->table('tenants')->where('id', $tenant->id)->update([$column => $original]);
    }
    expect(Probe::attempt($label))->toBe(0);
})->with([
    'missing password' => ['tenancy_db_password', ''],
    'incorrect password' => ['tenancy_db_password', 'incorrect-password'],
    'database mismatch' => ['tenancy_db_name', 'wrong_database'],
    'username mismatch' => ['tenancy_db_username', 'wrong_role'],
]);

it('refuses unsafe role privileges without silently repairing them', function (string $flag, string $column) {
    $label = Probe::label();
    $tenant = $this->tenantFixtures->create($label);
    $role = $tenant->tenancy_db_username;
    $admin = DB::connection('provisioning');
    $admin->unprepared('ALTER ROLE "' . $role . '" ' . $flag);
    try {
        $before = Probe::snapshot();
        expect(Probe::attempt($label))->toBe(1);
        expect(Probe::snapshot())->toBe($before);
        expect((int) $admin->selectOne('SELECT CASE WHEN ' . $column . ' THEN 1 ELSE 0 END AS flag FROM pg_roles WHERE rolname = ?', [$role])->flag)->toBe(1);
        Probe::assertCentralAndUnlocked($label);
    } finally {
        $admin->unprepared('ALTER ROLE "' . $role . '" NO' . $flag);
    }
    expect(Probe::attempt($label))->toBe(0);
})->with([
    'superuser' => ['SUPERUSER', 'rolsuper'],
    'create database' => ['CREATEDB', 'rolcreatedb'],
    'create role' => ['CREATEROLE', 'rolcreaterole'],
    'replication' => ['REPLICATION', 'rolreplication'],
    'bypass RLS' => ['BYPASSRLS', 'rolbypassrls'],
]);

it('refuses public database access without changing existing grants', function () {
    $label = Probe::label();
    $tenant = $this->tenantFixtures->create($label);
    $database = $tenant->tenancy_db_name;
    $admin = DB::connection('provisioning');
    $admin->unprepared('GRANT CONNECT ON DATABASE "' . $database . '" TO PUBLIC');
    try {
        $before = Probe::snapshot();
        expect(Probe::attempt($label))->toBe(1);
        expect(Probe::snapshot())->toBe($before);
        $grant = $admin->selectOne("SELECT count(*) AS total FROM pg_database d, LATERAL aclexplode(d.datacl) a WHERE d.datname = ? AND a.grantee = 0 AND a.privilege_type = 'CONNECT'", [$database]);
        expect((int) $grant->total)->toBe(1);
        Probe::assertCentralAndUnlocked($label);
    } finally {
        $admin->unprepared('REVOKE ALL ON DATABASE "' . $database . '" FROM PUBLIC');
    }
    expect(Probe::attempt($label))->toBe(0);
});

it('refuses inherited role membership without deleting it', function () {
    $label = Probe::label();
    $tenant = $this->tenantFixtures->create($label);
    $other = $this->tenantFixtures->create();
    $role = $tenant->tenancy_db_username;
    $parent = $other->tenancy_db_username;
    $admin = DB::connection('provisioning');
    $admin->unprepared('GRANT "' . $parent . '" TO "' . $role . '"');
    try {
        $before = Probe::snapshot();
        expect(Probe::attempt($label))->toBe(1);
        expect(Probe::snapshot())->toBe($before);
        $members = $admin->selectOne('SELECT count(*) AS total FROM pg_auth_members WHERE member = (SELECT oid FROM pg_roles WHERE rolname = ?) AND roleid = (SELECT oid FROM pg_roles WHERE rolname = ?)', [$role, $parent]);
        expect((int) $members->total)->toBe(1);
        Probe::assertCentralAndUnlocked($label);
    } finally {
        $admin->unprepared('REVOKE "' . $parent . '" FROM "' . $role . '"');
    }
    expect(Probe::attempt($label))->toBe(0);
});

it('refuses incorrect database ownership without rebuilding the database', function () {
    $label = Probe::label();
    $tenant = $this->tenantFixtures->create($label);
    $admin = DB::connection('provisioning');
    $admin->unprepared('ALTER DATABASE "' . $tenant->tenancy_db_name . '" OWNER TO postgres');
    try {
        $before = Probe::snapshot();
        expect(Probe::attempt($label))->toBe(1);
        expect(Probe::snapshot())->toBe($before);
        $owner = $admin->selectOne('SELECT pg_get_userbyid(datdba) AS name FROM pg_database WHERE datname = ?', [$tenant->tenancy_db_name]);
        expect($owner->name)->toBe('postgres');
        Probe::assertCentralAndUnlocked($label);
    } finally {
        $admin->unprepared('ALTER DATABASE "' . $tenant->tenancy_db_name . '" OWNER TO "' . $tenant->tenancy_db_username . '"');
    }
    expect(Probe::attempt($label))->toBe(0);
});

it('refuses an existing tenant without vector rather than repairing it', function () {
    $label = Probe::label();
    $tenant = $this->tenantFixtures->create($label);
    $c = config('database.connections.provisioning');
    $admin = new PDO("pgsql:host={$c['host']};port={$c['port']};dbname={$tenant->tenancy_db_name};sslmode={$c['sslmode']}", $c['username'], $c['password'], [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]);
    $admin->exec('DROP EXTENSION vector');
    try {
        $before = Probe::snapshot();
        expect(Probe::attempt($label))->toBe(1);
        expect(Probe::snapshot())->toBe($before);
        expect((int) $admin->query("SELECT count(*) FROM pg_extension WHERE extname = 'vector'")->fetchColumn())->toBe(0);
        Probe::assertCentralAndUnlocked($label);
    } finally {
        $admin->exec('CREATE EXTENSION vector');
        $admin = null;
    }
    expect(Probe::attempt($label))->toBe(0);
});

it('refuses a missing existing database without recreating it', function () {
    $label = Probe::label();
    $tenant = $this->tenantFixtures->create($label);
    DB::connection('provisioning')->unprepared('DROP DATABASE "' . $tenant->tenancy_db_name . '"');
    $before = Probe::snapshot();
    expect(Probe::attempt($label))->toBe(1);
    expect(Probe::snapshot())->toBe($before);
    Probe::assertCentralAndUnlocked($label);
});

it('refuses pending migrations on an existing tenant without applying them', function () {
    $label = Probe::label();
    $tenant = $this->tenantFixtures->create($label);
    $path = Probe::migration();
    try {
        $before = Probe::snapshot();
        expect(Probe::attempt($label))->toBe(1);
        expect(Artisan::output())->toContain('existing tenant health check');
        expect(Probe::snapshot())->toBe($before);
        expect(Probe::connect($tenant)->query("SELECT to_regclass('public.step8_probe')")->fetchColumn())->toBeNull();
        Probe::assertCentralAndUnlocked($label);
    } finally {
        unlink($path);
    }
    expect(Probe::attempt($label))->toBe(0);
});

it('preserves a preexisting conflicting resource and removes only its new resources', function (string $kind) {
    $candidate = Probe::reserve($this->tenantFixtures);
    $name = $kind === 'ROLE' ? $candidate->tenancy_db_username : $candidate->tenancy_db_name;
    DB::connection('provisioning')->unprepared('CREATE ' . $kind . ' "' . $name . '"');
    $before = Probe::snapshot();
    $label = Probe::label();
    expect(Probe::attempt($label, $candidate))->toBe(1);
    expect(Artisan::output())->toContain($kind === 'ROLE' ? 'role creation' : 'database creation');
    expect(Probe::snapshot())->toBe($before);
    Probe::assertCentralAndUnlocked($label);
})->with(['ROLE', 'DATABASE']);

it('cleans new resources if vector setup fails after its SQL executes', function () {
    $candidate = Probe::reserve($this->tenantFixtures);
    $before = Probe::snapshot();
    $label = Probe::label();
    $entered = false;
    $fail = true;
    DB::listen(function (\Illuminate\Database\Events\QueryExecuted $event) use (&$entered, &$fail): void {
        if ($fail && $event->connectionName === 'provisioning_tenant' && str_contains($event->sql, 'CREATE EXTENSION')) {
            $entered = true;
            throw new RuntimeException('Intentional vector setup failure');
        }
    });
    try {
        expect(Probe::attempt($label, $candidate))->toBe(1);
        expect($entered)->toBeTrue();
        expect(Artisan::output())->toContain('vector setup');
        expect(Probe::snapshot())->toBe($before);
        Probe::assertCentralAndUnlocked($label);
    } finally {
        $fail = false;
    }
    $this->tenantFixtures->create($label);
});

it('rolls back resources after a real tenant migration throws', function () {
    $survivor = $this->tenantFixtures->create();
    $pdo = Probe::connect($survivor);
    $pdo->exec("CREATE TABLE step8_survivor (value text); INSERT INTO step8_survivor VALUES ('keep')");
    $candidate = Probe::reserve($this->tenantFixtures);
    $before = Probe::snapshot();
    $label = Probe::label();
    $path = Probe::migration();
    try {
        config(['step8.fail_migration' => true, 'step8.migration_entered' => false]);
        expect(Probe::attempt($label, $candidate))->toBe(1);
        expect(config('step8.migration_entered'))->toBeTrue();
        expect(Artisan::output())->toContain('tenant migrations');
        expect(Probe::snapshot())->toBe($before);
        expect($pdo->query('SELECT value FROM step8_survivor')->fetchColumn())->toBe('keep');
        Probe::assertCentralAndUnlocked($label);
    } finally {
        config(['step8.fail_migration' => false]);
        unlink($path);
    }
    $this->tenantFixtures->create($label);
    Probe::assertCentralAndUnlocked($label);
});

it('rolls back the tenant registry and database when domain registration fails', function () {
    $candidate = Probe::reserve($this->tenantFixtures);
    $before = Probe::snapshot();
    $label = Probe::label();
    $entered = false;
    $fail = true;
    Event::listen(CreatingDomain::class, function () use (&$entered, &$fail): void {
        if ($fail) {
            $entered = true;
            throw new RuntimeException('Intentional domain registration failure');
        }
    });
    try {
        expect(Probe::attempt($label, $candidate))->toBe(1);
        expect($entered)->toBeTrue();
        expect(Artisan::output())->toContain('registry write');
        expect(Probe::snapshot())->toBe($before);
        Probe::assertCentralAndUnlocked($label);
    } finally {
        $fail = false;
    }
    $this->tenantFixtures->create($label);
});
```

Create `plugins/islamdev/core/tests/Feature/Tenancy/Provisioning/ConcurrentProvisioningTest.php` with the complete contents below.

```php
<?php

use Illuminate\Support\Facades\DB;
use Stancl\Tenancy\Database\Models\Domain;
use Symfony\Component\Process\Process;
use IslamDev\Core\Tests\Helpers\ProvisioningProbe as Probe;

it('serializes competing commands into one tenant without orphan resources', function () {
    $label = Probe::label();
    $before = Probe::snapshot();
    $lock = Probe::connect();
    $lock->prepare('SELECT pg_advisory_lock(73401, hashtext(?))')->execute([$label]);
    $children = [];
    $released = false;
    try {
        foreach ([1, 2] as $number) {
            $child = new Process([PHP_BINARY, 'artisan', 'tenants:create-local', $label, '--no-interaction'], base_path());
            $child->setTimeout(45);
            $child->start();
            $children[] = $child;
        }
        $deadline = microtime(true) + 20;
        $waiting = 0;
        do {
            $waiting = (int) DB::connection('provisioning')->selectOne(
                "SELECT count(*) AS total FROM pg_locks WHERE locktype = 'advisory' AND classid = 73401::oid AND objid = (hashtext(?)::bigint & 4294967295)::oid AND objsubid = 2 AND database = (SELECT oid FROM pg_database WHERE datname = 'crownfalcon_test') AND NOT granted",
                [$label],
            )->total;
            if ($waiting === 2) {
                break;
            }
            foreach ($children as $child) {
                expect($child->isRunning())->toBeTrue($child->getOutput() . $child->getErrorOutput());
            }
            usleep(50000);
        } while (microtime(true) < $deadline);
        expect($waiting)->toBe(2);
        $lock->prepare('SELECT pg_advisory_unlock(73401, hashtext(?))')->execute([$label]);
        $released = true;
        foreach ($children as $child) {
            expect($child->wait())->toBe(0, $child->getOutput() . $child->getErrorOutput());
        }
        $domains = Domain::query()->where('domain', $label)->get();
        expect($domains)->toHaveCount(1);
        $tenant = $domains->first()->tenant;
        $this->tenantFixtures->remember($tenant);
        $after = Probe::snapshot();
        expect(array_values(array_diff($after['databases'], $before['databases'])))->toBe([$tenant->tenancy_db_name]);
        expect(array_values(array_diff($after['roles'], $before['roles'])))->toBe([$tenant->tenancy_db_username]);
        $this->tenantFixtures->cleanup();
        expect(Probe::snapshot())->toBe($before);
        Probe::assertCentralAndUnlocked($label);
    } finally {
        if (! $released) {
            $lock->prepare('SELECT pg_advisory_unlock(73401, hashtext(?))')->execute([$label]);
        }
        foreach ($children as $child) {
            if ($child->isRunning()) {
                $child->stop(2);
            }
        }
        $tenant = Domain::query()->where('domain', $label)->first()?->tenant;
        if ($tenant !== null) {
            $this->tenantFixtures->remember($tenant);
        }
    }
});
```

Create `plugins/islamdev/core/tests/Feature/Tenancy/Queues/QueueIsolationTest.php` with the complete contents below.

```php
<?php

use Illuminate\Support\Facades\Bus;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Queue;
use IslamDev\Core\Tests\Helpers\QueueProbe;
use IslamDev\Core\Tests\Helpers\QueueProbeJob;

it('runs A then B in one worker and keeps central jobs dispatched from A central', function () {
    $a = $this->tenantFixtures->create();
    $b = $this->tenantFixtures->create();
    $probe = new QueueProbe([$a, $b]);
    try {
        $probe->dispatch($a, 'tenant', 1);
        $probe->dispatch($b, 'tenant', 2);
        $probe->dispatch($a, 'central', 3);
        expect(array_column($probe->payloads('tenant'), 'tenant_id'))->toBe([$a->id, $b->id]);
        expect($probe->payloads('central')[0])->not->toHaveKey('tenant_id');

        $probe->work('tenant', 2);
        expect($probe->rows())->toBe([]);
        expect(Queue::connection('central')->size($probe->queues['central']))->toBe(1);
        $probe->work('central', 1);
        foreach ([[$a, 1, $a->id, $a->tenancy_db_name], [$b, 2, $b->id, $b->tenancy_db_name], [null, 3, 'central', 'crownfalcon_test']] as [$tenant, $id, $marker, $database]) {
            $rows = $probe->rows($tenant);
            expect($rows)->toHaveCount(1);
            expect((int) $rows[0]['id'])->toBe($id);
            expect($rows[0]['marker'])->toBe($marker);
            expect($rows[0]['database_name'])->toBe($database);
        }
        expect($probe->failed())->toHaveCount(0);
    } finally {
        $probe->cleanup();
    }
});

it('publishes jobs only after commit and discards rolled-back jobs', function (string $connection) {
    $tenant = $connection === 'tenant' ? $this->tenantFixtures->create() : null;
    $probe = new QueueProbe($tenant === null ? [] : [$tenant]);
    try {
        $probe->within($tenant, function () use ($probe, $tenant, $connection): void {
            $database = DB::connection();
            foreach ([false, true] as $commit) {
                $database->beginTransaction();
                try {
                    Bus::dispatch((new QueueProbeJob($probe->run, 1, $tenant?->id))
                        ->onConnection($connection)->onQueue($probe->queues[$connection]));
                    expect(Queue::connection($connection)->size($probe->queues[$connection]))->toBe(0);
                    if ($commit) {
                        $database->commit();
                    } else {
                        $database->rollBack();
                        expect(Queue::connection($connection)->size($probe->queues[$connection]))->toBe(0);
                    }
                } finally {
                    if ($database->transactionLevel() > 0) {
                        $database->rollBack();
                    }
                }
            }
        });
        expect(Queue::connection($connection)->size($probe->queues[$connection]))->toBe(1);
        $probe->work($connection, 1);
        expect($probe->rows($tenant))->toHaveCount(1);
        expect($probe->failed())->toHaveCount(0);
    } finally {
        $probe->cleanup();
    }
})->with(['central', 'tenant']);

it('refuses tenant dispatch without tenancy and keeps the queue empty', function () {
    $probe = new QueueProbe([]);
    try {
        expect(fn () => $probe->dispatch(null, 'tenant', 1))->toThrow(LogicException::class);
        expect(Queue::connection('tenant')->size($probe->queues['tenant']))->toBe(0);
        expect($probe->rows())->toBe([]);
    } finally {
        $probe->cleanup();
    }
});
```

Create `plugins/islamdev/core/tests/Feature/Tenancy/Queues/QueueFailureTest.php` with the complete contents below.

```php
<?php

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Str;
use IslamDev\Core\Tests\Helpers\QueueProbe;

it('retries an idempotent write and records terminal failure centrally without poisoning later jobs', function () {
    $a = $this->tenantFixtures->create();
    $b = $this->tenantFixtures->create();
    $probe = new QueueProbe([$a, $b]);
    try {
        $probe->dispatch($a, 'tenant', 1, 'once');
        $probe->dispatch($a, 'tenant', 2, 'always');
        $probe->dispatch($b, 'tenant', 3);
        $journal = $probe->work('tenant', 6);
        expect(array_filter($journal, fn (array $row): bool => $row['exception'] !== null))->toHaveCount(4);
        $rows = $probe->rows($a);
        expect($rows)->toHaveCount(1);
        expect((int) $rows[0]['id'])->toBe(1);
        expect((int) $rows[0]['attempts'])->toBe(2);
        expect($probe->rows($b))->toHaveCount(1);
        expect($probe->rows())->toBe([]);
        $failed = $probe->failed();
        expect($failed)->toHaveCount(1);
        expect($failed[0]->connection)->toBe('tenant');
        expect(json_decode($failed[0]->payload, true)['tenant_id'])->toBe($a->id);
        expect($failed[0]->exception)->toContain('Intentional terminal Step 11 failure');
        expect(Queue::connection('tenant')->size($probe->queues['tenant']))->toBe(0);
    } finally {
        $probe->cleanup();
    }
});

it('fails missing or unresolvable tenant payloads before writes and processes the next healthy job', function (string $kind) {
    $tenant = $this->tenantFixtures->create();
    $probe = new QueueProbe([$tenant]);
    try {
        $probe->dispatch($tenant, 'tenant', 1);
        $payload = $probe->payloads('tenant')[0];
        Queue::connection('tenant')->clear($probe->queues['tenant']);
        if ($kind === 'missing') {
            unset($payload['tenant_id']);
        } else {
            $payload['tenant_id'] = (string) Str::uuid();
        }
        Queue::connection('tenant')->pushRaw(json_encode($payload, JSON_THROW_ON_ERROR), $probe->queues['tenant']);
        $probe->dispatch($tenant, 'tenant', 2);

        $journal = $probe->work('tenant', 2, tries: 1);
        expect($journal[0]['exception'])->not->toBeNull();
        expect($journal[1]['exception'])->toBeNull();
        expect($probe->rows())->toBe([]);
        $rows = $probe->rows($tenant);
        expect($rows)->toHaveCount(1);
        expect((int) $rows[0]['id'])->toBe(2);
        expect($probe->failed())->toHaveCount(1);
    } finally {
        $probe->cleanup();
    }
})->with(['missing', 'unresolvable']);

it('does not fall back to central data on broken tenant credentials', function () {
    $broken = $this->tenantFixtures->create();
    $healthy = $this->tenantFixtures->create();
    $probe = new QueueProbe([$broken, $healthy]);
    $password = $broken->tenancy_db_password;
    try {
        $probe->dispatch($broken, 'tenant', 1);
        $probe->dispatch($healthy, 'tenant', 2);
        DB::connection('central')->table('tenants')->where('id', $broken->id)
            ->update(['tenancy_db_password' => 'step11-wrong-password']);
        $journal = $probe->work('tenant', 2, tries: 1);
        expect($journal[0]['exception'])->not->toBeNull();
        expect($journal[1]['exception'])->toBeNull();
        expect($probe->rows())->toBe([]);
        expect($probe->rows($broken))->toBe([]);
        expect($probe->rows($healthy))->toHaveCount(1);
        expect($probe->failed())->toHaveCount(1);
    } finally {
        DB::connection('central')->table('tenants')->where('id', $broken->id)->update(['tenancy_db_password' => $password]);
        $probe->cleanup();
    }
});
```

Create `plugins/islamdev/core/tests/Feature/Tenancy/Queues/WorkerLifecycleTest.php` with the complete contents below.

```php
<?php

use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Queue;
use IslamDev\Core\Tests\Helpers\QueueProbe;

it('processes pending platform and tenant jobs after Compose workers restart', function () {
    $enabled = '/work/step11-workers-enabled';
    $paused = static fn (): bool => is_file('/work/worker-central-paused')
        && is_file('/work/worker-tenant-paused');
    QueueProbe::waitUntil($paused, 'Compose workers did not reach their test startup gate.');
    $tenant = $this->tenantFixtures->create();
    $probe = new QueueProbe([$tenant], defaultQueues: true);
    try {
        foreach (['central', 'tenant'] as $connection) {
            expect(config('queue.connections.'.$connection.'.retry_after'))->toBeGreaterThan(60);
            $probe->dispatch($tenant, $connection, 1);
            expect(Queue::connection($connection)->size($probe->queues[$connection]))->toBe(1);
        }
        touch($enabled);
        QueueProbe::waitUntil(fn (): bool => count($probe->rows()) === 1 && count($probe->rows($tenant)) === 1, 'Compose workers did not process initial jobs.');
        $centralWorker = $probe->rows()[0]['worker'];
        $tenantWorker = $probe->rows($tenant)[0]['worker'];
        unlink($enabled);
        expect(Artisan::call('queue:restart'))->toBe(0);
        QueueProbe::waitUntil($paused, 'Compose did not restart both workers after queue:restart.');
        $probe->dispatch($tenant, 'central', 2);
        $probe->dispatch($tenant, 'tenant', 2);
        foreach (['central', 'tenant'] as $connection) {
            expect(Queue::connection($connection)->size($probe->queues[$connection]))->toBe(1);
        }
        touch($enabled);
        QueueProbe::waitUntil(fn (): bool => count($probe->rows()) === 2 && count($probe->rows($tenant)) === 2, 'Restarted workers did not process pending jobs.');
        expect($probe->rows()[1]['worker'])->not->toBe($centralWorker);
        expect($probe->rows($tenant)[1]['worker'])->not->toBe($tenantWorker);
        foreach (['central', 'tenant'] as $connection) {
            QueueProbe::waitUntil(fn (): bool => Queue::connection($connection)->size($probe->queues[$connection]) === 0, 'Worker did not acknowledge its jobs.');
        }
        expect($probe->failed())->toHaveCount(0);
    } finally {
        if (is_file($enabled)) {
            unlink($enabled);
        }
        // A distinct token also makes immediate repeated restarts reliable.
        Cache::forever('illuminate:queue:restart', 'test-stop-'.bin2hex(random_bytes(12)));
        QueueProbe::waitUntil($paused, 'Workers did not stop before fixture cleanup.');
        $probe->cleanup();
    }
});
```

Create `plugins/islamdev/core/tests/Feature/Tenancy/Platform/ConfigurationContractTest.php` with the complete contents below.

```php
<?php

it('uses the required infrastructure backends from the inherited configuration', function () {
    expect(config('cache.default'))->toBe('redis');
    expect(config('cache.stores.redis.connection'))->toBe('cache');
    expect(config('cache.stores.redis.lock_connection'))->toBe('cache');
    expect(config('session.driver'))->toBe('redis');
    expect(config('session.connection'))->toBe('sessions');
    expect(config('session.store'))->toBe('sessions');
    expect(config('session.domain'))->toBeNull();
    expect(config('queue.default'))->toBe('central');
    expect(config('queue.connections.central.driver'))->toBe('redis');
    expect(config('queue.connections.central.central'))->toBeTrue();
    expect(config('queue.connections.tenant.driver'))->toBe('redis');
    expect(config('queue.connections.central.connection'))->toBe('queue');
    expect(config('queue.connections.tenant.connection'))->toBe('queue');
    expect(config('tenancy.redis.prefixed_connections'))->not->toContain('queue');
    expect(config('database.redis.options.persistent'))->toBeFalse();
});
```

Create `plugins/islamdev/core/tests/Feature/Tenancy/Platform/PlatformInfrastructureTest.php` with the complete contents below.

```php
<?php

use App\Models\User;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Redis;
use Illuminate\Support\Facades\Schema;

it('connects to the platform database as its restricted application role', function () {
    $identity = DB::selectOne('SELECT current_database() AS database, current_user AS username');
    expect($identity->database)->toBe('crownfalcon_test')
        ->and($identity->username)->toBe('crownfalcon_test_app');
});

it('applies platform migrations and preserves records when migrations run again', function () {
    foreach (['users', 'sessions', 'cache', 'jobs', 'failed_jobs', 'job_batches', 'tenants', 'domains', 'roles', 'permissions'] as $table) {
        expect(Schema::hasTable($table))->toBeTrue();
    }
    $user = User::factory()->create();
    try {
        expect(Artisan::call('migrate', ['--database' => 'central', '--no-interaction' => true]))->toBe(0);
        expect(User::find($user->id)?->email)->toBe($user->email);
    } finally {
        $user->delete();
    }
});

it('executes a vector query in the platform database', function () {
    $result = DB::selectOne("SELECT '[1,2,3]'::vector <-> '[1,2,4]'::vector AS distance");

    expect((float) $result->distance)->toBe(1.0);
});

it('denies database and role creation to the platform login', function (string $kind) {
    $name = 'test_denied_' . bin2hex(random_bytes(6));
    $pdo = DB::connection()->getPdo();
    $sqlState = null;
    try {
        $pdo->exec('CREATE ' . $kind . ' "' . $name . '"');
    } catch (PDOException $exception) {
        $sqlState = $exception->getCode();
    } finally {
        DB::connection('provisioning')->unprepared('DROP ' . $kind . ' IF EXISTS "' . $name . '"');
    }
    expect($sqlState)->toBe('42501');
})->with(['DATABASE', 'ROLE']);

it('connects to separate real Redis databases and removes its probe keys', function () {
    $key = 'step7:' . bin2hex(random_bytes(6));
    $connections = ['default', 'cache', 'sessions', 'queue'];
    try {
        foreach ($connections as $connection) {
            Redis::connection($connection)->set($key, $connection);
        }
        foreach ($connections as $connection) {
            expect(Redis::connection($connection)->get($key))->toBe($connection);
        }
    } finally {
        foreach ($connections as $connection) {
            Redis::connection($connection)->del($key);
        }
    }
    foreach ($connections as $connection) {
        expect(Redis::connection($connection)->exists($key))->toBe(0);
    }
});

it('cleans owned tenant resources after successful and exceptional fixture use', function (bool $fail) {
    $tenant = $this->tenantFixtures->create();
    $id = (string)$tenant->getTenantKey();
    $database = $tenant->tenancy_db_name;
    $role = $tenant->tenancy_db_username;
    $caught = false;
    try {
        tenancy()->initialize($tenant);
        expect(DB::selectOne('SELECT current_database() AS name')->name)->toBe($database);
        if ($fail) {
            throw new RuntimeException('Intentional fixture consumer failure');
        }
    } catch (RuntimeException $exception) {
        if ($exception->getMessage() !== 'Intentional fixture consumer failure') {
            throw $exception;
        }
        $caught = true;
    } finally {
        $this->tenantFixtures->cleanup();
    }
    expect($caught)->toBe($fail)
        ->and(tenancy()->initialized)->toBeFalse()
        ->and(DB::getDefaultConnection())->toBe('central');
    expect(DB::connection('central')->table('tenants')->where('id', $id)->exists())->toBeFalse();
    expect(DB::connection('central')->table('domains')->where('tenant_id', $id)->exists())->toBeFalse();
    expect(DB::connection('provisioning')->select('SELECT 1 FROM pg_database WHERE datname = ?', [$database]))->toBe([]);
    expect(DB::connection('provisioning')->select('SELECT 1 FROM pg_roles WHERE rolname = ?', [$role]))->toBe([]);
})->with([false, true]);
```

### Update root test wiring and environment orchestration

The root test case uses Core's tenant fixture implementation. The infrastructure startup/persistence script imports the moved application helpers, while its Compose checks and phase orchestration remain at the established root path. Existing shell entry points continue finding that script and the worker wrapper.

Replace `tests/TestCase.php` with the complete contents below.

```php
<?php

namespace Tests;

use Illuminate\Foundation\Testing\TestCase as BaseTestCase;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use IslamDev\Core\Tests\Helpers\TenantFixtures;

abstract class TestCase extends BaseTestCase
{
    protected TenantFixtures $tenantFixtures;

    protected function setUp(): void
    {
        require __DIR__.'/bootstrap.php';
        parent::setUp();
        $this->assertSame('testing', app()->environment());
        $this->assertSame('central', DB::getDefaultConnection());
        $this->assertSame('postgres', config('database.connections.central.host'));
        $this->assertSame('crownfalcon_test', config('database.connections.central.database'));
        $this->assertEmpty(config('database.connections.central.url'));
        $this->assertSame('postgres', config('database.connections.provisioning.host'));
        foreach (['default', 'cache', 'sessions', 'queue'] as $connection) {
            $this->assertSame('redis', config("database.redis.{$connection}.host"));
        }
        $this->tenantFixtures = new TenantFixtures;
        $this->withoutVite();
        $this->assertSame(0, Artisan::call('migrate', [
            '--database' => 'central',
            '--no-interaction' => true,
        ]), Artisan::output());
    }

    protected function tearDown(): void
    {
        try {
            if (isset($this->tenantFixtures)) {
                $this->tenantFixtures->cleanup();
            }
        } finally {
            parent::tearDown();
        }
    }
}
```

Replace `tests/Support/infrastructure-check.php` with the complete contents below.

```php
<?php

use Illuminate\Contracts\Console\Kernel;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Redis;
use Illuminate\Support\Facades\Storage;
use IslamDev\Core\CoreServiceProvider;
use IslamDev\Core\Tenancy\Models\Tenant;
use PHPUnit\Framework\Assert;
use Symfony\Component\Process\Process;
use Tests\Support\NginxProbe;
use IslamDev\Core\Tests\Helpers\ProvisioningProbe;
use IslamDev\Core\Tests\Helpers\QueueProbe;
use IslamDev\Core\Tests\Helpers\TenantFixtures;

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

### Update Core consumers of the moved helpers

Replace `plugins/islamdev/core/tests/Helpers/RequestProbe.php` with the complete contents below.

```php
<?php

namespace IslamDev\Core\Tests\Helpers;

use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Route;
use IslamDev\Core\Tenancy\Models\Tenant;
use PHPUnit\Framework\Assert;
use Stancl\Tenancy\Database\Models\Domain;
use Stancl\Tenancy\Resolvers\DomainTenantResolver;

final class RequestProbe
{
    public static function url(string $path = '/', ?Tenant $tenant = null): string
    {
        $host = config('domains.platform');
        if ($tenant !== null) {
            $host = $tenant->domains()->value('domain').'.'.$host;
        }

        return 'http://'.$host.$path;
    }

    public static function assertCentral(): void
    {
        Assert::assertFalse(tenancy()->initialized);
        Assert::assertSame('central', DB::getDefaultConnection());
        Assert::assertSame('central', (new User)->getConnection()->getName());
        Assert::assertNull(DomainTenantResolver::$currentDomain);
    }

    public static function routes(string $table): void
    {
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
        Route::domain('{tenant}.'.config('domains.platform'))->get('/__step9/context', $handler);
        Route::domain('{tenant}.'.config('domains.platform'))->get('/__step9/throw', function () {
            throw new \RuntimeException('Intentional Step 9 controller failure');
        });
    }

    public static function table(): string
    {
        return 'step9_'.bin2hex(random_bytes(6));
    }

    public static function seed(string $table, string $marker, ?Tenant $tenant = null): void
    {
        Assert::assertMatchesRegularExpression('/\Astep9_[a-f0-9]{12}\z/', $table);
        $pdo = ProvisioningProbe::connect($tenant);
        $pdo->exec('CREATE TABLE "'.$table.'" (marker text NOT NULL)');
        $pdo->prepare('INSERT INTO "'.$table.'" (marker) VALUES (?)')->execute([$marker]);
    }

    public static function dropCentralTable(string $table): void
    {
        Assert::assertMatchesRegularExpression('/\Astep9_[a-f0-9]{12}\z/', $table);
        DB::connection('central')->statement('DROP TABLE IF EXISTS "'.$table.'"');
    }
}
```

Replace `plugins/islamdev/core/tests/Helpers/TenantMigrationScopeProbe.php` with the complete contents below.

```php
<?php

namespace IslamDev\Core\Tests\Helpers;

use Closure;
use Illuminate\Filesystem\Filesystem;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use IslamDev\Core\CoreServiceProvider;
use IslamDev\Core\Tenancy\Models\Tenant;
use IslamDev\Core\Tenancy\Services\TenantMigrationPaths;
use PHPUnit\Framework\Assert;
use RuntimeException;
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

use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Schema;
use IslamDev\Core\CoreServiceProvider;
use IslamDev\Core\Tenancy\Models\Tenant;
use IslamDev\Core\Tests\Helpers\TenantMigrationScopeProbe;
use LogicException;
use RuntimeException;
use Stancl\Tenancy\Events\DatabaseMigrated;
use IslamDev\Core\Tests\Helpers\ProvisioningProbe;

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

## 6. Remove the superseded paths and format

Keep both compatibility job files and the root worker wrapper. Remove the original command/provider/helper implementations and the old test paths after their destinations are saved.

```bash
rm -- \
  app/Console/Commands/CreateLocalTenant.php \
  app/Providers/TenancyServiceProvider.php \
  tests/Support/ProvisioningProbe.php \
  tests/Support/TenantFixtures.php \
  tests/Support/QueueProbe.php \
  tests/Feature/TenantInfrastructure/Provisioning/CreateLocalTenantTest.php \
  tests/Feature/TenantInfrastructure/Provisioning/ProvisioningFailureTest.php \
  tests/Feature/TenantInfrastructure/Provisioning/ConcurrentProvisioningTest.php \
  tests/Feature/TenantInfrastructure/Queues/QueueIsolationTest.php \
  tests/Feature/TenantInfrastructure/Queues/QueueFailureTest.php \
  tests/Feature/TenantInfrastructure/Queues/WorkerLifecycleTest.php \
  tests/Feature/TenantInfrastructure/Platform/ConfigurationContractTest.php \
  tests/Feature/TenantInfrastructure/Platform/PlatformInfrastructureTest.php \
  plugins/islamdev/core/src/Tenancy/Console/Commands/.gitkeep \
  plugins/islamdev/core/src/Tenancy/Jobs/.gitkeep

docker compose -f docker-compose.yaml exec -T app vendor/bin/pint --dirty --format agent
git diff --check
```

Check the obsolete implementation references below. Expect no matches, with `rg` exit status 1. Resolve search errors or unexpected remaining references before proceeding.

```bash
rg -n 'App\Providers\TenancyServiceProvider|App\Console\Commands\CreateLocalTenant|Tests\Support\(ProvisioningProbe|TenantFixtures|QueueProbe)' \
  app bootstrap/app.php bootstrap/providers.php config routes tests plugins/islamdev/core -g '*.php'
```

The old `AppJobsLocalQueueProbe` and `TestsSupportQueueProbeJob` definitions and the deliberate legacy test-job import remain. Keep these compatibility entry points for pending, delayed, reserved, and failed jobs that may be retried. Retiring them requires a separate decision based on the retained payloads and deployment history.

## 7. Preserve the execution contracts

| Entry point | Scope and identity | Restoration and registration |
| --- | --- | --- |
| `tenants:create-local {subdomain}` | Local/testing only. Requires central entry context, then prepares the explicit subdomain and its isolated database. | Registered once through Core's package command declaration. The existing algorithm restores central state and releases provisioning resources/lock on its existing success and failure paths. |
| Existing tenant migrate, rollback, and fresh commands | Operate on the explicitly selected tenant IDs, or Stancl's existing all-tenant selection when omitted. Resolve eligible paths for each operation. | Existing Core adapters and bindings preserve tenant migration events, caller context, and reusable command input options. |
| `LocalQueueProbe` | Local verification job. Caller selects `central` or `tenant` connection and queue. Tenant dispatch requires initialized tenancy. `expectedTenant` verifies context and does not choose it. | The local-only handler, idempotent record write, retry flags, and constructor fields are preserved. The old serialized class inherits the Core implementation. |
| Test `QueueProbeJob` | Isolated testing only. Stancl takes tenant identity from payload `tenant_id`; central payloads omit it even when dispatched inside a tenant. | Both old and new class names use the same Core handler. Existing real worker tests verify database/cache/filesystem selection, session/authentication cleanup, retries, failure storage, and worker reuse. |
| Named `central` and `tenant` queue lifecycle hooks | The payload guard rejects tenant dispatch without tenancy. Stancl's previously registered processing listener resolves tenant context before the moved processing guard. | `JobAttempted` cleanup ends tenancy and clears domain, session, auth, and locale state for those two named connections after success or failure. Hooks keep their existing treatment of other connections. |
| Existing Core locale probe jobs | Their existing explicit central/tenant queue identity and locale behavior remain the callers' contract. | The moved named-queue lifecycle hooks retain the captured-default locale reset. Existing locale worker tests stay in the regression suite. |

Commands, listeners, bindings, and future package contributions use their existing package declarations and ordinary provider hooks. Register deployed capabilities independently of tenant availability. A package's future command or job guard must evaluate current tenant availability at execution, and queued/in-flight work needs its explicit deactivation/retry contract in roadmap milestone 3.

Future scheduled work must declare central or tenant targeting at registration, supply tenant identity deliberately, select eligible tenants, recheck availability at execution, define overlap/retry behavior, and restore context after every success and failure. This is the milestone 3 scheduling handoff. The current move preserves the existing `routes/console.php` behavior.

## 8. Verify in the isolated environment

Use a fresh disposable Compose project because copied source volumes can retain deleted files from old paths. The focused checks use real PostgreSQL and Redis and real worker processes. The unchanged environment-level script then verifies startup, persistence through container recreation, pending job processing, failed startup, and the full serial regression suite.

Run from the repository root:

```bash
bash <<'BASH'
set -euo pipefail
npm ci
npm run build
step23_project="crownfalcon-step23-$(date +%s)-$$"
compose() {
    docker compose -p "${step23_project:?}" -f docker-compose.testing.yaml "$@"
}
cleanup() {
    result=$?
    trap - EXIT
    if [[ $result -eq 0 ]]; then
        compose down --volumes --remove-orphans
    else
        compose down --remove-orphans || true
        printf 'Retained test project %s. After diagnosis, remove its volumes with:\n' "$step23_project" >&2
        printf 'docker compose -p %s -f docker-compose.testing.yaml down --volumes --remove-orphans\n' "$step23_project" >&2
    fi
    exit "$result"
}
trap cleanup EXIT
printf 'Disposable test project %s\n' "$step23_project"
compose config --quiet
compose up --build -d --wait --wait-timeout 240 app nginx worker-central worker-tenant

compose run --rm tests php artisan list --raw --no-interaction
compose run --rm tests php artisan tenants:create-local --help --no-interaction

compose run --rm tests vendor/bin/pest --compact --fail-on-skipped \
    plugins/islamdev/core/tests/Feature/Tenancy/Provisioning \
    plugins/islamdev/core/tests/Feature/Tenancy/Platform \
    plugins/islamdev/core/tests/Feature/Tenancy/TenantMigrationScopeTest.php \
    plugins/islamdev/core/tests/Feature/Tenancy/CentralMigrationCompatibilityTest.php

compose run --rm tests vendor/bin/pest --compact --fail-on-skipped \
    plugins/islamdev/core/tests/Feature/Tenancy/Queues

compose run --rm tests vendor/bin/pest --compact --fail-on-skipped \
    --filter='CoreServiceProviderTest|LocaleLifecycleTest|NginxBoundaryTest'

compose down --volumes --remove-orphans
trap - EXIT
bash tests/Support/check-infrastructure.sh --skip-build
BASH
```

Expected results:

- Artisan exposes `tenants:create-local` with the existing required subdomain argument and description. Provisioning, failure cleanup, concurrency, migration eligibility/pending checks, and central history compatibility tests pass from their new locations.
- Real tenant workers process legacy-class test jobs from `QueueProbe` and restore context between tenants and after failures. Existing commit/rollback tests execute the new Core job class on both named queue connections. Central jobs dispatched while a tenant is active remain central. Retry and failed-job behavior is preserved, and worker restart tests process pending work.
- Core loading, locale-worker, and Nginx regressions pass. The environment-level script runs its fresh-setup and persistence checks and the full serial suite without skips. Its own disposable project is printed and cleaned on success.

A frozen pre-move payload and explicit duplicate-listener coverage are the Step 24 deliverables. The existing tests above provide immediate regression evidence for the ownership move. `LocalQueueProbe` retains its local-only handler restriction and its old-class compatibility entry point. Preserve those restrictions when reviewing its pending-payload behavior in Step 24.

If a check fails, retain its output and diagnose the named disposable project. Correct the implementation and rerun the affected focused checks and full suite. Failed test projects retain volumes and print a cleanup command. Stop their services before removing only those project volumes. Development workers remain stopped until the implementation and required checks are ready.

After the checks pass, recreate the development workers so they load the complete new code and provider registrations:

```bash
docker compose -f docker-compose.yaml up -d --force-recreate worker-central worker-tenant
```

## 9. Review handoff

Provide the complete diff including new files and compatibility classes, Artisan list/help output, focused provisioning/migration/queue and Core regressions, and the environment script's full-suite totals and skip count. Confirm formatting, whitespace checks, cleanup, and worker recreation. The Step 23 implementation can then be accepted for Step 24. The Steps 23–24 pair remains open until its dedicated compatibility and registration coverage is reviewed and verified.
