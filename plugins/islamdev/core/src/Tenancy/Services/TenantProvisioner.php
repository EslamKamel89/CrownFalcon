<?php

namespace IslamDev\Core\Tenancy\Services;

use Illuminate\Database\Connection;
use Illuminate\Database\Migrations\Migrator;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use IslamDev\Core\Tenancy\Models\Tenant;
use PDO;
use RuntimeException;
use SensitiveParameter;
use Stancl\Tenancy\Database\Models\Domain;
use Throwable;

class TenantProvisioner
{
    private const string ADMIN = 'provisioning_admin';

    private const string SETUP = 'provisioning_tenant';

    private const string RESTRICTED = 'provisioning_restricted';

    /** @var array<string, true> */
    private array $connections = [];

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
     * Inject the migration-path and server resolvers without opening connections.
     */
    public function __construct(
        private TenantMigrationPaths $migrationPaths,
        private TenantDatabaseServerResolver $servers,
    ) {}

    /**
     * Create a tenant, or return its existing registration after checking its health.
     * Callers must decide whether the person requesting this operation is allowed to use it.
     *
     * Input: label is required, for example "acme". Use 1–63 lowercase letters,
     * digits, or internal hyphens. Reserved labels such as "admin" are rejected.
     * Conditions: requires central context, no existing central transaction, and
     * administrator credentials. Rejects another active call on this same instance.
     * Different processes using this service wait for the same label's lock.
     * Separate instances must not overlap within the same application process.
     *
     * Output: a result object, conceptually
     * {"tenantId":"550e8400-e29b-41d4-a716-446655440000","database":"cf_t_550e8400e29b41d4a716446655440000","created":true}.
     * New tenants use the explicit server ID or configured default. Existing tenants
     * use stored placement and reject conflicting explicit selections.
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
    public function provision(string $label, #[SensitiveParameter] ?string $serverId = null): TenantProvisioningResult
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
                $result = $this->provisionFromCentral($label, $serverId);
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
     * Resolve placement after the locked central lookup, then provision or verify it.
     * The outer attempt owns cleanup and lock release.
     */
    private function provisionFromCentral(string $label, #[SensitiveParameter] ?string $requestedServerId): TenantProvisioningResult
    {
        $this->phase = 'label lock';
        $this->acquireLock($label);

        $this->phase = 'existing tenant lookup';
        $existing = $this->findExistingTenant($label);

        $this->phase = 'configuration';
        $storedServerId = $existing?->serverId();

        if ($storedServerId !== null && $requestedServerId !== null && $requestedServerId !== $storedServerId) {
            $this->phase = 'server assignment';

            throw new RuntimeException('Requested server conflicts with stored placement.');
        }

        $server = $this->servers->resolve($storedServerId ?? $requestedServerId);
        $this->serverId = $server['id'];

        if ($existing !== null) {
            return $this->reuseExisting($existing, $server['administrator']);
        }

        $this->phase = 'administrator connection';
        $this->admin = $this->openConnection(self::ADMIN, $server['administrator'])->getPdo();

        $this->phase = 'resource preparation';
        $tenant = $this->prepareTenant();

        $this->phase = 'role creation';
        $this->createRole($tenant);

        $this->phase = 'database creation';
        $this->createDatabase();
        $this->restrictDatabaseAccess();

        $this->phase = 'vector setup';
        $this->enableVector($server['administrator']);

        $this->phase = 'tenant migrations';
        $this->runTenantMigrations($tenant, $server['connection']);

        $this->phase = 'tenant health check';
        $this->checkHealth($tenant, $this->restrictedConfiguration($tenant, $server['connection']));

        $this->phase = 'registry write';
        $this->registerTenant($tenant, $label);

        return new TenantProvisioningResult(
            (string) $tenant->id,
            (string) $tenant->tenancy_db_name,
            true,
        );
    }

    /**
     * Reuse a registered tenant only after checking its stored endpoint and health.
     *
     * @param  array<string, mixed>  $administrator
     */
    private function reuseExisting(
        Tenant $tenant,
        #[SensitiveParameter] array $administrator,
    ): TenantProvisioningResult {
        $this->phase = 'existing tenant health check';
        $configuration = $this->restrictedConfiguration($tenant);

        $this->phase = 'administrator connection';
        $this->admin = $this->openConnection(self::ADMIN, $administrator)->getPdo();

        $this->phase = 'existing tenant health check';
        $this->checkHealth($tenant, $configuration);

        return new TenantProvisioningResult(
            (string) $tenant->id,
            (string) $tenant->tenancy_db_name,
            false,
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
     * 1. Try restoring central context and closing both tenant database connections.
     * 2. IF the main operation failed, attempt removal of its unregistered resources.
     * 3. Try closing administrator connections, then releasing the label lock.
     * 4. FOR EACH step that throws, retain the first failure phase and append a warning.
     * 5. Return that phase, or null; no failed step prevents trying the remaining steps.
     */
    private function finishAttempt(string $label, bool $failed): ?string
    {
        $firstFailure = null;
        $steps = [
            'central restoration' => function (): void {
                $this->restoreCentral();
            },
            'restricted connection closure' => function (): void {
                $this->closeConnection(self::RESTRICTED);
            },
            'tenant administrator closure' => function (): void {
                $this->closeConnection(self::SETUP);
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
    private function warn(string $message): void
    {
        $this->cleanupWarning = $this->cleanupWarning === null
            ? $message
            : $this->cleanupWarning.' '.$message;
    }

    /**
     * Check that the required label is suitable for tenant provisioning.
     *
     * Accepts "acme" or "acme-2"; rejects "Acme", "-acme", and reserved "admin".
     * Returns nothing when the entire label matches the allowed 1–63 character format.
     * Otherwise stops with an input-validation error. Does not normalize the label
     * or change stored data.
     */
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
    private function validateCentralContext(): void
    {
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
    private function resetState(): void
    {
        $this->connections = [];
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
    private function acquireLock(string $label): void
    {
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

    /**
     * Register a connection for this attempt without adding to Laravel configuration.
     *
     * @param  array<string, mixed>  $configuration
     */
    private function openConnection(string $name, #[SensitiveParameter] array $configuration): Connection
    {
        $connection = DB::connectUsing($name, $configuration);
        $this->connections[$name] = true;

        $connection->setReconnector(static function (): never {
            throw new RuntimeException('Provisioning connection was lost.');
        });

        return $connection;
    }

    /**
     * Close only a connection registered by this attempt.
     */
    private function closeConnection(string $name): void
    {
        if (isset($this->connections[$name])) {
            DB::purge($name);
            unset($this->connections[$name]);
        }
    }

    /**
     * Read the central label registration while holding the central label lock.
     */
    private function findExistingTenant(string $label): ?Tenant
    {
        $domain = Domain::query()->where('domain', $label)->first();

        if ($domain === null) {
            return null;
        }

        $tenant = $domain->tenant;

        if (! $tenant instanceof Tenant) {
            throw new RuntimeException('Missing tenant registry entry.');
        }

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
    private function prepareTenant(): Tenant
    {
        $tenant = new Tenant;
        $tenant->server_id = $this->serverId;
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
    private function createRole(Tenant $tenant): void
    {
        $this->admin->exec(
            'CREATE ROLE '.$this->identifier($this->role)
                .' LOGIN NOSUPERUSER NOCREATEDB NOCREATEROLE NOREPLICATION NOBYPASSRLS PASSWORD '
                .$this->admin->quote($tenant->tenancy_db_password)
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
    private function createDatabase(): void
    {
        $this->admin->exec(
            'CREATE DATABASE '.$this->identifier($this->database)
                .' OWNER '.$this->identifier($this->role)
                ." TEMPLATE template0 ENCODING 'UTF8'"
        );

        $this->databaseCreated = true;
    }

    /**
     * Remove database privileges granted to PostgreSQL's general PUBLIC role.
     * Uses this attempt's database name and administrator session; receives no arguments.
     * Returns nothing. Invalid names, missing database or denied permission causes an
     * error. Changes database access; does not change individual table permissions.
     */
    private function restrictDatabaseAccess(): void
    {
        $this->admin->exec(
            'REVOKE ALL ON DATABASE '.$this->identifier($this->database)
                .' FROM PUBLIC'
        );
    }

    /**
     * Set up the tenant database with the selected server's administrator.
     *
     * @param  array<string, mixed>  $administrator
     */
    private function enableVector(#[SensitiveParameter] array $administrator): void
    {
        $setup = $this->openConnection(self::SETUP, array_replace($administrator, [
            'database' => $this->database,
        ]));

        $setup->statement('REVOKE CREATE ON SCHEMA public FROM PUBLIC');
        $setup->statement('CREATE EXTENSION IF NOT EXISTS vector');

        $this->closeConnection(self::SETUP);
    }

    /**
     * Run eligible migrations with the restricted login and a separate repository.
     * The migrator temporarily selects this connection for unqualified schema calls.
     *
     * @param  array<string, mixed>  $template
     */
    private function runTenantMigrations(Tenant $tenant, array $template): void
    {
        try {
            $this->openConnection(
                self::RESTRICTED,
                $this->restrictedConfiguration($tenant, $template)
            );

            $migrator = new Migrator(
                clone app('migration.repository'),
                DB::getFacadeRoot(),
                app('files'),
                app('events'),
            );

            $migrator->usingConnection(
                self::RESTRICTED,
                function () use ($migrator, $tenant): void {
                    if (! $migrator->repositoryExists()) {
                        $migrator->getRepository()->createRepository();
                    }

                    $migrator->run($this->migrationPaths->resolve($tenant), [
                        'pretend' => false,
                        'step' => false,
                    ]);
                }
            );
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
     * Check catalog permissions with the selected administrator and verify the
     * actual login, vector operation, and eligible migration history as the tenant.
     *
     * @param  array<string, mixed>  $configuration
     */
    private function checkHealth(Tenant $tenant, #[SensitiveParameter] array $configuration): void
    {
        $this->checkDatabasePermissions(
            $this->admin,
            $configuration['database'],
            $configuration['username'],
        );

        $connection = isset($this->connections[self::RESTRICTED])
            ? DB::connection(self::RESTRICTED)
            : $this->openConnection(self::RESTRICTED, $configuration);

        $this->checkTenantConnection($connection, $configuration['username']);
        $this->checkPendingMigrations($tenant, $connection);
    }

    /**
     * Validate provisioner-owned credential names and build restricted settings.
     * A supplied template is the selected endpoint for a new tenant. A registered
     * tenant uses the standard Stancl runtime configuration.
     *
     * @param  array<string, mixed>|null  $template
     * @return array<string, mixed>
     */
    private function restrictedConfiguration(Tenant $tenant, ?array $template = null): array
    {
        if (! Str::isUuid($tenant->id)) {
            throw new RuntimeException('Invalid tenant identifier.');
        }

        if (! in_array($tenant->getInternal('db_connection'), [null, 'central'], true)) {
            throw new RuntimeException('Tenant database connection override is not supported.');
        }

        $suffix = str_replace('-', '', $tenant->id);
        $database = $tenant->tenancy_db_name;
        $username = $tenant->tenancy_db_username;
        $password = $tenant->tenancy_db_password;

        if (
            $database !== 'cf_t_'.$suffix
            || $username !== 'cf_u_'.$suffix
            || ! is_string($password)
            || $password === ''
        ) {
            throw new RuntimeException('Inconsistent tenant credentials.');
        }

        if ($template === null) {
            return $tenant->database()->connection();
        }

        return array_replace($template, [
            'database' => $database,
            'username' => $username,
            'password' => $password,
        ]);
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
     * open. Returns nothing if PostgreSQL reports that login
     * and zero distance between identical vectors. Wrong login, missing vector support,
     * failed calculation or connection errors stop the check. Reads only; makes no repairs.
     */
    private function checkTenantConnection(Connection $connection, string $username): void
    {
        $row = $connection->selectOne(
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
     * open restricted connection and migration-history table. Returns nothing if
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
    private function checkPendingMigrations(Tenant $tenant, Connection $connection): void
    {
        $ran = $connection->table('migrations')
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

    /**
     * Add an inspection warning naming only resources still marked attempt-owned.
     * Input: required safe reason, such as "Cleanup incomplete.". Remaining database
     * and login flags determine the names included; callers supply at least one owned
     * resource. Returns nothing and appends to cleanupWarning without deleting anything.
     */
    private function warnOwnedResources(string $reason): void
    {
        $resources = [];

        if ($this->databaseCreated) {
            $resources[] = 'database '.$this->database;
        }

        if ($this->roleCreated) {
            $resources[] = 'role '.$this->role;
        }

        $this->warn($reason.' Inspect '.implode(' and ', $resources).' on server '.$this->serverId.'; do not delete unrelated resources.');
    }

    /**
     * Restore the central default after scoped migration execution.
     */
    protected function restoreCentral(): void
    {
        DB::setDefaultConnection('central');
    }

    /**
     * Release the selected server's administrator session after resource cleanup.
     */
    private function closeAdministratorConnections(): void
    {
        try {
            $this->closeConnection(self::ADMIN);
        } finally {
            $this->admin = null;
        }
    }

    /**
     * Return a quoted PostgreSQL name only when it matches the generated format.
     * Input: required value beginning cf_t_ or cf_u_, followed by exactly 32 lowercase
     * hexadecimal characters. Returns the name wrapped in double quotes, or stops
     * with an error if the format is invalid. Does not quote arbitrary SQL values.
     */
    private function identifier(string $value): string
    {
        if (! preg_match('/\Acf_[tu]_[a-f0-9]{32}\z/', $value)) {
            throw new RuntimeException('Unexpected database identifier.');
        }

        return '"'.$value.'"';
    }
}
