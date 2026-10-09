# Step 9 — Subdomain Routing and Request Isolation Tests

Implement manually from the repository root. Scope: [Step 9](../../docs/features/tenant-infrastructure/implementation.md#step-9--subdomain-routing-and-request-isolation-tests). These instructions are not a claim of completed tests.

Keep the Step 7 test stack and main `.env` inheritance. Use existing tenant fixtures and Stancl middleware; no application routes, authentication features, dependencies, or production configuration change. Ordinary tests need neither Nginx nor built assets. The separate web check below is required before Step 9 completion.

## 1. Create the request tests

Generate these files, then replace their contents with the code below:

```bash
docker compose exec app php artisan make:test TenantInfrastructure/Routing/HostRoutingTest --pest --no-interaction
docker compose exec app php artisan make:test TenantInfrastructure/Routing/RequestIsolationTest --pest --no-interaction
docker compose exec app php artisan make:test TenantInfrastructure/Routing/NginxBoundaryTest --pest --no-interaction
```

Create this helper in the existing support directory. Its diagnostic routes exist only in the current test application's route collection, never in production route files. The temporary table proves actual connection selection without creating tenant user tables.

Create `tests/Support/RequestProbe.php` with this complete content:

```php
<?php

namespace Tests\Support;

use App\Models\Tenant;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Route;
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

Replace `tests/Feature/TenantInfrastructure/Routing/HostRoutingTest.php` with this complete content:

```php
<?php

use Livewire\Livewire;
use Tests\Support\RequestProbe as Probe;

it('serves the platform home and guest login only on the platform domain', function () {
    $this->get(Probe::url())->assertOk();
    $this->get(Probe::url('/admin/login'))->assertOk();
    $this->get(Probe::url('/up'))->assertOk();
    $this->get(Probe::url('/admin'))->assertRedirect();
    Probe::assertCentral();
});

it('serves dynamically registered tenant home pages with their own identities', function () {
    $a = $this->tenantFixtures->create();
    $this->get(Probe::url('/', $a))->assertOk()->assertSee($a->id);
    Probe::assertCentral();
    $b = $this->tenantFixtures->create();
    $this->get(Probe::url('/', $b))->assertOk()->assertSee($b->id)->assertDontSee($a->id);
    Probe::assertCentral();
});

it('returns 404 for an unregistered subdomain', function () {
    $host = 'unknown-'.bin2hex(random_bytes(6)).'.'.config('domains.platform');
    $this->get('http://'.$host.'/')->assertNotFound();
    Probe::assertCentral();
});

it('rejects hosts outside the single-level platform boundary', function (string $prefix) {
    $host = $prefix.config('domains.platform');
    $this->get('http://'.$host.'/')->assertNotFound();
    Probe::assertCentral();
})->with(['nested' => 'a.b.', 'leading hyphen' => '-bad.', 'trailing hyphen' => 'bad-.', 'too long' => str_repeat('a', 64).'.', 'unrelated' => 'unrelated-']);

it('blocks platform and package endpoints before tenant dispatch', function () {
    $tenant = $this->tenantFixtures->create();
    foreach ([['GET', '/admin'], ['GET', '/admin/login'], ['POST', '/admin/login'], ['GET', '/up'], ['POST', Livewire::getUpdateUri()]] as [$method, $path]) {
        $this->call($method, Probe::url($path, $tenant))->assertNotFound();
        Probe::assertCentral();
    }
});

it('rejects unknown tenant paths and unsupported home methods', function () {
    $tenant = $this->tenantFixtures->create();
    $this->get(Probe::url('/does-not-exist', $tenant))->assertNotFound();
    Probe::assertCentral();
    $this->post(Probe::url('/', $tenant))->assertMethodNotAllowed();
    Probe::assertCentral();
});
```

Livewire 4's update URL is discovered through `Livewire::getUpdateUri()`; do not replace it with `/livewire/update`. An unsupported method on the tenant home route currently yields 405; unknown hosts and blocked platform endpoints yield 404.

Run the first focused suite:

```bash
docker compose -f docker-compose.testing.yaml run --rm tests vendor/bin/pest tests/Feature/TenantInfrastructure/Routing/HostRoutingTest.php --compact
```

## 2. Verify connection selection and recovery across requests

Replace `tests/Feature/TenantInfrastructure/Routing/RequestIsolationTest.php` with this complete content:

```php
<?php

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Exceptions;
use Tests\Support\RequestProbe as Probe;

it('isolates consecutive A B and platform requests in the same application', function () {
    $a = $this->tenantFixtures->create();
    $b = $this->tenantFixtures->create();
    $table = Probe::table();
    Probe::routes($table);
    $ids = [$a->id, $b->id];
    sort($ids);
    try {
        Probe::seed($table, 'central');
        Probe::seed($table, 'tenant-a', $a);
        Probe::seed($table, 'tenant-b', $b);
        foreach ([[$a, 'tenant-a'], [$b, 'tenant-b'], [null, 'central'], [$a, 'tenant-a']] as [$tenant, $marker]) {
            $this->getJson(Probe::url('/__step9/context', $tenant))
                ->assertOk()
                ->assertJsonPath('tenant', $tenant?->id)
                ->assertJsonPath('database', $tenant?->tenancy_db_name ?? config('database.connections.central.database'))
                ->assertJsonPath('marker', $marker)
                ->assertJsonPath('user_connection', $tenant === null ? 'central' : 'tenant')
                ->assertJsonPath('registry_connection', 'central')
                ->assertJsonPath('domain_connection', 'central')
                ->assertJsonPath('registry_ids', $ids);
            Probe::assertCentral();
        }
    } finally {
        Probe::dropCentralTable($table);
    }
});

it('restores central context after a tenant controller throws', function () {
    $tenant = $this->tenantFixtures->create();
    $table = Probe::table();
    Probe::routes($table);
    Exceptions::fake();
    try {
        Probe::seed($table, 'central');
        $this->getJson(Probe::url('/__step9/throw', $tenant))->assertInternalServerError();
        Exceptions::assertReported(fn (RuntimeException $exception): bool => $exception->getMessage() === 'Intentional Step 9 controller failure');
        Probe::assertCentral();
        $this->getJson(Probe::url('/__step9/context'))->assertOk()->assertJsonPath('marker', 'central');
        Probe::assertCentral();
    } finally {
        Probe::dropCentralTable($table);
    }
});

it('fails before the controller on broken tenant credentials and recovers for the next request', function (string $password) {
    $broken = $this->tenantFixtures->create();
    $healthy = $this->tenantFixtures->create();
    $original = $broken->tenancy_db_password;
    $table = Probe::table();
    Probe::routes($table);
    Exceptions::fake();
    try {
        Probe::seed($table, 'central');
        Probe::seed($table, 'healthy', $healthy);
        DB::connection('central')->table('tenants')->where('id', $broken->id)->update(['tenancy_db_password' => $password]);
        config(['step9.controller_entered' => false]);
        $this->getJson(Probe::url('/__step9/context', $broken))->assertInternalServerError();
        expect(config('step9.controller_entered'))->toBeFalse();
        Exceptions::assertReported(fn (Throwable $exception): bool => $exception instanceof PDOException || $exception instanceof LogicException);
        Probe::assertCentral();
        $this->getJson(Probe::url('/__step9/context', $healthy))->assertOk()->assertJsonPath('marker', 'healthy');
        Probe::assertCentral();
        $this->getJson(Probe::url('/__step9/context'))->assertOk()->assertJsonPath('marker', 'central');
        Probe::assertCentral();
    } finally {
        DB::connection('central')->table('tenants')->where('id', $broken->id)->update(['tenancy_db_password' => $original]);
        Probe::dropCentralTable($table);
    }
})->with(['missing password' => '', 'invalid password' => 'step9-wrong-password']);
```

These tests intentionally issue several requests in one application instance to exercise the cleanup contract. They use real connections and middleware; only exception reporting is intercepted. Session/cache/file behavior remains Step 10's scope.

```bash
docker compose -f docker-compose.testing.yaml run --rm tests vendor/bin/pest tests/Feature/TenantInfrastructure/Routing/RequestIsolationTest.php --compact
```

## 3. Add an optional real web-server test stack

The existing Nginx file is mounted unchanged. The app server and test runner share test PostgreSQL/Redis, while Nginx reads only the app server's disposable public directory. No host port is published.

Create the following additional Compose file. It must be combined with `docker-compose.testing.yaml`, never with development Compose. `app` extends the base file's test service and therefore inherits its main `.env` plus test isolation overrides.

Create `docker-compose.testing.web.yaml` with this complete content:

```yaml
services:
  app:
    extends:
      file: docker-compose.testing.yaml
      service: tests
    command: ["php-fpm", "-F"]
    volumes:
      - test_public:/var/www/html/public
    healthcheck:
      test: ["CMD", "php", "-r", "exit(@fsockopen('127.0.0.1', 9000) ? 0 : 1);"]
      interval: 2s
      timeout: 3s
      retries: 30
      start_period: 10s

  nginx:
    image: nginx:1.28.0
    volumes:
      - test_public:/var/www/html/public:ro
      - ./docker/nginx/default.conf:/etc/nginx/conf.d/default.conf:ro
    depends_on:
      app:
        condition: service_healthy
    networks: [testing]

  tests:
    environment:
      TEST_NGINX_URL: http://nginx
    depends_on:
      nginx:
        condition: service_started

volumes:
  test_public:
```

Replace the test entrypoint as below. The ordinary Pest path is unchanged. The PHP-FPM branch copies the existing compiled assets and creates two disposable files that make Nginx protection checks meaningful. Nothing is written back to `/source`.

Replace `docker/php/test-entrypoint.sh` with this complete content:

```bash
#!/usr/bin/env bash
set -euo pipefail

mkdir -p /var/www/html /work
tar -C /source \
    --exclude='./.git' --exclude='./.env*' --exclude='./auth.json' \
    --exclude='./node_modules' --exclude='./storage' \
    --exclude='./bootstrap/cache' --exclude='./public/build' \
    --exclude='./public/hot' --exclude='./public/storage' \
    --exclude='./.phpunit.cache' \
    -cf - . | tar -C /var/www/html -xf -

cd /var/www/html
mkdir -p bootstrap/cache storage/framework/cache/data storage/framework/sessions \
    storage/framework/views storage/logs storage/app/private storage/app/public
printf 'crownfalcon-tests\n' > /work/test-environment
: > .env
php tests/bootstrap.php

if [[ "${1:-}" == "php-fpm" ]]; then
    if [[ ! -f /source/public/build/manifest.json ]]; then
        echo 'Build the shared assets with npm run build before running Nginx tests.' >&2
        exit 1
    fi
    rm -rf public/build
    cp -R /source/public/build public/build
    printf '<?php echo "STEP9_PHP_EXECUTED";\n' > public/step9-probe.php
    printf 'STEP9_PRIVATE_FILE\n' > public/.step9-private
    php artisan migrate --database=central --no-interaction
    chown -R www-data:www-data storage bootstrap/cache
    exec "$@"
fi

exec php "$@"
```

## 4. Add the real Nginx tests

Without the web Compose file these tests are explicitly skipped. They must run without skips in the web verification command below. The HTTP client makes real requests only to the internal test Nginx service and follows no redirects.

Replace `tests/Feature/TenantInfrastructure/Routing/NginxBoundaryTest.php` with this complete content:

```php
<?php

use GuzzleHttp\Client;
use Livewire\Livewire;

beforeEach(function () {
    if (getenv('TEST_NGINX_URL') === false) {
        $this->markTestSkipped('Run with docker-compose.testing.web.yaml for real Nginx checks.');
    }
    expect(getenv('TEST_NGINX_URL'))->toBe('http://nginx');
});

function step9WebRequest(string $host, string $path = '/', string $method = 'GET'): \Psr\Http\Message\ResponseInterface
{
    $client = new Client([
        'base_uri' => 'http://nginx',
        'http_errors' => false,
        'allow_redirects' => false,
        'connect_timeout' => 5,
        'timeout' => 15,
        'proxy' => '',
    ]);

    return $client->request($method, $path, ['headers' => ['Host' => $host]]);
}

it('serves platform and new tenant pages through the unchanged Nginx configuration', function () {
    $platform = config('domains.platform');
    expect(step9WebRequest($platform)->getStatusCode())->toBe(200);
    expect(step9WebRequest($platform, '/admin/login')->getStatusCode())->toBe(200);
    $a = $this->tenantFixtures->create();
    $hostA = $a->domains()->value('domain').'.'.$platform;
    $response = step9WebRequest($hostA);
    expect($response->getStatusCode())->toBe(200);
    expect((string) $response->getBody())->toContain($a->id);
    $b = $this->tenantFixtures->create();
    $hostB = $b->domains()->value('domain').'.'.$platform;
    $response = step9WebRequest($hostB);
    expect($response->getStatusCode())->toBe(200);
    expect((string) $response->getBody())->toContain($b->id)->not->toContain($a->id);
    foreach ([['GET', '/admin/login'], ['POST', '/admin/login'], ['POST', Livewire::getUpdateUri()], ['GET', '/up']] as [$method, $path]) {
        expect(step9WebRequest($hostA, $path, $method)->getStatusCode())->toBe(404);
    }
});

it('rejects unknown and malformed hosts through Nginx', function () {
    $platform = config('domains.platform');
    foreach (['unknown-'.bin2hex(random_bytes(6)).'.'.$platform, 'a.b.'.$platform, '-bad.'.$platform, 'bad-.'.$platform, 'unrelated-'.$platform, '127.0.0.1'] as $host) {
        expect(step9WebRequest($host)->getStatusCode())->toBe(404);
    }
});

it('blocks real hidden and PHP files and files outside the public root', function () {
    $platform = config('domains.platform');
    foreach ([['/.env', 403], ['/.step9-private', 403], ['/composer.json', 404], ['/step9-probe.php', 404]] as [$path, $status]) {
        $response = step9WebRequest($platform, $path);
        expect($response->getStatusCode())->toBe($status);
        expect((string) $response->getBody())->not->toContain('STEP9_PRIVATE_FILE')->not->toContain('STEP9_PHP_EXECUTED');
    }
});

it('serves the same built CSS and JavaScript for platform registered and unknown tenant hosts', function () {
    $manifest = json_decode(file_get_contents('/source/public/build/manifest.json'), true, flags: JSON_THROW_ON_ERROR);
    $tenant = $this->tenantFixtures->create();
    $platform = config('domains.platform');
    $hosts = [$platform, $tenant->domains()->value('domain').'.'.$platform, 'unknown-'.bin2hex(random_bytes(6)).'.'.$platform];
    foreach (['resources/css/app.css', 'resources/js/app.js'] as $entry) {
        $file = $manifest[$entry]['file'] ?? null;
        expect($file)->toBeString();
        $expected = file_get_contents('/source/public/build/'.$file);
        foreach ($hosts as $host) {
            $response = step9WebRequest($host, '/build/'.$file);
            expect($response->getStatusCode())->toBe(200);
            expect(hash('sha256', (string) $response->getBody()))->toBe(hash('sha256', $expected));
        }
    }
});
```

## 5. Run the complete verification

Run ordinary tests first; only the four real-Nginx tests should be skipped:

```bash
docker compose -f docker-compose.testing.yaml run --rm tests vendor/bin/pest tests/Feature/TenantInfrastructure/Routing --compact
```

Build shared assets using the existing workflow, then start the optional test web server. Run `npm ci` only if dependencies have not been installed. No separate Vite setup or tenant-specific build is introduced.

```bash
npm run build
docker compose -f docker-compose.testing.yaml -f docker-compose.testing.web.yaml up -d --build --wait app nginx
docker compose -f docker-compose.testing.yaml -f docker-compose.testing.web.yaml run --rm tests vendor/bin/pest tests/Feature/TenantInfrastructure/Routing --compact
```

Expected: all routing tests pass, including the four Nginx checks, with no skips. `.env` supplies the platform domain. The current actual Nginx configuration supports `localhost` and single-level `*.localhost`; if `.env` specifies another domain without a matching Nginx change, the real HTTP test should fail instead of hiding that mismatch.

Format and rerun the complete suite:

```bash
docker compose exec app vendor/bin/pint --dirty --format agent
docker compose -f docker-compose.testing.yaml -f docker-compose.testing.web.yaml up -d --force-recreate --wait app nginx
docker compose -f docker-compose.testing.yaml -f docker-compose.testing.web.yaml run --rm tests vendor/bin/pest --compact
docker compose -f docker-compose.testing.yaml -f docker-compose.testing.web.yaml run --rm tests vendor/bin/pest tests/Feature/TenantInfrastructure/Routing --compact
```

Recreating the app refreshes its disposable code copy. Recreate it again after changing source or rebuilding assets while debugging. A failed test should be reported and corrected, not replaced with a weaker status assertion. Do not run these suites in parallel with provisioning tests.

Collect logs if a real HTTP check fails:

```bash
docker compose -f docker-compose.testing.yaml -f docker-compose.testing.web.yaml logs --tail=80 app nginx
```

After collecting results, discard only the test stack and its public volume:

```bash
docker compose -f docker-compose.testing.yaml -f docker-compose.testing.web.yaml down --volumes
```

Use both testing files for shutdown while the optional web stack exists. Do not use development Compose for test cleanup. Development data, production routes, Nginx configuration, and application middleware are not modified by this step.

## Coverage and review handoff

| Required behavior | Coverage |
| --- | --- |
| Platform home, public admin login, protected dashboard redirect | `HostRoutingTest` |
| Dynamic tenant registration and correct tenant identity | Application and Nginx page tests |
| Unknown/malformed/unrelated hosts; unsupported paths/methods | Host routing and Nginx boundary tests |
| Platform-only Filament, actual Livewire update endpoint, domainless health route | Blocked endpoint tests |
| Actual tenant database selection and shared User connection | Consecutive request probe test |
| Registry/domain models remain central during tenant requests | Context response assertions |
| A → B → platform → A in one process | Consecutive request test |
| Controller exceptions and broken credentials restore central context | Failure and recovery tests |
| Broken credentials fail before controller rather than falling back centrally | Controller-entry assertion and 500 response |
| Dotfiles, project-root files, non-front-controller PHP blocked | Real Nginx tests with actual disposable files |
| Shared built CSS/JS across all allowed hosts | Manifest-driven content hash checks |

Share the implementation diff, focused request results, no-skip web results, repeat routing run, and complete-suite results. Mention any `.env` configuration issue surfaced by the tests. Step 9 remains pending until those results and the diff are reviewed; Step 10 is not generated here.

Sources: [Laravel HTTP tests](https://laravel.com/framework/docs/13.x/http-tests), [Livewire 4 installation and update endpoint](https://livewire.laravel.com/docs/4.x/installation), [Stancl testing](https://tenancyforlaravel.com/docs/v3/testing/), [Docker Compose extends](https://docs.docker.com/compose/how-tos/multiple-compose-files/extends/). The installed Livewire API was also inspected for `getUpdateUri()`.
