<?php

namespace IslamDev\Core\Tenancy\Services;

use IslamDev\Core\Tenancy\Models\Tenant;
use LogicException;
use SensitiveParameter;

final class TenantRuntimeConnectionResolver
{
    public function __construct(
        private TenantDatabaseServerResolver $servers,
        private TenantServerAssignment $assignments,
    ) {}

    /**
     * Resolve the assigned endpoint and restricted credentials without connecting.
     *
     * @return array{
     *     driver: string,
     *     url: null,
     *     host: string,
     *     port: int,
     *     charset: string,
     *     prefix: string,
     *     search_path: string,
     *     sslmode: string,
     *     options: array<int, int>,
     *     database: string,
     *     username: string,
     *     password: string
     * }
     */
    public function resolve(#[SensitiveParameter] Tenant $tenant): array
    {
        $serverId = $tenant->serverId();

        if ($serverId === TenantServerAssignment::LEGACY_SERVER_ID) {
            $this->assignments->currentServerId();
        }

        if (! in_array($tenant->getInternal('db_connection'), [null, 'central'], true)) {
            throw new LogicException('Tenant database connection override is not supported.');
        }

        $credentials = [];
        foreach (['database' => 'name', 'username' => 'username', 'password' => 'password'] as $option => $key) {
            $attribute = "tenancy_db_{$key}";
            $value = $tenant->getAttribute($attribute);

            if (! is_string($value) || $value === '') {
                throw new LogicException("Database configuration for {$attribute} is not set.");
            }

            $credentials[$option] = $value;
        }

        return array_merge($this->servers->resolve($serverId)['connection'], $credentials);
    }
}
