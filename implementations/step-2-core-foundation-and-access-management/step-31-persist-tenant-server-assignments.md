# Step 31 — Persist tenant server assignments

Approved scope: [Step 31](../../docs/features/step-2-core-foundation-and-access-management/implementation.md#step-31--persist-tenant-server-assignments). Steps 01–30 are accepted. This document contains manual instructions; generating it does not apply or complete the step. Step 32 supplies dedicated placement tests.

## Preparation and contract

Work from `/Users/eslamkamel/Documents/my_projects/livewire/CrownFalcon`. Read current source and preserve existing changes. `.ai/rules` was absent when this guide was prepared on 2026-11-22; check again before applying.

```bash
git status --short
composer show laravel/framework
composer show stancl/tenancy
composer show pestphp/pest
composer show laravel/pint
```

Inspected versions: Laravel 13.30.1, Stancl Tenancy 3.10.1, Pest 5.1.3 and Pint 1.30.5. Boost schema inspection returned no tenant tables, so the committed central migrations are the schema baseline; no live upgrade is claimed. Boost documentation on migrations and Eloquent events was consulted. [Laravel's event documentation](https://laravel.com/docs/13.x/eloquent#events) explains why model events alone cannot protect bulk updates. PostgreSQL 18's [trigger syntax](https://www.postgresql.org/docs/18/sql-createtrigger.html) and [trigger-function contract](https://www.postgresql.org/docs/18/plpgsql-trigger.html) were checked for the database invariant below.

Upstream references inspected: Aureus's [Composer package discovery](https://github.com/aureuserp/aureuserp/blob/master/composer.json) and [architecture documentation](https://github.com/aureuserp/dev-docs/blob/master/src/master/architecture/introduction.md). Retain package-owned responsibilities, adapted to mandatory `IslamDev\Core`; its company-scoping approach does not supply CrownFalcon's database placement contract. Do not add optional-module orchestration.

- Add central `tenants.server_id`, a required stable string with **no database or model default**. Keep it outside `tenancy_db_*`: Stancl 3.10.1 forwards attributes with that prefix into connection options. Store only the ID, never endpoints or administrator credentials.
- Backfill every existing registry row to the explicit historical ID `primary`, independent of `tenant_servers.default`. Validate that this ID still describes the legacy central and provisioning endpoint before changing schema. Existing rows, IDs, credentials, timestamps, domains and tenant databases remain intact. This assumes the existing single-server deployment still uses its actual original endpoint; changing DNS/DB_HOST is an operator relocation and cannot be detected by metadata comparison. Do not repoint it during this upgrade.
- Run schema change/backfill as one PostgreSQL migration transaction with writers/requests/workers stopped for deployment. Backfill takes a registry lock; this is a small-registry migration, not an online bulk rollout. For an unexpectedly large registry, stop and design a staged rollout rather than removing constraints.
- The existing public `provision(string $label)` contract stays compatible. Internally it must validate and explicitly stamp the only currently supported placement before any CREATE operation. Do not add a server-selection parameter/CLI option until Step 35. A changed default cannot relabel legacy resources.
- Model creation requires an explicit configured assignment. Existing model saves cannot change it. A PostgreSQL trigger also rejects bulk/quiet/stale-model reassignment. The database validates non-null ID syntax; configured membership is deployment configuration, validated by Core on model saves and reads, not a database foreign key.
- `Tenant::serverId()` validates the stored ID without selecting a default. Missing IDs and removed definitions fail with fixed safe errors. `database()` additionally refuses configured non-primary placements until routing is implemented, preventing silent legacy-host use. It still returns the existing Stancl DatabaseConfig and never supplies administrator credentials to runtime connections.
- Removing an assigned definition fails closed; restore the original definition rather than editing tenant placement. Stable IDs cannot prevent an operator from repointing an existing definition; keep that outside normal configuration changes. No relocation/failover mechanism is provided.
- This step adds validation and persistence only. Multi-server infrastructure remains Step 33, selected-server provisioning Step 35, and runtime connection construction Step 37. The temporary primary compatibility guard deliberately remains until those consumers can honor placement.

Create skeletons first. These commands generate files only; do not run host migrations. Stop if a destination already exists:

```bash
php artisan make:migration --help --no-interaction
php artisan make:class --help --no-interaction
bash <<'BASH'
set -euo pipefail
migration_dir=plugins/islamdev/core/database/migrations/central
test ! -e "$migration_dir/2026_11_22_000031_add_server_assignment_to_tenants_table.php"
test -z "$(find "$migration_dir" -maxdepth 1 -name '*_add_server_assignment_to_tenants_table.php' -print)"
php artisan make:migration add_server_assignment_to_tenants_table --table=tenants --path="$migration_dir" --no-interaction
files=("$migration_dir"/*_add_server_assignment_to_tenants_table.php)
test "${#files[@]}" -eq 1
mv "${files[0]}" "$migration_dir/2026_11_22_000031_add_server_assignment_to_tenants_table.php"
test ! -e app/TenantServerAssignment.php
test ! -e plugins/islamdev/core/src/Tenancy/Services/TenantServerAssignment.php
php artisan make:class TenantServerAssignment --no-interaction
mv app/TenantServerAssignment.php plugins/islamdev/core/src/Tenancy/Services/TenantServerAssignment.php
BASH
```

Save all final files below before starting/restarting the application. Model/provisioner changes depend on the new schema. Do not serve traffic with only part of this change applied.

## Replace `plugins/islamdev/core/src/Tenancy/Services/TenantServerAssignment.php` completely

```php
<?php

namespace IslamDev\Core\Tenancy\Services;

use LogicException;
use SensitiveParameter;

final class TenantServerAssignment
{
    public const string LEGACY_SERVER_ID = 'primary';

    public function __construct(private TenantDatabaseServerResolver $servers)
    {
    }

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
     * Refuse to run a tenant through a destination that legacy routing cannot honor.
     * Input is an explicit ID, never a default selection. Unknown assignments fail
     * first; configured non-primary assignments stop with a fixed routing error.
     * No connections or configuration changes are made.
     */
    public function assertCurrentServer(#[SensitiveParameter] string $serverId): void
    {
        $this->validate($serverId);

        if ($serverId !== self::LEGACY_SERVER_ID) {
            throw new LogicException('Tenant database server routing is not available.');
        }

        $this->currentServerId();
    }

    /**
     * Compare one legacy connection with the credential-free endpoint.
     * Reject unsupported destination overrides and any difference. Arguments may
     * contain secrets; errors and argument-bearing traces must not expose them.
     *
     * @param array<string, mixed> $expected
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
```

## Replace `plugins/islamdev/core/database/migrations/central/2026_11_22_000031_add_server_assignment_to_tenants_table.php` completely

```php
<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use IslamDev\Core\Tenancy\Services\TenantServerAssignment;

return new class extends Migration
{
    protected $connection = 'central';

    /**
     * Record the historical destination without touching tenant databases.
     * Requires PostgreSQL and a matching configured primary endpoint. Backfills
     * only the new column; preserves credentials, IDs, domains and timestamps.
     * Laravel runs this schema/data change inside a PostgreSQL transaction.
     *
     * Steps: validate the old destination; add nullable assignment; backfill it;
     * require a valid explicit ID; install protection against later reassignment.
     */
    public function up(): void
    {
        $serverId = app(TenantServerAssignment::class)->currentServerId();
        $central = DB::connection('central');

        Schema::connection('central')->table('tenants', function (Blueprint $table): void {
            $table->string('server_id', 63)->nullable();
        });

        $central->table('tenants')->update(['server_id' => $serverId]);
        $central->statement('ALTER TABLE public.tenants ALTER COLUMN server_id SET NOT NULL');
        $central->statement(<<<'SQL'
            ALTER TABLE public.tenants ADD CONSTRAINT tenants_server_id_format_check
            CHECK (server_id ~ '^[a-z][a-z0-9_-]{0,62}$')
            SQL);
        $central->unprepared(<<<'SQL'
            CREATE FUNCTION public.cf_prevent_tenant_server_reassignment()
            RETURNS trigger
            LANGUAGE plpgsql
            AS $function$
            BEGIN
                IF NEW.server_id IS DISTINCT FROM OLD.server_id THEN
                    RAISE EXCEPTION 'Tenant database server assignment cannot be changed.'
                        USING ERRCODE = '23514';
                END IF;
                RETURN NEW;
            END;
            $function$;
            CREATE TRIGGER tenants_prevent_server_reassignment
            BEFORE UPDATE ON public.tenants
            FOR EACH ROW EXECUTE FUNCTION public.cf_prevent_tenant_server_reassignment();
            SQL);
    }

    /**
     * Remove the assignment and its protections; tenant databases stay untouched.
     * This destroys placement metadata. Use only for isolated checks or a planned
     * rollback while traffic/workers are stopped; prefer a forward fix after deployment.
     */
    public function down(): void
    {
        DB::connection('central')->unprepared(<<<'SQL'
            DROP TRIGGER tenants_prevent_server_reassignment ON public.tenants;
            DROP FUNCTION public.cf_prevent_tenant_server_reassignment();
            ALTER TABLE public.tenants DROP CONSTRAINT tenants_server_id_format_check;
            SQL);

        Schema::connection('central')->table('tenants', function (Blueprint $table): void {
            $table->dropColumn('server_id');
        });
    }
};
```

## Replace `plugins/islamdev/core/src/Tenancy/Models/Tenant.php` completely

```php
<?php

namespace IslamDev\Core\Tenancy\Models;

use Illuminate\Database\Eloquent\Attributes\Hidden;
use IslamDev\Core\Tenancy\Services\TenantServerAssignment;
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
class Tenant extends BaseTenant implements TenantWithDatabase
{
    use HasDatabase {
        database as protected databaseConfiguration;
    }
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
     * Return the existing restricted-credential database configuration.
     * Requires placement that current routing can honor and all three credentials.
     * Refuses missing/unknown/non-primary placement before a tenant connection is made.
     * Does not move resources or merge administrator credentials into runtime settings.
     */
    public function database(): DatabaseConfig
    {
        app(TenantServerAssignment::class)->assertCurrentServer($this->serverId());

        if (! in_array($this->getInternal('db_connection'), [null, 'central'], true)) {
            throw new LogicException('Tenant database connection override is not supported.');
        }

        foreach (['tenancy_db_name', 'tenancy_db_username', 'tenancy_db_password'] as $key) {
            if (! is_string($this->getAttribute($key)) || $this->getAttribute($key) === '') {
                throw new LogicException("Database configuration for {$key} is not set.");
            }
        }

        return $this->databaseConfiguration();
    }
}
```

## Replace `plugins/islamdev/core/src/Tenancy/Services/TenantProvisioner.php` completely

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

class TenantProvisioner {
    private bool $running = false;

    private bool $registrationStarted = false;

    private ?string $tenantId = null;

    private ?string $serverId = null;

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

    /**
     * Keep the required migration-path resolver for later tenant checks and setup.
     * Receives the resolver; does not connect to a database or provision a tenant.
     */
    public function __construct(
        private TenantMigrationPaths $migrationPaths,
        private TenantServerAssignment $assignments,
    ) {
    }

    /**
     * Create a tenant, or return its existing registration after checking its health.
     * Callers must decide whether the person requesting this operation is allowed to use it.
     *
     * Input: label is required, for example "acme". Use 1–63 lowercase letters,
     * digits, or internal hyphens. Reserved labels such as "admin" are rejected.
     * Conditions: requires central context, no existing central transaction, and
     * administrator credentials. Rejects another active call on this same instance.
     * Different processes using this service wait for the same label's lock.
     * Separate instances must not overlap within the same application's tenancy state.
     *
     * Output: a result object, conceptually
     * {"tenantId":"550e8400-e29b-41d4-a716-446655440000","database":"cf_t_550e8400e29b41d4a716446655440000","created":true}.
     * New tenants require a validated explicit primary assignment internally; this
     * entry point does not yet accept another server. Stored placement must resolve.
     * A healthy same-label retry returns the same identity with created=false.
     * Unhealthy existing registrations are refused without repair. Entry rejections
     * leave caller context alone. Later failures stop with a safe phase/message and
     * optional cleanup warning; no underlying database exception is attached.
     * A teardown error can report failure even after registration committed.
     *
     * Side effects: may create a login, database, extension, schema, tenant and domain.
     * Attempts to remove failed attempt-owned resources, restore central context,
     * close administrator connections and release the lock. Cleanup or restoration
     * can fail; warnings require inspection. This is not recovery after process death.
     *
     * Steps:
     * 1. IF already running, or input/context is invalid, STOP with an error.
     * 2. Clear old attempt state and mark this instance busy.
     * 3. Try provisioning; remember the original phase IF it fails.
     * 4. Attempt every final cleanup and connection-restoration boundary.
     * 5. IF provisioning failed, report that phase; OTHERWISE report any teardown failure.
     * 6. Return the result only when those operations succeed; always clear the busy flag.
     *
     * @throws TenantProvisioningFailed If entry, provisioning or final teardown fails.
     */
    public function provision(string $label): TenantProvisioningResult {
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

    /**
     * Prepare a healthy tenant while holding the requested label's lock.
     *
     * Input: required, already validated label, such as "acme". The caller must have
     * reset attempt state and established central context. Configuration, existing
     * registrations, database permissions and eligible migrations affect success.
     * Output: tenant ID, database name and created=true for new work, or created=false
     * for a healthy existing tenant. Errors propagate for the caller to sanitize.
     * Side effects: acquires the lock, creates resources and may save registration.
     * The outer caller owns final cleanup, connection closure and lock release.
     *
     * Steps:
     * 1. Validate configuration, lock the label and connect as administrator.
     * 2. IF a registration exists, check its health and return it without rebuilding.
     * 3. Prepare credentials; create the login and database; restrict database access.
     * 4. Prepare the database's administrator connection and vector extension.
     * 5. Run eligible migrations, check health and save the tenant/domain together.
     * 6. Return the new tenant's identity; STOP at the first error and retain its phase.
     */
    private function provisionFromCentral(string $label): TenantProvisioningResult {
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
     * Attempt every final cleanup boundary, even when an earlier boundary fails.
     *
     * Inputs: label is the current required lock label; failed says whether the main
     * operation threw. Attempt ownership and registration state control deletion.
     * Output: the first teardown phase that throws, or null if none throws. Resource
     * cleanup can instead record a warning without throwing; null does not prove
     * that all resources were removed. This method catches individual step errors.
     * Side effects: may remove attempt-owned resources, change connection context,
     * close connections, release the lock and append safe warnings.
     *
     * Steps:
     * 1. Try restoring central context and closing the tenant administrator connection.
     * 2. IF the main operation failed, attempt removal of its unregistered resources.
     * 3. Try closing administrator connections, then releasing the label lock.
     * 4. FOR EACH step that throws, retain the first failure phase and append a warning.
     * 5. Return that phase, or null; no failed step prevents trying the remaining steps.
     */
    private function finishAttempt(string $label, bool $failed): ?string {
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

    /**
     * Append the required safe message to this attempt's cleanup warning.
     * Keeps any earlier warning, separated by a space. Returns nothing.
     */
    private function warn(string $message): void {
        $this->cleanupWarning = $this->cleanupWarning === null
            ? $message
            : $this->cleanupWarning . ' ' . $message;
    }

    /**
     * Check that the required label is suitable for tenant provisioning.
     *
     * Accepts "acme" or "acme-2"; rejects "Acme", "-acme", and reserved "admin".
     * Returns nothing when the entire label matches the allowed 1–63 character format.
     * Otherwise stops with an input-validation error. Does not normalize the label
     * or change stored data.
     */
    private function validateSubdomain(string $label): void {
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

    /**
     * Reject a call that is already using a tenant or a central transaction.
     *
     * Reads current tenancy and connection state; receives no arguments.
     * Returns nothing only when tenancy is inactive, the default connection is
     * exactly central and Laravel reports no central transaction. Otherwise stops
     * with a central-context error. Does not end tenancy or roll back the caller's work.
     *
     * Steps:
     * 1. IF tenancy is active or the default connection is not central, STOP with an error.
     * 2. IF Laravel reports an active central transaction, STOP with an error.
     */
    private function validateCentralContext(): void {
        if (tenancy()->initialized || DB::getDefaultConnection() !== 'central') {
            throw new TenantProvisioningFailed('central context', 'Run this command from central context.');
        }

        if (DB::connection('central')->transactionLevel() !== 0) {
            throw new TenantProvisioningFailed('central context', 'Provision tenants outside an existing central transaction.');
        }
    }

    /**
     * Clear this instance's previous resource names, ownership flags and warnings.
     * Receives no arguments and returns nothing. Resets the phase to configuration;
     * does not delete resources, release locks or change the separate busy flag.
     * The caller must have finished the previous accepted attempt before resetting.
     */
    private function resetState(): void {
        $this->registrationStarted = false;
        $this->tenantId = null;
        $this->serverId = null;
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

    /**
     * Require administrator credentials and the validated historical placement.
     * Reads loaded configuration and records the explicit primary ID for new work.
     * A mismatched endpoint, invalid registry or URL override stops before resources
     * are created. Does not connect, route another server or change configuration.
     */
    private function validateConfiguration(): void {
        if (
            blank(config('database.connections.provisioning.password'))
            || filled(config('database.connections.central.url'))
        ) {
            throw new RuntimeException(
                'Administrator password required; central DB_URL must be empty.'
            );
        }

        $this->serverId = $this->assignments->currentServerId();
    }

    /**
     * Wait until this attempt can exclusively handle the required label, such as "acme".
     *
     * Requires a working central PostgreSQL connection. Another process holding the
     * same advisory lock makes this call wait; no timeout is set here. Hash collisions
     * can also make different labels wait for one another.
     * Returns nothing on acquisition; connection or query errors propagate.
     * Side effects: retains the central database session and marks its lock as held.
     * Only cooperating callers using the same lock convention are coordinated.
     *
     * Steps:
     * 1. Obtain and retain the central database session.
     * 2. Wait for the provisioning lock associated with this label.
     * 3. Mark the lock as held only after the request succeeds.
     */
    private function acquireLock(string $label): void {
        $this->lock = DB::connection('central')->getPdo();

        $statement = $this->lock->prepare(
            'SELECT pg_advisory_lock(73401, hashtext(?))'
        );

        $statement->execute([$label]);
        $this->locked = true;
    }

    /**
     * Release this attempt's label lock through the session that acquired it.
     *
     * Input: required label originally locked by this attempt. If no lock/session is
     * recorded, there is nothing to release. Returns nothing on success; failed unlock
     * or connection operations propagate an error. On unlock failure, attempts to
     * purge the central connection. Always clears this instance's lock flag/reference;
     * that alone does not prove release if another reference keeps the session alive.
     *
     * Steps:
     * 1. IF a held lock and its session are recorded, request unlock for this label.
     * 2. IF unlock fails or reports no held lock, try closing central and STOP with an error.
     * 3. Always clear the local lock flag and session reference.
     */
    private function releaseLock(string $label): void {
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

    /**
     * Open and retain the configured provisioning administrator's database session.
     * Receives no arguments and returns nothing. Missing credentials, an unreachable
     * server or rejected login stops the operation with an error.
     */
    private function connectAdministrator(): void {
        $this->admin = DB::connection('provisioning')->getPdo();
    }

    /**
     * Find a tenant by the required label and refuse unhealthy registrations.
     *
     * Input: label, such as "acme". Requires central registry access and the current
     * administrator session. Missing domain returns null, permitting new provisioning.
     * An existing domain must belong to a Core tenant that passes health checks;
     * otherwise errors propagate. Returns the existing tenant when healthy.
     * Side effects: health checks temporarily switch tenant context and attempt
     * central restoration. Does not repair or save the existing registration.
     *
     * Steps:
     * 1. Look up the domain label; IF absent, return null.
     * 2. IF its tenant entry is missing or has an unexpected type, STOP with an error.
     * 3. Check the tenant's health and return it only when the checks succeed.
     */
    private function existingHealthyTenant(string $label): ?Tenant {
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

    /**
     * Prepare a new tenant identity and credentials without saving them.
     *
     * Receives no arguments. Requires validated placement, a UUID generator and
     * secure random bytes; failures propagate. Returns an unsaved tenant with its
     * explicit server ID, database name, login name and password. Records the identity and names in this attempt, but creates
     * no database resources and sets no ownership flags.
     *
     * Steps:
     * 1. Require explicit placement; generate a tenant UUID and remember it.
     * 2. Derive database and login names from that UUID.
     * 3. Generate a random password and return the unsaved tenant carrying those values.
     */
    private function prepareTenant(): Tenant {
        $tenant = new Tenant;
        $tenant->server_id = $this->assignments->validate($this->serverId);
        $tenant->id = (string) Str::uuid();
        $this->tenantId = $tenant->id;

        $suffix = str_replace('-', '', $tenant->id);

        $this->database = 'cf_t_' . $suffix;
        $this->role = 'cf_u_' . $suffix;

        $tenant->tenancy_db_name = $this->database;
        $tenant->tenancy_db_username = $this->role;
        $tenant->tenancy_db_password = bin2hex(random_bytes(32));

        return $tenant;
    }

    /**
     * Create this attempt's restricted PostgreSQL login.
     *
     * Input: required prepared tenant carrying its password. Requires the attempt's
     * role name and administrator session. A conflicting existing role or insufficient
     * administrator permissions stops creation with an error. Returns nothing.
     * Side effects: creates a login without elevated server capabilities; marks it
     * attempt-owned only after the CREATE statement returns successfully. A lost
     * success acknowledgement can leave a login without a confirmed ownership flag.
     *
     * Steps:
     * 1. Validate the generated role name and quote the password.
     * 2. Create the restricted login; IF creation fails, STOP without claiming ownership.
     * 3. Record successful creation so failure cleanup may remove this login.
     */
    private function createRole(Tenant $tenant): void {
        $this->admin->exec(
            'CREATE ROLE ' . $this->identifier($this->role)
                . ' LOGIN NOSUPERUSER NOCREATEDB NOCREATEROLE NOREPLICATION NOBYPASSRLS PASSWORD '
                . $this->admin->quote($tenant->tenancy_db_password)
        );

        $this->roleCreated = true;
    }

    /**
     * Create a UTF-8 database owned by this attempt's tenant login.
     *
     * Receives no arguments; uses the prepared database/role names and administrator
     * session. Existing names, missing roles or denied permissions cause an error.
     * Returns nothing. Creates the database from template0 and records ownership
     * only after CREATE succeeds. A lost acknowledgement leaves ownership uncertain.
     *
     * Steps:
     * 1. Validate the generated database and owner names.
     * 2. Create the database; IF creation fails, STOP without claiming ownership.
     * 3. Record that this attempt created the database.
     */
    private function createDatabase(): void {
        $this->admin->exec(
            'CREATE DATABASE ' . $this->identifier($this->database)
                . ' OWNER ' . $this->identifier($this->role)
                . " TEMPLATE template0 ENCODING 'UTF8'"
        );

        $this->databaseCreated = true;
    }

    /**
     * Remove database privileges granted to PostgreSQL's general PUBLIC role.
     * Uses this attempt's database name and administrator session; receives no arguments.
     * Returns nothing. Invalid names, missing database or denied permission causes an
     * error. Changes database access; does not change individual table permissions.
     */
    private function restrictDatabaseAccess(): void {
        $this->admin->exec(
            'REVOKE ALL ON DATABASE ' . $this->identifier($this->database)
                . ' FROM PUBLIC'
        );
    }

    /**
     * Point the temporary administrator connection at this attempt's tenant database.
     * Receives no arguments; requires prepared database and provisioning configuration.
     * Returns nothing. Updates application connection configuration and purges any old
     * connection under that name so later access uses the new target. Purge errors
     * propagate; this method does not itself open the replacement connection.
     */
    private function configureTenantAdministratorConnection(): void {
        config([
            'database.connections.provisioning_tenant' => array_replace(
                config('database.connections.provisioning'),
                ['database' => $this->database],
            ),
        ]);

        DB::purge('provisioning_tenant');
    }

    /**
     * Prepare the tenant database's public schema and vector support.
     *
     * Receives no arguments. Requires its configured administrator connection and
     * permission to change schema privileges and install the available vector extension.
     * Returns nothing on success; connection or setup errors propagate.
     * Side effects: revokes PUBLIC schema creation, enables vector if absent, and
     * purges the temporary connection after successful setup. Earlier changes may
     * remain if a later statement fails; outer provisioning owns failure cleanup.
     *
     * Steps:
     * 1. Open the tenant database's temporary administrator connection.
     * 2. Revoke public schema creation and enable the vector extension if absent.
     * 3. Close the temporary connection after both statements succeed.
     */
    private function enableVector(): void {
        $setup = DB::connection('provisioning_tenant');

        $setup->statement('REVOKE CREATE ON SCHEMA public FROM PUBLIC');
        $setup->statement('CREATE EXTENSION IF NOT EXISTS vector');

        DB::purge('provisioning_tenant');
    }

    /**
     * Apply the migrations eligible for a prepared tenant, including an unsaved one.
     *
     * Input: required tenant with database credentials. Its connection, eligible
     * migration directories, migration history and migration code affect success.
     * Returns nothing when migration and central restoration succeed. Execution errors
     * propagate; if restoration also fails, preserve the original error and add a warning.
     * Side effects: initializes tenant context, may create migration history and change
     * schema/data, then attempts central restoration. Does not register tenant/domain.
     * These changes are not one transaction with central registration.
     *
     * Steps:
     * 1. Initialize the tenant and prepare a separate migration runner/history repository.
     * 2. Use the tenant connection; create migration history IF missing.
     * 3. Resolve eligible paths and execute their pending migrations.
     * 4. IF execution fails, try restoring central; warn on restoration failure and
     *    STOP with the original error.
     * 5. OTHERWISE restore central; let any restoration error propagate.
     */
    private function runTenantMigrations(Tenant $tenant): void {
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

    /**
     * Save the prepared tenant and its label together in the central registry.
     *
     * Inputs: required tenant with prepared credentials and required validated label.
     * Requires the expected central connection, no outer transaction, and successful
     * model/domain callbacks. Returns nothing after the transaction returns successfully.
     * Side effects: marks registration as started, saves tenant/domain and then marks
     * registration confirmed. Save failures normally roll back both records. A commit
     * or after-commit failure may leave records committed while confirmation stays false;
     * the outer cleanup must inspect the registry before deleting resources.
     *
     * Steps:
     * 1. Record that a registration attempt is starting.
     * 2. Save the tenant and create its domain inside the central transaction.
     * 3. Mark registration confirmed only after the transaction returns successfully.
     */
    private function registerTenant(Tenant $tenant, string $label): void {
        $this->registrationStarted = true;

        DB::connection('central')->transaction(function () use ($tenant, $label): void {
            $tenant->save();
            $tenant->createDomain($label);
        });

        $this->registered = true;
    }

    /**
     * Verify that a tenant's credentials, database and migration history are usable.
     *
     * Inputs: required tenant and administrator session used to inspect database rights.
     * Stored credentials, ownership, role capabilities, connectivity, vector support
     * and pending eligible migrations determine success. Returns nothing if all checks
     * and central restoration succeed; failures propagate without repairing the tenant.
     * Side effects: after preliminary checks, temporarily initializes tenant context and
     * attempts central restoration. If a tenant operation and restoration both fail,
     * keeps the original error and records a restoration warning.
     *
     * Steps:
     * 1. Validate the tenant's stored identity and connection names.
     * 2. Check database ownership and the login's restricted privileges.
     * 3. Initialize the tenant; test its actual login/vector operation and migration history.
     * 4. IF a tenant operation fails, try restoring central and STOP with that original error.
     * 5. OTHERWISE restore central; let any restoration error propagate.
     */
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
     * Check that stored connection names agree with the required tenant's UUID.
     *
     * Input: tenant carrying an ID and database credentials. Invalid UUID, missing
     * credentials or mismatched database/login names stops with an error.
     * Output: its full connection-settings array, including credentials; this is
     * internal data and must not be exposed as a public result. Does not test login
     * or change stored data.
     *
     * Steps:
     * 1. IF the tenant ID is not a UUID, STOP with an error.
     * 2. Obtain its connection settings and derive expected names from the ID.
     * 3. IF database or login differs, STOP; OTHERWISE return those settings.
     *
     * @return array<string, mixed> Internal database connection settings.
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

    /**
     * Check that the named tenant login owns the database with restricted privileges.
     *
     * Inputs: required administrator session, database name and login name.
     * Reads PostgreSQL's current ownership, role capabilities, public grants and role
     * memberships. Returns nothing only when one database/owner pair matches and
     * has login enabled, no listed elevated capabilities, no public database grants
     * and no inherited memberships. Otherwise stops with an error; query failures
     * also propagate. Does not repair permissions or audit every schema/table grant.
     *
     * Steps:
     * 1. Inspect the named database's owner, capabilities, grants and memberships.
     * 2. IF exactly one acceptable database/owner pair is not found, STOP with an error.
     */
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

    /**
     * Test the current tenant connection's login and vector calculation.
     * Input: required expected login name. The tenant connection must already be
     * configured and initialized. Returns nothing if PostgreSQL reports that login
     * and zero distance between identical vectors. Wrong login, missing vector support,
     * failed calculation or connection errors stop the check. Reads only; makes no repairs.
     */
    private function checkTenantConnection(string $username): void {
        $row = DB::connection('tenant')->selectOne(
            "SELECT current_user, '[1,2,3]'::vector <-> '[1,2,3]'::vector AS distance"
        );

        if ($row->current_user !== $username || (float) $row->distance !== 0.0) {
            throw new RuntimeException('Tenant connection health check failed.');
        }
    }

    /**
     * Refuse a tenant whose eligible migration files are not all recorded as applied.
     *
     * Input: required tenant used to resolve eligible directories. Requires an already
     * initialized tenant connection and migration-history table. Returns nothing if
     * all eligible migration names are recorded; missing history entries, invalid paths
     * or read failures stop with an error. Compares names, not changes within previously
     * applied files. Does not execute migrations or modify schema/history.
     *
     * Steps:
     * 1. Read applied migration names from the tenant database.
     * 2. Resolve eligible files and compare their names with recorded history.
     * 3. IF any eligible name is absent, STOP with a pending-migrations error.
     *
     * @throws RuntimeException If an eligible migration is not recorded as applied.
     */
    private function checkPendingMigrations(Tenant $tenant): void {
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

    /**
     * Remove only resources confirmed as created by this failed attempt.
     *
     * Receives no arguments; uses attempt ownership flags and retained database sessions.
     * Returns nothing. Known registration, no owned resources, a registry reference or
     * an uncertain registration outcome prevents deletion. Administrator unavailability
     * and cleanup failures add warnings rather than propagating those caught errors.
     * Side effects: may confirm registration from central records, drop the owned
     * database/login, clear successful deletion flags and append warnings. It does not
     * remove tenant/domain rows or recover unacknowledged CREATE operations.
     *
     * Steps:
     * 1. IF registered or neither resource is owned, STOP without deleting anything.
     * 2. IF registration was attempted, inspect the retained central session outside a
     *    transaction. IF inspection is uncertain, warn and preserve the resources.
     * 3. IF any registry row references this tenant ID, database or login, confirm
     *    registration, warn and STOP without deletion.
     * 4. IF administrator access is absent, warn and STOP.
     * 5. IF the database is owned, drop it and clear its flag; on failure, warn and STOP,
     *    preserving the login as well.
     * 6. IF the login is owned, drop it and clear its flag; on failure, keep the flag and warn.
     */
    private function removeUnregisteredResources(): void {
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
                $this->admin->exec('DROP DATABASE ' . $this->identifier($this->database));
                $this->databaseCreated = false;
            } catch (Throwable) {
                $this->warnOwnedResources('Cleanup incomplete.');

                return;
            }
        }

        if ($this->roleCreated) {
            try {
                $this->admin->exec('DROP ROLE ' . $this->identifier($this->role));
                $this->roleCreated = false;
            } catch (Throwable) {
                $this->warnOwnedResources('Cleanup incomplete.');
            }
        }
    }

    /**
     * Add an inspection warning naming only resources still marked attempt-owned.
     * Input: required safe reason, such as "Cleanup incomplete.". Remaining database
     * and login flags determine the names included; callers supply at least one owned
     * resource. Returns nothing and appends to cleanupWarning without deleting anything.
     */
    private function warnOwnedResources(string $reason): void {
        $resources = [];

        if ($this->databaseCreated) {
            $resources[] = 'database ' . $this->database;
        }

        if ($this->roleCreated) {
            $resources[] = 'role ' . $this->role;
        }

        $this->warn($reason . ' Inspect ' . implode(' and ', $resources) . '; do not delete unrelated resources.');
    }

    /**
     * Attempt to end tenant context and restore the central default connection.
     *
     * Receives no arguments and returns nothing on success. Tenant lifecycle callbacks
     * or connection cleanup can throw. Always attempts tenant-connection purge and
     * central-default selection, even when an earlier action fails. A later cleanup
     * error may replace an earlier error; central default alone does not prove all
     * tenancy state was restored. Does not release the provisioning label lock.
     *
     * Steps:
     * 1. Try ending tenancy through its lifecycle callbacks.
     * 2. Even on failure, try closing the tenant connection.
     * 3. Even on failure there, select central as the default connection.
     */
    private function restoreCentral(): void {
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

    /**
     * Attempt to close both provisioning administrator connections.
     * Receives no arguments and returns nothing on success. Always attempts both
     * purges and clears the retained administrator reference, even if a purge throws.
     * Cleanup errors propagate; a later purge error can replace an earlier one.
     * Does not clear the temporary connection configuration or release the label lock.
     */
    private function closeAdministratorConnections(): void {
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

    /**
     * Return a quoted PostgreSQL name only when it matches the generated format.
     * Input: required value beginning cf_t_ or cf_u_, followed by exactly 32 lowercase
     * hexadecimal characters. Returns the name wrapped in double quotes, or stops
     * with an error if the format is invalid. Does not quote arbitrary SQL values.
     */
    private function identifier(string $value): string {
        if (! preg_match('/\Acf_[tu]_[a-f0-9]{32}\z/', $value)) {
            throw new RuntimeException('Unexpected database identifier.');
        }

        return '"' . $value . '"';
    }
}
```

## Keep existing regression fixtures compatible

These are fixture maintenance changes needed by the new required column, not Step 32's dedicated behavior tests. Preserve the frozen `BeforeCore` migration/queue fixtures. `CentralMigrationProbe::MIGRATIONS` remains the historical seven-file list. The boot fixture distinguishes that history from the current eight-file schema and permits only the intentional placement addition when comparing upgrade snapshots. Two existing helper files are missing from the navigation map; add their entries within this change.

## Replace `plugins/islamdev/core/tests/Helpers/ProvisioningProbe.php` completely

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
        $tenant->server_id = 'primary';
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

## Replace `plugins/islamdev/core/tests/Helpers/central-migration-boot.php` completely

```php
<?php

declare(strict_types=1);

use App\Models\User;
use Illuminate\Contracts\Console\Kernel;
use Illuminate\Database\Events\MigrationStarted;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Schema;
use IslamDev\Core\CoreServiceProvider;
use IslamDev\Core\Tenancy\Models\Tenant;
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
        ...(Schema::connection('central')->hasColumn('tenants', 'server_id') ? ['server_id' => 'primary'] : []),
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

$placementMigration = '2026_11_22_000031_add_server_assignment_to_tenants_table';
$expectedMigrations = $mode === 'upgrade'
    ? CentralMigrationProbe::MIGRATIONS
    : [...CentralMigrationProbe::MIGRATIONS, $placementMigration];
Assert::assertSame($expectedMigrations, DB::connection('central')->table('migrations')->orderBy('migration')->pluck('migration')->all());
Assert::assertSame($expectedMigrations, array_column($started, 'name'));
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
        Assert::assertSame([$placementMigration], array_column($started, 'name'));
        Assert::assertSame('up', $started[0]['method']);
        Assert::assertSame(realpath(CoreServiceProvider::centralMigrationPath()), dirname($started[0]['file']));
        Assert::assertSame('primary', DB::connection('central')->table('tenants')->where('id', 'pre-core-tenant')->value('server_id'));
        $history = DB::connection('central')->table('migrations')->where('migration', $placementMigration)->get();
        Assert::assertCount(1, $history);
        Assert::assertSame(2, (int) $history[0]->batch);
        $after = core16Snapshot('central');
        $historical = $after;
        $historical['columns']['tenants'] = array_values(array_filter(
            $historical['columns']['tenants'], fn (string $column): bool => $column !== 'server_id',
        ));
        foreach ($historical['rows']['tenants'] as &$row) {
            Assert::assertSame('primary', $row['server_id']);
            unset($row['server_id']);
        }
        unset($row);
        $historical['rows']['migrations'] = array_values(array_filter(
            $historical['rows']['migrations'], fn (array $row): bool => $row['migration'] !== $placementMigration,
        ));
        Assert::assertSame($before, $historical, 'Historical schema/data changed beyond the placement addition.');
        $started = [];
        core16Migrate();
        Assert::assertSame([], $started);
        Assert::assertSame($after, core16Snapshot('central'));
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

## Maintain `CODEBASE_MAP.json`

After applying the files, update only affected entries, preserving unrelated content. This guide does not edit the map. Add the new migration with its central/backfill/format/immutability responsibility and anonymous `up(): void` / `down(): void` methods. Add `TenantServerAssignment` with its namespace, final modifier, `LEGACY_SERVER_ID` constant, promoted private `TenantDatabaseServerResolver $servers`, and the signatures shown above: public constructor, public `validate(mixed $serverId): string`, public `currentServerId(): string`, public `assertCurrentServer(string $serverId): void`, private `assertEndpoint(mixed $actual, array $expected): void`.

Update Tenant's summary to include explicit placement, no fallback and required restricted credentials; add protected static `booted(): void` and public `serverId(): string`. Update TenantProvisioner's summary for explicit historical placement, add private `?string $serverId`, promoted private `TenantServerAssignment $assignments`, and the constructor parameter. Keep its public provision signature unchanged. Update ProvisioningProbe's `reserve()` summary for explicit primary placement; its signatures remain unchanged.

The existing map has no entries for `plugins/islamdev/core/tests/Helpers/CentralMigrationProbe.php` or `plugins/islamdev/core/tests/Helpers/central-migration-boot.php`. Add concise responsibility entries for the isolated historical/current migration probe and its subprocess compatibility checks; the class file is unchanged. Do not modify frozen fixture entries or claim multi-server routing is implemented. Verify these entries against source rather than copying a completion status.

Validate the entire map after editing:

```bash
python3 - <<'PYMAP'
import json
from pathlib import Path, PurePosixPath

def unique_object(pairs):
    result = {}
    for key, value in pairs:
        if key in result:
            raise ValueError(f'Duplicate JSON key: {key}')
        result[key] = value
    return result

root = Path.cwd()
data = json.loads((root / 'CODEBASE_MAP.json').read_text(), object_pairs_hook=unique_object)
assert isinstance(data, dict)
for name, metadata in data.items():
    path = PurePosixPath(name)
    assert name and not path.is_absolute() and chr(92) not in name
    assert '..' not in path.parts and str(path) == name
    assert (root / name).is_file(), name
    assert isinstance(metadata, dict), name
print('PASS: map JSON, unique relative file keys, existing paths and metadata objects')
PYMAP
```

## Format and inspect

Do not add new dedicated tests in this implementation output. The two helper replacements keep previously accepted regression checks meaningful with a new central migration; Step 32 adds new placement coverage. No dependencies, provider bindings, command signature, config files, infrastructure or historical migrations change.

```bash
vendor/bin/pint --dirty --format agent
php -l plugins/islamdev/core/src/Tenancy/Services/TenantServerAssignment.php
php -l plugins/islamdev/core/database/migrations/central/2026_11_22_000031_add_server_assignment_to_tenants_table.php
php -l plugins/islamdev/core/src/Tenancy/Models/Tenant.php
php -l plugins/islamdev/core/src/Tenancy/Services/TenantProvisioner.php
php -l plugins/islamdev/core/tests/Helpers/ProvisioningProbe.php
php -l plugins/islamdev/core/tests/Helpers/central-migration-boot.php
shasum -a 256 plugins/islamdev/core/tests/Fixtures/Queues/BeforeCore/LocalQueueProbe.php plugins/islamdev/core/tests/Fixtures/Queues/BeforeCore/QueueProbeJob.php
git diff --check
git status --short
```

Frozen queue hashes must remain `a51f9d47431bf32007557d7e5e21919845714f3bb3a450dc431ccee5c611173f` and `fd189756199b60f8f7859e982935ee09a8f822da96c0f33635a8df8a53b7a7e7`, respectively. Preserve and inspect any unrelated user/Pint changes; do not reset them. New PHP files may not appear in `git diff`, so inspect untracked additions as well.

## Temporary immediate acceptance check

Existing compatibility tests prove historical central data preservation but do not prove an actual tenant database survives placement backfill or that assignments cannot change. Use the following temporary **root `playground.php` only** until Step 32 supplies permanent coverage. It touches only disposable isolated test data. Its intentional `down()` removes assignment metadata only in that disposable project, then replays the migration over real tenant records/data. Never run this check on development or deployed data.

First create a byte-exact backup outside the repository. Keep the path printed by this command:

```bash
step31_backup="$(mktemp /tmp/crownfalcon-step31-playground.XXXXXX)"
cp -p playground.php "$step31_backup"
printf 'Playground backup: %s\n' "$step31_backup"
```

Temporarily replace `playground.php` completely with:

```php
<?php

declare(strict_types=1);

use Illuminate\Contracts\Console\Kernel;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use IslamDev\Core\Tenancy\Models\Tenant;
use IslamDev\Core\Tenancy\Services\TenantProvisioner;
use IslamDev\Core\Tenancy\Services\TenantServerAssignment;
use IslamDev\Core\Tests\Helpers\ProvisioningProbe;
use IslamDev\Core\Tests\Helpers\TenantFixtures;

require __DIR__.'/tests/bootstrap.php';
require __DIR__.'/vendor/autoload.php';

$app = require __DIR__.'/bootstrap/app.php';
$app->make(Kernel::class)->bootstrap();

/** Stop with safe text rather than printing rows, credentials or raw exceptions. */
function step31Require(bool $condition): void
{
    if (! $condition) {
        throw new RuntimeException('Step 31 acceptance condition failed.');
    }
}

/** Check one fixed Core error without attaching the original exception. */
function step31Reject(callable $operation, string $class, string $message): void
{
    $rejected = false;
    try {
        $operation();
    } catch (Throwable $exception) {
        $rejected = $exception instanceof $class
            && $exception->getMessage() === $message
            && $exception->getPrevious() === null;
    }
    step31Require($rejected);
}

$fixtures = new TenantFixtures;
$settings = config('tenant_servers');
$pdo = null;
$stage = 'setup';

try {
    try {
        step31Require(app()->environment('testing') && DB::getDefaultConnection() === 'central');
        step31Require(config('database.connections.central.database') === 'crownfalcon_test');
        step31Require(config('database.connections.central.host') === 'postgres');
        step31Require(config('database.connections.provisioning.host') === 'postgres');
        step31Require(config('database.connections.provisioning.database') === 'postgres');
        step31Require(config('database.connections.provisioning.username') === 'postgres');
        step31Require(! tenancy()->initialized);
        $label = ProvisioningProbe::label();
        $tenant = $fixtures->create($label);
        step31Require($tenant->serverId() === 'primary');
        $pdo = ProvisioningProbe::connect($tenant);
        $pdo->exec("CREATE TABLE step31_preservation (marker text NOT NULL); INSERT INTO step31_preservation VALUES ('keep-step31')");
        $central = DB::connection('central');
        $id = $tenant->id;
        $before = (array) $central->table('tenants')->where('id', $id)->first();
        unset($before['server_id']);
        $beforeHash = hash('sha256', serialize($before));
        $domains = hash('sha256', $central->table('domains')->where('tenant_id', $id)->get()->toJson());
        $oid = DB::connection('provisioning')->table('pg_database')->where('datname', $tenant->tenancy_db_name)->value('oid');
        $roleOid = DB::connection('provisioning')->table('pg_roles')->where('rolname', $tenant->tenancy_db_username)->value('oid');
        $history = $pdo->query('SELECT * FROM migrations ORDER BY id')->fetchAll(PDO::FETCH_ASSOC);

        $stage = 'upgrade';
        $migrationName = '2026_11_22_000031_add_server_assignment_to_tenants_table';
        $migration = require __DIR__.'/plugins/islamdev/core/database/migrations/central/'.$migrationName.'.php';
        $central->transaction(function () use ($central, $migration, $migrationName): void {
            $migration->down();
            step31Require($central->table('migrations')->where('migration', $migrationName)->delete() === 1);
        });
        step31Require(! Schema::connection('central')->hasColumn('tenants', 'server_id'));
        config([
            'tenant_servers.servers.secondary' => $settings['servers']['primary'],
            'tenant_servers.default' => 'secondary',
        ]);
        step31Require(Artisan::call('migrate', ['--database' => 'central', '--force' => true, '--no-interaction' => true]) === 0);
        $tenant = Tenant::query()->findOrFail($id);
        step31Require($tenant->serverId() === 'primary');
        $after = (array) $central->table('tenants')->where('id', $id)->first();
        unset($after['server_id']);
        step31Require(hash('sha256', serialize($after)) === $beforeHash);
        step31Require(hash('sha256', $central->table('domains')->where('tenant_id', $id)->get()->toJson()) === $domains);
        step31Require(DB::connection('provisioning')->table('pg_database')->where('datname', $tenant->tenancy_db_name)->value('oid') === $oid);
        step31Require(DB::connection('provisioning')->table('pg_roles')->where('rolname', $tenant->tenancy_db_username)->value('oid') === $roleOid);
        step31Require($pdo->query('SELECT marker FROM step31_preservation')->fetchColumn() === 'keep-step31');
        step31Require($pdo->query('SELECT * FROM migrations ORDER BY id')->fetchAll(PDO::FETCH_ASSOC) === $history);
        step31Require(Artisan::call('migrate', ['--database' => 'central', '--force' => true, '--no-interaction' => true]) === 0);
        step31Require(Tenant::query()->findOrFail($id)->serverId() === 'primary');

        $stage = 'assignment guards';
        step31Reject(
            fn () => (new Tenant)->save(),
            LogicException::class,
            'Tenant database server assignment is required.',
        );
        $tenant->server_id = 'secondary';
        step31Reject(
            fn () => $tenant->save(),
            LogicException::class,
            'Tenant database server assignment cannot be changed.',
        );
        $blocked = false;
        try {
            $central->table('tenants')->where('id', $id)->update(['server_id' => 'secondary']);
        } catch (QueryException $exception) {
            $blocked = ($exception->errorInfo[0] ?? null) === '23514';
        }
        step31Require($blocked);
        $tenant->refresh();
        step31Require($tenant->serverId() === 'primary');
        $tenant->data = [...($tenant->data ?? []), 'step31_probe' => true];
        $tenant->save();
        step31Require($tenant->fresh()->serverId() === 'primary');
        step31Reject(
            fn () => app(TenantServerAssignment::class)->assertCurrentServer('secondary'),
            LogicException::class,
            'Tenant database server routing is not available.',
        );
        $registry = config('tenant_servers.servers');
        unset($registry['primary']);
        config(['tenant_servers.servers' => $registry]);
        step31Reject(
            fn () => $tenant->database(),
            InvalidArgumentException::class,
            'Tenant database server is not configured.',
        );
        config(['tenant_servers' => $settings]);
        $retry = app(TenantProvisioner::class)->provision($label);
        step31Require(! $retry->created && $retry->tenantId === $id);
        step31Require($pdo->query('SELECT marker FROM step31_preservation')->fetchColumn() === 'keep-step31');
        step31Require(! tenancy()->initialized && DB::getDefaultConnection() === 'central');
    } finally {
        config(['tenant_servers' => $settings]);
        $pdo = null;
        $fixtures->cleanup();
    }
} catch (Throwable) {
    fwrite(STDERR, "FAIL: Step 31 acceptance during {$stage}; inspect only the disposable project.\n");
    exit(1);
}

echo "PASS: explicit placement, deterministic backfill, identity/data preservation, immutable assignments and no fallback\n";
```

The check emits one safe PASS line and exits zero. It never dumps exception traces/configuration/rows. It proves a real tenant database/login retain their identities and stored contents through metadata upgrade; it does not prove two-server routing or replace Step 32. If interrupted during its intentional downgrade, discard only its disposable project rather than trying to use it for later tests.

## Run isolated serial checks and restore the playground

Use the same shell in which `step31_backup` was created. Save the temporary playground first, then run this entire block. The trap restores exact original bytes on success/failure and refreshes an existing copied playground before teardown. No tests run against development data. Do not reuse prior copied-source projects.

```bash
bash -s -- "$step31_backup" <<'BASH'
set -euo pipefail
backup=${1:?Missing playground backup}
test -f "$backup"
step31_project="crownfalcon-step31-$(date +%s)-$$"
compose() {
    docker compose -p "${step31_project:?}" -f docker-compose.testing.yaml "$@"
}
cleanup() {
    result=$?
    trap - EXIT
    cp -p "$backup" playground.php || result=1
    cmp -s "$backup" playground.php || result=1
    if app_id=$(compose ps -q app); then
        if [ -n "$app_id" ]; then
            compose cp playground.php app:/var/www/html/playground.php || result=1
        fi
    else
        result=1
    fi
    if [ "$result" -eq 0 ]; then
        compose down --volumes --remove-orphans || result=1
    else
        compose down --remove-orphans || true
        printf 'Retained isolated project %s; remove its volumes only after diagnosis:\n' "$step31_project" >&2
        printf 'docker compose -p %s -f docker-compose.testing.yaml down --volumes --remove-orphans\n' "$step31_project" >&2
    fi
    if cmp -s "$backup" playground.php; then
        rm -f "$backup"
    else
        printf 'Restore playground manually from %s before proceeding.\n' "$backup" >&2
    fi
    exit "$result"
}
trap cleanup EXIT
printf 'Disposable project %s\n' "$step31_project"
npm ci
npm run build
compose config --quiet
compose up --build -d --wait --wait-timeout 240 app nginx worker-central worker-tenant
compose run --rm tests php playground.php < /dev/null

# Restore original source before the focused regressions.
cp -p "$backup" playground.php
cmp -s "$backup" playground.php
compose cp playground.php app:/var/www/html/playground.php
compose run --rm tests vendor/bin/pest --compact --fail-on-skipped \
    plugins/islamdev/core/tests/Feature/Tenancy/CentralMigrationCompatibilityTest.php \
    plugins/islamdev/core/tests/Feature/Tenancy/Provisioning < /dev/null
compose run --rm tests vendor/bin/pest --compact --fail-on-skipped \
    plugins/islamdev/core/tests/Feature/Tenancy/Platform/ConfigurationContractTest.php \
    plugins/islamdev/core/tests/Feature/Tenancy/Platform/TenantDatabaseServerResolverTest.php \
    plugins/islamdev/core/tests/Feature/Tenancy/Platform/TenantDatabaseServerConfigurationCacheTest.php \
    plugins/islamdev/core/tests/Feature/Tenancy/TenantMigrationScopeTest.php \
    plugins/islamdev/core/tests/Feature/Tenancy/Queues/QueueOwnershipTest.php < /dev/null
BASH
```

Expect zero skips, no failures, and the acceptance PASS line. Record actual totals. The backup is deleted only after successful restoration; keep it if restoration fails. The trap stops containers on check failure and retains isolated volumes for diagnosis. Once diagnosed, remove only the printed project with its exact `down --volumes --remove-orphans` command. New attempts must use a fresh project. Never use a development project name or generic volume pruning.

After focused checks pass and the playground is restored, run the complete suite/infrastructure check:

```bash
bash tests/Support/check-infrastructure.sh --skip-build
git diff --check
git status --short
```

The script owns another unique disposable project, refreshes copied source, runs lifecycle checks and `php artisan test --compact --fail-on-skipped`, then cleans on success. On failure follow its printed cleanup instructions. Do not append `--no-interaction` to Pest/test commands. No frontend behavior changes, but the existing build prerequisite remains necessary for infrastructure checks.

## Deployment and failure handling

The checks above are instructions, not passing evidence. Do not apply this guide's temporary downgrade probe to the development stack. For an actual existing deployment, first back up central data and keep the original PostgreSQL endpoint/configuration. Stop web traffic, workers and tenant provisioning callers; apply all code and run the normal central migration in that deployment environment:

```bash
php artisan migrate --database=central --force --no-interaction
```

That command is the eventual deployment command, not part of isolated verification and not an instruction to run it on the host now. Resume callers only after migration succeeds with the matching code/configuration. Never use `migrate:fresh` or tenant recreation to repair a failed backfill. PostgreSQL migration failure rolls back schema/backfill/trigger changes; preserve evidence and fix configuration instead of assigning another ID. An already-recorded migration is a no-op on the next migrate call. A failure after migration commit but before recording history requires operator inspection, not blindly rerunning `up()` or hiding collisions with `IF NOT EXISTS`.

Bulk SQL bypasses model configuration validation, but cannot change an existing ID while the trigger is active. New raw inserts remain responsible for configured membership; use Core's provisioning path. Raw database exceptions may include SQL/bindings: never expose them in responses/log dumps during checks; the service retains its safe failure wrapper. No automatic fallback, endpoint relocation, DNS verification, crash recovery or production provisioning UI is introduced.

## Completion criteria and review handoff

Provide the tracked diff **and every untracked new file**, map diff and `git status --short`. Include the temporary acceptance PASS/exit status, focused and complete serial output with actual test/assertion/skip totals, build/Pint/syntax/whitespace results, frozen hashes, exact playground restoration and disposable-project cleanup confirmation. Do not send credentials, raw configuration, cached PHP or registry snapshots.

Review must confirm: primary backfill is independent of the mutable default; the upgrade preserves tenant IDs/credentials/domains/database/login identities and tenant contents; every new provisioning attempt carries explicit placement; saved assignments cannot be changed through normal, quiet or bulk writes; removed assignments fail without fallback; existing retry/cleanup/migration/isolation behavior stays intact. Changes to copied historical comparison helpers must account only for the intentional new migration/column, preserving all other comparisons.

Keep Step 31 uncompleted and tracking documents unchanged until the applied diff and these results are accepted. Then request Step 32; do not generate or apply future steps from this document.
