# Step 2 — Nginx and Wildcard Subdomains

**Plan:** [Tenant infrastructure — Step 2](../../docs/features/tenant-infrastructure/implementation.md#step-2--nginx-and-wildcard-subdomains).

**Status:** Revised instructions only; awaiting manual implementation and verification.

**Output:** Platform and Filament at `http://localhost:8000`; dynamic tenant hosts such as `http://acme.localhost:8000` return a controlled 404 until tenant resolution is implemented. Nginx serves one shared asset build from `public/build`.

This replaces the earlier Step 2 proposal. No dnsmasq, Mac login agent, Node container, Vite configuration change, or per-tenant build is required. Preserve the existing asset workflow and dependency lockfiles.

Step 1 remains complete on its recorded verification basis. Keep its `docker-compose.yaml`, automatic initialization, manual seeding, credentials, and database volume.

## 1. Start and Check Local Subdomains

Run host commands from the repository root:

```shell
cd /Users/eslamkamel/Documents/my_projects/livewire/CrownFalcon
docker compose up -d
```

In a current Chrome or Firefox browser, open `http://localhost:8000` and `http://invented-tenant.localhost:8000`. At this checkpoint, the tenant page may show a Laravel error or the existing demo behavior; the check is that the browser reaches local Nginx rather than reporting a name-resolution error. Browser handling of `*.localhost` supplies loopback resolution without DNS installation.

If your browser does not resolve the invented subdomain, use a current Chrome or Firefox and retry before proceeding. The curl checks later use explicit host headers or `--resolve` so they also work with command-line resolvers that do not recognize `*.localhost`. Those checks alone do not prove browser resolution.

All file paths below are relative to the repository root.

| File | Action |
| --- | --- |
| `docker/nginx/default.conf` | Replace |
| `docker-compose.yaml` | Replace one port binding |
| `.env`, `.env.example` | Update four settings |
| `config/domains.php` | Create |
| `config/tenancy.php` | Replace the central-domain block |
| `app/Http/Middleware/EnsurePlatformHost.php` | Generate, then replace |
| `bootstrap/app.php` | Replace |
| `routes/web.php`, `routes/tenant.php` | Replace |
| `app/Providers/Filament/AdminPanelProvider.php` | Insert one method call |

## 2. Restrict Platform Requests and Accept Subdomains

Generate the middleware before editing:

```shell
docker compose exec app php artisan make:middleware EnsurePlatformHost --no-interaction
```

Wait for Step 1 initialization to finish if Artisan is not ready. If the middleware already exists, skip generation and replace its contents below.

### Nginx

Replace `docker/nginx/default.conf` completely:

```nginx
server {
    listen 80 default_server;
    server_name _;
    return 404;
}

server {
    listen 80;
    server_name localhost "~^[a-z0-9](?:[a-z0-9-]{0,61}[a-z0-9])?\.localhost$";

    root /var/www/html/public;
    index index.php;
    charset utf-8;

    location / {
        try_files $uri $uri/ /index.php?$query_string;
    }

    location = /index.php {
        include fastcgi_params;
        fastcgi_pass app:9000;
        fastcgi_param SCRIPT_FILENAME $document_root/index.php;
        fastcgi_param DOCUMENT_ROOT $document_root;
    }

    location ~ \.php$ {
        return 404;
    }

    location ~ /\.(?!well-known).* {
        deny all;
    }
}
```

In `docker-compose.yaml`, replace this exact Nginx port entry:

```yaml
            - "8000:80"
```

with:

```yaml
            - "127.0.0.1:8000:80"
```

### Environment and Central Domain

In both `.env` and `.env.example`, set these keys to the following values. Replace existing lines for these keys; add missing keys once:

```dotenv
APP_URL=http://localhost:8000
PLATFORM_DOMAIN=localhost
SESSION_DOMAIN=null
SESSION_SECURE_COOKIE=false
```

Keep all other settings, especially `APP_KEY` and database credentials. Do not commit `.env`. The domain contains no scheme or port. Nginx uses the same development domain.

Create `config/domains.php`:

```php
<?php

return [
    'platform' => env('PLATFORM_DOMAIN', 'localhost'),
];
```

In `config/tenancy.php`, replace exactly:

```php
    'central_domains' => [
        '127.0.0.1',
        'localhost',
    ],
```

with:

```php
    'central_domains' => [
        env('PLATFORM_DOMAIN', 'localhost'),
    ],
```

### Host Boundary

Replace `app/Http/Middleware/EnsurePlatformHost.php` completely:

```php
<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class EnsurePlatformHost
{
    public function handle(Request $request, Closure $next): Response
    {
        if ($request->getHost() !== config('domains.platform')) {
            return response('Not Found', 404, [
                'Content-Type' => 'text/plain; charset=UTF-8',
            ]);
        }

        return $next($request);
    }
}
```

All tenant hosts are intentionally unavailable at this milestone. This global guard rejects them before platform sessions and package handlers execute, including POST requests. Step 4 will replace this temporary platform-only boundary when tenant resolution is implemented. It performs no tenant lookup or database switching.

Replace `bootstrap/app.php` completely:

```php
<?php

use App\Http\Middleware\EnsurePlatformHost;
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
        $middleware->prepend(EnsurePlatformHost::class);
    })
    ->withExceptions(function (Exceptions $exceptions): void {
        $exceptions->shouldRenderJsonWhen(
            fn (Request $request) => $request->is('api/*') || $request->expectsJson(),
        );
    })->create();
```

Replace `routes/web.php` completely:

```php
<?php

use Illuminate\Support\Facades\Route;

Route::domain(config('domains.platform'))->group(function (): void {
    Route::view('/', 'welcome')->name('platform.home');
});
```

Replace `routes/tenant.php` completely. Its existing unscoped demo route must not compete with the platform homepage:

```php
<?php

declare(strict_types=1);

// Tenant routes are registered in Step 4, together with tenant database resolution.
```

In `app/Providers/Filament/AdminPanelProvider.php`, replace this exact chain segment:

```php
            ->id('admin')
            ->path('admin')
```

with:

```php
            ->id('admin')
            ->domain(config('domains.platform'))
            ->path('admin')
```

Keep the rest of the provider unchanged. No tenancy event, model, or migration changes are needed.

### Checkpoint: HTTP Routing

```shell
docker compose config --quiet
docker compose exec app php artisan config:clear --no-interaction
docker compose exec app php artisan route:clear --no-interaction
docker compose exec app vendor/bin/pint --dirty --format agent
docker compose up -d --force-recreate nginx
docker compose exec nginx nginx -t
docker compose exec app php artisan route:list --path=admin --method=GET
docker compose exec app php artisan route:list --name=platform.home
```

Configuration checks must pass. Platform and admin routes must show `localhost`. Pint may also format previously changed PHP files; retain those formatting changes for review. No migrations or seeding are required by this step.

Run this host-side HTTP check. It bypasses DNS deliberately, isolating routing failures from DNS failures:

```shell
python3 - <<'PY'
import subprocess

checks = [
    ('GET', 'localhost', '/', '200'),
    ('GET', 'localhost', '/admin/login', '200'),
    ('GET', 'invented-tenant.localhost', '/', '404'),
    ('GET', 'another-new-tenant.localhost', '/admin/login', '404'),
    ('POST', 'invented-tenant.localhost', '/admin/login', '404'),
    ('POST', 'invented-tenant.localhost', '/livewire/update', '404'),
    ('GET', 'a.b.localhost', '/', '404'),
    ('GET', '-invalid.localhost', '/', '404'),
    ('GET', 'unrelated.test', '/', '404'),
    ('GET', '127.0.0.1', '/admin/login', '404'),
    ('GET', 'localhost', '/.env', '403'),
    ('GET', 'localhost', '/composer.json', '404'),
    ('GET', 'localhost', '/other.php', '404'),
]
for method, host, path, expected in checks:
    actual = subprocess.check_output([
        'curl', '--noproxy', '*', '--silent', '--show-error',
        '--max-time', '15', '--output', '/dev/null', '--write-out', '%{http_code}',
        '--request', method, '--header', f'Host: {host}:8000',
        f'http://127.0.0.1:8000{path}',
    ], text=True)
    print(f'{method} {host}{path}: {actual} (expected {expected})')
    assert actual == expected
PY
curl --noproxy '*' --fail --silent --show-error --output /dev/null http://localhost:8000/admin/login
curl --noproxy '*' --resolve invented-tenant.localhost:8000:127.0.0.1 --include http://invented-tenant.localhost:8000/
```

The last request must return `404` with plain `Not Found`, without a debug page or session cookie. Open `http://localhost:8000/admin/login` in the browser and sign in with the existing Step 1 administrator. Do not reseed the fixed-email administrator.

## 3. Build and Verify Shared Assets

Use your existing host Node/npm installation. Stop any running `npm run dev` process with Ctrl-C. From the repository root:

```shell
npm ci
rm -f public/hot
npm run build
docker compose exec app php artisan view:clear --no-interaction
```

`npm ci` installs the locked dependencies; it can be skipped when they are already installed and match the lockfile. Removing the generated `public/hot` marker tells Laravel to use compiled assets. Do not change `vite.config.js`, add services, or create a build per tenant.

Reload `http://localhost:8000`. In the browser Network panel, confirm generated `/build/assets/` CSS and JavaScript return 200, with no requests to a Vite development server. Sign in at `http://localhost:8000/admin/login` using the existing administrator.

Verify that an invented tenant host can serve the same public build while its application pages remain unavailable:

```shell
node --input-type=module - <<'JS'
import fs from 'node:fs';
import { execFileSync } from 'node:child_process';

const manifest = JSON.parse(fs.readFileSync('public/build/manifest.json', 'utf8'));
for (const entry of ['resources/css/app.css', 'resources/js/app.js']) {
    const file = manifest[entry]?.file;
    if (!file) throw new Error('Missing asset entry: ' + entry);
    for (const host of ['localhost', 'invented-tenant.localhost']) {
        const status = execFileSync('curl', [
            '--noproxy', '*', '--silent', '--show-error', '--max-time', '15',
            '--output', '/dev/null', '--write-out', '%{http_code}',
            '--header', 'Host: ' + host + ':8000',
            'http://127.0.0.1:8000/build/' + file,
        ], { encoding: 'utf8' });
        console.log(host + '/build/' + file + ': ' + status);
        if (status !== '200') throw new Error('Asset request failed');
    }
}
JS
```

Only public shared assets are served on unknown tenant hosts. Dynamic requests still return 404. Tenant-private files are outside this shared build.

## 4. Restart and Send Results

```shell
docker compose stop
docker compose up -d
```

After app initialization finishes, verify platform login, an invented tenant's 404, and compiled assets again. No DNS or Nginx edits are needed when trying a second new subdomain such as `another-tenant.localhost`.

Normal development uses `docker compose up -d`, `npm run build` after asset changes, and `docker compose stop`. Do not delete volumes or run migrations/seeding again for this step.

If a check fails:

- **Persistent 502:** inspect `docker compose logs --tail=80 app nginx`. A brief startup 502 may occur while PHP-FPM initializes.
- **419 at login:** confirm `SESSION_DOMAIN=null`, clear old localhost cookies, and retry. Keep CSRF protection enabled.
- **Missing assets:** confirm the build succeeded and `public/hot` is absent. Existing font downloads may require internet access during the build.
- **Subdomain name-resolution error:** repeat the browser check in section 1; an explicit curl host override does not fix browser resolution.

Send the diff (excluding `.env`) and these results:

- Platform and two invented subdomains reach Nginx in the browser.
- Configuration checks and HTTP status checks pass.
- Platform admin login succeeds; tenant GET and POST requests return controlled 404 responses.
- One shared asset build loads on both platform and tenant hosts.
- Behavior still works after restart.

Step 2 remains pending until review and verification. Tenant creation is Step 3; tenant resolution is Step 4. Dedicated testing infrastructure remains deferred.

References: [localhost browser handling](https://developer.mozilla.org/en-US/docs/Web/Security/Defenses/Secure_Contexts), [Nginx server names](https://nginx.org/en/docs/http/server_names.html), and [Laravel middleware](https://laravel.com/framework/docs/13.x/middleware).
