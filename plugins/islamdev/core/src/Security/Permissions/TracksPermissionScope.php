<?php

namespace IslamDev\Core\Security\Permissions;

use Illuminate\Support\Facades\DB;
use IslamDev\Core\Security\Models\ScopedPermission;
use IslamDev\Core\Security\Models\ScopedRole;
use LogicException;

trait TracksPermissionScope
{
    private ?string $permissionTenantKey = null;

    private int $permissionRelationVersion = -1;

    public function initializeTracksPermissionScope(): void
    {
        $registrar = app(ScopedPermissionRegistrar::class);
        $this->permissionTenantKey = $registrar->tenantKey();
        $this->permissionRelationVersion = $registrar->relationVersion();
    }

    public function isInCurrentPermissionScope(): bool
    {
        $activeTenantKey = app(ScopedPermissionRegistrar::class)->tenantKey();
        $currentConnection = DB::getDefaultConnection();
        $owningConnection = $this->getConnectionName() ?? $currentConnection;
        $expectedConnection = $activeTenantKey === null ? config('tenancy.database.central_connection') : 'tenant';

        return $this->permissionTenantKey === $activeTenantKey
            && $currentConnection === $expectedConnection
            && $owningConnection === $expectedConnection;
    }

    protected function requireCurrentPermissionScope(): void
    {
        if (! $this->isInCurrentPermissionScope()) {
            throw new LogicException('Resolve the authorization model inside its owning database scope.');
        }
    }

    protected function permissionInputIsLocal(mixed $model): bool
    {
        return (! $model instanceof ScopedRole && ! $model instanceof ScopedPermission)
            || $model->isInCurrentPermissionScope();
    }

    protected function requireLocalPermissionInput(mixed $model): void
    {
        if (! $this->permissionInputIsLocal($model)) {
            throw new LogicException('Resolve the role or permission inside its owning database scope.');
        }
    }

    public function relationLoaded(mixed $key): bool
    {
        $this->synchronizePermissionRelations($key);

        return parent::relationLoaded($key);
    }

    public function setRelation(mixed $relation, mixed $value): static
    {
        $this->synchronizePermissionRelations($relation);

        return parent::setRelation($relation, $value);
    }

    private function synchronizePermissionRelations(mixed $relation): void
    {
        if (! in_array($relation, ['roles', 'permissions', 'users'], true)) {
            return;
        }

        $this->requireCurrentPermissionScope();
        $version = app(ScopedPermissionRegistrar::class)->relationVersion();

        if ($this->permissionRelationVersion !== $version) {
            unset($this->relations['roles'], $this->relations['permissions'], $this->relations['users']);
            $this->permissionRelationVersion = $version;
        }
    }
}
