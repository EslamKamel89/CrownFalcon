<?php

namespace IslamDev\Core\Security\Permissions;

use Illuminate\Support\Facades\DB;
use IslamDev\Core\Security\Models\ScopedPermission;
use LogicException;

final class CorePermissionCatalogue
{
    public const string AccessPanel = 'core.panel.access';

    public const string ViewUsers = 'core.users.view';

    public const string ManageUsers = 'core.users.manage';

    public const string ViewRoles = 'core.roles.view';

    public const string ManageRoles = 'core.roles.manage';

    public const string ViewSettings = 'core.settings.view';

    public const string ManageSettings = 'core.settings.manage';

    /** @return list<string> */
    public function names(): array
    {
        return [
            self::AccessPanel,
            self::ViewUsers,
            self::ManageUsers,
            self::ViewRoles,
            self::ManageRoles,
            self::ViewSettings,
            self::ManageSettings,
        ];
    }

    public function initialize(?string $tenantKey): void
    {
        $activeTenantKey = tenancy()->initialized ? (string) tenant()->getTenantKey() : null;
        $expectedConnection = $tenantKey === null ? config('tenancy.database.central_connection') : 'tenant';

        if ($activeTenantKey !== $tenantKey || DB::getDefaultConnection() !== $expectedConnection) {
            throw new LogicException('The requested permission catalogue scope is not active.');
        }

        $guard = $tenantKey === null ? 'web' : 'tenant';

        foreach ($this->names() as $name) {
            ScopedPermission::query()->firstOrCreate(['name' => $name, 'guard_name' => $guard]);
        }
    }
}
