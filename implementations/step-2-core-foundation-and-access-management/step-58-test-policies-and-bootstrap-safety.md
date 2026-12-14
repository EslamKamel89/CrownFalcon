# Step 58 — Test policies and bootstrap safety

[Approved scope](../../docs/features/step-2-core-foundation-and-access-management/implementation.md#step-58--test-policies-and-bootstrap-safety) · Start from accepted Step 57, commit `586bd4a`. Laravel 13.30.1, Pest 5.1.3, Filament 5.7.8, Livewire 4.4.3 and Spatie Permission 8.3.0 are installed.

Lock down the existing Gate and change-service boundaries, the reusable bootstrap and operator command, and real panel requests. User and role management pages and the settings store do not exist yet. Test their current policies directly. Use the existing signed language-preference page for Livewire writes. Leave production code, progress files, dependencies and the global factory unchanged.

## Prepare the test files

From the repository root, preserve unrelated work separately before using dirty-file formatting. Check both generated and destination paths are free. Generate each stub once. The replacement blocks below include all contents.

```bash
(
    set -eu
    git status --short --branch
    git rev-parse HEAD origin/main
    composer show --direct
    destination=plugins/islamdev/core/tests/Feature/Security/Authorization
    mkdir -p "$destination"
    for name in BootstrapAdministratorTest ChangeAccessTest; do
        test ! -e "tests/Feature/$name.php"
        test ! -e "$destination/$name.php"
        php artisan make:test --pest "$name" --no-interaction
        mv "tests/Feature/$name.php" "$destination/$name.php"
    done
)
```

Expect two stubs under Core only. The existing Pest configuration applies Core's guarded test case. Finish all three files before running the checks.

## Bootstrap selection, retry and recovery

Provision before starting the central transaction. Keep the original central connection for rollback across scope switches. The fixture manager owns both tenant databases. Keep permission caching local to the test process.


### Replace the generated stub at `plugins/islamdev/core/tests/Feature/Security/Authorization/BootstrapAdministratorTest.php`

```php
<?php

use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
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
    expect(Artisan::call($command, ['target' => 'tenant:'.(string) Illuminate\Support\Str::uuid()] + $args))->toBe(1);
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
```

## Policies and protected writes

Use a real local administrator and fresh reads after each mutation. The rollback cases deliberately run destructive writes inside AccessTransaction to reach its postcondition independently of policy denials. This is test-only fault injection. Recovery requires an operator to bootstrap a verified second local account before retiring the first. A role name alone, a damaged account or an ordinary role grant cannot replace that procedure.


### Replace the generated stub at `plugins/islamdev/core/tests/Feature/Security/Authorization/ChangeAccessTest.php`

```php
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
```

## Real panel and signed Livewire requests

Preserve the Step 52 scenarios and Step 57 fixture. Let the existing browser send an empty calls array for a property-only update. The new cases use real credentials and cookies on both hosts. They verify the same account can log in once granted access, then submit valid snapshots after revocation. No browser dependency or extra route is needed.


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
    public function action(string $snapshot, ?string $method, array $updates = []): TestResponse
    {
        return $this->send('POST', Livewire::getUpdateUri(), ['components' => [[
            'snapshot' => $snapshot,
            'updates' => $updates,
            'calls' => $method === null ? [] : [['path' => '', 'method' => $method, 'params' => []]],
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

it('rejects an ungranted login and forbids signed updates and saves after revocation', function (string $panel): void {
    $tenant = $panel === 'tenant' ? provisionPanelEntryTenant($this->tenantFixtures, 'secondary') : null;
    $browser = new PanelEntryBrowser($this, $tenant);
    $local = static function (Closure $operation) use ($tenant): mixed {
        if ($tenant === null) {
            return $operation();
        }

        tenancy()->initialize($tenant);
        try {
            return $operation();
        } finally {
            tenancy()->end();
        }
    };
    $password = 'step58-panel-password';
    $user = $local(static fn (): User => User::factory()->create(['password' => $password]));
    $id = $user->getKey();

    try {
        $login = PanelEntryBrowser::snapshot($browser->visit('/login?lang=en'), 'data');
        $failure = $browser->action($login, 'authenticate', [
            'data.email' => $user->email,
            'data.password' => $password,
        ])->assertOk();
        $state = json_decode($failure->json('components.0.snapshot'), true, flags: JSON_THROW_ON_ERROR);
        expect($state['memo']['errors']['data.email'])
            ->toContain(trans('filament-panels::auth/pages/login.messages.failed', [], 'en'));
        $browser->visit()->assertRedirect($browser->url('/login'));

        $local(static function () use ($id): void {
            $account = User::query()->findOrFail($id);
            $account->givePermissionTo(ScopedPermission::query()->firstOrCreate([
                'guard_name' => $account->guardName(),
                'name' => CorePermissionCatalogue::AccessPanel,
            ]));
        });
        $browser->login($user->email, $password)->assertOk();
        $browser->visit()->assertOk();
        $page = $browser->visit('/language-preference');
        $snapshot = PanelEntryBrowser::snapshot($page, 'ownerId');
        $updated = $browser->action($snapshot, null, ['data.language' => 'ar'])->assertOk();
        $signed = $updated->json('components.0.snapshot');
        $state = json_decode($signed, true, flags: JSON_THROW_ON_ERROR);
        expect($state['data']['ownerId'])->toBe((string) $id);

        $local(static function () use ($id): void {
            $account = User::query()->findOrFail($id);
            $account->revokePermissionTo($account->permissions()->sole());
            expect($account->permissions()->exists())->toBeFalse();
        });

        $browser->action($signed, null, ['data.language' => 'en'])->assertForbidden();
        $browser->action($signed, 'save', ['data.language' => 'ar'])->assertForbidden();
        $browser->visit('/language-preference')->assertForbidden();
        $browser->visit()->assertForbidden();
        expect($local(static fn (): ?string => User::query()->findOrFail($id)->language))->toBeNull();
    } finally {
        try {
            $browser->cleanup();
        } finally {
            if ($tenant === null) {
                $user->delete();
            }
        }
    }
})->with(['admin', 'tenant']);
```

## Maintain the codebase map during implementation

After formatting, update only these entries in `CODEBASE_MAP.json`. Preserve the other entries. No application classes, routes, configuration or infrastructure change.

- Add `plugins/islamdev/core/tests/Feature/Security/Authorization/BootstrapAdministratorTest.php` for explicit bootstrap, confirmation, retry, ambiguous grants, context restoration and cross-scope writes. Index `step58Provision(TenantFixtures $fixtures, string $server): Tenant` and `step58AssertGrant(User $user, string $guard): void`.
- Add `plugins/islamdev/core/tests/Feature/Security/Authorization/ChangeAccessTest.php` for policy decisions, serialized changes, recovery and rollback. Index `step58Administrator(): User`.
- Refresh `plugins/islamdev/core/tests/Feature/Security/Filament/PanelEntryBoundariesTest.php` for denied admission and post-revocation updates. In PanelEntryBrowser index `public function action(string $snapshot, ?string $method, array $updates = []): TestResponse`. Preserve the other symbols.

## Verify from the repository root

Run Pint first. After updating the map, run the rest of this block. Compare the indexed declarations with the formatted files.

```bash
vendor/bin/pint --dirty --format agent
php -l plugins/islamdev/core/tests/Feature/Security/Authorization/BootstrapAdministratorTest.php
php -l plugins/islamdev/core/tests/Feature/Security/Authorization/ChangeAccessTest.php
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
base = 'plugins/islamdev/core/tests/Feature/Security/'
for name in ['Authorization/BootstrapAdministratorTest.php', 'Authorization/ChangeAccessTest.php', 'Filament/PanelEntryBoundariesTest.php']:
    assert base + name in entries, name
print('Codebase map passed')
PYINDEX
git diff --check
```


Expect no lint or whitespace errors and a successful map check. If the testing image is missing, build it with `docker compose -f docker-compose.testing.yaml build app`. Run in Bash. The exit trap removes only the disposable project's containers, networks and volumes. Leave the existing stack guards enabled.

```bash
(
    set -euo pipefail
    step58_project="crownfalcon-step58-$(date +%s)-$$"
    step58_compose() { docker compose -p "${step58_project:?}" -f docker-compose.testing.yaml "$@"; }
    step58_cleanup() {
        result=$?
        trap - EXIT
        step58_compose down --volumes --remove-orphans || result=1
        exit "$result"
    }
    trap step58_cleanup EXIT
    printf 'Disposable project %s\n' "$step58_project"
    security=plugins/islamdev/core/tests/Feature/Security
    step58_compose run --rm tests php artisan test --compact --fail-on-skipped \
        "$security/Authorization/BootstrapAdministratorTest.php" \
        "$security/Authorization/ChangeAccessTest.php" \
        "$security/Filament/PanelEntryBoundariesTest.php"
    step58_compose run --rm tests php artisan test --compact --fail-on-skipped \
        "$security" plugins/islamdev/core/tests/Feature/Localization \
        plugins/islamdev/core/tests/Feature/Tenancy/Isolation/SessionIsolationTest.php
    step58_compose run --rm tests php artisan test --compact --fail-on-skipped
)
```

Expected on the Step 57 baseline: 18 tests across the three files (14 new cases and four retained panel cases), 89 related tests and 533 full serial tests. Require exit zero and zero skips. Record actual assertions and investigate any count discrepancy. The two panel cases must return 403 after revocation, including for property-only requests. A successful redirect or a stale write is a failure. If a check fails, isolate the failing file with the same guarded command, rerun it after each correction and repeat all three suites on the final diff. Investigate Step 57 if a policy, context or rollback expectation fails. Do not weaken assertions or introduce a test-only access bypass.

If interrupted, use the printed project name. After normal cleanup use the same block to confirm that no resources remain. The three listings should be empty.

```bash
(
    set -eu
    read -r -p 'Printed Step 58 project name? ' project
    [[ "$project" =~ ^crownfalcon-step58-[0-9]+-[0-9]+$ ]] || exit 1
    docker compose -p "${project:?}" -f docker-compose.testing.yaml down --volumes --remove-orphans
    filter="label=com.docker.compose.project=$project"
    docker container ls -aq --filter "$filter"
    docker network ls -q --filter "$filter"
    docker volume ls -q --filter "$filter"
)
git status --short --untracked-files=all
```

Submit the complete three-file test diff including both new files, the map diff, lint, Pint, whitespace and map results, all three test summaries and cleanup evidence. Steps 57–58 remain open until review accepts the diff and verification. Do not advance the progress pointer or start Step 59 during this step.
