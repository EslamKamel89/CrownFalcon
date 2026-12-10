# Step 55 — Isolate permission caches and in-memory state

Start from accepted Step 54. Run commands from the repository root. This step uses Spatie Laravel Permission 8.3.0 and Stancl Tenancy 3.10.1. Confirm the installed versions with `composer show spatie/laravel-permission` and `composer show stancl/tenancy`.

Each database scope gets its own versioned cache key. The registrar uses a regular Laravel cache manager so its explicit scope key stays stable through Stancl's cache facade transitions. Scope changes discard loaded state without evicting persisted keys. Role and permission changes invalidate only the active key. User assignment edits refresh local model snapshots without evicting the role-to-permission catalogue. Existing guards, login admission, and pivot identities continue to apply. [Spatie Permission cache](https://spatie.be/docs/laravel-permission/v8/advanced-usage/cache)

Use the configured Core permission and role models in new code. Resolve them and their users inside the owning scope. Raw Spatie base model callers can continue to use package operations with local records and explicit guards.

## Generate the new class stubs

```bash
php artisan make:class Step55/ScopedPermissionRegistrar --no-interaction
php artisan make:trait Step55/TracksPermissionScope --no-interaction
php artisan make:model Step55/ScopedRole --no-interaction
php artisan make:model Step55/ScopedPermission --no-interaction
mkdir -p plugins/islamdev/core/src/Security/Permissions
mv app/Step55/{ScopedPermissionRegistrar,TracksPermissionScope}.php plugins/islamdev/core/src/Security/Permissions/
mv app/Models/Step55/{ScopedRole,ScopedPermission}.php plugins/islamdev/core/src/Security/Models/
rmdir app/Step55 app/Models/Step55
```

Use Bash or Zsh for the generation commands above. Save all replacements before verification.

## Add the scope-aware registrar

Create `plugins/islamdev/core/src/Security/Permissions/ScopedPermissionRegistrar.php` with these complete contents.

```php
<?php

namespace IslamDev\Core\Security\Permissions;

use Illuminate\Cache\NullStore;
use Illuminate\Cache\Repository;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Facades\DB;
use Spatie\Permission\PermissionRegistrar;

final class ScopedPermissionRegistrar extends PermissionRegistrar
{
    private ?string $tenantKey = null;

    private int $relationVersion = 0;

    public function tenantKey(): ?string
    {
        return $this->tenantKey;
    }

    public function relationVersion(): int
    {
        return $this->relationVersion;
    }

    public function selectScope(?string $tenantKey): void
    {
        $this->tenantKey = $tenantKey;
        $this->initializeCache();
    }

    public function initializeCache(): void
    {
        parent::initializeCache();

        $scope = $this->tenantKey === null ? 'central' : 'tenant:'.hash('sha256', $this->tenantKey);
        $this->cacheKey .= ':scope:v1:'.$scope;
    }

    public function clearPermissionsCollection(): void
    {
        parent::clearPermissionsCollection();
        $this->invalidateAssignmentRelations();
    }

    public function invalidateAssignmentRelations(): void
    {
        $this->relationVersion++;
        $this->forgetWildcardPermissionIndex();
    }

    public function forgetCachedPermissions(): bool
    {
        $connection = DB::connection();
        $repository = $this->getCacheRepository();
        $key = $this->cacheKey;

        if ($connection->transactionLevel() > 0) {
            $connection->afterCommit(static function () use ($repository, $key): void {
                $repository->forget($key);
            });
        }

        try {
            return parent::forgetCachedPermissions();
        } finally {
            $this->clearPermissionsCollection();
        }
    }

    public function getPermissions(array $params = [], bool $onlyOne = false): Collection
    {
        if (DB::connection()->transactionLevel() === 0) {
            return parent::getPermissions($params, $onlyOne);
        }

        $repository = $this->cache;
        $this->cache = new Repository(new NullStore);
        parent::clearPermissionsCollection();

        try {
            return parent::getPermissions($params, $onlyOne);
        } finally {
            $this->cache = $repository;
            parent::clearPermissionsCollection();
        }
    }
}
```

