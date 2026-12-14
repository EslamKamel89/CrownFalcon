# Step 35 — Provision on the assigned database server

[Approved Step 35 plan](../../docs/features/step-2-core-foundation-and-access-management/implementation.md#step-35--provision-on-the-assigned-database-server)

Apply this step after Step 34. Run the checks from the repository root with PHP 8.4, installed Composer dependencies, Node and npm, Docker Compose, and the usual local `.env`. The central registry already stores an immutable server assignment. Provisioning now resolves that assignment under the central label lock and uses separate administrator and restricted connections for the selected PostgreSQL server. The command accepts `--server=<id>`. With no selection, creation uses the configured default and a retry uses stored placement.

The temporary migration connection is the default only while the migrator runs. Eligible migrations use ordinary unqualified Laravel schema and database calls. Stancl request and worker routing remains primary-only through this step. Secondary tenants can be provisioned and checked via this service. General runtime access begins in Step 37, maintenance integration in Step 39, and dedicated server-aware tests in Step 36.

Apply all replacements before running checks. The existing regression adjustments update fault injection and expected connection names to keep the earlier failure, cleanup, and placement checks effective. No new permanent test case is required in this step.

## Replace `config/tenant_servers.php` completely

```php
<?php

return [
    'default' => env('TENANT_DB_DEFAULT_SERVER', 'primary'),

    'servers' => [
        'primary' => [
            'driver' => 'pgsql',
            'url' => null,
            'host' => env('DB_HOST', 'postgres'),
            'port' => env('DB_PORT', '5432'),
            'charset' => 'utf8',
            'search_path' => 'public',
            'sslmode' => env('DB_SSLMODE', 'disable'),
            'administrator' => [
                'database' => env('TENANT_DB_PRIMARY_ADMIN_DATABASE', 'postgres'),
                'username' => env('TENANT_DB_PRIMARY_ADMIN_USERNAME', 'postgres'),
                'password' => env('TENANT_DB_PRIMARY_ADMIN_PASSWORD', env('POSTGRES_PASSWORD')),
            ],
        ],
        ...(env('TEST_STACK') === 'crownfalcon-tests' ? [
            'secondary' => [
                'driver' => 'pgsql',
                'url' => null,
                'host' => env('TEST_SECONDARY_DB_HOST'),
                'port' => env('TEST_SECONDARY_DB_PORT'),
                'charset' => 'utf8',
                'search_path' => 'public',
                'sslmode' => 'disable',
                'administrator' => [
                    'database' => 'postgres',
                    'username' => env('TEST_SECONDARY_DB_USERNAME'),
                    'password' => env('TEST_SECONDARY_DB_PASSWORD'),
                ],
            ],
        ] : []),
    ],
];
```

## Replace `docker-compose.testing.yaml` completely

```yaml
name: crownfalcon-tests

x-php: &php
  image: crownfalcon-php:testing
  build:
    context: ./docker/php
    dockerfile: Dockerfile
  working_dir: /var/www/html
  env_file: [.env]
  environment:
    APP_ENV: testing
    TEST_STACK: crownfalcon-tests
    DB_HOST: postgres
    DB_PORT: "5432"
    DB_DATABASE: crownfalcon_test
    DB_USERNAME: crownfalcon_test_app
    DB_PASSWORD: test-app-password
    POSTGRES_PASSWORD: test-admin-password
    TENANT_DB_DEFAULT_SERVER: primary
    TENANT_DB_PRIMARY_ADMIN_DATABASE: postgres
    TENANT_DB_PRIMARY_ADMIN_USERNAME: postgres
    TENANT_DB_PRIMARY_ADMIN_PASSWORD: test-admin-password
    TEST_SECONDARY_DB_HOST: postgres-secondary
    TEST_SECONDARY_DB_PORT: "5432"
    TEST_SECONDARY_DB_USERNAME: crownfalcon_test_secondary_admin
    TEST_SECONDARY_DB_PASSWORD: test-secondary-admin-password
    DB_URL: ""
    DB_SSLMODE: disable
    REDIS_HOST: redis
    REDIS_PORT: "6379"
    REDIS_PASSWORD: "null"
    MAIL_MAILER: array
    BROADCAST_CONNECTION: "null"
    COMPOSER_HOME: /tmp/composer
  volumes:
    # Containers copy from here; they cannot edit the checkout through this mount.
    - .:/source:ro
    # App, tests, and workers share this writable copy of the project.
    # Their Laravel storage and copied source live here.
    - test_app:/var/www/html
    # Share test markers and worker observation files.
    - test_work:/work
  entrypoint: [bash, /source/docker/php/test-entrypoint.sh]
  networks: [application]

services:
  app:
    <<: *php
    command: [php-fpm]
    depends_on:
      postgres:
        condition: service_healthy
      postgres-secondary:
        condition: service_healthy
      redis:
        condition: service_healthy
    healthcheck:
      test: [CMD, php, -r, "exit(@fsockopen('127.0.0.1', 9000) ? 0 : 1);"]
      interval: 5s
      timeout: 3s
      retries: 30
      start_period: 30s

  postgres:
    image: pgvector/pgvector:0.8.6-pg18-trixie
    environment:
      POSTGRES_USER: postgres
      POSTGRES_DB: postgres
      POSTGRES_PASSWORD: test-admin-password
      PLATFORM_DB_DATABASE: crownfalcon_test
      PLATFORM_DB_USERNAME: crownfalcon_test_app
      PLATFORM_DB_PASSWORD: test-app-password
    volumes:
      - postgres_data:/var/lib/postgresql
      - ./docker/postgres/10-create-platform.sh:/docker-entrypoint-initdb.d/10-create-platform.sh:ro
    healthcheck:
      test: [CMD-SHELL, "pg_isready -h 127.0.0.1 -U postgres -d postgres"]
      interval: 5s
      timeout: 5s
      retries: 20
      start_period: 10s
    networks: [application]

  postgres-secondary:
    image: pgvector/pgvector:0.8.6-pg18-trixie
    environment:
      POSTGRES_USER: crownfalcon_test_secondary_admin
      POSTGRES_DB: postgres
      POSTGRES_PASSWORD: test-secondary-admin-password
    volumes:
      - postgres_secondary_data:/var/lib/postgresql
    healthcheck:
      test:
        - CMD-SHELL
        - 'PGPASSWORD="$$POSTGRES_PASSWORD" psql -X -w -h 127.0.0.1 -U "$$POSTGRES_USER" -d "$$POSTGRES_DB" -v ON_ERROR_STOP=1 -Atc "SELECT 1"'
      interval: 5s
      timeout: 5s
      retries: 20
      start_period: 10s
    networks: [application]

  redis:
    image: redis:7.4.11-alpine
    command: [redis-server, --appendonly, "yes", --appendfsync, everysec]
    volumes:
      - redis_data:/data
    healthcheck:
      test: [CMD, redis-cli, ping]
      interval: 5s
      timeout: 5s
      retries: 20
    networks: [application]

  nginx:
    image: nginx:1.28.0
    volumes:
      - test_app:/var/www/html:ro
      - ./docker/nginx/default.conf:/etc/nginx/conf.d/default.conf:ro
    depends_on: [app]
    networks: [application]

  worker-central:
    <<: *php
    entrypoint: [bash, /source/docker/php/test-entrypoint.sh, worker-central]
    pull_policy: never
    init: true
    user: www-data
    command:
      [
        php,
        artisan,
        "queue:work",
        central,
        "--queue=platform",
        "--sleep=1",
        "--tries=3",
        "--backoff=3",
        "--timeout=60",
        "--max-time=3600",
        --no-interaction,
      ]
    depends_on:
      app:
        condition: service_healthy
      redis:
        condition: service_healthy
    restart: unless-stopped
    stop_grace_period: 75s

  worker-tenant:
    <<: *php
    entrypoint: [bash, /source/docker/php/test-entrypoint.sh, worker-tenant]
    pull_policy: never
    init: true
    user: www-data
    command:
      [
        php,
        artisan,
        "queue:work",
        tenant,
        "--queue=tenants",
        "--sleep=1",
        "--tries=3",
        "--backoff=3",
        "--timeout=60",
        "--max-time=3600",
        --no-interaction,
      ]
    depends_on:
      app:
        condition: service_healthy
      redis:
        condition: service_healthy
    restart: unless-stopped
    stop_grace_period: 75s

  tests:
    <<: *php
    profiles: [tests]
    user: www-data
    command: [php, artisan, "test"]
    depends_on:
      app:
        condition: service_healthy
      nginx:
        condition: service_started
      worker-central:
        condition: service_started
      worker-tenant:
        condition: service_started

networks:
  application:
    internal: true

volumes:
  postgres_data:
  postgres_secondary_data:
  redis_data:
  test_app:
  test_work:
```

## Replace `plugins/islamdev/core/src/Tenancy/Services/TenantProvisioner.php` completely

```php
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

        $this->phase = 'administrator connection';
        $this->admin = $this->openConnection(self::ADMIN, $server['administrator'])->getPdo();

        if ($existing !== null) {
            $this->phase = 'existing tenant health check';
            $this->checkHealth($existing, $server['connection']);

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
        $this->enableVector($server['administrator']);

        $this->phase = 'tenant migrations';
        $this->runTenantMigrations($tenant, $server['connection']);

        $this->phase = 'tenant health check';
        $this->checkHealth($tenant, $server['connection']);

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
            $this->openConnection(self::RESTRICTED, $this->restrictedConfiguration($tenant, $template));

            $migrator = new Migrator(
                clone app('migration.repository'),
                DB::getFacadeRoot(),
                app('files'),
                app('events'),
            );

            $migrator->usingConnection(self::RESTRICTED, function () use ($migrator, $tenant): void {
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
     * @param  array<string, mixed>  $template
     */
    private function checkHealth(Tenant $tenant, array $template): void
    {
        $configuration = $this->restrictedConfiguration($tenant, $template);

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
     * Combine the selected endpoint with credentials that match the tenant UUID.
     *
     * @param  array<string, mixed>  $template
     * @return array<string, mixed>
     */
    private function restrictedConfiguration(Tenant $tenant, array $template): array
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

        if ($database !== 'cf_t_'.$suffix
            || $username !== 'cf_u_'.$suffix
            || ! is_string($password)
            || $password === '') {
            throw new RuntimeException('Inconsistent tenant credentials.');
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
```

## Replace `plugins/islamdev/core/src/Tenancy/Console/Commands/CreateLocalTenant.php` completely

```php
<?php

namespace IslamDev\Core\Tenancy\Console\Commands;

use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;
use IslamDev\Core\Tenancy\Services\TenantProvisioner;
use IslamDev\Core\Tenancy\Services\TenantProvisioningFailed;

#[Signature('tenants:create-local {subdomain} {--server= : Tenant database server ID}')]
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

        $server = $this->option('server');
        if ($server === null && $this->input->hasParameterOption('--server', true)) {
            $this->error('Pass a server ID with --server=<id>.');

            return self::FAILURE;
        }

        try {
            $result = $server === null
                ? $provisioner->provision($label)
                : $provisioner->provision($label, (string) $server);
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

## Replace `plugins/islamdev/core/tests/Feature/Tenancy/Provisioning/TenantProvisionerTest.php` completely

```php
<?php

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use IslamDev\Core\Tenancy\Models\Tenant;
use IslamDev\Core\Tenancy\Services\TenantProvisioner;
use IslamDev\Core\Tenancy\Services\TenantProvisioningFailed;
use IslamDev\Core\Tenancy\Services\TenantProvisioningResult;
use IslamDev\Core\Tests\Helpers\ProvisioningProbe as Probe;
use Ramsey\Uuid\Uuid;

it('provisions a restricted healthy tenant directly in each application environment', function (string $environment) {
    $candidate = Probe::reserve($this->tenantFixtures);
    $label = Probe::label();
    $path = Probe::migration();
    $originalEnvironment = app('env');
    $pdo = null;

    try {
        Str::createUuidsUsing(fn () => Uuid::fromString($candidate->id));
        app()->instance('env', $environment);

        $result = app(TenantProvisioner::class)->provision($label);

        expect($result)->toBeInstanceOf(TenantProvisioningResult::class);
        expect(get_object_vars($result))->toBe([
            'tenantId' => $candidate->id,
            'database' => $candidate->tenancy_db_name,
            'created' => true,
        ]);
        $tenant = Tenant::query()->findOrFail($result->tenantId);
        $this->assertDatabaseHas('domains', [
            'domain' => $label,
            'tenant_id' => $result->tenantId,
        ], 'central');
        $pdo = Probe::connect($tenant);
        $row = $pdo->query('SELECT current_user, current_database()')->fetch(PDO::FETCH_ASSOC);
        expect($row)->toBe([
            'current_user' => $candidate->tenancy_db_username,
            'current_database' => $candidate->tenancy_db_name,
        ]);
        expect((float) $pdo->query("SELECT '[1,2,3]'::vector <-> '[1,2,4]'::vector")->fetchColumn())->toBe(1.0);
        expect($pdo->query('SELECT value FROM step8_probe WHERE id = 1')->fetchColumn())->toBe('preserve-me');
        $query = $pdo->prepare('SELECT count(*) FROM migrations WHERE migration = ?');
        $query->execute([pathinfo($path, PATHINFO_FILENAME)]);
        expect((int) $query->fetchColumn())->toBe(1);
        expect(DB::connection('central')->selectOne("SELECT to_regclass('public.step8_probe') AS name")->name)->toBeNull();

        $permissions = DB::connection('provisioning')->selectOne(<<<'SQL'
            SELECT r.rolname AS owner,
                   CASE WHEN r.rolcanlogin AND NOT (
                       r.rolsuper OR r.rolcreatedb OR r.rolcreaterole OR r.rolreplication OR r.rolbypassrls
                   ) THEN 1 ELSE 0 END AS restricted,
                   (SELECT count(*) FROM pg_auth_members m WHERE m.member = r.oid) AS memberships,
                   (SELECT count(*) FROM aclexplode(coalesce(d.datacl, acldefault('d', d.datdba))) a WHERE a.grantee = 0) AS public_grants
            FROM pg_database d JOIN pg_roles r ON r.oid = d.datdba
            WHERE d.datname = ?
            SQL, [$result->database]);
        expect($permissions->owner)->toBe($candidate->tenancy_db_username);
        expect((int) $permissions->restricted)->toBe(1);
        expect((int) $permissions->memberships)->toBe(0);
        expect((int) $permissions->public_grants)->toBe(0);
        expect(getenv('APP_ENV'))->toBe('testing');
        expect(config('database.connections.central.database'))->toBe('crownfalcon_test');
        expect(config('database.connections.provisioning.host'))->toBe('postgres');
        Probe::assertCentralAndUnlocked($label);
    } finally {
        $pdo = null;
        app()->instance('env', $originalEnvironment);
        Str::createUuidsNormally();
        if (is_file($path)) {
            unlink($path);
        }
    }
})->with(['local', 'testing', 'production']);

it('returns the same healthy tenant without changing existing resources', function () {
    $label = Probe::label();
    $tenant = $this->tenantFixtures->create($label);
    $pdo = Probe::connect($tenant);
    $pdo->exec("CREATE TABLE step26_existing (marker text NOT NULL); INSERT INTO step26_existing VALUES ('preserve-me')");
    $before = Probe::snapshot();
    $history = $pdo->query('SELECT * FROM migrations ORDER BY id')->fetchAll(PDO::FETCH_ASSOC);

    $result = app(TenantProvisioner::class)->provision($label);

    expect(get_object_vars($result))->toBe([
        'tenantId' => $tenant->id,
        'database' => $tenant->tenancy_db_name,
        'created' => false,
    ]);
    expect(Probe::snapshot())->toBe($before);
    expect($pdo->query('SELECT marker FROM step26_existing')->fetchColumn())->toBe('preserve-me');
    expect($pdo->query('SELECT * FROM migrations ORDER BY id')->fetchAll(PDO::FETCH_ASSOC))->toBe($history);
    Probe::assertCentralAndUnlocked($label);
    $pdo = null;
});

it('rejects invalid input directly without allocating resources', function (string $label) {
    $before = Probe::snapshot();
    $failure = null;

    try {
        app(TenantProvisioner::class)->provision($label);
    } catch (TenantProvisioningFailed $exception) {
        $failure = $exception;
    }

    expect($failure)->toBeInstanceOf(TenantProvisioningFailed::class);
    expect($failure?->phase)->toBe('input validation');
    expect($failure?->getMessage())->toBe('Use a non-reserved subdomain label, 1–63 lowercase letters, digits, or internal hyphens.');
    expect($failure?->cleanupWarning)->toBeNull();
    expect(Probe::snapshot())->toBe($before);
    Probe::assertCentralAndUnlocked($label);
})->with([
    'empty' => '',
    'uppercase' => 'Acme',
    'leading hyphen' => '-acme',
    'trailing hyphen' => 'acme-',
    'multiple labels' => 'acme.test',
    'underscore' => 'acme_test',
    'space' => 'acme test',
    'non-ASCII' => 'é',
    'too long' => str_repeat('a', 64),
    'reserved www' => 'www',
    'reserved admin' => 'admin',
    'reserved api' => 'api',
    'reserved mail' => 'mail',
    'reserved assets' => 'assets',
    'reserved vite' => 'vite',
]);

it('rejects initialized tenant entry without changing the callers tenant connection', function () {
    $tenant = $this->tenantFixtures->create();
    $before = Probe::snapshot();
    $failure = null;

    try {
        tenancy()->initialize($tenant);
        $pdo = DB::connection('tenant')->getPdo();
        $connection = DB::getDefaultConnection();

        try {
            app(TenantProvisioner::class)->provision(Probe::label());
        } catch (TenantProvisioningFailed $exception) {
            $failure = $exception;
        }

        expect($failure)->toBeInstanceOf(TenantProvisioningFailed::class);
        expect($failure?->phase)->toBe('central context');
        expect(tenancy()->initialized)->toBeTrue();
        expect(tenancy()->tenant->id)->toBe($tenant->id);
        expect(DB::getDefaultConnection())->toBe($connection);
        expect(DB::connection('tenant')->getPdo())->toBe($pdo);
        expect($pdo->query('SELECT current_database()')->fetchColumn())->toBe($tenant->tenancy_db_name);
    } finally {
        tenancy()->end();
        DB::purge('tenant');
        DB::setDefaultConnection('central');
    }
    expect(Probe::snapshot())->toBe($before);
});

it('rejects a noncentral default connection without replacing it', function () {
    $before = Probe::snapshot();
    $failure = null;

    try {
        DB::setDefaultConnection('pgsql');

        try {
            app(TenantProvisioner::class)->provision(Probe::label());
        } catch (TenantProvisioningFailed $exception) {
            $failure = $exception;
        }

        expect($failure)->toBeInstanceOf(TenantProvisioningFailed::class);
        expect($failure?->phase)->toBe('central context');
        expect(DB::getDefaultConnection())->toBe('pgsql');
        expect(tenancy()->initialized)->toBeFalse();
    } finally {
        DB::setDefaultConnection('central');
    }
    expect(Probe::snapshot())->toBe($before);
});

it('reports invalid configuration directly without exposing its underlying error', function (string $key, string $value) {
    $before = Probe::snapshot();
    $original = config($key);
    $label = Probe::label();
    $failure = null;

    try {
        config([$key => $value]);
        try {
            app(TenantProvisioner::class)->provision($label);
        } catch (TenantProvisioningFailed $exception) {
            $failure = $exception;
        }
    } finally {
        config([$key => $original]);
    }

    expect($failure)->toBeInstanceOf(TenantProvisioningFailed::class);
    expect($failure?->phase)->toBe('configuration');
    expect($failure?->getMessage())->toBe('Tenant creation failed during configuration; existing tenants were not rebuilt.');
    expect($failure?->getPrevious())->toBeNull();
    expect($failure?->cleanupWarning)->toBeNull();
    expect(Probe::snapshot())->toBe($before);
    Probe::assertCentralAndUnlocked($label);
})->with([
    'missing administrator password' => ['tenant_servers.servers.primary.administrator.password', ''],
    'central URL override' => ['database.connections.central.url', 'pgsql://unused.invalid/unused'],
]);
```

## Replace `plugins/islamdev/core/tests/Feature/Tenancy/Provisioning/CreateLocalTenantTest.php` completely

```php
<?php

use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use IslamDev\Core\Tests\Helpers\ProvisioningProbe as Probe;
use Stancl\Tenancy\Database\Models\Domain;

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
            $query->execute(['public.'.$table]);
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
    'missing administrator password' => ['tenant_servers.servers.primary.administrator.password', ''],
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
    $name = 'step8_denied_'.bin2hex(random_bytes(6));
    $state = null;
    try {
        $pdo->exec('CREATE '.$kind.' "'.$name.'"');
    } catch (PDOException $exception) {
        $state = $exception->getCode();
    } finally {
        DB::connection('provisioning')->unprepared('DROP '.$kind.' IF EXISTS "'.$name.'"');
    }
    expect($state)->toBe('42501');
})->with(['DATABASE', 'ROLE']);
```

## Replace `plugins/islamdev/core/tests/Feature/Tenancy/Platform/TenantServerAssignmentTest.php` completely

```php
<?php

