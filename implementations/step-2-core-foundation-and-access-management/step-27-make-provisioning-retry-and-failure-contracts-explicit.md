# Step 27 — Make provisioning retry and failure contracts explicit

Manual implementation instructions only. Steps 01–26 are accepted; this guide does not apply code or mark Step 27 complete. Dedicated new tests belong to Step 28.

## 1. Scope and caller contract

Work from `/Users/eslamkamel/Documents/my_projects/livewire/CrownFalcon`. Preserve existing changes. Confirm versions and inspect the working tree:

```bash
git status --short
composer show laravel/framework
composer show stancl/tenancy
composer show laravel/pint
composer show pestphp/pest
```

Inspected versions: Laravel 13.30.1 and Stancl Tenancy 3.10.1. `.ai/rules` is absent. This refines CrownFalcon's existing Core algorithm rather than introducing an upstream orchestration design. Boost's Laravel 13 database documentation was consulted for named connections, raw PDO access and transaction boundaries.

Replace only the service below and update its affected navigation metadata. Keep command, result DTO, failure constructor, migration resolver, providers, dependencies, schema and test discovery unchanged. No server selection, request IDs, jobs or production authorization entry point is introduced.

- The label is the entire current request identity. A sequential retry with the same label returns the existing healthy tenant with `created=false`, preserving its identity, data and history. It does not prove that a caller owns that tenant; callers still authorize access. There is no additional payload to compare or merge.
- A conflicting resource name or unhealthy/inconsistent registration fails without rebuilding, adopting or deleting it. New UUIDs are generated only when no registration exists. Incomplete leftovers are never adopted or swept on a later call.
- Accepted calls reset state. Same-instance reentry and calls inside an existing central transaction fail before changing context or state. Separate instances must not overlap within one application process: tenancy/default connections are shared. Real competing processes serialize through the existing label advisory lock; keep namespace `73401`.
- Creation flags become true only after successful raw PDO CREATE statements. Cleanup drops only those flagged resources, database before role, while the label lock remains held. No FORCE, CASCADE or DROP IF EXISTS is added. If DROP DATABASE fails, keep its role and report only attempt-owned names.
- Registration failure is not proof of rollback. Before cleanup after a registry attempt, inspect the original central PDO outside a transaction for any registry reference to this attempt's ID/database/role. A committed reference preserves resources; unavailable/ambiguous registry state also preserves them and reports a warning. This handles commit acknowledgement or after-commit callback failures conservatively. An ordinary rolled-back registration still cleans its resources.
- Keep the original operation phase if teardown also fails. Teardown attempts central restoration, setup-connection closure, resource cleanup, administrator closure and unlock independently. If the operation succeeded but teardown failed, report that teardown phase and preserve the successful registration. Retry the same label after resolving context warnings to reconcile the result.
- `TenantProvisioningFailed` still exposes only `phase`, safe message and optional `cleanupWarning`; no raw throwable is attached or reported. A warning is an inspection requirement, not permission to delete resources. Do not retry blindly on an automatic loop. This is best-effort recovery, not crash recovery: lost CREATE acknowledgements and process termination can leave resources for operator inspection.
- Unlock failure attempts to disconnect central and releases this object's PDO reference. A broken server or an externally retained PDO can prevent immediate release; report failure rather than claiming guaranteed recovery. No application instance may keep using a failed provisioning context without checking it.

