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
use IslamDev\Core\Tenancy\Services\TenantDatabaseUnavailable;
use IslamDev\Core\Tests\Fixtures\RoutingPackage\src\RoutingFixtureProvider;
use IslamDev\Core\Tests\Helpers\RequestProbe;
use PHPUnit\Framework\Assert;
use Stancl\Tenancy\Tenancy;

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
            Assert::assertFalse($application->make(Tenancy::class)->initialized);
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
    foreach (['', 'step20-invalid-password'] as $password) {
        DB::connection('central')->table('tenants')->where('id', $a->id)->update(['tenancy_db_password' => $password]);
        config(['step20.controller_entered' => false]);
        $visit(RequestProbe::url('/__step20/context', $a))->assertInternalServerError();
        Assert::assertFalse(config('step20.controller_entered'));
        Exceptions::assertReported(TenantDatabaseUnavailable::class);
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
