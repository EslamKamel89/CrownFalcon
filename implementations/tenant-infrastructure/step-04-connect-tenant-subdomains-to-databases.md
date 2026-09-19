# Step 4 — Connect tenant subdomains to their databases

Implements [Step 4 of the approved plan](../../docs/features/tenant-infrastructure/implementation.md#step-4--connect-tenant-subdomains-to-the-correct-database). These are manual implementation instructions; this file does not mark the step complete.

## Prerequisites

Steps 1–3 are complete. Keep the existing Docker stack, plaintext tenant credentials, platform domain `localhost`, and shared `npm run build` workflow. Run host commands from the repository root. Do not change `APP_KEY`.

This step adds stateless tenant pages. Authentication, tenant sessions, Redis, files, and jobs remain later work. The verification command registers temporary routes only inside its own local PHP process, so no diagnostic endpoints are added to the running website.

## 1. Pin platform state to central

Make these exact replacements. No environment additions are required.

| File | Find | Replace with |
| --- | --- | --- |
| `config/session.php` | `'connection' => env('SESSION_CONNECTION'),` | `'connection' => 'central',` |
| `config/cache.php` | `'connection' => env('DB_CACHE_CONNECTION'),` | `'connection' => 'central',` |
| `config/cache.php` | `'lock_connection' => env('DB_CACHE_LOCK_CONNECTION'),` | `'lock_connection' => 'central',` |
| `config/queue.php` | `'connection' => env('DB_QUEUE_CONNECTION'),` | `'connection' => 'central',` |
| `config/queue.php` | Both occurrences of `'database' => env('DB_CONNECTION', 'sqlite'),` | `'database' => 'central',` |

In `app/Models/User.php`, insert this import immediately after `use Spatie\Permission\Traits\HasRoles;`:

```php
use Stancl\Tenancy\Database\Concerns\CentralConnection;
```

Replace this exact trait declaration:

```php
    use HasFactory, Notifiable, HasRoles;
```

with:

```php
    use CentralConnection, HasFactory, Notifiable, HasRoles;
```

The tenant registry already uses Stancl's central connection. Keep its model and provisioning command unchanged.

Clear configuration and confirm the result immediately:

```bash
docker compose exec app php artisan config:clear --no-interaction
docker compose exec app php artisan config:show session --no-interaction
docker compose exec app php artisan config:show cache --no-interaction
docker compose exec app php artisan config:show queue --no-interaction
```

Expected: the database connections changed above all show `central`.

## 2. Replace the temporary platform-only guard

Generate the new middleware:

```bash
docker compose exec app php artisan make:middleware HandleTenantRequests --no-interaction
```

Replace **all contents** of `app/Http/Middleware/HandleTenantRequests.php` with:

```php
<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Illuminate\Routing\Router;
use Illuminate\Support\Facades\DB;
use Stancl\Tenancy\Contracts\TenantCouldNotBeIdentifiedException;
use Stancl\Tenancy\Middleware\InitializeTenancyBySubdomain;
use Stancl\Tenancy\Resolvers\DomainTenantResolver;
use Symfony\Component\HttpFoundation\Response;

class HandleTenantRequests
{
    public function __construct(private Router $router) {}

    public function handle(Request $request, Closure $next): Response
    {
        tenancy()->end();
        DomainTenantResolver::$currentDomain = null;

        try {
            $platform = config('domains.platform');
            $host = $request->getHost();

            if ($host === $platform) {
                return $next($request);
            }

            $pattern = '/\A[a-z0-9](?:[a-z0-9-]{0,61}[a-z0-9])?\.'
                .preg_quote($platform, '/').'\z/';

            if (preg_match($pattern, $host) !== 1) {
                return $this->notFound();
            }

            // Match without dispatching: domainless package routes must not run on tenant hosts.
            $route = $this->router->getRoutes()->match($request);

            if ($route->getDomain() !== '{tenant}.'.$platform) {
                return $this->notFound();
            }

            return app(InitializeTenancyBySubdomain::class)->handle(
                $request,
                function (Request $request) use ($next): Response {
                    // Open the connection now so even a page without queries fails on broken credentials.
                    DB::connection('tenant')->getPdo();

                    return $next($request);
                },
            );
        } catch (TenantCouldNotBeIdentifiedException) {
            return $this->notFound();
        } finally {
            tenancy()->end();
            DomainTenantResolver::$currentDomain = null;
        }
    }

    private function notFound(): Response
    {
        return response('Not Found', 404, [
            'Content-Type' => 'text/plain; charset=utf-8',
        ]);
    }
}
```

This guard uses Stancl before route execution, validates a single subdomain, and admits only routes explicitly declared for `{tenant}.localhost`. Laravel still dispatches those routes normally. Missing paths use Laravel's normal 404 response; unsupported methods may return 405. Initialization/database failures remain errors, rather than becoming successful platform requests.

Replace **all contents** of `bootstrap/app.php` with:

```php
<?php

use App\Http\Middleware\HandleTenantRequests;
use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;
use Illuminate\Http\Request;

return Application::configure(basePath: dirname(__DIR__))
    ->withRouting(
        web: __DIR__.'/../routes/web.php',
        commands: __DIR__.'/../routes/console.php',
        health: '/up',
    )
    ->withMiddleware(function (Middleware $middleware): void {
        $middleware->prepend(HandleTenantRequests::class);
    })
    ->withExceptions(function (Exceptions $exceptions): void {
        $exceptions->shouldRenderJsonWhen(
            fn (Request $request) => $request->is('api/*') || $request->expectsJson(),
        );
    })->create();
```

Delete the superseded `app/Http/Middleware/EnsurePlatformHost.php`:

```bash
rm app/Http/Middleware/EnsurePlatformHost.php
```

Keep the platform domain restrictions in `routes/web.php` and `AdminPanelProvider.php`. Keep the existing `TenancyServiceProvider.php` and database-only bootstrapper configuration.

## 3. Add the tenant landing page

Replace **all contents** of `routes/tenant.php` with:

```php
<?php

declare(strict_types=1);

use Illuminate\Support\Facades\Route;

Route::domain('{tenant}.'.config('domains.platform'))
    ->where(['tenant' => '[a-z0-9](?:[a-z0-9-]{0,61}[a-z0-9])?'])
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

Do not attach `web` to this group yet: it starts sessions. The global guard already performs tenant initialization and cleanup.

Create the directory:

```bash
mkdir -p resources/views/tenant
```

Create `resources/views/tenant/home.blade.php` with these **complete contents**:

```blade
<!DOCTYPE html>
<html lang="en">
    <head>
        <meta charset="utf-8">
        <meta name="viewport" content="width=device-width, initial-scale=1">
        <title>{{ $label }} — CrownFalcon</title>
        @vite(['resources/css/app.css', 'resources/js/app.js'])
    </head>
    <body>
        <main>
            <h1>{{ $label }}</h1>
            <p>Tenant ID: {{ $tenantId }}</p>
            <p>Your tenant database is connected.</p>
        </main>
    </body>
</html>
```

Build and check routes from the host:

```bash
npm run build
docker compose exec app php artisan route:clear --no-interaction
docker compose exec app php artisan view:clear --no-interaction
docker compose exec app vendor/bin/pint --dirty --format agent
docker compose exec app php artisan route:list --name=tenant --no-interaction
docker compose exec app php artisan tenants:create-local acme --no-interaction
docker compose exec app php artisan tenants:create-local beta --no-interaction
```

Expected: `tenant.home` belongs to `{tenant}.localhost`; both creation commands report healthy existing tenants or successful creation. No central/tenant migrations are added by this step.

## 4. Check browser requests immediately

Run from the host:

```bash
python3 <<'PY'
import subprocess

checks = [
    ('GET', 'localhost', '/', 200),
    ('GET', 'localhost', '/admin/login', 200),
    ('GET', 'acme.localhost', '/', 200),
    ('GET', 'beta.localhost', '/', 200),
    ('GET', 'not-registered-step4.localhost', '/', 404),
    ('GET', 'acme.localhost', '/admin/login', 404),
    ('POST', 'acme.localhost', '/livewire/update', 404),
    ('GET', 'acme.localhost', '/up', 404),
    ('GET', 'a.b.localhost', '/', 404),
    ('GET', '-invalid.localhost', '/', 404),
    ('GET', 'unrelated.test', '/', 404),
    ('GET', '127.0.0.1', '/admin/login', 404),
]
for method, host, path, expected in checks:
    actual = int(subprocess.check_output([
        'curl', '--noproxy', '*', '--silent', '--show-error', '--max-time', '15',
        '--output', '/dev/null', '--write-out', '%{http_code}',
        '--request', method, '--header', f'Host: {host}:8000',
        f'http://127.0.0.1:8000{path}',
    ], text=True))
    assert actual == expected, (method, host, path, actual, expected)
    print(f'PASS: {method} {host}{path}: {actual}')
PY
```

Stop on failure. If the unknown label already exists, replace it in this check with an unused label.

## 5. Verify real database isolation and cleanup in one PHP process

Run this complete command from the host. It uses the real HTTP kernel repeatedly, bypassing Nginx to also verify the application boundary. Its verification routes exist only in this process and are refused outside `local`.

It creates a uniquely named disposable table in `acme` and `beta`, then drops only those tables in `finally`. Missing-credential/database checks temporarily alter `acme` metadata inside a central transaction and always roll it back. Run while no other work is using these two tenants. Do not interrupt the command.

```bash
docker compose exec -T app php <<'PHP'
<?php

require 'vendor/autoload.php';
$app = require 'bootstrap/app.php';
$kernel = $app->make(Illuminate\Contracts\Http\Kernel::class);
$kernel->bootstrap();

use App\Models\Tenant;
use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Route;
use Stancl\Tenancy\Resolvers\DomainTenantResolver;

function check(bool $condition, string $message): void
{
    if (! $condition) {
        throw new RuntimeException($message);
    }
    echo "PASS: {$message}\n";
}

check($app->environment('local'), 'verification runs only locally');
config(['app.debug' => false]);
$platform = config('domains.platform');
$central = DB::connection('central');
$table = 'step4_probe_'.bin2hex(random_bytes(6));
$connections = [];
$tenants = [];

function requestCheck(string $host, string $path, int $status, string $method = 'GET', array $data = []): array
{
    global $kernel;
    $request = Request::create('http://'.$host.':8000'.$path, $method, $data);
    $request->headers->set('Accept', 'application/json');
    $response = $kernel->handle($request);
    try {
        check($response->getStatusCode() === $status, "{$method} {$host}{$path}: {$status}");
        check(! tenancy()->initialized && tenancy()->tenant === null, 'tenant context cleared');
        check(DB::getDefaultConnection() === 'central', 'default connection restored');
        check(DomainTenantResolver::$currentDomain === null, 'resolved domain cleared');
        check(! array_key_exists('tenant', DB::getConnections()), 'tenant connection purged');
        if (str_ends_with($host, '.'.config('domains.platform'))) {
            check($response->headers->getCookies() === [], 'tenant response starts no session');
        }
        return json_decode($response->getContent(), true) ?? [];
    } finally {
        $kernel->terminate($request, $response);
    }
}

try {
    foreach (['acme', 'beta'] as $label) {
        $tenant = Tenant::whereHas('domains', fn ($query) => $query->where('domain', $label))->firstOrFail();
        $tenants[$label] = $tenant;
        $config = $tenant->database()->connection();
        $pdo = new PDO(
            "pgsql:host={$config['host']};port={$config['port']};dbname={$config['database']};sslmode={$config['sslmode']}",
            $config['username'],
            $config['password'],
            [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION],
        );
        $pdo->exec("CREATE TABLE {$table} (id integer PRIMARY KEY, value text NOT NULL)");
        $connections[$label] = $pdo;
        $insert = $pdo->prepare("INSERT INTO {$table} (id, value) VALUES (?, ?)");
        $insert->execute([1, $label.' original']);
        if ($label === 'beta') {
            $insert->execute([2, 'beta private']);
        }
    }

    Route::domain('{tenant}.'.$platform)->group(function () use ($table): void {
        Route::get('/__step4-check/{id}', function (string $tenant, string $id) use ($table) {
            abort_unless(app()->environment('local'), 404);
            $record = DB::table($table)->where('id', $id)->first();
            abort_if($record === null, 404);
            return response()->json([
                'tenant' => tenancy()->tenant->getTenantKey(),
                'database' => DB::selectOne('SELECT current_database() AS name')->name,
                'value' => $record->value,
                'user_connection' => (new User)->getConnectionName(),
            ]);
        });
        Route::patch('/__step4-check/{id}', function (Request $request, string $tenant, string $id) use ($table) {
            abort_unless(app()->environment('local'), 404);
            $value = $request->validate(['value' => ['required', 'string', 'max:100']])['value'];
            $changed = DB::table($table)->where('id', $id)->update(['value' => $value]);
            abort_unless($changed === 1, 404);
            return response()->json(['changed' => $changed]);
        });
        Route::get('/__step4-failure', function () {
            abort_unless(app()->environment('local'), 404);
            DB::select('SELECT 1');
            throw new RuntimeException('Intentional Step 4 verification failure');
        });
    });
    Route::domain($platform)->get('/__step4-central', function () {
        abort_unless(app()->environment('local'), 404);
        return response()->json([
            'database' => DB::selectOne('SELECT current_database() AS name')->name,
            'connection' => DB::getDefaultConnection(),
            'user_connection' => (new User)->getConnectionName(),
        ]);
    });

    foreach (['acme', 'beta'] as $label) {
        $result = requestCheck($label.'.'.$platform, '/__step4-check/1', 200);
        check($result['tenant'] === $tenants[$label]->getTenantKey(), "{$label} tenant identity");
        check($result['database'] === $tenants[$label]->tenancy_db_name, "{$label} database selected");
        check($result['value'] === $label.' original', "{$label} reads its own ID 1");
        check($result['user_connection'] === 'central', 'User stays central inside tenant request');
    }
    requestCheck('acme.'.$platform, '/__step4-check/2', 404);
    requestCheck('acme.'.$platform, '/__step4-check/2', 404, 'PATCH', ['value' => 'intrusion']);
    requestCheck('acme.'.$platform, '/__step4-check/1', 200, 'PATCH', ['value' => 'acme changed']);
    check($connections['acme']->query("SELECT value FROM {$table} WHERE id = 1")->fetchColumn() === 'acme changed', 'A write persisted in A');
    check($connections['beta']->query("SELECT value FROM {$table} WHERE id = 1")->fetchColumn() === 'beta original', 'A write did not change B ID 1');
    check($connections['beta']->query("SELECT value FROM {$table} WHERE id = 2")->fetchColumn() === 'beta private', 'A cannot change B-only record');

    $centralResult = requestCheck($platform, '/__step4-central', 200);
    check($centralResult['database'] === $central->getDatabaseName(), 'platform uses platform database after A and B');
    check($centralResult['connection'] === 'central' && $centralResult['user_connection'] === 'central', 'platform connections remain central');

    requestCheck('acme.'.$platform, '/__step4-failure', 500);
    $result = requestCheck('beta.'.$platform, '/__step4-check/1', 200);
    check($result['value'] === 'beta original', 'B unaffected by A exception');
    requestCheck($platform, '/__step4-central', 200);

    foreach (['tenancy_db_password' => '', 'tenancy_db_name' => 'missing_'.$table] as $column => $value) {
        $central->beginTransaction();
        try {
            $central->table('tenants')->where('id', $tenants['acme']->getTenantKey())->update([$column => $value]);
            requestCheck('acme.'.$platform, '/', 500);
            $result = requestCheck('beta.'.$platform, '/__step4-check/1', 200);
            check($result['value'] === 'beta original', "B works after invalid {$column}");
            requestCheck($platform, '/__step4-central', 200);
        } finally {
            $central->rollBack();
        }
        requestCheck('acme.'.$platform, '/__step4-check/1', 200);
    }

    foreach (['a.b.'.$platform, 'acme.evil-'.$platform, 'unrelated.test'] as $host) {
        requestCheck($host, '/', 404);
    }
    requestCheck('not-registered-step4.'.$platform, '/', 404);
    requestCheck('acme.'.$platform, '/admin/login', 404);
    requestCheck('acme.'.$platform, '/livewire/update', 404, 'POST');
    requestCheck('acme.'.$platform, '/up', 404);
    requestCheck($platform, '/admin/login', 200);

    foreach (['session.connection', 'cache.stores.database.connection', 'cache.stores.database.lock_connection', 'queue.connections.database.connection', 'queue.batching.database', 'queue.failed.database'] as $key) {
        check(config($key) === 'central', "{$key} is central");
    }
    echo "PASS: all Step 4 in-process checks completed\n";
} finally {
    tenancy()->end();
    foreach ($connections as $pdo) {
        $pdo->exec("DROP TABLE {$table}");
    }
    echo "Disposable verification tables removed.\n";
}
PHP
```

Expected: every assertion prints `PASS`, followed by table cleanup. Intentional failures can appear in the local application log. The diagnostic routes disappear when the process exits.

If interrupted, metadata transactions roll back when the connection closes. A disposable table may remain: inspect only tables named `step4_probe_*` in the two tenant databases, and remove the particular tables left by this run. Never drop tenant databases, registry rows, or Docker volumes to rerun this check.

## 6. Confirm dynamic registration, shared assets, and browser behavior

Create another tenant without restarting Nginx:

```bash
docker compose exec app php artisan tenants:create-local gamma --no-interaction
curl --noproxy '*' --fail --silent --show-error --resolve gamma.localhost:8000:127.0.0.1 http://gamma.localhost:8000/
```

Expected: the page contains `gamma` and its tenant ID. If `gamma` already existed before this step, use a fresh valid label in both commands. Retain this tenant for local development.

Check generated assets from the host:

```bash
node <<'JS'
const fs = require('node:fs');
const { execFileSync } = require('node:child_process');
const manifest = JSON.parse(fs.readFileSync('public/build/manifest.json', 'utf8'));
for (const entry of ['resources/css/app.css', 'resources/js/app.js']) {
    const file = manifest[entry]?.file;
    if (!file) throw new Error('Missing asset: ' + entry);
    for (const host of ['localhost', 'acme.localhost', 'beta.localhost']) {
        const status = execFileSync('curl', [
            '--noproxy', '*', '--silent', '--show-error', '--max-time', '15',
            '--output', '/dev/null', '--write-out', '%{http_code}',
            '--header', 'Host: ' + host + ':8000',
            'http://127.0.0.1:8000/build/' + file,
        ], { encoding: 'utf8' });
        if (status !== '200') throw new Error(host + ': ' + status);
        console.log('PASS: ' + host + '/build/' + file);
    }
}
JS
```

In the browser, open `acme.localhost:8000` and `beta.localhost:8000`: confirm different tenant IDs, successful assets in the Network panel, and no new session cookies from these pages. Confirm platform admin login and logout still work at `localhost:8000/admin`.

Restart normally, without deleting volumes:

```bash
docker compose restart app nginx
```

After initialization finishes, repeat Section 4 and confirm the tenant pages and platform login still work. A brief startup 502 is possible with the existing Compose startup ordering.

## Completion and review handoff

Provide the implementation diff, Section 4–6 command output, and browser confirmations. Include any unexpected failures. Do not mark the step complete until review passes.

The dedicated PostgreSQL/Pest environment remains deferred by the approved plan. This step uses real PostgreSQL and focused executable checks; do not run an unconfigured database-resetting test suite against development data. No new services, dependencies, business tables, or credential encryption are introduced.

References used: [Stancl identification](https://tenancyforlaravel.com/docs/v3/tenant-identification/), [Stancl routes](https://tenancyforlaravel.com/docs/v3/routes/), [database bootstrapping](https://tenancyforlaravel.com/docs/v3/tenancy-bootstrappers/), [Laravel routing](https://laravel.com/framework/docs/13.x/routing), [Laravel middleware](https://laravel.com/framework/docs/13.x/middleware), and the installed Laravel 13.30.1 / Stancl 3.10.1 source.
