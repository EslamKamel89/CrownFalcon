<?php

declare(strict_types=1);

namespace IslamDev\Core\Tenancy;

use Illuminate\Database\PostgresConnection;
use RuntimeException;

/** Verified placement paired with its live handle, valid for one operation. */
final readonly class TenantDatabase
{
    /**
     * Keep scope and storage together after verifying the PostgreSQL session.
     *
     * @param  string  $id  Registered UUID.
     * @param  string  $serverId  Stable placement.
     * @param  PostgresConnection  $connection  Operation-local handle.
     */
    private function __construct(
        public string $id,
        public string $serverId,
        public PostgresConnection $connection,
    ) {}

    /**
     * Confirm the connected server, database, login, effective role and restricted privileges.
     * Reject ambiguous IPv4 resolution and direct connections to any other destination.
     *
     * @param  PostgresConnection  $connection  Newly opened connection owned by the caller.
     * @param  TenantNames  $names  Expected database and role for this UUID.
     * @param  string  $serverId  Registry placement.
     * @param  array{host:string, port:int}  $endpoint  Configured direct PostgreSQL endpoint.
     * @return self Verified scope for one operation.
     *
     * @throws RuntimeException When the session cannot prove its identity.
     */
    public static function verify(PostgresConnection $connection, TenantNames $names, string $serverId, array $endpoint): self
    {
        /** @var ?\stdClass $session */
        $session = $connection->selectOne(<<<'SQL'
            SELECT host(inet_server_addr()) AS address, inet_server_port() AS port,
                   current_database() AS database, session_user AS login, current_user AS effective
            FROM pg_catalog.pg_roles AS login_role
            WHERE rolname = current_user AND rolcanlogin AND NOT rolsuper AND NOT rolcreatedb
                AND NOT rolcreaterole AND NOT rolreplication AND NOT rolbypassrls
                AND NOT EXISTS (SELECT 1 FROM pg_catalog.pg_auth_members WHERE member = login_role.oid)
                AND NOT EXISTS (SELECT 1 FROM pg_catalog.pg_database
                    WHERE datname = current_database() AND datdba = login_role.oid)
            SQL);
        $addresses = gethostbynamel($endpoint['host']);
        if (
            $session === null || ! TenantServers::matchesEndpoint($endpoint, $addresses, $session->address, $session->port)
            || $session->database !== $names->database || $session->login !== $names->role
            || $session->effective !== $session->login
        ) {
            throw new RuntimeException('Tenant session mismatch.');
        }

        return new self($names->id, $serverId, $connection);
    }
}
