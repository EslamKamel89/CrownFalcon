<?php

namespace IslamDev\Core\Security\Policies;

use IslamDev\Core\Security\Authorization\CoreAccess;
use IslamDev\Core\Security\Models\User;
use IslamDev\Core\Security\Permissions\CorePermissionCatalogue as Catalogue;

final class SettingsPolicy
{
    public function __construct(private CoreAccess $access) {}

    public function view(User $actor): bool
    {
        return $this->access->allows($actor, Catalogue::ViewSettings);
    }

    public function update(User $actor): bool
    {
        return $this->access->allows($actor, Catalogue::ManageSettings);
    }
}
