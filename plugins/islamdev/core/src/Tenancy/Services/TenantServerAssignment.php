<?php

namespace IslamDev\Core\Tenancy\Services;

use LogicException;
use SensitiveParameter;

final class TenantServerAssignment
{
    public const string LEGACY_SERVER_ID = 'primary';

    public function __construct(private TenantDatabaseServerResolver $servers) {}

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
     * @param  array<string, mixed>  $expected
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
