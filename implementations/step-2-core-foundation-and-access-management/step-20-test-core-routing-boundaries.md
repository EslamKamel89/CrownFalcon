# Step 20 — Test Core routing boundaries

Implement [Step 20 of the Core plan](../../docs/features/step-2-core-foundation-and-access-management/implementation.md#step-20--test-core-routing-boundaries). Step 19 was accepted on 2026-11-09 with developer-reported passing checks. Apply these test files manually and return the diff and results before advancing to Step 21.

Add the six files below. The existing Composer test namespace and Core Pest discovery cover them. The fixture package lives inside Core's test fixtures and registers only in the child processes created by this test. Its provider extends the real shared provider and declares routes with Package Tools. Platform and tenant contributions share a URI and a short route name under distinct package and scope prefixes.

The test builds the real Laravel route cache with no tenant initialized, then boots another process to execute requests against that cache. A test command subclass changes only fresh-application creation so the test provider is present during cache construction. Laravel's cache compilation, serialization, loading, and request matching remain active. All private cache paths are owned by the test. Existing routing, partial-bootstrap, Livewire, and Nginx coverage remains part of verification.

Inspected versions are Laravel 13.30.1, Package Tools 1.93.3, Stancl Tenancy 3.10.1, and Pest 5.1.3. Boost documentation was consulted for package routes and HTTP kernel handling. [Laravel package routes](https://laravel.com/docs/13.x/packages#routes)

## 1. Prepare the test files

Run from the repository root with the development app running.

```bash
docker compose -f docker-compose.yaml exec -T app composer show --direct --no-interaction
docker compose -f docker-compose.yaml exec -T app php artisan make:class --help --no-interaction
docker compose -f docker-compose.yaml exec -T app php artisan make:test --help --no-interaction
docker compose -f docker-compose.yaml exec -T app php artisan make:class RoutingFixtureProvider --no-interaction
docker compose -f docker-compose.yaml exec -T app php artisan make:class RoutingFixtureController --no-interaction
docker compose -f docker-compose.yaml exec -T app php artisan make:class CoreRoutingProbe --no-interaction
docker compose -f docker-compose.yaml exec -T app php artisan make:test --pest CoreRoutingBoundariesTest --no-interaction
mkdir -p plugins/islamdev/core/tests/Fixtures/RoutingPackage/src plugins/islamdev/core/tests/Fixtures/RoutingPackage/routes
mv app/RoutingFixtureProvider.php plugins/islamdev/core/tests/Fixtures/RoutingPackage/src/RoutingFixtureProvider.php
mv app/RoutingFixtureController.php plugins/islamdev/core/tests/Fixtures/RoutingPackage/src/RoutingFixtureController.php
mv app/CoreRoutingProbe.php plugins/islamdev/core/tests/Helpers/CoreRoutingProbe.php
mv tests/Feature/CoreRoutingBoundariesTest.php plugins/islamdev/core/tests/Feature/Tenancy/Routing/CoreRoutingBoundariesTest.php
```

Replace the generated placeholders with the following complete contents. Create the route file and permanent child-process helper directly at their stated paths.

## 2. Declare the test package

Create `plugins/islamdev/core/tests/Fixtures/RoutingPackage/src/RoutingFixtureProvider.php` with the complete contents below.

```php
<?php

namespace IslamDev\Core\Tests\Fixtures\RoutingPackage\src;

use IslamDev\Core\PackageServiceProvider;
use Spatie\LaravelPackageTools\Package;

final class RoutingFixtureProvider extends PackageServiceProvider
{
    public function configurePackage(Package $package): void
    {
        $package->name('routing-fixture')->hasRoutes('web');
    }
}
```

Create `plugins/islamdev/core/tests/Fixtures/RoutingPackage/src/RoutingFixtureController.php` with the complete contents below.

```php
<?php

namespace IslamDev\Core\Tests\Fixtures\RoutingPackage\src;

use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use IslamDev\Core\Tenancy\Models\Tenant;
use Stancl\Tenancy\Database\Models\Domain;

final class RoutingFixtureController
{
    public function __invoke(Request $request): JsonResponse
    {
        config(['step20.controller_entered' => true]);

        return response()->json([
            'route' => $request->route()->getName(),
            'tenant' => tenancy()->initialized ? (string) tenant()->getTenantKey() : null,
            'database' => DB::selectOne('SELECT current_database() AS name')->name,
            'registry_connection' => (new Tenant)->getConnection()->getName(),
            'domain_connection' => (new Domain)->getConnection()->getName(),
            'registry_count' => Tenant::query()->count(),
        ]);
    }
}
```

Create `plugins/islamdev/core/tests/Fixtures/RoutingPackage/routes/web.php` with the complete contents below.

```php
<?php

use Illuminate\Support\Facades\Route;
use IslamDev\Core\Tests\Fixtures\RoutingPackage\src\RoutingFixtureController;

Route::domain(config('domains.platform'))
    ->middleware('core.platform')
    ->name('routing-fixture.platform.')
    ->group(function (): void {
        Route::get('/__step20/context', RoutingFixtureController::class)->name('context');
    });

Route::domain('{tenant}.'.config('domains.platform'))
    ->middleware('core.tenant')
    ->where(['tenant' => '[a-z0-9](?:[a-z0-9-]{0,61}[a-z0-9])?'])
    ->name('routing-fixture.tenant.')
    ->group(function (): void {
        Route::get('/__step20/context', RoutingFixtureController::class)->name('context');
    });
```

## 3. Own the private caches and child processes

Create `plugins/islamdev/core/tests/Helpers/CoreRoutingProbe.php` with the complete contents below.

```php
<?php

namespace IslamDev\Core\Tests\Helpers;

use Illuminate\Filesystem\Filesystem;
use RuntimeException;
use Symfony\Component\Process\Process;

final class CoreRoutingProbe
{
    private string $directory;

    public function __construct()
    {
        require base_path('tests/bootstrap.php');
        $this->directory = '/work/core-routing-'.bin2hex(random_bytes(12));

        if (! mkdir($this->directory, 0700)) {
            throw new RuntimeException('Could not create private routing caches.');
        }
    }

    /**
     * @param list<string> $tenantIds
     * @return array<string, mixed>
     */
    public function run(string $mode, array $tenantIds = []): array
    {
        $process = new Process(
            [PHP_BINARY, base_path('plugins/islamdev/core/tests/Helpers/core-routing-boot.php'), $mode, ...$tenantIds],
            base_path(),
            [
                'APP_CONFIG_CACHE' => $this->directory.'/config.php',
                'APP_SERVICES_CACHE' => $this->directory.'/services.php',
                'APP_PACKAGES_CACHE' => $this->directory.'/packages.php',
                'APP_EVENTS_CACHE' => $this->directory.'/events.php',
                'APP_ROUTES_CACHE' => $this->directory.'/routes.php',
            ],
        );
        $process->setTimeout(90);
        $process->mustRun();
        $result = json_decode($process->getOutput(), true, 512, JSON_THROW_ON_ERROR);

        if (! is_array($result)) {
            throw new RuntimeException('Invalid routing probe response.');
        }

        return $result;
    }

    public function cleanup(): void
    {
        if (! (new Filesystem)->deleteDirectory($this->directory)) {
            throw new RuntimeException('Could not remove private routing caches.');
        }
    }
}
```

Create `plugins/islamdev/core/tests/Helpers/core-routing-boot.php` with the complete contents below.

```php
<?php

declare(strict_types=1);

use Illuminate\Contracts\Console\Kernel as ConsoleKernel;
use Illuminate\Contracts\Http\Kernel as HttpKernel;
use Illuminate\Filesystem\Filesystem;
use Illuminate\Foundation\Application;
use Illuminate\Foundation\Bootstrap\RegisterProviders;
use Illuminate\Foundation\Console\RouteCacheCommand;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Exceptions;
use Illuminate\Support\Facades\Facade;
use Illuminate\Testing\TestResponse;
use IslamDev\Core\Tenancy\Models\Tenant;
use IslamDev\Core\Tests\Fixtures\RoutingPackage\src\RoutingFixtureProvider;
use IslamDev\Core\Tests\Helpers\RequestProbe;
use PHPUnit\Framework\Assert;

require dirname(__DIR__).'/bootstrap.php';

$mode = $argv[1] ?? '';
$cache = getenv('APP_ROUTES_CACHE');
if (
    ! in_array($mode, ['uncached', 'cache', 'cached'], true)
    || ! is_string($cache)
    || preg_match('#\A/work/core-routing-[a-f0-9]{24}/routes\.php\z#', $cache) !== 1
) {
    throw new RuntimeException('Unsafe routing probe arguments.');
}

function step20Application(): Application
{
    $application = require dirname(__DIR__, 5).'/bootstrap/app.php';
    $application->afterBootstrapping(RegisterProviders::class, function (Application $app): void {
        $app->register(RoutingFixtureProvider::class);
    });
    $application->make(ConsoleKernel::class)->bootstrap();

    return $application;
}

$app = step20Application();
RequestProbe::assertCentral();

if ($mode === 'cache') {
    Assert::assertFileDoesNotExist($cache);
    $command = new class(new Filesystem) extends RouteCacheCommand
    {
        protected function getFreshApplication(): Application
        {
            $application = step20Application();
            Assert::assertFalse($application->make('tenancy')->initialized);
            Facade::clearResolvedInstances();
            Facade::setFacadeApplication($this->laravel);

            return $application;
        }
    };
    $kernel = $app->make(ConsoleKernel::class);
    $kernel->registerCommand($command);
    Assert::assertSame(0, $kernel->call('route:cache', ['--no-interaction' => true]), $kernel->output());
    Assert::assertFileExists($cache);
    echo json_encode(['cache_created' => true], JSON_THROW_ON_ERROR).PHP_EOL;
    exit(0);
}

Assert::assertSame($mode === 'cached', $app->routesAreCached());
$ids = array_slice($argv, 2);
Assert::assertCount(2, $ids);
$a = Tenant::query()->findOrFail($ids[0]);
$b = Tenant::query()->findOrFail($ids[1]);
Assert::assertNotSame($a->id, $b->id);
$centralDatabase = config('database.connections.central.database');
$registryCount = Tenant::query()->count();
$routes = $app->make('router')->getRoutes();
$manifest = [];
foreach ([
    'platform.home',
    'tenant.home',
    'routing-fixture.platform.context',
    'routing-fixture.tenant.context',
    'tenant-aware.livewire.update',
    'tenant-aware.livewire.script',
] as $name) {
    $matches = array_values(array_filter($routes->getRoutes(), fn ($route): bool => $route->getName() === $name));
    Assert::assertCount(1, $matches, $name);
    $manifest[$name] = [$matches[0]->uri(), $matches[0]->getDomain(), $matches[0]->methods()];
}
Assert::assertSame(config('domains.platform'), parse_url(route('routing-fixture.platform.context'), PHP_URL_HOST));
Assert::assertSame('/__step20/context', parse_url(route('routing-fixture.platform.context'), PHP_URL_PATH));
$tenantUrl = route('routing-fixture.tenant.context', ['tenant' => $a->domains()->value('domain')]);
Assert::assertSame($a->domains()->value('domain').'.'.config('domains.platform'), parse_url($tenantUrl, PHP_URL_HOST));
Assert::assertSame('/__step20/context', parse_url($tenantUrl, PHP_URL_PATH));

$http = $app->make(HttpKernel::class);
$visit = function (string $url) use ($http): TestResponse {
    $request = Request::create($url, 'GET', server: ['HTTP_ACCEPT' => 'application/json']);
    $response = $http->handle($request);
    $http->terminate($request, $response);
    RequestProbe::assertCentral();
    Assert::assertNull(tenancy()->getBootstrappersUsing);

    return TestResponse::fromBaseResponse($response);
};

$results = [];
foreach (['a' => $a, 'b' => $b, 'platform' => null, 'a-again' => $a] as $label => $tenant) {
    $response = $visit(RequestProbe::url('/__step20/context', $tenant));
    $response->assertOk()->assertExactJson([
        'route' => $tenant === null ? 'routing-fixture.platform.context' : 'routing-fixture.tenant.context',
        'tenant' => $tenant?->id,
        'database' => $tenant?->tenancy_db_name ?? $centralDatabase,
        'registry_connection' => 'central',
        'domain_connection' => 'central',
        'registry_count' => $registryCount,
    ]);
    $results[$label] = $response->json();
    $home = $visit(RequestProbe::url('/', $tenant))->assertOk();
    if ($tenant !== null) {
        $home->assertSee((string) $tenant->id);
    }
}

$platform = config('domains.platform');
$visit('http://missing-'.bin2hex(random_bytes(6)).'.'.$platform.'/__step20/context')->assertNotFound();
$visit('http://nested.invalid.'.$platform.'/__step20/context')->assertNotFound();
$visit(RequestProbe::url('/admin/login', $a))->assertNotFound();

$original = $a->tenancy_db_password;
Exceptions::fake();
try {
    foreach (['' => LogicException::class, 'step20-invalid-password' => PDOException::class] as $password => $exception) {
        DB::connection('central')->table('tenants')->where('id', $a->id)->update(['tenancy_db_password' => $password]);
        config(['step20.controller_entered' => false]);
        $visit(RequestProbe::url('/__step20/context', $a))->assertInternalServerError();
        Assert::assertFalse(config('step20.controller_entered'));
        Exceptions::assertReported($exception);
        $visit(RequestProbe::url('/__step20/context', $b))->assertOk()
            ->assertJsonPath('tenant', $b->id)->assertJsonPath('database', $b->tenancy_db_name);
        $visit(RequestProbe::url('/__step20/context'))->assertOk()
            ->assertJsonPath('tenant', null)->assertJsonPath('database', $centralDatabase);
    }
} finally {
    DB::connection('central')->table('tenants')->where('id', $a->id)->update(['tenancy_db_password' => $original]);
}
$visit(RequestProbe::url('/__step20/context', $a))->assertOk()->assertJsonPath('tenant', $a->id);
echo json_encode(['manifest' => $manifest, 'requests' => $results, 'recovered' => true], JSON_THROW_ON_ERROR).PHP_EOL;
```

## 4. Compare the two request paths

Create `plugins/islamdev/core/tests/Feature/Tenancy/Routing/CoreRoutingBoundariesTest.php` with the complete contents below.

```php
<?php

use IslamDev\Core\Tests\Helpers\CoreRoutingProbe;

it('preserves Core and contributed route boundaries with and without a tenant-free route cache', function (): void {
    $a = $this->tenantFixtures->create();
    $b = $this->tenantFixtures->create();
    $probe = new CoreRoutingProbe;

    try {
        $ids = [(string) $a->id, (string) $b->id];
        $uncached = $probe->run('uncached', $ids);
        expect($probe->run('cache'))->toBe(['cache_created' => true]);
        $cached = $probe->run('cached', $ids);

        expect($uncached['recovered'])->toBeTrue();
        expect($cached)->toBe($uncached);
    } finally {
        $probe->cleanup();
    }
});
```

## 5. Format and verify

Run from the repository root. Keep tests serial. Use the isolated Compose environment and its real PostgreSQL and Redis services. The disposable project below owns its volumes. The asset build supplies the real home views and Nginx checks. The test itself owns its route caches and removes them in `finally`.

```bash
docker compose -f docker-compose.yaml exec -T app vendor/bin/pint --dirty --format agent
git diff --check

bash <<'BASH'
set -euo pipefail
npm ci
npm run build
step20_project="crownfalcon-step20-$(date +%s)-$$"
compose() {
    docker compose -p "${step20_project:?}" -f docker-compose.testing.yaml "$@"
}
cleanup() {
    result=$?
    trap - EXIT
    if [[ $result -eq 0 ]]; then
        compose down --volumes --remove-orphans
    else
        compose down --remove-orphans || true
        printf 'Retained test project %s. After diagnosis, remove its volumes with:\n' "$step20_project" >&2
        printf 'docker compose -p %s -f docker-compose.testing.yaml down --volumes --remove-orphans\n' "$step20_project" >&2
    fi
    exit "$result"
}
trap cleanup EXIT
printf 'Disposable test project %s\n' "$step20_project"
compose config --quiet
compose up --build -d --wait --wait-timeout 240 app nginx worker-central worker-tenant
compose run --rm tests vendor/bin/pest --compact --fail-on-skipped     plugins/islamdev/core/tests/Feature/Tenancy/Routing/CoreRoutingBoundariesTest.php
compose run --rm tests vendor/bin/pest --compact --fail-on-skipped     --filter='HostRoutingTest|RequestIsolationTest|TenantLivewireRoutingTest|StateRecoveryTest|NginxBoundaryTest'
compose run --rm tests php artisan test --compact --fail-on-skipped
BASH
```

The new test must pass alone, the existing focused checks must pass, and the full suite must pass without skips. Child-process assertions appear through the parent process failure message and are excluded from the parent assertion count. A child assertion or timeout fails the test. On an interrupted run, stop the disposable project before removing its retained volumes using the printed command. Those volumes contain the test caches and database resources.

Supply the diff and all three test outputs, including the full suite's test/assertion totals and skip count. Confirm formatting, whitespace checks, and cleanup succeeded. Step 20 completion requires review of the applied files and those results. Steps 19–20 can then be recorded as a completed pair.
