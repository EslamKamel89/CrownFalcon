# Step 10 — Cache, Session, and Private-File Isolation Tests

Implement manually from the repository root. Scope: [Step 10](../../docs/features/tenant-infrastructure/implementation.md#step-10--cache-session-and-private-file-isolation-tests). This file does not mark the step complete.

Keep the Step 7 test stack, inherited main `.env`, existing tenant fixtures, and real Stancl bootstrappers. No new dependencies, tenant login, Vite changes, or web-server stack. Real Nginx and compiled-asset HTTP checks remain in Step 12.

One implementation gap needs a small correction: Stancl 3.10.1 tags ordinary cache entries, but Laravel 13.30.1 forwards atomic lock calls to the Redis store without tagging their names. Add the explicit context-aware lock helper below; use it for tenant-sensitive locks. Bare `Cache::lock()` remains appropriate only for intentionally global locks. Do not replace Stancl's cache bootstrapper or add more Redis-prefixed connections.

## 1. Add and test context-aware locks

Append the following complete block to `app/helpers.php`, after the existing `pr()` definition. Do not add another `<?php` tag. This file is already registered in Composer's `autoload.files`.

```php
if (! function_exists('context_lock')) {
    function context_lock(string $name, int $seconds = 60): \Illuminate\Contracts\Cache\Lock
    {
        if ($seconds < 1) {
            throw new \InvalidArgumentException('A context lock requires a positive lifetime.');
        }

        $context = tenancy()->initialized
            ? 'tenant:'.tenancy()->tenant->getTenantKey()
            : 'central';

        return \Illuminate\Support\Facades\Cache::lock(
            'context:'.$context.':'.$name,
            $seconds,
        );
    }
}
```

Create the tests with the existing app container:

```bash
docker compose exec app php artisan make:test TenantInfrastructure/Isolation/CacheIsolationTest --pest --no-interaction
docker compose exec app php artisan make:test TenantInfrastructure/Isolation/SessionIsolationTest --pest --no-interaction
docker compose exec app php artisan make:test TenantInfrastructure/Isolation/FilesystemIsolationTest --pest --no-interaction
docker compose exec app php artisan make:test TenantInfrastructure/Isolation/StateRecoveryTest --pest --no-interaction
```

Create `tests/Support/StateProbe.php` with these complete contents. The routes exist only in the current test application. Cookies are passed unchanged through Laravel's real cookie decryption and session middleware. All resources belong to the current test; cleanup never flushes central Redis databases.

```php
<?php

namespace Tests\Support;

use App\Models\Tenant;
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
use PHPUnit\Framework\Assert;
use Stancl\Tenancy\Middleware\ScopeSessions;
use Tests\TestCase;

final class StateProbe
{
    public readonly string $run;

    public readonly string $file;

    private array $sessions = [];

    private array $baseline;

    /** @param array<Tenant> $tenants */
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

    /** @param array<string, string> $cookies
     *  @param array<string, mixed> $data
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
        Assert::assertNotInstanceOf(\Stancl\Tenancy\CacheManager::class, app('cache'));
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

Replace `tests/Feature/TenantInfrastructure/Isolation/CacheIsolationTest.php` completely:

```php
<?php

use Tests\Support\StateProbe;

it('isolates identical cache keys and preserves other caches and sessions when one tenant is cleared', function () {
    $a = $this->tenantFixtures->create();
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
            \Illuminate\Support\Facades\Cache::flush();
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

Run this first checkpoint before continuing:

```bash
docker compose -f docker-compose.testing.yaml run --rm tests vendor/bin/pest tests/Feature/TenantInfrastructure/Isolation/CacheIsolationTest.php --compact
```

Expected: cache and lock tests pass using real Redis. No other tenant or platform session is erased by the tenant cache clear.

## 2. Test sessions and platform authentication

Replace `tests/Feature/TenantInfrastructure/Isolation/SessionIsolationTest.php` completely:

```php
<?php

use App\Models\User;
use Tests\Support\StateProbe;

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
        $probe->visit($this, path: '/__step10/login', cookies: $guestCookies, method: 'POST',
            data: ['email' => $user->email, 'password' => 'wrong'])->assertUnprocessable();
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

The login probe uses the real panel guard and Redis session lifecycle; it does not test Filament's form rendering or credential-validation UI. The real panel and logout endpoint are exercised. The brief `app.env` change reproduces the panel's existing local-only access policy; environment variables, the test guard, and isolated service targets remain unchanged. Restore it before cleanup. CSRF is bypassed by Laravel's ordinary test mode, not claimed as covered here.

```bash
docker compose -f docker-compose.testing.yaml run --rm tests vendor/bin/pest tests/Feature/TenantInfrastructure/Isolation/SessionIsolationTest.php --compact
```

Expected: host-only encrypted cookies, session ID isolation, session-owner rejection, authentication cleanup, and logout invalidation pass.

## 3. Test private storage and shared public storage

Replace `tests/Feature/TenantInfrastructure/Isolation/FilesystemIsolationTest.php` completely:

```php
<?php

use Illuminate\Support\Facades\Storage;
use Tests\Support\StateProbe;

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
            expect(str_starts_with($path, public_path().DIRECTORY_SEPARATOR))->toBeFalse();
        }
        $probe->within($a, fn () => Storage::disk('local')->put($probe->file, 'A changed'));
        foreach ([[null, 'central'], [$a, 'A changed'], [$b, 'B']] as [$tenant, $value]) {
            $probe->within($tenant, function () use ($probe, $value): void {
                expect(Storage::disk('local')->get($probe->file))->toBe($value);
            });
            foreach (['/storage/', '/tenancy/assets/'] as $prefix) {
                $probe->visit($this, $tenant, $prefix.$probe->file)->assertNotFound();
            }
        }
        $probe->within($a, fn () => Storage::disk('local')->delete($probe->file));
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

These HTTP assertions test Laravel's absence of public file-serving routes. Actual Nginx file access and compiled asset delivery remain Step 12 checks; an in-process 404 does not prove web-server protection.

```bash
docker compose -f docker-compose.testing.yaml run --rm tests vendor/bin/pest tests/Feature/TenantInfrastructure/Isolation/FilesystemIsolationTest.php --compact
```

## 4. Test failed requests and partial initialization

Replace `tests/Feature/TenantInfrastructure/Isolation/StateRecoveryTest.php` completely:

```php
<?php

use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Exceptions;
use Illuminate\Support\Facades\Redis;
use Stancl\Tenancy\Events\TenancyBootstrapped;
use Tests\Support\StateProbe;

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
    $original = config('database.redis.sessions.password');
    Exceptions::fake();
    try {
        $response = $probe->visit($this, path: '/__step10/write', method: 'POST', data: ['value' => 'central']);
        $response->assertOk();
        $cookies = $probe->cookies($response);
        config(['database.redis.sessions.password' => 'step10-intentionally-invalid']);
        Redis::purge('sessions');
        try {
            $probe->visit($this, $a, checkRestored: false)->assertInternalServerError();
            Exceptions::assertReported(\RedisException::class);
            \Tests\Support\RequestProbe::assertCentral();
        } finally {
            config(['database.redis.sessions.password' => $original]);
            Redis::purge('sessions');
        }
        $probe->assertRestored();
        $probe->visit($this, $a, '/__step10/write', method: 'POST', data: ['value' => 'recovered'])->assertOk()
            ->assertJsonPath('cache', 'recovered')->assertJsonPath('file', 'recovered');
        $probe->visit($this, cookies: $cookies)->assertOk()->assertJsonPath('session', 'central')
            ->assertJsonPath('cache', 'central')->assertJsonPath('file', 'central');
    } finally {
        config(['database.redis.sessions.password' => $original]);
        Redis::purge('sessions');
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

The Redis failure changes only the isolated test session connection's password, then purges and restores that connection. Real package bootstrappers and event listeners remain enabled. The last test adds a one-shot failing listener; the application is discarded by the existing test lifecycle.

```bash
docker compose -f docker-compose.testing.yaml run --rm tests vendor/bin/pest tests/Feature/TenantInfrastructure/Isolation/StateRecoveryTest.php --compact
```

Expected: intentional failures produce 500 responses, are reported, restore central state, and do not prevent subsequent healthy requests.

## 5. Format and run the regression checks

Run from the host. The test entrypoint copies current source for each run; no app rebuild or development cache flush is needed for these PHP-only changes.

```bash
docker compose exec app vendor/bin/pint --dirty --format agent
docker compose -f docker-compose.testing.yaml run --rm tests vendor/bin/pest tests/Feature/TenantInfrastructure/Isolation --compact
docker compose -f docker-compose.testing.yaml run --rm tests vendor/bin/pest tests/Feature/TenantInfrastructure/Isolation --compact
docker compose -f docker-compose.testing.yaml run --rm tests artisan test --compact
```

Expected: the new tests pass twice and the full suite passes. The explicitly deferred Nginx test may remain skipped; no Step 10 test should skip. Do not switch to array cache/sessions, fake Storage, disable tenancy middleware, or override inherited behavior to make these checks pass. Report the failing assertion if the inherited configuration is incompatible.

After verification, stop only the disposable test stack:

```bash
docker compose -f docker-compose.testing.yaml down --volumes
```

This removes test containers and attached test volumes, not development volumes. Interrupted runs can leave test resources until this reset. Do not run this command against the development Compose file.

## Completion handoff

Send the complete diff and focused/full-suite results. Confirm:

- Identical cache keys, session IDs, and private filenames remain isolated across central, A, and B.
- Context locks exclude a competing owner in the same context while allowing the same logical name in other contexts; tenant cache clearing does not release held locks.
- Clearing one tenant's cache preserves other caches, files, and all sessions.
- Cookie replay cannot retrieve another context's session; the actual tenant route rejects a mismatched session owner.
- Platform authentication persists through real Redis cookies, does not leak between requests, and is invalidated by panel logout.
- Private storage stays outside the public directory, public storage stays shared, and Laravel exposes no private-file route.
- Controller and bootstrap failures restore state and allow subsequent requests.

Step 12 still owns real Nginx and compiled asset tests. Step 11 is not generated by this file.

References checked against installed Laravel 13.30.1 and Stancl Tenancy 3.10.1: [Stancl bootstrappers](https://tenancyforlaravel.com/docs/v3/tenancy-bootstrappers/), [session scoping](https://tenancyforlaravel.com/docs/v3/session-scoping/), [Laravel cache locks](https://laravel.com/docs/13.x/cache#atomic-locks), and [HTTP testing](https://laravel.com/docs/13.x/http-tests). Lock forwarding and session cleanup behavior were also checked in the installed package source.