use Illuminate\Database\Events\QueryExecuted;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;
use IslamDev\Core\Tenancy\Models\Tenant;
use IslamDev\Core\Tenancy\Services\TenantProvisioner;
use IslamDev\Core\Tenancy\Services\TenantProvisioningFailed;
use IslamDev\Core\Tenancy\Services\TenantServerAssignment;
use IslamDev\Core\Tests\Helpers\ProvisioningProbe as Probe;

/** Check public error fields without exposing a connection/configuration array. */
function assignment32Failure(callable $operation, string $class, string $message): void
{
    $failure = null;
    try {
        $operation();
    } catch (Throwable $exception) {
        $failure = $exception;
    }

    expect($failure)->toBeInstanceOf($class);
    expect($failure->getMessage())->toBe($message);
    expect($failure->getPrevious())->toBeNull();
}

beforeEach(function () {
    $this->assignment32Configuration = [
        'tenant_servers' => config('tenant_servers'),
        'tenancy.database.central_connection' => config('tenancy.database.central_connection'),
        'tenancy.database.template_tenant_connection' => config('tenancy.database.template_tenant_connection'),
        'database.connections.central' => config('database.connections.central'),
        'database.connections.provisioning' => config('database.connections.provisioning'),
    ];
    config(['tenant_servers.servers.secondary' => config('tenant_servers.servers.primary')]);
});