## Keep authorization models bound to their owning scope

A retained Core user returns a failed permission check outside its owning scope. Permission relationship access on a foreign model raises a scope error before querying. Reload the user inside the active scope. Changing a grant invalidates loaded permission relationships on other retained Core models in the process. The stable per-scope key lets other scopes keep their cached entries.

Create `plugins/islamdev/core/src/Security/Permissions/TracksPermissionScope.php` with these complete contents.

```php
<?php

namespace IslamDev\Core\Security\Permissions;

use Illuminate\Support\Facades\DB;
use IslamDev\Core\Security\Models\ScopedPermission;
use IslamDev\Core\Security\Models\ScopedRole;
use LogicException;

trait TracksPermissionScope
{
    private ?string $permissionTenantKey = null;

    private int $permissionRelationVersion = -1;

    public function initializeTracksPermissionScope(): void
    {
        $registrar = app(ScopedPermissionRegistrar::class);
        $this->permissionTenantKey = $registrar->tenantKey();
        $this->permissionRelationVersion = $registrar->relationVersion();
    }

    public function isInCurrentPermissionScope(): bool
    {
        $activeTenantKey = app(ScopedPermissionRegistrar::class)->tenantKey();
        $currentConnection = DB::getDefaultConnection();
        $owningConnection = $this->getConnectionName() ?? $currentConnection;
        $expectedConnection = $activeTenantKey === null ? config('tenancy.database.central_connection') : 'tenant';

        return $this->permissionTenantKey === $activeTenantKey
            && $currentConnection === $expectedConnection
            && $owningConnection === $expectedConnection;
    }

    protected function requireCurrentPermissionScope(): void
    {
        if (! $this->isInCurrentPermissionScope()) {
            throw new LogicException('Resolve the authorization model inside its owning database scope.');
        }
    }

    protected function permissionInputIsLocal(mixed $model): bool
    {
        return (! $model instanceof ScopedRole && ! $model instanceof ScopedPermission)
            || $model->isInCurrentPermissionScope();
    }

    protected function requireLocalPermissionInput(mixed $model): void
    {
        if (! $this->permissionInputIsLocal($model)) {
            throw new LogicException('Resolve the role or permission inside its owning database scope.');
        }
    }

    public function relationLoaded(mixed $key): bool
    {
        $this->synchronizePermissionRelations($key);

        return parent::relationLoaded($key);
    }

    public function setRelation(mixed $relation, mixed $value): static
    {
        $this->synchronizePermissionRelations($relation);

        return parent::setRelation($relation, $value);
    }

    private function synchronizePermissionRelations(mixed $relation): void
    {
        if (! in_array($relation, ['roles', 'permissions', 'users'], true)) {
            return;
        }

        $this->requireCurrentPermissionScope();
        $version = app(ScopedPermissionRegistrar::class)->relationVersion();

        if ($this->permissionRelationVersion !== $version) {
            unset($this->relations['roles'], $this->relations['permissions'], $this->relations['users']);
            $this->permissionRelationVersion = $version;
        }
    }
}
```

Create `plugins/islamdev/core/src/Security/Models/ScopedRole.php` with these complete contents.

```php
<?php

namespace IslamDev\Core\Security\Models;

use Illuminate\Database\Connection;
use IslamDev\Core\Security\Permissions\TracksPermissionScope;
use Spatie\Permission\Contracts\Permission as PermissionContract;
use Spatie\Permission\Models\Role;

final class ScopedRole extends Role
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
```

Create `plugins/islamdev/core/src/Security/Models/ScopedPermission.php` with these complete contents.

```php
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
```

