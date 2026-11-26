<?php

namespace IslamDev\Core\Tenancy\Models;

use Illuminate\Database\Eloquent\Attributes\Hidden;
use IslamDev\Core\Tenancy\Services\TenantRuntimeConnectionResolver;
use IslamDev\Core\Tenancy\Services\TenantServerAssignment;
use LogicException;
use Stancl\Tenancy\Contracts\TenantWithDatabase;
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
     * Return Stancl configuration for the assigned endpoint and restricted login.
     */
    public function database(): DatabaseConfig
    {
        return new TenantDatabaseConfig(
            $this,
            app(TenantRuntimeConnectionResolver::class)->resolve($this),
        );
    }
}
