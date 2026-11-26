<?php

namespace IslamDev\Core\Tenancy\Bootstrappers;

use Illuminate\Database\DatabaseManager as LaravelDatabaseManager;
use LogicException;
use SensitiveParameter;
use Stancl\Tenancy\Contracts\TenancyBootstrapper;
use Stancl\Tenancy\Contracts\Tenant;
use Stancl\Tenancy\Contracts\TenantWithDatabase;
use Stancl\Tenancy\Database\DatabaseManager;

final class TenantDatabaseBootstrapper implements TenancyBootstrapper
{
    public function __construct(
        private DatabaseManager $tenancyDatabase,
        private LaravelDatabaseManager $database,
    ) {}

    public function bootstrap(#[SensitiveParameter] Tenant $tenant): void
    {
        if (! $tenant instanceof TenantWithDatabase) {
            throw new LogicException('Tenant database configuration is required.');
        }

        $this->purgeTenantConnectionVariants();
        $this->tenancyDatabase->connectToTenant($tenant);
    }

    public function revert(): void
    {
        $this->purgeTenantConnectionVariants();
        $this->tenancyDatabase->reconnectToCentral();
    }

    private function purgeTenantConnectionVariants(): void
    {
        $this->database->purge('tenant::read');
        $this->database->purge('tenant::write');
    }
}
