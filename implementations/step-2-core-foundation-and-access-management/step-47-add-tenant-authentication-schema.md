# Step 47 — Add tenant authentication schema

[Approved Step 47](../../docs/features/step-2-core-foundation-and-access-management/implementation.md#step-47--add-tenant-authentication-schema)

Start from accepted Step 46. Run from the repository root with PHP 8.4, the installed dependencies, and the guarded Docker Compose testing environment. The schema supports the approved tenant login scope. Tenant password recovery is outside this scope, and sessions stay in Redis. Core's eligible tenant migration paths already serve both fresh provisioning and explicit maintenance.

Persist the preferred locale in `users.language`, consistent with the localization contract. A nullable text column preserves existing users and allows the configured registry's identifiers. A null preference leaves locale selection to the scope default when no higher-priority choice exists. Step 49 connects the persisted preference to authenticated request resolution, and Step 51 adds the self-service write flow.

## 1. Add scoped migrations

Keep all applied migration files intact. The tenant migrations use the active migrator connection so the same source works for both restricted provisioning and tenant maintenance. The central migration pins schema execution to `central` and uses the existing central migration listener for repository scope.

**Create `plugins/islamdev/core/database/migrations/tenant/2026_12_01_000001_create_tenant_users_table.php` with the complete contents below.**

```php
<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('users', function (Blueprint $table): void {
            $table->id();
            $table->string('name');
            $table->string('email')->unique();
            $table->timestamp('email_verified_at')->nullable();
            $table->string('password');
            $table->rememberToken();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('users');
    }
};
```

**Create `plugins/islamdev/core/database/migrations/tenant/2026_12_01_000002_add_language_to_tenant_users_table.php` with the complete contents below.**

```php
<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('users', function (Blueprint $table): void {
            $table->text('language')->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('users', function (Blueprint $table): void {
            $table->dropColumn('language');
        });
    }
};
```

**Create `plugins/islamdev/core/database/migrations/central/2026_12_01_000032_add_language_to_central_users_table.php` with the complete contents below.**

```php
<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    protected $connection = 'central';

    public function up(): void
    {
        Schema::table('users', function (Blueprint $table): void {
            $table->text('language')->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('users', function (Blueprint $table): void {
            $table->dropColumn('language');
        });
    }
};
```

Delete `plugins/islamdev/core/database/migrations/tenant/.gitkeep`.

## 2. Validate explicit preference writes

Use the existing locale resolver's strict registry membership check. Assign `$user->language` explicitly and save the user in its active database context. Assignment accepts null or an exact enabled locale identifier. It rejects invalid values with a validation error before saving. Keep the existing mass-assignment boundary. Hydration and unrelated saves preserve the stored value even if deployment configuration later disables that locale. Use the model for preference writes because raw query-builder writes bypass model validation.

**Replace `plugins/islamdev/core/src/Security/Models/User.php` with the complete contents below.**

```php
<?php

namespace IslamDev\Core\Security\Models;

use Database\Factories\UserFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Hidden;
use Illuminate\Database\Eloquent\Attributes\UseFactory;
use Illuminate\Database\Eloquent\Casts\Attribute;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;
use Illuminate\Validation\ValidationException;
use IslamDev\Core\Localization\Services\LocaleResolver;
use Spatie\Permission\Traits\HasRoles;

#[Fillable(['name', 'email', 'password'])]
#[Hidden(['password', 'remember_token'])]
#[UseFactory(UserFactory::class)]
class User extends Authenticatable
{
    /** @use HasFactory<UserFactory> */
    use HasFactory, HasRoles, Notifiable;

    /**
     * Preserve the discriminator used by both historical authorization pivots.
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

## 3. Align existing migration regressions

Keep the historical fixtures and scope assertions. The changes below account for the two new tenant migration identities and the additive central language column. Dedicated tests for this schema are delivered in Step 48.

**Replace `plugins/islamdev/core/tests/Helpers/central-migration-boot.php` with the complete contents below.**

```php
<?php

declare(strict_types=1);

use Illuminate\Contracts\Console\Kernel;
use Illuminate\Database\Events\MigrationStarted;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Schema;
use IslamDev\Core\CoreServiceProvider;
use IslamDev\Core\Security\Models\User;
use IslamDev\Core\Tenancy\Models\Tenant;
use IslamDev\Core\Tenancy\Services\TenantMigrationPaths;
use IslamDev\Core\Tests\Helpers\CentralMigrationProbe;
use PHPUnit\Framework\Assert;

require dirname(__DIR__).'/bootstrap.php';

$mode = $argv[1] ?? '';
$token = $argv[2] ?? '';
$guardModes = ['guard-default', 'guard-explicit', 'guard-path', 'guard-credential', 'guard-rollback', 'guard-schema'];

if (! in_array($mode, ['fresh', 'upgrade', ...$guardModes], true)
    || ! preg_match('/\A[a-f0-9]{24}\z/', $token)
    || realpath('/work/core-migrations16-'.$token) !== '/work/core-migrations16-'.$token) {
    throw new RuntimeException('Invalid migration probe invocation.');
}

$app = require dirname(__DIR__, 5).'/bootstrap/app.php';
$app->make(Kernel::class)->bootstrap();

Assert::assertSame('crownfalcon_test', config('database.connections.central.database'));
Assert::assertSame('postgres', config('database.connections.central.host'));
Assert::assertSame('central', config('tenancy.database.central_connection'));
Assert::assertSame('central', DB::getDefaultConnection());

$centralDatabase = 'cf_core16_'.$token;
$tenantDatabase = $centralDatabase.'_tenant';

foreach ([$centralDatabase, $tenantDatabase] as $database) {
    $owner = DB::connection('provisioning')->selectOne(
        'SELECT pg_get_userbyid(datdba) AS owner FROM pg_database WHERE datname = ?',
        [$database],
    );
    Assert::assertSame('crownfalcon_test_app', $owner?->owner);
}

$central = config('database.connections.central');
config([
    'database.connections.central.database' => $centralDatabase,
    'database.connections.tenant' => [...$central, 'database' => $tenantDatabase],
    'permission.cache.store' => 'array',
]);
DB::purge('central');
DB::purge('tenant');

Assert::assertSame($centralDatabase, DB::connection('central')->selectOne('SELECT current_database() AS name')->name);
Assert::assertSame($tenantDatabase, DB::connection('tenant')->selectOne('SELECT current_database() AS name')->name);
Assert::assertSame([], Schema::connection('central')->getTableListing('public', false));
Assert::assertSame([], Schema::connection('tenant')->getTableListing('public', false));

$started = [];
Event::listen(MigrationStarted::class, function (MigrationStarted $event) use (&$started): void {
    $started[] = [
        'name' => $event->name,
        'method' => $event->method,
        'file' => (new ReflectionClass($event->migration))->getFileName(),
    ];
});

/** @param array<string, mixed> $options */
function core16Migrate(array $options = []): void
{
    Assert::assertSame(0, Artisan::call('migrate', [
        '--database' => 'central',
        '--force' => true,
        '--no-interaction' => true,
        ...$options,
    ]), Artisan::output());
}

/** @return array{tables: list<string>, columns: array<string, list<string>>, rows: array<string, list<array<string, mixed>>>} */
function core16Snapshot(string $connection): array
{
    $tables = Schema::connection($connection)->getTableListing('public', false);
    sort($tables);
    $columns = [];
    $rows = [];

    foreach ($tables as $table) {
        $columns[$table] = Schema::connection($connection)->getColumnListing($table);
        $rows[$table] = DB::connection($connection)->table($table)->get()
            ->map(fn (object $row): array => (array) $row)
            ->sortBy(fn (array $row): string => json_encode($row, JSON_THROW_ON_ERROR))
            ->values()->all();
    }

    return ['tables' => $tables, 'columns' => $columns, 'rows' => $rows];
}

function core16SeedHistory(): void
{
    $user = User::factory()->create(['name' => 'Pre-Core user', 'email' => 'before-core@example.test']);
    $time = '2026-10-27 12:00:00';
    DB::table('password_reset_tokens')->insert(['email' => $user->email, 'token' => 'old-reset-token', 'created_at' => $time]);
    DB::table('sessions')->insert(['id' => 'old-session', 'user_id' => $user->id, 'payload' => 'old-session-data', 'last_activity' => 1793102400]);
    DB::table('cache')->insert(['key' => 'old-cache', 'value' => 'old-value', 'expiration' => 2000000000]);
    DB::table('cache_locks')->insert(['key' => 'old-lock', 'owner' => 'old-owner', 'expiration' => 2000000000]);
    DB::table('jobs')->insert(['queue' => 'old-queue', 'payload' => '{"historical":true}', 'attempts' => 0, 'available_at' => 1793102400, 'created_at' => 1793102400]);
    DB::table('job_batches')->insert(['id' => 'old-batch', 'name' => 'Old batch', 'total_jobs' => 1, 'pending_jobs' => 1, 'failed_jobs' => 0, 'failed_job_ids' => '[]', 'created_at' => 1793102400]);
    DB::table('failed_jobs')->insert(['uuid' => '00000000-0000-4000-8000-000000000016', 'connection' => 'central', 'queue' => 'old-queue', 'payload' => '{}', 'exception' => 'Historical fixture', 'failed_at' => $time]);
    DB::table('tenants')->insert([
        'id' => 'pre-core-tenant', 'data' => '{"label":"preserve"}',
        'created_at' => $time, 'updated_at' => $time,
        'tenancy_db_name' => 'historic_database', 'tenancy_db_username' => 'historic_role',
        'tenancy_db_password' => 'opaque-historical-fixture-value',
        ...(Schema::connection('central')->hasColumn('tenants', 'server_id') ? ['server_id' => 'primary'] : []),
    ]);
    DB::table('domains')->insert(['domain' => 'pre-core-domain', 'tenant_id' => 'pre-core-tenant', 'created_at' => $time, 'updated_at' => $time]);
    DB::table('permissions')->insert(['id' => 16, 'name' => 'historical.permission', 'guard_name' => 'web']);
    DB::table('roles')->insert(['id' => 16, 'name' => 'Historical role', 'guard_name' => 'web']);
    DB::table('model_has_permissions')->insert(['permission_id' => 16, 'model_type' => $user->getMorphClass(), 'model_id' => $user->id]);
    DB::table('model_has_roles')->insert(['role_id' => 16, 'model_type' => $user->getMorphClass(), 'model_id' => $user->id]);
    DB::table('role_has_permissions')->insert(['permission_id' => 16, 'role_id' => 16]);
}

$historicalPath = base_path('plugins/islamdev/core/tests/Fixtures/Migrations/BeforeCore/database/migrations');
$options = $mode === 'upgrade' ? ['--path' => [$historicalPath], '--realpath' => true] : [];
core16Migrate($options);

$placementMigration = '2026_11_22_000031_add_server_assignment_to_tenants_table';
$languageMigration = '2026_12_01_000032_add_language_to_central_users_table';
$expectedMigrations = $mode === 'upgrade'
    ? CentralMigrationProbe::MIGRATIONS
    : [...CentralMigrationProbe::MIGRATIONS, $placementMigration, $languageMigration];
Assert::assertSame($expectedMigrations, DB::connection('central')->table('migrations')->orderBy('migration')->pluck('migration')->all());
Assert::assertSame($expectedMigrations, array_column($started, 'name'));
$expectedPath = realpath($mode === 'upgrade' ? $historicalPath : CoreServiceProvider::centralMigrationPath());
foreach ($started as $event) {
    Assert::assertSame('up', $event['method']);
    Assert::assertSame($expectedPath, dirname($event['file']));
}

$tables = [
    'users', 'password_reset_tokens', 'sessions', 'cache', 'cache_locks',
    'jobs', 'job_batches', 'failed_jobs', 'tenants', 'domains', 'permissions',
    'roles', 'model_has_permissions', 'model_has_roles', 'role_has_permissions', 'migrations',
];
sort($tables);
Assert::assertSame($tables, core16Snapshot('central')['tables']);
Assert::assertTrue(Schema::connection('central')->hasColumns('tenants', ['tenancy_db_name', 'tenancy_db_username', 'tenancy_db_password']));
Assert::assertSame(0, DB::connection('central')->table('users')->count());

if ($mode === 'fresh') {
    $before = core16Snapshot('central');
    $started = [];
    core16Migrate();
    Assert::assertSame([], $started, 'Repeat migration executed a migration body.');
    Assert::assertSame($before, core16Snapshot('central'));
} else {
    core16SeedHistory();
    $before = core16Snapshot('central');

    if ($mode === 'upgrade') {
        $started = [];
        core16Migrate();
        Assert::assertSame([$placementMigration, $languageMigration], array_column($started, 'name'));
        Assert::assertSame('up', $started[0]['method']);
        Assert::assertSame(realpath(CoreServiceProvider::centralMigrationPath()), dirname($started[0]['file']));
        Assert::assertSame('primary', DB::connection('central')->table('tenants')->where('id', 'pre-core-tenant')->value('server_id'));
        $history = DB::connection('central')->table('migrations')->where('migration', $placementMigration)->get();
        Assert::assertCount(1, $history);
        Assert::assertSame(2, (int) $history[0]->batch);
        $after = core16Snapshot('central');
        $historical = $after;
        $historical['columns']['tenants'] = array_values(array_filter(
            $historical['columns']['tenants'], fn (string $column): bool => $column !== 'server_id',
        ));
        foreach ($historical['rows']['tenants'] as &$row) {
            Assert::assertSame('primary', $row['server_id']);
            unset($row['server_id']);
        }
        unset($row);
        $historical['rows']['migrations'] = array_values(array_filter(
            $historical['rows']['migrations'], fn (array $row): bool => $row['migration'] !== $placementMigration,
        ));
        $languageHistory = $after['rows']['migrations'];
        $languageHistory = array_values(array_filter(
            $languageHistory, fn (array $row): bool => $row['migration'] === $languageMigration,
        ));
        Assert::assertCount(1, $languageHistory);
        Assert::assertSame(2, (int) $languageHistory[0]['batch']);
        $historical['rows']['migrations'] = array_values(array_filter(
            $historical['rows']['migrations'], fn (array $row): bool => $row['migration'] !== $languageMigration,
        ));
        Assert::assertContains('language', $historical['columns']['users']);
        $historical['columns']['users'] = array_values(array_diff($historical['columns']['users'], ['language']));
        foreach ($historical['rows']['users'] as &$userRow) {
            Assert::assertArrayHasKey('language', $userRow);
            Assert::assertNull($userRow['language']);
            unset($userRow['language']);
        }
        unset($userRow);
        Assert::assertSame($before, $historical, 'Historical schema/data changed beyond the placement and language additions.');
        $started = [];
        core16Migrate();
        Assert::assertSame([], $started);
        Assert::assertSame($after, core16Snapshot('central'));
        Assert::assertSame('before-core@example.test', DB::connection('central')->table('users')->value('email'));
    } else {
        $sentinelPath = app(TenantMigrationPaths::class)->resolve(new Tenant)[0].'/2099_01_01_000016_core16_'.$token.'.php';
        $sentinelName = basename($sentinelPath, '.php');
        Assert::assertTrue(is_file($sentinelPath));
        core16Migrate(['--database' => 'tenant', '--path' => [$sentinelPath], '--realpath' => true]);
        Assert::assertSame('tenant-preserved', DB::connection('tenant')->table('core16_tenant_only')->value('marker'));
        Assert::assertFalse(Schema::connection('central')->hasTable('core16_tenant_only'));
        Assert::assertSame($before, core16Snapshot('central'));

        $credential = '2026_09_14_105556_add_database_credentials_to_tenants_table';
        $command = 'migrate';
        $attempt = ['--database' => 'tenant'];

        switch ($mode) {
            case 'guard-default':
                $attempt = [];
                break;
            case 'guard-path':
                $attempt['--path'] = [CoreServiceProvider::centralMigrationPath()];
                $attempt['--realpath'] = true;
                break;
            case 'guard-credential':
                $attempt['--path'] = [CoreServiceProvider::centralMigrationPath().'/'.$credential.'.php'];
                $attempt['--realpath'] = true;
                break;
            case 'guard-rollback':
                DB::connection('tenant')->table('migrations')->insert(['migration' => $credential, 'batch' => 2]);
                $command = 'migrate:rollback';
                $attempt['--path'] = [CoreServiceProvider::centralMigrationPath().'/'.$credential.'.php'];
                $attempt['--realpath'] = true;
                break;
            case 'guard-schema':
                $wrongPath = CoreServiceProvider::centralMigrationPath().'/2099_01_01_000017_core16_'.$token.'.php';
                if (! copy(base_path('plugins/islamdev/core/tests/Fixtures/Migrations/wrong-schema.php'), $wrongPath)) {
                    throw new RuntimeException('Could not install the wrong-schema migration fixture.');
                }
                $attempt = ['--database' => 'central', '--path' => [$wrongPath], '--realpath' => true];
                break;
        }

        $tenantBefore = core16Snapshot('tenant');
        DB::setDefaultConnection('tenant');
        $rejected = false;

        try {
            Artisan::call($command, [...$attempt, '--force' => true, '--no-interaction' => true]);
        } catch (LogicException $exception) {
            Assert::assertSame(
                'Core central migrations require the central connection for both schema execution and migration history.',
                $exception->getMessage(),
            );
            $rejected = true;
        }

        Assert::assertTrue($rejected, 'Unsafe migration command was not rejected.');
        Assert::assertSame('tenant', DB::getDefaultConnection());
        Assert::assertSame($before, core16Snapshot('central'));
        Assert::assertSame($tenantBefore, core16Snapshot('tenant'));
        DB::setDefaultConnection('central');
        core16Migrate(['--database' => 'tenant', '--path' => [$sentinelPath], '--realpath' => true]);
        Assert::assertSame($tenantBefore, core16Snapshot('tenant'));
        Assert::assertSame('central', DB::getDefaultConnection());
        Assert::assertTrue(DB::connection('tenant')->table('migrations')->where('migration', $sentinelName)->exists());
    }
}

Assert::assertFalse(Schema::connection('central')->hasTable('core16_tenant_only'));
Assert::assertSame(0, DB::connection('central')->table('migrations')->where('migration', 'like', '%core16_%')->count());
DB::purge('tenant');
DB::purge('central');
echo json_encode(['mode' => $mode, 'passed' => true], JSON_THROW_ON_ERROR).PHP_EOL;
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

**Replace `tests/Support/infrastructure-check.php` with the complete contents below.**

```php
<?php

use Illuminate\Contracts\Console\Kernel;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Redis;
use Illuminate\Support\Facades\Storage;
use IslamDev\Core\CoreServiceProvider;
use IslamDev\Core\Tenancy\Models\Tenant;
use IslamDev\Core\Tests\Helpers\CentralMigrationProbe;
use IslamDev\Core\Tests\Helpers\ProvisioningProbe;
use IslamDev\Core\Tests\Helpers\QueueProbe;
use IslamDev\Core\Tests\Helpers\TenantFixtures;
use PHPUnit\Framework\Assert;
use Symfony\Component\Process\Process;
use Tests\Support\NginxProbe;

require dirname(__DIR__).'/bootstrap.php';
$app = require dirname(__DIR__, 2).'/bootstrap/app.php';
$app->make(Kernel::class)->bootstrap();
$phase = $argv[1] ?? '';
$statePath = '/work/step12.json';

function step12Within(?Tenant $tenant, callable $callback): mixed
{
    tenancy()->end();
    try {
        if ($tenant !== null) {
            tenancy()->initialize($tenant);
        }

        return $callback();
    } finally {
        tenancy()->end();
    }
}

function step12Paused(): void
{
    QueueProbe::waitUntil(
        fn (): bool => is_file('/work/worker-central-paused') && is_file('/work/worker-tenant-paused'),
        'Both Compose workers must be paused.',
    );
    Assert::assertFileDoesNotExist('/work/step11-workers-enabled');
}

if ($phase === 'failure') {
    Assert::assertFalse(@fsockopen('127.0.0.1', 9000, timeout: 2));
    $process = new Process(['app-entrypoint', 'php-fpm'], base_path(), [
        'DB_PASSWORD' => 'step12-intentionally-invalid-password',
    ], timeout: 120);
    $process->run();
    Assert::assertFalse($process->isSuccessful(), 'Invalid credentials must stop app startup.');
    Assert::assertStringContainsString('SQLSTATE', $process->getOutput().$process->getErrorOutput());
    Assert::assertFalse(@fsockopen('127.0.0.1', 9000, timeout: 2), 'PHP-FPM must not serve after initialization fails.');
    echo "PASS: initialization failure prevents PHP-FPM readiness\n";
    exit(0);
}

if ($phase === 'prepare') {
    Assert::assertFileDoesNotExist($statePath, 'Use a fresh disposable project.');
    step12Paused();
    $migrator = app('migrator');
    Assert::assertContains(CoreServiceProvider::centralMigrationPath(), $migrator->paths());
    $files = $migrator->getMigrationFiles([
        ...$migrator->paths(),
        database_path('migrations'),
    ]);
    Assert::assertSame([
        ...CentralMigrationProbe::MIGRATIONS,
        '2026_11_22_000031_add_server_assignment_to_tenants_table',
        '2026_12_01_000032_add_language_to_central_users_table',
    ], array_keys($files));
    $ran = $migrator->getRepository()->getRan();
    Assert::assertNotEmpty($ran);
    Assert::assertSame([], array_values(array_diff(array_keys($files), $ran)), 'Startup left pending central migrations.');
    Assert::assertSame(0, DB::table('users')->count(), 'Startup must not seed users.');
    Assert::assertSame(0, Artisan::call('db:seed', ['--no-interaction' => true]));
    Assert::assertSame(1, DB::table('users')->where('email', 'admin@gmail.com')->count());
    echo "PASS: automatic central migrations and manual seeding\n";

    $fixtures = new TenantFixtures;
    $tenants = [$fixtures->create(), $fixtures->create()];
    $probe = new QueueProbe($tenants, defaultQueues: true);
    $run = $probe->run;
    $registry = ProvisioningProbe::snapshot();
    foreach ([null, ...$tenants] as $tenant) {
        $marker = $tenant?->id ?? 'central';
        ProvisioningProbe::connect($tenant)->prepare('INSERT INTO "'.$run.'" (id, marker) VALUES (0, ?)')->execute([$marker]);
        step12Within($tenant, function () use ($run, $marker): void {
            Redis::connection('sessions')->set($run, $marker);
        });
        if ($tenant !== null) {
            Assert::assertSame(0, Artisan::call('tenants:create-local', [
                'subdomain' => $tenant->domains()->value('domain'), '--no-interaction' => true,
            ]));
        }
        Assert::assertSame($marker, ProvisioningProbe::connect($tenant)->query('SELECT marker FROM "'.$run.'" WHERE id = 0')->fetchColumn());
        $probe->dispatch($tenant, $tenant === null ? 'central' : 'tenant', 1);
    }
    Assert::assertSame($registry, ProvisioningProbe::snapshot(), 'Healthy repeat creation changed registry or resources.');
    $state = ['run' => $run, 'tenants' => array_map(fn (Tenant $tenant): string => $tenant->id, $tenants), 'registry' => $registry, 'migrations' => $ran];
    Assert::assertNotFalse(file_put_contents($statePath, json_encode($state, JSON_THROW_ON_ERROR)));
    Assert::assertSame(1, Queue::connection('central')->size('platform'));
    Assert::assertSame(2, Queue::connection('tenant')->size('tenants'));
    echo "PASS: two tenants, repeat creation, database/Redis/private-file markers and pending jobs prepared\n";
    exit(0);
}

if ($phase !== 'verify') {
    throw new RuntimeException('Use prepare, verify, or failure.');
}

step12Paused();
$state = json_decode(file_get_contents($statePath), true, flags: JSON_THROW_ON_ERROR);
$run = $state['run'];
Assert::assertMatchesRegularExpression('/\Astep11_[a-f0-9]{12}\z/', $run);
$tenants = array_map(fn (string $id): Tenant => Tenant::findOrFail($id), $state['tenants']);
Assert::assertSame($state['registry'], ProvisioningProbe::snapshot());
Assert::assertSame($state['migrations'], app('migrator')->getRepository()->getRan());
Assert::assertSame(1, DB::table('users')->where('email', 'admin@gmail.com')->count());
NginxProbe::ready();
foreach ([null, ...$tenants] as $tenant) {
    $marker = $tenant?->id ?? 'central';
    Assert::assertSame($marker, ProvisioningProbe::connect($tenant)->query('SELECT marker FROM "'.$run.'" WHERE id = 0')->fetchColumn());
    step12Within($tenant, function () use ($run, $marker): void {
        Assert::assertSame($marker, Cache::get($run));
        Assert::assertSame($marker, Redis::connection('sessions')->get($run));
        Assert::assertSame($marker, Storage::disk('local')->get($run.'/seed.txt'));
    });
    $host = ($tenant === null ? '' : $tenant->domains()->value('domain').'.').config('domains.platform');
    $response = NginxProbe::request($host, $tenant === null ? '/up' : '/test/context');
    Assert::assertSame(200, $response->status(), $host);
    if ($tenant !== null) {
        Assert::assertSame($tenant->id, $response->json('tenant_id'));
        Assert::assertSame($tenant->tenancy_db_name, $response->json('database'));
    }
}
Assert::assertSame(1, Queue::connection('central')->size('platform'));
Assert::assertSame(2, Queue::connection('tenant')->size('tenants'));
echo "PASS: PostgreSQL, Redis, private files and pending jobs survived container recreation\n";

try {
    touch('/work/step11-workers-enabled');
    QueueProbe::waitUntil(function () use ($run, $tenants): bool {
        foreach ([null, ...$tenants] as $tenant) {
            if ((int) ProvisioningProbe::connect($tenant)->query('SELECT count(*) FROM "'.$run.'" WHERE id = 1')->fetchColumn() !== 1) {
                return false;
            }
        }

        return true;
    }, 'Recreated workers did not process all persisted jobs.');
    foreach ([null, ...$tenants] as $tenant) {
        $row = ProvisioningProbe::connect($tenant)->query('SELECT * FROM "'.$run.'" WHERE id = 1')->fetch(PDO::FETCH_ASSOC);
        Assert::assertSame($tenant?->id ?? 'central', $row['marker']);
        Assert::assertSame($tenant?->tenancy_db_name ?? config('database.connections.central.database'), $row['database_name']);
        Assert::assertSame(1, (int) $row['attempts']);
    }
    QueueProbe::waitUntil(fn (): bool => Queue::connection('central')->size('platform') === 0 && Queue::connection('tenant')->size('tenants') === 0, 'Queues did not drain.');
    Assert::assertSame(0, DB::table('failed_jobs')->where('payload', 'like', '%'.$run.'%')->count());
    echo "PASS: recreated Compose workers processed persisted platform and tenant jobs in their own contexts\n";
} finally {
    if (is_file('/work/step11-workers-enabled')) {
        unlink('/work/step11-workers-enabled');
    }
    Cache::forever('illuminate:queue:restart', 'step12-stop-'.bin2hex(random_bytes(6)));
    step12Paused();
}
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
        expect($pdo->query("SELECT to_regclass('public.users')")->fetchColumn())->toBe('users');
        foreach ([
            'password_reset_tokens', 'sessions', 'cache', 'cache_locks', 'jobs', 'failed_jobs', 'job_batches',
            'tenants', 'domains', 'roles', 'permissions',
        ] as $table) {
            $query = $pdo->prepare('SELECT to_regclass(?)');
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

## 4. Update the codebase map and format

Add one top-level entry for each new migration, following the adjacent anonymous migration entries. Record `up(): void` and `down(): void`, the central connection property on the central migration, and each migration's exact table and column responsibility. Add `protected language(): Attribute` to the Core User entry. Describe its strict enabled-locale validation, nullable write, and unchanged hydration. Update the existing historical central subprocess summary to include preservation across the language addition. Update the local tenant provisioning test summary to include tenant user schema and central-only table exclusion. Assess the other regression entries against their existing responsibilities. The tenant placeholder has no map entry.

Run these commands from the repository root.

```bash
vendor/bin/pint --format agent \
  plugins/islamdev/core/database/migrations/central/2026_12_01_000032_add_language_to_central_users_table.php \
  plugins/islamdev/core/database/migrations/tenant/2026_12_01_000001_create_tenant_users_table.php \
  plugins/islamdev/core/database/migrations/tenant/2026_12_01_000002_add_language_to_tenant_users_table.php \
  plugins/islamdev/core/src/Security/Models/User.php \
  plugins/islamdev/core/tests/Helpers/central-migration-boot.php \
  plugins/islamdev/core/tests/Feature/Tenancy/TenantMigrationScopeTest.php \
  plugins/islamdev/core/tests/Feature/Tenancy/Provisioning/ProvisioningMigrationPathsTest.php \
  plugins/islamdev/core/tests/Feature/Tenancy/Provisioning/CreateLocalTenantTest.php \
  tests/Support/infrastructure-check.php
git diff --check
python3 - <<'PY'
import json
from pathlib import Path, PurePosixPath

def unique(pairs):
    result = {}
    for key, value in pairs:
        if key in result:
            raise SystemExit(f'Duplicate key: {key}')
        result[key] = value
    return result

data = json.loads(Path('CODEBASE_MAP.json').read_text(), object_pairs_hook=unique)
assert isinstance(data, dict)
for name, metadata in data.items():
    posix = PurePosixPath(name)
    assert not posix.is_absolute() and posix.as_posix() == name and '..' not in posix.parts and '\\' not in name, name
    current = Path('.')
    for part in posix.parts:
        assert current.is_dir() and part in {entry.name for entry in current.iterdir()}, name
        current /= part
    assert current.is_file() and isinstance(metadata, dict), name
for name in (
    'central/2026_12_01_000032_add_language_to_central_users_table.php',
    'tenant/2026_12_01_000001_create_tenant_users_table.php',
    'tenant/2026_12_01_000002_add_language_to_tenant_users_table.php',
):
    assert f'plugins/islamdev/core/database/migrations/{name}' in data, name
print('PASS: codebase map')
PY
```

## 5. Upgrade existing tenants

From the deployed release and central application context, run the normal central migration first. Enter the approved registry tenant IDs when prompted. The existing command resolves each tenant's eligible paths and assigned server. It stops on failure, and running it again skips migrations already recorded on each selected tenant. Retry affected IDs after resolving the reported problem.

```bash
(
    set -euo pipefail
    printf 'Approved tenant IDs, separated by spaces: '
    read -r -a tenant_ids
    if (( ${#tenant_ids[@]} == 0 )); then
        echo 'Supply at least one approved tenant ID.' >&2
        exit 1
    fi
    tenant_options=()
    for tenant_id in "${tenant_ids[@]}"; do
        tenant_options+=("--tenants=$tenant_id")
    done

    php artisan migrate --database=central --force --no-interaction
    php artisan tenants:migrate "${tenant_options[@]}" --force --no-interaction
)
```

Run the block in Bash. Use application credentials and the current release's normal configuration. Inspect the command result for every selected tenant before enabling future tenant authentication. The rollback for a language migration drops saved preferences, and rolling back tenant user creation drops tenant accounts. Prefer a forward fix after tenant accounts are in use.

## 6. Verify in the disposable testing stack

The existing central migration compatibility regression checks that historical users and their other data survive the central addition. The following temporary probe checks fresh primary provisioning, simulates pre-Step-47 schema on an owned secondary tenant, and upgrades that tenant through the explicit maintenance runner. The probe rolls back only the two migrations on its newly created empty disposable secondary tenant.

Back up the root playground in the same shell that will run the verification.

```bash
step47_backup="$(mktemp)" && cp -p playground.php "$step47_backup"
```

**Temporarily replace `playground.php` with these complete contents.**

```php
<?php

declare(strict_types=1);

use Illuminate\Contracts\Console\Kernel;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Validation\ValidationException;
use IslamDev\Core\Security\Models\User;
use IslamDev\Core\Tenancy\Models\Tenant;
use IslamDev\Core\Tenancy\Services\TenantProvisioner;
use IslamDev\Core\Tests\Helpers\TenantFixtures;
use PHPUnit\Framework\Assert;

require __DIR__.'/tests/bootstrap.php';

$app = require __DIR__.'/bootstrap/app.php';
$app->make(Kernel::class)->bootstrap();

$fixtures = new TenantFixtures;
$suffix = bin2hex(random_bytes(6));
$email = "step47-{$suffix}@example.test";
$centralUser = null;

try {
    $centralUser = User::factory()->create(['email' => $email, 'name' => 'Central account']);
    Assert::assertNull($centralUser->fresh()->language);

    $tenants = [];
    foreach (['primary', 'secondary'] as $server) {
        $result = app(TenantProvisioner::class)->provision("step47-{$server}-{$suffix}", $server);
        Assert::assertTrue($result->created);
        $tenant = Tenant::query()->findOrFail($result->tenantId);
        $fixtures->remember($tenant);
        Assert::assertSame($server, $tenant->serverId());
        $tenants[$server] = $tenant;
    }

    $primary = $tenants['primary'];
    $secondary = $tenants['secondary'];

    $primary->run(function () use ($email): void {
        Assert::assertSame(['migrations', 'users'], Schema::getTableListing('public', false));
        $user = User::factory()->create(['email' => $email, 'name' => 'Primary account']);
        Assert::assertNull($user->fresh()->language);
        $user->language = 'en';
        $user->save();
    });

    $secondary->run(function (): void {
        Assert::assertSame(0, User::query()->count());
        Schema::create('step47_existing_data', function (Blueprint $table): void {
            $table->string('marker');
        });
        DB::table('step47_existing_data')->insert(['marker' => 'preserve-me']);
    });

    $options = ['--tenants' => [$secondary->getTenantKey()], '--force' => true, '--no-interaction' => true];
    Assert::assertSame(0, Artisan::call('tenants:rollback', $options), Artisan::output());
    $secondary->run(function (): void {
        Assert::assertFalse(Schema::hasTable('users'));
        Assert::assertSame('preserve-me', DB::table('step47_existing_data')->value('marker'));
    });

    Assert::assertSame(0, Artisan::call('tenants:migrate', $options), Artisan::output());
    Assert::assertSame(0, Artisan::call('tenants:migrate', $options), Artisan::output());
    $secondary->run(function () use ($email): void {
        Assert::assertSame('preserve-me', DB::table('step47_existing_data')->value('marker'));
        Assert::assertSame(2, DB::table('migrations')->count());
        $user = User::factory()->create(['email' => $email, 'name' => 'Secondary account']);
        Assert::assertNull($user->fresh()->language);
        $user->language = 'ar';
        $user->save();

        try {
            $user->language = 'not_enabled';
            Assert::fail('An unsupported language was accepted.');
        } catch (ValidationException $exception) {
            Assert::assertArrayHasKey('language', $exception->errors());
        }

        Assert::assertSame('ar', $user->fresh()->language);
    });

    $primary->run(function () use ($email): void {
        $user = User::query()->where('email', $email)->firstOrFail();
        Assert::assertSame('Primary account', $user->name);
        Assert::assertSame('en', $user->language);
    });
    Assert::assertSame('central', DB::getDefaultConnection());
    Assert::assertSame('Central account', $centralUser->fresh()->name);
    Assert::assertNull($centralUser->fresh()->language);
} finally {
    try {
        $fixtures->cleanup();
    } finally {
        $centralUser?->delete();
    }
}

fwrite(STDOUT, "PASS: tenant auth schema, explicit secondary upgrade, and independent user preferences\n");
```

Run this block from the repository root in the shell holding the backup path. If the testing image is missing, build it with `docker compose -f docker-compose.testing.yaml build app` first. The app copies the current checkout when it starts. The trap restores the original playground and removes the disposable project. If interrupted before cleanup, restore the playground from `$step47_backup` and remove only the project named in the output with `docker compose -p PROJECT -f docker-compose.testing.yaml down --volumes --remove-orphans`.

```bash
(
    set -euo pipefail
    step47_project="crownfalcon-step47-$(date +%s)-$$"
    compose() {
        docker compose -p "${step47_project:?}" -f docker-compose.testing.yaml "$@"
    }
    cleanup() {
        result=$?
        trap - EXIT
        cp -p "${step47_backup:?}" playground.php && rm -f "$step47_backup" || result=1
        compose down --volumes --remove-orphans || result=1
        exit "$result"
    }
    trap cleanup EXIT
    printf 'Disposable project: %s\n' "$step47_project"

    compose up -d --wait --wait-timeout 240 app nginx worker-central worker-tenant
    compose exec -T --user www-data app php playground.php
    compose run --rm tests php artisan test --compact --fail-on-skipped \
        plugins/islamdev/core/tests/Feature/Security/Models/UserTest.php \
        plugins/islamdev/core/tests/Feature/Tenancy/CentralMigrationCompatibilityTest.php \
        plugins/islamdev/core/tests/Feature/Tenancy/TenantMigrationScopeTest.php \
        plugins/islamdev/core/tests/Feature/Tenancy/ServerAwareMaintenanceTest.php \
        plugins/islamdev/core/tests/Feature/Tenancy/Provisioning/CreateLocalTenantTest.php \
        plugins/islamdev/core/tests/Feature/Tenancy/Provisioning/ProvisioningMigrationPathsTest.php \
        plugins/islamdev/core/tests/Feature/Tenancy/Provisioning/ServerAwareProvisioningTest.php
)
```

Expect the probe to print its PASS line and exit 0. Expect all focused tests to pass with zero skips. Then run the full serial regression and infrastructure lifecycle checks from the repository root.

```bash
bash tests/Support/check-infrastructure.sh --skip-build
git diff --check
git status --short
```

Share the applied diff, compatibility probe output, focused and full test totals and skip counts, and cleanup results. If a migration fails, inspect the selected tenant ID, its assigned server, and its migration history before retrying. Advance to Step 48 after Step 47 is reviewed and verified.