afterEach(function () {
    config($this->assignment32Configuration);
});

it('resolves explicit assignments without mutation, SQL or default substitution', function () {
    config(['tenant_servers.default' => 'secondary']);
    $configuration = hash('sha256', serialize([config('tenant_servers'), config('tenancy.database'), config('database.connections.central'), config('database.connections.provisioning')]));
    $connections = DB::getConnections();
    $queries = 0;
    DB::listen(function (QueryExecuted $event) use (&$queries): void {
        $queries++;
    });
    $assignments = app(TenantServerAssignment::class);

    expect($assignments->validate('primary'))->toBe('primary');
    expect($assignments->validate('secondary'))->toBe('secondary');
    expect($assignments->currentServerId())->toBe('primary');
    $assignments->assertCurrentServer('primary');

    expect($queries)->toBe(0);
    expect(hash('sha256', serialize([config('tenant_servers'), config('tenancy.database'), config('database.connections.central'), config('database.connections.provisioning')])))->toBe($configuration);
    expect(DB::getConnections())->toBe($connections);
    expect(DB::getDefaultConnection())->toBe('central');
    expect(tenancy()->initialized)->toBeFalse();
});

it('requires a nonempty string assignment before consulting a default', function (mixed $value) {
    assignment32Failure(
        fn () => app(TenantServerAssignment::class)->validate($value),
        LogicException::class,
        'Tenant database server assignment is required.',
    );
})->with([
    'null' => [null], 'empty' => [''], 'integer' => [123],
    'false' => [false], 'array' => [['primary']],
]);

it('refuses malformed and unknown explicit assignments', function (string $value) {
    assignment32Failure(
        fn () => app(TenantServerAssignment::class)->validate($value),
        InvalidArgumentException::class,
        'Tenant database server is not configured.',
    );
})->with([
    'unknown' => ['retired'], 'uppercase' => ['Primary'], 'whitespace' => [' primary'],
    'numeric prefix' => ['1primary'], 'too long' => [str_repeat('a', 64)],
]);

it('distinguishes an unknown assignment from configured but unsupported routing', function (string $id, string $class, string $message) {
    assignment32Failure(fn () => app(TenantServerAssignment::class)->assertCurrentServer($id), $class, $message);
})->with([
    'unknown' => ['retired', InvalidArgumentException::class, 'Tenant database server is not configured.'],
    'configured secondary' => ['secondary', LogicException::class, 'Tenant database server routing is not available.'],
]);

it('rejects legacy destinations that cannot honor the historical assignment', function (string $key, mixed $value) {
    config([$key => $value]);

    assignment32Failure(
        fn () => app(TenantServerAssignment::class)->currentServerId(),
        LogicException::class,
        'Tenant database server does not match the current connections.',
    );
})->with([
    'central name' => ['tenancy.database.central_connection', 'other'],
    'custom template' => ['tenancy.database.template_tenant_connection', 'other'],
    'malformed central settings' => ['database.connections.central', null],
    'central host' => ['database.connections.central.host', 'different.example.invalid'],
    'administrator host' => ['database.connections.provisioning.host', 'different.example.invalid'],
    'central port' => ['database.connections.central.port', 5544],
    'malformed port' => ['database.connections.provisioning.port', '5432extra'],
    'driver' => ['database.connections.central.driver', 'mysql'],
    'charset' => ['database.connections.central.charset', 'latin1'],
    'schema' => ['database.connections.central.search_path', 'private'],
    'prefix' => ['database.connections.central.prefix', 'other_'],
    'SSL' => ['database.connections.provisioning.sslmode', 'require'],
    'replica routing' => ['database.connections.central.read', ['host' => 'replica.example.invalid']],
    'PDO options' => ['database.connections.provisioning.options', []],
]);

it('accepts the explicit central template and normalized legacy ports', function () {
    config([
        'tenancy.database.template_tenant_connection' => 'central',
        'database.connections.central.port' => '05432',
        'database.connections.provisioning.port' => 5432,
    ]);

    expect(app(TenantServerAssignment::class)->currentServerId())->toBe('primary');
});

