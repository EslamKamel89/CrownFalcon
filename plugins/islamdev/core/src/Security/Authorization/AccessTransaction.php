<?php

namespace IslamDev\Core\Security\Authorization;

use Closure;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;
use IslamDev\Core\Security\Models\User;
use IslamDev\Core\Security\Permissions\ScopedPermissionRegistrar;

final class AccessTransaction
{
    public function __construct(private CoreAccess $access) {}

    /** @param Closure(): void $write */
    public function run(Closure $write): void
    {
        DB::transaction(function () use ($write): void {
            DB::selectOne('select pg_advisory_xact_lock(57001, 57)', [], false);
            $write();

            $holders = User::query()->whereHas('roles', function (Builder $query): void {
                $query->where('roles.name', CoreAccess::Administrator)->where('roles.guard_name', $this->access->guard());
            });

            if (! $holders->lazyById()->contains(fn (User $user): bool => $this->access->administrator($user))) {
                throw new AuthorizationException('Bootstrap a usable local administrator first.');
            }

            app(ScopedPermissionRegistrar::class)->forgetCachedPermissions();
        });
    }
}
