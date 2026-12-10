<?php

namespace IslamDev\Core\Security\Permissions;

use Illuminate\Cache\NullStore;
use Illuminate\Cache\Repository;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Facades\DB;
use Spatie\Permission\PermissionRegistrar;

final class ScopedPermissionRegistrar extends PermissionRegistrar
{
    private ?string $tenantKey = null;

    private int $relationVersion = 0;

    public function tenantKey(): ?string
    {
        return $this->tenantKey;
    }

    public function relationVersion(): int
    {
        return $this->relationVersion;
    }

    public function selectScope(?string $tenantKey): void
    {
        $this->tenantKey = $tenantKey;
        $this->initializeCache();
    }

    public function initializeCache(): void
    {
        parent::initializeCache();

        $scope = $this->tenantKey === null ? 'central' : 'tenant:'.hash('sha256', $this->tenantKey);
        $this->cacheKey .= ':scope:v1:'.$scope;
    }

    public function clearPermissionsCollection(): void
    {
        parent::clearPermissionsCollection();
        $this->invalidateAssignmentRelations();
    }

    public function invalidateAssignmentRelations(): void
    {
        $this->relationVersion++;
        $this->forgetWildcardPermissionIndex();
    }

    public function forgetCachedPermissions(): bool
    {
        $connection = DB::connection();
        $repository = $this->getCacheRepository();
        $key = $this->cacheKey;

        if ($connection->transactionLevel() > 0) {
            $connection->afterCommit(static function () use ($repository, $key): void {
                $repository->forget($key);
            });
        }

        try {
            return parent::forgetCachedPermissions();
        } finally {
            $this->clearPermissionsCollection();
        }
    }

    public function getPermissions(array $params = [], bool $onlyOne = false): Collection
    {
        if (DB::connection()->transactionLevel() === 0) {
            return parent::getPermissions($params, $onlyOne);
        }

        $repository = $this->cache;
        $this->cache = new Repository(new NullStore);
        parent::clearPermissionsCollection();

        try {
            return parent::getPermissions($params, $onlyOne);
        } finally {
            $this->cache = $repository;
            parent::clearPermissionsCollection();
        }
    }
}