## 2. Replace `plugins/islamdev/core/src/Tenancy/Services/TenantProvisioner.php` completely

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
    private bool $running = false;

    private bool $registrationStarted = false;

    private ?string $tenantId = null;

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
     * tenants are checked without repairs. Repeating the same label reuses only a
     * healthy registration; conflicting or unhealthy state is refused unchanged.
     * Calls inside an existing central transaction or on an active instance are
     * rejected. Use sequential calls; separate instances do not isolate overlapping
     * application-wide tenancy state. After an accepted attempt, restores
     * central context and attempts resource cleanup, connection closure and unlock.
     *
     * Steps: validate entry; lock the label; check any existing tenant; otherwise
     * create resources, migrate and register; clean failed new work; restore central.
     *
     * @throws TenantProvisioningFailed
     */
    public function provision(string $label): TenantProvisioningResult
    {
        if ($this->running) {
            throw new TenantProvisioningFailed('attempt context', 'This provisioner already has an active attempt.');
        }

        $this->validateSubdomain($label);
        $this->validateCentralContext();
        $this->resetState();
        $this->running = true;
        $result = null;
        $failurePhase = null;

        try {
            try {
                $result = $this->provisionFromCentral($label);
            } catch (Throwable) {
                $failurePhase = $this->phase;
            }

            $teardownPhase = $this->finishAttempt($label, $failurePhase !== null);
            $failurePhase ??= $teardownPhase;

            if ($failurePhase !== null) {
                throw new TenantProvisioningFailed(
                    $failurePhase,
                    "Tenant creation failed during {$failurePhase}; existing tenants were not rebuilt.",
                    $this->cleanupWarning,
                );
            }

            return $result;
        } finally {
            $this->running = false;
        }
    }

    private function provisionFromCentral(string $label): TenantProvisioningResult
    {
        $this->validateConfiguration();

        $this->phase = 'label lock';
        $this->acquireLock($label);

        $this->phase = 'administrator connection';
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

        $this->phase = 'resource preparation';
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
    }

    /**
     * Attempt every teardown boundary even when an earlier one fails.
     * Preserve the operation's original phase; return the first teardown phase
     * only when the operation itself succeeded. Never attach underlying errors.
     */
    private function finishAttempt(string $label, bool $failed): ?string
    {
        $firstFailure = null;
        $steps = [
            'central restoration' => function (): void {
                $this->restoreCentral();
            },
            'tenant administrator closure' => function (): void {
                DB::purge('provisioning_tenant');
            },
            'resource cleanup' => function () use ($failed): void {
                if ($failed) {
                    $this->removeUnregisteredResources();
                }
            },
            'administrator closure' => function (): void {
                $this->closeAdministratorConnections();
            },
            'label unlock' => function () use ($label): void {
                $this->releaseLock($label);
            },
        ];

        foreach ($steps as $phase => $step) {
            try {
                $step();
            } catch (Throwable) {
                $firstFailure ??= $phase;
                $this->warn("Teardown incomplete during {$phase}; inspect the provisioning context before retrying.");
            }
        }

        return $firstFailure;
    }

    private function warn(string $message): void
    {
        $this->cleanupWarning = $this->cleanupWarning === null
            ? $message
            : $this->cleanupWarning.' '.$message;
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

        if (DB::connection('central')->transactionLevel() !== 0) {
            throw new TenantProvisioningFailed('central context', 'Provision tenants outside an existing central transaction.');
        }
    }

    private function resetState(): void
    {
        $this->registrationStarted = false;
        $this->tenantId = null;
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
        try {
            if ($this->locked && $this->lock instanceof PDO) {
                $statement = $this->lock->prepare(
                    'SELECT CASE WHEN pg_advisory_unlock(73401, hashtext(?)) THEN 1 ELSE 0 END'
                );
                $statement->execute([$label]);

                if ((int) $statement->fetchColumn() !== 1) {
                    throw new RuntimeException('Provisioning lock was not held.');
                }
            }
        } catch (Throwable $exception) {
            DB::purge('central');

            throw $exception;
        } finally {
            $this->locked = false;
            $this->lock = null;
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
        $this->tenantId = $tenant->id;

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
        } catch (Throwable $exception) {
            try {
                $this->restoreCentral();
            } catch (Throwable) {
                $this->warn('Central restoration failed after a tenant operation; final teardown will retry it.');
            }

            throw $exception;
        }

        $this->restoreCentral();
    }

    private function registerTenant(Tenant $tenant, string $label): void
    {
        $this->registrationStarted = true;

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
        } catch (Throwable $exception) {
            try {
                $this->restoreCentral();
            } catch (Throwable) {
                $this->warn('Central restoration failed after a tenant operation; final teardown will retry it.');
            }

            throw $exception;
        }

        $this->restoreCentral();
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
        if ($this->registered || (! $this->databaseCreated && ! $this->roleCreated)) {
            return;
        }

        if ($this->registrationStarted) {
            try {
                if (! $this->lock instanceof PDO || $this->lock->inTransaction()) {
                    throw new RuntimeException('Registry outcome is uncertain.');
                }

                $statement = $this->lock->prepare(
                    'SELECT count(*) FROM tenants WHERE id = ? OR tenancy_db_name = ? OR tenancy_db_username = ?'
                );
                $statement->execute([$this->tenantId, $this->database, $this->role]);

                if ((int) $statement->fetchColumn() !== 0) {
                    $this->registered = true;
                    $this->warn('Registration exists; its resources were preserved. Retry the same label to check health.');

                    return;
                }
            } catch (Throwable) {
                $this->warnOwnedResources('Registry outcome is uncertain; resources were preserved.');

                return;
            }
        }

        if (! $this->admin instanceof PDO) {
            $this->warnOwnedResources('Administrator unavailable; resources were preserved.');

            return;
        }

        if ($this->databaseCreated) {
            try {
                $this->admin->exec('DROP DATABASE '.$this->identifier($this->database));
                $this->databaseCreated = false;
            } catch (Throwable) {
                $this->warnOwnedResources('Cleanup incomplete.');

                return;
            }
        }

        if ($this->roleCreated) {
            try {
                $this->admin->exec('DROP ROLE '.$this->identifier($this->role));
                $this->roleCreated = false;
            } catch (Throwable) {
                $this->warnOwnedResources('Cleanup incomplete.');
            }
        }
    }

    private function warnOwnedResources(string $reason): void
    {
        $resources = [];

        if ($this->databaseCreated) {
            $resources[] = 'database '.$this->database;
        }

        if ($this->roleCreated) {
            $resources[] = 'role '.$this->role;
        }

        $this->warn($reason.' Inspect '.implode(' and ', $resources).'; do not delete unrelated resources.');
    }

    private function restoreCentral(): void
    {
        try {
            tenancy()->end();
        } finally {
            try {
                DB::purge('tenant');
            } finally {
                DB::setDefaultConnection('central');
            }
        }
    }

    private function closeAdministratorConnections(): void
    {
        try {
            DB::purge('provisioning_tenant');
        } finally {
            try {
                DB::purge('provisioning');
            } finally {
                $this->admin = null;
            }
        }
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

## 3. Update the affected `CODEBASE_MAP.json` entry

After applying the service, run the command below. It preserves other entries, rejects duplicate keys and validates all indexed paths and object values. Compare the resulting service declarations with source before review; do not record execution/completion status in the map.

```bash
python3 <<'PYTHON'
import json
from pathlib import Path, PurePosixPath


def unique_object(items):
    result = {}
    for key, value in items:
        if key in result:
            raise ValueError(f'Duplicate map key: {key}')
        result[key] = value
    return result


path = Path('CODEBASE_MAP.json')
metadata = json.loads(path.read_text(), object_pairs_hook=unique_object)
metadata['plugins/islamdev/core/src/Tenancy/Services/TenantProvisioner.php'] = json.loads(r'''
{
  "summary": "Provisions tenants with label-serialized retries, explicit attempt ownership, conservative registry-outcome cleanup and independent safe teardown.",
  "namespace": "IslamDev\\Core\\Tenancy\\Services",
  "classes": [
    {
      "name": "TenantProvisioner",
      "kind": "class",
      "properties": [
        {
          "name": "running",
          "visibility": "private",
          "type": "bool"
        },
        {
          "name": "registrationStarted",
          "visibility": "private",
          "type": "bool"
        },
        {
          "name": "tenantId",
          "visibility": "private",
          "type": "?string"
        },
        {
          "name": "lock",
          "visibility": "private",
          "type": "?PDO"
        },
        {
          "name": "admin",
          "visibility": "private",
          "type": "?PDO"
        },
        {
          "name": "database",
          "visibility": "private",
          "type": "?string"
        },
        {
          "name": "role",
          "visibility": "private",
          "type": "?string"
        },
        {
          "name": "locked",
          "visibility": "private",
          "type": "bool"
        },
        {
          "name": "databaseCreated",
          "visibility": "private",
          "type": "bool"
        },
        {
          "name": "roleCreated",
          "visibility": "private",
          "type": "bool"
        },
        {
          "name": "registered",
          "visibility": "private",
          "type": "bool"
        },
        {
          "name": "phase",
          "visibility": "private",
          "type": "string"
        },
        {
          "name": "cleanupWarning",
          "visibility": "private",
          "type": "?string"
        },
        {
          "name": "migrationPaths",
          "visibility": "private",
          "promoted": true,
          "type": "TenantMigrationPaths"
        }
      ],
      "methods": [
        {
          "name": "__construct",
          "visibility": "public",
          "parameters": [
            {
              "name": "migrationPaths",
              "type": "TenantMigrationPaths"
            }
          ]
        },
        {
          "name": "provision",
          "visibility": "public",
          "parameters": [
            {
              "name": "label",
              "type": "string"
            }
          ],
          "returns": "TenantProvisioningResult",
          "summary": "Prepare a tenant, or confirm that an existing tenant is healthy."
        },
        {
          "name": "provisionFromCentral",
          "visibility": "private",
          "parameters": [
            {
              "name": "label",
              "type": "string"
            }
          ],
          "returns": "TenantProvisioningResult"
        },
        {
          "name": "validateSubdomain",
          "visibility": "private",
          "parameters": [
            {
              "name": "label",
              "type": "string"
            }
          ],
          "returns": "void"
        },
        {
          "name": "validateCentralContext",
          "visibility": "private",
          "returns": "void"
        },
        {
          "name": "resetState",
          "visibility": "private",
          "returns": "void"
        },
        {
          "name": "validateConfiguration",
          "visibility": "private",
          "returns": "void"
        },
        {
          "name": "acquireLock",
          "visibility": "private",
          "parameters": [
            {
              "name": "label",
              "type": "string"
            }
          ],
          "returns": "void"
        },
        {
          "name": "releaseLock",
          "visibility": "private",
          "parameters": [
            {
              "name": "label",
              "type": "string"
            }
          ],
          "returns": "void"
        },
        {
          "name": "connectAdministrator",
          "visibility": "private",
          "returns": "void"
        },
        {
          "name": "existingHealthyTenant",
          "visibility": "private",
          "parameters": [
            {
              "name": "label",
              "type": "string"
            }
          ],
          "returns": "?Tenant"
        },
        {
          "name": "prepareTenant",
          "visibility": "private",
          "returns": "Tenant"
        },
        {
          "name": "createRole",
          "visibility": "private",
          "parameters": [
            {
              "name": "tenant",
              "type": "Tenant"
            }
          ],
          "returns": "void"
        },
        {
          "name": "createDatabase",
          "visibility": "private",
          "returns": "void"
        },
        {
          "name": "restrictDatabaseAccess",
          "visibility": "private",
          "returns": "void"
        },
        {
          "name": "configureTenantAdministratorConnection",
          "visibility": "private",
          "returns": "void"
        },
        {
          "name": "enableVector",
          "visibility": "private",
          "returns": "void"
        },
        {
          "name": "runTenantMigrations",
          "visibility": "private",
          "parameters": [
            {
              "name": "tenant",
              "type": "Tenant"
            }
          ],
          "returns": "void",
          "summary": "Apply all migrations eligible for the supplied tenant during provisioning."
        },
        {
          "name": "registerTenant",
          "visibility": "private",
          "parameters": [
            {
              "name": "tenant",
              "type": "Tenant"
            },
            {
              "name": "label",
              "type": "string"
            }
          ],
          "returns": "void"
        },
        {
          "name": "checkHealth",
          "visibility": "private",
          "parameters": [
            {
              "name": "tenant",
              "type": "Tenant"
            },
            {
              "name": "admin",
              "type": "PDO"
            }
          ],
          "returns": "void",
          "summary": "Verify that an existing or newly prepared tenant is ready for use."
        },
        {
          "name": "validateTenantCredentials",
          "visibility": "private",
          "parameters": [
            {
              "name": "tenant",
              "type": "Tenant"
            }
          ],
          "returns": "array"
        },
        {
          "name": "checkDatabasePermissions",
          "visibility": "private",
          "parameters": [
            {
              "name": "admin",
              "type": "PDO"
            },
            {
              "name": "database",
              "type": "string"
            },
            {
              "name": "username",
              "type": "string"
            }
          ],
          "returns": "void"
        },
        {
          "name": "checkTenantConnection",
          "visibility": "private",
          "parameters": [
            {
              "name": "username",
              "type": "string"
            }
          ],
          "returns": "void"
        },
        {
          "name": "checkPendingMigrations",
          "visibility": "private",
          "parameters": [
            {
              "name": "tenant",
              "type": "Tenant"
            }
          ],
          "returns": "void",
          "summary": "Check whether every eligible migration has been recorded for this tenant."
        },
        {
          "name": "removeUnregisteredResources",
          "visibility": "private",
          "returns": "void"
        },
        {
          "name": "restoreCentral",
          "visibility": "private",
          "returns": "void"
        },
        {
          "name": "closeAdministratorConnections",
          "visibility": "private",
          "returns": "void"
        },
        {
          "name": "identifier",
          "visibility": "private",
          "parameters": [
            {
              "name": "value",
              "type": "string"
            }
          ],
          "returns": "string"
        },
        {
          "name": "finishAttempt",
          "visibility": "private",
          "parameters": [
            {
              "name": "label",
              "type": "string"
            },
            {
              "name": "failed",
              "type": "bool"
            }
          ],
          "returns": "?string",
          "summary": "Attempt each teardown boundary independently and return the first teardown failure phase."
        },
        {
          "name": "warn",
          "visibility": "private",
          "parameters": [
            {
              "name": "message",
              "type": "string"
            }
          ],
          "returns": "void"
        },
        {
          "name": "warnOwnedResources",
          "visibility": "private",
          "parameters": [
            {
              "name": "reason",
              "type": "string"
            }
          ],
          "returns": "void"
        }
      ]
    }
  ]
}
''')
for file, entry in metadata.items():
    relative = PurePosixPath(file)
    if (relative.is_absolute() or '..' in relative.parts or chr(92) in file
            or str(relative) != file or not isinstance(entry, dict)
            or not Path(file).is_file()):
        raise ValueError(f'Invalid map entry: {file}')
path.write_text(json.dumps(metadata, ensure_ascii=False, indent=2) + chr(10))
print('Provisioner entry updated; map validated.')
PYTHON
```

## 4. Format and inspect

Protect the frozen historical queue fixtures while running the required formatter:

```bash
bash <<'BASH'
set -euo pipefail
step27_format_backup="$(mktemp -d /tmp/crownfalcon-step27-format.XXXXXX)"
fixture_dir=plugins/islamdev/core/tests/Fixtures/Queues/BeforeCore
cp -p "$fixture_dir/LocalQueueProbe.php" "$step27_format_backup/LocalQueueProbe.php"
cp -p "$fixture_dir/QueueProbeJob.php" "$step27_format_backup/QueueProbeJob.php"
restore_fixtures() {
    result=$?
    trap - EXIT
    cp -p "$step27_format_backup/LocalQueueProbe.php" "$fixture_dir/LocalQueueProbe.php"
    cp -p "$step27_format_backup/QueueProbeJob.php" "$fixture_dir/QueueProbeJob.php"
    rm -- "$step27_format_backup/LocalQueueProbe.php" "$step27_format_backup/QueueProbeJob.php"
    rmdir "$step27_format_backup"
    exit "$result"
}
trap restore_fixtures EXIT
vendor/bin/pint --dirty --format agent
BASH

php -l plugins/islamdev/core/src/Tenancy/Services/TenantProvisioner.php
shasum -a 256 plugins/islamdev/core/tests/Fixtures/Queues/BeforeCore/LocalQueueProbe.php plugins/islamdev/core/tests/Fixtures/Queues/BeforeCore/QueueProbeJob.php
git diff --check
```

Expected fixture hashes, respectively: `a51f9d47431bf32007557d7e5e21919845714f3bb3a450dc431ccee5c611173f` and `fd189756199b60f8f7859e982935ee09a8f822da96c0f33635a8df8a53b7a7e7`. Diagnose any mismatch without resetting user changes. Expect the service to pass syntax checks and no whitespace errors. Review any unrelated Pint changes separately.

## 5. Immediate acceptance check in temporary `playground.php`

Existing tests prove ordinary failure cleanup, healthy reuse, resource conflicts and competing real processes. The following temporary check adds same-instance failure/retry, active-instance rejection, outer-transaction rejection, restoration failure and committed-registration failure checks. Permanent coverage belongs to Step 28.

Save an exact backup before replacing the root playground. Keep this shell open through the run and restoration below:

```bash
step27_playground_backup="$(mktemp /tmp/crownfalcon-step27-playground.XXXXXX)"
cp -p playground.php "$step27_playground_backup"
printf 'Playground backup: %s\n' "$step27_playground_backup"
```

Temporarily replace the entire `playground.php` with:

```php
<?php

use Illuminate\Contracts\Http\Kernel;
use Illuminate\Database\Events\TransactionCommitted;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Str;
use IslamDev\Core\Tenancy\Services\TenantProvisioner;
use IslamDev\Core\Tenancy\Services\TenantProvisioningFailed;
use IslamDev\Core\Tests\Helpers\ProvisioningProbe as Probe;
use IslamDev\Core\Tests\Helpers\TenantFixtures;
use Ramsey\Uuid\Uuid;
use Stancl\Tenancy\Events\CreatingDomain;
use Stancl\Tenancy\Events\EndingTenancy;

require __DIR__.'/tests/bootstrap.php';
$app = require __DIR__.'/bootstrap/app.php';
$app->make(Kernel::class)->bootstrap();

$check = static function (bool $condition, string $message): void {
    if (! $condition) {
        throw new RuntimeException($message);
    }
};
$check(app()->environment('testing'), 'Testing application required.');
$check(DB::getDefaultConnection() === 'central', 'Central entry required.');
$check(config('database.connections.central.host') === 'postgres', 'Unsafe central host.');
$check(config('database.connections.central.database') === 'crownfalcon_test', 'Unsafe central database.');
$check(config('database.connections.provisioning.host') === 'postgres', 'Unsafe administrator host.');
$check(blank(config('database.connections.central.url')), 'Unsafe URL override.');

$fixtures = new TenantFixtures;
$service = app(TenantProvisioner::class);
$before = Probe::snapshot();
$label = Probe::label();
$candidate = Probe::reserve($fixtures);
$path = null;
$failRestoration = false;
$failCommit = false;
$checkReentry = false;
$reentryRejected = false;

Event::listen(EndingTenancy::class, function () use (&$failRestoration): void {
    if ($failRestoration) {
        $failRestoration = false;
        throw new RuntimeException('Intentional restoration failure');
    }
});
Event::listen(TransactionCommitted::class, function (TransactionCommitted $event) use (&$failCommit): void {
    if ($failCommit && $event->connectionName === 'central') {
        $failCommit = false;
        throw new RuntimeException('Intentional post-commit failure');
    }
});
Event::listen(CreatingDomain::class, function () use ($service, $label, &$checkReentry, &$reentryRejected): void {
    if ($checkReentry) {
        $checkReentry = false;
        try {
            $service->provision($label);
        } catch (TenantProvisioningFailed $exception) {
            $reentryRejected = $exception->phase === 'attempt context';
        }
    }
});

try {
    $central = DB::connection('central');
    $central->beginTransaction();
    try {
        $rejected = false;
        try {
            $service->provision($label);
        } catch (TenantProvisioningFailed $exception) {
            $rejected = $exception->phase === 'central context';
        }
        $check($rejected && $central->transactionLevel() === 1, 'Outer transaction was not preserved.');
    } finally {
        $central->rollBack();
    }

    $path = Probe::migration();
    Str::createUuidsUsing(fn () => Uuid::fromString($candidate->id));
    config(['step8.fail_migration' => true]);
    $failRestoration = true;
    $failed = false;
    try {
        $service->provision($label);
    } catch (TenantProvisioningFailed $exception) {
        $failed = $exception->phase === 'tenant migrations'
            && $exception->getPrevious() === null
            && str_contains($exception->cleanupWarning ?? '', 'restoration');
    }
    $check($failed, 'Primary migration phase or restoration warning was lost.');
    $check(! $failRestoration, 'Restoration injection did not execute.');
    $check(Probe::snapshot() === $before, 'Failed attempt left resources.');
    Probe::assertCentralAndUnlocked($label);

    config(['step8.fail_migration' => false]);
    $checkReentry = true;
    $created = $service->provision($label);
    $check($created->created && $created->tenantId === $candidate->id, 'Same-instance retry failed.');
    $check($reentryRejected, 'Reentry was not rejected.');
    $snapshot = Probe::snapshot();
    $existing = $service->provision($label);
    $check(! $existing->created && $existing->tenantId === $created->tenantId, 'Healthy retry changed identity.');
    $check(Probe::snapshot() === $snapshot, 'Healthy retry changed resources.');
    Probe::assertCentralAndUnlocked($label);

    Str::createUuidsNormally();
    $committedCandidate = Probe::reserve($fixtures);
    $committedLabel = Probe::label();
    Str::createUuidsUsing(fn () => Uuid::fromString($committedCandidate->id));
    $failCommit = true;
    $failed = false;
    try {
        $service->provision($committedLabel);
    } catch (TenantProvisioningFailed $exception) {
        $failed = $exception->phase === 'registry write'
            && $exception->getPrevious() === null
            && str_contains($exception->cleanupWarning ?? '', 'Registration exists');
    }
    $check($failed && ! $failCommit, 'Post-commit failure was not safely reported.');
    $snapshot = Probe::snapshot();
    $reconciled = $service->provision($committedLabel);
    $check(! $reconciled->created && $reconciled->tenantId === $committedCandidate->id, 'Committed resources were deleted or replaced.');
    $check(Probe::snapshot() === $snapshot, 'Reconciliation changed resources.');
    Probe::assertCentralAndUnlocked($committedLabel);
} finally {
    $failRestoration = false;
    $failCommit = false;
    $checkReentry = false;
    config(['step8.fail_migration' => false]);
    Str::createUuidsNormally();
    try {
        $fixtures->cleanup();
    } finally {
        if ($path !== null && is_file($path) && ! unlink($path)) {
            throw new RuntimeException('Cannot remove owned migration fixture.');
        }
    }
}

$check(Probe::snapshot() === $before, 'Diagnostic resources remain.');
echo "Step 27 immediate acceptance checks passed; diagnostic resources removed.\n";
```

## 6. Run isolated checks and restore the playground

Run from the same shell holding the backup variable. No application/database checks run against development data. The first focused run prepares central schema before the playground. Tests and playground run serially, with no actual APP_ENV changes. A fresh project avoids stale copied source.

```bash
export STEP27_PLAYGROUND_BACKUP="${step27_playground_backup:?}"
bash <<'BASH'
set -euo pipefail
test -f "${STEP27_PLAYGROUND_BACKUP:?}"
step27_project="crownfalcon-step27-$(date +%s)-$$"
compose() {
    docker compose -p "${step27_project:?}" -f docker-compose.testing.yaml "$@"
}
cleanup() {
    result=$?
    trap - EXIT
    cp -p "$STEP27_PLAYGROUND_BACKUP" playground.php
    # Refresh this disposable copied source even on failure; preserve original bytes.
    if compose ps --status running --services | rg -qx app; then
        compose exec -T --user root app cp /source/playground.php /var/www/html/playground.php || result=1
    fi
    if [[ $result -eq 0 ]]; then
        compose down --volumes --remove-orphans || result=1
    else
        compose down --remove-orphans || true
        printf 'Retained project %s. After diagnosis clean only this project:\n' "$step27_project" >&2
        printf 'docker compose -p %s -f docker-compose.testing.yaml down --volumes --remove-orphans\n' "$step27_project" >&2
    fi
    cmp "$STEP27_PLAYGROUND_BACKUP" playground.php || result=1
    if [[ $result -eq 0 ]]; then
        rm -- "$STEP27_PLAYGROUND_BACKUP"
    else
        printf 'Playground backup retained: %s\n' "$STEP27_PLAYGROUND_BACKUP" >&2
    fi
    exit "$result"
}
trap cleanup EXIT
npm ci
npm run build
compose config --quiet
compose up --build -d --wait --wait-timeout 240 app nginx worker-central worker-tenant
compose run --rm tests vendor/bin/pest --compact --fail-on-skipped \
    plugins/islamdev/core/tests/Feature/Tenancy/Provisioning
compose run --rm tests php playground.php
compose run --rm tests vendor/bin/pest --compact --fail-on-skipped \
    plugins/islamdev/core/tests/Feature/Tenancy/Provisioning \
    plugins/islamdev/core/tests/Feature/Tenancy/TenantMigrationScopeTest.php \
    plugins/islamdev/core/tests/Feature/Tenancy/CentralMigrationCompatibilityTest.php \
    plugins/islamdev/core/tests/Feature/Tenancy/Queues/QueueOwnershipTest.php
BASH
```

Expect zero skips and exit 0 for every check. The playground prints its single success line only after retries, reentry/transaction rejection, preservation after committed-registration failure, central restoration, unlock and resource cleanup succeed. Existing concurrency tests coordinate two real processes and assert one registered tenant without orphan resources. Record actual results; this guide claims no runtime execution. It does not simulate every teardown/network ambiguity; Step 28 supplies the dedicated broader coverage.

If interrupted before starting the verification block, restore manually with `cp -p "$step27_playground_backup" playground.php` and compare with `cmp "$step27_playground_backup" playground.php`. Keep the backup until verified. If any source changes are needed, rerun in a fresh disposable project. On failure the trap stops services but retains volumes and the backup for diagnosis; remove only the printed project's volumes after diagnosis. No temporary PHP or generated migration fixture belongs in the implementation diff.

After focused checks pass and the original playground is restored, run complete serial regression and infrastructure verification:

```bash
bash tests/Support/check-infrastructure.sh --skip-build
git diff --check
git status --short
```

The infrastructure script uses its own fresh project, runs `php artisan test --compact --fail-on-skipped`, and owns cleanup. Do not append `--no-interaction` to Pest/Artisan test commands. Provide full totals/skips and cleanup output; follow the script's printed project-specific cleanup instructions on failure.

## 7. Review handoff

Provide the service and map diff, any untracked additions, focused and combined totals/skips, the playground success output, complete infrastructure/full-suite results, syntax/formatter/fixture hashes and cleanup confirmation. Explain any deviations. Include `git diff -- plugins/islamdev/core/src/Tenancy/Services/TenantProvisioner.php CODEBASE_MAP.json` plus `git status --short`; ordinary diff omits untracked files, so supply any such file in full.

Stop for review. Do not update progress documents or generate Step 28 until the actual Step 27 implementation and evidence are accepted and the next guide is requested.
