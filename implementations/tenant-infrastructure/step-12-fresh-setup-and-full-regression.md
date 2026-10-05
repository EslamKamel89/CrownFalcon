# Step 12 — Fresh setup and full regression

Implement manually. Steps 1–11 are prerequisites. Follow the [approved milestone](../../docs/features/tenant-infrastructure/implementation.md#step-12--fresh-setup-and-full-regression). This document does not mark Step 12 complete.

Use only `docker-compose.testing.yaml`. Keep its main `.env` inheritance, isolated volumes, existing worker gate, and development images/configuration. Nginx tests make real internal HTTP requests; they must not use HTTP fakes or `withoutVite()` in the FPM process. No new dependencies are required. The accepted tenant-aware Livewire routing and testing-only `/test/ping`, `/test/context`, and `/test/livewire` routes must already be registered. Use these probes instead of asserting tenant home-page content. Livewire updates and scripts are allowed on registered tenant hosts; platform administration remains restricted.

## 1. Start Nginx with the test runner

In `docker-compose.testing.yaml`, replace the entire `tests:` service with:

```yaml
  tests:
    <<: *php
    profiles: [tests]
    user: www-data
    command: [php, artisan, "test"]
    depends_on:
      app:
        condition: service_healthy
      nginx:
        condition: service_started
      worker-central:
        condition: service_started
      worker-tenant:
        condition: service_started
```

From the repository root, validate immediately:

```bash
docker compose -f docker-compose.testing.yaml config --quiet
```

Expected: exit 0. Do not print the expanded Compose configuration; it includes inherited environment values.

## 2. Replace the skipped Nginx check

Create `tests/Support/NginxProbe.php` with the following complete contents:

```php
<?php

namespace Tests\Support;

use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\Factory;
use Illuminate\Http\Client\Response;
use RuntimeException;

final class NginxProbe
{
    public static function request(
        string $host,
        string $path = '/',
        string $method = 'GET'
    ): Response {
        return (new Factory)
            ->connectTimeout(2)
            ->timeout(10)
            ->withOptions([
                'allow_redirects' => false,
                'proxy' => '',
            ])
            ->withHeaders(['Host' => $host])
            ->send($method, url: 'http://nginx'.$path);
    }

    public static function ready(): void
    {
        $deadline = microtime(true) + 30;
        do {
            try {
                if (self::request(config('domains.platform'), '/up')->ok()) {
                    return;
                }
            } catch (ConnectionException) {
                // Nginx can start before its upstream is ready.
            }
            usleep(100000);
        } while (microtime(true) < $deadline);
        throw new RuntimeException('Nginx did not serve the platform health route within 30 seconds.');
    }
}
```

Replace **all** contents of `tests/Feature/TenantInfrastructure/Routing/NginxBoundaryTest.php` with:

```php
<?php

use GuzzleHttp\Cookie\CookieJar;
use Illuminate\Http\Client\Factory;
use Illuminate\Support\Facades\Storage;
use Livewire\Livewire;
use Tests\Support\NginxProbe as Web;

beforeEach(function (): void {
    Web::ready();
});

it('serves the platform and dynamically registered tenants through Nginx', function (): void {
    $platform = config('domains.platform');
    $a = $this->tenantFixtures->create();
    $b = $this->tenantFixtures->create();

    expect(Web::request($platform)->status())->toBe(200);
    expect(Web::request($platform, '/admin/login')->status())->toBe(200);
    foreach ([$a, $b] as $tenant) {
        $host = $tenant->domains()->value('domain').'.'.$platform;
        $ping = Web::request($host, '/test/ping');
        expect($ping->status())->toBe(200);
        expect($ping->body())->toBe('pong');

        $response = Web::request($host, '/test/context');
        expect($response->status())->toBe(200);
        expect($response->json('tenant_id'))->toBe($tenant->id);
        expect($response->json('database'))->toBe($tenant->tenancy_db_name);
        foreach (['/admin', '/admin/login', '/up'] as $path) {
            expect(Web::request($host, $path)->status())->toBe(404);
        }
        expect(Web::request($host, '/admin/login', 'POST')->status())->toBe(404);
    }
});

it('rejects unknown and invalid hosts through Nginx', function (): void {
    $platform = config('domains.platform');
    foreach (
        [
            'unknown-'.bin2hex(random_bytes(6)).'.'.$platform,
            'a.b.'.$platform,
            '-bad.'.$platform,
            'bad-.'.$platform,
            str_repeat('a', 64).'.'.$platform,
            'unrelated.invalid',
            '127.0.0.1',
        ] as $host
    ) {
        expect(Web::request($host, '/test/context')->status())->toBe(404, $host);
    }
});

it('executes tenant and platform Livewire updates through Nginx', function (): void {
    $a = $this->tenantFixtures->create();
    $b = $this->tenantFixtures->create();

    foreach ([$a, $b, null] as $tenant) {
        $host = ($tenant === null ? '' : $tenant->domains()->value('domain').'.').config('domains.platform');
        $script = Web::request($host, route('tenant-aware.livewire.script', [], false));
        expect($script->status())->toBe(200);
        expect($script->header('Content-Type'))->toContain('javascript');

        $client = (new Factory)->connectTimeout(2)->timeout(10)
            ->withOptions(['allow_redirects' => false, 'proxy' => '', 'cookies' => new CookieJar])
            ->withHeaders(['Host' => $host]);
        $initial = $client->get('http://nginx/test/livewire');
        expect($initial->status())->toBe(200);
        expect(preg_match('/wire:snapshot="([^"]+)"/', $initial->json('html'), $matches))->toBe(1);

        $response = $client->withHeaders(['X-Livewire' => 'true'])->post('http://nginx'.Livewire::getUpdateUri(), [
            '_token' => $initial->json('csrf_token'),
            'components' => [[
                'snapshot' => html_entity_decode($matches[1], ENT_QUOTES | ENT_HTML5, 'UTF-8'),
                'updates' => [],
                'calls' => [['path' => '', 'method' => 'increment', 'params' => []]],
            ]],
        ]);

        expect($response->status())->toBe(200);
        $snapshot = json_decode($response->json('components.0.snapshot'), true, flags: JSON_THROW_ON_ERROR);
        expect($snapshot['data']['tenantId'])->toBe($tenant?->id ?? 'central');
        expect($snapshot['data']['databaseName'])->toBe($tenant?->tenancy_db_name ?? config('database.connections.central.database'));
        expect($snapshot['data']['count'])->toBe(1);
    }
});

it('protects existing dotfiles project files private storage and other PHP files', function (): void {
    $platform = config('domains.platform');
    $tenant = $this->tenantFixtures->create();
    $name = 'step12-'.bin2hex(random_bytes(6));
    $secret = 'private-'.$name;
    $files = [
        public_path('.'.$name) => $secret,
        public_path($name.'.php') => '<?php echo "executed-'.$name.'";',
        base_path($name.'.txt') => $secret,
    ];
    $privateRoot = null;

    try {
        foreach ($files as $path => $content) {
            expect(file_put_contents($path, $content))->not->toBeFalse();
        }
        try {
            tenancy()->initialize($tenant);
            Storage::disk('local')->put($name.'.txt', $secret);
            $privateRoot = Storage::disk('local')->path($name.'.txt');
        } finally {
            tenancy()->end();
        }
        $privateUrl = '/'.ltrim(substr($privateRoot, strlen(base_path())), '/');
        foreach ([$platform, $tenant->domains()->value('domain').'.'.$platform] as $host) {
            foreach (
                [
                    '/.'.$name => 403,
                    '/.env' => 403,
                    '/'.$name.'.php' => 404,
                    '/'.$name.'.txt' => 404,
                    '/composer.json' => 404,
                    '/storage/'.$name.'.txt' => 404,
                    $privateUrl => 404,
                ] as $path => $status
            ) {
                $response = Web::request($host, $path);
                expect($response->status())->toBe($status, $host.$path);
                expect($response->body())->not->toContain($secret)->not->toContain('executed-'.$name);
            }
        }
        expect(Web::request($platform, '/index.php')->status())->toBe(200);
    } finally {
        foreach (array_keys($files) as $path) {
            if (is_file($path)) {
                unlink($path);
            }
        }
        if ($privateRoot !== null && is_file($privateRoot)) {
            unlink($privateRoot);
        }
    }
});

it('serves identical compiled assets on platform registered and unknown tenant hosts', function (): void {
    $platform = config('domains.platform');
    $tenant = $this->tenantFixtures->create();
    expect(is_file(public_path('hot')))->toBeFalse();
    expect(is_file(public_path('build/manifest.json')))->toBeTrue('Run npm run build before starting the testing app.');
    $manifest = json_decode(file_get_contents(public_path('build/manifest.json')), true, flags: JSON_THROW_ON_ERROR);
    $tenantHost = $tenant->domains()->value('domain').'.'.$platform;

    foreach (['resources/css/app.css', 'resources/js/app.js'] as $entry) {
        $file = $manifest[$entry]['file'] ?? null;
        expect($file)->toBeString();
        $path = '/build/'.$file;
        $expected = hash_file('sha256', public_path('build/'.$file));
        foreach ([$platform, $tenantHost, 'unknown-'.bin2hex(random_bytes(6)).'.'.$platform] as $host) {
            $response = Web::request($host, $path);
            expect($response->status())->toBe(200);
            expect(hash('sha256', $response->body()))->toBe($expected);
        }
        expect(Web::request('unrelated.invalid', $path)->status())->toBe(404);
    }
});
```

Build the shared assets and run the focused test immediately. Use a fresh **testing** copy so FPM sees the new files and build. The first command below deletes only the existing `crownfalcon-tests` test volumes, not development volumes.

```bash
npm ci
npm run build
docker compose -p crownfalcon-tests -f docker-compose.testing.yaml down --volumes --remove-orphans
docker compose -p crownfalcon-tests -f docker-compose.testing.yaml run --build --rm tests php artisan test --compact tests/Feature/TenantInfrastructure/Routing/NginxBoundaryTest.php
```

Expected: five passing Nginx tests, no skipped placeholder. These requests traverse Nginx and PHP-FPM, not Laravel's in-process test client. Static assets on an unknown but syntactically valid tenant hostname remain intentionally shared.

## 3. Add the fresh-stack check

This check runs outside Pest because it must inspect startup **before** the test base class runs migrations, and retain data while Docker containers are removed. It reuses the existing provisioning and queue probes. Its state is confined to a uniquely named, disposable Compose project.

Create `tests/Support/infrastructure-check.php`:

```php
<?php

use App\Models\Tenant;
use Illuminate\Contracts\Console\Kernel;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Redis;
use Illuminate\Support\Facades\Storage;
use PHPUnit\Framework\Assert;
use Symfony\Component\Process\Process;
use Tests\Support\NginxProbe;
use Tests\Support\ProvisioningProbe;
use Tests\Support\QueueProbe;
use Tests\Support\TenantFixtures;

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
    $files = $migrator->getMigrationFiles([database_path('migrations')]);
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

Create `tests/Support/check-infrastructure.sh`:

```bash
#!/usr/bin/env bash
set -euo pipefail
cd "$(dirname "$0")/../.."

project="crownfalcon-step12-$(date +%s)-$$"
compose() {
    docker compose -p "$project" -f docker-compose.testing.yaml "$@"
}
cleanup() {
    result=$?
    trap - EXIT
    if [[ $result -eq 0 ]]; then
        compose down --volumes --remove-orphans
    else
        compose down --remove-orphans || true
        echo "Failed: retained test volumes for project $project." >&2
        echo "After diagnosis, delete only that project's volumes with:" >&2
        echo "docker compose -p $project -f docker-compose.testing.yaml down --volumes --remove-orphans" >&2
    fi
    exit "$result"
}
trap cleanup EXIT
printf 'Disposable project: %s\n' "$project"

compose config --quiet
if [[ "${1:-}" == "--skip-build" && $# -eq 1 ]]; then
    compose up -d --wait --wait-timeout 240
elif [[ $# -eq 0 ]]; then
    compose up --build -d --wait --wait-timeout 240
else
    echo "Usage: bash tests/Support/check-infrastructure.sh [--skip-build]" >&2
    exit 2
fi
compose exec -T --user www-data app php tests/Support/infrastructure-check.php prepare

before_central="$(compose ps -q worker-central)"
before_tenant="$(compose ps -q worker-tenant)"
[[ -n "$before_central" && -n "$before_tenant" ]]
# Preserve every named volume while replacing all service containers.
compose down --remove-orphans
compose up -d --wait --wait-timeout 240
after_central="$(compose ps -q worker-central)"
after_tenant="$(compose ps -q worker-tenant)"
[[ -n "$after_central" && "$after_central" != "$before_central" ]]
[[ -n "$after_tenant" && "$after_tenant" != "$before_tenant" ]]
echo 'PASS: both worker container IDs changed'
compose exec -T --user www-data app php tests/Support/infrastructure-check.php verify

# An isolated one-off container has no existing FPM listener.
# Its child uses the real app entrypoint, with intentionally invalid test credentials.
compose run --rm --no-deps app php tests/Support/infrastructure-check.php failure

# The standalone persistence fixture intentionally survives across processes.
# Delete only this script's disposable project data before running Pest.
compose down --volumes --remove-orphans
compose run --rm tests php artisan test --compact --fail-on-skipped
printf 'PASS: fresh setup, persistence, container recreation, failed startup and complete regression\n'
```

Use `--skip-build` only when the current testing PHP image is already built; fresh volumes and every runtime check still run. No executable permission is required; invoke this script with Bash. It uses the same testing Compose file and creates no Docker socket mount. The cache probe expires after 30 minutes: run the script uninterrupted. Failure retains only its own volumes for diagnosis; success removes them.

## 4. Format and run the complete check

From the repository root:

```bash
vendor/bin/pint --dirty --format agent
bash -n tests/Support/check-infrastructure.sh
php -l tests/Support/NginxProbe.php
php -l tests/Support/infrastructure-check.php
php -l tests/Feature/TenantInfrastructure/Routing/NginxBoundaryTest.php
npm run build
bash tests/Support/check-infrastructure.sh
```

Expected: every `PASS:` message, a successful full suite, and no skipped Nginx test. No separate worker flag or web Compose override is required. Tests run serially. The isolated network requires the checkout's existing Composer dependencies; a fresh developer must complete the development startup below first.

A timeout, skipped test, or failed assertion is a failed check. Investigate it before proceeding. Do not delete development volumes to repair a testing failure.

## 5. Record the usable development instructions

Append the following section to `docs/features/tenant-infrastructure/README.md`. This is an operating guide, not a completion/status change:

````markdown
## Development setup and verification

Prerequisites: Docker with Compose v2, Git, and a Node version supported by the committed Vite dependency. Run commands from the repository root. Preserve `composer.lock` and `package-lock.json`.

### First startup

Create `.env` only if it does not exist. Preserve an existing `APP_KEY`.

```bash
test -f .env || cp .env.example .env
npm ci
npm run build
docker compose up --build -d --wait --wait-timeout 240
```

For a new `.env` with an empty `APP_KEY`, generate it once:

```bash
docker compose exec app php artisan key:generate --no-interaction
docker compose restart worker-central worker-tenant
```

The app entrypoint installs Composer dependencies and applies pending **central** migrations before PHP-FPM starts. PostgreSQL creates the platform database, restricted role and vector extension only on fresh database storage. Seeding is manual.

On a fresh platform database only:

```bash
docker compose exec app php artisan db:seed --no-interaction
docker compose exec app php artisan tenants:create-local acme --no-interaction
docker compose exec app php artisan tenants:create-local beta --no-interaction
```

The current seeder creates `admin@gmail.com` with the factory's local password `password`; it is not idempotent. Do not seed repeatedly. Use these credentials only for local development. Tenant creation is repeat-safe for a healthy existing tenant.

In a current Chrome or Firefox, open the platform at `http://localhost:8000`, log into `/admin`, then open `http://acme.localhost:8000` and `http://beta.localhost:8000`. Check that registered tenant pages render and an unregistered subdomain returns 404. Platform admin endpoints remain unavailable on tenant hosts. Livewire scripts and valid updates are available on registered tenant subdomains; snapshots from another tenant or the platform are rejected. Browser resolution is a manual check; internal Nginx tests supply the Host header and do not verify browser DNS.

Shared CSS and JavaScript are built once with `npm run build`. Stop a running Vite dev server and remove its stale `public/hot` file before verifying the compiled build. No tenant-specific Vite configuration is needed.

### Ordinary work and shutdown

```bash
docker compose up -d
npm run build
docker compose exec app php artisan migrate:status --database=central --no-interaction
docker compose down
```

`down` preserves named PostgreSQL and Redis volumes. Restarting the app applies pending central migrations; seeding remains manual. After changing the PHP image or copied entrypoint use `docker compose up --build -d`. After changing job code restart the worker containers with `docker compose restart worker-central worker-tenant`.

### Test checks

Tests inherit application settings from the main `.env`; only isolated targets/credentials and test environment/delivery settings are overridden. Configuration drift should fail a test, not be hidden by extra overrides.

Build assets, then run the existing single test stack:

```bash
npm run build
docker compose -f docker-compose.testing.yaml up --build -d --force-recreate app nginx worker-central worker-tenant
docker compose -f docker-compose.testing.yaml run --rm tests php artisan test --compact --fail-on-skipped
docker compose -f docker-compose.testing.yaml down
```

The testing app copies source and assets when it starts. Restart/recreate it after source or asset changes. For a clean regression run without stale copied files, use `bash tests/Support/check-infrastructure.sh`. This creates its own fresh project, checks startup and persistence, recreates containers with queued work, then runs the whole suite. It removes its own test volumes on success and retains them on failure for diagnosis.

### Destructive resets

Delete only the disposable test stack's volumes when intentionally resetting tests:

```bash
docker compose -p crownfalcon-tests -f docker-compose.testing.yaml down --volumes --remove-orphans
```

**Development reset — destroys development PostgreSQL and Redis data, including tenant databases:**

```bash
docker compose -p crownfalcon -f docker-compose.yaml down --volumes --remove-orphans
```

Development private files are bind-mounted from the checkout and are not deleted by the volume reset. Never use a destructive reset as a persistence check. Editing `.env` passwords does not rotate passwords already stored in PostgreSQL; preserve them or deliberately rotate them separately.
````

Replace all contents of `tests/commands.md` with:

````markdown
# Testing tenant infrastructure

From the repository root, with the main `.env` and Composer dependencies already initialized through development startup:

```bash
npm ci
npm run build
bash tests/Support/check-infrastructure.sh
```

This uses only `docker-compose.testing.yaml`, creates fresh isolated volumes, verifies startup/manual seeding and persisted data, recreates actual worker containers with jobs pending, checks failed initialization, then runs the complete suite without skipped tests. It deletes its own volumes after success. A failure prints the project name and cleanup command and retains that project's volumes for diagnosis.

For an ordinary suite run against the existing testing stack after refreshing the copied source:

```bash
docker compose -f docker-compose.testing.yaml up --build -d --force-recreate app nginx worker-central worker-tenant
docker compose -f docker-compose.testing.yaml run --rm tests php artisan test --compact --fail-on-skipped
docker compose -f docker-compose.testing.yaml down
```

Keep tests serial. Queue lifecycle checks control the existing worker startup gate themselves. Real Nginx checks require the shared `public/build` output. Main `.env` settings remain inherited so incompatible changes fail tests.

Normal `down` preserves data. To intentionally delete only the standard testing project's data:

```bash
docker compose -p crownfalcon-tests -f docker-compose.testing.yaml down --volumes --remove-orphans
```
````

## 6. Coverage and review handoff

Run the browser checks in the development guide separately. Report them as manual results; HTTP integration tests do not prove browser DNS resolution or interactive rendering.

| Accepted behavior | Required evidence |
| --- | --- |
| Development/testing service parity and safe isolated targets | `ComposeParityTest`, `TestEnvironmentTest`, `ConfigurationContractTest` |
| Fresh platform schema, pending migrations before FPM, seeding remains manual | `infrastructure-check.php prepare`, fresh Compose health dependencies |
| Initialization failure prevents readiness | `infrastructure-check.php failure` |
| Restricted platform login, pgvector, Redis connection separation | `PlatformInfrastructureTest` |
| Tenant provisioning, valid/invalid labels, tenant migrations, vector, hidden credentials, database privileges and cross-database denial | `CreateLocalTenantTest` |
| Repeat creation preserves data, inconsistent tenant refusal, rollback and lock release | `ProvisioningFailureTest`, `CreateLocalTenantTest`, infrastructure `prepare` |
| Concurrent provisioning | `ConcurrentProvisioningTest` |
| Subdomain identification, platform/package restrictions, unknown tenants and active User/registry connections | `HostRoutingTest`, `RequestIsolationTest` |
| Tenant Livewire updates/scripts and cross-context snapshot rejection | `TenantLivewireRoutingTest`, `NginxBoundaryTest` |
| Central restoration after requests and failures | `RequestIsolationTest`, `StateRecoveryTest` |
| Cache and context locks, session/cookie isolation, login/logout and private/shared files | `CacheIsolationTest`, `SessionIsolationTest`, `FilesystemIsolationTest` |
| Stancl queue payloads, central/tenant isolation, after-commit/rollback | `QueueIsolationTest` |
| Retries, failed jobs, bad tenant identity/credentials and post-attempt restoration | `QueueFailureTest` |
| Graceful worker-process restart | `WorkerLifecycleTest` |
| Actual container replacement with pending jobs; PostgreSQL, Redis and private-file persistence | `check-infrastructure.sh` container IDs plus `infrastructure-check.php verify` |
| Nginx host filtering, platform restrictions, existing protected files, PHP execution restriction, compiled shared assets | Five tests in `NginxBoundaryTest` |
| Browser wildcard resolution, admin login/logout and rendered shared assets | Manual development browser results |
| Complete application regression | Final full-suite result with `--fail-on-skipped` |

Send the implementation diff, focused Nginx result, full infrastructure-check output, Pint result, and manual browser results. Record any failure or limitation explicitly. Do not mark this step or the feature complete until review and verification succeed. Tenant authentication, encryption, production deployment/TLS/load balancing and production backups remain deferred.

References used: [Laravel HTTP client](https://laravel.com/docs/13.x/http-client), [Stancl queues](https://tenancyforlaravel.com/docs/v3/queues/), [Docker Compose down and volume handling](https://docs.docker.com/reference/cli/docker/compose/down/).
