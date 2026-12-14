# Step 57 — Implement Core authorization policies and administrator bootstrap

[Approved milestone](../../docs/features/step-2-core-foundation-and-access-management/implementation.md#step-57--implement-core-authorization-policies-and-administrator-bootstrap) · Requires accepted Steps 01–56.

Both panels already persist Filament Authenticate middleware. LanguagePreference checks canAccessPanel at mount and save and locks the owner. Keep those checks and the shared Livewire snapshot/session checks. Add permission enforcement to their common admission method. Guest login, logout and personal language remain separate from managing scope settings.

## Apply from the repository root

Start from 4d0176e with dependencies installed and a clean working tree. Preserve unrelated work separately before dirty-file formatting. Check the existing local tenant migration edit before testing. No schema, dependencies, assets or routes change. Use the Core package paths below directly, since root generators target app/. Finish all replacements before booting. Coordinate rollout with operator access because ungranted accounts will lose panel admission.

```bash
git status --short --branch
git rev-parse HEAD origin/main
composer show --direct
mkdir -p plugins/islamdev/core/src/Security/{Authorization,Policies,Console/Commands}
```

Baseline versions include Laravel 13.30.1, Filament 5.7.8, Livewire 4.4.3 and Spatie Permission 8.3.0.

## Access rules

Read effective local grants from fresh relations, including historical direct grants. Require panel access plus the specific view or manage grant. Keep credential-bearing user changes and authorization changes restricted to fully equipped administrators. Reserve the local role `core-administrator` with all seven grants. Its name alone confers nothing. Disallow editing that role through normal management, changing one's own access, and editing a role one holds. Use the same serialized write boundary for destructive changes. The existing schema has no suspension flag. Count a persisted holder with a login email and a recognized password hash and all seven role grants. Operators must separately confirm credential possession.


### Create `plugins/islamdev/core/src/Security/Authorization/CoreAccess.php`

```php
<?php

namespace IslamDev\Core\Security\Authorization;

use Illuminate\Database\Eloquent\Builder;
use IslamDev\Core\Security\Models\ScopedRole;
use IslamDev\Core\Security\Models\User;
use IslamDev\Core\Security\Permissions\CorePermissionCatalogue as Catalogue;
use IslamDev\Core\Security\Permissions\ScopedPermissionRegistrar;

final class CoreAccess
{
    public const string Administrator = 'core-administrator';

    public function __construct(private Catalogue $catalogue) {}

    public function guard(): string
    {
        return tenancy()->initialized ? 'tenant' : 'web';
    }

    public function local(User|ScopedRole $model): bool
    {
        $key = tenancy()->initialized ? (string) tenant()->getTenantKey() : null;

        return $model->exists && $model->getKey() !== null && ! $model->isDirty('id')
            && app(ScopedPermissionRegistrar::class)->tenantKey() === $key
            && $model->isInCurrentPermissionScope();
    }

    public function allows(User $actor, string $ability): bool
    {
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

    public function administrator(User $user): bool
    {
        if (! $this->local($user)) {
            return false;
        }

        $account = User::query()->find($user->getKey());
        if ($account === null || trim((string) $account->email) === ''
            || password_get_info((string) $account->getAuthPassword())['algo'] === null) {
            return false;
        }

        $role = $account->roles()->where('roles.guard_name', $this->guard())
            ->where('roles.name', self::Administrator)->first();

        return $role !== null && $this->complete($role);
    }

    public function complete(ScopedRole $role): bool
    {
        return $this->local($role) && $role->guard_name === $this->guard()
            && array_diff($this->catalogue->names(), $role->permissions()
                ->where('permissions.guard_name', $this->guard())->pluck('permissions.name')->all()) === [];
    }

    public function anotherAdministrator(User $target): bool
    {
        if (! $this->local($target)) {
            return false;
        }

        return User::query()->whereKeyNot($target->getKey())
            ->whereHas('roles', fn (Builder $query): Builder => $query->where('roles.guard_name', $this->guard())
                ->where('roles.name', self::Administrator))
            ->lazyById()->contains(fn (User $user): bool => $this->administrator($user));
    }
}
```

### Create `plugins/islamdev/core/src/Security/Policies/UserPolicy.php`

```php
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
```

### Create `plugins/islamdev/core/src/Security/Policies/RolePolicy.php`

```php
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
```

### Create `plugins/islamdev/core/src/Security/Policies/SettingsPolicy.php`

```php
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
```

## Serialize access changes

Use one transaction-scoped PostgreSQL advisory lock per database. Take it before resolving grants and checking policies. The authenticated actor comes from the owning guard. Pass scoped subjects, never request-selected connections. Raw Eloquent, pivot and Spatie methods are trusted persistence primitives and do not authorize callers. Keep them out of action handlers. Creation permission covers a bare account or empty nonreserved role only. No management UI, password recovery, suspension or settings store is introduced here.

### Create `plugins/islamdev/core/src/Security/Authorization/AccessTransaction.php`

```php
<?php

namespace IslamDev\Core\Security\Authorization;

use Closure;
use Illuminate\Auth\Access\AuthorizationException;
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

            $holders = User::query()->whereHas('roles', function (\Illuminate\Database\Eloquent\Builder $query): void {
                $query->where('roles.name', CoreAccess::Administrator)->where('roles.guard_name', $this->access->guard());
            });

            if (! $holders->lazyById()->contains(fn (User $user): bool => $this->access->administrator($user))) {
                throw new AuthorizationException('Bootstrap a usable local administrator first.');
            }

            app(ScopedPermissionRegistrar::class)->forgetCachedPermissions();
        });
    }
}
```

### Create `plugins/islamdev/core/src/Security/Authorization/ChangeAccess.php`

```php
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
```

## Bootstrap and recovery

Restrict shell and deployment access to trusted operators. The entry point requires console execution and an explicit acknowledgement. The flag confirms intent, shell access supplies authority. Do not expose the operation through HTTP, Livewire, generic command runners or untrusted jobs. Step 63 can call the operation after independently authorizing onboarding. Pass exactly `platform` or `tenant:<registered key>` and a canonical positive decimal local user ID. No implicit current target, authentication, account creation or credential changes.

Reserve the role name before rollout. Inspect existing holders and grants before adopting a matching legacy role. Reject foreign grants and incomplete roles shared with other principals to avoid silently elevating them. A normal retry repairs a missing catalogue, incomplete unassigned role, missing assignment or partial grant for the selected account. Use a second verified local account before retiring an administrator. For an ambiguous legacy collision stop and reconcile the role through a reviewed migration before retrying. Never disable admission checks.


### Create `plugins/islamdev/core/src/Security/Authorization/BootstrapAdministrator.php`

```php
<?php

namespace IslamDev\Core\Security\Authorization;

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
                        ->where(function (\Illuminate\Database\Query\Builder $query) use ($user): void {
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
```

### Create `plugins/islamdev/core/src/Security/Console/Commands/BootstrapAdministratorCommand.php`

```php
<?php

namespace IslamDev\Core\Security\Console\Commands;

use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;
use IslamDev\Core\Security\Authorization\BootstrapAdministrator;
use Throwable;

#[Signature('core:bootstrap-administrator {target} {user} {--confirm-grant}')]
#[Description('Grant the local Core administrator role to an existing account')]
final class BootstrapAdministratorCommand extends Command
{
    public function handle(BootstrapAdministrator $bootstrap): int
    {
        if (! app()->runningInConsole() || ! $this->option('confirm-grant')) {
            $this->error('A trusted console operator must pass --confirm-grant.');

            return self::FAILURE;
        }

        try {
            $bootstrap->run((string) $this->argument('target'), (string) $this->argument('user'));
        } catch (Throwable) {
            $this->error('Setup failed. Verify the scope, database, local account and reserved role before retrying.');

            return self::FAILURE;
        }

        $this->info('Local Core administrator confirmed.');

        return self::SUCCESS;
    }
}
```

## Wire admission, policies and console registration

Reserve the policy ability strings in the User hook used by Spatie’s Gate::before callback. Otherwise a legacy permission named update could short-circuit a policy. Use standard Gate checks with User or ScopedRole subjects and `core-settings-view` / `core-settings-update` without subjects. Permission names themselves remain available for explicit package checks. Reuse the original panel guard, connection and request checks.

### Replace `plugins/islamdev/core/src/Security/Models/User.php`

```php
<?php

namespace IslamDev\Core\Security\Models;

use Database\Factories\UserFactory;
use Filament\Models\Contracts\FilamentUser;
use Filament\Panel;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Hidden;
use Illuminate\Database\Eloquent\Attributes\UseFactory;
use Illuminate\Database\Eloquent\Casts\Attribute;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use IslamDev\Core\Localization\Services\LocaleResolver;
use IslamDev\Core\Security\Authorization\CoreAccess;
use IslamDev\Core\Security\Permissions\CorePermissionCatalogue;
use IslamDev\Core\Security\Permissions\ScopedPermissionRegistrar;
use IslamDev\Core\Security\Permissions\TracksPermissionScope;
use IslamDev\Core\Tenancy\Http\Middleware\HandleTenantRequests;
use Spatie\Permission\Contracts\Permission as PermissionContract;
use Spatie\Permission\Traits\HasRoles;

#[Fillable(['name', 'email', 'password'])]
#[Hidden(['password', 'remember_token'])]
#[UseFactory(UserFactory::class)]
class User extends Authenticatable implements FilamentUser
{
    /** @use HasFactory<UserFactory> */
    use HasFactory, Notifiable, TracksPermissionScope;

    use HasRoles {
        assignRole as private assignPackageRole;
        checkPermissionTo as private checkPackagePermission;
        ensureModelSharesGuard as private ensurePackageGuard;
        filterPermission as private filterPackagePermission;
        givePermissionTo as private givePackagePermission;
        hasRole as private hasPackageRole;
        permissions as private packagePermissions;
        removeRole as private removePackageRole;
        revokePermissionTo as private revokePackagePermission;
        roles as private packageRoles;
    }

    public function canAccessPanel(Panel $panel): bool
    {
        $scope = request()->attributes->get(HandleTenantRequests::AUTH_SCOPE);
        $connection = DB::getDefaultConnection();

        if (! $this->isInCurrentPermissionScope() || Auth::getDefaultDriver() !== $panel->getAuthGuard() || $this->getConnection()->getName() !== $connection) {
            return false;
        }

        $matchesPanel = match ($panel->getId()) {
            'admin' => $panel->getAuthGuard() === 'web'
                && $scope === ''
                && ! tenancy()->initialized
                && $connection === config('tenancy.database.central_connection'),
            'tenant' => $panel->getAuthGuard() === 'tenant'
                && tenancy()->initialized
                && $scope === (string) tenant()->getTenantKey()
                && $connection === 'tenant',
            default => false,
        };

        return $matchesPanel && app(CoreAccess::class)->allows($this, CorePermissionCatalogue::AccessPanel);
    }

    public function guardName(): string
    {
        return $this->getConnection()->getName() === 'tenant' ? 'tenant' : 'web';
    }

    public function checkPermissionTo(mixed $permission, ?string $guardName = null): bool
    {
        if (is_string($permission) && in_array(strtolower(str_replace('-', '', $permission)), [
            'viewany', 'view', 'create', 'update', 'delete', 'changeaccess', 'coresettingsview', 'coresettingsupdate',
        ], true)) {
            return false;
        }

        return $this->isInCurrentPermissionScope()
            && $this->permissionInputIsLocal($permission)
            && $this->checkPackagePermission($permission, $guardName);
    }

    public function hasRole(mixed $roles, ?string $guard = null): bool
    {
        if (! $this->isInCurrentPermissionScope() || ! $this->permissionInputIsLocal($roles)) {
            return false;
        }

        if ($roles instanceof Collection) {
            $roles = $roles->all();
        }

        return $this->hasPackageRole($roles, $guard);
    }

    public function filterPermission(mixed $permission, ?string $guardName = null): PermissionContract
    {
        $this->requireCurrentPermissionScope();
        $this->requireLocalPermissionInput($permission);

        return $this->filterPackagePermission($permission, $guardName);
    }

    public function roles(): BelongsToMany
    {
        $this->requireCurrentPermissionScope();

        return $this->packageRoles();
    }

    public function permissions(): BelongsToMany
    {
        $this->requireCurrentPermissionScope();

        return $this->packagePermissions();
    }

    public function assignRole(mixed ...$roles): static
    {
        $this->requireCurrentPermissionScope();
        $this->assignPackageRole(...$roles);
        app(ScopedPermissionRegistrar::class)->invalidateAssignmentRelations();

        return $this;
    }

    public function removeRole(mixed ...$roles): static
    {
        $this->requireCurrentPermissionScope();
        $this->removePackageRole(...$roles);
        app(ScopedPermissionRegistrar::class)->invalidateAssignmentRelations();

        return $this;
    }

    public function givePermissionTo(mixed ...$permissions): static
    {
        $this->requireCurrentPermissionScope();
        $this->givePackagePermission(...$permissions);
        app(ScopedPermissionRegistrar::class)->invalidateAssignmentRelations();

        return $this;
    }

    public function revokePermissionTo(mixed $permission): static
    {
        $this->requireCurrentPermissionScope();
        $this->revokePackagePermission($permission);
        app(ScopedPermissionRegistrar::class)->invalidateAssignmentRelations();

        return $this;
    }

    protected function ensureModelSharesGuard(mixed $roleOrPermission): void
    {
        $this->ensurePackageGuard($roleOrPermission);
        $this->requireLocalPermissionInput($roleOrPermission);
    }

    /**
     * Preserve the discriminator used by both historical authorization pivots.
     * getMorphClass() tells Laravel what value to use in Spatie’s model_type column for user role and permission assignments.
     */
    public function getMorphClass(): string
    {
        return 'App\Models\User';
    }

    /**
     * Validate explicit writes while preserving historical values on hydration.
     *
     * @return Attribute<string|null, mixed>
     */
    protected function language(): Attribute
    {
        return Attribute::make(
            set: function (mixed $value): ?string {
                if ($value === null) {
                    return null;
                }

                $locale = app(LocaleResolver::class)->supported($value, config('app.supported_locales'));

                if ($locale === null) {
                    throw ValidationException::withMessages(['language' => [__('validation.in', [
                        'attribute' => 'language',
                    ])]]);
                }

                return $locale;
            },
        );
    }

    /**
     * Get the attributes that should be cast.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'email_verified_at' => 'datetime',
            'password' => 'hashed',
        ];
    }
}
```

### Replace `plugins/islamdev/core/src/Security/Providers/SecurityServiceProvider.php`

```php
<?php

namespace IslamDev\Core\Security\Providers;

use Illuminate\Auth\Events\Login;
use Illuminate\Auth\Events\Logout;
use Illuminate\Cache\CacheManager;
use Illuminate\Contracts\Foundation\Application;
use Illuminate\Foundation\Http\Events\RequestHandled;
use Illuminate\Http\Request;
use Illuminate\Queue\Events\JobAttempted;
use Illuminate\Queue\Events\JobProcessing;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\ServiceProvider;
use IslamDev\Core\Localization\Http\Middleware\SetLocale;
use IslamDev\Core\Security\Auth\ContextualUserProvider;
use IslamDev\Core\Security\Permissions\ScopedPermissionRegistrar;
use IslamDev\Core\Security\Console\Commands\BootstrapAdministratorCommand;
use IslamDev\Core\Security\Models\ScopedRole;
use IslamDev\Core\Security\Models\User;
use IslamDev\Core\Security\Policies\RolePolicy;
use IslamDev\Core\Security\Policies\SettingsPolicy;
use IslamDev\Core\Security\Policies\UserPolicy;
use Spatie\Permission\PermissionRegistrar;
use Stancl\Tenancy\Events\DatabaseMigrated;
use Stancl\Tenancy\Events\DatabaseRolledBack;
use Stancl\Tenancy\Events\EndingTenancy;
use Stancl\Tenancy\Events\InitializingTenancy;
use Stancl\Tenancy\Events\RevertedToCentralContext;
use Stancl\Tenancy\Events\TenancyBootstrapped;

final class SecurityServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        $this->app->singleton(ScopedPermissionRegistrar::class, static function (Application $app): ScopedPermissionRegistrar {
            return new ScopedPermissionRegistrar(new CacheManager($app));
        });

        $this->app->booted(function (): void {
            $this->app->instance(PermissionRegistrar::class, $this->app->make(ScopedPermissionRegistrar::class));
        });
    }

    public function boot(): void
    {
        $this->bootPermissionScope();

        Gate::policy(User::class, UserPolicy::class);
        Gate::policy(ScopedRole::class, RolePolicy::class);
        Gate::define('core-settings-view', [SettingsPolicy::class, 'view']);
        Gate::define('core-settings-update', [SettingsPolicy::class, 'update']);

        if ($this->app->runningInConsole()) {
            $this->commands([BootstrapAdministratorCommand::class]);
        }

        Auth::provider('core-contextual-eloquent', static function (Application $app, array $config): ContextualUserProvider {
            return new ContextualUserProvider($app->make('hash'), $config['model'], $config['tenant']);
        });

        Event::listen(
            [InitializingTenancy::class, EndingTenancy::class],
            static function (): void {
                Auth::forgetGuards();
            },
        );

        Event::listen([Login::class, Logout::class], static function (Login|Logout $event): void {
            $request = app()->bound('request') ? app('request') : null;

            if ($request instanceof Request && $event->guard === Auth::getDefaultDriver()) {
                app(SetLocale::class)->refreshAfterAuthentication(
                    $request,
                    $event instanceof Login ? $event->user : null,
                );
            }
        });
    }

    private function bootPermissionScope(): void
    {
        Event::listen(TenancyBootstrapped::class, static function (TenancyBootstrapped $event): void {
            app(ScopedPermissionRegistrar::class)->selectScope((string) $event->tenancy->tenant->getTenantKey());
        });

        Event::listen(RevertedToCentralContext::class, static function (): void {
            app(ScopedPermissionRegistrar::class)->selectScope(null);
        });

        Event::listen([DatabaseMigrated::class, DatabaseRolledBack::class], static function (): void {
            app(ScopedPermissionRegistrar::class)->forgetCachedPermissions();
        });

        Event::listen([JobProcessing::class, JobAttempted::class], static function (JobProcessing|JobAttempted $event): void {
            if (in_array($event->connectionName, ['central', 'tenant'], true)) {
                app(ScopedPermissionRegistrar::class)->clearPermissionsCollection();
            }
        });

        Event::listen(RequestHandled::class, static function (): void {
            app(ScopedPermissionRegistrar::class)->clearPermissionsCollection();
        });
    }
}
```

## Keep the existing positive panel scenarios valid

Only adapt createPanelEntryUser to give the fixture its local access permission. Preserve all existing scenarios and assertions. Keep the factory unprivileged. New tests belong to Step 58.

### Replace `plugins/islamdev/core/tests/Feature/Security/Filament/PanelEntryBoundariesTest.php`

```php
<?php

use Filament\Facades\Filament;
use Filament\Pages\Dashboard;
use Filament\Widgets\AccountWidget;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Session;
use Illuminate\Testing\TestResponse;
use IslamDev\Core\Security\Filament\Pages\LanguagePreference;
use IslamDev\Core\Security\Models\ScopedPermission;
use IslamDev\Core\Security\Models\User;
use IslamDev\Core\Security\Permissions\CorePermissionCatalogue;
use IslamDev\Core\Tenancy\Models\Tenant;
use IslamDev\Core\Tenancy\Services\TenantProvisioner;
use IslamDev\Core\Tests\Helpers\ProvisioningProbe;
use IslamDev\Core\Tests\Helpers\RequestProbe;
use IslamDev\Core\Tests\Helpers\TenantFixtures;
use Livewire\Livewire;
use PHPUnit\Framework\Assert;
use Symfony\Component\Process\Process;
use Tests\TestCase;

final class PanelEntryBrowser
{
    /** @var array<string, string> */
    private array $cookies = [];

    /** @var array<string, true> */
    private array $sessionIds = [];

    private readonly string $address;

    public function __construct(private TestCase $test, private ?Tenant $tenant = null)
    {
        $this->address = '2001:db8:'.implode(':', str_split(bin2hex(random_bytes(12)), 4));
    }

    public function path(string $suffix = ''): string
    {
        return ($this->tenant === null ? '/admin' : '/workspace').$suffix;
    }

    public function url(string $suffix = ''): string
    {
        return RequestProbe::url($this->path($suffix), $this->tenant);
    }

    public function visit(string $suffix = ''): TestResponse
    {
        return $this->send('GET', $this->path($suffix));
    }

    public function logout(): TestResponse
    {
        return $this->send('POST', $this->path('/logout'));
    }

    /** @param array<string, mixed> $updates */
    public function action(string $snapshot, string $method, array $updates = []): TestResponse
    {
        return $this->send('POST', Livewire::getUpdateUri(), ['components' => [[
            'snapshot' => $snapshot,
            'updates' => $updates,
            'calls' => [['path' => '', 'method' => $method, 'params' => []]],
        ]]]);
    }

    public function login(string $email, string $password): TestResponse
    {
        $snapshot = self::snapshot($this->visit('/login'), 'data');

        return $this->action($snapshot, 'authenticate', [
            'data.email' => $email,
            'data.password' => $password,
        ])->assertJsonStructure(['components' => [['effects' => ['redirect']]]]);
    }

    public static function snapshot(TestResponse $page, string $property): string
    {
        $page->assertOk();
        preg_match_all('/wire:snapshot="([^"]+)"/', $page->getContent(), $matches);

        foreach ($matches[1] as $value) {
            $decoded = html_entity_decode($value, ENT_QUOTES | ENT_HTML5, 'UTF-8');
            $snapshot = json_decode($decoded, true, flags: JSON_THROW_ON_ERROR);

            if (array_key_exists($property, $snapshot['data'])) {
                return $decoded;
            }
        }

        Assert::fail("No Livewire snapshot contains {$property}.");
    }

    public function cleanup(): void
    {
        $destroySessions = function (): void {
            app('session')->forgetDrivers();
            app()->forgetInstance('session.store');
            Session::clearResolvedInstance('session');
            $handler = app('session')->driver()->getHandler();

            foreach (array_keys($this->sessionIds) as $id) {
                $handler->destroy($id);
            }
        };

        try {
            if ($this->tenant === null) {
                $destroySessions();
            } else {
                $this->tenant->run($destroySessions);
            }
        } finally {
            app('session')->forgetDrivers();
            app()->forgetInstance('session.store');
            Session::clearResolvedInstance('session');
        }
    }

    /** @param array<string, mixed>|null $payload */
    private function send(string $method, string $path, ?array $payload = null): TestResponse
    {
        $server = ['REMOTE_ADDR' => $this->address];
        if ($payload !== null) {
            $server += [
                'CONTENT_TYPE' => 'application/json',
                'HTTP_ACCEPT' => 'application/json',
                'HTTP_X_LIVEWIRE' => 'true',
            ];
        }

        $response = $this->test->call(
            $method,
            RequestProbe::url($path, $this->tenant),
            [],
            $this->cookies,
            [],
            $server,
            $payload === null ? null : json_encode($payload, JSON_THROW_ON_ERROR),
        );

        foreach ($response->headers->getCookies() as $cookie) {
            if ($cookie->isCleared()) {
                unset($this->cookies[$cookie->getName()]);
            } else {
                $this->cookies[$cookie->getName()] = $cookie->getValue();
            }
        }

        $session = $response->getCookie(config('session.cookie'));
        if ($session !== null && ! $session->isCleared()) {
            $this->sessionIds[$session->getValue()] = true;
        }

        RequestProbe::assertCentral();
        expect(Auth::getDefaultDriver())->toBe('web');
        expect(Filament::getCurrentPanel())->toBeNull();
        expect(app()->getLocale())->toBe('en');

        return $response;
    }
}

function provisionPanelEntryTenant(TenantFixtures $fixtures, string $server): Tenant
{
    $result = app(TenantProvisioner::class)->provision(ProvisioningProbe::label(), $server);
    $tenant = Tenant::query()->findOrFail($result->tenantId);
    $fixtures->remember($tenant);
    expect($result->created)->toBeTrue();
    expect($tenant->serverId())->toBe($server);

    return $tenant;
}

function createPanelEntryUser(string $name, string $password, ?User $matching = null): User
{
    $attributes = ['name' => $name, 'password' => $password];
    if ($matching !== null) {
        $attributes += ['id' => $matching->id, 'email' => $matching->email];
    }

    $user = User::factory()->create($attributes);
    $user->givePermissionTo(ScopedPermission::query()->firstOrCreate([
        'guard_name' => $user->guardName(),
        'name' => CorePermissionCatalogue::AccessPanel,
    ]));

    return $user;
}

beforeEach(function (): void {
    config(['app.supported_locales' => [
        ...config('app.supported_locales'),
        'pt_BR' => ['label' => 'Portuguese (Brazil)', 'native' => 'Português (Brasil)', 'rtl' => false],
    ]]);
});

it('serves real platform and tenant panels with host-scoped login and logout', function (): void {
    $a = provisionPanelEntryTenant($this->tenantFixtures, 'primary');
    $b = provisionPanelEntryTenant($this->tenantFixtures, 'secondary');
    $platform = createPanelEntryUser('Platform panel account', 'panel-platform-password');
    $centralBrowser = new PanelEntryBrowser($this);
    $primaryBrowser = new PanelEntryBrowser($this, $a);
    $secondaryBrowser = new PanelEntryBrowser($this, $b);
    $scopes = [
        [$centralBrowser, null, 'Platform panel account', 'panel-platform-password'],
        [$primaryBrowser, $a, 'Primary panel account', 'panel-primary-password'],
        [$secondaryBrowser, $b, 'Secondary panel account', 'panel-secondary-password'],
    ];

    try {
        foreach (array_slice($scopes, 1) as [, $tenant, $name, $password]) {
            $tenant->run(fn (): User => createPanelEntryUser($name, $password, $platform));
        }

        expect(Filament::getPanel('admin')->getAuthGuard())->toBe('web');
        expect(Filament::getPanel('tenant')->getAuthGuard())->toBe('tenant');

        foreach ($scopes as [$browser, $tenant, $name, $password]) {
            $browser->visit()->assertRedirect($browser->url('/login'));
            $browser->visit('/language-preference')->assertRedirect($browser->url('/login'));
            $loginPage = $browser->visit('/login?lang=en')->assertOk()
                ->assertSee('data-update-uri="'.RequestProbe::url(Livewire::getUpdateUri(), $tenant).'"', false)
                ->assertSee('data-csrf=', false);
            $loginSnapshot = json_decode(PanelEntryBrowser::snapshot($loginPage, 'data'), true, flags: JSON_THROW_ON_ERROR);
            expect($loginSnapshot['memo']['tenancy_tenant_id'])->toBe($tenant?->id);

            $browser->login($platform->email, $password)->assertOk();
            $browser->visit()->assertOk()->assertSee($name)->assertSee('dir="ltr"', false);
        }

        $this->get(RequestProbe::url('/admin/login', $a))->assertNotFound();
        $this->get(RequestProbe::url('/workspace/login'))->assertNotFound();
        $this->get('http://missing-'.bin2hex(random_bytes(8)).'.'.config('domains.platform').'/workspace/login')
            ->assertNotFound();

        $primaryBrowser->logout()->assertRedirect($primaryBrowser->url('/login'));
        $primaryBrowser->visit()->assertRedirect($primaryBrowser->url('/login'));
        $secondaryBrowser->visit()->assertOk()->assertSee('Secondary panel account');
        $centralBrowser->visit()->assertOk()->assertSee('Platform panel account');
    } finally {
        try {
            foreach ($scopes as [$browser]) {
                $browser->cleanup();
            }
        } finally {
            $platform->delete();
        }
    }
});

it('uses the selected locale for login validation without persisting a guest choice to a user', function (): void {
    $tenant = provisionPanelEntryTenant($this->tenantFixtures, 'primary');
    $browser = new PanelEntryBrowser($this, $tenant);
    $account = $tenant->run(fn (): User => createPanelEntryUser('Local account', 'panel-valid-password'));

    try {
        $arabicLogin = $browser->visit('/login?lang=ar')->assertOk()->assertSee('dir="rtl"', false);
        $snapshot = PanelEntryBrowser::snapshot($arabicLogin, 'data');
        $failure = $browser->action($snapshot, 'authenticate', [
            'data.email' => $account->email,
            'data.password' => 'wrong-password',
        ])->assertOk();

        $updated = json_decode($failure->json('components.0.snapshot'), true, flags: JSON_THROW_ON_ERROR);
        $expected = trans('filament-panels::auth/pages/login.messages.failed', [], 'ar');
        expect($updated['memo']['errors']['data.email'])->toContain($expected);
        $browser->visit()->assertRedirect($browser->url('/login'));

        $browser->visit('/login?lang=unsupported')->assertSee('dir="rtl"', false);
        $browser->login($account->email, 'panel-valid-password')->assertOk();
        $browser->visit()->assertOk()->assertSee('dir="rtl"', false);
        $tenant->run(fn () => expect(User::query()->findOrFail($account->id)->language)->toBeNull());
    } finally {
        $browser->cleanup();
    }
});

it('validates and saves a preference only for the current account and tenant', function (): void {
    $a = provisionPanelEntryTenant($this->tenantFixtures, 'primary');
    $b = provisionPanelEntryTenant($this->tenantFixtures, 'secondary');
    $platform = createPanelEntryUser('Platform profile', 'panel-platform-password');
    $browser = new PanelEntryBrowser($this, $a);
    $otherTenant = new PanelEntryBrowser($this, $b);
    $guest = new PanelEntryBrowser($this, $a);

    try {
        $a->run(fn (): User => createPanelEntryUser('Primary profile', 'panel-primary-password', $platform));
        $b->run(fn (): User => createPanelEntryUser('Secondary profile', 'panel-secondary-password', $platform));
        $otherUser = $a->run(fn (): User => createPanelEntryUser('Another primary user', 'panel-other-password'));

        $browser->login($platform->email, 'panel-primary-password')->assertOk();
        $otherTenant->login($platform->email, 'panel-secondary-password')->assertOk();

        $page = $browser->visit('/language-preference?lang=ar')->assertOk()
            ->assertSee('dir="rtl"', false)
            ->assertSee('Português (Brasil)');
        $snapshot = PanelEntryBrowser::snapshot($page, 'ownerId');
        $original = json_decode($snapshot, true, flags: JSON_THROW_ON_ERROR);
        expect($original['data']['ownerId'])->toBe((string) $platform->id);
        expect($original['memo']['tenancy_tenant_id'])->toBe($a->id);

        $invalid = $browser->action($snapshot, 'save', ['data.language' => 'not-enabled'])->assertOk();
        $invalidSnapshot = $invalid->json('components.0.snapshot');
        $invalidState = json_decode($invalidSnapshot, true, flags: JSON_THROW_ON_ERROR);
        expect($invalidState['memo']['errors'])->toHaveKey('data.language');
        $a->run(fn () => expect(User::query()->findOrFail($platform->id)->language)->toBeNull());

        $otherTenant->action($snapshot, 'save', ['data.language' => 'pt_BR'])->assertForbidden();
        $guest->action($snapshot, 'save', ['data.language' => 'pt_BR'])->assertUnauthorized();

        $saved = $browser->action($invalidSnapshot, 'save', ['data.language' => 'pt_BR'])->assertOk();
        $saved->assertJsonPath('components.0.effects.redirect', $browser->url('/language-preference'));
        $a->run(fn () => expect(User::query()->findOrFail($platform->id)->language)->toBe('pt_BR'));
        $b->run(fn () => expect(User::query()->findOrFail($platform->id)->language)->toBeNull());
        expect($platform->fresh()->language)->toBeNull();

        $browser->visit('/language-preference')->assertOk()->assertSee('lang="pt-BR"', false)
            ->assertSee('dir="ltr"', false);
        $browser->logout()->assertRedirect($browser->url('/login'));
        $browser->login($platform->email, 'panel-primary-password')->assertOk();
        $browser->visit('/language-preference')->assertOk()->assertSee('lang="pt-BR"', false);

        $browser->logout()->assertRedirect($browser->url('/login'));
        $browser->login($otherUser->email, 'panel-other-password')->assertOk();
        $browser->action($snapshot, 'save', ['data.language' => 'ar'])->assertForbidden();
        $a->run(fn () => expect(User::query()->findOrFail($otherUser->id)->language)->toBeNull());
        $a->run(fn () => expect(User::query()->findOrFail($platform->id)->language)->toBe('pt_BR'));
    } finally {
        try {
            $browser->cleanup();
            $otherTenant->cleanup();
            $guest->cleanup();
        } finally {
            $platform->delete();
        }
    }
});

it('registers the Core panel contributions once and retains distinct routes after cache building', function (): void {
    foreach (['admin', 'tenant'] as $id) {
        $panel = Filament::getPanel($id);
        expect(array_keys($panel->getPlugins()))->toBe(['core-security']);
        expect($panel->getPages())->toBe([Dashboard::class, LanguagePreference::class]);
        expect($panel->getWidgets())->toBe([AccountWidget::class]);
    }

    $directory = sys_get_temp_dir().'/step52-routes-'.bin2hex(random_bytes(8));
    Assert::assertTrue(mkdir($directory, 0700));
    $cache = $directory.'/routes.php';
    $artisan = static fn (array $args): Process => new Process(
        [PHP_BINARY, base_path('artisan'), ...$args, '--no-interaction'],
        base_path(),
        ['APP_ROUTES_CACHE' => $cache],
    );

    try {
        $artisan(['route:cache'])->mustRun();
        Assert::assertFileExists($cache);
        $listed = $artisan(['route:list', '--json', '--name=filament.'])->mustRun();
        $routes = collect(json_decode($listed->getOutput(), true, flags: JSON_THROW_ON_ERROR));

        foreach (['admin' => 'admin', 'tenant' => 'workspace'] as $id => $path) {
            $domain = ($id === 'tenant' ? '{tenant}.' : '').config('domains.platform');
            foreach ([
                'pages.dashboard' => $path,
                'auth.login' => $path.'/login',
                'auth.logout' => $path.'/logout',
                'pages.language-preference' => $path.'/language-preference',
            ] as $name => $uri) {
                $matches = $routes->where('name', "filament.{$id}.{$name}")->values();
                expect($matches)->toHaveCount(1);
                expect($matches->first())->toMatchArray(['domain' => $domain, 'uri' => $uri]);
            }
        }
    } finally {
        if (is_file($cache)) {
            unlink($cache);
        }
        rmdir($directory);
    }
});
```

## Update the index and check the files

During application, index the eight new PHP paths above in `CODEBASE_MAP.json` using their exact repository-relative paths and neighboring metadata format. Include namespaces, classes, command attributes and parent, constant, promoted properties, method visibility, parameters and return types. Describe fresh grant checks, transaction invariants, guarded writes, policies, administrator setup and operator admission separately. Refresh the User admission and permission hook, provider boot and panel fixture summaries. Preserve unrelated entries. Compare declarations with the formatted files. Do not index the temporary playground or change progress pointers.

```bash
vendor/bin/pint --dirty --format agent
find plugins/islamdev/core/src/Security -name '*.php' -exec php -l {} \;
php -l plugins/islamdev/core/tests/Feature/Security/Filament/PanelEntryBoundariesTest.php
python3 - <<'PYINDEX'
import json
from pathlib import Path, PurePosixPath

def unique(pairs):
    result = {}
    for key, value in pairs:
        assert key not in result, key
        result[key] = value
    return result

entries = json.loads(Path('CODEBASE_MAP.json').read_text(), object_pairs_hook=unique)
assert isinstance(entries, dict)
for key, value in entries.items():
    path = PurePosixPath(key)
    assert not path.is_absolute() and '..' not in path.parts and str(path) == key, key
    assert Path(key).is_file() and isinstance(value, dict), key
for file in Path('plugins/islamdev/core/src/Security').rglob('*.php'):
    assert file.as_posix() in entries, file
print('Codebase map passed')
PYINDEX
git diff --check
```


Expect clean formatting, successful lint, the map success line and no whitespace errors.

## Demonstrate acceptance

Run in Bash at repository root with Docker available. If needed build the image with `docker compose -f docker-compose.testing.yaml build app`. Back up the exact playground before replacement. Keep the same shell open. The EXIT trap restores it if you exit before running the verification block.

```bash
step57_backup="$(mktemp)" && cp -p playground.php "$step57_backup" && trap 'cp -p "${step57_backup:?}" playground.php' EXIT
printf 'Backup %s\n' "$step57_backup"
```

### Temporarily replace `playground.php`

```php
<?php

use Filament\Facades\Filament;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Contracts\Console\Kernel;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Gate;
use IslamDev\Core\Security\Authorization\BootstrapAdministrator;
use IslamDev\Core\Security\Authorization\ChangeAccess;
use IslamDev\Core\Security\Authorization\CoreAccess;
use IslamDev\Core\Security\Models\ScopedRole;
use IslamDev\Core\Security\Models\User;
use IslamDev\Core\Security\Permissions\CorePermissionCatalogue;
use IslamDev\Core\Tenancy\Http\Middleware\HandleTenantRequests;
use IslamDev\Core\Tenancy\Models\Tenant;
use IslamDev\Core\Tenancy\Services\TenantProvisioner;
use PHPUnit\Framework\Assert;

require __DIR__.'/tests/bootstrap.php';

$app = require __DIR__.'/bootstrap/app.php';
$app->make(Kernel::class)->bootstrap();

$admin = User::factory()->create();
$other = User::factory()->create();
$access = app(CoreAccess::class);
$bootstrap = app(BootstrapAdministrator::class);
$changes = app(ChangeAccess::class);
$created = app(TenantProvisioner::class)->provision('scope57-'.bin2hex(random_bytes(5)), 'primary');
$tenant = Tenant::query()->findOrFail($created->tenantId);
$key = (string) $tenant->getTenantKey();
$target = 'tenant:'.$key;
$id = (string) $admin->id;
$arguments = ['target' => 'platform', 'user' => $id];
$command = 'core:bootstrap-administrator';
request()->attributes->set(HandleTenantRequests::AUTH_SCOPE, '');
Auth::shouldUse('web');
Assert::assertFalse($admin->canAccessPanel(Filament::getPanel('admin')));
Assert::assertSame(1, Artisan::call($command, $arguments));
Assert::assertFalse($access->administrator($admin));
$arguments['--confirm-grant'] = true;
Assert::assertSame(0, Artisan::call($command, $arguments));
Assert::assertSame(0, Artisan::call($command, $arguments));
Assert::assertTrue($admin->canAccessPanel(Filament::getPanel('admin')));
Assert::assertSame(1, $admin->roles()->count());
$role = $admin->roles()->firstOrFail();
Assert::assertSame(7, $role->permissions()->count());
Assert::assertTrue(Gate::forUser($admin)->allows('update', $other));
Assert::assertTrue(Gate::forUser($admin)->allows('core-settings-update'));
Assert::assertFalse(Gate::forUser($other)->allows('changeAccess', $other));
Assert::assertFalse(Gate::forUser($other)->allows('core-settings-update'));
Assert::assertFalse($access->anotherAdministrator($admin));

$denied = static function (Closure $action): void {
    try {
        $action();
        Assert::fail('Expected denial');
    } catch (AuthorizationException) {
    }
};

Auth::guard('web')->setUser($other);
$denied(fn () => $changes->assignRole($other, $role));
Auth::guard('web')->setUser($admin);
$denied(fn () => $changes->delete($admin));
$denied(fn () => $changes->removeRole($admin, $role));
$denied(fn () => $changes->delete($role));
$denied(fn () => $changes->revoke($role, CorePermissionCatalogue::AccessPanel));
Assert::assertTrue($access->administrator($admin));

tenancy()->initialize($tenant);
try {
    Auth::shouldUse('tenant');
    request()->attributes->set(HandleTenantRequests::AUTH_SCOPE, $key);
    $local = User::factory()->create(['id' => $admin->id, 'email' => $admin->email]);
    Assert::assertFalse(Auth::guard('tenant')->hasUser());
    Assert::assertFalse($local->canAccessPanel(Filament::getPanel('tenant')));
    Assert::assertFalse(Gate::forUser($admin)->allows('viewAny', User::class));
    $bootstrap->run('platform', $id);
    Assert::assertSame($key, (string) tenant()->getTenantKey());
    Assert::assertSame('tenant', Auth::getDefaultDriver());
    try {
        $bootstrap->run('platform', '9223372036854775807');
        Assert::fail('Expected missing account');
    } catch (ModelNotFoundException) {
        Assert::assertSame($key, (string) tenant()->getTenantKey());
    }
    Assert::assertFalse($access->administrator($local));
    app(CorePermissionCatalogue::class)->initialize($key);
    ScopedRole::create(['name' => CoreAccess::Administrator, 'guard_name' => 'tenant']);
} finally {
    tenancy()->end();
    Auth::shouldUse('web');
    request()->attributes->set(HandleTenantRequests::AUTH_SCOPE, '');
}

$arguments['target'] = $target;
Assert::assertSame(0, Artisan::call($command, $arguments));
$bootstrap->run($target, $id);
Assert::assertFalse(tenancy()->initialized);
Assert::assertSame('web', Auth::getDefaultDriver());
tenancy()->initialize($tenant);
try {
    Auth::shouldUse('tenant');
    request()->attributes->set(HandleTenantRequests::AUTH_SCOPE, $key);
    $local = User::query()->findOrFail($id);
    Assert::assertTrue($local->canAccessPanel(Filament::getPanel('tenant')));
    Assert::assertFalse($admin->canAccessPanel(Filament::getPanel('tenant')));
    Assert::assertSame(1, $local->roles()->count());
    Assert::assertSame(7, $local->roles()->firstOrFail()->permissions()->count());
} finally {
    tenancy()->end();
}

echo "PASS scoped administrator bootstrap and policies\n";
```

Run the following block in the backup shell. It restores the playground on failure and recreates the copied test workspace from the restored source before regressions. Volume deletion applies only to the newly named disposable project.

```bash
(
    set -euo pipefail
    : "${step57_backup:?Back up playground.php first}"
    test -f "$step57_backup"
    step57_project="crownfalcon-step57-$(date +%s)-$$"
    step57_compose() { docker compose -p "${step57_project:?}" -f docker-compose.testing.yaml "$@"; }
    step57_cleanup() {
        result=$?
        trap - EXIT
        cp -p "$step57_backup" playground.php || result=1
        step57_compose down --volumes --remove-orphans || result=1
        exit "$result"
    }
    trap step57_cleanup EXIT
    printf 'Disposable project %s\n' "$step57_project"
    php -l playground.php
    step57_compose up -d --wait --wait-timeout 240 app nginx worker-central worker-tenant
    step57_compose exec -T --user www-data app php playground.php
    cp -p "$step57_backup" playground.php
    step57_compose down --volumes --remove-orphans
    step57_compose run --rm tests php artisan test --compact --fail-on-skipped \
        plugins/islamdev/core/tests/Feature/Security \
        plugins/islamdev/core/tests/Feature/Localization
    step57_compose run --rm tests php artisan test --compact --fail-on-skipped
) && cmp "$step57_backup" playground.php && trap - EXIT && rm -f "$step57_backup" && git status --short
```

Expect exit zero, `PASS scoped administrator bootstrap and policies`, successful existing focused and full serial suites with zero skips, no remaining disposable resources and an unchanged playground. On failure keep the backup, restore with `cp -p "${step57_backup:?}" playground.php` and compare with `cmp "$step57_backup" playground.php`. If cleanup was interrupted, use the printed project name with the following command in Bash.

```bash
read -r -p 'Printed disposable project name? ' project
[[ "$project" =~ ^crownfalcon-step57-[0-9]+-[0-9]+$ ]] && docker compose -p "${project:?}" -f docker-compose.testing.yaml down --volumes --remove-orphans
```

## Operator reference

Use only after the owning migrations are current and the intended account exists. In the deployed application shell obtain the exact registered tenant key from the central registry and independently verify the user's local primary key and usable credentials in that database. For platform access use the central user ID. Run once per intended administrator. These commands confer real privileges and are separate from disposable verification.

```bash
read -r -p 'Target (platform or tenant: followed by the registered key)? ' target
read -r -p 'Verified existing local user ID? ' local_id
php artisan core:bootstrap-administrator "${target:?}" "${local_id:?}" --confirm-grant --no-interaction
```

Expect exit zero and `Local Core administrator confirmed.` Verify fresh sign-in on the owning host at `/admin` or `/workspace`. Failure returns nonzero. Check the scope, registry placement, database availability, migrations, account credentials and reserved role before retrying the same identifiers. A failure after commit may leave the grant in place. Never retry against a fallback database. Stop the process if restoring the original connection fails.

Submit the complete implementation and map diff including new files, probe output, focused and full counts, lint, Pint, map validation, whitespace and cleanup evidence. Wait for review before Step 58. No progress update is part of this guide.
