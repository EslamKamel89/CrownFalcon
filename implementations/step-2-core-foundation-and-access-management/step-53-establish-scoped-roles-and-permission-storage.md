# Step 53 — Establish scoped roles and permission storage

Start from accepted Step 52. Run commands from the repository root. This guide targets the installed Spatie Laravel Permission 8.3.0. Confirm it with `composer show spatie/laravel-permission`.

Keep the historical central migration and its data intact. The existing Core tenant migration path already participates in provisioning, pending checks, and maintenance. Keep Spatie teams disabled. Core owns the `core.*` permission namespace. Future packages use a unique vendor and package prefix, such as `islamdev.inventory.items.view`, and declare which scope receives each permission. Catalogue initialization is explicit. Steps 55–56 own permission cache isolation and Step 57 owns operator bootstrap and panel admission. Resolve users, roles, and permissions again inside their owning context before using them.

## Tenant permission tables

Generate the migration stub, then rename it to the exact migration identity below before replacing its contents. Run the generation command once.

```bash
php artisan make:migration create_tenant_permission_tables \
    --path=plugins/islamdev/core/database/migrations/tenant --no-interaction
mv plugins/islamdev/core/database/migrations/tenant/*_create_tenant_permission_tables.php \
    plugins/islamdev/core/database/migrations/tenant/2026_12_10_000001_create_tenant_permission_tables.php
```

The migration uses the connection selected by the tenant migrator. The assignment pivots retain Spatie's polymorphic keys and the shared user's historical discriminator. Rollback drops the five tenant authorization tables and their data.

**Create `plugins/islamdev/core/database/migrations/tenant/2026_12_10_000001_create_tenant_permission_tables.php` with the complete contents below.**

```php
<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        $tables = config('permission.table_names');
        $columns = config('permission.column_names');
        $roleKey = $columns['role_pivot_key'] ?? 'role_id';
        $permissionKey = $columns['permission_pivot_key'] ?? 'permission_id';
        $modelKey = $columns['model_morph_key'];

        foreach ([$tables['permissions'], $tables['roles']] as $tableName) {
            Schema::create($tableName, function (Blueprint $table): void {
                $table->id();
                $table->string('name');
                $table->string('guard_name');
                $table->timestamps();
                $table->unique(['name', 'guard_name']);
            });
        }

        Schema::create($tables['model_has_permissions'], function (Blueprint $table) use ($tables, $permissionKey, $modelKey): void {
            $table->foreignId($permissionKey)->constrained($tables['permissions'])->cascadeOnDelete();
            $table->string('model_type');
            $table->unsignedBigInteger($modelKey);
            $table->index([$modelKey, 'model_type'], 'model_has_permissions_model_id_model_type_index');
            $table->primary([$permissionKey, $modelKey, 'model_type'], 'model_has_permissions_permission_model_type_primary');
        });

        Schema::create($tables['model_has_roles'], function (Blueprint $table) use ($tables, $roleKey, $modelKey): void {
            $table->foreignId($roleKey)->constrained($tables['roles'])->cascadeOnDelete();
            $table->string('model_type');
            $table->unsignedBigInteger($modelKey);
            $table->index([$modelKey, 'model_type'], 'model_has_roles_model_id_model_type_index');
            $table->primary([$roleKey, $modelKey, 'model_type'], 'model_has_roles_role_model_type_primary');
        });

        Schema::create($tables['role_has_permissions'], function (Blueprint $table) use ($tables, $permissionKey, $roleKey): void {
            $table->foreignId($permissionKey)->constrained($tables['permissions'])->cascadeOnDelete();
            $table->foreignId($roleKey)->constrained($tables['roles'])->cascadeOnDelete();
            $table->primary([$permissionKey, $roleKey], 'role_has_permissions_permission_id_role_id_primary');
        });
    }

    public function down(): void
    {
        $tables = config('permission.table_names');

        foreach (['role_has_permissions', 'model_has_roles', 'model_has_permissions', 'roles', 'permissions'] as $key) {
            Schema::dropIfExists($tables[$key]);
        }
    }
};
```

## User permission guard and Core catalogue

Spatie reads the guard from the user instance. The permission guard follows the model's database connection, including user instances resolved in tenant commands where the HTTP default guard can still be `web`. [Spatie Permission v8 multiple guards](https://spatie.be/docs/laravel-permission/v8/basic-usage/multiple-guards)

The catalogue API requires an explicit target. Pass `null` in central context or the active tenant key in tenant context. The caller establishes and restores that context. A mismatched target raises an exception before any writes. Setup inserts missing permissions, preserves existing records, and creates no role grants.

**Replace `plugins/islamdev/core/src/Security/Models/User.php` with the complete contents below.**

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
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use IslamDev\Core\Localization\Services\LocaleResolver;
use IslamDev\Core\Tenancy\Http\Middleware\HandleTenantRequests;
use Spatie\Permission\Traits\HasRoles;

