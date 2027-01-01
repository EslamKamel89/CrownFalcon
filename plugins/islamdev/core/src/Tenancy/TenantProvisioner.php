<?php

declare(strict_types=1);

namespace IslamDev\Core\Tenancy;

use PgSql\Connection;
use RuntimeException;
use SensitiveParameter;
use SensitiveParameterValue;
use Throwable;

/** Create isolated PostgreSQL resources without registering a tenant or exposing operator sessions. */
class TenantProvisioner {
    /** @param TenantServers $servers Explicit endpoints without operator secrets. */
    public function __construct(private readonly TenantServers $servers) {
    }


    /**
     * Create only fresh resources. PostgreSQL database creation cannot join a transaction.
     * A collision never authorizes adoption or deletion of an existing resource.
     *
     * @param  string  $id  Caller-generated canonical registration UUID.
     * @param  string  $label  Candidate subdomain.
     * @param  string  $serverId  Assigned endpoint key.
     * @param  array<string,array{username:string,password:string}>  $provisioningLogins  Operator inputs by server.
     * @return ProvisionedTenant Values for the subsequent registry operation.
     *
     * @throws RuntimeException For invalid inputs, unavailable placement, setup or cleanup failure.
     */
    public function provision(string $id, string $label, string $serverId, #[SensitiveParameter] array $provisioningLogins): ProvisionedTenant {
        $label = TenantNames::normalizeLabel($label);
        $names = new TenantNames($id);
        $target = $this->servers->provisioningTarget($serverId, $provisioningLogins);
        $tenantPassword = new SensitiveParameterValue(bin2hex(random_bytes(32)));

        $admin = $this->connect($target, 'postgres');
        $role = null;
        $database = null;
        try {
            $this->execute($admin, "CREATE ROLE {$names->role} NOLOGIN");
            $role = $names->role;
            $this->denySharedAccess($admin, $role);

            $this->execute($admin, "CREATE DATABASE {$names->database} TEMPLATE template0 ALLOW_CONNECTIONS false");
            $database = $names->database;
            $this->execute($admin, "REVOKE ALL ON DATABASE $database FROM PUBLIC");
            $this->execute($admin, "ALTER DATABASE $database ALLOW_CONNECTIONS true");
            $tenant = $this->connect($target, $database);
            try {
                $this->initialize($tenant, $role, $tenantPassword);
            } finally {
                pg_close($tenant);
            }

            $this->execute($admin, "GRANT CONNECT ON DATABASE $database TO $role");
            $this->execute($admin, "ALTER ROLE $role LOGIN");
        } catch (Throwable) {
            $this->cleanup($admin, $database, $role);
            throw new RuntimeException('Tenant provisioning failed.');
        } finally {
            pg_close($admin);
        }

        return new ProvisionedTenant($id, $label, $serverId, $tenantPassword);
    }



    /**
     * Open a dedicated session and verify its target before administrative SQL.
     *
     * @param  ProvisioningTarget  $target  Validated server and operator login.
     * @param  string  $database  Maintenance database or generated tenant name.
     * @return Connection Caller-owned private connection.
     *
     * @throws RuntimeException For rejected authentication or a different target.
     */
    private function connect(ProvisioningTarget $target, string $database): Connection {
        /** @var array{username:string,password:string} $pair */
        $pair = $target->login->getValue();
        $endpoint = $target->endpoint;
        $user = addcslashes($pair['username'], "\\'");
        $provisioningPassword = addcslashes($pair['password'], "\\'");
        $dsn = "host={$endpoint['host']} port={$endpoint['port']} dbname=$database connect_timeout=3";
        try {
            $connection = @pg_connect("$dsn user='$user' password='$provisioningPassword'", PGSQL_CONNECT_FORCE_NEW);
            if (! $connection) {
                throw new RuntimeException;
            }
            $result = @pg_query($connection, 'SELECT host(inet_server_addr()), inet_server_port(), current_database(), current_user');
            $identity = $result ? pg_fetch_row($result) : false;
            $addresses = gethostbynamel($endpoint['host']);
            if (
                $identity === false || ! TenantServers::matchesEndpoint($endpoint, $addresses, $identity[0], (int) $identity[1])
                || $identity[2] !== $database || $identity[3] !== $pair['username']
            ) {
                throw new RuntimeException;
            }

            return $connection;
        } catch (Throwable) {
            if (isset($connection) && $connection instanceof Connection) {
                pg_close($connection);
            }
            throw new RuntimeException('Provisioning server unavailable.');
        }
    }

    /**
     * @param  Connection  $admin  Maintenance session.
     * @param  string  $role  Newly created role without login.
     * @return void Reject clusters where PUBLIC already grants access elsewhere.
     *
     * @throws RuntimeException For a failed check or accessible foreign database.
     */
    private function denySharedAccess(Connection $admin, string $role): void {
        $result = @pg_query_params($admin, "SELECT 1 FROM pg_database WHERE datallowconn
            AND has_database_privilege($1, oid, 'CONNECT') LIMIT 1", [$role]);
        if (! $result || pg_num_rows($result) !== 0) {
            throw new RuntimeException('Shared database access detected.');
        }
    }

    /**
     * @param  Connection  $tenant  Operator session on the new database.
     * @param  string  $role  Restricted role for this tenant.
     * @param  SensitiveParameterValue  $tenantPassword  Generated password encrypted by libpq.
     * @return void Installs vector and allows local migrations without granting database ownership.
     *
     * @throws RuntimeException For setup failure.
     */
    private function initialize(Connection $tenant, string $role, SensitiveParameterValue $tenantPassword): void {
        $this->execute($tenant, 'REVOKE ALL ON SCHEMA public FROM PUBLIC');
        $this->execute($tenant, 'CREATE EXTENSION vector WITH SCHEMA public');
        $this->execute($tenant, "GRANT USAGE, CREATE ON SCHEMA public TO $role");
        if (! @pg_change_password($tenant, $role, $tenantPassword->getValue())) {
            throw new RuntimeException('Password setup failed.');
        }
    }

    /**
     * @param  Connection  $connection  Selected operator session.
     * @param  string  $sql  One DDL statement built solely from validated identifiers.
     * @return void Confirms success before the caller records ownership.
     *
     * @throws RuntimeException For rejected DDL.
     */
    protected function execute(Connection $connection, string $sql): void {
        if (! @pg_query($connection, $sql)) {
            throw new RuntimeException('PostgreSQL operation failed.');
        }
    }

    /**
     * @param  Connection  $admin  Original maintenance session.
     * @param  ?string  $database  Database created here, null before successful creation.
     * @param  ?string  $role  Role created here, null on collision.
     * @return void Remove owned resources in dependency order without forcing other sessions off.
     *
     * @throws RuntimeException When cleanup requires operator attention.
     */
    private function cleanup(Connection $admin, ?string $database, ?string $role): void {
        try {
            if ($database !== null) {
                $this->execute($admin, "DROP DATABASE $database");
            }
            if ($role !== null) {
                $this->execute($admin, "DROP ROLE $role");
            }
        } catch (Throwable) {
            throw new RuntimeException('Tenant provisioning failed. Inspect remaining resources before retrying.');
        }
    }
}
