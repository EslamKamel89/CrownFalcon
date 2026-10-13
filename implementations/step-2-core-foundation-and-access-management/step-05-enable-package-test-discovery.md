# Step 05 — Enable package test discovery

Status: instructions only; implementation and verification are pending.

Prerequisite: Steps 03–04 are reviewed and complete. Scope: [Step 05](../../docs/features/step-2-core-foundation-and-access-management/implementation.md#step-05--enable-package-test-discovery). Apply the changes below in order. The developer implements and verifies; this document does not claim execution.

## 1. Confirm the current setup and create the Unit directory

Run from the host checkout with the development Docker stack and initialized `.env` available:

```bash
cd /Users/eslamkamel/Documents/my_projects/livewire/CrownFalcon
git status --short
docker compose -f docker-compose.yaml exec -T app composer show --direct
docker compose -f docker-compose.yaml exec -T app php artisan make:class --help --no-interaction
mkdir -p plugins/islamdev/core/tests/Unit
touch plugins/islamdev/core/tests/Unit/.gitkeep
```

The inspected versions are PHP container 8.4.25, Laravel 13.30.1, Pest 5.1.3, Package Tools 1.93.3, and Stancl Tenancy 3.10.1. Preserve unrelated changes. `Unit/.gitkeep` is an empty file retaining the directory; this step does not add a placeholder Unit test.

Core's `autoload-dev` already maps `IslamDev\Core\Tests\` to `tests/`. Keep that mapping and the existing root test namespace mapping; no Composer manifest, dependency, or lock-file change is needed.

The loader file and its two helpers already reside in Core and stay in place. Existing tenancy infrastructure tests/support and root Docker/Nginx tooling are not moved. New discovery/bootstrap coverage follows separately in Step 06.

## 2. Add Core's shared test bootstrap

**Create** `plugins/islamdev/core/tests/bootstrap.php` with these complete contents:

```php
<?php

declare(strict_types=1);

require dirname(__DIR__, 4).'/tests/bootstrap.php';
```

This package entry point delegates to the unchanged root guard before autoloading. Root `tests/bootstrap.php` remains the single implementation of the isolated environment checks; do not copy or weaken them. `require` intentionally rechecks safety whenever this entry point is executed. Composer autoloading remains `require_once` inside the root guard.

The root Docker entrypoint and existing environment-level tools continue calling root `tests/bootstrap.php` directly. PHPUnit and Core's executable fixture will use the package entry point.

## 3. Add Core's application test base

Confirm the temporary generated path and final destination do not already exist. Generate a generic class, then move it into the package:

```bash
docker compose -f docker-compose.yaml exec -T app php artisan make:class CoreTestCase --no-interaction
mv app/CoreTestCase.php plugins/islamdev/core/tests/TestCase.php
```

**Replace** `plugins/islamdev/core/tests/TestCase.php` with these complete final contents:

```php
<?php

namespace IslamDev\Core\Tests;

use Tests\TestCase as ApplicationTestCase;

abstract class TestCase extends ApplicationTestCase
{
}
```

This provides a package-owned base while inheriting the existing safe application setup, real PostgreSQL migration checks, fixture ownership, and teardown. Do not copy those methods or introduce a new database reset strategy. Root tests keep their existing base. Later tenancy ownership moves can adjust this relationship without duplicating their infrastructure now.

Regenerate the development autoloader before Pest attempts to load the new class:

```bash
docker compose -f docker-compose.yaml exec -T app composer dump-autoload --dev --optimize --strict-psr --no-interaction
```

Expected: namespace validation and the existing application scripts pass. There is no dependency update. An initially stale optimized class map must not be mistaken for an incorrect Pest binding.

## 4. Bind Core Feature tests without changing root bindings

**Replace** `tests/Pest.php` with these complete contents:

```php
<?php

use IslamDev\Core\Tests\TestCase as CoreTestCase;
use Tests\TestCase;

pest()->extend(TestCase::class)->in('Feature');

pest()->extend(CoreTestCase::class)->in('../plugins/islamdev/core/tests/Feature');
```

Root Feature tests retain `Tests\TestCase`. All Core Feature tests now use Core's inherited application base, replacing the narrow PackageLoading-only binding. Root and Core Unit tests remain plain PHPUnit/Pest tests unless a later test explicitly requires another base. Do not add a package `Pest.php` with another overlapping binding.

## 5. Replace single-file discovery with full package suites

**Replace** root `phpunit.xml` with these complete contents:

```xml
<?xml version="1.0" encoding="UTF-8"?>
<phpunit xmlns:xsi="http://www.w3.org/2001/XMLSchema-instance"
         xsi:noNamespaceSchemaLocation="vendor/phpunit/phpunit/phpunit.xsd"
         bootstrap="plugins/islamdev/core/tests/bootstrap.php"
         colors="true"
>
    <testsuites>
        <testsuite name="Unit">
            <directory>tests/Unit</directory>
        </testsuite>
        <testsuite name="Feature">
            <directory>tests/Feature</directory>
        </testsuite>
        <testsuite name="CoreUnit">
            <directory>plugins/islamdev/core/tests/Unit</directory>
        </testsuite>
        <testsuite name="CoreFeature">
            <directory>plugins/islamdev/core/tests/Feature</directory>
        </testsuite>
    </testsuites>
    <source>
        <include>
            <directory>app</directory>
            <directory>plugins/islamdev/core/src</directory>
        </include>
    </source>
    <!-- <php>
        <env name="APP_ENV" value="testing"/>
        <env name="APP_MAINTENANCE_DRIVER" value="file"/>
        <env name="BCRYPT_ROUNDS" value="4"/>
        <env name="BROADCAST_CONNECTION" value="null"/>
        <env name="CACHE_STORE" value="array"/>
        <env name="DB_CONNECTION" value="sqlite"/>
        <env name="DB_DATABASE" value=":memory:"/>
        <env name="DB_URL" value=""/>
        <env name="MAIL_MAILER" value="array"/>
        <env name="QUEUE_CONNECTION" value="sync"/>
        <env name="SESSION_DRIVER" value="array"/>
        <env name="PULSE_ENABLED" value="false"/>
        <env name="TELESCOPE_ENABLED" value="false"/>
        <env name="NIGHTWATCH_ENABLED" value="false"/>
    </php> -->
</phpunit>
```

`CorePackageLoader` is replaced, not retained: leaving its explicit file entry alongside `CoreFeature` would create overlapping discovery. Existing root Unit/Feature directories remain intact. `CoreUnit` is initially empty; `CoreFeature` currently contains the four loader/availability cases. The Core source directory is included for coverage, without adding a coverage dependency.

The shared package bootstrap forwards to the exact existing root safety checks. The commented environment example stays inactive: do not enable SQLite, array caching, sync queues, or any alternative environment settings.

## 6. Use the shared bootstrap from Core's fresh-process fixture

**Replace** `plugins/islamdev/core/tests/Helpers/core-loader-boot.php` with these complete final contents:

```php
<?php

declare(strict_types=1);

use Illuminate\Contracts\Console\Kernel;
use Illuminate\Database\DatabaseManager;
use Illuminate\Foundation\Application;
use Illuminate\Foundation\Bootstrap\RegisterProviders;
use IslamDev\Core\CoreServiceProvider;
use Spatie\LaravelPackageTools\PackageServiceProvider;

require dirname(__DIR__).'/bootstrap.php';

$mode = $argv[1] ?? '';

if (! in_array($mode, ['inspect', 'cache'], true)) {
    throw new RuntimeException('Unknown Core loader probe mode.');
}

$configCache = getenv('APP_CONFIG_CACHE');

if (! is_string($configCache) || ! str_starts_with($configCache, '/work/core-loader-')) {
    throw new RuntimeException('Core loader probes require a private testing cache path.');
}

$app = require dirname(__DIR__, 5) . '/bootstrap/app.php';

$app->beforeBootstrapping(RegisterProviders::class, function (Application $application): void {
    $guard = function (DatabaseManager $database) use ($application): void {
        $drivers = array_unique(array_column(
            $application->make('config')->get('database.connections'),
            'driver',
        ));

        foreach ($drivers as $driver) {
            $database->extend($driver, function (array $configuration, string $name): never {
                throw new RuntimeException("Core loader boot attempted database access through {$name}.");
            });
        }
    };

    $application->resolving('db', $guard);

    if ($application->resolved('db')) {
        $guard($application->make('db'));
    }
});

$kernel = $app->make(Kernel::class);
$kernel->bootstrap();

if ($mode === 'cache') {
    $exitCode = $kernel->call('config:cache', ['--no-interaction' => true]);

    if ($exitCode !== 0 || ! is_file($configCache)) {
        throw new RuntimeException('Private config:cache failed: ' . $kernel->output());
    }

    echo json_encode(['cache_created' => true], JSON_THROW_ON_ERROR) . PHP_EOL;

    exit(0);
}

$provider = $app->getProvider(CoreServiceProvider::class);

if (! $provider instanceof CoreServiceProvider) {
    throw new RuntimeException('Core was not registered during application boot.');
}

$package = (new ReflectionProperty(PackageServiceProvider::class, 'package'))->getValue($provider);
$explicitProviders = require $app->bootstrapPath('providers.php');
$configuredProviders = $app->make('config')->get('app.providers', []);
$countCore = static fn(array $providers): int => count(array_filter(
    $providers,
    static fn(string $providerClass): bool => $providerClass === CoreServiceProvider::class,
));

$resolved = $app->make(CoreServiceProvider::class, ['app' => $app]);

if (! $resolved instanceof CoreServiceProvider) {
    throw new RuntimeException('The container could not resolve a Core class.');
}

if (class_exists('Nwidart\\Modules\\LaravelModulesServiceProvider')) {
    throw new RuntimeException('The obsolete Nwidart loader is still autoloadable.');
}

echo json_encode([
    'booted' => $app->isBooted(),
    'cached' => $app->configurationIsCached(),
    'package_name' => $package->name,
    'explicit_registrations' => $countCore($explicitProviders),
    'configured_registrations' => $countCore($configuredProviders),
    'registered_instances' => count($app->getProviders(CoreServiceProvider::class)),
], JSON_THROW_ON_ERROR) . PHP_EOL;
```

Only its initial safety-bootstrap include changes. It now calls `Core/tests/bootstrap.php`, which delegates to the unchanged root guard. The private cache paths, denied database access, actual provider observations, JSON protocol, and root application bootstrap path retain their existing behavior.

Do not edit the four existing tests or `CoreLoaderProbe.php`. Their unchanged cached and uncached checks exercise the new shared entry point when rerun.

## 7. Format and inspect discovery in the isolated stack

```bash
docker compose -f docker-compose.yaml exec -T app vendor/bin/pint --dirty --format agent
docker compose -f docker-compose.yaml exec -T app vendor/bin/pint plugins/islamdev/core/tests/bootstrap.php plugins/islamdev/core/tests/TestCase.php plugins/islamdev/core/tests/Helpers/core-loader-boot.php tests/Pest.php --format agent
git diff --check
```

Review formatter changes separately and preserve unrelated prior edits. The explicit paths include initially untracked PHP.

Use a new testing project and retain this host shell through cleanup:

```bash
core_discovery_test_project="crownfalcon-core-discovery-$(date +%s)-$$"
docker compose -p "$core_discovery_test_project" -f docker-compose.testing.yaml config --quiet
docker compose -p "$core_discovery_test_project" -f docker-compose.testing.yaml up --build -d --wait --wait-timeout 240
docker compose -p "$core_discovery_test_project" -f docker-compose.testing.yaml run --rm tests vendor/bin/pest --list-suites
docker compose -p "$core_discovery_test_project" -f docker-compose.testing.yaml run --rm tests vendor/bin/pest --list-tests --testsuite=CoreFeature
docker compose -p "$core_discovery_test_project" -f docker-compose.testing.yaml run --rm tests vendor/bin/pest --list-tests --testsuite=Feature
```

Expected: suites are `Unit`, `Feature`, `CoreUnit`, and `CoreFeature`. `CorePackageLoader` is absent. `CoreFeature` lists four cases, each once; the root Feature listing still includes existing infrastructure tests. Do not run the empty CoreUnit suite as a passing behavioral check; discovery for real Unit files will be exercised by subsequent coverage.

Check filtering and execute both a package and root test through the normal runner:

```bash
docker compose -p "$core_discovery_test_project" -f docker-compose.testing.yaml run --rm tests php artisan test --compact --testsuite=CoreFeature --filter='registers concrete Core' --fail-on-skipped
docker compose -p "$core_discovery_test_project" -f docker-compose.testing.yaml run --rm tests php artisan test --compact --testsuite=CoreFeature --fail-on-skipped
docker compose -p "$core_discovery_test_project" -f docker-compose.testing.yaml run --rm tests php artisan test --compact tests/Feature/TenantInfrastructure/Platform/ConfigurationContractTest.php --fail-on-skipped
docker compose -p "$core_discovery_test_project" -f docker-compose.testing.yaml run --rm tests php artisan test --compact tests/Unit/TenantInfrastructure/Platform/TestEnvironmentTest.php --fail-on-skipped
```

Expected: the filtered run executes one case, CoreFeature executes all four, and root configuration/environment-guard tests pass without skips. Core tests continue to receive the inherited fixture and application lifecycle, including real tenant transitions.

Check the new package entry point still refuses development execution. Run this command separately; its nonzero result is expected:

```bash
docker compose -f docker-compose.yaml exec -T app php plugins/islamdev/core/tests/bootstrap.php
```

Expected: `Unsafe test environment: APP_ENV` before application/autoloader execution. Do not change environment variables to bypass the rejection. This is an immediate check; Step 06 adds dedicated discovery/shared-bootstrap coverage.

If a file changes after a failure, refresh the copied test source before rerunning:

```bash
docker compose -p "$core_discovery_test_project" -f docker-compose.testing.yaml up -d --force-recreate --wait --wait-timeout 240 app nginx worker-central worker-tenant
docker compose -p "$core_discovery_test_project" -f docker-compose.testing.yaml run --rm tests php artisan test --compact --testsuite=CoreFeature --fail-on-skipped
```

A missing Core TestCase indicates an autoload/path issue; correct it and rebuild the development autoloader before refreshing copied source. Duplicate listings indicate overlapping PHPUnit discovery. Unsafe-environment failures must be resolved through the testing stack, never by bypassing the guard.

## 8. Run regression and clean up

After the focused checks pass:

```bash
docker compose -p "$core_discovery_test_project" -f docker-compose.testing.yaml run --rm tests php artisan test --compact --fail-on-skipped
```

Expected: all existing tests are discovered once and pass. With the inspected checkout's unchanged test set, the previous baseline was 118 tests; investigate unexpected count changes. No new behavior test is added by this implementation step.

After successful regression, delete only this disposable project's resources:

```bash
docker compose -p "$core_discovery_test_project" -f docker-compose.testing.yaml down --volumes --remove-orphans
```

On failure, preserve the project volumes for diagnosis and retain its name for eventual cleanup. Never delete development volumes or reset development databases.

For the existing startup/persistence/worker lifecycle checks, run the unchanged root harness:

```bash
npm ci
npm run build
bash tests/Support/check-infrastructure.sh
```

The build prepares assets for existing infrastructure checks. The harness manages its own isolated project and removes its resources on success; failure output identifies its diagnostic cleanup command. Root environment-level tooling and safety checks remain in place.

## 9. Provide review evidence

Send the complete diff for the shared bootstrap, Core TestCase, root Pest/XML wiring, and fixture include change; include the empty Unit directory marker. Supply autoload/Pint results, suite/test listings, filtered and focused outputs, expected development rejection, full-suite result, and root harness output. Do not include credentials or `.env` contents.

Acceptance: full Core Unit/Feature directories are discovered without overlapping loader registration, Core Feature tests use the package-owned application base, package/shared entry points preserve existing environment safety, root tests/filtering remain available, and existing regression passes.

Do not mark Step 05 complete from these generated instructions. Review the developer's actual diff/results before preparing Step 06. Do not edit tracking or move tenancy infrastructure tests/support during this increment.

## Reference and scope notes

Core development autoloading is already implemented; no fabricated lock-file contents or extra Composer mappings are required. Shared bootstrapping deliberately forwards to root environment-owned safety logic; it does not move that logic or introduce a second guard.

The package-owned tests, explicit root suites, and root Pest binding follow the Aureus patterns previously inspected at revision `070cacc4ec39939ac3ddbf3f62cbad8bbd0000a9`: [PHPUnit discovery](https://github.com/aureuserp/aureuserp/blob/070cacc4ec39939ac3ddbf3f62cbad8bbd0000a9/phpunit.xml) and [Pest binding](https://github.com/aureuserp/aureuserp/blob/070cacc4ec39939ac3ddbf3f62cbad8bbd0000a9/tests/Pest.php). The Core application base and guarded shared bootstrap are CrownFalcon adaptations; do not import upstream ERP installation, global transactions, or environment overrides.

Pest's external-directory/base-class binding was checked against [official configuration documentation](https://pestphp.com/docs/configuring-tests). Boost search is unavailable in this session; installed source and sufficient previously inspected documentation are used for existing APIs. No implementation commands or runtime tests have been executed by generating this file.
