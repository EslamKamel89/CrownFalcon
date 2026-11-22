<?php

namespace IslamDev\Core\Tenancy\Models;

use Illuminate\Database\Eloquent\Attributes\Hidden;
use IslamDev\Core\Tenancy\Services\TenantServerAssignment;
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
        return ['id', 'created_at', 'updated_at', 'server_id', 'tenancy_db_name', 'tenancy_db_username', 'tenancy_db_password'];
    }

    /**
     * Require explicit configured placement whenever a registry model is saved.
     * Existing assignments cannot be edited, even to another configured server.
     * Stops before saving; the database trigger also protects bulk/quiet updates.
     */
    protected static function booted(): void
    {
        static::saving(function (self $tenant): void {
            if ($tenant->exists && $tenant->isDirty('server_id')) {
                throw new LogicException('Tenant database server assignment cannot be changed.');
            }

            $tenant->serverId();
        });
    }

    /**
     * Return this tenant's explicit configured server ID, without any fallback.
     * Missing/removed assignments stop with safe errors. Does not connect or save.
     */
    public function serverId(): string
    {
        return app(TenantServerAssignment::class)->validate($this->getAttribute('server_id'));
    }

    /**
     * Return the existing restricted-credential database configuration.
     * Requires placement that current routing can honor and all three credentials.
     * Refuses missing/unknown/non-primary placement before a tenant connection is made.
     * Does not move resources or merge administrator credentials into runtime settings.
     */
    public function database(): DatabaseConfig
    {
        app(TenantServerAssignment::class)->assertCurrentServer($this->serverId());

        if (! in_array($this->getInternal('db_connection'), [null, 'central'], true)) {
            throw new LogicException('Tenant database connection override is not supported.');
        }

        foreach (['tenancy_db_name', 'tenancy_db_username', 'tenancy_db_password'] as $key) {
            if (! is_string($this->getAttribute($key)) || $this->getAttribute($key) === '') {
                throw new LogicException("Database configuration for {$key} is not set.");
            }
        }

        return $this->databaseConfiguration();
    }
}
