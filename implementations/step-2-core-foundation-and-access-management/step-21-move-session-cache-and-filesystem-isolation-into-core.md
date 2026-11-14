# Step 21 — Move session, cache, and filesystem isolation into Core

Implement [Step 21 of the Core plan](../../docs/features/step-2-core-foundation-and-access-management/implementation.md#step-21--move-session-cache-and-filesystem-isolation-into-core). Step 20 and the Steps 19–20 pair were accepted on 2026-11-14 following review and developer-confirmed passing tests. Apply this guide manually and return the diff and verification results before starting Step 22.

Move the remaining custom isolation code and its existing application tests into Core. Preserve the global `context_lock()` signature, positive lifetime validation, key format, and cache-store selection. Preserve shared Livewire endpoint paths and names, session middleware ordering, and the `tenancy_tenant_id` snapshot memo and replay checks. The accepted Step 19 dedicated Livewire provider moves into Core in its existing registration slot.

The request guard and bootstrap recovery already belong to Core. Stancl's configured cache, Redis, filesystem, and database bootstrappers already supply the underlying isolation. Their configuration remains the deployment boundary, while the custom helper and Livewire integration gain Core ownership. The existing queue hooks stay with their Step 23 ownership move.

Installed versions were checked as Laravel 13.30.1, Livewire 4.4.3, Stancl Tenancy 3.10.1, Package Tools 1.93.3, Pest 5.1.3, and Pint 1.30.5. Boost documentation and the installed Livewire and Stancl middleware were consulted. [Livewire custom update routes](https://livewire.laravel.com/docs/4.x/installation#customizing-livewires-update-endpoint) · [Laravel service providers](https://laravel.com/docs/13.x/providers)

## 1. Prepare the move

Run from the repository root with the development app running. Clear generated configuration, route, and provider caches while the old classes still exist. Apply sections 2–5 together before resuming application work.

```bash
docker compose -f docker-compose.yaml exec -T app composer show --direct --no-interaction
docker compose -f docker-compose.yaml exec -T app php artisan config:clear --no-interaction
docker compose -f docker-compose.yaml exec -T app php artisan route:clear --no-interaction
docker compose -f docker-compose.yaml exec -T app php artisan clear-compiled --no-interaction
mkdir -p plugins/islamdev/core/src/Tenancy/Providers plugins/islamdev/core/tests/Feature/Tenancy/Isolation
```

All classes and test bodies below move from existing files. Create their destination files directly with the supplied contents and remove the old paths in section 5. The existing Core PSR-4 mappings and Pest feature discovery cover these destinations. Composer continues loading `app/helpers.php` through its existing `autoload.files` entry.

## 2. Move the context-lock implementation

The root helper file retains its existing `pr()` and `prd()` diagnostics. A single `require_once` delegates the tenancy helper to Core at the same Composer-load phase as today. Core's helper retains the `function_exists()` guard. This preserves availability before provider boot and prevents duplicate function definitions. The moved helper only defines the function at load time. It resolves tenancy and cache when called.

Create `plugins/islamdev/core/src/Tenancy/helpers.php` with the complete contents below.

```php
<?php

use Illuminate\Contracts\Cache\Lock;
use Illuminate\Support\Facades\Cache;

if (! function_exists('context_lock')) {
    function context_lock(string $name, int $seconds = 60): Lock
    {
        if ($seconds < 1) {
            throw new InvalidArgumentException('A context lock requires a positive lifetime.');
        }
        $context = tenancy()->initialized
            ? 'tenant:'.tenancy()->tenant->getTenantKey()
            : 'central';

        return Cache::lock(
            'context:'.$context.':'.$name,
            $seconds,
        );
    }
}
```

Replace `app/helpers.php` with the complete contents below.

```php
<?php

use Illuminate\Support\Facades\Log;
use Symfony\Component\VarDumper\Cloner\VarCloner;
use Symfony\Component\VarDumper\Dumper\CliDumper;

require_once __DIR__.'/../plugins/islamdev/core/src/Tenancy/helpers.php';

if (! function_exists('pr')) {
    /**
     * Log a readable value to laravel.log with its runtime type and call site, then return it unchanged.
     *
     * @template T
     *
     * @param  T  $value
     * @return T
     */
    function pr(mixed $value, ?string $t = null): mixed
    {
        $caller = debug_backtrace(DEBUG_BACKTRACE_IGNORE_ARGS, 1)[0];
        $title = $t ?? 'Debug value';
        $type = get_debug_type($value);
        $source = ($caller['file'] ?? 'unknown').':'.($caller['line'] ?? '?');

        $dumper = new CliDumper;
        $dumper->setColors(false);
        $output = $dumper->dump((new VarCloner)->cloneVar($value), true);
        $divider = str_repeat('─', 60);

        Log::channel('single')->info(sprintf(
            "\n%s\n[pr] %s\n%s\nType:   %s\nSource: %s\n\nValue:\n%s\n%s",
            $divider,
            $title,
            $divider,
            $type,
            $source,
            '    '.str_replace("\n", "\n    ", rtrim($output ?? '', "\r\n")),
            $divider,
        ));

        return $value;
    }
}

if (! function_exists('prd')) {
    /**
     * Dump a readable value to the console with its runtime type and call site, then return it unchanged.
     *
     * @template T
     *
     * @param  T  $value
     * @return T
     */
    function prd(mixed $value, ?string $t = null): mixed
    {
        $caller = debug_backtrace(DEBUG_BACKTRACE_IGNORE_ARGS, 1)[0];

        (new CliDumper)->dump((new VarCloner)->cloneVar([
            'Label' => $t ?? 'Debug value',
            'Type' => get_debug_type($value),
            'Source' => ($caller['file'] ?? 'unknown').':'.($caller['line'] ?? '?'),
            'Value' => $value,
        ]));

        return $value;
    }
}
```

## 3. Move the Livewire session and snapshot boundary

Use `IslamDev\Core\Tenancy\Providers\LivewireServiceProvider` in the same position after Core and before the Filament panel. Register it once through `bootstrap/providers.php`. Its existing callbacks register the shared routes and enforce the snapshot boundary. The Core request guard continues admitting only the two existing named shared endpoints on tenant hosts.

Create `plugins/islamdev/core/src/Tenancy/Http/Middleware/ScopeTenantLivewireSessions.php` with the complete contents below.

```php
<?php

namespace IslamDev\Core\Tenancy\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Stancl\Tenancy\Middleware\ScopeSessions;
use Symfony\Component\HttpFoundation\Response;

class ScopeTenantLivewireSessions
{
    public function handle(Request $request, Closure $next): Response
    {
        if (! tenancy()->initialized) {
            return $next($request);
        }

        return app(ScopeSessions::class)->handle($request, $next);
    }
}
```

Create `plugins/islamdev/core/src/Tenancy/Providers/LivewireServiceProvider.php` with the complete contents below.

```php
<?php

namespace IslamDev\Core\Tenancy\Providers;

use IslamDev\Core\Tenancy\Http\Middleware\ScopeTenantLivewireSessions;
use Illuminate\Routing\Route;
use Illuminate\Support\Facades\Route as Router;
use Illuminate\Support\ServiceProvider;
use Livewire\Component;
use Livewire\Livewire;
use Livewire\Mechanisms\HandleComponents\ComponentContext;

class LivewireServiceProvider extends ServiceProvider
{
    public function boot(): void
    {
        Livewire::setUpdateRoute(function (array $handle, string $path): Route {
            return Router::post($path, $handle)
                ->middleware(['web', ScopeTenantLivewireSessions::class])
                ->name('tenant-aware.livewire.update');
        });

        Livewire::setScriptRoute(function (array $handle, string $path): Route {
            return Router::get($path, $handle)
                ->name('tenant-aware.livewire.script');
        });

        Livewire::listen('dehydrate', function (Component $component, ComponentContext $context): void {
            $context->addMemo('tenancy_tenant_id', tenancy()->initialized
                ? (string) tenancy()->tenant->getTenantKey()
                : null);
        });

        Livewire::listen('snapshot-verified', function (array $snapshot): void {
            $tenantId = tenancy()->initialized ? (string) tenancy()->tenant->getTenantKey() : null;

            abort_unless(
                array_key_exists('tenancy_tenant_id', $snapshot['memo'])
                && $snapshot['memo']['tenancy_tenant_id'] === $tenantId,
                403,
            );
        });
    }
}
```

Replace `bootstrap/providers.php` with the complete contents below.

```php
<?php

use App\Providers\Filament\AdminPanelProvider;
use IslamDev\Core\Tenancy\Providers\LivewireServiceProvider;
use App\Providers\TenancyServiceProvider;
use IslamDev\Core\CoreServiceProvider;
use Spatie\Permission\PermissionServiceProvider;

return [
    CoreServiceProvider::class,
    LivewireServiceProvider::class,
    AdminPanelProvider::class,
    TenancyServiceProvider::class,
    PermissionServiceProvider::class,
];
```

Replace `bootstrap/app.php` with the complete contents below.

```php
<?php

use IslamDev\Core\Tenancy\Http\Middleware\ScopeTenantLivewireSessions;
use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;
use Illuminate\Http\Request;
use Illuminate\Routing\Middleware\SubstituteBindings;
use IslamDev\Core\Localization\Http\Middleware\SetLocale;
use IslamDev\Core\Tenancy\Http\Middleware\HandleTenantRequests;
use Stancl\Tenancy\Middleware\ScopeSessions;

return Application::configure(basePath: dirname(__DIR__))
    ->withRouting(
        commands: __DIR__.'/../routes/console.php',
        health: '/up',
        then: function (): void {
            if (app()->environment('testing')) {
                require __DIR__.'/../routes/testing.php';
            }
        }
    )
    ->withMiddleware(function (Middleware $middleware): void {
        $middleware->prepend(HandleTenantRequests::class);
        $middleware->web(append: [SetLocale::class]);
        // order of middleware ScopeSessions::class then ScopeTenantLivewireSessions::class then SetLocale::class then SubstituteBindings::class
        $middleware->prependToPriorityList(SubstituteBindings::class, SetLocale::class);
        $middleware->prependToPriorityList(SetLocale::class, ScopeSessions::class);
        $middleware->prependToPriorityList(SetLocale::class, ScopeTenantLivewireSessions::class);
    })
    ->withExceptions(function (Exceptions $exceptions): void {
        $exceptions->shouldRenderJsonWhen(
            fn (Request $request) => $request->is('api/*') || $request->expectsJson(),
        );
    })->create();
```

## 4. Relocate the existing isolation tests and shared probe

Move all four existing isolation feature tests and `StateProbe` into Core. Keep their existing setup, assertions, cleanup, and root `Tests\TestCase` parameter compatibility. Core's test case already extends that root test case and supplies the same tenant fixtures. The shared provisioning fixtures, root Nginx tooling, and worker helpers remain available to their current consumers.

Update all three localization test imports in the same change. `StateProbe` and `RequestProbe` now share the Core helper namespace, so the moved probe can refer to `RequestProbe` directly.

Create `plugins/islamdev/core/tests/Helpers/StateProbe.php` with the complete contents below.

```php
<?php

namespace IslamDev\Core\Tests\Helpers;

use App\Models\User;
use Filament\Facades\Filament;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Redis;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Facades\Session;
use Illuminate\Support\Facades\Storage;
use Illuminate\Testing\TestResponse;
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

Create `plugins/islamdev/core/tests/Feature/Tenancy/Isolation/CacheIsolationTest.php` with the complete contents below.

```php
<?php

use Illuminate\Support\Facades\Cache;
use IslamDev\Core\Tenancy\Models\Tenant;
use IslamDev\Core\Tests\Helpers\StateProbe;

it('isolates identical cache keys and preserves other caches and sessions when one tenant is cleared', function () {
    /* @var Tenant $a */
    $a = $this->tenantFixtures->create();
    /* @var Tenant $b */
    $b = $this->tenantFixtures->create();
    $probe = new StateProbe([$a, $b]);
    try {
        $contexts = [[null, 'central'], [$a, 'A'], [$b, 'B']];
        $cookies = [];
        foreach ($contexts as [$tenant, $value]) {
            $response = $probe->visit($this, $tenant, '/__step10/write', method: 'POST', data: ['value' => $value]);
            $response->assertOk()->assertJsonPath('cache', $value);
            $cookies[$value] = $probe->cookies($response);
        }

        $probe->visit($this, $a, '/__step10/clear', $cookies['A'], 'POST')->assertOk()->assertJsonPath('cache', null);

        foreach ($contexts as [$tenant, $value]) {
            $probe->visit($this, $tenant, cookies: $cookies[$value])->assertOk()
                ->assertJsonPath('cache', $value === 'A' ? null : $value)
                ->assertJsonPath('session', $value)
                ->assertJsonPath('file', $value);
        }
    } finally {
        $probe->cleanup();
    }
});

it('isolates the same logical lock across contexts and retains ownership through cache clearing', function () {
    $a = $this->tenantFixtures->create();
    $b = $this->tenantFixtures->create();
    $probe = new StateProbe([$a, $b]);
    $locks = [];
    try {
        foreach ([null, $a, $b] as $tenant) {
            $probe->within($tenant, function () use ($probe, &$locks): void {
                $lock = context_lock($probe->run, 120);
                $locks[] = $lock;
                expect($lock->get())->toBeTrue();
                expect(context_lock($probe->run, 120)->get())->toBeFalse();
                expect(context_lock($probe->run, 120)->release())->toBeFalse();
            });
        }
        $probe->within($a, function () use ($probe): void {
            Cache::flush();
            expect(context_lock($probe->run, 120)->get())->toBeFalse();
        });
        foreach ([null, $a, $b] as $index => $tenant) {
            expect($locks[$index]->release())->toBeTrue();
            $probe->within($tenant, function () use ($probe): void {
                expect(context_lock($probe->run)->get(fn (): string => 'acquired'))->toBe('acquired');
            });
        }
        $probe->assertRestored();
    } finally {
        foreach ($locks as $lock) {
            $lock->release();
        }
        $probe->cleanup();
    }
});

it('rejects a context lock without a bounded positive lifetime', function (int $seconds) {
    expect(fn () => context_lock('invalid-lifetime', $seconds))->toThrow(InvalidArgumentException::class);
})->with([0, -1]);
```

Create `plugins/islamdev/core/tests/Feature/Tenancy/Isolation/FilesystemIsolationTest.php` with the complete contents below.

```php
<?php

use Illuminate\Support\Facades\Storage;
use IslamDev\Core\Tests\Helpers\StateProbe;

it('isolates the same private filename while leaving public files shared', function () {
    $a = $this->tenantFixtures->create();
    $b = $this->tenantFixtures->create();
    $probe = new StateProbe([$a, $b]);
    $paths = [];
    $publicPath = Storage::disk('public')->path($probe->file);
    try {
        Storage::disk('public')->put($probe->file, 'shared');
        foreach ([[null, 'central'], [$a, 'A'], [$b, 'B']] as [$tenant, $value]) {
            $probe->within($tenant, function () use ($probe, $value, &$paths, $publicPath): void {
                expect(Storage::disk('local')->exists($probe->file))->toBeFalse();
                Storage::disk('local')->put($probe->file, $value);
                expect(Storage::disk('local')->getVisibility($probe->file))->toBe('private');
                $paths[] = Storage::disk('local')->path($probe->file);
                expect(Storage::disk('public')->path($probe->file))->toBe($publicPath);
                expect(Storage::disk('public')->get($probe->file))->toBe('shared');
            });
        }
        expect(array_unique($paths))->toHaveCount(3);
        foreach ($paths as $path) {
            expect(str_starts_with($path, public_path() . DIRECTORY_SEPARATOR))->toBeFalse();
        }
        $probe->within($a, fn() => Storage::disk('local')->put($probe->file, 'A changed'));
        foreach ([[null, 'central'], [$a, 'A changed'], [$b, 'B']] as [$tenant, $value]) {
            $probe->within($tenant, function () use ($probe, $value): void {
                expect(Storage::disk('local')->get($probe->file))->toBe($value);
            });
            foreach (['/storage/', '/tenancy/assets/'] as $prefix) {
                $probe->visit($this, $tenant, $prefix . $probe->file)->assertNotFound();
            }
        }
        $probe->within($a, fn() => Storage::disk('local')->delete($probe->file));
        $probe->within($b, function () use ($probe): void {
            expect(Storage::disk('local')->get($probe->file))->toBe('B');
        });
        expect(Storage::disk('local')->get($probe->file))->toBe('central');
        $probe->assertRestored();
    } finally {
        $probe->cleanup();
    }
});
```

Create `plugins/islamdev/core/tests/Feature/Tenancy/Isolation/SessionIsolationTest.php` with the complete contents below.

```php
<?php

use App\Models\User;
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

Create `plugins/islamdev/core/tests/Feature/Tenancy/Isolation/StateRecoveryTest.php` with the complete contents below.

```php
<?php

use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Exceptions;
use Illuminate\Support\Facades\Redis;
use IslamDev\Core\Tests\Helpers\RequestProbe;
use Stancl\Tenancy\Events\TenancyBootstrapped;
use IslamDev\Core\Tests\Helpers\StateProbe;

it('clears session and authenticated-user memory after a controller exception', function () {
    $a = $this->tenantFixtures->create();
    $b = $this->tenantFixtures->create();
    $probe = new StateProbe([$a, $b]);
    Exceptions::fake();
    try {
        $cookies = [];
        foreach ([[null, 'central'], [$a, 'A'], [$b, 'B']] as [$tenant, $value]) {
            $response = $probe->visit($this, $tenant, '/__step10/write', method: 'POST', data: ['value' => $value]);
            $response->assertOk();
            $cookies[$value] = $probe->cookies($response);
        }

        $probe->visit($this, $a, '/__step10/fail', $cookies['A'])->assertInternalServerError();
        Exceptions::assertReported(fn (RuntimeException $exception): bool => $exception->getMessage() === 'Intentional Step 10 request failure');

        foreach ([[$b, 'B'], [null, 'central'], [$a, 'A']] as [$tenant, $value]) {
            $probe->visit($this, $tenant, cookies: $cookies[$value])->assertOk()
                ->assertJsonPath('cache', $value)->assertJsonPath('session', $value)
                ->assertJsonPath('file', $value)->assertJsonPath('user', null);
        }
    } finally {
        $probe->cleanup();
    }
});

it('restores completed bootstrappers when Redis initialization fails and recovers on the next request', function () {
    $a = $this->tenantFixtures->create();
    $probe = new StateProbe([$a]);
    $originalPassword = config('database.redis.sessions.password');
    $originalRedis = app('redis');

    Exceptions::fake();

    try {
        $response = $probe->visit(
            $this,
            path: '/__step10/write',
            method: 'POST',
            data: ['value' => 'central'],
        );
        $response->assertOk();
        $cookies = $probe->cookies($response);

        config([
            'database.redis.sessions.password' => 'step10-intentionally-invalid',
        ]);
        app()->forgetInstance('redis');
        Redis::clearResolvedInstance('redis');

        try {
            $probe->visit($this, $a, checkRestored: false)
                ->assertInternalServerError();

            Exceptions::assertReported(RedisException::class);
            RequestProbe::assertCentral();
        } finally {
            config(['database.redis.sessions.password' => $originalPassword]);
            app()->instance('redis', $originalRedis);
            Redis::clearResolvedInstance('redis');
        }

        $probe->assertRestored();

        $probe->visit(
            $this,
            $a,
            '/__step10/write',
            method: 'POST',
            data: ['value' => 'recovered'],
        )
            ->assertOk()
            ->assertJsonPath('cache', 'recovered')
            ->assertJsonPath('file', 'recovered');

        $probe->visit($this, cookies: $cookies)
            ->assertOk()
            ->assertJsonPath('session', 'central')
            ->assertJsonPath('cache', 'central')
            ->assertJsonPath('file', 'central');
    } finally {
        config(['database.redis.sessions.password' => $originalPassword]);
        app()->instance('redis', $originalRedis);
        Redis::clearResolvedInstance('redis');

        $probe->cleanup();
    }
});
it('restores all state after a final bootstrap listener throws and allows another initialization', function () {
    $a = $this->tenantFixtures->create();
    $b = $this->tenantFixtures->create();
    $probe = new StateProbe([$a, $b]);
    $armed = true;
    Event::listen(TenancyBootstrapped::class, function () use (&$armed): void {
        if ($armed) {
            $armed = false;
            throw new RuntimeException('Intentional Step 10 bootstrap failure');
        }
    });
    Exceptions::fake();
    try {
        $probe->visit($this, $a)->assertInternalServerError();
        Exceptions::assertReported(fn (RuntimeException $exception): bool => $exception->getMessage() === 'Intentional Step 10 bootstrap failure');
        expect($armed)->toBeFalse();
        foreach ([$b, $a, null] as $tenant) {
            $probe->visit($this, $tenant, '/__step10/write', method: 'POST', data: ['value' => 'healthy'])
                ->assertOk()->assertJsonPath('cache', 'healthy')->assertJsonPath('session', 'healthy')
                ->assertJsonPath('file', 'healthy')->assertJsonPath('user', null);
        }
    } finally {
        $armed = false;
        $probe->cleanup();
    }
});
```

Replace `plugins/islamdev/core/tests/Feature/Localization/CoreLocaleRequestsTest.php` with the complete contents below.

```php
<?php

namespace IslamDev\Core\Tests\Feature\Localization;

use App\Models\User;
use DOMDocument;
use DOMXPath;
use Illuminate\Database\Events\QueryExecuted;
use Illuminate\Support\Facades\DB;
use Illuminate\Testing\TestResponse;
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

Replace `plugins/islamdev/core/tests/Feature/Localization/LocaleLifecycleTest.php` with the complete contents below.

```php
<?php

namespace IslamDev\Core\Tests\Feature\Localization;

use Illuminate\Contracts\Debug\ExceptionHandler;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Exceptions;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Route;
use IslamDev\Core\Localization\Services\LocaleContext;
use IslamDev\Core\Tests\Helpers\LocaleLifecycleProbeJob;
use IslamDev\Core\Tests\Helpers\RequestProbe;
use RuntimeException;
use Stancl\Tenancy\Middleware\ScopeSessions;
use Symfony\Component\Process\Process;
use IslamDev\Core\Tests\Helpers\StateProbe;

function step12AssertNeutral(): void
{
    expect(app()->getLocale())->toBe('en');
    expect(config('app.locale'))->toBe('en');
    expect(app('translator')->getLocale())->toBe('en');
    RequestProbe::assertCentral();
}

it('retains its boot default and restores nested localized output including exceptions', function (): void {
    $locales = app(LocaleContext::class);

    try {
        app()->setLocale('ar');
        expect($locales->defaultLocale())->toBe('en');
        expect($locales->scopeDefault())->toBe('en');
        $result = $locales->run('en', function () use ($locales): string {
            try {
                $locales->run('ar', function (): never {
                    expect(__('core::messages.saved'))->toBe('تم حفظ التغييرات بنجاح.');
                    throw new RuntimeException('nested-step12');
                });
            } catch (RuntimeException $exception) {
                expect($exception->getMessage())->toBe('nested-step12');
                expect(app()->getLocale())->toBe('en');
            }

            return __('core::messages.saved');
        });
        expect($result)->toBe('Changes saved successfully.');
        expect(app()->getLocale())->toBe('ar');
        expect(app('translator')->getLocale())->toBe('ar');
    } finally {
        $locales->reset();
    }
    step12AssertNeutral();
});

it('restores third-locale output and validates stale explicit values against the current registry', function (): void {
    $locales = app(LocaleContext::class);
    $original = config('app.supported_locales');
    $registry = $original;
    $registry['pt_BR'] = ['label' => 'Portuguese (Brazil)', 'native' => 'Português (Brasil)', 'rtl' => false];
    config(['app.supported_locales' => $registry]);
    app('translator')->addPath(base_path('plugins/islamdev/core/tests/Fixtures/Localization/lang'));

    try {
        expect($locales->run('pt_BR', fn (): string => __('core::messages.welcome', ['application' => 'CrownFalcon'])))
            ->toBe('Olá, CrownFalcon.');
        step12AssertNeutral();
        config(['app.supported_locales' => $original]);
        expect($locales->run('pt_BR', fn (): string => __('core::messages.saved')))
            ->toBe('Changes saved successfully.');
        expect($locales->run('zz', fn (): string => __('core::messages.saved'), 'ar'))
            ->toBe('تم حفظ التغييرات بنجاح.');
        step12AssertNeutral();
    } finally {
        config(['app.supported_locales' => $original]);
        $locales->reset();
    }
});

it('renders A then B then platform in one application without resetting locale between requests', function (): void {
    $a = $this->tenantFixtures->create();
    $b = $this->tenantFixtures->create();
    $probe = new StateProbe([$a, $b]);

    try {
        $first = $probe->visit($this, $a, '/test/locale?lang=ar');
        $first->assertOk()->assertViewHas('resolvedLocale', 'ar')->assertSee('مرحبًا بك في CrownFalcon.');
        $cookies = $probe->cookies($first);
        step12AssertNeutral();
        $probe->visit($this, $b, '/test/locale')
            ->assertOk()->assertViewHas('resolvedLocale', 'en')->assertSee('Welcome to CrownFalcon.');
        step12AssertNeutral();
        $probe->visit($this, path: '/test/locale')
            ->assertOk()->assertViewHas('resolvedLocale', 'en')->assertSee('Welcome to CrownFalcon.');
        step12AssertNeutral();
        $probe->visit($this, $a, '/test/locale', $cookies)
            ->assertOk()->assertViewHas('resolvedLocale', 'ar');
        step12AssertNeutral();
    } finally {
        $probe->cleanup();
    }
});

it('renders a localized exception before restoring state and handles the next request normally', function (): void {
    $tenant = $this->tenantFixtures->create();
    $probe = new StateProbe([$tenant]);
    Route::domain('{tenant}.'.config('domains.platform'))->middleware(['web', ScopeSessions::class])
        ->get('/test/locale-step12-error', function (): never {
            throw new RuntimeException('step12-http-error');
        });
    app(ExceptionHandler::class)->renderable(function (RuntimeException $exception) {
        if ($exception->getMessage() === 'step12-http-error') {
            return response(__('core::messages.saved'), 500);
        }

        return null;
    });
    Exceptions::fake();

    try {
        $probe->visit($this, $tenant, '/test/locale-step12-error?lang=ar')
            ->assertInternalServerError()->assertSee('تم حفظ التغييرات بنجاح.');
        Exceptions::assertReported(fn (RuntimeException $exception): bool => $exception->getMessage() === 'step12-http-error');
        step12AssertNeutral();
        $probe->visit($this, path: '/test/locale')->assertOk()->assertSee('Welcome to CrownFalcon.');
        step12AssertNeutral();
    } finally {
        $probe->cleanup();
    }
});

it('restores the default after early host rejection and failed tenant initialization', function (): void {
    $tenant = $this->tenantFixtures->create();
    $password = $tenant->tenancy_db_password;
    Exceptions::fake();

    try {
        app()->setLocale('ar');
        $this->get('http://invalid.nested.'.config('domains.platform').'/test/locale')->assertNotFound();
        step12AssertNeutral();
        DB::connection('central')->table('tenants')->where('id', $tenant->id)
            ->update(['tenancy_db_password' => 'step12-invalid-password']);
        app()->setLocale('ar');
        $this->getJson(RequestProbe::url('/test/locale', $tenant))->assertInternalServerError();
        step12AssertNeutral();
    } finally {
        DB::connection('central')->table('tenants')->where('id', $tenant->id)
            ->update(['tenancy_db_password' => $password]);
    }
});

it('restores locale across tenant central and failed jobs in one real reused worker', function (string $default): void {
    $a = $this->tenantFixtures->create();
    $b = $this->tenantFixtures->create();
    $run = 'locale12_'.bin2hex(random_bytes(6));
    $journal = '/work/'.$run.'.jsonl';
    $process = null;
    $originalRegistry = config('app.supported_locales');
    $registry = $originalRegistry;
    $registry['pt_BR'] = ['label' => 'Portuguese (Brazil)', 'native' => 'Português (Brasil)', 'rtl' => false];
    config(['app.supported_locales' => $registry]);
    $neutralMessage = $default === 'en' ? 'Welcome to CrownFalcon.' : 'مرحبًا بك في CrownFalcon.';

    try {
        expect(Queue::connection('central')->size($run))->toBe(0);
        $cases = [
            [$a, 'tenant', 'ar', false],
            [$b, 'tenant', 'en', false],
            [$a, 'central', null, false],
            [$b, 'tenant', 'pt_BR', false],
            [$a, 'tenant', 'ar', true],
            [null, 'central', null, false],
        ];
        foreach ($cases as $index => [$tenant, $connection, $recipient, $fail]) {
            tenancy()->end();
            if ($tenant !== null) {
                tenancy()->initialize($tenant);
            }
            app()->setLocale($default === 'en' ? 'ar' : 'en');
            Queue::connection($connection)->push(new LocaleLifecycleProbeJob(
                $run,
                $index + 1,
                $connection === 'central' ? null : $tenant?->id,
                $recipient,
                $fail,
            ), '', $run);
        }
        tenancy()->end();
        app(LocaleContext::class)->reset();
        $process = new Process([
            PHP_BINARY,
            base_path('plugins/islamdev/core/tests/Helpers/locale-worker.php'),
            $run,
            '6',
            'enabled',
        ], base_path(), ['APP_LOCALE' => $default, 'APP_FALLBACK_LOCALE' => $default], timeout: 60);
        $process->mustRun();
        $this->assertFileExists($journal);
        $rows = array_map(
            static fn (string $line): array => json_decode($line, true, 512, JSON_THROW_ON_ERROR),
            file($journal, FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES)
        );
        expect($rows)->toHaveCount(18);
        expect(array_unique(array_column($rows, 'pid')))->toHaveCount(1);
        $outputs = array_values(array_filter($rows, static fn (array $row): bool => $row['type'] === 'output'));
        $callbacks = array_values(array_filter($rows, static fn (array $row): bool => $row['type'] === 'callback-restored'));
        $attempts = array_values(array_filter($rows, static fn (array $row): bool => $row['type'] === 'attempt'));
        expect(array_column($outputs, 'sequence'))->toBe([1, 2, 3, 4, 5, 6]);
        expect(array_column($outputs, 'tenant'))->toBe([$a->id, $b->id, null, $b->id, $a->id, null]);
        expect(array_column($outputs, 'database'))->toBe([
            $a->tenancy_db_name,
            $b->tenancy_db_name,
            config('database.connections.central.database'),
            $b->tenancy_db_name,
            $a->tenancy_db_name,
            config('database.connections.central.database'),
        ]);
        expect(array_column($outputs, 'active'))->toBe(['ar', 'en', $default, 'pt_BR', 'ar', $default]);
        expect(array_column($outputs, 'message'))->toBe([
            'مرحبًا بك في CrownFalcon.',
            'Welcome to CrownFalcon.',
            $neutralMessage,
            'Olá, CrownFalcon.',
            'مرحبًا بك في CrownFalcon.',
            $neutralMessage,
        ]);
        expect(array_column($outputs, 'before'))->toBe(array_fill(0, 6, $default));
        expect(array_column($callbacks, 'locale'))->toBe(array_fill(0, 6, $default));
        expect(array_column($attempts, 'exception'))->toBe([null, null, null, null, 'Intentional locale lifecycle failure.', null]);
        foreach ($attempts as $attempt) {
            expect($attempt['locale'])->toBe($default);
            expect($attempt['config'])->toBe($default);
            expect($attempt['translator'])->toBe($default);
            expect($attempt['central'])->toBeTrue();
            expect($attempt['message'])->toBe($neutralMessage);
        }
        expect(DB::connection('central')->table('failed_jobs')->where('queue', $run)->count())->toBe(1);
    } finally {
        if ($process !== null && $process->isRunning()) {
            $process->stop(1);
        }
        tenancy()->end();
        config(['app.supported_locales' => $originalRegistry]);
        app(LocaleContext::class)->reset();
        try {
            Queue::connection('central')->clear($run);
            DB::connection('central')->table('failed_jobs')->where('queue', $run)->delete();
        } finally {
            if (is_file($journal)) {
                unlink($journal);
            }
        }
    }
})->with(['English baseline' => 'en', 'Arabic baseline' => 'ar']);

it('revalidates a queued recipient after its locale was disabled before worker execution', function (): void {
    $tenant = $this->tenantFixtures->create();
    $run = 'locale12_'.bin2hex(random_bytes(6));
    $journal = '/work/'.$run.'.jsonl';
    $original = config('app.supported_locales');
    $registry = $original;
    $registry['pt_BR'] = ['label' => 'Portuguese (Brazil)', 'native' => 'Português (Brasil)', 'rtl' => false];
    config(['app.supported_locales' => $registry]);
    $process = null;

    try {
        tenancy()->initialize($tenant);
        Queue::connection('tenant')->push(new LocaleLifecycleProbeJob($run, 1, $tenant->id, 'pt_BR'), '', $run);
        tenancy()->end();
        config(['app.supported_locales' => $original]);
        $process = new Process([
            PHP_BINARY,
            base_path('plugins/islamdev/core/tests/Helpers/locale-worker.php'),
            $run,
            '1',
            'disabled',
        ], base_path(), ['APP_LOCALE' => 'en', 'APP_FALLBACK_LOCALE' => 'en'], timeout: 60);
        $process->mustRun();
        $this->assertFileExists($journal);
        $rows = array_map(
            static fn (string $line): array => json_decode($line, true, 512, JSON_THROW_ON_ERROR),
            file($journal, FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES)
        );
        expect($rows)->toHaveCount(3);
        expect($rows[0]['active'])->toBe('en');
        expect($rows[0]['message'])->toBe('Welcome to CrownFalcon.');
        expect($rows[1]['locale'])->toBe('en');
        expect($rows[2]['locale'])->toBe('en');
        expect($rows[2]['translator'])->toBe('en');
        expect($rows[2]['central'])->toBeTrue();
        expect($rows[2]['exception'])->toBeNull();
    } finally {
        if ($process !== null && $process->isRunning()) {
            $process->stop(1);
        }
        tenancy()->end();
        config(['app.supported_locales' => $original]);
        app(LocaleContext::class)->reset();
        try {
            Queue::connection('central')->clear($run);
            DB::connection('central')->table('failed_jobs')->where('queue', $run)->delete();
        } finally {
            if (is_file($journal)) {
                unlink($journal);
            }
        }
    }
});
```

Replace `plugins/islamdev/core/tests/Feature/Localization/LocalePresentationTest.php` with the complete contents below.

```php
<?php

namespace IslamDev\Core\Tests\Feature\Localization;

use App\Models\User;
use Carbon\Carbon;
use DateTimeInterface;
use DOMDocument;
use DOMElement;
use DOMXPath;
use InvalidArgumentException;
use IslamDev\Core\Localization\Services\LocaleContext;
use IslamDev\Core\Localization\Services\LocalePresentation;
use IslamDev\Core\Tests\Helpers\RequestProbe;
use RuntimeException;
use IslamDev\Core\Tests\Helpers\StateProbe;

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

## 5. Remove the superseded files and format

Delete only these source paths after their replacement files and consumer updates are saved. The four test files have moved to Core with their assertions intact.

```bash
rm -- \
  app/Http/Middleware/ScopeTenantLivewireSessions.php \
  app/Providers/LivewireServiceProvider.php \
  tests/Support/StateProbe.php \
  tests/Feature/TenantInfrastructure/Isolation/CacheIsolationTest.php \
  tests/Feature/TenantInfrastructure/Isolation/FilesystemIsolationTest.php \
  tests/Feature/TenantInfrastructure/Isolation/SessionIsolationTest.php \
  tests/Feature/TenantInfrastructure/Isolation/StateRecoveryTest.php

docker compose -f docker-compose.yaml exec -T app vendor/bin/pint --dirty --format agent
git diff --check
```

Run this targeted reference search. Exit status 1 with no output means the superseded class references are gone. Search errors or remaining references need correction before verification.

```bash
rg -n 'App\\Http\\Middleware\\ScopeTenantLivewireSessions\b|App\\Providers\\LivewireServiceProvider\b|Tests\\Support\\StateProbe\b' \
  app bootstrap/app.php bootstrap/providers.php config routes tests plugins/islamdev/core \
  -g '*.php'
```

## 6. Verify the move

Run from the repository root. Existing tests cover session cookies and replay, cache keys and locks, private files, authentication-memory cleanup, partial initialization failure, and actual Livewire snapshot replay. Step 20 adds package-route cache coverage. Use those checks now. Step 22 supplies additional permanent coverage after review of this implementation.

A fresh Compose project is required because the testing app copies source over its shared volume and a reused copy can retain deleted files. The following script uses only the isolated testing Compose file, preserves failed volumes for diagnosis, and removes its disposable volumes after success. It builds assets for Nginx and real home rendering. All tests run serially.

```bash
bash <<'BASH'
set -euo pipefail
npm ci
npm run build
step21_project="crownfalcon-step21-$(date +%s)-$$"
compose() {
    docker compose -p "${step21_project:?}" -f docker-compose.testing.yaml "$@"
}
cleanup() {
    result=$?
    trap - EXIT
    if [[ $result -eq 0 ]]; then
        compose down --volumes --remove-orphans
    else
        compose down --remove-orphans || true
        printf 'Retained test project %s. After diagnosis, remove its volumes with:\n' "$step21_project" >&2
        printf 'docker compose -p %s -f docker-compose.testing.yaml down --volumes --remove-orphans\n' "$step21_project" >&2
    fi
    exit "$result"
}
trap cleanup EXIT
printf 'Disposable test project %s\n' "$step21_project"
compose config --quiet
compose up --build -d --wait --wait-timeout 240 app nginx worker-central worker-tenant

compose run --rm tests vendor/bin/pest --compact --fail-on-skipped \
    plugins/islamdev/core/tests/Feature/Tenancy/Isolation

compose run --rm tests vendor/bin/pest --compact --fail-on-skipped \
    --filter='TenantLivewireRoutingTest|CoreRoutingBoundariesTest|CoreLocaleRequestsTest|LocaleLifecycleTest|LocalePresentationTest|NginxBoundaryTest'

compose run --rm tests php artisan test --compact --fail-on-skipped
BASH
```

Expected results:

- The relocated isolation suite passes from its Core directory. Identical keys, session IDs, and file names remain isolated across A, B, and platform context. Clearing tenant A's cache preserves other contexts and session storage. Context locks retain ownership and continue rejecting non-positive lifetimes.
- Foreign session ownership and cross-context Livewire snapshot replay remain forbidden. Both shared Livewire endpoints retain their existing route names. Central and tenant Livewire updates execute in the intended database, including the real Nginx checks.
- Controller and partial-bootstrap failures restore central database, session, authentication, cache, filesystem, Redis-prefix, and locale state as covered by the existing tests. Subsequent healthy requests succeed.
- Localization regressions and cached/uncached Core routing checks pass with the moved helpers and provider. The full serial suite passes without skipped tests.

If a command fails, keep its output and inspect the retained testing project. Stop its services before deleting the retained volumes with the printed cleanup command. Correct the implementation and rerun the relevant focused check, then the full suite. The guide uses the existing tests and does not require a temporary playground probe.

## 7. Review handoff

Send the full diff, including the newly created files and removal of the old paths, the focused isolation results, the Livewire/localization/routing/Nginx regression results, and the full-suite test and assertion totals. Confirm the skip count, formatting, whitespace check, and disposable-project cleanup. Passing results are required before requesting the Step 22 test guide. Completion of this implementation leaves the Steps 21–22 pair open until Step 22 is reviewed and verified.