#[Fillable(['name', 'email', 'password'])]
#[Hidden(['password', 'remember_token'])]
#[UseFactory(UserFactory::class)]
class User extends Authenticatable implements FilamentUser
{
    /** @use HasFactory<UserFactory> */
    use HasFactory, HasRoles, Notifiable;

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

Generate the class stub and move it into Core.

```bash
php artisan make:class Security/Permissions/CorePermissionCatalogue --no-interaction
mkdir -p plugins/islamdev/core/src/Security/Permissions
mv app/Security/Permissions/CorePermissionCatalogue.php plugins/islamdev/core/src/Security/Permissions/CorePermissionCatalogue.php
rmdir app/Security/Permissions
if [ -z "$(ls -A app/Security)" ]; then rmdir app/Security; fi
```

**Create `plugins/islamdev/core/src/Security/Permissions/CorePermissionCatalogue.php` with the complete contents below.**

```php
<?php

namespace IslamDev\Core\Security\Permissions;

use Illuminate\Support\Facades\DB;
use LogicException;
use Spatie\Permission\Models\Permission;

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
            Permission::query()->firstOrCreate(['name' => $name, 'guard_name' => $guard]);
        }
    }
}
```

## Keep existing regression coverage current

Update the exact migration history and table lists. The authentication upgrade case rolls back two migrations to recreate the pre-language schema. Step 54 adds permanent permission-specific coverage.

**Replace `plugins/islamdev/core/tests/Feature/Tenancy/TenantAuthenticationMigrationTest.php` with the complete contents below.**

```php
<?php

use Illuminate\Console\Command;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Validation\ValidationException;
use IslamDev\Core\Security\Models\User;
use IslamDev\Core\Tenancy\Models\Tenant;
use IslamDev\Core\Tenancy\Services\TenantProvisioner;
use IslamDev\Core\Tests\Helpers\ProvisioningProbe;
use IslamDev\Core\Tests\Helpers\TenantFixtures;

function step48Provision(TenantFixtures $fixtures, string $server): Tenant
{
    $result = app(TenantProvisioner::class)->provision(ProvisioningProbe::label(), $server);
    $tenant = Tenant::query()->findOrFail($result->tenantId);
    $fixtures->remember($tenant);

    expect($result->created)->toBeTrue();
    expect($tenant->serverId())->toBe($server);

    return $tenant;
}

function step48Within(Tenant $tenant, Closure $callback): mixed
{
    tenancy()->initialize($tenant);

    try {
        return $callback();
    } finally {
        tenancy()->end();
    }
}

it('provisions independent user schemas and stores matching identities with distinct preferences', function (): void {
    $primary = step48Provision($this->tenantFixtures, 'primary');
    $secondary = step48Provision($this->tenantFixtures, 'secondary');
    $originalLocales = config('app.supported_locales');
    $central = DB::connection('central');
    $central->beginTransaction();

    try {
        config(['app.supported_locales' => [
            ...$originalLocales,
            'pt_BR' => ['label' => 'Portuguese (Brazil)', 'native' => 'Português (Brasil)', 'rtl' => false],
        ]]);
        $centralUser = User::factory()->create(['name' => 'Central account']);
        $id = $centralUser->getKey();
        $email = $centralUser->email;

        expect($centralUser->fresh()->language)->toBeNull();
        $centralUser->language = 'en';
        $centralUser->save();

        foreach ([
            [$primary, 'Primary account', 'ar', 'postgres'],
            [$secondary, 'Secondary account', 'pt_BR', 'postgres-secondary'],
        ] as [$tenant, $name, $language, $host]) {
            step48Within($tenant, function () use ($tenant, $name, $language, $host, $id, $email): void {
                expect(DB::connection('tenant')->getConfig('host'))->toBe($host);
                expect(DB::selectOne('SELECT current_database() AS name')->name)->toBe($tenant->tenancy_db_name);
                expect(Schema::getTableListing('public', false))->toBe(['migrations', 'model_has_permissions', 'model_has_roles', 'permissions', 'role_has_permissions', 'roles', 'users']);
                expect(DB::table('migrations')->orderBy('id')->pluck('migration')->all())->toBe([
                    '2026_12_01_000001_create_tenant_users_table',
                    '2026_12_01_000002_add_language_to_tenant_users_table',
                    '2026_12_10_000001_create_tenant_permission_tables',
                ]);

                $user = User::factory()->create(['id' => $id, 'email' => $email, 'name' => $name]);
                expect($user::class)->toBe(User::class);
                expect($user->getConnectionName())->toBe('tenant');
                expect($user->fresh()->language)->toBeNull();

                $user->language = $language;
                $user->save();
            });
        }

        foreach ([[$primary, 'Primary account', 'ar'], [$secondary, 'Secondary account', 'pt_BR']] as [$tenant, $name, $language]) {
            step48Within($tenant, function () use ($id, $email, $name, $language): void {
                $user = User::query()->findOrFail($id);
                expect($user->only(['email', 'name', 'language']))->toBe([
                    'email' => $email,
                    'name' => $name,
                    'language' => $language,
                ]);
            });
        }

        step48Within($secondary, function () use ($id): void {
            $user = User::query()->findOrFail($id);

            expect(fn () => $user->language = 'not_enabled')->toThrow(ValidationException::class);
            expect($user->refresh()->language)->toBe('pt_BR');

            $user->language = null;
            $user->save();

            expect($user->fresh()->language)->toBeNull();
        });

        expect(DB::getDefaultConnection())->toBe('central');
        expect(User::query()->findOrFail($id)->only(['email', 'name', 'language']))->toBe([
            'email' => $email,
            'name' => 'Central account',
            'language' => 'en',
        ]);
        step48Within($primary, function () use ($id): void {
            expect(User::query()->findOrFail($id)->language)->toBe('ar');
        });
    } finally {
        try {
            $central->rollBack();
        } finally {
            config(['app.supported_locales' => $originalLocales]);
        }
    }
});

it('upgrades an existing assigned tenant repeatedly while preserving its data and pre-preference user', function (string $server): void {
    $tenant = step48Provision($this->tenantFixtures, $server);
    $options = [
        '--tenants' => [(string) $tenant->getTenantKey()],
        '--force' => true,
        '--no-interaction' => true,
    ];

    step48Within($tenant, function (): void {
        expect(User::query()->count())->toBe(0);
        Schema::create('step48_existing_data', function (Blueprint $table): void {
            $table->string('marker');
        });
        DB::table('step48_existing_data')->insert(['marker' => 'preserve-me']);
    });

    expect(Artisan::call('tenants:rollback', $options))->toBe(Command::SUCCESS);
    step48Within($tenant, function (): void {
        expect(Schema::getTableListing('public', false))->toBe(['migrations', 'step48_existing_data']);
        expect(DB::table('migrations')->count())->toBe(0);
    });

    expect(Artisan::call('tenants:migrate', $options))->toBe(Command::SUCCESS);
    step48Within($tenant, function (): void {
        expect(Schema::hasColumn('users', 'language'))->toBeTrue();
        expect(DB::table('step48_existing_data')->value('marker'))->toBe('preserve-me');
    });

    expect(Artisan::call('tenants:rollback', [...$options, '--step' => 2]))->toBe(Command::SUCCESS);
    $historical = step48Within($tenant, function (): array {
        expect(Schema::hasColumn('users', 'language'))->toBeFalse();

        $user = User::factory()->create();

        return $user->fresh()->getAttributes();
    });

    expect(Artisan::call('tenants:migrate', $options))->toBe(Command::SUCCESS);
    $history = step48Within($tenant, function () use ($historical): array {
        expect(Schema::getTableListing('public', false))->toBe(['migrations', 'model_has_permissions', 'model_has_roles', 'permissions', 'role_has_permissions', 'roles', 'step48_existing_data', 'users']);
        expect(DB::table('step48_existing_data')->value('marker'))->toBe('preserve-me');
        $user = User::query()->findOrFail($historical['id']);
        expect($user->getAttributes())->toBe([...$historical, 'language' => null]);

        $history = DB::table('migrations')->orderBy('id')->get()->map(fn (object $row): array => (array) $row)->all();
        expect(array_column($history, 'migration'))->toBe([
            '2026_12_01_000001_create_tenant_users_table',
            '2026_12_01_000002_add_language_to_tenant_users_table',
            '2026_12_10_000001_create_tenant_permission_tables',
        ]);

        return $history;
    });

    expect(Artisan::call('tenants:migrate', $options))->toBe(Command::SUCCESS);
    step48Within($tenant, function () use ($historical, $history): void {
        expect(DB::table('migrations')->orderBy('id')->get()->map(fn (object $row): array => (array) $row)->all())->toBe($history);
        expect(DB::table('step48_existing_data')->value('marker'))->toBe('preserve-me');
        expect(User::query()->findOrFail($historical['id'])->getAttributes())->toBe([...$historical, 'language' => null]);
    });
    expect(tenancy()->initialized)->toBeFalse();
    expect(DB::getDefaultConnection())->toBe('central');
})->with(['primary', 'secondary']);
```

**Replace `plugins/islamdev/core/tests/Feature/Tenancy/TenantMigrationScopeTest.php` with the complete contents below.**

```php
<?php

namespace IslamDev\Core\Tests\Feature\Tenancy;

use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Schema;
use IslamDev\Core\CoreServiceProvider;
use IslamDev\Core\Tenancy\Models\Tenant;
use IslamDev\Core\Tests\Helpers\ProvisioningProbe;
use IslamDev\Core\Tests\Helpers\TenantMigrationScopeProbe;
use LogicException;
use RuntimeException;
use Stancl\Tenancy\Events\DatabaseMigrated;

it('resolves mandatory Core for an unsaved tenant without optional module state', function () {
    $probe = new TenantMigrationScopeProbe;

    try {
        $tenant = new Tenant;
        expect($tenant->exists)->toBeFalse();
        expect($probe->resolver->resolve($tenant))->toBe([realpath(CoreServiceProvider::tenantMigrationPath())]);
        expect(app('migrator')->paths())->not->toContain(CoreServiceProvider::tenantMigrationPath());
    } finally {
        $probe->cleanup();
    }
});

it('executes distinguishable central and eligible tenant migrations only on their intended databases', function () {
    $probe = new TenantMigrationScopeProbe;

    try {
        $probe->migration('central', 'central');
        $probe->migration('core', 'core');
        $probe->migration('eligible', 'extra');
        $probe->migration('ineligible', 'excluded');
        $central = $probe->centralConnection();

        expect(Artisan::call('migrate', [
            '--database' => $central,
            '--path' => [$probe->path('central')],
            '--realpath' => true,
            '--force' => true,
            '--no-interaction' => true,
        ]))->toBe(0);
        expect(Schema::connection($central)->hasTable($probe->table('central')))->toBeTrue();
        expect(Schema::connection($central)->hasTable($probe->table('core')))->toBeFalse();
        expect(Schema::connection($central)->hasTable($probe->table('extra')))->toBeFalse();
        $centralBefore = $probe->snapshotConnection($central);

        $tenant = $probe->create(true);

        expect($probe->hasTable($tenant, 'core'))->toBeTrue();
        expect($probe->hasTable($tenant, 'extra'))->toBeTrue();
        expect($probe->hasTable($tenant, 'excluded'))->toBeFalse();
        expect($probe->hasTable($tenant, 'central'))->toBeFalse();
        expect(array_column($probe->history($tenant), 'migration'))->toBe([
            '2026_12_01_000001_create_tenant_users_table',
            '2026_12_01_000002_add_language_to_tenant_users_table',
            '2026_12_10_000001_create_tenant_permission_tables',
            $probe->identity('core'), $probe->identity('extra'),
        ]);
        expect($probe->snapshotConnection($central))->toBe($centralBefore);
        expect(Schema::connection('central')->hasTable($probe->table('core')))->toBeFalse();
        expect(Schema::connection('central')->hasTable($probe->table('extra')))->toBeFalse();

        $before = $probe->snapshot($tenant);
        $sharedCentralBefore = $probe->snapshotConnection('central');
        expect($probe->command('tenants:migrate', $tenant))->toBe(0);
        expect($probe->snapshot($tenant))->toBe($before);
        expect($probe->snapshotConnection('central'))->toBe($sharedCentralBefore);
    } finally {
        $probe->cleanup();
    }
});

it('preserves real historical migration rows and data when a legacy tenant file moves into Core', function () {
    $probe = new TenantMigrationScopeProbe;

    try {
        $legacy = $probe->migration('legacy', 'history');
        $tenant = $probe->create();
        expect($probe->within($tenant, fn (): int => Artisan::call('migrate', [
            '--database' => 'tenant',
            '--path' => [$probe->path('legacy')],
            '--realpath' => true,
            '--force' => true,
            '--no-interaction' => true,
        ])))->toBe(0);
        $before = $probe->snapshot($tenant);
        $history = $probe->history($tenant);
        expect(array_column($history, 'migration'))->toContain($probe->identity('history'));
        expect($before['rows'][$probe->table('history')])->toBe([['marker' => 'preserve-me']]);
        $probe->moveIntoCore($legacy);

        expect($probe->command('tenants:migrate', $tenant))->toBe(0);
        expect($probe->command('tenants:migrate', $tenant))->toBe(0);

        expect($probe->history($tenant))->toBe($history);
        expect($probe->snapshot($tenant))->toBe($before);
        expect(ProvisioningProbe::attempt($probe->label($tenant)))->toBe(0);
        ProvisioningProbe::assertCentralAndUnlocked($probe->label($tenant));
    } finally {
        $probe->cleanup();
    }
});

it('detects pending migrations in a second eligible directory and reports healthy only after execution', function () {
    $probe = new TenantMigrationScopeProbe;

    try {
        $probe->migration('core', 'core');
        $tenant = $probe->create(true);
        $probe->migration('eligible', 'pending');
        $probe->migration('ineligible', 'excluded');
        $before = $probe->snapshot($tenant);

        expect(ProvisioningProbe::attempt($probe->label($tenant)))->toBe(1);

        expect(Artisan::output())->toContain('existing tenant health check');
        expect($probe->snapshot($tenant))->toBe($before);
        ProvisioningProbe::assertCentralAndUnlocked($probe->label($tenant));
        expect($probe->command('tenants:migrate', $tenant))->toBe(0);
        expect($probe->hasTable($tenant, 'pending'))->toBeTrue();
        expect($probe->hasTable($tenant, 'excluded'))->toBeFalse();
        expect(ProvisioningProbe::attempt($probe->label($tenant)))->toBe(0);
        ProvisioningProbe::assertCentralAndUnlocked($probe->label($tenant));
    } finally {
        $probe->cleanup();
    }
});

it('normalizes repeated directory aliases without duplicate execution or false identity collisions', function () {
    $probe = new TenantMigrationScopeProbe;

    try {
        $probe->migration('eligible', 'extra');
        $tenant = $probe->create(true);
        $probe->resolver->additionalByTenant[(string) $tenant->id] = [
            $probe->path('eligible'), $probe->path('eligible').'/.',
            CoreServiceProvider::tenantMigrationPath().'/.',
        ];
        $before = $probe->snapshot($tenant);

        expect($probe->resolver->resolve($tenant))->toBe([
            realpath(CoreServiceProvider::tenantMigrationPath()), realpath($probe->path('eligible')),
        ]);
        expect($probe->command('tenants:migrate', $tenant))->toBe(0);

        expect($probe->snapshot($tenant))->toBe($before);
    } finally {
        $probe->cleanup();
    }
});

it('rejects ambiguous identities before migration, rollback or fresh can change a tenant', function (string $command) {
    $probe = new TenantMigrationScopeProbe;

    try {
        $probe->migration('core', 'core');
        $tenant = $probe->create();
        $duplicate = $probe->migration('duplicate', 'core');
        $probe->resolver->additionalByTenant[(string) $tenant->id] = [$probe->path('duplicate')];
        $before = $probe->snapshot($tenant);
        $centralBefore = $probe->snapshotConnection('central');

        expect(fn (): int => $probe->command($command, $tenant))
            ->toThrow(LogicException::class, 'Duplicate eligible tenant migration identity');

        expect($probe->snapshot($tenant))->toBe($before);
        expect($probe->snapshotConnection('central'))->toBe($centralBefore);
        expect(tenancy()->initialized)->toBeFalse();
        expect(DB::getDefaultConnection())->toBe('central');
        $probe->remove($duplicate);
        expect($probe->command('tenants:migrate', $tenant))->toBe(0);
        expect($probe->snapshot($tenant))->toBe($before);
    } finally {
        $probe->cleanup();
    }
})->with(['migrate' => 'tenants:migrate', 'rollback' => 'tenants:rollback', 'fresh before wipe' => 'tenants:migrate-fresh']);

it('rejects central, missing and relative directories supplied as tenant contributions', function (string $kind) {
    $probe = new TenantMigrationScopeProbe;

    try {
        $tenant = new Tenant;
        $tenant->id = 'core18-unsaved';
        $directory = match ($kind) {
            'central' => CoreServiceProvider::centralMigrationPath(),
            'root' => database_path('migrations'),
            'missing' => $probe->path('eligible').'/missing',
            'relative' => 'database/migrations/tenant',
        };
        $probe->resolver->additionalByTenant[(string) $tenant->id] = [$directory];

        expect(fn (): array => $probe->resolver->resolve($tenant))->toThrow(LogicException::class);
    } finally {
        $probe->cleanup();
    }
})->with(['Core central directory' => 'central', 'root central directory' => 'root', 'missing directory' => 'missing', 'relative directory' => 'relative']);

it('rejects a baseline that is not a list containing mandatory Core', function (string $kind) {
    $probe = new TenantMigrationScopeProbe;
    $original = config('tenancy.migration_parameters.--path');

    try {
        config(['tenancy.migration_parameters.--path' => match ($kind) {
            'empty' => [],
            'null' => null,
            'associative' => ['core' => CoreServiceProvider::tenantMigrationPath()],
            'without-core' => [$probe->path('eligible')],
        }]);

        expect(fn (): array => $probe->resolver->resolve(new Tenant))->toThrow(LogicException::class);
    } finally {
        config(['tenancy.migration_parameters.--path' => $original]);
        $probe->cleanup();
    }
})->with(['empty list' => 'empty', 'missing value' => 'null', 'associative array' => 'associative', 'Core omitted' => 'without-core']);

it('resolves each tenant independently in one command and in subsequent calls on the reused application', function () {
    $probe = new TenantMigrationScopeProbe;

    try {
        $tenantA = $probe->create(true);
        $tenantB = $probe->create();
        $probe->migration('core', 'core');
        $probe->migration('eligible', 'extra');
        $probe->migration('ineligible', 'excluded');
        $completed = [];
        Event::listen(DatabaseMigrated::class, function (DatabaseMigrated $event) use (&$completed): void {
            $completed[] = (string) $event->tenant->getTenantKey();
        });

        expect(Artisan::call('tenants:migrate', [
            '--tenants' => [$tenantA->id, $tenantB->id], '--force' => true, '--no-interaction' => true,
        ]))->toBe(0);

        expect($probe->hasTable($tenantA, 'core'))->toBeTrue();
        expect($probe->hasTable($tenantB, 'core'))->toBeTrue();
        expect($probe->hasTable($tenantA, 'extra'))->toBeTrue();
        expect($probe->hasTable($tenantB, 'extra'))->toBeFalse();
        expect($probe->hasTable($tenantA, 'excluded'))->toBeFalse();
        expect($probe->hasTable($tenantB, 'excluded'))->toBeFalse();
        $beforeA = $probe->snapshot($tenantA);
        $beforeB = $probe->snapshot($tenantB);
        expect(Artisan::call('tenants:migrate', [
            '--tenants' => [$tenantB->id, $tenantA->id], '--force' => true, '--no-interaction' => true,
        ]))->toBe(0);
        expect($probe->snapshot($tenantA))->toBe($beforeA);
        expect($probe->snapshot($tenantB))->toBe($beforeB);
        expect($completed)->toBe([$tenantA->id, $tenantB->id, $tenantB->id, $tenantA->id]);
        expect(tenancy()->initialized)->toBeFalse();
        expect(DB::getDefaultConnection())->toBe('central');
    } finally {
        $probe->cleanup();
    }
});

it('restores the caller context after a failing migration and permits a later healthy operation', function (bool $tenantCaller) {
    $probe = new TenantMigrationScopeProbe;

    try {
        $probe->migration('core', 'core');
        $tenantA = $probe->create(true);
        $tenantB = $probe->create();
        $beforeA = $probe->snapshot($tenantA);
        $beforeB = $probe->snapshot($tenantB);
        $failure = $probe->migration('eligible', 'failure', true);
        if ($tenantCaller) {
            tenancy()->initialize($tenantB);
        }

        expect(fn (): int => $probe->command('tenants:migrate', $tenantA))
            ->toThrow(RuntimeException::class, 'Controlled Step 18 migration failure.');

        expect(tenancy()->initialized)->toBe($tenantCaller);
        expect(tenancy()->tenant?->getTenantKey())->toBe($tenantCaller ? $tenantB->id : null);
        expect(DB::getDefaultConnection())->toBe($tenantCaller ? 'tenant' : 'central');
        expect(DB::selectOne('SELECT current_database() AS name')->name)
            ->toBe($tenantCaller ? $tenantB->tenancy_db_name : 'crownfalcon_test');
        expect($probe->snapshot($tenantA))->toBe($beforeA);
        expect($probe->snapshot($tenantB))->toBe($beforeB);
        tenancy()->end();
        $probe->remove($failure);
        $probe->migration('eligible', 'recovery');
        expect($probe->command('tenants:migrate', $tenantA))->toBe(0);
        expect($probe->hasTable($tenantA, 'recovery'))->toBeTrue();
        expect($probe->snapshot($tenantB))->toBe($beforeB);
        expect(tenancy()->initialized)->toBeFalse();
        expect(DB::getDefaultConnection())->toBe('central');
    } finally {
        $probe->cleanup();
    }
})->with(['central caller' => false, 'tenant B caller' => true]);

it('rejects command overrides without changing the selected tenant or central database', function (array $override) {
    $probe = new TenantMigrationScopeProbe;

    try {
        $probe->migration('core', 'core');
        $tenant = $probe->create();
        $before = $probe->snapshot($tenant);
        $centralBefore = $probe->snapshotConnection('central');

        expect(fn (): int => $probe->command('tenants:migrate', $tenant, $override))->toThrow(LogicException::class);

        expect($probe->snapshot($tenant))->toBe($before);
        expect($probe->snapshotConnection('central'))->toBe($centralBefore);
        expect($probe->command('tenants:migrate', $tenant))->toBe(0);
        expect(tenancy()->initialized)->toBeFalse();
        expect(DB::getDefaultConnection())->toBe('central');
    } finally {
        $probe->cleanup();
    }
})->with([
    'central connection' => [['--database' => 'central']],
    'path override' => [['--path' => ['/work/not-eligible'], '--realpath' => true]],
    'schema override' => [['--schema-path' => '/work/not-eligible.sql']],
]);

it('rolls back both eligible directories on the selected tenant and can migrate them again', function () {
    $probe = new TenantMigrationScopeProbe;

    try {
        $probe->migration('core', 'core');
        $probe->migration('eligible', 'extra');
        $tenantA = $probe->create(true);
        $tenantB = $probe->create();
        $beforeB = $probe->snapshot($tenantB);

        expect($probe->command('tenants:rollback', $tenantA))->toBe(0);

        expect($probe->hasTable($tenantA, 'core'))->toBeFalse();
        expect($probe->hasTable($tenantA, 'extra'))->toBeFalse();
        expect($probe->history($tenantA))->toBe([]);
        expect($probe->snapshot($tenantB))->toBe($beforeB);
        expect($probe->command('tenants:migrate', $tenantA))->toBe(0);
        expect($probe->hasTable($tenantA, 'core'))->toBeTrue();
        expect($probe->hasTable($tenantA, 'extra'))->toBeTrue();
        expect($probe->snapshot($tenantB))->toBe($beforeB);
        expect(DB::getDefaultConnection())->toBe('central');
    } finally {
        $probe->cleanup();
    }
});

it('fresh migrates every eligible directory only on the explicitly selected disposable tenant', function () {
    $probe = new TenantMigrationScopeProbe;

    try {
        $probe->migration('core', 'core');
        $probe->migration('eligible', 'extra');
        $probe->migration('ineligible', 'excluded');
        $tenantA = $probe->create(true);
        $tenantB = $probe->create();
        $probe->within($tenantA, fn (): int => DB::connection('tenant')->table($probe->table('core'))->update(['marker' => 'replace-on-fresh']));
        $beforeB = $probe->snapshot($tenantB);
        $centralBefore = $probe->snapshotConnection('central');

        expect($probe->command('tenants:migrate-fresh', $tenantA))->toBe(0);

        $after = $probe->snapshot($tenantA);
        expect($after['rows'][$probe->table('core')])->toBe([['marker' => 'preserve-me']]);
        expect($after['rows'][$probe->table('extra')])->toBe([['marker' => 'preserve-me']]);
        expect($probe->hasTable($tenantA, 'excluded'))->toBeFalse();
        expect($probe->snapshot($tenantB))->toBe($beforeB);
        expect($probe->snapshotConnection('central'))->toBe($centralBefore);
        expect(tenancy()->initialized)->toBeFalse();
        expect(DB::getDefaultConnection())->toBe('central');
    } finally {
        $probe->cleanup();
    }
});
```

**Replace `plugins/islamdev/core/tests/Feature/Tenancy/Provisioning/ProvisioningMigrationPathsTest.php` with the complete contents below.**

```php
<?php

use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;
use IslamDev\Core\Tenancy\Models\Tenant;
use IslamDev\Core\Tenancy\Services\TenantProvisioner;
use IslamDev\Core\Tenancy\Services\TenantProvisioningFailed;
use IslamDev\Core\Tests\Helpers\ProvisioningProbe as Probe;
use IslamDev\Core\Tests\Helpers\TenantMigrationScopeProbe;
use Ramsey\Uuid\Uuid;

dataset('core step26 provisioning entry points', [
    'direct service' => [
        static function (string $label): void {
            expect(app(TenantProvisioner::class)->provision($label)->created)->toBeTrue();
        },
        static function (string $label): void {
            expect(fn () => app(TenantProvisioner::class)->provision($label))
                ->toThrow(TenantProvisioningFailed::class, 'existing tenant health check');
        },
    ],
    'local command' => [
        static function (string $label): void {
            expect(Probe::attempt($label))->toBe(0);
        },
        static function (string $label): void {
            expect(Probe::attempt($label))->toBe(1);
            expect(Artisan::output())->toContain('existing tenant health check');
        },
    ],
]);

it('executes the full eligible path set before registration through each entry point', function (Closure $create, Closure $rejectPending) {
    $probe = new TenantMigrationScopeProbe;

    try {
        $probe->migration('core', 'core');
        $probe->migration('eligible', 'extra');
        $probe->migration('ineligible', 'excluded');
        $probe->migration('central', 'central');
        $candidate = Probe::reserve($this->tenantFixtures);
        $label = Probe::label();
        $probe->resolver->additionalByTenant[(string) $candidate->id] = [$probe->path('eligible')];
        expect($candidate->exists)->toBeFalse();
        Str::createUuidsUsing(fn () => Uuid::fromString($candidate->id));

        try {
            $create($label);
        } finally {
            Str::createUuidsNormally();
        }

        $tenant = Tenant::query()->findOrFail($candidate->id);
        $this->assertDatabaseHas('domains', ['domain' => $label, 'tenant_id' => $tenant->id], 'central');
        expect($probe->hasTable($tenant, 'core'))->toBeTrue();
        expect($probe->hasTable($tenant, 'extra'))->toBeTrue();
        expect($probe->hasTable($tenant, 'excluded'))->toBeFalse();
        expect($probe->hasTable($tenant, 'central'))->toBeFalse();
        expect(array_column($probe->history($tenant), 'migration'))->toBe([
            '2026_12_01_000001_create_tenant_users_table',
            '2026_12_01_000002_add_language_to_tenant_users_table',
            '2026_12_10_000001_create_tenant_permission_tables',
            $probe->identity('core'),
            $probe->identity('extra'),
        ]);
        $snapshot = $probe->snapshot($tenant);
        expect($snapshot['rows'][$probe->table('core')])->toBe([['marker' => 'preserve-me']]);
        expect($snapshot['rows'][$probe->table('extra')])->toBe([['marker' => 'preserve-me']]);
        foreach (['core', 'extra', 'excluded', 'central'] as $name) {
            expect(Schema::connection('central')->hasTable($probe->table($name)))->toBeFalse();
        }
        Probe::assertCentralAndUnlocked($label);
    } finally {
        Str::createUuidsNormally();
        try {
            $this->tenantFixtures->cleanup();
        } finally {
            $probe->cleanup();
        }
    }
})->with('core step26 provisioning entry points');

it('refuses a pending migration in an additional eligible directory without repairing the tenant', function (Closure $create, Closure $rejectPending) {
    $probe = new TenantMigrationScopeProbe;

    try {
        $probe->migration('core', 'core');
        $probe->migration('eligible', 'extra');
        $candidate = Probe::reserve($this->tenantFixtures);
        $label = Probe::label();
        $probe->resolver->additionalByTenant[(string) $candidate->id] = [$probe->path('eligible')];
        Str::createUuidsUsing(fn () => Uuid::fromString($candidate->id));
        try {
            $create($label);
        } finally {
            Str::createUuidsNormally();
        }
        $tenant = Tenant::query()->findOrFail($candidate->id);
        $probe->migration('eligible', 'pending');
        $before = $probe->snapshot($tenant);
        $resources = Probe::snapshot();

        $rejectPending($label);

        expect($probe->snapshot($tenant))->toBe($before);
        expect(Probe::snapshot())->toBe($resources);
        expect($probe->hasTable($tenant, 'pending'))->toBeFalse();
        expect(array_column($probe->history($tenant), 'migration'))->not->toContain($probe->identity('pending'));
        Probe::assertCentralAndUnlocked($label);
    } finally {
        Str::createUuidsNormally();
        try {
            $this->tenantFixtures->cleanup();
        } finally {
            $probe->cleanup();
        }
    }
})->with('core step26 provisioning entry points');
```

**Replace `plugins/islamdev/core/tests/Feature/Tenancy/Provisioning/CreateLocalTenantTest.php` with the complete contents below.**

```php
<?php

use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use IslamDev\Core\Tests\Helpers\ProvisioningProbe as Probe;
use Stancl\Tenancy\Database\Models\Domain;

it('creates a registered restricted tenant and applies only tenant migrations', function () {
    $path = Probe::migration();
    $label = Probe::label();
    try {
        $tenant = $this->tenantFixtures->create($label);
        $pdo = Probe::connect($tenant);
        expect(Domain::query()->where('domain', $label)->value('tenant_id'))->toBe($tenant->id);
        expect($tenant->id)->toBeUuid();
        expect($pdo->query('SELECT current_database()')->fetchColumn())->toBe($tenant->tenancy_db_name);
        expect($pdo->query('SELECT current_user')->fetchColumn())->toBe($tenant->tenancy_db_username);
        expect((float) $pdo->query("SELECT '[1,2,3]'::vector <-> '[1,2,4]'::vector")->fetchColumn())->toBe(1.0);
        expect($pdo->query('SELECT value FROM step8_probe WHERE id = 1')->fetchColumn())->toBe('preserve-me');
        $query = $pdo->prepare('SELECT count(*) FROM migrations WHERE migration = ?');
        $query->execute([pathinfo($path, PATHINFO_FILENAME)]);
        expect((int) $query->fetchColumn())->toBe(1);
        $query = $pdo->prepare('SELECT to_regclass(?)');
        foreach (['users', 'roles', 'permissions', 'model_has_roles', 'model_has_permissions', 'role_has_permissions'] as $table) {
            $query->execute(['public.'.$table]);
            expect($query->fetchColumn())->toBe($table);
        }
        foreach ([
            'password_reset_tokens', 'sessions', 'cache', 'cache_locks', 'jobs', 'failed_jobs', 'job_batches',
            'tenants', 'domains',
        ] as $table) {
            $query->execute(['public.'.$table]);
            expect($query->fetchColumn())->toBeNull();
        }
        expect(DB::connection('central')->selectOne("SELECT to_regclass('public.step8_probe') AS name")->name)->toBeNull();
        $flags = $pdo->query('SELECT CASE WHEN rolcanlogin AND NOT (rolsuper OR rolcreatedb OR rolcreaterole OR rolreplication OR rolbypassrls) THEN 1 ELSE 0 END FROM pg_roles WHERE rolname = current_user')->fetchColumn();
        expect((int) $flags)->toBe(1);
        $row = DB::connection('central')->table('tenants')->where('id', $tenant->id)->first();
        expect($row->tenancy_db_password)->toBe($tenant->tenancy_db_password);
        $visible = $tenant->fresh()->toArray();
        foreach (['tenancy_db_name', 'tenancy_db_username', 'tenancy_db_password', 'data'] as $hidden) {
            expect(array_key_exists($hidden, $visible))->toBeFalse();
        }
        expect($tenant->toJson())->not->toContain($tenant->tenancy_db_password);
        $before = Probe::snapshot();
        expect(Probe::attempt($label))->toBe(0);
        expect(Probe::snapshot())->toBe($before);
        expect($pdo->query('SELECT value FROM step8_probe WHERE id = 1')->fetchColumn())->toBe('preserve-me');
        Probe::assertCentralAndUnlocked($label);
    } finally {
        unlink($path);
    }
});

it('accepts valid label boundaries', function (string $label) {
    $tenant = $this->tenantFixtures->create($label);
    expect(Domain::query()->where('domain', $label)->value('tenant_id'))->toBe($tenant->id);
    Probe::assertCentralAndUnlocked($label);
})->with(['one letter' => 'a', 'one digit' => '7', 'internal hyphen' => 'a-7', 'maximum length' => str_repeat('a', 63)]);

it('rejects invalid or reserved labels without allocating resources', function (string $label) {
    $before = Probe::snapshot();
    expect(Probe::attempt($label))->toBe(1);
    expect(Artisan::output())->toContain('non-reserved subdomain label');
    expect(Probe::snapshot())->toBe($before);
})->with(['', 'Acme', '-acme', 'acme-', 'a.b', 'a_b', 'a b', 'é', str_repeat('a', 64), 'www', 'admin', 'api', 'mail', 'assets', 'vite']);

it('allows tenant creation in each supported environment', function (string $environment) {
    $original = app('env');
    try {
        app()->instance('env', $environment);
        $tenant = $this->tenantFixtures->create();
        expect(Probe::connect($tenant)->query('SELECT current_database()')->fetchColumn())->toBe($tenant->tenancy_db_name);
    } finally {
        app()->instance('env', $original);
    }
})->with(['local', 'testing']);

it('rejects production without changing resources', function () {
    $before = Probe::snapshot();
    $environment = app('env');
    try {
        app()->instance('env', 'production');
        expect(Probe::attempt(Probe::label()))->toBe(1);
        expect(Artisan::output())->toContain('only in local/testing');
    } finally {
        app()->instance('env', $environment);
    }
    expect(Probe::snapshot())->toBe($before);
});

it('rejects creation from an initialized tenant context without switching it', function () {
    $tenant = $this->tenantFixtures->create();
    $before = Probe::snapshot();
    try {
        tenancy()->initialize($tenant);
        expect(Probe::attempt(Probe::label()))->toBe(1);
        expect(Artisan::output())->toContain('central context');
        expect(tenancy()->tenant->id)->toBe($tenant->id);
    } finally {
        tenancy()->end();
    }
    expect(Probe::snapshot())->toBe($before);
});

it('rejects a noncentral default connection even without initialized tenancy', function () {
    $before = Probe::snapshot();
    try {
        DB::setDefaultConnection('pgsql');
        expect(Probe::attempt(Probe::label()))->toBe(1);
        expect(Artisan::output())->toContain('central context');
    } finally {
        DB::setDefaultConnection('central');
    }
    expect(Probe::snapshot())->toBe($before);
});

it('rejects invalid provisioning configuration before creating resources', function (string $key, mixed $value) {
    $before = Probe::snapshot();
    $original = config($key);
    $label = Probe::label();
    try {
        config([$key => $value]);
        expect(Probe::attempt($label))->toBe(1);
        expect(Artisan::output())->toContain('failed during configuration');
    } finally {
        config([$key => $original]);
    }
    expect(Probe::snapshot())->toBe($before);
    Probe::assertCentralAndUnlocked($label);
})->with([
    'missing administrator password' => ['tenant_servers.servers.primary.administrator.password', ''],
    'DB URL override' => ['database.connections.central.url', 'pgsql://unused.invalid/unused'],
]);

it('denies cross-tenant and platform connections using tenant credentials', function () {
    $a = $this->tenantFixtures->create();
    $b = $this->tenantFixtures->create();
    foreach ([[$a, $b->tenancy_db_name], [$b, $a->tenancy_db_name], [$a, config('database.connections.central.database')]] as [$tenant, $database]) {
        $message = '';
        try {
            Probe::connect($tenant, $database);
        } catch (PDOException $exception) {
            $message = $exception->getMessage();
        }
        expect($message)->toContain('permission denied for database');
    }
});
it('denies database and role creation using the tenant login', function (string $kind) {
    $tenant = $this->tenantFixtures->create();
    $pdo = Probe::connect($tenant);
    $name = 'step8_denied_'.bin2hex(random_bytes(6));
    $state = null;
    try {
        $pdo->exec('CREATE '.$kind.' "'.$name.'"');
    } catch (PDOException $exception) {
        $state = $exception->getCode();
    } finally {
        DB::connection('provisioning')->unprepared('DROP '.$kind.' IF EXISTS "'.$name.'"');
    }
    expect($state)->toBe('42501');
})->with(['DATABASE', 'ROLE']);
```

## Update the codebase map

In `CODEBASE_MAP.json`, add top-level entries for the new migration and `CorePermissionCatalogue.php` using their full repository-relative paths. Follow the adjacent anonymous migration entry for `up(): void` and `down(): void`. Describe the five local Spatie tables and their reversible creation. Record the final catalogue class, its namespace, its seven public typed constants, `names(): array`, and `initialize(?string $tenantKey): void`. Summarize the explicit target and idempotent permission creation. Add `public guardName(): string` to the User entry and record its connection-based guard selection. Keep the existing morph method metadata. Update the provisioning test entry to record its tenant user and permission table checks. The other three tests retain their indexed responsibilities.

Run formatting and verify the JSON and paths.

```bash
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

## Verify on disposable databases

The probe checks fresh provisioning on both servers, a tenant upgrade through the maintenance runner, repeatable setup, guard mismatch rejection, and different effective permissions on matching users and roles. It clears the permission cache at each probe boundary to check storage independently of the cache lifecycle work in Steps 55–56.

If the test image is missing, run `docker compose -f docker-compose.testing.yaml build app`. Back up the playground in the same shell you will use for verification.

```bash
step53_backup="$(mktemp)" && cp -p playground.php "$step53_backup"
```

**Temporarily replace `playground.php` with the complete contents below.**

```php
<?php

declare(strict_types=1);

use Illuminate\Contracts\Console\Kernel;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use IslamDev\Core\Security\Models\User;
use IslamDev\Core\Security\Permissions\CorePermissionCatalogue;
use IslamDev\Core\Tenancy\Models\Tenant;
use IslamDev\Core\Tenancy\Services\TenantProvisioner;
use PHPUnit\Framework\Assert;
use Spatie\Permission\Exceptions\GuardDoesNotMatch;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Spatie\Permission\PermissionRegistrar;

require __DIR__.'/tests/bootstrap.php';

$app = require __DIR__.'/bootstrap/app.php';
$app->make(Kernel::class)->bootstrap();

$catalogue = app(CorePermissionCatalogue::class);
$registrar = app(PermissionRegistrar::class);
$suffix = bin2hex(random_bytes(6));
$roleName = "step53-{$suffix}";
$permissionTables = array_values(config('permission.table_names'));
$migration = '2026_12_10_000001_create_tenant_permission_tables';

$verifyScope = static function (User $user, Role $role, string $guard, string $allowedPermission) use ($catalogue, $registrar): void {
    $registrar->forgetCachedPermissions();

    try {
        $tenantKey = tenancy()->initialized ? (string) tenant()->getTenantKey() : null;
        $catalogue->initialize($tenantKey);
        $catalogue->initialize($tenantKey);
        Assert::assertSame($guard, $user->guardName());
        Assert::assertSame(count($catalogue->names()), Permission::query()->where('guard_name', $guard)->whereIn('name', $catalogue->names())->count());

        $role->givePermissionTo(Permission::query()->where(['name' => $allowedPermission, 'guard_name' => $guard])->firstOrFail());
        $user->assignRole($role);
        $freshUser = User::query()->findOrFail($user->getKey());
        Assert::assertSame([$allowedPermission], $freshUser->getAllPermissions()->pluck('name')->all());
        Assert::assertTrue($freshUser->hasPermissionTo($allowedPermission));

        Assert::assertTrue(DB::table('model_has_roles')->where([
            'role_id' => $role->getKey(),
            'model_id' => $user->getKey(),
            'model_type' => 'App\\Models\\User',
        ])->exists());

        $wrongGuard = $guard === 'web' ? 'tenant' : 'web';
        try {
            $freshUser->assignRole(new Role(['name' => 'wrong-scope', 'guard_name' => $wrongGuard]));
            Assert::fail('Accepted a role from the wrong guard.');
        } catch (GuardDoesNotMatch) {
            Assert::assertCount(1, $freshUser->fresh()->roles);
        }
    } finally {
        $registrar->forgetCachedPermissions();
    }
};

try {
    $catalogue->initialize('inactive-tenant');
    Assert::fail('Accepted an inactive tenant target.');
} catch (LogicException $exception) {
    Assert::assertSame('The requested permission catalogue scope is not active.', $exception->getMessage());
}

$centralUser = User::factory()->create();
$centralRole = Role::create(['name' => $roleName, 'guard_name' => 'web']);
$verifyScope($centralUser, $centralRole, 'web', CorePermissionCatalogue::AccessPanel);

foreach (['primary' => CorePermissionCatalogue::ViewUsers, 'secondary' => CorePermissionCatalogue::ViewRoles] as $server => $permission) {
    $result = app(TenantProvisioner::class)->provision("step53-{$server}-{$suffix}", $server);
    Assert::assertTrue($result->created);
    $tenant = Tenant::query()->findOrFail($result->tenantId);
    Assert::assertSame($server, $tenant->serverId());

    $tenant->run(function () use ($permissionTables, $migration): void {
        foreach ($permissionTables as $table) {
            Assert::assertTrue(Schema::hasTable($table), $table);
        }
        Assert::assertTrue(DB::table('migrations')->where('migration', $migration)->exists());
        Assert::assertSame(0, DB::table('roles')->count());
    });

    if ($server === 'secondary') {
        $historicalId = $tenant->run(fn () => User::factory()->create(['id' => $centralUser->getKey() + 1000])->getKey());
        $options = ['--tenants' => [(string) $tenant->getTenantKey()], '--force' => true, '--no-interaction' => true];
        Assert::assertSame(0, Artisan::call('tenants:rollback', [...$options, '--step' => 1]), Artisan::output());
        $tenant->run(function () use ($permissionTables, $historicalId): void {
            foreach ($permissionTables as $table) {
                Assert::assertFalse(Schema::hasTable($table), $table);
            }
            Assert::assertNotNull(User::query()->find($historicalId));
        });

        Assert::assertSame(0, Artisan::call('tenants:migrate', $options), Artisan::output());
        Assert::assertSame(0, Artisan::call('tenants:migrate', $options), Artisan::output());
        $tenant->run(function () use ($migration, $historicalId): void {
            Assert::assertSame(1, DB::table('migrations')->where('migration', $migration)->count());
            Assert::assertNotNull(User::query()->find($historicalId));
        });
    }

    $tenant->run(function () use ($centralUser, $centralRole, $roleName, $permission, $verifyScope): void {
        $user = User::factory()->create(['id' => $centralUser->getKey(), 'email' => $centralUser->email]);
        $role = new Role(['name' => $roleName, 'guard_name' => 'tenant']);
        $role->setAttribute('id', $centralRole->getKey());
        $role->save();
        $verifyScope($user, $role, 'tenant', $permission);
    });
}

Assert::assertSame(config('tenancy.database.central_connection'), DB::getDefaultConnection());
$registrar->forgetCachedPermissions();
Assert::assertSame([CorePermissionCatalogue::AccessPanel], User::query()->findOrFail($centralUser->getKey())->getAllPermissions()->pluck('name')->all());
fwrite(STDOUT, "PASS: central and two tenant permission stores, scoped grants, and tenant upgrade\n");
```

Run this block in the shell holding `step53_backup`. It copies the saved playground at app startup, recreates the disposable volumes before the regression suites, and restores the original playground.

```bash
(
    set -euo pipefail
    : "${step53_backup:?Back up playground.php before replacing it}"
    step53_project="crownfalcon-step53-$(date +%s)-$$"
    compose() {
        docker compose -p "${step53_project:?}" -f docker-compose.testing.yaml "$@"
    }
    cleanup() {
        result=$?
        trap - EXIT
        cp -p "${step53_backup:?}" playground.php && rm -f "$step53_backup" || result=1
        compose down --volumes --remove-orphans || result=1
        exit "$result"
    }
    trap cleanup EXIT
    printf 'Disposable project: %s\n' "$step53_project"

    compose up -d --wait --wait-timeout 240 app nginx worker-central worker-tenant
    compose exec -T --user www-data app php playground.php
    cp -p "$step53_backup" playground.php
    compose down --volumes --remove-orphans

    compose run --rm tests php artisan test --compact --fail-on-skipped \
        plugins/islamdev/core/tests/Feature/Security/Models/UserTest.php \
        plugins/islamdev/core/tests/Feature/Tenancy/CentralMigrationCompatibilityTest.php \
        plugins/islamdev/core/tests/Feature/Tenancy/TenantAuthenticationMigrationTest.php \
        plugins/islamdev/core/tests/Feature/Tenancy/TenantMigrationScopeTest.php \
        plugins/islamdev/core/tests/Feature/Tenancy/Provisioning/CreateLocalTenantTest.php \
        plugins/islamdev/core/tests/Feature/Tenancy/Provisioning/ProvisioningMigrationPathsTest.php \
        plugins/islamdev/core/tests/Feature/Tenancy/ServerAwareMaintenanceTest.php

    compose run --rm tests php artisan test --compact --fail-on-skipped
)
git diff --check
git status --short
```

Expect the probe's PASS line and exit status 0, followed by focused and full serial suites passing with zero skips. If interrupted before cleanup, restore `playground.php` from the saved backup and run Docker Compose `down --volumes --remove-orphans` with the exact disposable project name printed above and `-f docker-compose.testing.yaml`. Submit the implementation diff, probe output, test counts, and cleanup result for review.
