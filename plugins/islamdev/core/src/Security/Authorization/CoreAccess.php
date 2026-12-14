<?php

namespace IslamDev\Core\Security\Authorization;

use Illuminate\Database\Eloquent\Builder;
use IslamDev\Core\Security\Models\ScopedRole;
use IslamDev\Core\Security\Models\User;
use IslamDev\Core\Security\Permissions\CorePermissionCatalogue as Catalogue;
use IslamDev\Core\Security\Permissions\ScopedPermissionRegistrar;

final class CoreAccess {
    public const string Administrator = 'core-administrator';

    public function __construct(private Catalogue $catalogue) {
    }

    public function guard(): string {
        return tenancy()->initialized ? 'tenant' : 'web';
    }
    /**
     * Prevent a model loaded from one database assume with ID 15 from being trusted inside another,
     * even when both databases contain user ID 15
     * @param User|ScopedRole $model
     * @return bool
     */
    public function local(User|ScopedRole $model): bool {
        $key = tenancy()->initialized ? (string) tenant()->getTenantKey() : null;
        // $model->getKey() get's the id of the model
        return $model->exists && $model->getKey() !== null && ! $model->isDirty('id')
            && app(ScopedPermissionRegistrar::class)->tenantKey() === $key
            && $model->isInCurrentPermissionScope();
    }

    public function allows(User $actor, string $ability): bool {
        if (! $this->local($actor) || ! in_array($ability, $this->catalogue->names(), true)) {
            return false;
        }

        $user = User::query()->with(['permissions', 'roles.permissions'])->find($actor->getKey());
        if ($user === null) {
            return false;
        }

        $guard = $this->guard();
        $names = $user->permissions->whereStrict('guard_name', $guard)->pluck('name');
        foreach ($user->roles->whereStrict('guard_name', $guard) as $role) {
            $names = $names->concat($role->permissions->whereStrict('guard_name', $guard)->pluck('name'));
        }

        return $names->containsStrict(Catalogue::AccessPanel) && $names->containsStrict($ability);
    }

    public function administrator(User $user): bool {
        if (! $this->local($user)) {
            return false;
        }

        $account = User::query()->find($user->getKey());
        if (
            $account === null || trim((string) $account->email) === ''
            || password_get_info((string) $account->getAuthPassword())['algo'] === null
        ) {
            return false;
        }

        $role = $account->roles()->where('roles.guard_name', $this->guard())
            ->where('roles.name', self::Administrator)->first();

        return $role !== null && $this->complete($role);
    }

    public function complete(ScopedRole $role): bool {
        return $this->local($role) && $role->guard_name === $this->guard()
            && array_diff($this->catalogue->names(), $role->permissions()
                ->where('permissions.guard_name', $this->guard())->pluck('permissions.name')->all()) === [];
    }

    public function anotherAdministrator(User $target): bool {
        if (! $this->local($target)) {
            return false;
        }

        return User::query()->whereKeyNot($target->getKey())
            ->whereHas('roles', fn(Builder $query): Builder => $query->where('roles.guard_name', $this->guard())
                ->where('roles.name', self::Administrator))
            ->lazyById()->contains(fn(User $user): bool => $this->administrator($user));
    }
}
