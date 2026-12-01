# Step 45 — Move the shared User model into Core

[Approved Step 45](../../docs/features/step-2-core-foundation-and-access-management/implementation.md#step-45--move-the-shared-user-model-into-core)

Start from the accepted Step 44 checkout. Work from the repository root with PHP 8.4, the installed Composer dependencies, and the existing Docker Compose testing environment. This guide was prepared against Laravel 13.30.1 and Spatie Laravel Permission 8.3.0.

Core Security will own the single authenticatable model. Keep its connection unset so Eloquent uses the active connection. Preserve the existing fillable and hidden fields, casts, traits, authentication guard and broker settings, and factory states. Both Spatie pivot tables keep the exact persisted discriminator `App\Models\User`. Laravel can also resolve that historical class string through a compatibility alias during restoration. No schema, data backfill, or dependency changes are required.

## 1. Install the Core model and compatibility alias

Apply the file changes together before booting the application. The existing Security Models directory is ready for the model.

**Create `plugins/islamdev/core/src/Security/Models/User.php` with the complete contents below.**

```php
<?php

namespace IslamDev\Core\Security\Models;

use Database\Factories\UserFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Hidden;
use Illuminate\Database\Eloquent\Attributes\UseFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;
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

Delete `plugins/islamdev/core/src/Security/Models/.gitkeep` now that the directory contains the model.

**Replace `app/Models/User.php` with the complete contents below.**

```php
<?php

use IslamDev\Core\Security\Models\User;

/**
 * Keep historical PHP class strings resolvable to the shared Core model.
 */
class_alias(User::class, 'App\Models\User');
```

## 2. Wire the factory, seeder, and auth provider

The model names its factory explicitly. The factory also names the Core model explicitly so direct `UserFactory::new()` calls resolve it without relying on namespace guessing. Retain `AUTH_MODEL` overrides and normalize the old built-in class string to the Core class.

**Replace `database/factories/UserFactory.php` with the complete contents below.**

```php
<?php

namespace Database\Factories;

use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;
use IslamDev\Core\Security\Models\User;

/**
 * @extends Factory<User>
 */
class UserFactory extends Factory
{
    protected $model = User::class;

    /**
     * The current password being used by the factory.
     */
    protected static ?string $password;

    /**
     * Define the model's default state.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'name' => fake()->name(),
            'email' => fake()->unique()->safeEmail(),
            'email_verified_at' => now(),
            'password' => static::$password ??= Hash::make('password'),
            'remember_token' => Str::random(10),
        ];
    }

    /**
     * Indicate that the model's email address should be unverified.
     */
    public function unverified(): static
    {
        return $this->state(fn (array $attributes) => [
            'email_verified_at' => null,
        ]);
    }
}
```

**Replace `database/seeders/DatabaseSeeder.php` with the complete contents below.**

```php
<?php

namespace Database\Seeders;

use Illuminate\Database\Console\Seeds\WithoutModelEvents;
use Illuminate\Database\Seeder;
use IslamDev\Core\Security\Models\User;

class DatabaseSeeder extends Seeder
{
    use WithoutModelEvents;

    /**
     * Seed the application's database.
     */
    public function run(): void
    {

        User::factory()->create([
            'name' => 'admin',
            'email' => 'admin@gmail.com',
        ]);
    }
}
```

**Replace `config/auth.php` with the complete contents below.**

```php
<?php

use IslamDev\Core\Security\Models\User;

$userModel = env('AUTH_MODEL', User::class);

return [

    /*
    |--------------------------------------------------------------------------
    | Authentication Defaults
    |--------------------------------------------------------------------------
    |
    | This option defines the default authentication "guard" and password
    | reset "broker" for your application. You may change these values
    | as required, but they're a perfect start for most applications.
    |
    */

    'defaults' => [
        'guard' => env('AUTH_GUARD', 'web'),
        'passwords' => env('AUTH_PASSWORD_BROKER', 'users'),
    ],

    /*
    |--------------------------------------------------------------------------
    | Authentication Guards
    |--------------------------------------------------------------------------
    |
    | Next, you may define every authentication guard for your application.
    | Of course, a great default configuration has been defined for you
    | which utilizes session storage plus the Eloquent user provider.
    |
    | All authentication guards have a user provider, which defines how the
    | users are actually retrieved out of your database or other storage
    | system used by the application. Typically, Eloquent is utilized.
    |
    | Supported: "session"
    |
    */

    'guards' => [
        'web' => [
            'driver' => 'session',
            'provider' => 'users',
        ],
    ],

    /*
    |--------------------------------------------------------------------------
    | User Providers
    |--------------------------------------------------------------------------
    |
    | All authentication guards have a user provider, which defines how the
    | users are actually retrieved out of your database or other storage
    | system used by the application. Typically, Eloquent is utilized.
    |
    | If you have multiple user tables or models you may configure multiple
    | providers to represent the model / table. These providers may then
    | be assigned to any extra authentication guards you have defined.
    |
    | Supported: "database", "eloquent"
    |
    */

    'providers' => [
        'users' => [
            'driver' => 'eloquent',
            'model' => $userModel === 'App\Models\User' ? User::class : $userModel,
        ],

        // 'users' => [
        //     'driver' => 'database',
        //     'table' => 'users',
        // ],
    ],

    /*
    |--------------------------------------------------------------------------
    | Resetting Passwords
    |--------------------------------------------------------------------------
    |
    | These configuration options specify the behavior of Laravel's password
    | reset functionality, including the table utilized for token storage
    | and the user provider that is invoked to actually retrieve users.
    |
    | The expiry time is the number of minutes that each reset token will be
    | considered valid. This security feature keeps tokens short-lived so
    | they have less time to be guessed. You may change this as needed.
    |
    | The throttle setting is the number of seconds a user must wait before
    | generating more password reset tokens. This prevents the user from
    | quickly generating a very large amount of password reset tokens.
    |
    */

    'passwords' => [
        'users' => [
            'provider' => 'users',
            'table' => env('AUTH_PASSWORD_RESET_TOKEN_TABLE', 'password_reset_tokens'),
            'expire' => 60,
            'throttle' => 60,
        ],
    ],

    /*
    |--------------------------------------------------------------------------
    | Password Confirmation Timeout
    |--------------------------------------------------------------------------
    |
    | Here you may define the number of seconds before a password confirmation
    | window expires and users are asked to re-enter their password via the
    | confirmation screen. By default, the timeout lasts for three hours.
    |
    */

    'password_timeout' => env('AUTH_PASSWORD_TIMEOUT', 10800),

];
```

## 3. Update maintained callers

These changes switch active test and helper imports to the same class used by the authentication provider. Preserve the archived fixtures under `plugins/islamdev/core/tests/Fixtures/`, including the pre-Core queue source and payloads. The existing migration compatibility helper keeps its historical schema snapshot behavior.

**Replace `plugins/islamdev/core/tests/Helpers/StateProbe.php` with the complete contents below.**

```php
<?php

namespace IslamDev\Core\Tests\Helpers;

use Filament\Facades\Filament;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Redis;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Facades\Session;
use Illuminate\Support\Facades\Storage;
use Illuminate\Testing\TestResponse;
use IslamDev\Core\Security\Models\User;
use IslamDev\Core\Tenancy\Models\Tenant;
use PHPUnit\Framework\Assert;
use Stancl\Tenancy\CacheManager;
use Stancl\Tenancy\Middleware\ScopeSessions;
use Tests\TestCase;

final class StateProbe
{
    /**
     * Unique identifier used to separate this test's resources.
     */
    public readonly string $run;

    /**
     * Relative private-file path shared across the tested contexts.
     */
    public readonly string $file;

    /**
     * Session IDs grouped by tenant ID or the central context.
     * Example:
     * [
     *     'central' => ['session-id-1' => true],
     *     'tenant-uuid-a' => ['session-id-2' => true],
     *     'tenant-uuid-b' => ['session-id-3' => true],
     * ]
     *
     * @var array<string, array<string, true>>
     */
    private array $sessions = [];

    /**
     * Original storage paths and Redis prefixes used to verify restoration.
     *
     * Example:
     * [
     *     0 => '/var/www/html/storage',
     *     1 => '/var/www/html/storage/app/private/',
     *     2 => '/var/www/html/storage/app/public/',
     *     3 => 'crownfalcon-database-',
     *     4 => 'crownfalcon-database-',
     * ]
     *
     * @var array{
     *     0: string,
     *     1: string,
     *     2: string,
     *     3: string,
     *     4: string
     * }
     */
    private array $baseline;

    /**
     * Creates unique test resource names, records the original storage paths
     * and Redis prefixes, and registers platform and tenant test routes.
     *
     * The routes exercise cache, session, private-file, and authentication
     * behavior, including deliberate failures to verify state cleanup.
     *
     * @param  array<Tenant>  $tenants  Tenants whose test resources will be cleaned up.
     */
    public function __construct(private array $tenants)
    {
        $this->run = 'step10_'.bin2hex(random_bytes(6));
        $this->file = $this->run.'/same.txt';
        $this->baseline = [
            storage_path(),
            Storage::disk('local')->path(''),
            Storage::disk('public')->path(''),
            Redis::connection('sessions')->client()->getOption(\Redis::OPT_PREFIX),
            Redis::connection('queue')->client()->getOption(\Redis::OPT_PREFIX),
        ];

        foreach ([config('domains.platform'), '{tenant}.'.config('domains.platform')] as $index => $domain) {
            Route::domain($domain)
                ->middleware($index === 0 ? ['web'] : ['web', ScopeSessions::class])
                ->match(['GET', 'POST'], '/__step10/{operation}', function (Request $request) {
                    $this->rememberSession($request->session()->getId());
                    $operation = $request->route('operation');
                    $guard = Auth::guard(Filament::getPanel('admin')->getAuthGuard());

                    if ($operation === 'write') {
                        $value = $request->input('value');
                        abort_unless(is_string($value), 422);
                        Cache::put($this->run, $value, 600);
                        $request->session()->put('step10_value', $value);
                        Storage::disk('local')->put($this->file, $value);
                    } elseif ($operation === 'clear') {
                        abort_unless(tenancy()->initialized, 403);
                        Cache::flush();
                    } elseif ($operation === 'fail') {
                        $guard->setUser(User::factory()->make(['id' => 987654]));
                        throw new \RuntimeException('Intentional Step 10 request failure');
                    } elseif ($operation === 'login') {
                        abort_if(tenancy()->initialized, 404);
                        abort_unless($guard->attempt($request->only('email', 'password')), 422);
                        $request->session()->regenerate();
                        $this->rememberSession($request->session()->getId());
                    }

                    return response()->json([
                        'cache' => Cache::get($this->run),
                        'session' => $request->session()->get('step10_value'),
                        'file' => Storage::disk('local')->exists($this->file)
                            ? Storage::disk('local')->get($this->file) : null,
                        'path' => Storage::disk('local')->path($this->file),
                        'user' => $guard->id(),
                        'session_id' => $request->session()->getId(),
                    ]);
                });
        }
    }

    /**
     * Sends a platform or tenant test request, validates any session cookie,
     * tracks its session ID for cleanup, and optionally checks state restoration.
     *
     * @param  array<string, string>  $cookies  Request cookie names and values.
     * @param  array<string, mixed>  $data  Request input values.
     */
    public function visit(
        TestCase $test,
        ?Tenant $tenant = null,
        string $path = '/__step10/read',
        array $cookies = [],
        string $method = 'GET',
        array $data = [],
        bool $checkRestored = true,
    ): TestResponse {
        $response = $test->call($method, RequestProbe::url($path, $tenant), $data, $cookies, [], [
            'HTTP_ACCEPT' => 'application/json',
        ]);
        $name = config('session.cookie');
        if ($cookie = $response->getCookie($name, false)) {
            Assert::assertEmpty($cookie->getDomain(), 'Session cookies must be host-only.');
            Assert::assertTrue($cookie->isHttpOnly());
            Assert::assertSame('/', $cookie->getPath());
            $this->sessions[$tenant?->id ?? 'central'][$response->getCookie($name)->getValue()] = true;
        }
        if ($checkRestored) {
            $this->assertRestored();
        }

        return $response;
    }

    /** @return array<string, string> */
    public function cookies(TestResponse $response): array
    {
        $name = config('session.cookie');
        $cookie = $response->getCookie($name, false);
        Assert::assertNotNull($cookie, 'Expected a real encrypted session cookie.');

        return [$name => $cookie->getValue()];
    }

    public function within(?Tenant $tenant, callable $callback): mixed
    {
        tenancy()->end();
        try {
            if ($tenant !== null) {
                tenancy()->initialize($tenant);
            }

            return $callback();
        } finally {
            tenancy()->end();
            $this->forgetSession();
        }
    }

    /** @param array<string, mixed> $values */
    public function seedSession(?Tenant $tenant, string $id, array $values): void
    {
        $this->within($tenant, function () use ($id, $values): void {
            $this->forgetSession();
            $store = app('session')->driver();
            $store->setId($id);
            $store->start();
            $store->put($values);
            $store->save();
            $this->rememberSession($id);
        });
    }

    public function assertRestored(): void
    {
        RequestProbe::assertCentral();
        Assert::assertSame($this->baseline, [
            storage_path(),
            Storage::disk('local')->path(''),
            Storage::disk('public')->path(''),
            Redis::connection('sessions')->client()->getOption(\Redis::OPT_PREFIX),
            Redis::connection('queue')->client()->getOption(\Redis::OPT_PREFIX),
        ]);
        Assert::assertNotInstanceOf(CacheManager::class, app('cache'));
        Assert::assertNull(tenancy()->getBootstrappersUsing);
        Assert::assertFalse(Auth::guard(Filament::getPanel('admin')->getAuthGuard())->hasUser());
        Assert::assertNull(app('session')->driver()->get('step10_value'));
    }

    public function cleanup(): void
    {
        foreach ([null, ...$this->tenants] as $tenant) {
            $this->within($tenant, function () use ($tenant): void {
                if ($tenant === null) {
                    Cache::forget($this->run);
                } else {
                    Cache::flush();
                }
                Storage::disk('local')->deleteDirectory($this->run);
                $this->forgetSession();
                foreach (array_keys($this->sessions[$tenant?->id ?? 'central'] ?? []) as $id) {
                    app('session')->driver()->getHandler()->destroy($id);
                }
            });
        }
        Storage::disk('public')->deleteDirectory($this->run);
    }

    private function rememberSession(string $id): void
    {
        $this->sessions[tenancy()->tenant?->getTenantKey() ?? 'central'][$id] = true;
    }

    private function forgetSession(): void
    {
        app('session')->forgetDrivers();
        app()->forgetInstance('session.store');
        Session::clearResolvedInstance('session');
        Auth::forgetGuards();
    }
}
```

**Replace `plugins/islamdev/core/tests/Helpers/QueueProbeJob.php` with the complete contents below.**

```php
<?php

namespace IslamDev\Core\Tests\Helpers;

use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use IslamDev\Core\Security\Models\User;
use RuntimeException;

class QueueProbeJob implements ShouldQueue
{
    use Queueable;

    public function __construct(
        public string $run,
        // Identify the row this job should create or update.
        public int $record,
        // The tenant ID this job expects to run under.
        //
        // "?string" means a string or null is allowed.
        // null means the job must run in the central/platform context.
        public ?string $expectedTenant,
        // Select whether this job deliberately fails:
        //
        // ''       = normal execution
        // 'always' = fail on every attempt
        // 'once'   = fail on the first attempt, then succeed on retry
        public string $failure = '',
    ) {}

    public function handle(): void
    {
        static $workerIdentity;
        $workerIdentity ??= gethostname().':'.getmypid().':'.bin2hex(random_bytes(8));
        if (! app()->environment('testing') || ! preg_match('/\Astep11_[a-f0-9]{12}\z/', $this->run)) {
            throw new RuntimeException('Test queue job outside its isolated environment.');
        }
        // This job does not initialize tenancy itself.
        // Stancl should already have initialized it from the queue payload.
        $actual = tenancy()->initialized ? (string) tenant()->getTenantKey() : null;
        if ($actual !== $this->expectedTenant) {
            throw new RuntimeException('Wrong queue tenant context.');
        }
        // Tenant jobs use their tenant ID; central jobs use "central".
        $marker = $actual ?? 'central';
        if (Cache::get($this->run) !== $marker || Storage::disk('local')->get($this->run.'/seed.txt') !== $marker) {
            throw new RuntimeException('Wrong cache or filesystem context.');
        }
        if (app('session')->driver()->get('step11_user') !== null || Auth::guard()->hasUser()) {
            throw new RuntimeException('Previous job leaked session or authentication state.');
        }
        app('session')->driver()->put('step11_user', $marker);
        Auth::guard()->setUser(User::factory()->make(['id' => 987654]));

        if ($this->failure === 'always') {
            throw new RuntimeException('Intentional terminal Step 11 failure.');
        }

        DB::table($this->run)->updateOrInsert(['id' => $this->record], [
            'marker' => $marker,
            'database_name' => DB::selectOne('SELECT current_database() AS name')->name,
            'attempts' => $this->attempts(),
            'worker' => $workerIdentity,
        ]);
        if ($this->failure === 'once' && $this->attempts() === 1) {
            throw new RuntimeException('Intentional retry after an idempotent write.');
        }
    }
}
```

**Replace `plugins/islamdev/core/tests/Helpers/RequestProbe.php` with the complete contents below.**

```php
<?php

namespace IslamDev\Core\Tests\Helpers;

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Route;
use IslamDev\Core\Security\Models\User;
use IslamDev\Core\Tenancy\Models\Tenant;
use PHPUnit\Framework\Assert;
use Stancl\Tenancy\Database\Models\Domain;
use Stancl\Tenancy\Resolvers\DomainTenantResolver;

final class RequestProbe
{
    public static function url(string $path = '/', ?Tenant $tenant = null): string
    {
        $host = config('domains.platform');
        if ($tenant !== null) {
            $host = $tenant->domains()->value('domain').'.'.$host;
        }

        return 'http://'.$host.$path;
    }

    public static function assertCentral(): void
    {
        Assert::assertFalse(tenancy()->initialized);
        Assert::assertSame('central', DB::getDefaultConnection());
        Assert::assertSame('central', (new User)->getConnection()->getName());
        Assert::assertNull(DomainTenantResolver::$currentDomain);
    }

    public static function routes(string $table): void
    {
        $handler = function () use ($table) {
            config(['step9.controller_entered' => true]);

            return response()->json([
                'tenant' => tenancy()->initialized ? tenancy()->tenant->getTenantKey() : null,
                'database' => DB::selectOne('SELECT current_database() AS name')->name,
                'marker' => DB::table($table)->value('marker'),
                'user_connection' => (new User)->getConnection()->getName(),
                'registry_connection' => (new Tenant)->getConnection()->getName(),
                'registry_ids' => Tenant::query()->orderBy('id')->pluck('id')->all(),
                'domain_connection' => (new Domain)->getConnection()->getName(),
            ]);
        };
        Route::domain(config('domains.platform'))->get('/__step9/context', $handler);
        Route::domain('{tenant}.'.config('domains.platform'))->get('/__step9/context', $handler);
        Route::domain('{tenant}.'.config('domains.platform'))->get('/__step9/throw', function () {
            throw new \RuntimeException('Intentional Step 9 controller failure');
        });
    }

    public static function table(): string
    {
        return 'step9_'.bin2hex(random_bytes(6));
    }

    public static function seed(string $table, string $marker, ?Tenant $tenant = null): void
    {
        Assert::assertMatchesRegularExpression('/\Astep9_[a-f0-9]{12}\z/', $table);
        $pdo = ProvisioningProbe::connect($tenant);
        $pdo->exec('CREATE TABLE "'.$table.'" (marker text NOT NULL)');
        $pdo->prepare('INSERT INTO "'.$table.'" (marker) VALUES (?)')->execute([$marker]);
    }

    public static function dropCentralTable(string $table): void
    {
        Assert::assertMatchesRegularExpression('/\Astep9_[a-f0-9]{12}\z/', $table);
        DB::connection('central')->statement('DROP TABLE IF EXISTS "'.$table.'"');
    }
}
```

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
$expectedMigrations = $mode === 'upgrade'
    ? CentralMigrationProbe::MIGRATIONS
    : [...CentralMigrationProbe::MIGRATIONS, $placementMigration];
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
        Assert::assertSame([$placementMigration], array_column($started, 'name'));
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
        Assert::assertSame($before, $historical, 'Historical schema/data changed beyond the placement addition.');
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

**Replace `plugins/islamdev/core/tests/Feature/Localization/CoreLocaleRequestsTest.php` with the complete contents below.**

```php
<?php

namespace IslamDev\Core\Tests\Feature\Localization;

use DOMDocument;
use DOMXPath;
use Illuminate\Database\Events\QueryExecuted;
use Illuminate\Support\Facades\DB;
use Illuminate\Testing\TestResponse;
use IslamDev\Core\Security\Models\User;
use IslamDev\Core\Tenancy\Models\Tenant;
use IslamDev\Core\Tests\Helpers\RequestProbe;
use IslamDev\Core\Tests\Helpers\StateProbe;
use Tests\TestCase;

/**
 * @param  array<string, string>  $cookies
 */
function step10VisitLocale(
    TestCase $test,
    StateProbe $probe,
    ?Tenant $tenant = null,
    string $query = '',
    array $cookies = [],
): TestResponse {
    app()->setLocale('en');

    return $probe->visit($test, $tenant, '/test/locale'.$query, $cookies);
}

/**
 * @return array<string, array{url: string, label: string, current: bool}>
 */
function step10SelectorLinks(TestResponse $response): array
{
    $document = new DOMDocument;
    $document->loadHTML('<?xml encoding="UTF-8">'.$response->getContent(), LIBXML_NOERROR | LIBXML_NOWARNING);
    $xpath = new DOMXPath($document);
    $links = [];

    foreach ($xpath->query('//*[@id="locale-selector"]//nav//a') as $anchor) {
        $url = $anchor->getAttribute('href');
        parse_str(parse_url($url, PHP_URL_QUERY) ?? '', $query);
        $locale = $query['lang'] ?? null;
        expect($locale)->toBeString();
        expect($links)->not->toHaveKey($locale);
        $links[$locale] = [
            'url' => $url,
            'label' => trim($anchor->textContent),
            'current' => $anchor->getAttribute('aria-current') === 'true',
        ];
    }

    return $links;
}

it('renders the application default without reading preference or settings tables', function (): void {
    $probe = new StateProbe([]);
    $queries = [];
    DB::listen(function (QueryExecuted $query) use (&$queries): void {
        $queries[] = $query->sql;
    });

    try {
        step10VisitLocale($this, $probe)
            ->assertOk()
            ->assertViewHas('resolvedLocale', 'en')
            ->assertViewHas('sessionLocale', null)
            ->assertSee('Welcome to CrownFalcon.');
        expect($queries)->toBe([]);
    } finally {
        $probe->cleanup();
    }
});

it('persists a supported selection and ignores invalid query input without overwriting it', function (string $invalidQuery): void {
    $probe = new StateProbe([]);

    try {
        $selected = step10VisitLocale($this, $probe, query: '?lang=ar');
        $selected->assertOk()->assertViewHas('resolvedLocale', 'ar')->assertViewHas('sessionLocale', 'ar');
        $cookies = $probe->cookies($selected);

        step10VisitLocale($this, $probe, cookies: $cookies)
            ->assertOk()->assertViewHas('resolvedLocale', 'ar')->assertViewHas('sessionLocale', 'ar');
        step10VisitLocale($this, $probe, query: $invalidQuery, cookies: $cookies)
            ->assertOk()->assertViewHas('resolvedLocale', 'ar')->assertViewHas('sessionLocale', 'ar');
        step10VisitLocale($this, $probe, query: '?lang=en', cookies: $cookies)
            ->assertOk()->assertViewHas('resolvedLocale', 'en')->assertViewHas('sessionLocale', 'en');
    } finally {
        $probe->cleanup();
    }
})->with([
    'unsupported' => '?lang=zz',
    'array-shaped' => '?lang%5B%5D=en',
    'empty' => '?lang=',
]);

it('skips a stale session preference without silently rewriting it', function (): void {
    $probe = new StateProbe([]);

    try {
        $first = step10VisitLocale($this, $probe);
        $cookies = $probe->cookies($first);
        $probe->seedSession(null, $first->viewData('sessionId'), ['locale' => 'zz']);

        step10VisitLocale($this, $probe, cookies: $cookies)
            ->assertOk()->assertViewHas('resolvedLocale', 'en')->assertViewHas('sessionLocale', 'zz');
    } finally {
        $probe->cleanup();
    }
});

it('builds actual selector links from the registry and preserves host path and query parameters', function (): void {
    $tenant = $this->tenantFixtures->create();
    $probe = new StateProbe([$tenant]);

    try {
        $response = step10VisitLocale($this, $probe, $tenant, '?lang=ar&marker=keep&page=2');
        $response->assertOk();
        $links = step10SelectorLinks($response);
        expect(array_keys($links))->toBe(['en', 'ar']);
        expect($links['ar']['label'])->toBe('العربية');
        expect($links['ar']['current'])->toBeTrue();
        expect($links['en']['current'])->toBeFalse();
        $expectedHost = parse_url(RequestProbe::url('/test/locale', $tenant), PHP_URL_HOST);

        foreach ($links as $code => $link) {
            expect(parse_url($link['url'], PHP_URL_HOST))->toBe($expectedHost);
            expect(parse_url($link['url'], PHP_URL_PATH))->toBe('/test/locale');
            parse_str(parse_url($link['url'], PHP_URL_QUERY), $query);
            expect($query['lang'])->toBe($code);
            expect($query['marker'])->toBe('keep');
            expect($query['page'])->toBe('2');
        }
    } finally {
        $probe->cleanup();
    }
});

it('selects a configured third locale and falls back when it is later disabled', function (): void {
    $originalRegistry = config('app.supported_locales');
    $registry = $originalRegistry;
    $registry['pt_BR'] = ['label' => 'Portuguese (Brazil)', 'native' => 'Português (Brasil)', 'rtl' => false];
    config(['app.supported_locales' => $registry]);
    app('translator')->addPath(base_path('plugins/islamdev/core/tests/Fixtures/Localization/lang'));
    $probe = new StateProbe([]);

    try {
        $response = step10VisitLocale($this, $probe, query: '?lang=pt_BR');
        $response->assertOk()->assertViewHas('resolvedLocale', 'pt_BR')->assertSee('Olá, CrownFalcon.');
        expect(step10SelectorLinks($response)['pt_BR']['label'])->toBe('Português (Brasil)');
        $cookies = $probe->cookies($response);
        step10VisitLocale($this, $probe, cookies: $cookies)
            ->assertOk()->assertViewHas('resolvedLocale', 'pt_BR');

        config(['app.supported_locales' => $originalRegistry]);
        $disabled = step10VisitLocale($this, $probe, cookies: $cookies);
        $disabled->assertOk()->assertViewHas('resolvedLocale', 'en')->assertViewHas('sessionLocale', 'pt_BR');
        expect(step10SelectorLinks($disabled))->not->toHaveKey('pt_BR');
    } finally {
        config(['app.supported_locales' => $originalRegistry]);
        app()->setLocale('en');
        $probe->cleanup();
    }
});

it('keeps platform and tenant choices separate even with the same session ID and replayed cookie', function (): void {
    $a = $this->tenantFixtures->create();
    $b = $this->tenantFixtures->create();
    $probe = new StateProbe([$a, $b]);

    try {
        $selected = step10VisitLocale($this, $probe, $a, '?lang=ar');
        $selected->assertOk()->assertViewHas('sessionOwner', $a->id);
        $cookies = $probe->cookies($selected);
        $id = $selected->viewData('sessionId');
        step10VisitLocale($this, $probe, $b, cookies: $cookies)
            ->assertOk()->assertViewHas('resolvedLocale', 'en')->assertViewHas('sessionLocale', null);
        step10VisitLocale($this, $probe, cookies: $cookies)
            ->assertOk()->assertViewHas('resolvedLocale', 'en')->assertViewHas('sessionLocale', null);

        $probe->seedSession($b, $id, ['locale' => 'en', '_tenant_id' => $b->id]);
        $probe->seedSession(null, $id, ['locale' => 'en']);
        foreach ([[$a, 'ar'], [$b, 'en'], [null, 'en'], [$a, 'ar']] as [$tenant, $locale]) {
            step10VisitLocale($this, $probe, $tenant, cookies: $cookies)
                ->assertOk()->assertViewHas('sessionId', $id)
                ->assertViewHas('resolvedLocale', $locale)->assertViewHas('sessionLocale', $locale);
        }
    } finally {
        $probe->cleanup();
    }
});

it('rejects a foreign tenant session before persisting a query preference', function (): void {
    $a = $this->tenantFixtures->create();
    $b = $this->tenantFixtures->create();
    $probe = new StateProbe([$a, $b]);

    try {
        $response = step10VisitLocale($this, $probe, $a);
        $cookies = $probe->cookies($response);
        $id = $response->viewData('sessionId');
        $probe->seedSession($a, $id, ['locale' => 'en', '_tenant_id' => $b->id]);

        step10VisitLocale($this, $probe, $a, '?lang=ar', $cookies)->assertForbidden();
        $probe->within($a, function () use ($id): void {
            $session = app('session')->driver();
            $session->setId($id);
            $session->start();
            expect($session->get('locale'))->toBe('en');
        });
    } finally {
        $probe->cleanup();
    }
});

it('does not change the authenticated user record when selecting a query language', function (): void {
    $probe = new StateProbe([]);
    $user = User::factory()->create(['password' => 'locale-test-password']);

    try {
        $guest = $probe->visit($this);
        $login = $probe->visit(
            $this,
            path: '/__step10/login',
            cookies: $probe->cookies($guest),
            method: 'POST',
            data: ['email' => $user->email, 'password' => 'locale-test-password'],
        );
        $login->assertOk()->assertJsonPath('user', $user->id);
        $before = $user->fresh()->getAttributes();
        $cookies = $probe->cookies($login);

        step10VisitLocale($this, $probe, query: '?lang=ar', cookies: $cookies)
            ->assertOk()->assertViewHas('sessionLocale', 'ar');
        $probe->visit($this, cookies: $cookies)->assertOk()->assertJsonPath('user', $user->id);
        expect($user->fresh()->getAttributes())->toBe($before);
    } finally {
        $probe->cleanup();
        $user->delete();
    }
});

it('keeps the testing page unavailable for unknown tenants and invalid hosts', function (): void {
    $platform = config('domains.platform');

    foreach (['unknown-'.bin2hex(random_bytes(6)).'.', 'nested.invalid.', '-invalid.'] as $prefix) {
        $this->get('http://'.$prefix.$platform.'/test/locale')->assertNotFound();
    }
});
```

**Replace `plugins/islamdev/core/tests/Feature/Localization/LocalePresentationTest.php` with the complete contents below.**

```php
<?php

namespace IslamDev\Core\Tests\Feature\Localization;

use Carbon\Carbon;
use DateTimeInterface;
use DOMDocument;
use DOMElement;
use DOMXPath;
use InvalidArgumentException;
use IslamDev\Core\Localization\Services\LocaleContext;
use IslamDev\Core\Localization\Services\LocalePresentation;
use IslamDev\Core\Security\Models\User;
use IslamDev\Core\Tests\Helpers\RequestProbe;
use IslamDev\Core\Tests\Helpers\StateProbe;
use RuntimeException;

function step14Document(string $html): DOMXPath
{
    $document = new DOMDocument;
    $document->loadHTML('<?xml encoding="UTF-8">'.$html, LIBXML_NOERROR | LIBXML_NOWARNING);

    return new DOMXPath($document);
}

function step14Element(DOMXPath $document, string $expression): DOMElement
{
    $nodes = $document->query($expression);
    expect($nodes)->not->toBeFalse();
    expect($nodes->length)->toBe(1);
    $element = $nodes->item(0);
    expect($element)->toBeInstanceOf(DOMElement::class);

    return $element;
}

function step14Text(DOMXPath $document, string $expression): string
{
    return trim(step14Element($document, $expression)->textContent);
}

function step14Neutral(): void
{
    expect(app()->getLocale())->toBe('en');
    expect(config('app.locale'))->toBe('en');
    expect(app('translator')->getLocale())->toBe('en');
    expect(__('filament-panels::layout.direction'))->toBe('ltr');
    RequestProbe::assertCentral();
}

it('renders document metadata translated text and actual formatting partials', function (
    string $locale,
    string $direction,
    string $welcome,
    string $action,
    string $date,
): void {
    $probe = new StateProbe([]);
    $timezone = config('app.timezone');
    config(['app.timezone' => 'UTC']);

    try {
        $response = $probe->visit($this, path: '/test/locale?lang='.$locale);
        $document = step14Document($response->getContent());
        $html = step14Element($document, '/html');
        expect($html->getAttribute('lang'))->toBe($locale);
        expect($html->getAttribute('dir'))->toBe($direction);
        expect(step14Text($document, '//*[@id="localized-message"]'))->toBe($welcome);
        expect(step14Text($document, '//*[@id="example-submit"]'))->toBe($action);
        expect(step14Text($document, '//*[@id="display-date"]//time/bdi'))->toBe($date);
        expect(step14Element($document, '//*[@id="display-date"]//time')->getAttribute('datetime'))
            ->toBe('2026-10-25T15:30:00+02:00');
        expect(step14Text($document, '//*[@id="display-amount"]/bdi'))->not->toBe('');
        $response->assertViewHas('sampleAmount', 1234.5);
        $response->assertViewHas('sampleDate', fn (DateTimeInterface $value): bool => $value->format(DATE_ATOM) === '2026-10-25T15:30:00+02:00');
        step14Neutral();
    } finally {
        config(['app.timezone' => $timezone]);
        $probe->cleanup();
    }
})->with([
    'English' => ['en', 'ltr', 'Welcome to CrownFalcon.', 'Validate', '25 October 2026 13:30'],
    'Arabic' => ['ar', 'rtl', 'مرحبًا بك في CrownFalcon.', 'تحقق', '25 أكتوبر 2026 13:30'],
]);

it('uses regional tags and a non-Arabic RTL registry entry even with fallback catalogues', function (): void {
    $original = config('app.supported_locales');
    $registry = $original;
    $registry['pt_BR'] = ['label' => 'Portuguese (Brazil)', 'native' => 'Português (Brasil)', 'rtl' => false];
    $registry['fa'] = ['label' => 'Persian', 'native' => 'فارسی', 'rtl' => true];
    config(['app.supported_locales' => $registry]);
    $probe = new StateProbe([]);

    try {
        $regional = $probe->visit($this, path: '/test/locale?lang=pt_BR');
        $document = step14Document($regional->getContent());
        expect(step14Element($document, '/html')->getAttribute('lang'))->toBe('pt-BR');
        expect(step14Element($document, '/html')->getAttribute('dir'))->toBe('ltr');
        expect(step14Text($document, '//*[@id="display-amount"]/bdi'))->toBe('1.234,50');
        expect(step14Text($document, '//*[@id="active-locale"]'))->toBe('pt_BR');
        $option = step14Element($document, '//*[@id="locale-selector"]//a[@lang="fa"]');
        expect($option->getAttribute('dir'))->toBe('rtl');
        expect(trim($option->textContent))->toBe('فارسی');

        $persian = $probe->visit($this, path: '/test/locale?lang=fa');
        $persianDocument = step14Document($persian->getContent());
        expect(step14Element($persianDocument, '/html')->getAttribute('dir'))->toBe('rtl');
        expect(step14Text($persianDocument, '//*[@id="localized-message"]'))->toBe('Welcome to CrownFalcon.');
        step14Neutral();
    } finally {
        config(['app.supported_locales' => $original]);
        app(LocaleContext::class)->reset();
        $probe->cleanup();
    }
});

it('renders Filament login direction from metadata while preserving unrelated translated labels', function (): void {
    $original = config('app.supported_locales');
    $registry = $original;
    $registry['fa'] = ['label' => 'Persian', 'native' => 'فارسی', 'rtl' => true];
    config(['app.supported_locales' => $registry]);
    $probe = new StateProbe([]);

    try {
        $english = $probe->visit($this, path: '/admin/login?lang=en');
        $english->assertSee('Email address')->assertSee('Sign in');
        expect(step14Element(step14Document($english->getContent()), '/html')->getAttribute('dir'))->toBe('ltr');
        $arabic = $probe->visit($this, path: '/admin/login?lang=ar');
        $arabic->assertSee('البريد الإلكتروني')->assertSee('تسجيل الدخول');
        expect(step14Element(step14Document($arabic->getContent()), '/html')->getAttribute('dir'))->toBe('rtl');
        $persian = $probe->visit($this, path: '/admin/login?lang=fa');
        $document = step14Document($persian->getContent());
        expect(step14Element($document, '/html')->getAttribute('lang'))->toBe('fa');
        expect(step14Element($document, '/html')->getAttribute('dir'))->toBe('rtl');
        $registry['fa']['rtl'] = false;
        config(['app.supported_locales' => $registry]);
        $overridden = $probe->visit($this, path: '/admin/login?lang=fa');
        expect(step14Element(step14Document($overridden->getContent()), '/html')->getAttribute('dir'))->toBe('ltr');
        step14Neutral();
    } finally {
        config(['app.supported_locales' => $original]);
        app(LocaleContext::class)->reset();
        $probe->cleanup();
    }
});

it('formats explicit locales and restores the enclosing locale after display', function (): void {
    $original = config('app.supported_locales');
    $registry = $original;
    $registry['pt_BR'] = ['label' => 'Portuguese (Brazil)', 'native' => 'Português (Brasil)', 'rtl' => false];
    config(['app.supported_locales' => $registry]);
    $presentation = app(LocalePresentation::class);

    try {
        app(LocaleContext::class)->run('ar', function () use ($presentation): void {
            expect($presentation->number(1234.5, 2, 'en'))->toBe('1,234.50');
            expect($presentation->number(1234.5, 2, 'pt_BR'))->toBe('1.234,50');
            expect($presentation->number(12, 0, 'en'))->toBe('12');
            expect($presentation->number(12.5, 3, 'en'))->toBe('12.500');
            expect($presentation->number(-12.5, 2, 'en'))->toBe('-12.50');
            expect($presentation->number(1, 20, 'en'))->toBe('1.00000000000000000000');
            $arabic = strtr($presentation->number(1234.5), [
                '٠' => '0',
                '١' => '1',
                '٢' => '2',
                '٣' => '3',
                '٤' => '4',
                '٥' => '5',
                '٦' => '6',
                '٧' => '7',
                '٨' => '8',
                '٩' => '9',
                '٫' => '.',
                '٬' => ',',
            ]);
            expect(preg_replace('/[\x{061C}\x{200E}\x{200F}]/u', '', $arabic))->toBe('1,234.50');
            expect(app()->getLocale())->toBe('ar');
            expect(__('filament-panels::layout.direction'))->toBe('rtl');
        });
        unset($registry['pt_BR']);
        config(['app.supported_locales' => $registry]);
        expect($presentation->number(1234.5, 2, 'pt_BR'))->toBe('1,234.50');
        step14Neutral();
    } finally {
        config(['app.supported_locales' => $original]);
        app(LocaleContext::class)->reset();
    }
});

it('rejects display values outside the numeric presentation contract', function (int|float $value, int $precision): void {
    expect(fn (): string => app(LocalePresentation::class)->number($value, $precision))
        ->toThrow(InvalidArgumentException::class);
})->with([
    'negative precision' => [1, -1],
    'excessive precision' => [1, 21],
    'positive infinity' => [INF, 2],
    'negative infinity' => [-INF, 2],
    'not a number' => [NAN, 2],
]);

it('uses the application timezone and preserves the callers mutable date and local settings', function (): void {
    $timezone = config('app.timezone');
    $source = Carbon::parse('2026-10-25T00:30:00+02:00')->locale('fr');
    $snapshot = [$source->format('Y-m-d\TH:i:s.uP'), $source->getTimezone()->getName(), $source->locale()];
    $presentation = app(LocalePresentation::class);

    try {
        config(['app.timezone' => 'UTC']);
        expect($presentation->date($source, 'en'))->toBe('24 October 2026');
        expect($presentation->dateTime($source, 'ar'))->toBe('24 أكتوبر 2026 22:30');
        config(['app.timezone' => 'Asia/Dubai']);
        expect($presentation->dateTime($source, 'en'))->toBe('25 October 2026 02:30');
        expect([$source->format('Y-m-d\TH:i:s.uP'), $source->getTimezone()->getName(), $source->locale()])->toBe($snapshot);
        step14Neutral();
    } finally {
        config(['app.timezone' => $timezone]);
    }
});

it('restores Filament direction after a nested localized callback throws', function (): void {
    $context = app(LocaleContext::class);

    $context->run('ar', function () use ($context): void {
        expect(__('filament-panels::layout.direction'))->toBe('rtl');
        expect(fn () => $context->run('en', function (): never {
            expect(__('filament-panels::layout.direction'))->toBe('ltr');
            throw new RuntimeException('step14-nested');
        }))->toThrow(RuntimeException::class, 'step14-nested');
        expect(__('filament-panels::layout.direction'))->toBe('rtl');
        expect(__('filament-panels::layout.actions.logout.label'))->toBe('تسجيل الخروج');
    });
    expect(__('filament-panels::layout.actions.logout.label'))->toBe('Sign out');
    step14Neutral();
});

it('renders translated server validation without accepting invalid form values', function (
    string $locale,
    string $nameError,
    string $emailError,
): void {
    $probe = new StateProbe([]);

    try {
        $response = $probe->visit($this, path: '/test/locale?lang='.$locale, method: 'POST', data: [
            'name' => '',
            'email' => 'invalid',
            'amount' => '1234.50',
            'date' => '2026-10-25',
        ]);
        $response->assertUnprocessable()->assertViewHas('validatedInput', []);
        $document = step14Document($response->getContent());
        expect(step14Text($document, '//*[@id="error-name"]'))->toBe($nameError);
        expect(step14Text($document, '//*[@id="error-email"]'))->toBe($emailError);
        step14Neutral();
    } finally {
        $probe->cleanup();
    }
})->with([
    'English validation' => ['en', 'The name field is required.', 'The email address field must be a valid email address.'],
    'Arabic validation' => ['ar', 'حقل الاسم مطلوب.', 'يجب أن يكون حقل البريد الإلكتروني عنوان بريد إلكتروني صالحًا.'],
]);

it('keeps valid machine decimals and dates unchanged under an Arabic interface', function (): void {
    $probe = new StateProbe([]);
    $payload = ['name' => 'CrownFalcon', 'email' => 'example@example.test', 'amount' => '1234.50', 'date' => '2026-10-25'];

    try {
        $response = $probe->visit($this, path: '/test/locale?lang=ar', method: 'POST', data: $payload);
        $response->assertOk()->assertViewHas('validatedInput', $payload);
        $document = step14Document($response->getContent());
        expect(step14Element($document, '//*[@id="example-amount"]')->getAttribute('value'))->toBe('1234.50');
        expect(step14Element($document, '//*[@id="example-date"]')->getAttribute('value'))->toBe('2026-10-25');
        step14Neutral();
    } finally {
        $probe->cleanup();
    }
});

it('follows the real selector link without losing authentication or changing the user record', function (): void {
    $probe = new StateProbe([]);
    $user = User::factory()->create(['password' => 'step14-password']);

    try {
        $guest = $probe->visit($this);
        $login = $probe->visit($this, path: '/__step10/login', cookies: $probe->cookies($guest), method: 'POST', data: [
            'email' => $user->email,
            'password' => 'step14-password',
        ]);
        $login->assertOk()->assertJsonPath('user', $user->id);
        $before = $user->fresh()->getAttributes();
        $page = $probe->visit($this, path: '/test/locale?lang=en&marker=keep', cookies: $probe->cookies($login));
        $link = step14Element(step14Document($page->getContent()), '//*[@id="locale-selector"]//a[@lang="ar"]');
        $url = $link->getAttribute('href');
        expect(parse_url($url, PHP_URL_HOST))->toBe(parse_url(RequestProbe::url(), PHP_URL_HOST));
        expect(parse_url($url, PHP_URL_PATH))->toBe('/test/locale');
        parse_str(parse_url($url, PHP_URL_QUERY), $query);
        expect($query['lang'])->toBe('ar');
        expect($query['marker'])->toBe('keep');
        $path = parse_url($url, PHP_URL_PATH).'?'.parse_url($url, PHP_URL_QUERY);

        $selected = $probe->visit($this, path: $path, cookies: $probe->cookies($page));
        $selected->assertViewHas('authenticatedUserId', $user->id)->assertViewHas('sessionLocale', 'ar');
        expect(step14Element(step14Document($selected->getContent()), '/html')->getAttribute('dir'))->toBe('rtl');
        expect($user->fresh()->getAttributes())->toBe($before);
        step14Neutral();
    } finally {
        $probe->cleanup();
        $user->delete();
    }
});

it('keeps tenant direction and database scope when switching and revisiting the selector', function (): void {
    $tenant = $this->tenantFixtures->create();
    $probe = new StateProbe([$tenant]);

    try {
        $first = $probe->visit($this, $tenant, '/test/locale?lang=en');
        $url = step14Element(step14Document($first->getContent()), '//*[@id="locale-selector"]//a[@lang="ar"]')->getAttribute('href');
        expect(parse_url($url, PHP_URL_HOST))->toBe(parse_url(RequestProbe::url('/test/locale', $tenant), PHP_URL_HOST));
        $selected = $probe->visit($this, $tenant, parse_url($url, PHP_URL_PATH).'?'.parse_url($url, PHP_URL_QUERY), $probe->cookies($first));
        $selected->assertViewHas('scopeTenantId', $tenant->id)->assertViewHas('scopeDatabase', $tenant->tenancy_db_name);
        expect(step14Element(step14Document($selected->getContent()), '/html')->getAttribute('dir'))->toBe('rtl');
        $again = $probe->visit($this, $tenant, '/test/locale', $probe->cookies($selected));
        expect(step14Element(step14Document($again->getContent()), '/html')->getAttribute('dir'))->toBe('rtl');
        $central = $probe->visit($this, path: '/test/locale');
        $central->assertViewHas('scopeTenantId', null);
        expect(step14Element(step14Document($central->getContent()), '/html')->getAttribute('dir'))->toBe('ltr');
        step14Neutral();
    } finally {
        $probe->cleanup();
    }
});

it('escapes mixed text and selector metadata while preserving isolated text content', function (): void {
    $original = config('app.supported_locales');
    $registry = $original;
    $dangerous = '<script>alert("step14")</script>';
    $registry['en']['native'] = $dangerous;
    config(['app.supported_locales' => $registry]);
    $probe = new StateProbe([]);

    try {
        $response = $probe->visit($this, path: '/test/locale?lang=ar&sampleName='.rawurlencode($dangerous));
        $response->assertDontSee($dangerous, false);
        $document = step14Document($response->getContent());
        expect(step14Text($document, '//*[@id="mixed-name"]/bdi[1]'))->toBe($dangerous);
        expect(step14Text($document, '//*[@id="locale-selector"]//a[@lang="en"]/bdi'))->toBe($dangerous);
        expect(step14Element($document, '//*[@id="mixed-name"]/bdi[2]')->getAttribute('dir'))->toBe('ltr');
    } finally {
        config(['app.supported_locales' => $original]);
        app(LocaleContext::class)->reset();
        $probe->cleanup();
    }
});
```

**Replace `plugins/islamdev/core/tests/Feature/Tenancy/Isolation/SessionIsolationTest.php` with the complete contents below.**

```php
<?php

use IslamDev\Core\Security\Models\User;
use IslamDev\Core\Tests\Helpers\StateProbe;

it('keeps identical session IDs separate and prevents cookie replay across hosts', function () {
    $a = $this->tenantFixtures->create();
    $b = $this->tenantFixtures->create();
    $probe = new StateProbe([$a, $b]);
    try {
        $response = $probe->visit($this, $a, '/__step10/write', method: 'POST', data: ['value' => 'A']);
        $response->assertOk();
        $cookies = $probe->cookies($response);
        $id = $response->json('session_id');

        $probe->visit($this, $b, cookies: $cookies)->assertOk()->assertJsonPath('session', null);
        $probe->visit($this, cookies: $cookies)->assertOk()->assertJsonPath('session', null);
        $probe->seedSession($b, $id, ['step10_value' => 'B', '_tenant_id' => $b->id]);
        $probe->seedSession(null, $id, ['step10_value' => 'central']);

        foreach ([[$a, 'A'], [$b, 'B'], [null, 'central'], [$a, 'A']] as [$tenant, $value]) {
            $probe->visit($this, $tenant, cookies: $cookies)->assertOk()
                ->assertJsonPath('session_id', $id)->assertJsonPath('session', $value);
        }
        $probe->visit($this, $a)->assertOk()->assertJsonPath('session', null);
    } finally {
        $probe->cleanup();
    }
});

it('rejects a foreign session owner on the actual tenant route with 403', function () {
    $a = $this->tenantFixtures->create();
    $b = $this->tenantFixtures->create();
    $probe = new StateProbe([$a, $b]);
    try {
        $response = $probe->visit($this, $a);
        $response->assertOk();
        $cookies = $probe->cookies($response);
        $id = $response->json('session_id');
        $probe->seedSession($a, $id, ['_tenant_id' => $b->id]);

        $probe->visit($this, $a, '/', $cookies)->assertForbidden();

        $probe->seedSession($a, $id, ['_tenant_id' => $a->id]);
        $probe->visit($this, $a, '/', $cookies)->assertOk();
    } finally {
        $probe->cleanup();
    }
});

it('persists platform login without leaking authentication and invalidates it on panel logout', function () {
    $a = $this->tenantFixtures->create();
    $probe = new StateProbe([$a]);
    $user = User::factory()->create(['password' => 'step10-password']);
    $originalEnvironment = config('app.env');
    try {
        $guest = $probe->visit($this);
        $guest->assertOk()->assertJsonPath('user', null);
        $guestCookies = $probe->cookies($guest);
        $credentials = ['email' => $user->email, 'password' => 'step10-password'];
        $probe->visit(
            $this,
            path: '/__step10/login',
            cookies: $guestCookies,
            method: 'POST',
            data: ['email' => $user->email, 'password' => 'wrong']
        )->assertUnprocessable();
        $login = $probe->visit($this, path: '/__step10/login', cookies: $guestCookies, method: 'POST', data: $credentials);
        $login->assertOk()->assertJsonPath('user', $user->id);
        expect($login->json('session_id'))->not->toBe($guest->json('session_id'));
        $cookies = $probe->cookies($login);

        $probe->visit($this, cookies: $cookies)->assertOk()->assertJsonPath('user', $user->id);
        $probe->visit($this, $a, cookies: $cookies)->assertOk()->assertJsonPath('user', null);
        $probe->visit($this)->assertOk()->assertJsonPath('user', null);
        $probe->visit($this, cookies: $guestCookies)->assertOk()->assertJsonPath('user', null);

        // The current User has no FilamentUser contract; the panel permits it only in local mode.
        config(['app.env' => 'local']);
        $this->actingAs($user);
        $probe->visit($this, path: '/admin', cookies: $cookies)->assertOk();
        $logout = $probe->visit($this, path: '/admin/logout', cookies: $cookies, method: 'POST');
        $logout->assertRedirect();
        config(['app.env' => $originalEnvironment]);

        $probe->visit($this, cookies: $cookies)->assertOk()->assertJsonPath('user', null);
        $probe->visit($this, cookies: $probe->cookies($logout))->assertOk()->assertJsonPath('user', null);
    } finally {
        config(['app.env' => $originalEnvironment]);
        $probe->cleanup();
        $user->delete();
    }
});
```

**Replace `plugins/islamdev/core/tests/Feature/Tenancy/Platform/PlatformInfrastructureTest.php` with the complete contents below.**

```php
<?php

use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Redis;
use Illuminate\Support\Facades\Schema;
use IslamDev\Core\Security\Models\User;

it('connects to the platform database as its restricted application role', function () {
    $identity = DB::selectOne('SELECT current_database() AS database, current_user AS username');
    expect($identity->database)->toBe('crownfalcon_test')
        ->and($identity->username)->toBe('crownfalcon_test_app');
});

it('applies platform migrations and preserves records when migrations run again', function () {
    foreach (['users', 'sessions', 'cache', 'jobs', 'failed_jobs', 'job_batches', 'tenants', 'domains', 'roles', 'permissions'] as $table) {
        expect(Schema::hasTable($table))->toBeTrue();
    }
    $user = User::factory()->create();
    try {
        expect(Artisan::call('migrate', ['--database' => 'central', '--no-interaction' => true]))->toBe(0);
        expect(User::find($user->id)?->email)->toBe($user->email);
    } finally {
        $user->delete();
    }
});

it('executes a vector query in the platform database', function () {
    $result = DB::selectOne("SELECT '[1,2,3]'::vector <-> '[1,2,4]'::vector AS distance");

    expect((float) $result->distance)->toBe(1.0);
});

it('denies database and role creation to the platform login', function (string $kind) {
    $name = 'test_denied_'.bin2hex(random_bytes(6));
    $pdo = DB::connection()->getPdo();
    $sqlState = null;
    try {
        $pdo->exec('CREATE '.$kind.' "'.$name.'"');
    } catch (PDOException $exception) {
        $sqlState = $exception->getCode();
    } finally {
        DB::connection('provisioning')->unprepared('DROP '.$kind.' IF EXISTS "'.$name.'"');
    }
    expect($sqlState)->toBe('42501');
})->with(['DATABASE', 'ROLE']);

it('connects to separate real Redis databases and removes its probe keys', function () {
    $key = 'step7:'.bin2hex(random_bytes(6));
    $connections = ['default', 'cache', 'sessions', 'queue'];
    try {
        foreach ($connections as $connection) {
            Redis::connection($connection)->set($key, $connection);
        }
        foreach ($connections as $connection) {
            expect(Redis::connection($connection)->get($key))->toBe($connection);
        }
    } finally {
        foreach ($connections as $connection) {
            Redis::connection($connection)->del($key);
        }
    }
    foreach ($connections as $connection) {
        expect(Redis::connection($connection)->exists($key))->toBe(0);
    }
});

it('cleans owned tenant resources after successful and exceptional fixture use', function (bool $fail) {
    $tenant = $this->tenantFixtures->create();
    $id = (string) $tenant->getTenantKey();
    $database = $tenant->tenancy_db_name;
    $role = $tenant->tenancy_db_username;
    $caught = false;
    try {
        tenancy()->initialize($tenant);
        expect(DB::selectOne('SELECT current_database() AS name')->name)->toBe($database);
        if ($fail) {
            throw new RuntimeException('Intentional fixture consumer failure');
        }
    } catch (RuntimeException $exception) {
        if ($exception->getMessage() !== 'Intentional fixture consumer failure') {
            throw $exception;
        }
        $caught = true;
    } finally {
        $this->tenantFixtures->cleanup();
    }
    expect($caught)->toBe($fail)
        ->and(tenancy()->initialized)->toBeFalse()
        ->and(DB::getDefaultConnection())->toBe('central');
    expect(DB::connection('central')->table('tenants')->where('id', $id)->exists())->toBeFalse();
    expect(DB::connection('central')->table('domains')->where('tenant_id', $id)->exists())->toBeFalse();
    expect(DB::connection('provisioning')->select('SELECT 1 FROM pg_database WHERE datname = ?', [$database]))->toBe([]);
    expect(DB::connection('provisioning')->select('SELECT 1 FROM pg_roles WHERE rolname = ?', [$role]))->toBe([]);
})->with([false, true]);
```
## 4. Refresh the class index and format the changed PHP

From the repository root, refresh the optimized autoloader using the project's existing Composer configuration. The legacy alias file is found through the existing `App\` PSR-4 mapping. Keep that mapping available to processes that restore archived class names.

```bash
composer dump-autoload --optimize --no-scripts
vendor/bin/pint --format agent \
  app/Models/User.php \
  plugins/islamdev/core/src/Security/Models/User.php \
  database/factories/UserFactory.php \
  database/seeders/DatabaseSeeder.php \
  config/auth.php \
  plugins/islamdev/core/tests/Helpers/{StateProbe,QueueProbeJob,RequestProbe,central-migration-boot}.php \
  plugins/islamdev/core/tests/Feature/Localization/{CoreLocaleRequestsTest,LocalePresentationTest}.php \
  plugins/islamdev/core/tests/Feature/Tenancy/Isolation/SessionIsolationTest.php \
  plugins/islamdev/core/tests/Feature/Tenancy/Platform/PlatformInfrastructureTest.php
git diff --check
```

Update the following top-level entries in `CODEBASE_MAP.json` while implementing this step. Preserve other entries and their order where practical.

- Replace the old `app/Models/User.php` metadata with a summary of the legacy class alias. The file declares no class or methods.
- Add `plugins/islamdev/core/src/Security/Models/User.php` under namespace `IslamDev\Core\Security\Models`. Record `User extends Authenticatable`, the `HasFactory`, `HasRoles`, and `Notifiable` traits, explicit factory binding, active-connection behavior, `public getMorphClass(): string`, and `protected casts(): array`. Record the historical morph identity in the `getMorphClass` summary.
- Add the currently missing `database/factories/UserFactory.php` entry. Record namespace `Database\Factories`, `UserFactory extends Factory`, its explicit Core model binding, `public definition(): array`, and `public unverified(): static`.
- Update the `config/auth.php` summary to describe the Core model default and historical override normalization. Seeder and test import substitutions keep their existing responsibilities and declarations.

Verify the map against these source files and run this check from the repository root. It validates JSON and rejects duplicate keys, missing paths, noncanonical paths, and non-object metadata.

```bash
python3 - <<'PY'
import json
from pathlib import Path, PurePosixPath

def unique_object(pairs):
    result = {}
    for key, value in pairs:
        if key in result:
            raise SystemExit(f'Duplicate JSON key: {key}')
        result[key] = value
    return result

index = json.loads(Path('CODEBASE_MAP.json').read_text(), object_pairs_hook=unique_object)
if not isinstance(index, dict):
    raise SystemExit('Expected a top-level map object.')
for name, metadata in index.items():
    path = PurePosixPath(name)
    cursor = Path('.')
    for part in path.parts:
        if not cursor.is_dir() or part not in {item.name for item in cursor.iterdir()}:
            raise SystemExit(f'Missing path or incorrect casing: {name}')
        cursor /= part
    if (path.is_absolute() or path.as_posix() != name or '\\' in name
            or '..' in path.parts or not cursor.is_file() or not isinstance(metadata, dict)):
        raise SystemExit(f'Invalid map entry: {name}')
print('PASS: codebase map')
PY
```

## 5. Verify the move in the disposable stack

Existing HTTP regression tests cover central sign-in and session behavior. The temporary check below covers the two historical authorization paths independently and restores both a historical PHP object and a historical Laravel queue model identifier.

Back up the current root playground before replacing it.

```bash
step45_backup="$(mktemp)"
cp -p playground.php "$step45_backup"
printf 'Playground backup: %s\n' "$step45_backup"
```

**Temporarily replace `playground.php` with these complete contents.**

```php
<?php

declare(strict_types=1);

use Database\Factories\UserFactory;
use Illuminate\Contracts\Console\Kernel;
use Illuminate\Contracts\Database\ModelIdentifier;
use Illuminate\Queue\SerializesAndRestoresModelIdentifiers;
use Illuminate\Support\Facades\DB;
use IslamDev\Core\Security\Models\User;
use PHPUnit\Framework\Assert;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Spatie\Permission\PermissionRegistrar;

require __DIR__.'/tests/bootstrap.php';

$app = require __DIR__.'/bootstrap/app.php';
$app->make(Kernel::class)->bootstrap();

Assert::assertSame(User::class, config('auth.providers.users.model'));
Assert::assertNull((new User)->getConnectionName());
Assert::assertSame('central', (new User)->getConnection()->getName());
Assert::assertSame(User::class, UserFactory::new()->make()::class);
Assert::assertNull(User::factory()->unverified()->make()->email_verified_at);

$legacyUser = 'App\Models\User';
$restoredObject = unserialize('O:15:"App\Models\User":0:{}', ['allowed_classes' => [$legacyUser]]);
Assert::assertSame(User::class, $restoredObject::class);

config(['permission.cache.store' => 'array']);
app(PermissionRegistrar::class)->initializeCache();

$central = DB::connection('central');
$central->beginTransaction();
try {
    $suffix = bin2hex(random_bytes(8));
    $role = Role::create(['name' => 'step45-role-'.$suffix, 'guard_name' => 'web']);
    $throughRole = Permission::create(['name' => 'step45-through-role-'.$suffix, 'guard_name' => 'web']);
    $direct = Permission::create(['name' => 'step45-direct-'.$suffix, 'guard_name' => 'web']);
    $role->givePermissionTo($throughRole);

    $createdUser = User::factory()->create();
    $modelRestorer = new class
    {
        use SerializesAndRestoresModelIdentifiers;
    };
    $identifier = new ModelIdentifier($legacyUser, $createdUser->getKey(), [], 'central');
    $restored = $modelRestorer->restoreModel(unserialize(serialize($identifier)));
    Assert::assertSame(User::class, $restored::class);
    Assert::assertSame($createdUser->getKey(), $restored->getKey());
    Assert::assertSame('central', $restored->getConnectionName());

    $central->table('model_has_roles')->insert([
        'role_id' => $role->getKey(),
        'model_type' => $legacyUser,
        'model_id' => $createdUser->getKey(),
    ]);
    $central->table('model_has_permissions')->insert([
        'permission_id' => $direct->getKey(),
        'model_type' => $legacyUser,
        'model_id' => $createdUser->getKey(),
    ]);

    $user = User::query()->findOrFail($createdUser->getKey());
    Assert::assertTrue($user->hasRole($role));
    Assert::assertTrue($user->can($throughRole->name));
    Assert::assertFalse($user->hasDirectPermission($throughRole));
    Assert::assertTrue($user->can($direct->name));
    Assert::assertTrue($user->hasDirectPermission($direct));
} finally {
    $central->rollBack();
}

fwrite(STDOUT, "PASS: Core user, factories, historical authorization pivots, and legacy model restoration\n");
```

Run the following block in the same shell as the backup command. It snapshots the changed checkout into a fresh Compose project, runs the playground with the historical `AUTH_MODEL` override, and runs focused existing tests with the Core default. If the testing image is missing, first run `docker compose -f docker-compose.testing.yaml build app`. The block restores your original playground and removes the disposable project on exit. If interrupted before cleanup, restore the playground with `cp -p "$step45_backup" playground.php` if the backup still exists, and use the exact printed project name for `docker compose -p PROJECT -f docker-compose.testing.yaml down --volumes --remove-orphans`.

```bash
(
    set -euo pipefail
    step45_project="crownfalcon-step45-$(date +%s)-$$"
    compose() {
        docker compose -p "${step45_project:?}" -f docker-compose.testing.yaml "$@"
    }
    cleanup() {
        result=$?
        trap - EXIT
        cp -p "${step45_backup:?}" playground.php && rm -f "$step45_backup" || result=1
        compose down --volumes --remove-orphans || result=1
        exit "$result"
    }
    trap cleanup EXIT
    printf 'Disposable project: %s\n' "$step45_project"

    compose up -d --wait --wait-timeout 240 app nginx worker-central worker-tenant
    compose exec -T --user www-data -e 'AUTH_MODEL=App\Models\User' app php playground.php
    compose run --rm tests \
        env -u AUTH_MODEL php artisan test --compact --fail-on-skipped \
        plugins/islamdev/core/tests/Feature/Localization/CoreLocaleRequestsTest.php \
        plugins/islamdev/core/tests/Feature/Localization/LocalePresentationTest.php \
        plugins/islamdev/core/tests/Feature/Tenancy/CentralMigrationCompatibilityTest.php \
        plugins/islamdev/core/tests/Feature/Tenancy/Isolation/SessionIsolationTest.php \
        plugins/islamdev/core/tests/Feature/Tenancy/Platform/PlatformInfrastructureTest.php \
        plugins/islamdev/core/tests/Feature/Tenancy/Queues/QueuedJobCompatibilityTest.php
)
```

Expect the playground to print its PASS line and exit 0. Expect the focused tests to pass with zero skips. The HTTP tests exercise the existing central login and the queue tests still execute the archived payloads. The authorization check uses the raw historical discriminator in each pivot and distinct permission names, so a working direct grant cannot hide a broken role grant.

Run the full serial regression and infrastructure lifecycle checks from the repository root after the focused checks pass.

```bash
bash tests/Support/check-infrastructure.sh --skip-build
git diff --check
git status --short
```

Share the implementation diff including the new model and map changes, the playground output, focused and full test totals and skips, and cleanup results. If legacy restoration fails, check PSR-4 lookup for the old path. If authorization fails, check the exact `model_type` on both pivots and the model's morph class before considering any data change. Refresh cached configuration and restart long-lived application processes when deploying the accepted move through the normal deployment process. Step 46 adds permanent compatibility coverage after review of Step 45. Step 48 verifies tenant user records against the later tenant schema.
