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
