<?php

use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use IslamDev\Core\Security\Authorization\AccessTransaction;
use IslamDev\Core\Security\Authorization\BootstrapAdministrator;
use IslamDev\Core\Security\Authorization\ChangeAccess;
use IslamDev\Core\Security\Authorization\CoreAccess;
use IslamDev\Core\Security\Models\ScopedPermission;
use IslamDev\Core\Security\Models\ScopedRole;
use IslamDev\Core\Security\Models\User;
use IslamDev\Core\Security\Permissions\CorePermissionCatalogue as Catalogue;
use IslamDev\Core\Security\Permissions\ScopedPermissionRegistrar;

beforeEach(function (): void {
    config(['permission.cache.store' => 'array']);
    app(ScopedPermissionRegistrar::class)->initializeCache();
    DB::connection('central')->beginTransaction();
});

afterEach(function (): void {
    Auth::forgetGuards();
    DB::connection('central')->rollBack(0);
    app(ScopedPermissionRegistrar::class)->forgetCachedPermissions();
});

function step58Administrator(): User
{
    $user = User::factory()->create();
    app(BootstrapAdministrator::class)->run('platform', (string) $user->getKey());

    return $user;
}

it('requires panel access as well as the specific local view or management grant', function (): void {
    app(Catalogue::class)->initialize(null);
    $actor = User::factory()->create();
    $target = User::factory()->create();
    $role = ScopedRole::create(['name' => 'step58-reader', 'guard_name' => 'web']);
    $role->givePermissionTo(Catalogue::ViewUsers, Catalogue::ViewRoles, Catalogue::ViewSettings);
    $actor->assignRole($role);
    $gate = Gate::forUser($actor);

    expect($gate->allows('viewAny', User::class))->toBeFalse();
    expect($gate->allows('view', $role))->toBeFalse();
    expect($gate->allows('core-settings-view'))->toBeFalse();

    $actor->givePermissionTo(Catalogue::AccessPanel);
    foreach ([User::class, ScopedRole::class] as $model) {
        expect($gate->allows('viewAny', $model))->toBeTrue();
        expect($gate->allows('create', $model))->toBeFalse();
    }
    expect($gate->allows('view', $target))->toBeTrue();
    expect($gate->allows('view', $role))->toBeTrue();
    expect($gate->allows('core-settings-view'))->toBeTrue();
    expect($gate->allows('core-settings-update'))->toBeFalse();

    $actor->givePermissionTo(Catalogue::ManageUsers, Catalogue::ManageRoles, Catalogue::ManageSettings);
    expect($gate->allows('create', User::class))->toBeTrue();
    expect($gate->allows('create', ScopedRole::class))->toBeTrue();
    expect($gate->allows('core-settings-update'))->toBeTrue();
    expect($gate->allows('update', $target))->toBeFalse();
    expect($gate->allows('update', $role))->toBeFalse();
    expect($gate->allows('changeAccess', $target))->toBeFalse();

    $actor->revokePermissionTo(Catalogue::AccessPanel);
    expect($gate->allows('core-settings-update'))->toBeFalse();
    expect($gate->allows('create', User::class))->toBeFalse();
    expect($gate->allows('create', ScopedRole::class))->toBeFalse();
});

it('denies direct escalation even with legacy grants named after Gate abilities', function (): void {
    $admin = step58Administrator();
    $member = User::factory()->create();
    $member->givePermissionTo(Catalogue::AccessPanel);
    foreach (['update', 'changeAccess', 'core-settings-update'] as $name) {
        $permission = ScopedPermission::query()->firstOrCreate(['guard_name' => 'web', 'name' => $name]);
        $member->givePermissionTo($permission);
        expect($member->permissions()->whereKey($permission->id)->exists())->toBeTrue();
    }
    $powerful = ScopedRole::create(['name' => 'step58-manager', 'guard_name' => 'web']);
    $powerful->givePermissionTo(Catalogue::ManageSettings);
    $this->actingAs($member, 'web');
    $changes = app(ChangeAccess::class);

    expect(Gate::allows('update', $admin))->toBeFalse();
    expect(Gate::allows('update', $powerful))->toBeFalse();
    expect(Gate::allows('changeAccess', $member))->toBeFalse();
    expect(Gate::allows('core-settings-update'))->toBeFalse();
    expect(fn () => $changes->assignRole($member, $powerful))->toThrow(AuthorizationException::class);
    expect(fn () => $changes->delete($admin))->toThrow(AuthorizationException::class);
    expect(fn () => $changes->revoke($powerful, Catalogue::ManageSettings))->toThrow(AuthorizationException::class);
    expect($member->roles()->exists())->toBeFalse();
    expect($powerful->permissions()->count())->toBe(1);
    expect(app(CoreAccess::class)->administrator($admin))->toBeTrue();
});

