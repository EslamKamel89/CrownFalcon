<?php

use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Str;
use IslamDev\Core\Security\Authorization\BootstrapAdministrator;
use IslamDev\Core\Security\Authorization\ChangeAccess;
use IslamDev\Core\Security\Authorization\CoreAccess;
use IslamDev\Core\Security\Models\ScopedPermission;
use IslamDev\Core\Security\Models\ScopedRole;
use IslamDev\Core\Security\Models\User;
use IslamDev\Core\Security\Permissions\CorePermissionCatalogue;
use IslamDev\Core\Security\Permissions\ScopedPermissionRegistrar;
use IslamDev\Core\Tenancy\Models\Tenant;
use IslamDev\Core\Tenancy\Services\TenantProvisioner;
use IslamDev\Core\Tests\Helpers\ProvisioningProbe;
use IslamDev\Core\Tests\Helpers\RequestProbe;
use IslamDev\Core\Tests\Helpers\TenantFixtures;

function step58Provision(TenantFixtures $fixtures, string $server): Tenant
{
    $result = app(TenantProvisioner::class)->provision(ProvisioningProbe::label(), $server);
    $tenant = Tenant::query()->findOrFail($result->tenantId);
    $fixtures->remember($tenant);
    expect($result->created)->toBeTrue();
    expect($tenant->serverId())->toBe($server);

    return $tenant;
}

function step58AssertGrant(User $user, string $guard): void
{
    $names = app(CorePermissionCatalogue::class)->names();
    $permissions = ScopedPermission::query()->where('guard_name', $guard)->whereIn('name', $names);
    expect($permissions->pluck('name')->all())->toEqualCanonicalizing($names);

    $role = ScopedRole::query()->where('guard_name', $guard)->where('name', CoreAccess::Administrator)->sole();
    expect($role->permissions()->pluck('permissions.name')->all())->toEqualCanonicalizing($names);
    expect($user->roles()->whereKey($role->getKey())->count())->toBe(1);
    expect(app(CoreAccess::class)->administrator($user))->toBeTrue();
    expect(Gate::forUser($user)->allows('core-settings-update'))->toBeTrue();
}

beforeEach(function (): void {
    config(['permission.cache.store' => 'array']);
    app(ScopedPermissionRegistrar::class)->initializeCache();
});

afterEach(function (): void {
    try {
        if (tenancy()->initialized) {
            tenancy()->end();
        }
    } finally {
        Auth::forgetGuards();
        Auth::shouldUse('web');
        $central = DB::connection('central');
        if ($central->transactionLevel() > 0) {
            $central->rollBack(0);
        }
        app(ScopedPermissionRegistrar::class)->forgetCachedPermissions();
    }
});

it('requires operator confirmation and canonical scope and local ID before changing platform access', function (): void {
    DB::connection('central')->beginTransaction();
    $user = User::factory()->create();
    $id = (string) $user->getKey();
    $command = 'core:bootstrap-administrator';
    $args = ['target' => 'platform', 'user' => $id];
    $setup = app(BootstrapAdministrator::class);
    $before = ScopedPermission::query()->count();

    expect(Artisan::call($command, $args))->toBe(1);
    expect(Artisan::output())->toContain('--confirm-grant');

    foreach (['', 'central', 'tenant:', 'tenant:a:b', ' platform'] as $bad) {
        expect(fn () => $setup->run($bad, $id))->toThrow(InvalidArgumentException::class);
    }
    foreach (['0', '-1', '0'.$id, $id.'.0', ' '.$id] as $bad) {
        expect(fn () => $setup->run('platform', $bad))->toThrow(InvalidArgumentException::class);
    }

    $args['--confirm-grant'] = true;
    expect(Artisan::call($command, ['target' => 'tenant:'.(string) Str::uuid()] + $args))->toBe(1);
    expect(Artisan::output())->toContain('Verify the scope, database, local account and reserved role');
    expect($user->roles()->exists())->toBeFalse();
    expect(ScopedPermission::query()->count())->toBe($before);
    RequestProbe::assertCentral();

    $password = $user->getAuthPassword();
    expect(Artisan::call($command, $args))->toBe(0);
    expect(Artisan::output())->toContain('Local Core administrator confirmed.');
    $setup->run('platform', $id);
    step58AssertGrant($user, 'web');
    expect($user->fresh()->getAuthPassword())->toBe($password);
    expect(Auth::guard('web')->hasUser())->toBeFalse();
});

