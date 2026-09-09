# Step 2 — Nginx and Wildcard Subdomains

**Plan:** [Tenant infrastructure — Step 2](../../docs/features/tenant-infrastructure/implementation.md#step-2--nginx-and-wildcard-subdomains).

**Status:** Instructions only. Apply manually, then provide your diff and verification results. No application changes or runtime verification have been performed for this file.

**Output:** The platform and Filament use `http://crownfalcon.test:8000`. Arbitrary single-level subdomains resolve without configuration changes and return a controlled 404. Vite runs in Docker with live updates and a working compiled-assets mode.

Step 1 is complete on its recorded verification basis. This file follows the actual `docker-compose.yaml`, automatic app initialization, manual seeding, and `.env` credentials. Preserve `APP_KEY`, database credentials, and existing data. Do not reapply the original Step 1 proposal.

Run host commands from:

```shell
cd /Users/eslamkamel/Documents/my_projects/livewire/CrownFalcon
docker version
docker compose version
brew --version
python3 --version
```

Docker Desktop must be running. Homebrew and Python 3 are prerequisites. Inspected versions: Laravel 13.30.1, Filament 5.7.8, Stancl Tenancy 3.10.1, Vite 8.2.2, and Laravel Vite plugin 3.2.0. Preserve dependency manifests and lockfiles.

All repository paths below are relative to that directory.

| File | Action |
| --- | --- |
| `docker/dnsmasq/crownfalcon.conf` | Create |
| `docker/nginx/default.conf` | Replace |
| `docker-compose.yaml` | Apply the two exact edits below |
| `.env`, `.env.example` | Update only the listed settings |
| `config/domains.php` | Create |
| `config/tenancy.php` | Replace the central-domain block |
| `app/Http/Middleware/EnsurePlatformHost.php` | Generate, then replace |
| `bootstrap/app.php` | Replace |
| `routes/web.php`, `routes/tenant.php` | Replace |
| `app/Providers/Filament/AdminPanelProvider.php` | Insert one method call |
| `vite.config.js` | Replace |

The DNS setup also creates a Mac login agent and `/etc/resolver/crownfalcon.test`. These host files are not committed. No dedicated test environment or tenant provisioning is introduced.

## 1. Configure Wildcard DNS and Verify It

Use a dedicated dnsmasq process on loopback port 5354 so this setup does not replace an existing DNS service on port 53. macOS starts it at login; Docker remains responsible for the application services.

```shell
brew install dnsmasq
mkdir -p docker/dnsmasq
```

Create `docker/dnsmasq/crownfalcon.conf` with these complete contents:

```ini
port=5354
listen-address=127.0.0.1
bind-interfaces
no-hosts
no-resolv
address=/crownfalcon.test/127.0.0.1
local=/crownfalcon.test/
```

Install the dedicated login agent. This command uses the current repository location and Homebrew prefix on either Apple Silicon or Intel Macs:

```shell
"$(brew --prefix)/sbin/dnsmasq" --test --conf-file="$PWD/docker/dnsmasq/crownfalcon.conf"
python3 - <<'PY'
import pathlib
import plistlib
import subprocess

prefix = subprocess.check_output(['brew', '--prefix'], text=True).strip()
config = pathlib.Path('docker/dnsmasq/crownfalcon.conf').resolve(strict=True)
agent = pathlib.Path.home() / 'Library/LaunchAgents/dev.crownfalcon.dnsmasq.plist'
agent.parent.mkdir(parents=True, exist_ok=True)
agent.write_bytes(plistlib.dumps({
    'Label': 'dev.crownfalcon.dnsmasq',
    'ProgramArguments': [
        str(pathlib.Path(prefix) / 'sbin/dnsmasq'),
        '--keep-in-foreground',
        '--pid-file=',
        '--log-facility=-',
        f'--conf-file={config}',
    ],
    'RunAtLoad': True,
    'KeepAlive': True,
    'ThrottleInterval': 10,
}))
print(agent)
PY
launchctl bootout "gui/$(id -u)/dev.crownfalcon.dnsmasq" 2>/dev/null || true
launchctl bootstrap "gui/$(id -u)" "$HOME/Library/LaunchAgents/dev.crownfalcon.dnsmasq.plist"
```

The syntax check must succeed. Verify the DNS process before changing the Mac resolver:

```shell
dig @127.0.0.1 -p 5354 crownfalcon.test A +short
dig @127.0.0.1 -p 5354 invented-tenant.crownfalcon.test A +short
```

Both must print `127.0.0.1`. If either fails, inspect `launchctl print "gui/$(id -u)/dev.crownfalcon.dnsmasq"` and `lsof -nP -i :5354`; resolve the process or port error before continuing.

Install only this domain's resolver, preserving any existing file once:

```shell
sudo mkdir -p /etc/resolver
if [ -f /etc/resolver/crownfalcon.test ] && [ ! -e /etc/resolver/crownfalcon.test.before-step-02 ]; then
    sudo cp /etc/resolver/crownfalcon.test /etc/resolver/crownfalcon.test.before-step-02
fi
printf 'nameserver 127.0.0.1\nport 5354\n' | sudo tee /etc/resolver/crownfalcon.test >/dev/null
sudo dscacheutil -flushcache
sudo killall -HUP mDNSResponder
dscacheutil -q host -a name crownfalcon.test
dscacheutil -q host -a name invented-tenant.crownfalcon.test
```

Both system lookups must contain `127.0.0.1`. Use `dscacheutil` for the Mac resolver check; plain `dig` does not exercise its domain-specific resolver selection. DNS may resolve nested subdomains too; the HTTP host rules below reject them.

## 2. Configure Nginx and Platform Routing

Start the existing Step 1 services and generate the middleware before replacing files:

```shell
docker compose up -d
docker compose exec app php artisan make:middleware EnsurePlatformHost --no-interaction
```

Wait for app initialization if Artisan is not ready. If this middleware already exists, skip generation and replace its contents below.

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
    server_name crownfalcon.test "~^[a-z0-9](?:[a-z0-9-]{0,61}[a-z0-9])?\.crownfalcon\.test$";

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
APP_URL=http://crownfalcon.test:8000
PLATFORM_DOMAIN=crownfalcon.test
SESSION_DOMAIN=null
SESSION_SECURE_COOKIE=false
```

Keep all other settings, especially `APP_KEY` and database credentials. Do not commit `.env`. The domain contains no scheme or port. The Nginx, DNS, and Vite settings in this step intentionally use the same fixed development domain.

Create `config/domains.php`:

```php
<?php

return [
    'platform' => env('PLATFORM_DOMAIN', 'crownfalcon.test'),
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
        env('PLATFORM_DOMAIN', 'crownfalcon.test'),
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

Configuration checks must pass. Platform and admin routes must show `crownfalcon.test`. Pint may also format previously changed PHP files; retain those formatting changes for review. No migrations or seeding are required by this step.

Run this host-side HTTP check. It bypasses DNS deliberately, isolating routing failures from DNS failures:

```shell
python3 - <<'PY'
import subprocess

checks = [
    ('GET', 'crownfalcon.test', '/', '200'),
    ('GET', 'crownfalcon.test', '/admin/login', '200'),
    ('GET', 'invented-tenant.crownfalcon.test', '/', '404'),
    ('GET', 'another-new-tenant.crownfalcon.test', '/admin/login', '404'),
    ('POST', 'invented-tenant.crownfalcon.test', '/admin/login', '404'),
    ('POST', 'invented-tenant.crownfalcon.test', '/livewire/update', '404'),
    ('GET', 'a.b.crownfalcon.test', '/', '404'),
    ('GET', '-invalid.crownfalcon.test', '/', '404'),
    ('GET', 'unrelated.test', '/', '404'),
    ('GET', '127.0.0.1', '/admin/login', '404'),
    ('GET', 'crownfalcon.test', '/.env', '403'),
    ('GET', 'crownfalcon.test', '/composer.json', '404'),
    ('GET', 'crownfalcon.test', '/other.php', '404'),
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
curl --noproxy '*' --fail --silent --show-error --output /dev/null http://crownfalcon.test:8000/admin/login
curl --noproxy '*' --include http://invented-tenant.crownfalcon.test:8000/
```

The last request must return `404` with plain `Not Found`, without a debug page or session cookie. Open `http://crownfalcon.test:8000/admin/login` in the browser and sign in with the existing Step 1 administrator. The new hostname needs a new login; do not reseed the fixed-email administrator.

## 3. Add Docker-Based Vite and Verify Live Updates

In `docker-compose.yaml`, replace the exact final block:

```yaml
networks:
    application:
volumes:
    postgres_data:
```

with the following complete block. The `node` service belongs inside `services`, immediately after `nginx`:

```yaml
    node:
        image: node:24.14.0-bookworm-slim
        profiles: [frontend]
        init: true
        working_dir: /var/www/html
        environment:
            APP_URL: http://crownfalcon.test:8000
        command: [sh, -c, "npm ci && exec npm run dev"]
        ports:
            - "127.0.0.1:5173:5173"
        volumes:
            - .:/var/www/html
            - node_modules:/var/www/html/node_modules
        networks:
            - application

networks:
    application:
volumes:
    postgres_data:
    node_modules:
```

Replace `vite.config.js` completely:

```javascript
import { defineConfig } from 'vite';
import laravel from 'laravel-vite-plugin';
import { bunny } from 'laravel-vite-plugin/fonts';
import tailwindcss from '@tailwindcss/vite';

export default defineConfig({
    plugins: [
        laravel({
            input: ['resources/css/app.css', 'resources/js/app.js'],
            refresh: true,
            fonts: [
                bunny('Instrument Sans', {
                    weights: [400, 500, 600],
                }),
            ],
        }),
        tailwindcss(),
    ],
    server: {
        host: '0.0.0.0',
        port: 5173,
        strictPort: true,
        origin: 'http://crownfalcon.test:5173',
        allowedHosts: ['crownfalcon.test'],
        cors: {
            origin: /^http:\/\/(?:[a-z0-9](?:[a-z0-9-]{0,61}[a-z0-9])?\.)?crownfalcon\.test:8000$/,
        },
        ws: {
            host: 'crownfalcon.test',
            protocol: 'ws',
            clientPort: 5173,
        },
        watch: {
            usePolling: true,
            interval: 300,
            ignored: ['**/storage/framework/views/**'],
        },
    },
});
```

All pages use one Vite asset origin, `crownfalcon.test:5173`; its CORS rule accepts the platform and any valid single-level tenant origin on port 8000. No per-tenant Vite configuration is needed. Tenant pages remain unavailable until Step 4.

```shell
docker compose --profile frontend config --quiet
docker compose --profile frontend up -d node
docker compose logs --tail=60 node
```

Wait for Vite to report ready. `npm ci` installs the locked dependencies into the Docker volume; it does not reuse host `node_modules`. Existing font integration may download fonts, so npm installation and the first asset build require internet access.

```shell
docker compose exec node node --version
docker compose exec node cat public/hot
curl --noproxy '*' --fail --silent --show-error --output /dev/null http://crownfalcon.test:5173/@vite/client
```

Expect Node `v24.14.0`, a hot-file URL of `http://crownfalcon.test:5173`, and a successful client request. Vite must never write `0.0.0.0` or Docker service name `node` as the browser URL.

Verify allowed origins and an unrelated host:

```shell
curl --noproxy '*' --silent --show-error --dump-header - --output /dev/null -H 'Origin: http://crownfalcon.test:8000' http://crownfalcon.test:5173/resources/js/app.js
curl --noproxy '*' --silent --show-error --dump-header - --output /dev/null -H 'Origin: http://invented-tenant.crownfalcon.test:8000' http://crownfalcon.test:5173/resources/js/app.js
curl --noproxy '*' --silent --show-error --dump-header - --output /dev/null -H 'Origin: http://unrelated.test:8000' http://crownfalcon.test:5173/resources/js/app.js
curl --noproxy '*' --silent --show-error --output /dev/null --write-out '%{http_code}\n' -H 'Host: unrelated.test:5173' http://127.0.0.1:5173/@vite/client
```

The first two responses must include `Access-Control-Allow-Origin` matching their request origin. The third must have no such header. The final request must return `403`.

Open the platform homepage and confirm the browser Network panel loads `/@vite/client` and establishes a WebSocket connection to port 5173. To verify visible refresh without changing application behavior, temporarily replace this exact line in `resources/views/welcome.blade.php`:

```blade
        <title>{{ config('app.name', 'Laravel') }}</title>
```

with:

```blade
        <title>Step 2 refresh verified</title>
```

Save. The browser must refresh automatically and change its tab title. Restore the original line and confirm it refreshes again. Leave no verification-only view change in the diff. Filament uses its own published assets; its login check is separate from this homepage Vite check.

## 4. Verify Compiled Assets and Normal Restart

Stop Vite before building. Remove only its generated hot marker so Laravel switches to compiled assets:

```shell
docker compose stop node
docker compose run --rm --no-deps node sh -c 'rm -f public/hot && npm ci && npm run build'
docker compose exec app php artisan view:clear --no-interaction
docker compose exec app php -r 'if (file_exists("public/hot") || ! file_exists("public/build/manifest.json")) { exit(1); } echo "Compiled assets ready\n";'
```

Reload the platform homepage. CSS, JavaScript, and fonts must load without requests to port 5173. In the Network panel, the generated `/build/assets/` CSS and JavaScript must return 200. Verify admin login and rendering again.

Confirm ordinary restart retains the setup and data:

```shell
docker compose stop
docker compose up -d
docker compose ps
```

Wait for app initialization, then rerun the HTTP checks in section 2 and sign in again. The frontend profile stays off; compiled assets remain usable. A brief 502 during PHP-FPM initialization may occur. A persistent 502 is a failure to investigate.

Daily commands:

```shell
# Start the app using compiled assets.
docker compose up -d

# Start Vite when editing frontend files.
docker compose --profile frontend up -d node

# Stop all services, including Vite, without deleting volumes.
docker compose --profile frontend stop
```

After stopping Vite, repeat the compiled-assets command before expecting the application to serve the latest frontend changes. Never use `docker compose down -v` for this step: it deletes the development database volume.

## 5. Failure Handling and Review Handoff

- **DNS works with `dig` but not in the browser:** repeat the `dscacheutil` checks, inspect `scutil --dns`, and ensure browser secure-DNS or proxy settings are not bypassing the Mac resolver for this local domain.
- **App initialization or persistent 502:** inspect `docker compose logs --tail=80 app nginx`; retry only after initialization succeeds. Do not reset volumes or reseed to fix a routing problem.
- **419 after changing domains:** use the new platform hostname, clear its old cookies, and confirm `SESSION_DOMAIN=null`. Keep CSRF protection enabled.
- **Vite exits or assets fail:** inspect `docker compose logs --tail=80 node`. Confirm port 5173 is free, npm/font downloads succeeded, and `public/hot` contains the documented origin. After a forced shutdown, the compiled-assets command removes a stale hot marker.
- **Repository moved:** rerun the login-agent installation in section 1 so its configuration path points to the new location.

To undo only this step's Mac DNS integration:

```shell
launchctl bootout "gui/$(id -u)/dev.crownfalcon.dnsmasq" 2>/dev/null || true
rm -f "$HOME/Library/LaunchAgents/dev.crownfalcon.dnsmasq.plist"
if [ -f /etc/resolver/crownfalcon.test.before-step-02 ]; then
    sudo mv /etc/resolver/crownfalcon.test.before-step-02 /etc/resolver/crownfalcon.test
else
    sudo rm -f /etc/resolver/crownfalcon.test
fi
sudo dscacheutil -flushcache
sudo killall -HUP mDNSResponder
```

Provide the implementation diff, excluding `.env`, plus:

- DNS and system-resolver results for the platform and an invented tenant.
- Successful Nginx/config checks and the HTTP status-check output.
- Successful admin login on the platform and controlled 404 responses on tenant hosts.
- Vite origin/host-check results and observed automatic browser refresh.
- Successful asset build, compiled asset requests, and restart verification.

These checks complete this milestone only after review. They do not prove tenant database or session isolation, which belongs to later milestones. Dedicated PostgreSQL/Pest testing setup remains deferred until after tenant infrastructure. Do not generate Step 3 before reviewing the implementation and its results.

Configuration references: [Nginx server names](https://nginx.org/en/docs/http/server_names.html), [dnsmasq options](https://thekelleys.org.uk/dnsmasq/docs/dnsmasq-man.html), [Laravel middleware](https://laravel.com/framework/docs/13.x/middleware), [Filament panel configuration](https://filamentphp.com/docs/5.x/panel-configuration), and [Vite server options](https://vite.dev/config/server-options). macOS resolver syntax was checked against the local `resolver(5)` manual; installed package source was inspected where needed.