it('allows an administrator to change another user and an unheld local role', function (): void {
    $admin = step58Administrator();
    $member = User::factory()->create();
    $member->givePermissionTo(Catalogue::AccessPanel);
    $role = ScopedRole::create(['name' => 'step58-editor', 'guard_name' => 'web']);
    $role->givePermissionTo(Catalogue::ManageSettings);
    $this->actingAs($admin, 'web');
    $changes = app(ChangeAccess::class);

    expect(Gate::allows('update', $member))->toBeTrue();
    expect(Gate::allows('update', $role))->toBeTrue();
    expect(Gate::allows('changeAccess', $member))->toBeTrue();
    $changes->assignRole($member, $role);
    expect(Gate::forUser($member)->allows('core-settings-update'))->toBeTrue();
    $changes->revoke($role, Catalogue::ManageSettings);
    expect(Gate::forUser($member)->allows('core-settings-update'))->toBeFalse();
    $changes->revoke($member, Catalogue::AccessPanel);
    expect($member->permissions()->exists())->toBeFalse();
    $changes->removeRole($member, $role);
    expect($member->roles()->exists())->toBeFalse();
    $changes->delete($role);
    $changes->delete($member);
    expect(ScopedRole::query()->find($role->id))->toBeNull();
    expect(User::query()->find($member->id))->toBeNull();
    expect(app(CoreAccess::class)->administrator($admin))->toBeTrue();
});

it('protects self, held roles and the reserved role until an operator bootstraps a successor', function (): void {
    $first = step58Administrator();
    $reserved = $first->roles()->sole();
    $held = ScopedRole::create(['name' => 'step58-held', 'guard_name' => 'web']);
    $held->givePermissionTo(Catalogue::ViewUsers);
    $first->assignRole($held);
    $second = User::factory()->create();
    $this->actingAs($first, 'web');
    $changes = app(ChangeAccess::class);
    $access = app(CoreAccess::class);

    expect($access->anotherAdministrator($first))->toBeFalse();
    expect(Gate::allows('update', $first))->toBeFalse();
    expect(Gate::allows('update', $reserved))->toBeFalse();
    expect(Gate::allows('update', $held))->toBeFalse();
    expect(fn () => $changes->delete($first))->toThrow(AuthorizationException::class);
    expect(fn () => $changes->removeRole($first, $reserved))->toThrow(AuthorizationException::class);
    expect(fn () => $changes->assignRole($second, $reserved))->toThrow(AuthorizationException::class);
    expect(fn () => $changes->delete($reserved))->toThrow(AuthorizationException::class);
    expect(fn () => $changes->revoke($reserved, Catalogue::AccessPanel))->toThrow(AuthorizationException::class);
    expect(fn () => $changes->revoke($held, Catalogue::ViewUsers))->toThrow(AuthorizationException::class);
    expect($second->roles()->exists())->toBeFalse();
    expect($access->administrator($first))->toBeTrue();

    app(BootstrapAdministrator::class)->run('platform', (string) $second->id);
    expect($access->anotherAdministrator($first))->toBeTrue();
    $this->actingAs($second, 'web');
    expect(fn () => $changes->delete($reserved))->toThrow(AuthorizationException::class);
    $changes->removeRole($first, $reserved);
    expect($access->administrator($first))->toBeFalse();
    expect($access->administrator($second))->toBeTrue();
    expect($access->anotherAdministrator($second))->toBeFalse();
    expect(Gate::forUser($first)->allows('core-settings-update'))->toBeFalse();
});

it('rolls back a write that leaves no usable administrator', function (string $mutation): void {
    $admin = step58Administrator();
    $role = $admin->roles()->sole();
    $ran = false;

    $write = static function () use ($admin, $role, $mutation, &$ran): void {
        match ($mutation) {
            'user' => $admin->delete(),
            'credentials' => User::query()->whereKey($admin->id)->update(['password' => 'invalid-hash']),
            'assignment' => $admin->removeRole($role),
            'role' => $role->update(['name' => 'step58-renamed']),
            'permission' => $role->revokePermissionTo(Catalogue::AccessPanel),
        };
        $ran = true;
    };

    expect(fn () => app(AccessTransaction::class)->run($write))
        ->toThrow(AuthorizationException::class, 'Bootstrap a usable local administrator first.');
    expect($ran)->toBeTrue();
    $restored = User::query()->findOrFail($admin->id);
    expect($restored->roles()->sole()->name)->toBe(CoreAccess::Administrator);
    expect($restored->roles()->sole()->permissions()->count())->toBe(7);
    expect(app(CoreAccess::class)->administrator($restored))->toBeTrue();
    expect(Gate::forUser($restored)->allows('core-settings-update'))->toBeTrue();
})->with(['user', 'credentials', 'assignment', 'role', 'permission']);
