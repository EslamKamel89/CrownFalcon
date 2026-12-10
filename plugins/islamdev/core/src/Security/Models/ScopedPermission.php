<?php

namespace IslamDev\Core\Security\Models;

use Illuminate\Database\Connection;
use IslamDev\Core\Security\Permissions\TracksPermissionScope;
use Spatie\Permission\Contracts\Permission as PermissionContract;
use Spatie\Permission\Models\Permission;

final class ScopedPermission extends Permission
{
    use TracksPermissionScope;

    public function getConnection(): Connection
    {
        $this->requireCurrentPermissionScope();

        return parent::getConnection();
    }

    public function filterPermission(mixed $permission, ?string $guardName = null): PermissionContract
    {
        $this->requireLocalPermissionInput($permission);

        return parent::filterPermission($permission, $guardName);
    }

    protected function ensureModelSharesGuard(mixed $roleOrPermission): void
    {
        parent::ensureModelSharesGuard($roleOrPermission);
        $this->requireLocalPermissionInput($roleOrPermission);
    }
}