it('reads repaired loaded configuration on the same assignment service', function () {
    $assignments = app(TenantServerAssignment::class);
    expect($assignments->currentServerId())->toBe('primary');
    $original = config('database.connections.central.host');
    config(['database.connections.central.host' => 'different.example.invalid']);
    assignment32Failure(
        fn () => $assignments->currentServerId(), LogicException::class,
        'Tenant database server does not match the current connections.',
    );
    config(['database.connections.central.host' => $original]);

    expect($assignments->currentServerId())->toBe('primary');
});

it('redacts both endpoint arguments in argument-bearing error traces', function () {
    $original = ini_get('zend.exception_ignore_args');
    expect(ini_set('zend.exception_ignore_args', '0'))->not->toBeFalse();
    $failure = null;
    try {
        config(['database.connections.central.host' => 'different.example.invalid']);
        try {
            app(TenantServerAssignment::class)->currentServerId();
        } catch (LogicException $exception) {
            $failure = $exception;
        }
        expect($failure)->toBeInstanceOf(LogicException::class);
        expect($failure->getMessage())->toBe('Tenant database server does not match the current connections.');
        expect($failure->getPrevious())->toBeNull();
        $frames = array_values(array_filter(
            $failure->getTrace(), fn (array $frame): bool => ($frame['function'] ?? null) === 'assertEndpoint',
        ));
        expect($frames)->toHaveCount(1);
        expect($frames[0]['args'][0])->toBeInstanceOf(SensitiveParameterValue::class);
        expect($frames[0]['args'][1])->toBeInstanceOf(SensitiveParameterValue::class);
    } finally {
        if ($original !== false) {
            ini_set('zend.exception_ignore_args', $original);
        }
    }
});

it('rejects new registry models without a valid explicit assignment', function (mixed $id, string $class, string $message) {
    $candidate = Probe::reserve($this->tenantFixtures);
    $candidate->server_id = $id;
    $before = Probe::snapshot();

    assignment32Failure(fn () => $candidate->save(), $class, $message);

    expect(Probe::snapshot())->toBe($before);
    $this->assertDatabaseMissing('tenants', ['id' => $candidate->id], 'central');
})->with([
    'missing' => [null, LogicException::class, 'Tenant database server assignment is required.'],
    'empty' => ['', LogicException::class, 'Tenant database server assignment is required.'],
    'unconfigured' => ['retired', InvalidArgumentException::class, 'Tenant database server is not configured.'],
]);

it('persists primary independently of default changes and reuses the same healthy tenant', function () {
    $label = Probe::label();
    $tenant = $this->tenantFixtures->create($label);
    config(['tenant_servers.default' => 'secondary']);
    $row = DB::connection('central')->table('tenants')->where('id', $tenant->id)->first();
    expect($row->server_id)->toBe('primary');
    expect(array_key_exists('server_id', json_decode($row->data ?? '{}', true, 512, JSON_THROW_ON_ERROR)))->toBeFalse();
    expect($tenant->fresh()->serverId())->toBe('primary');
    $runtime = $tenant->database()->connection();
    expect($runtime['username'])->toBe($tenant->tenancy_db_username);
    expect(hash('sha256', $runtime['password']))->toBe(hash('sha256', $tenant->tenancy_db_password));
    expect(array_key_exists('server_id', $runtime))->toBeFalse();
    expect(array_key_exists('administrator', $runtime))->toBeFalse();
    $before = Probe::snapshot();

    $result = app(TenantProvisioner::class)->provision($label);

    expect($result->created)->toBeFalse();
    expect($result->tenantId)->toBe($tenant->id);
    expect(Probe::snapshot())->toBe($before);
    Probe::assertCentralAndUnlocked($label);
});

it('rejects reassignment through model and database write paths', function (string $mode) {
    $tenant = $this->tenantFixtures->create();
    $before = Probe::snapshot();
    $failure = null;
    try {
        DB::connection('central')->transaction(function () use ($tenant, $mode): void {
            if ($mode === 'model') {
                $tenant->server_id = 'secondary';
                $tenant->save();
            } elseif ($mode === 'quiet') {
                $tenant->server_id = 'secondary';
                $tenant->saveQuietly();
            } elseif ($mode === 'eloquent bulk') {
                Tenant::query()->whereKey($tenant->id)->update(['server_id' => 'secondary']);
            } else {
                DB::connection('central')->table('tenants')->where('id', $tenant->id)->update(['server_id' => 'secondary']);
            }
        });
    } catch (Throwable $exception) {
        $failure = $exception;
    }

    if ($mode === 'model') {
        expect($failure)->toBeInstanceOf(LogicException::class);
        expect($failure->getMessage())->toBe('Tenant database server assignment cannot be changed.');
        expect($failure->getPrevious())->toBeNull();
    } else {
        expect($failure)->toBeInstanceOf(QueryException::class);
        expect($failure->errorInfo[0] ?? null)->toBe('23514');
    }
    expect(Probe::snapshot())->toBe($before);
    expect($tenant->fresh()->serverId())->toBe('primary');
})->with(['model', 'quiet', 'eloquent bulk', 'query builder']);

it('allows ordinary metadata updates and unchanged assignment writes', function () {
    $tenant = $this->tenantFixtures->create();
    $tenant->server_id = 'primary';
    $tenant->setAttribute('step32_note', 'kept');
    $tenant->save();
    $tenant->refresh();

    expect($tenant->serverId())->toBe('primary');
    expect($tenant->getAttribute('step32_note'))->toBe('kept');
    expect(DB::connection('central')->table('tenants')->where('id', $tenant->id)->update(['server_id' => 'primary']))->toBe(1);
});

it('refuses removed stored assignments before any tenant SQL and recovers after restoration', function () {
    $tenant = $this->tenantFixtures->create();
    $before = Probe::snapshot();
    $registry = config('tenant_servers');
    config(['tenant_servers.default' => 'secondary']);
    $servers = config('tenant_servers.servers');
    unset($servers['primary']);
    config(['tenant_servers.servers' => $servers]);
    $queries = 0;
    DB::listen(function (QueryExecuted $event) use (&$queries): void {
        $queries++;
    });

    assignment32Failure(fn () => $tenant->database(), InvalidArgumentException::class, 'Tenant database server is not configured.');
    expect($queries)->toBe(0);
    expect(tenancy()->initialized)->toBeFalse();
    expect(DB::getDefaultConnection())->toBe('central');
    assignment32Failure(fn () => $tenant->save(), InvalidArgumentException::class, 'Tenant database server is not configured.');
    expect(Probe::snapshot())->toBe($before);
    config(['tenant_servers' => $registry]);
    expect($tenant->serverId())->toBe('primary');
    expect(Probe::connect($tenant)->query('SELECT current_database()')->fetchColumn())->toBe($tenant->tenancy_db_name);
});

it('refuses configured unsupported placement before using the legacy endpoint', function () {
    $tenant = Probe::reserve($this->tenantFixtures);
    $tenant->server_id = 'secondary';
    $queries = 0;
    DB::listen(function (QueryExecuted $event) use (&$queries): void {
        $queries++;
    });

    assignment32Failure(fn () => $tenant->database(), LogicException::class, 'Tenant database server routing is not available.');

    expect($queries)->toBe(0);
    expect(DB::getDefaultConnection())->toBe('central');
});

it('rejects an invalid configured provisioning endpoint before creating resources', function () {
    $before = Probe::snapshot();
    $host = config('tenant_servers.servers.primary.host');
    $label = Probe::label();
    config(['tenant_servers.servers.primary.host' => 'invalid host']);
    $failure = null;
    try {
        app(TenantProvisioner::class)->provision($label);
    } catch (TenantProvisioningFailed $exception) {
        $failure = $exception;
    } finally {
        config(['tenant_servers.servers.primary.host' => $host]);
    }

    expect($failure)->toBeInstanceOf(TenantProvisioningFailed::class);
    expect($failure->phase)->toBe('configuration');
    expect($failure->getMessage())->toBe('Tenant creation failed during configuration; existing tenants were not rebuilt.');
    expect($failure->getPrevious())->toBeNull();
    expect($failure->cleanupWarning)->toBeNull();
    expect(Probe::snapshot())->toBe($before);
    Probe::assertCentralAndUnlocked($label);
});
```

## Replace `plugins/islamdev/core/tests/Feature/Tenancy/Provisioning/ProvisioningRecoveryTest.php` completely

```php
<?php

use Illuminate\Database\Events\QueryExecuted;
use Illuminate\Database\Events\TransactionCommitted;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Str;
use IslamDev\Core\Tenancy\Models\Tenant;
use IslamDev\Core\Tenancy\Services\TenantDatabaseServerResolver;
use IslamDev\Core\Tenancy\Services\TenantMigrationPaths;
use IslamDev\Core\Tenancy\Services\TenantProvisioner;
use IslamDev\Core\Tenancy\Services\TenantProvisioningFailed;
use IslamDev\Core\Tests\Helpers\ProvisioningProbe as Probe;
use Ramsey\Uuid\Uuid;
use Stancl\Tenancy\Events\CreatingDomain;

