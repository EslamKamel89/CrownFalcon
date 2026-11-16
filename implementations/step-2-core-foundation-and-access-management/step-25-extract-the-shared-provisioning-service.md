# Step 25 — Extract the shared provisioning service

Approved scope: [Step 25](../../docs/features/step-2-core-foundation-and-access-management/implementation.md#step-25--extract-the-shared-provisioning-service). Steps 01–24 are prerequisites and accepted. This file contains manual implementation instructions; generating it does not complete Step 25.

Move the existing provisioning algorithm into Core's `TenantProvisioner`. Keep input/output and the local/testing restriction in `CreateLocalTenant`. Do not add server selection, production entry points, orchestration, or new permanent tests. Step 26 supplies dedicated coverage; Steps 27–28 refine and test retry/failure contracts.

## 1. Preparation and contract

Work from `/Users/eslamkamel/Documents/my_projects/livewire/CrownFalcon`. Preserve the existing staged Step 24 and documentation changes. Review `git status --short` before and after this work; do not reset, stage unrelated files, or overwrite prior changes.

Inspected baseline: Laravel 13.30.1, Stancl Tenancy 3.10.1, Pint 1.30.5 and Pest 5.1.3. Confirm before applying:

```bash
composer show laravel/framework
composer show stancl/tenancy
composer show laravel/pint
composer show pestphp/pest
git status --short
```

No provider, dependency, autoload, migration identity, listener or test-discovery change is required. The existing Core command declaration remains the only declaration. Laravel resolves the concrete service and its migration-path resolver automatically.

Public contract: `TenantProvisioner::provision(string $label): TenantProvisioningResult`. Success returns `tenantId`, `database`, and `created`. A healthy existing tenant returns `created=false` without repair. Failures throw `TenantProvisioningFailed` with a safe message, phase and optional cleanup warning; no password or raw SQL exception is returned. Invalid input/noncentral entry is rejected before any context switch or resource cleanup. Accepted attempts preserve the existing central advisory lock namespace 73401, creation order, ownership flags and central restoration. Do not register this mutable service as a singleton or share one instance across overlapping calls.

The service has no console dependency. Replace the nested `migrate` command with Laravel's database migrator, with its own cloned repository and no output object. It creates the tenant migration-history table, runs the same resolved absolute paths and retains migration events/transactions. Both execution and pending checks use `TenantMigrationPaths`; an unsaved tenant remains supported. There are no schema dumps in the inspected baseline; this step neither imports a central schema dump nor introduces a second path list. Laravel 13.30.1 `Migrator` constructor, `usingConnection`, `repositoryExists`, `getRepository` and `run` were checked against installed source after Boost documentation search. Command method injection follows the [Laravel command guidance](https://laravel.com/docs/13.x/artisan#command-structure).

This is an extraction of CrownFalcon's tested tenant algorithm, not a new upstream provisioning design. It preserves the approved Aureus-style mandatory Core package boundary and the existing `IslamDev\Core` namespace; no global plugin-installation behavior is adopted.

Create these three service files first, then replace the command. Do not execute the command during the intermediate state. Create missing class files with Artisan, then replace each generated file completely with the contents below:

```bash
php artisan make:class --help --no-interaction
bash <<'BASH'
set -euo pipefail
for name in TenantProvisioningResult TenantProvisioningFailed TenantProvisioner; do
    test ! -e "app/$name.php"
    test ! -e "plugins/islamdev/core/src/Tenancy/Services/$name.php"
    php artisan make:class "$name" --no-interaction
    mv "app/$name.php" "plugins/islamdev/core/src/Tenancy/Services/$name.php"
done
BASH
```

Artisan creates temporary root application classes; moving and replacing them below gives them their final Core namespaces. No temporary application class should remain. If any destination already exists, stop and compare it rather than using `--force`.

## 2. Create `plugins/islamdev/core/src/Tenancy/Services/TenantProvisioningResult.php`

```php
<?php

namespace IslamDev\Core\Tenancy\Services;

final readonly class TenantProvisioningResult
{
    /**
     * Describe a healthy tenant without exposing its login password or model data.
     * The created flag is false when a healthy existing registration was reused.
     */
    public function __construct(
        public string $tenantId,
        public string $database,
        public bool $created,
    ) {}
}
```

## 3. Create `plugins/islamdev/core/src/Tenancy/Services/TenantProvisioningFailed.php`

```php
<?php

namespace IslamDev\Core\Tenancy\Services;

use RuntimeException;

class TenantProvisioningFailed extends RuntimeException
{
    /**
     * Describe a rejected or failed attempt using safe caller-facing information.
     * Cleanup warnings identify only resources owned by this attempt. Raw database
     * exceptions are deliberately not attached because they can contain secrets.
     */
    public function __construct(
        public readonly string $phase,
        string $message,
        public readonly ?string $cleanupWarning = null,
    ) {
        parent::__construct($message);
    }
}
```

## 4. Create `plugins/islamdev/core/src/Tenancy/Services/TenantProvisioner.php`

```php
<?php

namespace IslamDev\Core\Tenancy\Services;

use Illuminate\Database\Migrations\Migrator;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use IslamDev\Core\Tenancy\Models\Tenant;
use PDO;
use RuntimeException;
use Stancl\Tenancy\Database\Models\Domain;
use Throwable;

class TenantProvisioner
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

    private ?string $cleanupWarning = null;

    public function __construct(private TenantMigrationPaths $migrationPaths) {}

    /**
     * Prepare a tenant, or confirm that an existing tenant is healthy.
     *
     * Input: one non-reserved lowercase subdomain label, for example "acme".
     * Requires central entry context and configured administrator credentials.
     * It has no environment restriction; callers own authorization and orchestration.
     *
     * Output: tenant ID, database name and whether this call created the tenant.
     * Invalid input or context is rejected without switching the caller's context.
     * Other failures identify the phase without returning database errors or passwords.
     *
     * May create a restricted login, database, schema, tenant and domain. Existing
     * tenants are checked without repairs. After an accepted attempt, restores
     * central context and attempts resource cleanup, connection closure and unlock.
     *
     * Steps: validate entry; lock the label; check any existing tenant; otherwise
     * create resources, migrate and register; clean failed new work; restore central.
     *
     * @throws TenantProvisioningFailed
     */
    public function provision(string $label): TenantProvisioningResult
    {
        $this->validateSubdomain($label);
        $this->validateCentralContext();
        $this->resetState();

        try {
            return $this->provisionFromCentral($label);
        } catch (Throwable) {
            throw new TenantProvisioningFailed(
                $this->phase,
                "Tenant creation failed during {$this->phase}; existing tenants were not rebuilt.",
                $this->cleanupWarning,
            );
        }
    }

    private function provisionFromCentral(string $label): TenantProvisioningResult
    {
        try {
            $this->validateConfiguration();
            $this->acquireLock($label);
            $this->connectAdministrator();

            $this->phase = 'existing tenant health check';
            $existing = $this->existingHealthyTenant($label);

            if ($existing !== null) {
                return new TenantProvisioningResult(
                    (string) $existing->id,
                    (string) $existing->tenancy_db_name,
                    false,
                );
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

            return new TenantProvisioningResult(
                (string) $tenant->id,
                (string) $tenant->tenancy_db_name,
                true,
            );
        } catch (Throwable $exception) {
            $this->restoreCentral();
            DB::purge('provisioning_tenant');
            $this->removeUnregisteredResources();

            throw $exception;
        } finally {
            try {
                $this->restoreCentral();
            } finally {
                try {
                    $this->closeAdministratorConnections();
                } finally {
                    $this->releaseLock($label);
                }
            }
        }
    }

    private function validateSubdomain(string $label): void
    {
        if (
            ! preg_match('/\A[a-z0-9](?:[a-z0-9-]{0,61}[a-z0-9])?\z/', $label)
            || in_array($label, ['www', 'admin', 'api', 'mail', 'assets', 'vite'], true)
        ) {
            throw new TenantProvisioningFailed(
                'input validation',
                'Use a non-reserved subdomain label, 1–63 lowercase letters, digits, or internal hyphens.',
            );
        }
    }

    private function validateCentralContext(): void
    {
        if (tenancy()->initialized || DB::getDefaultConnection() !== 'central') {
            throw new TenantProvisioningFailed('central context', 'Run this command from central context.');
        }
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
        $this->cleanupWarning = null;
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

    private function existingHealthyTenant(string $label): ?Tenant
    {
        $domain = Domain::query()->where('domain', $label)->first();

        if ($domain === null) {
            return null;
        }

        $tenant = $domain->tenant;

        if (! $tenant instanceof Tenant) {
            throw new RuntimeException('Missing tenant registry entry.');
        }

        $this->checkHealth($tenant, $this->admin);

        return $tenant;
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
     * Resolver, initialization, repository and migration errors propagate to the caller.
     * Uses a fresh migrator and cloned repository so no console output or shared
     * migrator connection state leaks into another caller.
     */
    private function runTenantMigrations(Tenant $tenant): void
    {
        try {
            tenancy()->initialize($tenant);

            $migrator = new Migrator(
                clone app('migration.repository'),
                DB::getFacadeRoot(),
                app('files'),
                app('events'),
            );

            $migrator->usingConnection('tenant', function () use ($migrator, $tenant): void {
                if (! $migrator->repositoryExists()) {
                    $migrator->getRepository()->createRepository();
                }

                $migrator->run($this->migrationPaths->resolve($tenant), [
                    'pretend' => false,
                    'step' => false,
                ]);
            });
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
            $this->migrationPaths->resolve($tenant),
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
            $this->cleanupWarning =
                "Cleanup incomplete. Inspect database {$this->database} and role {$this->role}; do not retry by deleting unrelated resources.";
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

## 5. Replace the entire file `plugins/islamdev/core/src/Tenancy/Console/Commands/CreateLocalTenant.php`

```php
<?php

namespace IslamDev\Core\Tenancy\Console\Commands;

use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;
use IslamDev\Core\Tenancy\Services\TenantProvisioner;
use IslamDev\Core\Tenancy\Services\TenantProvisioningFailed;

#[Signature('tenants:create-local {subdomain}')]
#[Description('Prepare a local tenant database and restricted login')]
class CreateLocalTenant extends Command
{
    /**
     * Provision the requested local/testing tenant and display the result.
     * Returns zero for a new or healthy existing tenant, one for rejection/failure.
     * The service validates input and context for every caller independently.
     */
    public function handle(TenantProvisioner $provisioner): int
    {
        if (! app()->environment(['local', 'testing'])) {
            $this->error('Tenant creation is allowed only in local/testing environments.');

            return self::FAILURE;
        }

        $label = (string) $this->argument('subdomain');

        try {
            $result = $provisioner->provision($label);
        } catch (TenantProvisioningFailed $exception) {
            $this->error($exception->getMessage());

            if ($exception->cleanupWarning !== null) {
                $this->error($exception->cleanupWarning);
            }

            return self::FAILURE;
        }

        if ($result->created) {
            $this->info(
                "Created {$label}: {$result->database}. Browser access remains disabled until Step 4."
            );
        } else {
            $this->info("Tenant {$label} already exists and is healthy; no data changed.");
        }

        return self::SUCCESS;
    }
}
```

## 6. Format and inspect

Run from the repository root after all four files are saved:

```bash
step25_format_backup="$(mktemp -d /tmp/crownfalcon-step25-format.XXXXXX)"
cp -p plugins/islamdev/core/tests/Fixtures/Queues/BeforeCore/LocalQueueProbe.php "$step25_format_backup/LocalQueueProbe.php"
cp -p plugins/islamdev/core/tests/Fixtures/Queues/BeforeCore/QueueProbeJob.php "$step25_format_backup/QueueProbeJob.php"
vendor/bin/pint --dirty --format agent
cp -p "$step25_format_backup/LocalQueueProbe.php" plugins/islamdev/core/tests/Fixtures/Queues/BeforeCore/LocalQueueProbe.php
cp -p "$step25_format_backup/QueueProbeJob.php" plugins/islamdev/core/tests/Fixtures/Queues/BeforeCore/QueueProbeJob.php
rm -- "$step25_format_backup/LocalQueueProbe.php" "$step25_format_backup/QueueProbeJob.php"
rmdir "$step25_format_backup"
unset step25_format_backup
php -l plugins/islamdev/core/src/Tenancy/Services/TenantProvisioningResult.php
php -l plugins/islamdev/core/src/Tenancy/Services/TenantProvisioningFailed.php
php -l plugins/islamdev/core/src/Tenancy/Services/TenantProvisioner.php
php -l plugins/islamdev/core/src/Tenancy/Console/Commands/CreateLocalTenant.php
git diff --check
```

The commands restore both frozen queue sources from exact pre-format copies. If Pint fails, still run those restoration commands before retrying. Pint may also touch other staged Step 24 files; review any such change separately and preserve existing work. Verify the frozen sources:

```bash
shasum -a 256 plugins/islamdev/core/tests/Fixtures/Queues/BeforeCore/LocalQueueProbe.php plugins/islamdev/core/tests/Fixtures/Queues/BeforeCore/QueueProbeJob.php
```

Expected hashes respectively: `a51f9d47431bf32007557d7e5e21919845714f3bb3a450dc431ccee5c611173f` and `fd189756199b60f8f7859e982935ee09a8f822da96c0f33635a8df8a53b7a7e7`. Do not reset staged user work.

## 7. Temporary direct-service acceptance check

Existing tests already cover command provisioning, failure cleanup, concurrency and migration paths. They do not yet exercise the new public service directly. Use the root `playground.php` only for this immediate acceptance check; permanent coverage belongs to Step 26. Do not run this against development data.

Before replacing `playground.php`, save its exact current contents outside the checkout. Keep this shell open through verification and restoration:

```bash
step25_playground_backup="$(mktemp /tmp/crownfalcon-step25-playground.XXXXXX)"
cp -p playground.php "$step25_playground_backup"
printf 'Playground backup: %s\n' "$step25_playground_backup"
```

Temporarily replace the entire root `playground.php` with:

```php
<?php

use Illuminate\Contracts\Http\Kernel;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use IslamDev\Core\Tenancy\Models\Tenant;
use IslamDev\Core\Tenancy\Services\TenantProvisioner;
use IslamDev\Core\Tenancy\Services\TenantProvisioningFailed;
use IslamDev\Core\Tests\Helpers\ProvisioningProbe as Probe;
use IslamDev\Core\Tests\Helpers\TenantFixtures;
use Ramsey\Uuid\Uuid;

require __DIR__.'/tests/bootstrap.php';
$app = require __DIR__.'/bootstrap/app.php';
$app->make(Kernel::class)->bootstrap();

$check = static function (bool $condition, string $message): void {
    if (! $condition) {
        throw new RuntimeException($message);
    }
};
$check(app()->environment('testing'), 'Original environment must be testing.');
$check(DB::getDefaultConnection() === 'central', 'Central entry required.');
$check(config('database.connections.central.host') === 'postgres', 'Unsafe central host.');
$check(config('database.connections.central.database') === 'crownfalcon_test', 'Unsafe central database.');
$check(config('database.connections.provisioning.host') === 'postgres', 'Unsafe provisioning host.');
$check(blank(config('database.connections.central.url')), 'Unsafe URL override.');

$fixtures = new TenantFixtures;
$environment = app('env');
$label = Probe::label();
$before = Probe::snapshot();
$candidate = Probe::reserve($fixtures);
$path = null;
$service = app(TenantProvisioner::class);

try {
    $path = Probe::migration();
    Str::createUuidsUsing(fn () => Uuid::fromString($candidate->id));
    app()->instance('env', 'production');
    try {
        $result = $service->provision($label);
        $check($result->created && $result->tenantId === $candidate->id, 'Direct creation failed.');
        $check($result->database === $candidate->tenancy_db_name, 'Unexpected database.');
        $tenant = Tenant::query()->findOrFail($result->tenantId);
        $check($tenant->domains()->where('domain', $label)->exists(), 'Missing domain.');
        $pdo = Probe::connect($tenant);
        $check($pdo->query('SELECT value FROM step8_probe WHERE id = 1')->fetchColumn() === 'preserve-me', 'Eligible migration did not run.');
        $pdo = null;
        Probe::assertCentralAndUnlocked($label);

        $created = Probe::snapshot();
        $again = $service->provision($label);
        $check(! $again->created && $again->tenantId === $result->tenantId, 'Existing tenant result changed.');
        $check(Probe::snapshot() === $created, 'Repeated provisioning changed resources.');

        foreach (['WWW', 'admin', 'bad.label'] as $invalid) {
            $caught = false;
            try {
                $service->provision($invalid);
            } catch (TenantProvisioningFailed $exception) {
                $caught = $exception->phase === 'input validation';
            }
            $check($caught, 'Invalid input was not rejected by the service.');
        }

        tenancy()->initialize($tenant);
        try {
            $caught = false;
            try {
                $service->provision(Probe::label());
            } catch (TenantProvisioningFailed $exception) {
                $caught = $exception->phase === 'central context';
            }
            $check($caught, 'Tenant entry was not rejected.');
            $check(tenancy()->initialized && tenancy()->tenant->id === $tenant->id, 'Rejected call changed caller context.');
        } finally {
            tenancy()->end();
            DB::setDefaultConnection('central');
        }

        DB::setDefaultConnection('pgsql');
        try {
            $caught = false;
            try {
                $service->provision(Probe::label());
            } catch (TenantProvisioningFailed $exception) {
                $caught = $exception->phase === 'central context';
            }
            $check($caught && DB::getDefaultConnection() === 'pgsql', 'Noncentral entry was not preserved.');
        } finally {
            DB::setDefaultConnection('central');
        }
        $check(Probe::snapshot() === $created, 'Rejected calls changed resources.');
        Probe::assertCentralAndUnlocked($label);
    } finally {
        app()->instance('env', $environment);
        Str::createUuidsNormally();
    }
} finally {
    app()->instance('env', $environment);
    Str::createUuidsNormally();
    $fixtures->cleanup();
    if ($path !== null && is_file($path)) {
        unlink($path);
    }
}

$check(Probe::snapshot() === $before, 'Diagnostic resources remain.');
echo "Step 25 direct-service checks passed; diagnostic resources removed.\n";
```

The original environment guard runs before changing only the booted application's environment. `APP_ENV`, database/Redis configuration and the testing marker remain unchanged. The script boots through the HTTP kernel and calls the service without a console caller. No manual migration against development is needed.

## 8. Run isolated checks and restore the playground

Save the temporary playground before starting the fresh project, so the copied source contains it. Do not reuse an older source volume. From the same shell holding the backup variable, run:

```bash
bash <<'BASH'
set -euo pipefail
npm ci
npm run build
step25_project="crownfalcon-step25-$(date +%s)-$$"
compose() {
    docker compose -p "${step25_project:?}" -f docker-compose.testing.yaml "$@"
}
cleanup() {
    result=$?
    trap - EXIT
    if [[ $result -eq 0 ]]; then
        compose down --volumes --remove-orphans
    else
        compose down --remove-orphans || true
        printf 'Retained test project %s. Diagnose before removing its volumes:\n' "$step25_project" >&2
        printf 'docker compose -p %s -f docker-compose.testing.yaml down --volumes --remove-orphans\n' "$step25_project" >&2
    fi
    exit "$result"
}
trap cleanup EXIT
printf 'Disposable test project %s\n' "$step25_project"
compose config --quiet
compose up --build -d --wait --wait-timeout 240 app nginx worker-central worker-tenant
compose run --rm tests php artisan tenants:create-local --help --no-interaction
compose run --rm tests vendor/bin/pest --compact --fail-on-skipped \
    plugins/islamdev/core/tests/Feature/Tenancy/Provisioning \
    plugins/islamdev/core/tests/Feature/Tenancy/TenantMigrationScopeTest.php \
    plugins/islamdev/core/tests/Feature/Tenancy/CentralMigrationCompatibilityTest.php \
    plugins/islamdev/core/tests/Feature/Tenancy/Queues/QueueOwnershipTest.php
compose run --rm tests php playground.php
BASH
step25_checks_status=$?
cp -p "${step25_playground_backup:?}" playground.php
cmp "$step25_playground_backup" playground.php
rm -- "$step25_playground_backup"
unset step25_playground_backup
printf 'Focused checks exit status: %s\n' "$step25_checks_status"
```

Run the outer block from a shell without automatic exit-on-error so the restoration commands run even if the child Bash fails. If interrupted before restoration, restore the printed backup with `cp -p` before doing anything else. A failed check retains only that disposable project's volumes for diagnosis; the trap stops its services. After restoration, copy `playground.php` into the stopped project before any further execution there:

```bash
docker compose -p "${step25_project_to_diagnose:?Set this to the printed retained project name}" -f docker-compose.testing.yaml cp playground.php app:/var/www/html/playground.php
```

Do not restart the retained app just to refresh it: startup recopies all source and can affect diagnosis. New verification runs use fresh projects. Successful projects are deleted, so they retain no temporary source copy. Never run a cleanup command without its explicit disposable project name.

Expected: all focused tests pass with no skips, including original command output/exit codes, production-command rejection, invalid-input/noncentral rejection, safe repeated/concurrent provisioning, rollback of failed new resources, existing resource preservation, eligible migration execution and pending checks. The diagnostic prints its success line and exits zero after direct production-context service creation, repeat and entry-rejection checks, central/unlocked assertions and resource removal. These checks do not replace Step 26.

After restoration, run the existing environment script for the complete serial regression suite:

```bash
bash tests/Support/check-infrastructure.sh --skip-build
git diff --check
git status --short
```

The script owns a separate disposable project and runs `php artisan test --compact --fail-on-skipped` as part of its infrastructure checks. Expect all checks to pass without skips. It prints its own diagnostic cleanup instructions on failure. Do not delete development volumes or manually drop unrelated databases/roles. An incomplete-cleanup warning requires inspecting only the named attempt resources before retrying.

## 9. Review handoff

Provide the four-file implementation diff, including all three new files; ordinary `git diff` omits untracked files. Provide focused/full test totals and skips, command help output, the direct-service check output, syntax/format/whitespace results, fixture hashes, and confirmation that `playground.php` was restored exactly and disposable resources cleaned. Distinguish Step 25 changes from the preexisting staged Step 24/docs changes. Do not stage or commit the temporary playground.

Expected final behavior: one shared Core service owns provisioning; the command delegates and retains its existing messages and environment restriction. The service validates every caller, works without console input/output, and preserves locking, resource ownership, migration eligibility, health checks, registry writes and central restoration. Production authorization/onboarding and server placement remain later work. Stop for review; do not generate Step 26 or update progress documents yet.
