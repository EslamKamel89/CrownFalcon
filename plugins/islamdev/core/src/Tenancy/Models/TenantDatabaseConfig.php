<?php

namespace IslamDev\Core\Tenancy\Models;

use SensitiveParameter;
use Stancl\Tenancy\DatabaseConfig;

final class TenantDatabaseConfig extends DatabaseConfig
{
    /**
     * @param  array<string, mixed>  $runtimeConnection
     */
    public function __construct(
        #[SensitiveParameter] Tenant $tenant,
        #[SensitiveParameter] private array $runtimeConnection,
    ) {
        parent::__construct($tenant);
    }

    /**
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
    public function connection(): array
    {
        return $this->runtimeConnection;
    }
}