function provisioningRecoveryService(Closure $beforeRestore): TenantProvisioner
{
    return new class(app(TenantMigrationPaths::class), app(TenantDatabaseServerResolver::class), $beforeRestore) extends TenantProvisioner
    {
        public function __construct(
            TenantMigrationPaths $migrationPaths,
            TenantDatabaseServerResolver $servers,
            private Closure $beforeRestore,
        ) {
            parent::__construct($migrationPaths, $servers);
        }

        protected function restoreCentral(): void
        {
            ($this->beforeRestore)();
            parent::restoreCentral();
        }
    };
}

it('preserves a committed registration when reporting its failure and reconciles the next call', function (string $mode, string $warning) {
    $candidate = Probe::reserve($this->tenantFixtures);
    $label = Probe::label();
    $path = Probe::migration();
    $service = app(TenantProvisioner::class);
    $armed = true;
    $failure = null;
    $pdo = null;
    Event::listen(TransactionCommitted::class, function (TransactionCommitted $event) use ($mode, &$armed): void {
        if (! $armed || $event->connectionName !== 'central') {
            return;
        }
        $armed = false;
        if ($mode === 'lost session') {
            $row = $event->connection->selectOne('SELECT pg_backend_pid() AS pid, current_database() AS database');
            if ($row->database !== 'crownfalcon_test') {
                throw new RuntimeException('Unsafe backend termination target.');
            }
            $stopped = DB::connection('provisioning')->selectOne(
                'SELECT CASE WHEN pg_terminate_backend(?::integer) THEN 1 ELSE 0 END AS stopped',
                [(int) $row->pid],
            );
            expect((int) $stopped->stopped)->toBe(1);
        }
        throw new RuntimeException('step28-secret-SQL after commit');
    });

    try {
        Str::createUuidsUsing(fn () => Uuid::fromString($candidate->id));
        try {
            $service->provision($label);
        } catch (TenantProvisioningFailed $exception) {
            $failure = $exception;
        }
        expect($armed)->toBeFalse();
        expect($failure)->toBeInstanceOf(TenantProvisioningFailed::class);
        expect($failure?->phase)->toBe('registry write');
        expect($failure?->cleanupWarning)->toContain($warning);
        expect($failure?->getPrevious())->toBeNull();
        expect($failure?->getMessage())->not->toContain('step28-secret-SQL', config('tenant_servers.servers.primary.administrator.password'));
        expect(array_keys(DB::getConnections()))->not->toContain('provisioning_restricted', 'provisioning_tenant', 'provisioning_admin');
        Probe::assertCentralAndUnlocked($label);
        $this->assertDatabaseHas('domains', ['domain' => $label, 'tenant_id' => $candidate->id], 'central');
        $tenant = Tenant::query()->findOrFail($candidate->id);
        $pdo = Probe::connect($tenant);
        expect($pdo->query('SELECT value FROM step8_probe WHERE id = 1')->fetchColumn())->toBe('preserve-me');
        $history = $pdo->query('SELECT * FROM migrations ORDER BY id')->fetchAll(PDO::FETCH_ASSOC);
        $beforeRetry = Probe::snapshot();

        $result = $service->provision($label);

        expect(get_object_vars($result))->toBe([
            'tenantId' => $candidate->id,
            'database' => $candidate->tenancy_db_name,
            'created' => false,
        ]);
        expect(Probe::snapshot())->toBe($beforeRetry);
        expect($pdo->query('SELECT * FROM migrations ORDER BY id')->fetchAll(PDO::FETCH_ASSOC))->toBe($history);
        expect($pdo->query('SELECT value FROM step8_probe WHERE id = 1')->fetchColumn())->toBe('preserve-me');
        Probe::assertCentralAndUnlocked($label);
    } finally {
        $armed = false;
        Str::createUuidsNormally();
        $pdo = null;
        try {
            $this->tenantFixtures->cleanup();
        } finally {
            if (is_file($path)) {
                unlink($path);
            }
        }
    }
})->with([
    'callback failure after commit' => ['callback', 'Registration exists'],
    'uncertain registry after own central session is lost' => ['lost session', 'Registry outcome is uncertain'],
]);

it('keeps the migration failure phase when restoration also fails and retries restoration before unlock', function () {
    $candidate = Probe::reserve($this->tenantFixtures);
    $label = Probe::label();
    $path = Probe::migration();
    $before = Probe::snapshot();
    $armed = true;
    $failure = null;
    $service = provisioningRecoveryService(function () use (&$armed): void {
        if ($armed) {
            $armed = false;
            throw new RuntimeException('step28-secret-SQL restoration failure');
        }
    });

    try {
        Str::createUuidsUsing(fn () => Uuid::fromString($candidate->id));
        config(['step8.fail_migration' => true]);
        try {
            $service->provision($label);
        } catch (TenantProvisioningFailed $exception) {
            $failure = $exception;
        }
        expect($armed)->toBeFalse();
        expect($failure?->phase)->toBe('tenant migrations');
        expect($failure?->cleanupWarning)->toContain('restoration');
        expect($failure?->getPrevious())->toBeNull();
        expect($failure?->cleanupWarning)->not->toContain('step28-secret-SQL');
        expect(array_keys(DB::getConnections()))->not->toContain('provisioning_restricted', 'provisioning_tenant', 'provisioning_admin');
        expect(Probe::snapshot())->toBe($before);
        Probe::assertCentralAndUnlocked($label);
        config(['step8.fail_migration' => false]);
        expect($service->provision($label)->created)->toBeTrue();
        Probe::assertCentralAndUnlocked($label);
    } finally {
        $armed = false;
        config(['step8.fail_migration' => false]);
        Str::createUuidsNormally();
        try {
            $this->tenantFixtures->cleanup();
        } finally {
            if (is_file($path)) {
                unlink($path);
            }
        }
    }
});

it('reports a final teardown phase without deleting a successfully registered tenant', function (string $mode, string $phase) {
    $candidate = Probe::reserve($this->tenantFixtures);
    $label = Probe::label();
    $armed = true;
    $failRestoring = false;
    $failure = null;
    Event::listen(TransactionCommitted::class, function (TransactionCommitted $event) use ($label, $mode, &$armed, &$failRestoring): void {
        if (! $armed || $event->connectionName !== 'central') {
            return;
        }
        $armed = false;
        if ($mode === 'restoration') {
            $failRestoring = true;
        } else {
            $statement = $event->connection->getPdo()->prepare(
                'SELECT CASE WHEN pg_advisory_unlock(73401, hashtext(?)) THEN 1 ELSE 0 END'
            );
            $statement->execute([$label]);
            expect((int) $statement->fetchColumn())->toBe(1);
        }
    });
    $service = provisioningRecoveryService(function () use (&$failRestoring): void {
        if ($failRestoring) {
            $failRestoring = false;
            throw new RuntimeException('step28-secret-SQL final restoration failure');
        }
    });

    try {
        Str::createUuidsUsing(fn () => Uuid::fromString($candidate->id));
        try {
            $service->provision($label);
        } catch (TenantProvisioningFailed $exception) {
            $failure = $exception;
        }
        expect($armed)->toBeFalse();
        expect($failRestoring)->toBeFalse();
        expect($failure?->phase)->toBe($phase);
        expect($failure?->cleanupWarning)->toContain($phase);
        expect($failure?->getPrevious())->toBeNull();
        expect(array_keys(DB::getConnections()))->not->toContain('provisioning_restricted', 'provisioning_tenant', 'provisioning_admin');
        Probe::assertCentralAndUnlocked($label);
        $this->assertDatabaseHas('domains', ['domain' => $label, 'tenant_id' => $candidate->id], 'central');
        $snapshot = Probe::snapshot();
        expect($service->provision($label)->created)->toBeFalse();
        expect(Probe::snapshot())->toBe($snapshot);
        Probe::assertCentralAndUnlocked($label);
    } finally {
        $armed = false;
        $failRestoring = false;
        Str::createUuidsNormally();
    }
})->with([
    'restoration failed after registration' => ['restoration', 'central restoration'],
    'lock unexpectedly released before final unlock' => ['unlock', 'label unlock'],
]);

