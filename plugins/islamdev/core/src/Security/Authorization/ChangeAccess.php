<?php

namespace IslamDev\Core\Security\Authorization;

use Closure;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Gate;
use IslamDev\Core\Security\Models\ScopedPermission;
use IslamDev\Core\Security\Models\ScopedRole;
use IslamDev\Core\Security\Models\User;
use IslamDev\Core\Security\Permissions\CorePermissionCatalogue;

final class ChangeAccess
{
    public function __construct(
        private CoreAccess $access,
        private AccessTransaction $transaction,
        private CorePermissionCatalogue $catalogue,
    ) {}

    public function removeRole(User $target, ScopedRole $role): void
    {
        $this->change('changeAccess', $target, function (User $user) use ($role): void {
            $user->removeRole($this->role($role));
        });
    }

    public function assignRole(User $target, ScopedRole $role): void
    {
        $this->change('changeAccess', $target, function (User $user) use ($role): void {
            $local = $this->role($role);
            if ($local->name === CoreAccess::Administrator) {
                throw new AuthorizationException;
            }

            $user->assignRole($local);
        });
    }

    public function revoke(User|ScopedRole $target, string $name): void
    {
        $this->change($target instanceof User ? 'changeAccess' : 'update', $target, function (User|ScopedRole $local) use ($name): void {
            if (! in_array($name, $this->catalogue->names(), true)) {
                throw new AuthorizationException;
            }

            $local->revokePermissionTo(ScopedPermission::query()->where('guard_name', $this->access->guard())
                ->where('name', $name)->firstOrFail());
        });
    }

    public function delete(User|ScopedRole $target): void
    {
        $this->change('delete', $target, static function (User|ScopedRole $local): void {
            $local->delete();
        });
    }

    private function role(ScopedRole $role): ScopedRole
    {
        if (! $this->access->local($role)) {
            throw new AuthorizationException;
        }

        return ScopedRole::query()->where('guard_name', $this->access->guard())->findOrFail($role->getKey());
    }

    /** @param Closure(User|ScopedRole): void $write */
    private function change(string $ability, User|ScopedRole $target, Closure $write): void
    {
        $this->transaction->run(function () use ($ability, $target, $write): void {
            $guard = $this->access->guard();
            $actor = Auth::guard($guard)->user();
            if (Auth::getDefaultDriver() !== $guard || ! $actor instanceof User
                || ! $this->access->local($actor) || ! $this->access->local($target)) {
                throw new AuthorizationException;
            }

            $local = $target instanceof User ? User::query()->findOrFail($target->getKey()) : $this->role($target);
            Gate::forUser(User::query()->findOrFail($actor->getKey()))->authorize($ability, $local);
            $write($local);
        });
    }
}