it('repairs only the selected tenant and returns to the signed-in caller on both outcomes', function (): void {
    $caller = step58Provision($this->tenantFixtures, 'primary');
    $selected = step58Provision($this->tenantFixtures, 'secondary');
    DB::connection('central')->beginTransaction();
    $platform = User::factory()->create();
    $id = (string) $platform->getKey();
    $attributes = ['id' => $platform->getKey(), 'email' => $platform->email];
    $target = 'tenant:'.$selected->getTenantKey();
    $setup = app(BootstrapAdministrator::class);
    $registrar = app(ScopedPermissionRegistrar::class);
    $actor = $caller->run(fn (): User => User::factory()->create($attributes));
    $foreign = $caller->run(fn (): User => User::factory()->create(['id' => (int) $id + 1]));

    tenancy()->initialize($caller);
    $this->actingAs($actor, 'tenant');
    app()->setLocale('ar');
    $cacheKey = $registrar->cacheKey;
    $restored = static function () use ($caller, $actor, $registrar, $cacheKey): void {
        expect(tenancy()->initialized)->toBeTrue();
        expect(tenant()->getTenantKey())->toBe($caller->getTenantKey());
        expect(DB::getDefaultConnection())->toBe('tenant');
        expect($registrar->cacheKey)->toBe($cacheKey);
        expect(Auth::getDefaultDriver())->toBe('tenant');
        expect(Auth::guard('tenant')->user())->toBe($actor);
        expect(app()->getLocale())->toBe('ar');
        expect($actor->roles()->exists())->toBeFalse();
        expect(Gate::forUser($actor)->allows('core-settings-update'))->toBeFalse();
    };

    try {
        expect(fn () => $setup->run($target, $id))->toThrow(ModelNotFoundException::class);
        $restored();
        expect(Artisan::call('core:bootstrap-administrator', [
            'target' => $target, 'user' => $id, '--confirm-grant' => true,
        ]))->toBe(1);
        $restored();
    } finally {
        tenancy()->end();
        Auth::shouldUse('web');
        app()->setLocale('en');
    }

    $selected->run(function () use ($attributes): void {
        expect(User::query()->count())->toBe(0);
        expect(ScopedPermission::query()->count())->toBe(0);
        expect(ScopedRole::query()->count())->toBe(0);
        $user = User::factory()->create($attributes);
        $one = ScopedPermission::create(['guard_name' => 'tenant', 'name' => CorePermissionCatalogue::AccessPanel]);
        $role = ScopedRole::create(['guard_name' => 'tenant', 'name' => CoreAccess::Administrator]);
        $role->givePermissionTo($one);
        $user->assignRole($role);
        expect(app(CoreAccess::class)->administrator($user))->toBeFalse();
    });

    tenancy()->initialize($caller);
    $this->actingAs($actor, 'tenant');
    app()->setLocale('ar');
    try {
        $setup->run($target, $id);
        $restored();
        expect(Artisan::call('core:bootstrap-administrator', [
            'target' => $target, 'user' => $id, '--confirm-grant' => true,
        ]))->toBe(0);
        $restored();
    } finally {
        tenancy()->end();
        Auth::shouldUse('web');
        app()->setLocale('en');
    }

    RequestProbe::assertCentral();
    expect($platform->roles()->exists())->toBeFalse();
    expect(Gate::forUser($platform)->allows('core-settings-update'))->toBeFalse();
    $selected->run(function () use ($id, $platform, $actor, $foreign): void {
        $local = User::query()->findOrFail($id);
        step58AssertGrant($local, 'tenant');
        expect(ScopedPermission::query()->count())->toBe(7);
        expect(ScopedRole::query()->count())->toBe(1);
        expect($local->roles()->count())->toBe(1);
        expect(Auth::guard('tenant')->hasUser())->toBeFalse();
        expect(Gate::forUser($platform)->allows('core-settings-update'))->toBeFalse();
        expect(Gate::forUser($actor)->allows('core-settings-update'))->toBeFalse();
        expect(Gate::forUser($local)->allows('view', $actor))->toBeFalse();
        expect(Gate::forUser($local)->allows('view', $platform))->toBeFalse();

        $changes = app(ChangeAccess::class);
        $member = User::factory()->create(['id' => (int) $id + 1]);
        $role = ScopedRole::create(['name' => 'step58-local', 'guard_name' => 'tenant']);
        $role->givePermissionTo(ScopedPermission::query()->where('name', CorePermissionCatalogue::AccessPanel)->sole());
        try {
            Auth::guard('tenant')->setUser($local);
            Auth::shouldUse('web');
            expect(fn () => $changes->assignRole($member, $role))->toThrow(AuthorizationException::class);
            Auth::shouldUse('tenant');
            expect(fn () => $changes->assignRole($foreign, $role))->toThrow(AuthorizationException::class);
            expect($member->roles()->exists())->toBeFalse();
            $changes->assignRole($member, $role);
            expect($member->roles()->whereKey($role->id)->exists())->toBeTrue();
            $changes->removeRole($member, $role);
            expect($member->roles()->exists())->toBeFalse();
        } finally {
            Auth::forgetGuards();
            Auth::shouldUse('web');
        }
    });
});

it('rolls back an ambiguous partial administrator role instead of elevating another holder', function (): void {
    DB::connection('central')->beginTransaction();
    $holder = User::factory()->create();
    $candidate = User::factory()->create();
    $role = ScopedRole::create(['name' => CoreAccess::Administrator, 'guard_name' => 'web']);
    $holder->assignRole($role);
    $before = ScopedPermission::query()->count();

    expect(fn () => app(BootstrapAdministrator::class)->run('platform', (string) $candidate->id))
        ->toThrow(LogicException::class, 'Review existing role assignments.');

    expect(ScopedPermission::query()->count())->toBe($before);
    expect($role->permissions()->exists())->toBeFalse();
    expect($candidate->roles()->exists())->toBeFalse();
    expect($holder->roles()->whereKey($role->id)->exists())->toBeTrue();
    expect(Gate::forUser($holder)->allows('core-settings-update'))->toBeFalse();
});
