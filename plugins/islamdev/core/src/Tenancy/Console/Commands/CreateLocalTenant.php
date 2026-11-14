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
