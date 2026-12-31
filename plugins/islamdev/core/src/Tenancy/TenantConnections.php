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
use stdClass;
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
     * @return TenantDatabase Verified scope whose handle run() must release.
     *
     * @throws RuntimeException For missing placement, credentials or failed session verification.
     */
    private function open(string $tenantId): TenantDatabase
    {
        $connection = null;
        try {
            if (! preg_match('/^[a-f0-9]{8}-(?:[a-f0-9]{4}-){3}[a-f0-9]{12}$/D', $tenantId)) {
                throw new RuntimeException('Invalid tenant key.');
            }

            /** @var ?stdClass $row */
            $row = $this->central->table('tenants')->where('id', $tenantId)
                ->first(['id', 'server_id', 'tenancy_db_name', 'runtime_credentials']);
            if ($row === null || $row->id !== $tenantId) {
                throw new RuntimeException('Unknown tenant.');
            }

            $endpoint = $this->servers->endpoint($row->server_id);
            $connection = $this->connect($row, $endpoint);

            return TenantDatabase::verify($connection, $tenantId, $row->server_id, $endpoint);
        } catch (Throwable) {
            $connection?->disconnect();
            throw new RuntimeException('Tenant connection unavailable.');
        }
    }

    /**
     * Check the sealed pair against the Step 07 naming contract before opening a socket.
     * Keep the password outside Laravel configuration, events and reconnect callbacks.
     *
     * @param  stdClass  $row  Central registration selected by run().
     * @param  array{host:string, port:int}  $endpoint  Validated destination.
     * @return PostgresConnection Unverified handle owned by run().
     *
     * @throws Throwable For incomplete credentials, invalid ciphertext or failed login.
     */
    private function connect(#[SensitiveParameter] stdClass $row, array $endpoint): PostgresConnection
    {
        $suffix = str_replace('-', '', $row->id);
        if ($row->tenancy_db_name !== 'cf_t_'.$suffix || ! is_string($row->runtime_credentials)) {
            throw new RuntimeException('Missing registration data.');
        }

        $plaintext = $this->encrypter->decryptString($row->runtime_credentials);
        $pair = json_decode($plaintext, false, 3, JSON_THROW_ON_ERROR);
        if (
            ! is_array($pair) || count($pair) !== 2 || $pair[0] !== 'cf_u_'.$suffix
            || ! is_string($pair[1]) || trim($pair[1]) === '' || str_contains($pair[1], "\0")
        ) {
            throw new RuntimeException('Invalid login pair.');
        }

        /** @var array{0:string, 1:string} $pair */
        [$username, $password] = $pair;
        $dsn = "pgsql:host={$endpoint['host']};port={$endpoint['port']};dbname={$row->tenancy_db_name};connect_timeout=3";
        $pdo = new PDO($dsn, $username, $password, [PDO::ATTR_EMULATE_PREPARES => false]);
        $connection = new PostgresConnection($pdo, $row->tenancy_db_name, config: ['name' => 'tenant', 'driver' => 'pgsql']);
        if ($this->central->getEventDispatcher() !== null) {
            $connection->setEventDispatcher($this->central->getEventDispatcher());
        }

        return $connection;
    }
}
