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
class User extends Authenticatable implements FilamentUser {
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

    public function canAccessPanel(Panel $panel): bool {
        $scope = request()->attributes->get(HandleTenantRequests::AUTH_SCOPE);
        $connection = DB::getDefaultConnection();

        if (
            ! $this->isInCurrentPermissionScope() ||
            Auth::getDefaultDriver() !== $panel->getAuthGuard() ||
            $this->getConnection()->getName() !== $connection
        ) {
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

    public function guardName(): string {
        return $this->getConnection()->getName() === 'tenant' ? 'tenant' : 'web';
    }

    public function checkPermissionTo(mixed $permission, ?string $guardName = null): bool {
        if (is_string($permission) && in_array(strtolower(str_replace('-', '', $permission)), [
            'viewany',
            'view',
            'create',
            'update',
            'delete',
            'changeaccess',
            'coresettingsview',
            'coresettingsupdate',
        ], true)) {
            return false;
        }

        return $this->isInCurrentPermissionScope()
            && $this->permissionInputIsLocal($permission)
            && $this->checkPackagePermission($permission, $guardName);
    }

    public function hasRole(mixed $roles, ?string $guard = null): bool {
        if (! $this->isInCurrentPermissionScope() || ! $this->permissionInputIsLocal($roles)) {
            return false;
        }

        if ($roles instanceof Collection) {
            $roles = $roles->all();
        }

        return $this->hasPackageRole($roles, $guard);
    }

    public function filterPermission(mixed $permission, ?string $guardName = null): PermissionContract {
        $this->requireCurrentPermissionScope();
        $this->requireLocalPermissionInput($permission);

        return $this->filterPackagePermission($permission, $guardName);
    }

    public function roles(): BelongsToMany {
        $this->requireCurrentPermissionScope();

        return $this->packageRoles();
    }

    public function permissions(): BelongsToMany {
        $this->requireCurrentPermissionScope();

        return $this->packagePermissions();
    }

    public function assignRole(mixed ...$roles): static {
        $this->requireCurrentPermissionScope();
        $this->assignPackageRole(...$roles);
        app(ScopedPermissionRegistrar::class)->invalidateAssignmentRelations();

        return $this;
    }

    public function removeRole(mixed ...$roles): static {
        $this->requireCurrentPermissionScope();
        $this->removePackageRole(...$roles);
        app(ScopedPermissionRegistrar::class)->invalidateAssignmentRelations();

        return $this;
    }

    public function givePermissionTo(mixed ...$permissions): static {
        $this->requireCurrentPermissionScope();
        $this->givePackagePermission(...$permissions);
        app(ScopedPermissionRegistrar::class)->invalidateAssignmentRelations();

        return $this;
    }

    public function revokePermissionTo(mixed $permission): static {
        $this->requireCurrentPermissionScope();
        $this->revokePackagePermission($permission);
        app(ScopedPermissionRegistrar::class)->invalidateAssignmentRelations();

        return $this;
    }

    protected function ensureModelSharesGuard(mixed $roleOrPermission): void {
        $this->ensurePackageGuard($roleOrPermission);
        $this->requireLocalPermissionInput($roleOrPermission);
    }

    /**
     * Preserve the discriminator used by both historical authorization pivots.
     * getMorphClass() tells Laravel what value to use in Spatie’s model_type column for user role and permission assignments.
     */
    public function getMorphClass(): string {
        return 'App\Models\User';
    }

    /**
     * Validate explicit writes while preserving historical values on hydration.
     *
     * @return Attribute<string|null, mixed>
     */
    protected function language(): Attribute {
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
    protected function casts(): array {
        return [
            'email_verified_at' => 'datetime',
            'password' => 'hashed',
        ];
    }
}