Replace `plugins/islamdev/core/src/Security/Models/User.php` with these complete contents.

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

        if (Auth::getDefaultDriver() !== $panel->getAuthGuard() || $this->getConnection()->getName() !== $connection) {
            return false;
        }

        return match ($panel->getId()) {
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
    }

    public function guardName(): string
    {
        return $this->getConnection()->getName() === 'tenant' ? 'tenant' : 'web';
    }

    public function checkPermissionTo(mixed $permission, ?string $guardName = null): bool
    {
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

Replace `config/permission.php` with these complete contents.

```php
<?php

use IslamDev\Core\Security\Models\ScopedPermission;
use IslamDev\Core\Security\Models\ScopedRole;
use Spatie\Permission\DefaultTeamResolver;

return [

    'models' => [

        /*
         * When using the "HasPermissions" trait from this package, we need to know which
         * Eloquent model should be used to retrieve your permissions. Of course, it
         * is often just the "Permission" model but you may use whatever you like.
         *
         * The model you want to use as a Permission model needs to implement the
         * `Spatie\Permission\Contracts\Permission` contract.
         */

        'permission' => ScopedPermission::class,

        /*
         * When using the "HasRoles" trait from this package, we need to know which
         * Eloquent model should be used to retrieve your roles. Of course, it
         * is often just the "Role" model but you may use whatever you like.
         *
         * The model you want to use as a Role model needs to implement the
         * `Spatie\Permission\Contracts\Role` contract.
         */

        'role' => ScopedRole::class,

        /*
         * When using the "Teams" feature from this package, we need to know which
         * Eloquent model should be used to retrieve your teams. Of course, it
         * is often just the "Team" model but you may use whatever you like.
         */
        'team' => null,

        /*
         * When using the "HasModels" trait and passing raw IDs to syncModels,
         * attachModels, or detachModels, this model class will be used to
         * resolve those IDs. If null, defaults to the guard's model.
         */
        'default_model' => null,
    ],

    'table_names' => [

        /*
         * When using the "HasRoles" trait from this package, we need to know which
         * table should be used to retrieve your roles. We have chosen a basic
         * default value but you may easily change it to any table you like.
         */

        'roles' => 'roles',

        /*
         * When using the "HasPermissions" trait from this package, we need to know which
         * table should be used to retrieve your permissions. We have chosen a basic
         * default value but you may easily change it to any table you like.
         */

        'permissions' => 'permissions',

        /*
         * When using the "HasPermissions" trait from this package, we need to know which
         * table should be used to retrieve your models permissions. We have chosen a
         * basic default value but you may easily change it to any table you like.
         */

        'model_has_permissions' => 'model_has_permissions',

        /*
         * When using the "HasRoles" trait from this package, we need to know which
         * table should be used to retrieve your models roles. We have chosen a
         * basic default value but you may easily change it to any table you like.
         */

        'model_has_roles' => 'model_has_roles',

        /*
         * When using the "HasRoles" trait from this package, we need to know which
         * table should be used to retrieve your roles permissions. We have chosen a
         * basic default value but you may easily change it to any table you like.
         */

        'role_has_permissions' => 'role_has_permissions',
    ],

    'column_names' => [
        /*
         * Change this if you want to name the related pivots other than defaults
         */
        'role_pivot_key' => null, // default 'role_id',
        'permission_pivot_key' => null, // default 'permission_id',

        /*
         * Change this if you want to name the related model primary key other than
         * `model_id`.
         *
         * For example, this would be nice if your primary keys are all UUIDs. In
         * that case, name this `model_uuid`.
         */

        'model_morph_key' => 'model_id',

        /*
         * Change this if you want to use the teams feature and your related model's
         * foreign key is other than `team_id`.
         */

        'team_foreign_key' => 'team_id',
    ],

    /*
     * When set to true, the method for checking permissions will be registered on the gate.
     * Set this to false if you want to implement custom logic for checking permissions.
     */

    'register_permission_check_method' => true,

    /*
     * When set to true, Laravel\Octane\Events\OperationTerminated event listener will be registered
     * this will refresh permissions on every TickTerminated, TaskTerminated and RequestTerminated
     * NOTE: This should not be needed in most cases, but an Octane/Vapor combination benefited from it.
     */
    'register_octane_reset_listener' => false,

    /*
     * Events will fire when a role or permission is assigned/unassigned:
     * \Spatie\Permission\Events\RoleAttachedEvent
     * \Spatie\Permission\Events\RoleDetachedEvent
     * \Spatie\Permission\Events\PermissionAttachedEvent
     * \Spatie\Permission\Events\PermissionDetachedEvent
     *
     * To enable, set to true, and then create listeners to watch these events.
     */
    'events_enabled' => false,

    /*
     * Teams Feature.
     * When set to true the package implements teams using the 'team_foreign_key'.
     * If you want the migrations to register the 'team_foreign_key', you must
     * set this to true before doing the migration.
     * If you already did the migration then you must make a new migration to also
     * add 'team_foreign_key' to 'roles', 'model_has_roles', and 'model_has_permissions'
     * (view the latest version of this package's migration file)
     */

    'teams' => false,

    /*
     * The class to use to resolve the permissions team id
     */
    'team_resolver' => DefaultTeamResolver::class,

    /*
     * Passport Client Credentials Grant
     * When set to true the package will use Passports Client to check permissions
     */

    'use_passport_client_credentials' => false,

    /*
     * When set to true, the required permission names are added to exception messages.
     * This could be considered an information leak in some contexts, so the default
     * setting is false here for optimum safety.
     */

    'display_permission_in_exception' => false,

    /*
     * When set to true, the required role names are added to exception messages.
     * This could be considered an information leak in some contexts, so the default
     * setting is false here for optimum safety.
     */

    'display_role_in_exception' => false,

    /*
     * By default wildcard permission lookups are disabled.
     * See documentation to understand supported syntax.
     */

    'enable_wildcard_permission' => false,

    /*
     * The class to use for interpreting wildcard permissions.
     * If you need to modify delimiters, override the class and specify its name here.
     */
    // 'wildcard_permission' => Spatie\Permission\WildcardPermission::class,

    /* Cache-specific settings */

    'cache' => [

        /*
         * By default all permissions are cached for 24 hours to speed up performance.
         * When permissions or roles are updated the cache is flushed automatically.
         */

        'expiration_time' => DateInterval::createFromDateString('24 hours'),

        /*
         * The cache key used to store all permissions.
         */

        'key' => 'spatie.permission.cache',

        /*
         * You may optionally indicate a specific cache driver to use for permission and
         * role caching using any of the `store` drivers listed in the cache.php config
         * file. Using 'default' here means to use the `default` set in cache.php.
         */

        'store' => 'default',
    ],
];
```

Replace `plugins/islamdev/core/src/Security/Permissions/CorePermissionCatalogue.php` with these complete contents.

```php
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
```

## Connect application and tenancy lifecycle

Spatie registers its registrar during boot. Publish Core's registrar under the package's container key once provider boot completes. Use the tenancy events that run after successful bootstrapping and after restoration. The worker and request hooks clear only memory at execution boundaries. [Stancl tenancy events](https://tenancyforlaravel.com/docs/v3/event-system/)

Replace `plugins/islamdev/core/src/Security/Providers/SecurityServiceProvider.php` with these complete contents.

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
use Illuminate\Support\ServiceProvider;
use IslamDev\Core\Localization\Http\Middleware\SetLocale;
use IslamDev\Core\Security\Auth\ContextualUserProvider;
use IslamDev\Core\Security\Permissions\ScopedPermissionRegistrar;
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

## Update the codebase map

In `CODEBASE_MAP.json`, add entries at the four new paths using their full repository-relative names. Record the registrar's scope selector, cache initialization, in-memory version and invalidation methods, transaction-aware lookup, and cache forget method. Record the trait's two model-state properties, initializer, scope checks, and relation hooks. Record the two configured models with their Spatie inheritance, shared trait, connection contract, and scope checks. Update the existing User, SecurityServiceProvider, CorePermissionCatalogue, and permission configuration entries for their new declarations or responsibilities. Keep the migration entries and unrelated metadata intact.

Run PHP lint on the eight PHP files above and validate the map.

```bash
php -l config/permission.php
for file in \
    plugins/islamdev/core/src/Security/Permissions/{ScopedPermissionRegistrar,TracksPermissionScope,CorePermissionCatalogue}.php \
    plugins/islamdev/core/src/Security/Models/{User,ScopedRole,ScopedPermission}.php \
    plugins/islamdev/core/src/Security/Providers/SecurityServiceProvider.php
do
    php -l "$file" || exit 1
done
vendor/bin/pint --dirty --format agent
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
print('Codebase map passed')
PYINDEX
git diff --check
```

## Demonstrate warm-state isolation on disposable databases

The temporary probe warms three Redis entries in one process, retains tenant A's user while in tenant B, and verifies that revoking a role permission only evicts A's key. Step 56 adds permanent coverage, including a reused worker with conflicting grants. Back up the root playground in the same Bash shell you will use for verification.

```bash
step55_backup="$(mktemp)" && cp -p playground.php "$step55_backup"
```

Temporarily replace `playground.php` with these complete contents.

```php
<?php

use Illuminate\Cache\RedisStore;
use Illuminate\Contracts\Console\Kernel;
use Illuminate\Support\Facades\DB;
use IslamDev\Core\Security\Models\ScopedPermission;
use IslamDev\Core\Security\Models\ScopedRole;
use IslamDev\Core\Security\Models\User;
use IslamDev\Core\Security\Permissions\ScopedPermissionRegistrar;
use IslamDev\Core\Tenancy\Models\Tenant;
use IslamDev\Core\Tenancy\Services\TenantProvisioner;
use PHPUnit\Framework\Assert;
use Spatie\Permission\PermissionRegistrar;

require __DIR__.'/tests/bootstrap.php';

$app = require __DIR__.'/bootstrap/app.php';
$app->make(Kernel::class)->bootstrap();

config(['permission.cache.store' => 'redis']);
$registrar = app(ScopedPermissionRegistrar::class);
$registrar->initializeCache();
Assert::assertSame($registrar, app(PermissionRegistrar::class));
Assert::assertInstanceOf(RedisStore::class, $registrar->getCacheStore());

$suffix = bin2hex(random_bytes(6));
$roleName = "step55-role-{$suffix}";
$allowed = "step55.{$suffix}.access";
$central = User::factory()->create();
$tenants = [];

foreach (['primary', 'secondary'] as $server) {
    $created = app(TenantProvisioner::class)->provision("step55-{$server}-{$suffix}", $server);
    Assert::assertTrue($created->created);
    $tenants[$server] = Tenant::query()->findOrFail($created->tenantId);
}

$setup = static function (User $user, string $guard, bool $grant) use ($roleName, $allowed): ScopedRole {
    $permission = ScopedPermission::create(['name' => $allowed, 'guard_name' => $guard]);
    $role = ScopedRole::create(['name' => $roleName, 'guard_name' => $guard]);
    $user->assignRole($role);

    if ($grant) {
        $role->givePermissionTo($permission);
    }

    Assert::assertSame($grant, $user->can($allowed));

    return $role;
};

$setup($central, 'web', true);
$centralKey = $registrar->cacheKey;
$repository = $registrar->getCacheRepository();
Assert::assertTrue($repository->has($centralKey));

$tenantKeys = [];
$tenantUser = null;
foreach ($tenants as $server => $tenant) {
    tenancy()->initialize($tenant);

    try {
        $local = User::factory()->create(['id' => $central->getKey(), 'email' => $central->email]);
        $setup($local, 'tenant', $server === 'primary');
        $tenantKeys[$server] = $registrar->cacheKey;
        Assert::assertTrue($repository->has($tenantKeys[$server]));
        Assert::assertFalse($central->can($allowed));

        if ($server === 'primary') {
            $tenantUser = $local;
        } else {
            Assert::assertFalse($tenantUser->can($allowed));
        }
    } finally {
        tenancy()->end();
    }
}

Assert::assertCount(3, array_unique([$centralKey, ...array_values($tenantKeys)]));
Assert::assertSame($centralKey, $registrar->cacheKey);
Assert::assertTrue($central->can($allowed));

tenancy()->initialize($tenants['primary']);

try {
    $localUser = User::query()->findOrFail($central->getKey());
    Assert::assertTrue($localUser->can($allowed));
    Assert::assertCount(1, $localUser->getAllPermissions());
    $role = ScopedRole::findByName($roleName, 'tenant');
    Assert::assertTrue($role->hasPermissionTo($allowed));
    ScopedRole::findByName($roleName, 'tenant')->revokePermissionTo($allowed);

    Assert::assertFalse($repository->has($tenantKeys['primary']));
    Assert::assertFalse($role->hasPermissionTo($allowed));
    Assert::assertTrue($repository->has($centralKey));
    Assert::assertTrue($repository->has($tenantKeys['secondary']));
    Assert::assertFalse($localUser->can($allowed));
    Assert::assertCount(0, $localUser->getAllPermissions());

    $role->givePermissionTo($allowed);
    Assert::assertTrue($localUser->can($allowed));
    User::query()->findOrFail($localUser->getKey())->removeRole($role);
    Assert::assertFalse($localUser->can($allowed));
} finally {
    tenancy()->end();
}

tenancy()->initialize($tenants['secondary']);

try {
    Assert::assertFalse(User::query()->findOrFail($central->getKey())->can($allowed));
} finally {
    tenancy()->end();
}

Assert::assertSame(config('tenancy.database.central_connection'), DB::getDefaultConnection());
Assert::assertSame($centralKey, $registrar->cacheKey);
Assert::assertTrue($central->can($allowed));
fwrite(STDOUT, "PASS: central and two tenant permission caches stayed isolated through local revocation and restored context.\n");
```

If the testing image is missing, run `docker compose -f docker-compose.testing.yaml build app`. Run this block in the same Bash shell as the backup. It starts the app with the saved probe, restores the original playground, and recreates the disposable databases before running the regressions.

```bash
(
    set -euo pipefail
    : "${step55_backup:?Back up playground.php before replacing it}"
    step55_project="crownfalcon-step55-$(date +%s)-$$"
    compose() { docker compose -p "${step55_project:?}" -f docker-compose.testing.yaml "$@"; }
    cleanup() {
        result=$?
        trap - EXIT
        cp -p "${step55_backup:?}" playground.php && rm -f "$step55_backup" || result=1
        compose down --volumes --remove-orphans || result=1
        exit "$result"
    }
    trap cleanup EXIT
    printf 'Disposable project: %s\n' "$step55_project"

    compose up -d --wait --wait-timeout 240 app nginx worker-central worker-tenant
    compose exec -T --user www-data app php playground.php
    cp -p "$step55_backup" playground.php
    compose down --volumes --remove-orphans

    compose run --rm tests php artisan test --compact --fail-on-skipped \
        plugins/islamdev/core/tests/Feature/Security/Permissions/CorePermissionCatalogueTest.php \
        plugins/islamdev/core/tests/Feature/Security/Models/UserTest.php \
        plugins/islamdev/core/tests/Feature/Tenancy/CentralMigrationCompatibilityTest.php \
        plugins/islamdev/core/tests/Feature/Tenancy/ServerAwareMaintenanceTest.php \
        plugins/islamdev/core/tests/Feature/Tenancy/Queues
    compose run --rm tests php artisan test --compact --fail-on-skipped
)
git diff --check
git status --short
```

Expect one PASS line from the probe and both test runs to pass with zero skips. If cleanup is interrupted, restore the playground from `step55_backup` and run `down --volumes --remove-orphans` with the printed project name and `docker-compose.testing.yaml`. Submit the diff, probe output, test counts, and cleanup evidence for review.
