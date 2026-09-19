# Step 5 — Isolate cache, sessions, and private files

Implements [Step 5](../../docs/features/tenant-infrastructure/implementation.md#step-5--isolate-cache-sessions-and-files). Apply manually, in order. Run host commands from the repository root. Steps 1–4 must already pass.

Use Stancl 3.10's cache tags, Redis prefixes, filesystem bootstrapper, and `ScopeSessions`. Keep shared compiled assets, the shared User model, plaintext credentials, and database-backed queues. No tenant login, workers, or business tables are added.

Two small additions support existing requirements: discard in-memory session/auth state between requests, and avoid reverting bootstrappers that never completed when initialization fails. All isolation itself stays in Stancl's bootstrappers.

## 1. Start Redis and verify it first

In `docker-compose.yaml`, insert this service immediately before `nginx:` at the same indentation:

```yaml
    redis:
        image: redis:7.4.11-alpine
        command: ["redis-server", "--appendonly", "yes", "--appendfsync", "everysec"]
        volumes:
            - redis_data:/data
        healthcheck:
            test: ["CMD", "redis-cli", "ping"]
            interval: 5s
            timeout: 3s
            retries: 20
        networks:
            - application
```

Replace the final top-level `volumes` block with:

```yaml
volumes:
    postgres_data:
    redis_data:
```

Run:

```bash
docker compose up -d redis
docker compose exec redis redis-cli ping
```

Expected: `PONG`. Redis has persistent storage and no host-published port. The PHP image already includes PhpRedis; no dependency installation is required.

## 2. Configure separate storage connections

### Compose application settings

Inside `services.app.environment`, replace:

```yaml
            CACHE_STORE: database
            SESSION_DRIVER: database
            QUEUE_CONNECTION: database
```

with:

```yaml
            CACHE_STORE: redis
            SESSION_DRIVER: redis
            SESSION_CONNECTION: sessions
            SESSION_STORE: sessions
            SESSION_DOMAIN: "null"
            REDIS_CLIENT: phpredis
            REDIS_HOST: redis
            REDIS_PORT: "6379"
            QUEUE_CONNECTION: database
```

Replace the app's `depends_on` block with:

```yaml
        depends_on:
            postgres:
                condition: service_healthy
            redis:
                condition: service_healthy
```

In **both** `.env` and `.env.example`, update existing keys or add missing keys to these values, once per key. Preserve all other values, especially `APP_KEY` and PostgreSQL credentials:

```dotenv
CACHE_STORE=redis
SESSION_DRIVER=redis
SESSION_CONNECTION=sessions
SESSION_STORE=sessions
SESSION_DOMAIN=null
SESSION_SECURE_COOKIE=false
REDIS_CLIENT=phpredis
REDIS_HOST=redis
REDIS_PORT=6379
REDIS_PASSWORD=null
QUEUE_CONNECTION=database
```

### Redis connections

In `config/database.php`, replace the entire final `'redis' => [...]` entry, from its opening key through its matching closing `],`, with:

```php
    'redis' => [
        'client' => env('REDIS_CLIENT', 'phpredis'),

        'options' => [
            'prefix' => 'crownfalcon:',
            'persistent' => false,
        ],

        'default' => [
            'host' => env('REDIS_HOST', 'redis'),
            'password' => env('REDIS_PASSWORD'),
            'port' => env('REDIS_PORT', 6379),
            'database' => 0,
        ],

        'cache' => [
            'host' => env('REDIS_HOST', 'redis'),
            'password' => env('REDIS_PASSWORD'),
            'port' => env('REDIS_PORT', 6379),
            'database' => 1,
        ],

        'sessions' => [
            'host' => env('REDIS_HOST', 'redis'),
            'password' => env('REDIS_PASSWORD'),
            'port' => env('REDIS_PORT', 6379),
            'database' => 2,
        ],

        'queue' => [
            'host' => env('REDIS_HOST', 'redis'),
            'password' => env('REDIS_PASSWORD'),
            'port' => env('REDIS_PORT', 6379),
            'database' => 3,
        ],
    ],
```

Keep the PHP file's final `];`. PostgreSQL connection definitions stay unchanged. These numbered databases belong to the single local Redis service; they are not a separate automated testing environment. The queue connection is reserved for Step 6 and remains unprefixed by tenancy.

In `config/cache.php`, replace the existing `'redis'` store entry with these two entries:

```php
        'redis' => [
            'driver' => 'redis',
            'connection' => 'cache',
            'lock_connection' => 'cache',
        ],

        'sessions' => [
            'driver' => 'redis',
            'connection' => 'sessions',
            'lock_connection' => 'sessions',
            'prefix' => 'session:',
        ],
```

In `config/session.php`, make these exact replacements:

| Find | Replace |
| --- | --- |
| `'connection' => env('SESSION_CONNECTION', 'central'),` | `'connection' => env('SESSION_CONNECTION', 'sessions'),` |
| `'store' => env('SESSION_STORE'),` | `'store' => env('SESSION_STORE', 'sessions'),` |

Keep the host-only cookie configuration. Switching storage requires logging back into the platform; old database sessions are not migrated or deleted.

Recreate the app to apply Compose environment changes:

```bash
docker compose up -d --force-recreate app
docker compose restart nginx
docker compose exec app php artisan config:clear --no-interaction
docker compose exec -T app php <<'PHP'
<?php
require 'vendor/autoload.php';
$app = require 'bootstrap/app.php';
$app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();
foreach (['cache', 'sessions', 'queue'] as $name) {
    Illuminate\Support\Facades\Redis::connection($name)->ping();
    echo "PASS: {$name} Redis connection\n";
}
if (config('session.domain') !== null || config('session.connection') !== 'sessions' || config('session.store') !== 'sessions') {
    throw new RuntimeException('Check the session configuration and Compose environment.');
}
echo "PASS: host-only Redis sessions configured\n";
PHP
```

Wait for app initialization if necessary. Restarting Nginx refreshes its app-container address after recreation. Resolve connection failures before continuing.

## 3. Enable Stancl isolation

In `config/tenancy.php`, replace the entire `'bootstrappers'` entry with:

```php
    'bootstrappers' => [
        Stancl\Tenancy\Bootstrappers\DatabaseTenancyBootstrapper::class,
        Stancl\Tenancy\Bootstrappers\CacheTenancyBootstrapper::class,
        Stancl\Tenancy\Bootstrappers\FilesystemTenancyBootstrapper::class,
        Stancl\Tenancy\Bootstrappers\RedisTenancyBootstrapper::class,
    ],
```

Replace the entire `'filesystem'` entry with:

```php
    'filesystem' => [
        'suffix_base' => 'tenant',
        'disks' => ['local'],
        'root_override' => [
            'local' => '%storage_path%/app/private/',
        ],
        'suffix_storage_path' => true,
        'asset_helper_tenancy' => false,
    ],
```

Replace the entire `'redis'` entry in that same file with:

```php
    'redis' => [
        'prefix_base' => 'crownfalcon:tenant:',
        'prefixed_connections' => ['sessions'],
    ],
```

Replace `'routes' => true,` with `'routes' => false,` in `config/tenancy.php`. This disables Stancl's public tenant-asset route; tenant private files have no public download route in this step.

In `config/filesystems.php`, replace the entire `'local'` disk entry with:

```php
        'local' => [
            'driver' => 'local',
            'root' => storage_path('app/private'),
            'serve' => false,
            'visibility' => 'private',
            'throw' => true,
            'report' => false,
        ],
```

Leave the public disk and Nginx unchanged. Tenant code stores private files on `Storage::disk('local')`; the public disk remains shared. Use ordinary `Cache::get/put/forget` or `Cache::tags(...)` for tenant cache. Explicit `Cache::store(...)`, cached repository objects, and `Cache::memo(...)` bypass Stancl 3's automatic tag wrapper; do not use those for tenant data. Session storage deliberately uses its dedicated store and Redis prefix instead.

Do not use an unscoped cache flush or Redis `FLUSHDB`/`FLUSHALL` for tenant cleanup. A Redis connection prefix does not scope those commands.

## 4. Preserve cleanup on initialization failures

Stancl 3.10's default cleanup iterates every configured bootstrapper, even if an earlier one failed. The following listener keeps the standard bootstrappers and events, but restricts cleanup to completed bootstrappers on failure. For this configuration, the Redis bootstrapper changes only one connection; a connection failure happens before its prefix changes.

Generate:

```bash
docker compose exec app php artisan make:listener BootstrapTenancySafely --no-interaction
```

Replace **all contents** of `app/Listeners/BootstrapTenancySafely.php` with:

```php
<?php

namespace App\Listeners;

use Stancl\Tenancy\Events\BootstrappingTenancy;
use Stancl\Tenancy\Events\TenancyBootstrapped;
use Stancl\Tenancy\Events\TenancyEnded;
use Stancl\Tenancy\Events\TenancyInitialized;
use Throwable;

class BootstrapTenancySafely
{
    public function bootstrap(TenancyInitialized $event): void
    {
        $completed = [];

        try {
            event(new BootstrappingTenancy($event->tenancy));

            foreach ($event->tenancy->getBootstrappers() as $bootstrapper) {
                $bootstrapper->bootstrap($event->tenancy->tenant);
                $completed[] = $bootstrapper::class;
            }

            event(new TenancyBootstrapped($event->tenancy));
        } catch (Throwable $exception) {
            $event->tenancy->getBootstrappersUsing = static fn (): array => $completed;

            throw $exception;
        }
    }

    public function reset(TenancyEnded $event): void
    {
        $event->tenancy->getBootstrappersUsing = null;
    }
}
```

The explicit method names avoid Laravel's automatic discovery of `handle*` methods; register them only through the existing provider.

In `app/Providers/TenancyServiceProvider.php`, insert this import immediately after `namespace App\Providers;`:

```php
use App\Listeners\BootstrapTenancySafely;
```

Replace these two existing event entries:

```php
            Events\TenancyInitialized::class => [
                Listeners\BootstrapTenancy::class,
            ],
```

```php
            Events\TenancyEnded::class => [
                Listeners\RevertToCentralContext::class,
            ],
```

with, respectively:

```php
            Events\TenancyInitialized::class => [
                [BootstrapTenancySafely::class, 'bootstrap'],
            ],
```

```php
            Events\TenancyEnded::class => [
                Listeners\RevertToCentralContext::class,
                [BootstrapTenancySafely::class, 'reset'],
            ],
```

Keep all other events unchanged. This also covers provisioning commands that initialize tenancy and already end it in `finally`.

## 5. Start sessions inside the tenant boundary

In `app/Http/Middleware/HandleTenantRequests.php`, add these imports alongside the existing facade imports:

```php
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Session;
```

Immediately before the existing first `tenancy()->end();` in `handle()`, insert:

```php
        $this->forgetRequestState();
```

Replace this exact existing block:

```php
        } finally {
            tenancy()->end();
            DomainTenantResolver::$currentDomain = null;
        }
```

with:

```php
        } finally {
            try {
                tenancy()->end();
            } finally {
                DomainTenantResolver::$currentDomain = null;
                $this->forgetRequestState();
            }
        }
```

Insert this complete method immediately before `private function notFound(): Response`:

```php
    private function forgetRequestState(): void
    {
        app('session')->forgetDrivers();
        app()->forgetInstance('session.store');
        Session::clearResolvedInstance('session');
        Auth::forgetGuards();
    }
```

Laravel saves the session while returning through `web` middleware, before the outer guard ends tenancy. Clearing resolved objects here does not delete stored sessions. It prevents a reused application process from keeping another request's session attributes or authenticated user.

Replace **all contents** of `routes/tenant.php` with:

```php
<?php

declare(strict_types=1);

use Illuminate\Support\Facades\Route;
use Stancl\Tenancy\Middleware\ScopeSessions;

Route::domain('{tenant}.'.config('domains.platform'))
    ->where(['tenant' => '[a-z0-9](?:[a-z0-9-]{0,61}[a-z0-9])?'])
    ->middleware(['web', ScopeSessions::class])
    ->name('tenant.')
    ->group(function (): void {
        Route::get('/', function (string $tenant) {
            return response()->view('tenant.home', [
                'label' => $tenant,
                'tenantId' => tenancy()->tenant->getTenantKey(),
            ], 200, ['Cache-Control' => 'no-store']);
        })->name('home');
    });
```

The existing global guard still initializes tenancy first and blocks platform handlers on tenant hosts. `ScopeSessions` is Stancl's additional session ownership check after `StartSession`. Tenant pages now intentionally create host-only cookies; the Step 4 no-session assertion is superseded.

Apply formatting and clear only compiled metadata:

```bash
docker compose exec app php artisan config:clear --no-interaction
docker compose exec app php artisan route:clear --no-interaction
docker compose exec app php artisan event:clear --no-interaction
docker compose exec app php artisan view:clear --no-interaction
docker compose exec app vendor/bin/pint --dirty --format agent
docker compose exec app php artisan event:list --no-interaction
docker compose exec app php artisan route:list --name=tenant --no-interaction
npm run build
```

Expected: one `BootstrapTenancySafely@bootstrap` listener for `TenancyInitialized`; no default `BootstrapTenancy` listener. Tenant home uses `web` and `ScopeSessions`. Do not run `optimize:clear` here: its cache clearing is broader than the disposable verification data.

## 6. Verify isolation and restoration

Run the whole command below from the host. It runs as `www-data`, matching PHP-FPM, so verification does not leave root-owned private directories. It registers local verification routes **only in this PHP process**, not the running website. They use the real middleware, cookies, Redis, PostgreSQL connections, and private filesystem. No database records are added.

Verification uses a unique cache key/file name and records each generated session for cleanup. The cache-flush assertion clears all cached entries belonging to `acme` (not its database, files, or sessions); run before relying on any existing disposable cache entries for that tenant. It temporarily changes one tenant credential inside a central transaction, then rolls back. Run without concurrent work on `acme` and `beta` and let it finish.

```bash
docker compose exec -T --user www-data app php <<'PHP'
<?php
require 'vendor/autoload.php';
$app = require 'bootstrap/app.php';
$kernel = $app->make(Illuminate\Contracts\Http\Kernel::class);
$kernel->bootstrap();

use App\Models\Tenant;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Redis;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Facades\Storage;
use Stancl\Tenancy\Middleware\ScopeSessions;

function check(bool $condition, string $message): void
{
    if (! $condition) {
        throw new RuntimeException($message);
    }
    echo "PASS: {$message}\n";
}

check($app->environment('local'), 'local verification only');
config(['app.debug' => false]);
$platform = config('domains.platform');
$run = 'step5_'.bin2hex(random_bytes(8));
$file = $run.'/same.txt';
$originalStorage = storage_path();
$originalRoot = Storage::disk('local')->path('');
$originalPrefix = Redis::connection('sessions')->client()->getOption(\Redis::OPT_PREFIX);
$queuePrefix = Redis::connection('queue')->client()->getOption(\Redis::OPT_PREFIX);
$tenants = [];
$sessions = [];
foreach (['acme', 'beta'] as $label) {
    $tenants[$label] = Tenant::whereHas('domains', fn ($q) => $q->where('domain', $label))->firstOrFail();
}

$probe = function (Request $request) use ($run, $file, &$sessions) {
    abort_unless(app()->environment('local'), 404);
    $context = tenancy()->initialized ? tenancy()->tenant->getTenantKey() : 'central';
    $sessions[$context][$request->session()->getId()] = true;
    $op = $request->route('operation');
    if ($op === 'write') {
        $value = $request->query('value');
        abort_unless(is_string($value) && strlen($value) < 100, 422);
        Cache::put($run, $value, 600);
        $request->session()->put('step5_value', $value);
        Storage::disk('local')->put($file, $value);
    } elseif ($op === 'clear') {
        Cache::flush();
    } elseif ($op === 'fail') {
        throw new RuntimeException('Intentional Step 5 failure');
    }
    return response()->json([
        'cache' => Cache::get($run),
        'session' => $request->session()->get('step5_value'),
        'file' => Storage::disk('local')->exists($file) ? Storage::disk('local')->get($file) : null,
        'path' => Storage::disk('local')->path($file),
        'context' => $context,
    ]);
};
Route::domain($platform)->middleware('web')->get('/__step5/{operation}', $probe);
Route::domain('{tenant}.'.$platform)->middleware(['web', ScopeSessions::class])->get('/__step5/{operation}', $probe);

function visit(string $host, string $operation, array $cookies = [], ?string $value = null, int $status = 200): array
{
    global $kernel, $originalStorage, $originalRoot, $originalPrefix, $queuePrefix;
    $request = Request::create('http://'.$host.':8000/__step5/'.$operation, 'GET', $value === null ? [] : ['value' => $value], $cookies);
    $request->headers->set('Accept', 'application/json');
    $response = $kernel->handle($request);
    try {
        check($response->getStatusCode() === $status, "{$host}/{$operation}: {$status}");
        check(! tenancy()->initialized && tenancy()->tenant === null && DB::getDefaultConnection() === 'central', 'central database context restored');
        check(storage_path() === $originalStorage && Storage::disk('local')->path('') === $originalRoot, 'central filesystem restored');
        check(Redis::connection('sessions')->client()->getOption(\Redis::OPT_PREFIX) === $originalPrefix, 'central session prefix restored');
        check(Redis::connection('queue')->client()->getOption(\Redis::OPT_PREFIX) === $queuePrefix, 'queue prefix unchanged');
        check(! (app('cache') instanceof Stancl\Tenancy\CacheManager), 'central cache manager restored');
        check(Stancl\Tenancy\Resolvers\DomainTenantResolver::$currentDomain === null, 'domain context cleared');
        foreach ($response->headers->getCookies() as $cookie) {
            if ($cookie->getName() === config('session.cookie')) {
                check(! $cookie->getDomain(), 'session cookie is host-only');
                $cookies[$cookie->getName()] = $cookie->getValue();
            }
        }
        return [json_decode($response->getContent(), true) ?? [], $cookies];
    } finally {
        $kernel->terminate($request, $response);
    }
}

try {
    [$a, $aCookies] = visit('acme.'.$platform, 'write', [], 'A');
    [$b, $bCookies] = visit('beta.'.$platform, 'write', [], 'B');
    [$c, $cCookies] = visit($platform, 'write', [], 'CENTRAL');
    check(count(array_unique([$a['path'], $b['path'], $c['path']])) === 3, 'identical private filenames have different roots');
    foreach (['acme.'.$platform, 'beta.'.$platform, $platform] as $host) {
        foreach (['/storage/'.$file, '/tenancy/assets/'.$file] as $path) {
            $context = stream_context_create(['http' => [
                'header' => 'Host: '.$host.':8000',
                'ignore_errors' => true,
                'follow_location' => 0,
                'timeout' => 10,
            ]]);
            $body = file_get_contents('http://nginx'.$path, false, $context);
            check($body !== false && preg_match('/^HTTP\/\S+ 404\b/', $http_response_header[0] ?? '') === 1, "private file is not public: {$host}{$path}");
        }
    }
    foreach ([['acme.'.$platform, $aCookies, 'A'], ['beta.'.$platform, $bCookies, 'B'], [$platform, $cCookies, 'CENTRAL']] as [$host, $cookies, $expected]) {
        [$data] = visit($host, 'read', $cookies);
        check($data['cache'] === $expected && $data['session'] === $expected && $data['file'] === $expected, "{$host} reads only its own values");
    }
    [$replayed] = visit('beta.'.$platform, 'read', $aCookies);
    check($replayed['session'] === null && $replayed['cache'] === 'B' && $replayed['file'] === 'B', 'A cookie cannot retrieve A session on B');
    [$replayed] = visit($platform, 'read', $aCookies);
    check($replayed['session'] === null && $replayed['cache'] === 'CENTRAL', 'tenant cookie cannot retrieve central session');
    [$replayed] = visit('acme.'.$platform, 'read', $cCookies);
    check($replayed['session'] === null, 'central cookie cannot retrieve central session on A');
    visit('acme.'.$platform, 'clear', $aCookies);
    [$a] = visit('acme.'.$platform, 'read', $aCookies);
    [$b] = visit('beta.'.$platform, 'read', $bCookies);
    [$c] = visit($platform, 'read', $cCookies);
    check($a['cache'] === null && $b['cache'] === 'B' && $c['cache'] === 'CENTRAL', 'clearing A cache preserves B and central cache');
    check($a['session'] === 'A' && $b['session'] === 'B' && $c['session'] === 'CENTRAL', 'cache clearing preserves sessions');
    visit('acme.'.$platform, 'fail', $aCookies, null, 500);
    [$b] = visit('beta.'.$platform, 'read', $bCookies);
    [$c] = visit($platform, 'read', $cCookies);
    check($b['session'] === 'B' && $c['session'] === 'CENTRAL', 'sessions remain isolated after exception');

    $central = DB::connection('central');
    $central->beginTransaction();
    try {
        $central->table('tenants')->where('id', $tenants['acme']->getTenantKey())->update(['tenancy_db_password' => '']);
        visit('acme.'.$platform, 'read', $aCookies, null, 500);
    } finally {
        $central->rollBack();
    }
    [$b] = visit('beta.'.$platform, 'read', $bCookies);
    check($b['session'] === 'B', 'B works after database bootstrap failure');

    // Exercise failure after database, cache, and filesystem bootstrapping.
    Redis::purge('sessions');
    $port = config('database.redis.sessions.port');
    config(['database.redis.sessions.port' => 1, 'database.redis.sessions.timeout' => 1]);
    try {
        $request = Request::create('http://acme.'.$platform.':8000/');
        $request->headers->set('Accept', 'application/json');
        $response = $kernel->handle($request);
        check($response->getStatusCode() === 500, 'Redis initialization failure refuses tenant request');
        $kernel->terminate($request, $response);
    } finally {
        config(['database.redis.sessions.port' => $port]);
        Redis::purge('sessions');
    }
    [$b] = visit('beta.'.$platform, 'read', $bCookies);
    [$c] = visit($platform, 'read', $cCookies);
    check($b['file'] === 'B' && $b['session'] === 'B' && $c['session'] === 'CENTRAL', 'all central state restored after partial initialization failure');
    echo "PASS: all Step 5 isolation checks\n";
} finally {
    tenancy()->end();
    foreach ([null, ...array_values($tenants)] as $tenant) {
        try {
            if ($tenant !== null) {
                tenancy()->initialize($tenant);
            }
            Cache::forget($run);
            Storage::disk('local')->deleteDirectory($run);
            $context = $tenant?->getTenantKey() ?? 'central';
            foreach (array_keys($sessions[$context] ?? []) as $id) {
                app('session')->driver()->getHandler()->destroy($id);
            }
            app('session')->forgetDrivers();
            app()->forgetInstance('session.store');
        } finally {
            tenancy()->end();
        }
    }
    echo "Removed this run's remaining cache entries, files, and sessions.\n";
}
PHP
```

Expected: all assertions pass and cleanup finishes. The intentional exception is expected in the application log. The cookie replay check must pass through actual cookie decryption and session middleware; a cookie-domain check alone is insufficient.

## 7. Browser, restart, and provisioning regression

Run:

```bash
docker compose exec app php artisan tenants:create-local acme --no-interaction
docker compose exec app php artisan tenants:create-local beta --no-interaction
curl --noproxy '*' --fail --silent --show-error --resolve acme.localhost:8000:127.0.0.1 http://acme.localhost:8000/
curl --noproxy '*' --fail --silent --show-error --resolve beta.localhost:8000:127.0.0.1 http://beta.localhost:8000/
```

In the browser:

- Open both tenant pages. Confirm their different IDs and successful CSS/JS requests from `/build/`.
- Confirm session cookies have no `Domain` attribute. Tenant login is still unavailable.
- Log into the platform admin, reload, and log out successfully.
- Confirm an unknown tenant returns 404 and tenant `/admin/login` remains inaccessible.
- Section 6 checks private-file URLs through Nginx while those files actually exist. Keep private storage outside `public/` and do not symlink it there.

Verify new provisioning also works with the enabled bootstrappers, without restarting Nginx:

```bash
docker compose exec app php artisan tenants:create-local step5demo --no-interaction
curl --noproxy '*' --fail --silent --show-error --resolve step5demo.localhost:8000:127.0.0.1 http://step5demo.localhost:8000/
```

Retain this tenant for development. If that label already existed before this step, use a fresh valid label in both commands.

Log into the platform again, restart without deleting volumes, then reload the same logged-in browser tab and both tenant pages:

```bash
docker compose restart redis app nginx
```

Wait for Redis readiness and app initialization. The platform session should survive; a brief startup 502 is possible. Rerun Section 6 after restart.

## Failures and handoff

- Do not delete volumes or tenant databases to rerun verification. Do not clear all Redis data.
- If the verification process is interrupted, its PostgreSQL transaction rolls back on disconnect. Its uniquely named cache entries expire after ten minutes; sessions expire normally. Any remaining private folder named `step5_<run identifier>` can be removed from the central and two tenant private roots after confirming it belongs to that run.
- Enabling multiple Redis-prefixed connections or new bootstrappers later requires revisiting partial-initialization cleanup. This step intentionally prefixes only the `sessions` connection.
- Deferred callbacks and streamed responses must not perform tenant work after the global guard ends tenancy. They are not introduced here.
- Provide the diff, Redis/configuration checks, full Section 6 output, and browser/restart/provisioning confirmations. Step 5 remains pending until review and verification pass.
- Dedicated PostgreSQL/Redis Pest infrastructure remains deferred. Do not point a database-resetting test suite at development data.

Sources: [Stancl bootstrappers](https://tenancyforlaravel.com/docs/v3/tenancy-bootstrappers/), [session scoping](https://tenancyforlaravel.com/docs/v3/session-scoping/), [event system](https://tenancyforlaravel.com/docs/v3/event-system/), [Laravel sessions](https://laravel.com/framework/docs/13.x/session), [cache](https://laravel.com/framework/docs/13.x/cache), [filesystem](https://laravel.com/framework/docs/13.x/filesystem), and [official Redis image tags](https://raw.githubusercontent.com/docker-library/official-images/master/library/redis). Package behavior was checked against installed Laravel 13.30.1 and Stancl Tenancy 3.10.1.
