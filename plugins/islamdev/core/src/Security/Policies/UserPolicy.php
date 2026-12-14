<?php

namespace IslamDev\Core\Security\Policies;

use IslamDev\Core\Security\Authorization\CoreAccess;
use IslamDev\Core\Security\Models\User;
use IslamDev\Core\Security\Permissions\CorePermissionCatalogue as Catalogue;

final class UserPolicy
{
    public function __construct(private CoreAccess $access) {}

    public function viewAny(User $actor): bool
    {
        return $this->access->allows($actor, Catalogue::ViewUsers);
    }

    public function view(User $actor, User $target): bool
    {
        return $this->viewAny($actor) && $this->access->local($target)
            && User::query()->whereKey($target->getKey())->exists();
    }

    public function create(User $actor): bool
    {
        return $this->access->allows($actor, Catalogue::ManageUsers);
    }

    public function update(User $actor, User $target): bool
    {
        if (! $this->create($actor) || ! $this->access->administrator($actor) || ! $this->access->local($target)) {
            return false;
        }

        return ! $actor->is($target) && User::query()->whereKey($target->getKey())->exists()
            && $this->access->anotherAdministrator($target);
    }

    public function delete(User $actor, User $target): bool
    {
        return $this->update($actor, $target);
    }

    public function changeAccess(User $actor, User $target): bool
    {
        return $this->update($actor, $target) && $this->access->allows($actor, Catalogue::ManageRoles);
    }
}