it('preserves an owned database and login when cleanup is blocked and does not sweep them on retry', function () {
    $candidate = Probe::reserve($this->tenantFixtures);
    $label = Probe::label();
    $service = app(TenantProvisioner::class);
    $before = Probe::snapshot();
    $blocker = null;
    $armed = true;
    $failure = null;
    $originalPassword = config('tenant_servers.servers.primary.administrator.password');
    DB::listen(function (QueryExecuted $event) use ($candidate, &$armed, &$blocker): void {
        if (! $armed || $event->connectionName !== 'provisioning_tenant' || ! str_contains($event->sql, 'CREATE EXTENSION')) {
            return;
        }
        $armed = false;
        $c = config('database.connections.provisioning');
        $blocker = new PDO(
            "pgsql:host={$c['host']};port={$c['port']};dbname={$candidate->tenancy_db_name};sslmode={$c['sslmode']};connect_timeout=5",
            $c['username'], $c['password'], [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION],
        );
        throw new RuntimeException('step28-secret-SQL vector failure with active connection');
    });

    try {
        Str::createUuidsUsing(fn () => Uuid::fromString($candidate->id));
        try {
            $service->provision($label);
        } catch (TenantProvisioningFailed $exception) {
            $failure = $exception;
        }
        expect($armed)->toBeFalse();
        expect($failure?->phase)->toBe('vector setup');
        expect($failure?->cleanupWarning)->toContain('Cleanup incomplete', $candidate->tenancy_db_name, $candidate->tenancy_db_username);
        expect($failure?->cleanupWarning)->not->toContain('step28-secret-SQL', $originalPassword);
        expect($failure?->getPrevious())->toBeNull();
        Probe::assertCentralAndUnlocked($label);
        $leftovers = Probe::snapshot();
        expect($leftovers['tenants'])->toBe($before['tenants']);
        expect($leftovers['domains'])->toBe($before['domains']);
        expect(array_values(array_diff($leftovers['databases'], $before['databases'])))->toBe([$candidate->tenancy_db_name]);
        expect(array_values(array_diff($leftovers['roles'], $before['roles'])))->toBe([$candidate->tenancy_db_username]);
        $blocker = null;

        Str::createUuidsNormally();
        $next = Probe::reserve($this->tenantFixtures);
        Str::createUuidsUsing(fn () => Uuid::fromString($next->id));
        $result = $service->provision($label);
        expect($result->created)->toBeTrue();
        expect($result->tenantId)->toBe($next->id);
        $afterRetry = Probe::snapshot();
        expect($afterRetry['databases'])->toContain($candidate->tenancy_db_name, $next->tenancy_db_name);
        expect($afterRetry['roles'])->toContain($candidate->tenancy_db_username, $next->tenancy_db_username);
        $this->assertDatabaseMissing('tenants', ['id' => $candidate->id], 'central');
        $this->assertDatabaseHas('domains', ['domain' => $label, 'tenant_id' => $next->id], 'central');

        config(['tenant_servers.servers.primary.administrator.password' => '']);
        $freshFailure = null;
        try {
            $service->provision($label);
        } catch (TenantProvisioningFailed $exception) {
            $freshFailure = $exception;
        }
        expect($freshFailure?->phase)->toBe('configuration');
        expect($freshFailure?->cleanupWarning)->toBeNull();
        config(['tenant_servers.servers.primary.administrator.password' => $originalPassword]);
        expect(Probe::snapshot())->toBe($afterRetry);
        Probe::assertCentralAndUnlocked($label);
    } finally {
        $armed = false;
        $blocker = null;
        config(['tenant_servers.servers.primary.administrator.password' => $originalPassword]);
        Str::createUuidsNormally();
        $this->tenantFixtures->cleanup();
    }
});

it('warns only about the owned login when the database was removed but a role dependency prevents cleanup', function () {
    $survivor = $this->tenantFixtures->create();
    $c = config('database.connections.provisioning');
    $survivorAdmin = new PDO(
        "pgsql:host={$c['host']};port={$c['port']};dbname={$survivor->tenancy_db_name};sslmode={$c['sslmode']};connect_timeout=5",
        $c['username'], $c['password'], [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION],
    );
    $survivorAdmin->exec("CREATE TABLE step28_dependency (marker text); INSERT INTO step28_dependency VALUES ('keep')");
    $candidate = Probe::reserve($this->tenantFixtures);
    $label = Probe::label();
    $before = Probe::snapshot();
    $armed = true;
    $failure = null;
    Event::listen(CreatingDomain::class, function () use ($candidate, &$survivorAdmin, &$armed): void {
        if ($armed) {
            $armed = false;
            $survivorAdmin->exec('ALTER TABLE step28_dependency OWNER TO "'.$candidate->tenancy_db_username.'"');
            throw new RuntimeException('step28-secret-SQL registry failure with dependency');
        }
    });

    try {
        Str::createUuidsUsing(fn () => Uuid::fromString($candidate->id));
        try {
            app(TenantProvisioner::class)->provision($label);
        } catch (TenantProvisioningFailed $exception) {
            $failure = $exception;
        }
        expect($armed)->toBeFalse();
        expect($failure?->phase)->toBe('registry write');
        expect($failure?->cleanupWarning)->toContain('Cleanup incomplete', 'role '.$candidate->tenancy_db_username);
        expect($failure?->cleanupWarning)->not->toContain($candidate->tenancy_db_name, 'step28-secret-SQL');
        $after = Probe::snapshot();
        expect($after['databases'])->toBe($before['databases']);
        expect($after['tenants'])->toBe($before['tenants']);
        expect($after['domains'])->toBe($before['domains']);
        expect(array_values(array_diff($after['roles'], $before['roles'])))->toBe([$candidate->tenancy_db_username]);
        expect($survivorAdmin->query('SELECT marker FROM step28_dependency')->fetchColumn())->toBe('keep');
        Probe::assertCentralAndUnlocked($label);
    } finally {
        $armed = false;
        Str::createUuidsNormally();
        try {
            $survivorAdmin->exec('ALTER TABLE step28_dependency OWNER TO "'.$survivor->tenancy_db_username.'"');
        } finally {
            $survivorAdmin = null;
            $this->tenantFixtures->cleanup();
        }
    }
});
```

## Replace `plugins/islamdev/core/tests/Fixtures/Tenancy/provision-service.php` completely

```php
<?php

use Illuminate\Contracts\Console\Kernel;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use IslamDev\Core\Tenancy\Services\TenantProvisioner;
use IslamDev\Core\Tenancy\Services\TenantProvisioningFailed;
use Ramsey\Uuid\Uuid;

$root = dirname(__DIR__, 6);
require $root.'/tests/bootstrap.php';
$app = require $root.'/bootstrap/app.php';
$app->make(Kernel::class)->bootstrap();

if (count($argv) !== 3 || ! Str::isUuid($argv[2]) || ! app()->environment('testing')
    || DB::getDefaultConnection() !== 'central'
    || config('database.connections.central.host') !== 'postgres'
    || config('database.connections.central.database') !== 'crownfalcon_test'
    || config('database.connections.provisioning.host') !== 'postgres'
    || filled(config('database.connections.central.url'))) {
    throw new RuntimeException('Invalid isolated provisioning subprocess context.');
}

$status = 0;
try {
    Str::createUuidsUsing(fn () => Uuid::fromString($argv[2]));
    $result = app(TenantProvisioner::class)->provision($argv[1]);
    $output = [
        'tenantId' => $result->tenantId,
        'database' => $result->database,
        'created' => $result->created,
        'central' => ! tenancy()->initialized && DB::getDefaultConnection() === 'central',
        'connectionsClosed' => array_intersect(
            ['provisioning_restricted', 'provisioning_tenant', 'provisioning_admin'], array_keys(DB::getConnections()),
        ) === [],
    ];
} catch (TenantProvisioningFailed $exception) {
    $status = 1;
    $output = ['phase' => $exception->phase, 'message' => $exception->getMessage(), 'warning' => $exception->cleanupWarning];
} catch (Throwable) {
    $status = 1;
    $output = ['message' => 'Provisioning subprocess failed before returning a safe result.'];
} finally {
    Str::createUuidsNormally();
}

