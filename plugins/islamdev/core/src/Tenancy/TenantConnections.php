<?php

declare(strict_types=1);

namespace IslamDev\Core\Tenancy;

use Closure;
use Illuminate\Contracts\Encryption\StringEncrypter;
use Illuminate\Database\Connection;
use Illuminate\Database\PostgresConnection;
use LogicException;
use PDO;
use RuntimeException;
use SensitiveParameter;
use Throwable;

/** Own one unregistered PostgreSQL connection for the duration of a single operation. */
final readonly class TenantConnections
{
    /**
     * Use the central registry and the same key and endpoints as registration.
     *
     * @param  Connection  $central  Explicit registry connection.
     * @param  TenantServers  $servers  Trusted server configuration.
     * @param  StringEncrypter  $encrypter  Application encryption service.
     *
     * @throws RuntimeException When given another database owner.
     */
    public function __construct(
        private Connection $central,
        private TenantServers $servers,
        private StringEncrypter $encrypter,
    ) {
        if ($central->getName() !== 'central') {
            throw new RuntimeException('Central registry connection required.');
        }
    }

    /**
     * Verify ownership before dispatch. Never register a reconnectable tenant connection.
     * Only materialized values should leave the callback. Operation errors propagate unchanged.
     *
     * @template T
     *
     * @param  string  $tenantId  Trusted canonical UUID from the caller's boundary.
     * @param  Closure(TenantDatabase): T  $operation  Owns its authorization and transaction.
     * @return T Result after the connection has been released.
     *
     * @throws RuntimeException When registration, login or identity verification fails.
     * @throws LogicException When a callback leaves uncommitted work.
     * @throws Throwable For an operation failure.
     */
    public function run(string $tenantId, Closure $operation): mixed
    {
        $scope = $this->open($tenantId);
        try {
            $result = $operation($scope);
            if ($scope->connection->transactionLevel() !== 0) {
                throw new LogicException('Tenant operation left a transaction open.');
            }

            return $result;
        } finally {
            $scope->connection->disconnect();
        }
    }

    /**
     * Resolve only registered, canonical keys. Discard driver errors that can contain logins.
     *
     * @param  string  $tenantId  UUID from the trusted entry point.
     * @return TenantDatabase Verified scope. The caller must disconnect it in a finally block.
     *
     * @throws RuntimeException For missing placement, credentials or failed session verification.
     */
    public function open(string $tenantId): TenantDatabase
    {
        $connection = null;
        try {
            $names = new TenantNames($tenantId);
            $row = $this->central->table('tenants')->where('id', $tenantId)
                ->first(['id', 'server_id', 'tenancy_db_name', 'runtime_credentials']);
            if ($row === null || $row->id !== $tenantId || $row->tenancy_db_name !== $names->database
                || ! is_string($row->runtime_credentials)) {
                throw new RuntimeException('Missing registration data.');
            }

            $endpoint = $this->servers->endpoint($row->server_id);
            $plaintext = $this->encrypter->decryptString($row->runtime_credentials);
            $password = $names->runtimePassword($plaintext);
            $connection = $this->connect($names, $endpoint, $password);

            return TenantDatabase::verify($connection, $names, $row->server_id, $endpoint);
        } catch (Throwable) {
            $connection?->disconnect();
            throw new RuntimeException('Tenant connection unavailable.');
        }
    }

    /**
     * Keep the password outside Laravel configuration, events and reconnect callbacks.
     *
     * @param  TenantNames  $names  Validated local database and login.
     * @param  array{host:string, port:int}  $endpoint  Validated destination.
     * @param  string  $password  Restricted password from the verified pair.
     * @return PostgresConnection Unverified handle owned by open().
     *
     * @throws Throwable When the restricted login fails.
     */
    private function connect(TenantNames $names, array $endpoint, #[SensitiveParameter] string $password): PostgresConnection
    {
        $dsn = "pgsql:host={$endpoint['host']};port={$endpoint['port']};dbname={$names->database};connect_timeout=3";
        $pdo = new PDO($dsn, $names->role, $password, [PDO::ATTR_EMULATE_PREPARES => false]);
        $connection = new PostgresConnection($pdo, $names->database, config: ['name' => 'tenant', 'driver' => 'pgsql']);
        if ($this->central->getEventDispatcher() !== null) {
            $connection->setEventDispatcher($this->central->getEventDispatcher());
        }

        return $connection;
    }
}
