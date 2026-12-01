<?php

use Database\Factories\UserFactory;
use Filament\Facades\Filament;
use Illuminate\Contracts\Database\ModelIdentifier;
use Illuminate\Queue\SerializesAndRestoresModelIdentifiers;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use IslamDev\Core\Security\Models\User;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Spatie\Permission\PermissionRegistrar;

it('authenticates a factory-created central account as the Core user', function (): void {
    $central = DB::connection('central');
    $central->beginTransaction();

    try {
        $guard = Auth::guard(Filament::getPanel('admin')->getAuthGuard());
        $created = User::factory()->create(['password' => 'step46-test-password']);

        $authenticated = $guard->once([
            'email' => $created->email,
            'password' => 'step46-test-password',
        ]);

        expect($authenticated)->toBeTrue();
        expect($guard->getProvider()->getModel())->toBe(User::class);
        expect($guard->user()::class)->toBe(User::class);
        expect($guard->id())->toBe($created->getKey());
    } finally {
        $central->rollBack();
    }
});

it('builds a Core user from the direct factory and preserves the unverified state', function (): void {
    $user = UserFactory::new()->unverified()->make();

    expect($user::class)->toBe(User::class);
    expect($user->email_verified_at)->toBeNull();
});

it('resolves the current default connection for a new user query', function (): void {
    $original = DB::getDefaultConnection();

    try {
        DB::setDefaultConnection('pgsql');

        expect(User::query()->getConnection()->getName())->toBe('pgsql');
    } finally {
        DB::setDefaultConnection($original);
    }
});

it('honors independent role and direct permissions from historical central pivots', function (): void {
    $central = DB::connection('central');
    $originalCacheStore = config('permission.cache.store');
    $registrar = app(PermissionRegistrar::class);
    $central->beginTransaction();

    try {
        config(['permission.cache.store' => 'array']);
        $registrar->initializeCache();

        $assigned = User::factory()->create();
        $unassigned = User::factory()->create();
        $role = Role::create(['name' => 'step46-legacy-role', 'guard_name' => 'web']);
        $inherited = Permission::create(['name' => 'step46-inherited', 'guard_name' => 'web']);
        $direct = Permission::create(['name' => 'step46-direct', 'guard_name' => 'web']);
        $role->givePermissionTo($inherited);

        $central->table('model_has_roles')->insert([
            'role_id' => $role->getKey(),
            'model_type' => 'App\Models\User',
            'model_id' => $assigned->getKey(),
        ]);
        $central->table('model_has_permissions')->insert([
            'permission_id' => $direct->getKey(),
            'model_type' => 'App\Models\User',
            'model_id' => $assigned->getKey(),
        ]);

        $user = User::query()->findOrFail($assigned->getKey());

        expect($user->hasRole($role))->toBeTrue();
        expect($user->can($inherited->name))->toBeTrue();
        expect($user->hasDirectPermission($inherited))->toBeFalse();
        expect($user->can($direct->name))->toBeTrue();
        expect($user->hasDirectPermission($direct))->toBeTrue();
        expect($unassigned->canAny([$inherited->name, $direct->name]))->toBeFalse();
    } finally {
        try {
            $central->rollBack();
        } finally {
            config(['permission.cache.store' => $originalCacheStore]);
            $registrar->initializeCache();
        }
    }
});

it('restores a PHP object serialized under the historical user class', function (): void {
    $user = unserialize('O:15:"App\Models\User":0:{}', [
        'allowed_classes' => ['App\Models\User'],
    ]);

    expect($user::class)->toBe(User::class);
});

it('restores a legacy queue user identifier on its recorded central connection', function (): void {
    $central = DB::connection('central');
    $central->beginTransaction();

    try {
        $created = User::factory()->create();
        $identifier = new ModelIdentifier('App\Models\User', $created->getKey(), [], 'central');
        $restorer = new class
        {
            use SerializesAndRestoresModelIdentifiers;
        };

        $user = $restorer->restoreModel(unserialize(serialize($identifier)));

        expect($user::class)->toBe(User::class);
        expect($user->is($created))->toBeTrue();
        expect($user->getConnectionName())->toBe('central');
    } finally {
        $central->rollBack();
    }
});