echo json_encode($output, JSON_THROW_ON_ERROR).PHP_EOL;
exit($status);
```

## Maintain `CODEBASE_MAP.json`

Merge the complete entries below into the existing top-level object by exact file path. Preserve other entries. The updated password assertions keep their existing test-file responsibilities. Compare these declarations against the applied PHP before review. The ignored playground is temporary.

```json
{
  "config/tenant_servers.php": {
    "summary": "Defines the primary PostgreSQL server, default placement and the real secondary endpoint in the disposable test stack."
  },
  "docker-compose.testing.yaml": {
    "summary": "Isolated serial test stack with two independent PostgreSQL clusters and shared application registry settings for the app, runner and both workers."
  },
  "plugins/islamdev/core/src/Tenancy/Services/TenantProvisioner.php": {
    "summary": "Provisions tenants on resolved PostgreSQL servers under a central label lock, with scoped connections, atomic registration and conservative attempt-owned cleanup.",
    "namespace": "IslamDev\\Core\\Tenancy\\Services",
    "classes": [
      {
        "name": "TenantProvisioner",
        "kind": "class",
        "properties": [
          {
            "name": "connections",
            "visibility": "private",
            "type": "array"
          },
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
            "name": "serverId",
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
            "type": "TenantMigrationPaths",
            "promoted": true
          },
          {
            "name": "servers",
            "visibility": "private",
            "type": "TenantDatabaseServerResolver",
            "promoted": true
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
              },
              {
                "name": "servers",
                "type": "TenantDatabaseServerResolver"
              }
            ],
            "summary": "Inject the eligible migration-path resolver and database server resolver."
          },
          {
            "name": "provision",
            "visibility": "public",
            "parameters": [
              {
                "name": "label",
                "type": "string"
              },
              {
                "name": "serverId",
                "type": "?string",
                "optional": true,
                "default": "null"
              }
            ],
            "returns": "TenantProvisioningResult",
            "summary": "Create or verify a tenant using explicit/default or stored placement and restore central context."
          },
          {
            "name": "provisionFromCentral",
            "visibility": "private",
            "parameters": [
              {
                "name": "label",
                "type": "string"
              },
              {
                "name": "requestedServerId",
                "type": "?string"
              }
            ],
            "returns": "TenantProvisioningResult",
            "summary": "Lock and read central identity before selecting and opening the tenant server."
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
            "summary": "Restore central default, close operation connections, clean up safely and release the lock independently."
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
            "name": "openConnection",
            "visibility": "private",
            "parameters": [
              {
                "name": "name",
                "type": "string"
              },
              {
                "name": "configuration",
                "type": "array"
              }
            ],
            "returns": "Connection",
            "summary": "Register an attempt-owned dynamic connection without mutating database configuration or falling back after a disconnect."
          },
          {
            "name": "closeConnection",
            "visibility": "private",
            "parameters": [
              {
                "name": "name",
                "type": "string"
              }
            ],
            "returns": "void",
            "summary": "Purge a connection registered by this attempt."
          },
          {
            "name": "findExistingTenant",
            "visibility": "private",
            "parameters": [
              {
                "name": "label",
                "type": "string"
              }
            ],
            "returns": "?Tenant",
            "summary": "Read the central label registration before connecting to a tenant server."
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
            "name": "enableVector",
            "visibility": "private",
            "parameters": [
              {
                "name": "administrator",
                "type": "array"
              }
            ],
            "returns": "void",
            "summary": "Set up the extension and schema privileges through the selected administrator."
          },
          {
            "name": "runTenantMigrations",
            "visibility": "private",
            "parameters": [
              {
                "name": "tenant",
                "type": "Tenant"
              },
              {
                "name": "template",
                "type": "array"
              }
            ],
            "returns": "void",
            "summary": "Apply the eligible migration paths as the restricted login with a separate repository."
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
                "name": "template",
                "type": "array"
              }
            ],
            "returns": "void",
            "summary": "Check catalogs through the selected administrator and inspect login and migrations through the restricted connection."
          },
          {
            "name": "restrictedConfiguration",
            "visibility": "private",
            "parameters": [
              {
                "name": "tenant",
                "type": "Tenant"
              },
              {
                "name": "template",
                "type": "array"
              }
            ],
            "returns": "array",
            "summary": "Combine the selected endpoint with validated tenant credentials."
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
                "name": "connection",
                "type": "Connection"
              },
              {
                "name": "username",
                "type": "string"
              }
            ],
            "returns": "void",
            "summary": "Check the restricted login and vector operation."
          },
          {
            "name": "checkPendingMigrations",
            "visibility": "private",
            "parameters": [
              {
                "name": "tenant",
                "type": "Tenant"
              },
              {
                "name": "connection",
                "type": "Connection"
              }
            ],
            "returns": "void",
            "summary": "Compare eligible migration files with restricted connection history."
          },
          {
            "name": "removeUnregisteredResources",
            "visibility": "private",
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
            "returns": "void",
            "summary": "Identify the selected server and surviving owned resources in a caller-safe warning."
          },
          {
            "name": "restoreCentral",
            "visibility": "protected",
            "returns": "void",
            "summary": "Restore the central default connection."
          },
          {
            "name": "closeAdministratorConnections",
            "visibility": "private",
            "returns": "void",
            "summary": "Close the selected administrator session after resource cleanup."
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
          }
        ],
        "constants": [
          {
            "name": "ADMIN",
            "visibility": "private",
            "type": "string"
          },
          {
            "name": "SETUP",
            "visibility": "private",
            "type": "string"
          },
          {
            "name": "RESTRICTED",
            "visibility": "private",
            "type": "string"
          }
        ]
      }
    ]
  },
  "plugins/islamdev/core/src/Tenancy/Console/Commands/CreateLocalTenant.php": {
    "summary": "Local/testing tenant provisioning entry point that forwards an optional server ID to the shared service.",
    "namespace": "IslamDev\\Core\\Tenancy\\Console\\Commands",
    "classes": [
      {
        "name": "CreateLocalTenant",
        "kind": "class",
        "extends": "Command",
        "methods": [
          {
            "name": "handle",
            "visibility": "public",
            "parameters": [
              {
                "name": "provisioner",
                "type": "TenantProvisioner"
              }
            ],
            "returns": "int",
            "summary": "Forward the label and optional server selection and display the sanitized provisioning result."
          }
        ]
      }
    ]
  },
  "plugins/islamdev/core/tests/Feature/Tenancy/Platform/TenantServerAssignmentTest.php": {
    "summary": "Tests placement, primary-only runtime guards, stored placement after a default change, and invalid provisioning registry configuration."
  },
  "plugins/islamdev/core/tests/Feature/Tenancy/Provisioning/ProvisioningRecoveryTest.php": {
    "summary": "Tests registered and uncertain outcome preservation, operation-scoped restoration failures, lock failure, blocked cleanup and attempt reuse.",
    "functions": [
      {
        "name": "provisioningRecoveryService",
        "parameters": [
          {
            "name": "beforeRestore",
            "type": "Closure"
          }
        ],
        "returns": "TenantProvisioner",
        "summary": "Inject faults at the scoped restoration boundary of the real service."
      }
    ]
  },
  "plugins/islamdev/core/tests/Fixtures/Tenancy/provision-service.php": {
    "summary": "Guarded provisioning subprocess using a reserved UUID and reporting central context and closure of scoped connections."
  }
}
```

From the repository root, check map uniqueness, canonical paths, existing files and metadata objects. Format dirty PHP and verify the diff.

```bash
python3 - <<'PYMAP'
import json
from pathlib import Path, PurePosixPath

def unique_object(items):
    result = {}
    for key, value in items:
        if key in result:
            raise ValueError(f"Duplicate key: {key}")
        result[key] = value
    return result

index = json.loads(Path("CODEBASE_MAP.json").read_text(), object_pairs_hook=unique_object)
assert isinstance(index, dict)
for key, value in index.items():
    path = PurePosixPath(key)
    assert not path.is_absolute() and ".." not in path.parts and chr(92) not in key, key
    assert path.as_posix() == key and Path(key).is_file(), key
    assert isinstance(value, dict), key
PYMAP
vendor/bin/pint --dirty --format agent
git diff --check HEAD
git status --short
```

Expect the map validation and formatting to pass. Inspect the changed paths and preserve the earlier approved feature-plan revision.

## Back up the ignored playground

From the repository root, save the original file before replacing it. Keep the same shell for verification.

```bash
step35_backup="$(mktemp -t crownfalcon-step35-playground)" &&
    cp -p playground.php "${step35_backup:?}"
```

## Temporarily replace `playground.php` completely

Use the saved file only inside the isolated test project.

```php
<?php

use Illuminate\Contracts\Console\Kernel;
use Illuminate\Database\Events\ConnectionEstablished;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use IslamDev\Core\Tenancy\Models\Tenant;
use IslamDev\Core\Tenancy\Services\TenantDatabaseServerResolver;
use IslamDev\Core\Tenancy\Services\TenantProvisioner;
use IslamDev\Core\Tenancy\Services\TenantProvisioningFailed;
use IslamDev\Core\Tests\Helpers\ProvisioningProbe;
use IslamDev\Core\Tests\Helpers\TenantFixtures;
use Stancl\Tenancy\Database\Models\Domain;

require __DIR__.'/tests/bootstrap.php';
$app = require __DIR__.'/bootstrap/app.php';
$app->make(Kernel::class)->bootstrap();

function verifyStep35(bool $passed, string $message): void
{
    if (! $passed) {
        throw new RuntimeException($message);
    }
}

$mode = $argv[1] ?? '';
verifyStep35($argc === 2 && in_array($mode, ['registry', 'verify'], true), 'Choose registry or verify.');
$servers = app(TenantDatabaseServerResolver::class);
$primary = $servers->resolve('primary');
$secondary = $servers->resolve('secondary');

verifyStep35(
    $servers->resolve()['id'] === 'primary'
    && $primary['administrator']['host'] === 'postgres'
    && $secondary['administrator']['host'] === 'postgres-secondary'
    && $secondary['administrator']['port'] === 5432
    && $secondary['administrator']['database'] === 'postgres'
    && $secondary['administrator']['username'] === getenv('TEST_SECONDARY_DB_USERNAME')
    && hash_equals($secondary['administrator']['password'], getenv('TEST_SECONDARY_DB_PASSWORD')),
    'Unexpected testing server registry.',
);

if ($mode === 'registry') {
    echo "PASS registry\n";

    exit(0);
}

$fixtures = new TenantFixtures;
$provisioner = app(TenantProvisioner::class);
$label = 'step35-'.bin2hex(random_bytes(8));
$primaryLabel = $label.'-primary';
$defaultLabel = $label.'-default';
$original = config('tenant_servers');
$databaseConfig = config('database');
$connections = [];

