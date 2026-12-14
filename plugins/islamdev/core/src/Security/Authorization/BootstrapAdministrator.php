<?php

namespace IslamDev\Core\Security\Authorization;

use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;
use IslamDev\Core\Security\Models\ScopedPermission;
use IslamDev\Core\Security\Models\ScopedRole;
use IslamDev\Core\Security\Models\User;
use IslamDev\Core\Security\Permissions\CorePermissionCatalogue;
use IslamDev\Core\Tenancy\Models\Tenant;
use LogicException;

final class BootstrapAdministrator
{
    public function __construct(
        private CorePermissionCatalogue $catalogue,
        private CoreAccess $access,
        private AccessTransaction $transaction,
    ) {}

    public function run(string $target, string $userId): void
    {
        if ((string) (int) $userId !== $userId || (int) $userId < 1) {
            throw new InvalidArgumentException('Invalid local user ID.');
        }

        $key = null;
        if ($target !== 'platform') {
            if (! preg_match('/\Atenant:([^:\s]+)\z/', $target, $matches)) {
                throw new InvalidArgumentException('Invalid administrator target.');
            }

            $key = $matches[1];
        }

        $previous = tenancy()->initialized ? tenant() : null;
        $guard = Auth::getDefaultDriver();
        $locale = app()->getLocale();
        $principal = Auth::guard($guard)->hasUser() ? Auth::guard($guard)->user() : null;

        if ($previous !== null && DB::connection()->transactionLevel() > 0) {
            throw new LogicException('Finish the tenant transaction before switching context.');
        }

        try {
            if ($previous !== null) {
                tenancy()->end();
            }

            if ($key !== null) {
                $tenant = Tenant::query()->findOrFail($key);
                if ((string) $tenant->getTenantKey() !== $key) {
                    throw new InvalidArgumentException('Tenant key must match exactly.');
                }

                tenancy()->initialize($tenant);
            }

            Auth::shouldUse($this->access->guard());

            $this->transaction->run(function () use ($key, $userId): void {
                $user = User::query()->lockForUpdate()->findOrFail((int) $userId);
                $this->catalogue->initialize($key);
                $guard = $this->access->guard();
                $role = ScopedRole::query()->firstOrCreate([
                    'guard_name' => $guard,
                    'name' => CoreAccess::Administrator,
                ]);

                $permissions = ScopedPermission::query()->where('guard_name', $guard)
                    ->whereIn('name', $this->catalogue->names())->get();

                if ($role->permissions()->whereNotIn('permissions.id', $permissions->modelKeys())->exists()) {
                    throw new LogicException('Unexpected administrator permissions.');
                }

                if (! $this->access->complete($role)) {
                    $others = DB::table('model_has_roles')->where('role_id', $role->getKey())
                        ->where(function (Builder $query) use ($user): void {
                            $query->where('model_type', '!=', $user->getMorphClass())
                                ->orWhere('model_id', '!=', $user->getKey());
                        });

                    if ($others->exists()) {
                        throw new LogicException('Review existing role assignments.');
                    }

                    $role->givePermissionTo(...$permissions->all());
                }

                $user->assignRole($role);
                if (! $this->access->administrator($user)) {
                    throw new LogicException('Account cannot administer this scope.');
                }
            });
        } finally {
            if (tenancy()->initialized) {
                tenancy()->end();
            }

            if ($previous !== null) {
                tenancy()->initialize($previous);
            }

            Auth::shouldUse($guard);
            if ($principal !== null) {
                Auth::guard($guard)->setUser($principal);
            }
            app()->setLocale($locale);
        }
    }
}
