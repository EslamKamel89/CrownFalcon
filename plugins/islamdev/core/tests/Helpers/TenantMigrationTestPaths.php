<?php

namespace IslamDev\Core\Tests\Helpers;

use IslamDev\Core\Tenancy\Services\TenantMigrationPaths;
use Stancl\Tenancy\Contracts\Tenant;

final class TenantMigrationTestPaths extends TenantMigrationPaths
{
    /** @var array<string, list<string>> */
    public array $additionalByTenant = [];

    /** @return list<string> */
    protected function eligiblePaths(Tenant $tenant): array
    {
        return [
            ...parent::eligiblePaths($tenant),
            ...($this->additionalByTenant[(string) $tenant->getTenantKey()] ?? []),
        ];
    }
}
