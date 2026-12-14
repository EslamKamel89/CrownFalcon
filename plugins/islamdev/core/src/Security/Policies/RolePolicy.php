<?php

namespace IslamDev\Core\Security\Policies;

use IslamDev\Core\Security\Authorization\CoreAccess;
use IslamDev\Core\Security\Models\ScopedRole;
use IslamDev\Core\Security\Models\User;
use IslamDev\Core\Security\Permissions\CorePermissionCatalogue as Catalogue;

final class RolePolicy
{
    public function __construct(private CoreAccess $access) {}

    public function viewAny(User $actor): bool
    {
        return $this->access->allows($actor, Catalogue::ViewRoles);
    }

    public function view(User $actor, ScopedRole $target): bool
    {
        return $this->viewAny($actor) && $this->access->local($target)
            && ScopedRole::query()->where('guard_name', $this->access->guard())->whereKey($target->getKey())->exists();
    }

    public function create(User $actor): bool
    {
        return $this->access->allows($actor, Catalogue::ManageRoles);
    }

    public function update(User $actor, ScopedRole $target): bool
    {
        if (! $this->create($actor) || ! $this->access->administrator($actor) || ! $this->access->local($target)) {
            return false;
        }

        $role = ScopedRole::query()->where('guard_name', $this->access->guard())->find($target->getKey());

        return $role !== null && $role->name !== CoreAccess::Administrator
            && ! $actor->roles()->whereKey($role->getKey())->exists();
    }

    public function delete(User $actor, ScopedRole $target): bool
    {
        return $this->update($actor, $target);
    }
}
