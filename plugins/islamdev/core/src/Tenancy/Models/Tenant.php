<?php

namespace IslamDev\Core\Tenancy\Models;

use Illuminate\Database\Eloquent\Attributes\Hidden;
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
        return ['id', 'created_at', 'updated_at', 'tenancy_db_name', 'tenancy_db_username', 'tenancy_db_password'];
    }

    public function database(): DatabaseConfig
    {
        foreach (['tenancy_db_name', 'tenancy_db_username', 'tenancy_db_password'] as $key) {
            if (! is_string($this->getAttribute($key)) || $this->getAttribute($key) === '') {
                throw new LogicException("Database configuration for {$key} is not set.");
            }
        }

        return $this->databaseConfiguration();
    }
}