Event::listen(ConnectionEstablished::class, function (ConnectionEstablished $event) use (&$connections): void {
    $name = $event->connection->getName();
    if (in_array($name, ['provisioning_admin', 'provisioning_tenant', 'provisioning_restricted'], true)) {
        $connections[] = $name;
    }
});

function step35Administrator(#[SensitiveParameter] array $settings): PDO
{
    return new PDO(
        "pgsql:host={$settings['host']};port={$settings['port']};dbname={$settings['database']};sslmode=disable",
        $settings['username'],
        $settings['password'],
    );
}

function step35Tenant(string $label, TenantFixtures $fixtures): Tenant
{
    $tenant = Domain::query()->where('domain', $label)->firstOrFail()->tenant;
    verifyStep35($tenant instanceof Tenant, 'Expected a registered Core tenant.');
    $fixtures->remember($tenant);

    return $tenant;
}

function verifyStep35Placement(Tenant $tenant, string $server, PDO $selected, PDO $other): void
{
    verifyStep35($tenant->serverId() === $server, 'Unexpected stored placement.');
    foreach ([$selected, $other] as $index => $administrator) {
        $catalog = $administrator->prepare(<<<'SQL'
            SELECT
                (SELECT count(*) FROM pg_database WHERE datname = ?) AS databases,
                (SELECT count(*) FROM pg_roles WHERE rolname = ?) AS roles,
                (SELECT count(*) FROM pg_stat_activity
                    WHERE usename = ? OR datname = ?) AS sessions
            SQL);
        $catalog->execute([
            $tenant->tenancy_db_name,
            $tenant->tenancy_db_username,
            $tenant->tenancy_db_username,
            $tenant->tenancy_db_name,
        ]);
        $counts = $catalog->fetch(PDO::FETCH_ASSOC);
        $expected = $index === 0 ? 1 : 0;
        verifyStep35(
            (int) $counts['databases'] === $expected
            && (int) $counts['roles'] === $expected
            && (int) $counts['sessions'] === 0,
            'Unexpected tenant presence or live operation session.',
        );
    }
}

try {
    $first = step35Administrator($primary['administrator']);
    $second = step35Administrator($secondary['administrator']);
    verifyStep35(
        $first->query('SELECT system_identifier FROM pg_control_system()')->fetchColumn()
        !== $second->query('SELECT system_identifier FROM pg_control_system()')->fetchColumn(),
        'Expected independent PostgreSQL clusters.',
    );

    $exit = Artisan::call('tenants:create-local', ['subdomain' => $label, '--server' => 'secondary']);
    verifyStep35($exit === 0, 'Explicit secondary provisioning failed.');
    $secondaryTenant = step35Tenant($label, $fixtures);
    verifyStep35($connections === ['provisioning_admin', 'provisioning_tenant', 'provisioning_restricted'], 'Unexpected creation connection sequence.');
    verifyStep35Placement($secondaryTenant, 'secondary', $second, $first);

    $primaryResult = $provisioner->provision($primaryLabel);
    $primaryTenant = step35Tenant($primaryLabel, $fixtures);
    verifyStep35($primaryResult->created, 'Expected initial primary creation.');
    verifyStep35Placement($primaryTenant, 'primary', $first, $second);

    config(['tenant_servers.default' => 'secondary']);
    $defaultResult = $provisioner->provision($defaultLabel);
    $defaultTenant = step35Tenant($defaultLabel, $fixtures);
    verifyStep35($defaultResult->created, 'Expected initial default-server creation.');
    verifyStep35Placement($defaultTenant, 'secondary', $second, $first);

    foreach ([[$primaryLabel, $primaryTenant, null], [$label, $secondaryTenant, 'secondary']] as [$retryLabel, $tenant, $selection]) {
        $retry = $provisioner->provision($retryLabel, $selection);
        verifyStep35(! $retry->created && $retry->tenantId === $tenant->id, 'Healthy retry did not use saved identity.');
    }

    config(['tenant_servers.default' => 'primary']);
    $retry = $provisioner->provision($label);
    verifyStep35(! $retry->created && $retry->tenantId === $secondaryTenant->id, 'Omitted secondary retry did not use saved placement.');
    verifyStep35Placement($secondaryTenant, 'secondary', $second, $first);

    $connections = [];
    $conflict = null;
    try {
        $provisioner->provision($label, 'primary');
    } catch (TenantProvisioningFailed $exception) {
        $conflict = $exception;
    }
    verifyStep35($conflict?->phase === 'server assignment' && $connections === [], 'Conflicting retry reached a provisioning connection.');
    verifyStep35Placement($secondaryTenant, 'secondary', $second, $first);
    verifyStep35(DB::getDefaultConnection() === 'central' && ! tenancy()->initialized, 'Central context was not restored.');
    verifyStep35(config('database') === $databaseConfig, 'Database configuration changed.');
    verifyStep35(
        array_intersect(['provisioning_admin', 'provisioning_tenant', 'provisioning_restricted'], array_keys(DB::getConnections())) === [],
        'An operation connection is still registered.',
    );
    foreach ([$label, $primaryLabel, $defaultLabel] as $checkedLabel) {
        ProvisioningProbe::assertCentralAndUnlocked($checkedLabel);
    }

    echo "PASS selected provisioning, stored placement, conflicting retry, and connection teardown\n";
} finally {
    config(['tenant_servers' => $original]);
    $fixtures->cleanup();
}
```

## Verify in a disposable testing project

Use the same shell as the backup command. The test stack copies source when the app starts and has separate volumes for each PostgreSQL server. The cleanup below restores the original playground and refreshes the copied file before removing this disposable project. The full regression script uses its own disposable project.

```bash
bash -s -- "${step35_backup:?}" <<'BASH'
set -euo pipefail
backup=${1:?Missing playground backup}
test -f "$backup"
project="crownfalcon-step35-$(date +%s)-$$"
compose() {
    docker compose -p "${project:?}" -f docker-compose.testing.yaml "$@"
}
cleanup() {
    result=$?
    trap - EXIT
    if cp -p "$backup" playground.php && cmp -s "$backup" playground.php; then
        app_id=""
        app_id=$(compose ps -q app) || result=1
        if [[ -n "$app_id" ]]; then
            compose cp playground.php app:/var/www/html/playground.php || result=1
        fi
        rm -f "$backup" || result=1
    else
        printf 'Restore playground.php from %s\n' "$backup" >&2
        result=1
    fi
    if compose down --volumes --remove-orphans; then
        remaining_containers=""
        remaining_volumes=""
        remaining_networks=""
        remaining_containers=$(docker ps -aq --filter "label=com.docker.compose.project=$project") || result=1
        remaining_volumes=$(docker volume ls -q --filter "label=com.docker.compose.project=$project") || result=1
        remaining_networks=$(docker network ls -q --filter "label=com.docker.compose.project=$project") || result=1
        if [[ -n "$remaining_containers$remaining_volumes$remaining_networks" ]]; then
            result=1
        fi
    else
        result=1
    fi
    if [[ $result -ne 0 ]]; then
        printf 'If cleanup failed, retry docker compose -p %s -f docker-compose.testing.yaml down --volumes --remove-orphans\n' "$project" >&2
    fi
    exit "$result"
}
trap cleanup EXIT
printf 'Disposable project %s\n' "$project"
php -l playground.php
npm ci
npm run build
compose config --quiet
compose up --build -d --wait --wait-timeout 240 app nginx worker-central worker-tenant
for service in app worker-central worker-tenant; do
    printf '%s: ' "$service"
    compose exec -T --user www-data "$service" php playground.php registry
done
compose run --rm -T tests php playground.php registry < /dev/null
compose run --rm -T tests php playground.php verify < /dev/null

cp -p "$backup" playground.php
cmp -s "$backup" playground.php
compose cp playground.php app:/var/www/html/playground.php
compose run --rm -T tests vendor/bin/pest --compact --fail-on-skipped \
    plugins/islamdev/core/tests/Feature/Tenancy/Platform \
    plugins/islamdev/core/tests/Feature/Tenancy/Provisioning \
    plugins/islamdev/core/tests/Feature/Tenancy/TenantMigrationScopeTest.php < /dev/null
BASH

# Run after the isolated checks pass.
bash tests/Support/check-infrastructure.sh --skip-build
git diff --check HEAD
git status --short
```

Expect four `PASS registry` lines and one `PASS selected provisioning, stored placement, conflicting retry, and connection teardown` line. The primary and secondary catalogs must agree with their central assignments, and eligible migrations and recovery regressions must pass without skips. Capture focused and full-suite totals and the infrastructure completion line.

If provisioning reports uncertain registration or incomplete cleanup, use the central registry and selected server to inspect the named resources. Preserve registered or uncertain resources. The disposable project teardown removes its two isolated database volumes, including any fixtures left by a failed acceptance check. For a failed full regression run, follow the infrastructure script’s printed cleanup instructions for its exact project.

## Review handoff

Provide the applied diff, map validation and formatting output, all five acceptance lines, focused and complete suite totals, and infrastructure and cleanup results. Keep Step 35 current until its diff and checks are accepted.
