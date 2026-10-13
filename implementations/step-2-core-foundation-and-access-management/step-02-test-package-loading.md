# Step 02 — Test package loading

Status: study lesson and implementation instructions; verification is pending.

[Approved Step 02](../../docs/features/step-2-core-foundation-and-access-management/implementation.md#step-02--test-package-loading) follows the completed package-loader implementation. Study and apply this lesson in order. Each section introduces the next mechanism, supplies its complete implementation, and explains how it connects to the rest of the test. You will place loader tests and their support code inside Core, add narrow root runner wiring, then prove fresh-process boot with and without cached configuration.

The inspected implementation uses Laravel 13.30.1, Pest 5.1.3, Package Tools 1.93.3, and Composer Merge Plugin 2.1.0. Core has one metadata-only provider and no business-service binding. Test its actual container resolution and configured registration; do not invent a service binding just to test one. Root Composer currently owns its dependencies. This step does not change that decision.

## What you will learn

Step 01 made Core loadable. This lesson turns that expectation into repeatable tests. By the end, you should understand how Composer autoloading, PHPUnit discovery, Pest's base-class binding, Laravel provider boot, process isolation, and configuration caching fit together.

The test follows this execution path: the root safety bootstrap validates the testing environment; PHPUnit selects the package test; Pest attaches the existing application TestCase; the test creates a probe helper; the helper starts a fresh PHP process; that process boots the real application and returns JSON; Pest checks that result; `finally` removes the probe's private cache files.

A package-owned test still runs inside the application. Its location identifies ownership; the runner, base class, and environment decide how it executes. That distinction lets Core own the loader tests now while the established PostgreSQL/Redis harness continues to protect the whole suite.

## 1. Check the starting point

Run from the host checkout, with the existing development Docker services and initialized `.env` available:

```bash
cd /Users/eslamkamel/Documents/my_projects/livewire/CrownFalcon
git status --short
docker compose -f docker-compose.yaml exec -T app composer show --direct
docker compose -f docker-compose.yaml exec -T app php artisan make:test --help --no-interaction
```

Read `plugins/islamdev/core/src/CoreServiceProvider.php` and `bootstrap/providers.php`: Core should configure the package name `core` and appear once, first in the bootstrap list. Preserve unrelated working-tree changes.

The root suite already discovers `tests/Feature/` and uses `Tests\TestCase`. Core loader tests will reuse that base class through an explicit, narrowly scoped Pest binding. That class migrates the isolated central test database before each test. Therefore, a normal feature test alone cannot prove startup without database state. The fresh-process probe below blocks database connection creation before provider registration instead. Successful boot proves that no database-backed activation lookup is necessary; it does not claim to test tenant provisioning or database isolation.

**Checkpoint:** Step 01 is accepted, and this step adds only tests and their support code. Step 02 adds discovery for this loader file only. Step 05 expands to full Core Unit/Feature discovery and shared bootstrap; loader tests are already package-owned. Steps 19–24 move tenancy application tests/support with their behavior, while environment-level tooling stays at the root where appropriate.

## 2. Create the package-owned test location

Create the directories directly in Core. Laravel's standard test generator targets the root test tree; for your package-only placement requirement, create the complete test file supplied in section 6 directly at its package path:

```bash
mkdir -p plugins/islamdev/core/tests/Feature/PackageLoading plugins/islamdev/core/tests/Helpers
```

If a target file already exists, inspect it before overwriting. Keep the existing empty `tests/.gitkeep` if present; its presence does not affect discovery. Do not move any existing tenancy infrastructure tests or helpers.

## 3. Add just enough autoloading and discovery

The current Core manifest already contains the development namespace mapping. Keep it in place; replace `plugins/islamdev/core/composer.json` with the complete contents below only if its contents differ. Its runtime metadata is preserved:

```json
{
    "name": "islamdev/core",
    "description": "Mandatory CrownFalcon foundation package.",
    "type": "library",
    "license": "MIT",
    "require": {},
    "autoload": {
        "psr-4": {
            "IslamDev\\Core\\": "src/"
        }
    },
    "autoload-dev": {
        "psr-4": {
            "IslamDev\\Core\\Tests\\": "tests/"
        }
    }
}
```

### Understand the two Composer mappings

`autoload.psr-4` maps production classes such as `IslamDev\Core\CoreServiceProvider` to `src/`. `autoload-dev.psr-4` separately maps `IslamDev\Core\Tests\Helpers\CoreLoaderProbe` to `tests/Helpers/CoreLoaderProbe.php`. Composer removes the matching namespace prefix and treats the remaining class name as a relative file path. The doubled backslashes in JSON represent literal namespace separators.

The package name, description, type, and license describe Core. Its currently empty `require` object preserves the implemented root-owned dependency decision; expanding its runtime dependency contract is outside this testing increment. Development autoloading makes test helpers available without importing them into production `src/`.

Root Composer already merges package development sections. Refresh the lock metadata and development autoloader without upgrading dependencies:

```bash
docker compose -f docker-compose.yaml exec -T app composer update --lock --no-scripts --no-interaction
docker compose -f docker-compose.yaml exec -T app composer dump-autoload --dev --optimize --strict-psr --no-interaction
docker compose -f docker-compose.yaml exec -T app composer validate --strict
docker compose -f docker-compose.yaml exec -T app composer validate --strict plugins/islamdev/core/composer.json
```

`update --lock` reconciles lock metadata without selecting new package versions. `--no-scripts` postpones application hooks during that reconciliation, and `--no-interaction` prevents prompts. `dump-autoload --dev` includes development mappings; `--optimize` builds the optimized class map and `--strict-psr` rejects mapping violations. Its ordinary root scripts then run, exercising application boot. The two `validate --strict` commands check the root and package manifests separately.

Review `composer.lock`; no package versions should change. Keep its generated metadata changes if any. Do not add new dependencies or a root mapping for Core's tests. The normal autoload scripts must boot successfully.

Next, in root `phpunit.xml`, locate the entire existing `<testsuites>` block containing `Unit` and `Feature`. Replace only that block with:

```xml
    <testsuites>
        <testsuite name="Unit">
            <directory>tests/Unit</directory>
        </testsuite>
        <testsuite name="Feature">
            <directory>tests/Feature</directory>
        </testsuite>
        <testsuite name="CorePackageLoader">
            <file>plugins/islamdev/core/tests/Feature/PackageLoading/CoreServiceProviderTest.php</file>
        </testsuite>
    </testsuites>
```

### Understand discovery versus bootstrap

A PHPUnit `<testsuite>` chooses files; it does not autoload helper classes or create a Laravel application. The two original directory entries retain the root Unit and Feature suites. The new `<file>` entry selects exactly one package loader file. Naming that suite `CorePackageLoader` lets you list or run it independently. Broad Core directory discovery comes later, so this file must not appear in another suite as well.

Keep `bootstrap="tests/bootstrap.php"`, source coverage settings, and all other XML unchanged. One explicit file entry makes this test part of ordinary full-suite runs; no broad Core glob or overlapping directory discovery is added yet.

Replace root `tests/Pest.php` entirely with:

```php
<?php

use Tests\TestCase;

pest()->extend(TestCase::class)->in(
    'Feature',
    '../plugins/islamdev/core/tests/Feature/PackageLoading',
);
```

### Understand Pest's base-class binding

The `use Tests\TestCase` import names the existing application test base. `pest()->extend(TestCase::class)` gives matching test closures that class's lifecycle and application helpers. Its `in()` arguments are relative to root `tests/Pest.php`: `Feature` retains the root binding, while `../plugins/islamdev/core/tests/Feature/PackageLoading` reaches the package folder.

Without PHPUnit discovery, the full suite would omit this test. Without Pest's binding, it could execute with PHPUnit's plain base class and miss CrownFalcon's application setup and safety checks. Both pieces are required, and neither substitutes for Composer autoloading.

The root suite keeps its existing base class. Only Core's loader directory gains the same binding. Leave `tests/TestCase.php`, `tests/bootstrap.php`, Docker entrypoints, and environment-level tooling unchanged. A package `Pest.php`, package base TestCase, or forwarding bootstrap is unnecessary for this narrow step; Step 05 will establish the shared Core bootstrap and complete Unit/Feature wiring.

**Checkpoint:** the runner knows one Core loader file, its helper namespace is autoloadable, and the original environment safety checks and root suite remain intact. Before running tests, complete the next three sections.

## 4. Add a helper that owns private cache files

Create `plugins/islamdev/core/tests/Helpers/CoreLoaderProbe.php` with these complete contents:

```php
<?php

namespace IslamDev\Core\Tests\Helpers;

use Illuminate\Filesystem\Filesystem;
use RuntimeException;
use Symfony\Component\Process\Process;

class CoreLoaderProbe
{
    private string $directory;

    public function __construct()
    {
        $this->directory = '/work/core-loader-'.bin2hex(random_bytes(12));

        if (! mkdir($this->directory, 0700)) {
            throw new RuntimeException('Could not create the private Core loader cache directory.');
        }
    }

    /**
     * @return array<string, mixed>
     */
    public function run(string $mode): array
    {
        $process = new Process(
            [PHP_BINARY, base_path('plugins/islamdev/core/tests/Helpers/core-loader-boot.php'), $mode],
            base_path(),
            [
                'APP_CONFIG_CACHE' => $this->directory.'/config.php',
                'APP_SERVICES_CACHE' => $this->directory.'/services.php',
                'APP_PACKAGES_CACHE' => $this->directory.'/packages.php',
                'APP_ROUTES_CACHE' => $this->directory.'/routes.php',
                'APP_EVENTS_CACHE' => $this->directory.'/events.php',
            ],
        );
        $process->setTimeout(30);
        $process->mustRun();

        $result = json_decode($process->getOutput(), true, 512, JSON_THROW_ON_ERROR);

        if (! is_array($result)) {
            throw new RuntimeException('The Core loader probe did not return a JSON object.');
        }

        return $result;
    }

    public function cleanup(): void
    {
        if (! (new Filesystem)->deleteDirectory($this->directory)) {
            throw new RuntimeException('Could not remove the private Core loader cache directory.');
        }
    }
}
```

### Understand the helper's lifecycle

The namespace matches Core's development mapping. `Filesystem` provides recursive directory deletion; `Process` runs a child PHP program without constructing a shell command; `RuntimeException` turns setup or protocol failures into visible test failures. The private `$directory` property keeps ownership of the temporary files in one object.

The constructor creates a directory under `/work/`, which belongs to the isolated testing stack. `random_bytes(12)` plus `bin2hex()` gives concurrent invocations distinct names; the random value does not affect any expected test result. Permission mode `0700` limits access to its owner. A failed `mkdir` throws before any child starts.

`run(string $mode): array` sends a mode to the child and returns decoded observations. Its `Process` arguments are the executable/argument array, working directory, and environment overrides. `PHP_BINARY` uses the same PHP executable as the test runner. `base_path()` points to the copied test application, rather than the host checkout.

The five `APP_*_CACHE` overrides redirect configuration, provider-service, package, route, and event caches to this helper's directory. The child otherwise inherits the testing environment. This matters because provider boot can generate service/package manifests even when the test does not explicitly cache configuration.

`setTimeout(30)` bounds the wait. `mustRun()` throws on a failed child and reports its output. JSON is the child-to-parent result protocol: `json_decode(..., true, 512, JSON_THROW_ON_ERROR)` produces an associative array and rejects malformed output. The array check rejects a scalar result. The PHPDoc describes string-keyed observations for static analysis; it does not replace the runtime check.

`cleanup(): void` recursively deletes only this instance's directory and throws if removal fails. The tests call it from `finally`, so an assertion failure still triggers cleanup.

Each instance owns a unique directory under the testing stack's `/work/`. Every child process inherits the testing environment but uses private Laravel cache paths. A failed process reports its command/output through Symfony's exception and has a 30-second timeout.

## 5. Add the fresh-process boot probe

Create `plugins/islamdev/core/tests/Helpers/core-loader-boot.php` with these complete contents:

```php
<?php

declare(strict_types=1);

use Illuminate\Contracts\Console\Kernel;
use Illuminate\Database\DatabaseManager;
use Illuminate\Foundation\Application;
use Illuminate\Foundation\Bootstrap\RegisterProviders;
use IslamDev\Core\CoreServiceProvider;
use Spatie\LaravelPackageTools\PackageServiceProvider;

require dirname(__DIR__, 5).'/tests/bootstrap.php';

$mode = $argv[1] ?? '';

if (! in_array($mode, ['inspect', 'cache'], true)) {
    throw new RuntimeException('Unknown Core loader probe mode.');
}

$configCache = getenv('APP_CONFIG_CACHE');

if (! is_string($configCache) || ! str_starts_with($configCache, '/work/core-loader-')) {
    throw new RuntimeException('Core loader probes require a private testing cache path.');
}

$app = require dirname(__DIR__, 5).'/bootstrap/app.php';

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
        throw new RuntimeException('Private config:cache failed: '.$kernel->output());
    }

    echo json_encode(['cache_created' => true], JSON_THROW_ON_ERROR).PHP_EOL;

    exit(0);
}

$provider = $app->getProvider(CoreServiceProvider::class);

if (! $provider instanceof CoreServiceProvider) {
    throw new RuntimeException('Core was not registered during application boot.');
}

$package = (new ReflectionProperty(PackageServiceProvider::class, 'package'))->getValue($provider);
$explicitProviders = require $app->bootstrapPath('providers.php');
$configuredProviders = $app->make('config')->get('app.providers', []);
$countCore = static fn (array $providers): int => count(array_filter(
    $providers,
    static fn (string $providerClass): bool => $providerClass === CoreServiceProvider::class,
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
], JSON_THROW_ON_ERROR).PHP_EOL;
```

### Read the child program in execution order

This file is an executable fixture, not an application service. `strict_types=1` makes its typed calls explicit. The imports name the console-kernel contract, database manager, application, provider-registration bootstrap phase, real Core provider, and Package Tools base class used to inspect registration metadata.

From `tests/Helpers/`, `dirname(__DIR__, 5)` reaches the repository root. The first `require` executes the existing safety bootstrap before creating an application. It checks the environment, copied workspace, marker, and default cache state, and loads Composer. Keeping this include prevents the fixture from becoming a route around the normal safety checks.

`$argv[1]` is the mode passed by the helper. Only `inspect` and `cache` are accepted. `getenv('APP_CONFIG_CACHE')` must identify a private `/work/core-loader-...` path. This extra ownership check complements the existing environment guard; it does not authorize development execution.

The second `require` returns the real application built by `bootstrap/app.php`. At this point the console kernel has not bootstrapped its providers. That gives the fixture a chance to attach the database guard before provider registration.

### Why the database guard is installed before registration

`beforeBootstrapping(RegisterProviders::class, ...)` runs after configuration is available but before providers register. The callback reads configured connection drivers, removes duplicates, and installs a throwing resolver for each driver through `DatabaseManager::extend()`. The resolver accepts the connection configuration and name, then always throws; its `never` return type states that it cannot return a connection.

`resolving('db', $guard)` applies the guard when the database manager is first created. The `resolved('db')` branch also covers an already-created manager. Together these handle the manager's lifecycle without forcing a database connection. A provider that tries to fetch activation state through Laravel's database manager cannot boot successfully under this restriction.

This is a deliberately denied dependency, not a fake database supplying successful answers. It proves the loader does not require a database connection through that manager. It does not prove tenancy isolation, server routing, or arbitrary direct-PDO behavior; existing real PostgreSQL tests and later tenancy steps own those contracts.

`$app->make(Kernel::class)` resolves the console kernel, and `bootstrap()` loads configuration, registers providers, and boots the application. If provider boot requires database state, the process fails before it can report success.

### Understand the cached branch

In `cache` mode, `Kernel::call()` executes Laravel's real `config:cache` command. Checking both its exit code and the file's existence catches unsuccessful generation. Failure includes the command's buffered output; success prints one JSON object and exits before the inspection branch.

A cache file stores configuration values, including the configured providers. Generating it does not establish that a later application can consume it. The second test therefore starts a separate inspection process, which must report `cached: true`. Process memory from the cache-building run cannot make that later assertion pass.

### Understand what inspection observes

`getProvider()` retrieves the instance Laravel registered. Its type check distinguishes actual registration from merely having an autoloadable class. `ReflectionProperty` reads Package Tools' protected `$package` property from that instance; its initialized name demonstrates that the provider's registration configured the metadata. Core exposes no public metadata accessor or business binding yet, so this test inspection avoids adding one solely for testing.

The explicit bootstrap list and effective `app.providers` configuration are counted separately. `array_filter()` selects Core declarations using strict class-name equality; `count()` returns their number. The static closures capture no object state. `getProviders()` separately counts registered instances.

`make(CoreServiceProvider::class, ['app' => $app])` tests container construction with the provider's application constructor argument supplied. It does not register this newly constructed instance, and it does not claim Core has a singleton service binding. The earlier `getProvider()` check owns the actual registration assertion.

`class_exists()` asks the real autoloader whether the removed Nwidart provider remains available. Finally, `json_encode(..., JSON_THROW_ON_ERROR)` sends the boot/cache flags, configured name, declaration counts, and instance count back to Pest. The child reports observations; the parent decides which values are correct.

This executes the real application bootstrap and real Core provider. Reading its initialized Package Tools metadata verifies that registration ran; no test-only provider replaces it. The guard denies connection creation, so startup fails immediately if a provider begins querying module or tenant state.

Laravel normally deduplicates repeated provider declarations. Counting only registered instances could conceal a duplicate bootstrap entry. The probe reports both the explicit/configured declarations and the actual registered instances, so the test detects that configuration defect as well as observable registration behavior.

The `cache` invocation runs Laravel's real `config:cache` command. Its internally created fresh application is Laravel's normal cache-generation behavior; the database-denial guard is applied to the initial probe boot and to the separate cached inspection process. Cache generation is not claimed to be guarded in its internal second application.

The existing safety bootstrap runs before the probe and still rejects development execution. No shared `bootstrap/cache/config.php` is written, so existing workers and subsequent tests remain unaffected.

## 6. Create the package loader scenarios

Create `plugins/islamdev/core/tests/Feature/PackageLoading/CoreServiceProviderTest.php` with these complete contents:

```php
<?php

use IslamDev\Core\Tests\Helpers\CoreLoaderProbe;

it('boots Core exactly once without database access or optional module state', function () {
    $probe = new CoreLoaderProbe;

    try {
        $result = $probe->run('inspect');

        expect($result)->toBe([
            'booted' => true,
            'cached' => false,
            'package_name' => 'core',
            'explicit_registrations' => 1,
            'configured_registrations' => 1,
            'registered_instances' => 1,
        ]);
    } finally {
        $probe->cleanup();
    }
});

it('boots Core exactly once from cached configuration in a new process', function () {
    $probe = new CoreLoaderProbe;

    try {
        expect($probe->run('cache'))->toBe(['cache_created' => true]);

        $result = $probe->run('inspect');

        expect($result)->toBe([
            'booted' => true,
            'cached' => true,
            'package_name' => 'core',
            'explicit_registrations' => 1,
            'configured_registrations' => 1,
            'registered_instances' => 1,
        ]);
    } finally {
        $probe->cleanup();
    }
});
```

### Read the assertions as contracts

The helper import uses the package-owned namespace rather than root support. Each `it()` closure owns its own probe, so tests do not share temporary files or depend on order.

In the first test, `inspect` starts with no private config file. The exact `toBe()` array requires a booted application, uncached configuration, the `core` metadata name, one explicit declaration, one effective declaration, and one registered instance. A successful process alone would miss duplicate declarations or an unexpected cached path; the complete observation check catches them.

The second test first requires `cache_created: true`, then invokes `inspect` again through a new `Process`. It expects the same registration observations but requires `cached: true`. That single changed expectation isolates the additional cache-consumption contract.

Each `try` contains the actions and assertions; its `finally` always calls cleanup. If the child throws or an expectation fails, temporary caches still belong to that test and are removed. Cleanup failures remain visible instead of being treated as successful runs.

The first case catches missing Core autoloading/registration, database-state dependencies, duplicate declarations/instances, and an obsolete loader still available to Composer. The second adds the cached-configuration boundary using two distinct processes. Both always clean their private files, including after failed assertions.

**Checkpoint:** you have one feature-test file, one support class, and one executable child-process fixture. The only existing-file edits are Core development autoload metadata, any generated lock metadata, the narrow PHPUnit suite, and the Pest binding. No application behavior, existing test, migration, or environment safety check changes.

## 7. Format and run the focused coverage

Format on the development container; include the new files explicitly because initially untracked PHP can be missed by `--dirty`:

```bash
docker compose -f docker-compose.yaml exec -T app vendor/bin/pint --dirty --format agent
docker compose -f docker-compose.yaml exec -T app vendor/bin/pint plugins/islamdev/core/tests/Feature/PackageLoading/CoreServiceProviderTest.php plugins/islamdev/core/tests/Helpers/CoreLoaderProbe.php plugins/islamdev/core/tests/Helpers/core-loader-boot.php tests/Pest.php --format agent
git diff --check
```

`pint --dirty` formats changed tracked PHP; the explicit second invocation includes new package files that are initially untracked. `--format agent` keeps the project's required output format. `git diff --check` then checks whitespace in the diff; it does not run the tests.

Review unrelated formatter changes separately without discarding prior developer edits.

Use a new isolated Compose project so the test application receives the current source. Keep this same host shell open through cleanup:

```bash
core_loader_test_project="crownfalcon-core-loader-tests-$(date +%s)-$$"
docker compose -p "$core_loader_test_project" -f docker-compose.testing.yaml config --quiet
docker compose -p "$core_loader_test_project" -f docker-compose.testing.yaml up --build -d --wait --wait-timeout 240
docker compose -p "$core_loader_test_project" -f docker-compose.testing.yaml run --rm tests vendor/bin/pest --list-tests --testsuite=CorePackageLoader
docker compose -p "$core_loader_test_project" -f docker-compose.testing.yaml run --rm tests vendor/bin/pest --list-tests --testsuite=Feature
docker compose -p "$core_loader_test_project" -f docker-compose.testing.yaml run --rm tests php artisan test --compact plugins/islamdev/core/tests/Feature/PackageLoading/CoreServiceProviderTest.php --fail-on-skipped
```

### Understand the test commands

The project variable creates a distinct Docker Compose namespace; volumes and services belong to that disposable project. `config --quiet` validates the Compose configuration. `up --build -d --wait --wait-timeout 240` builds and starts services, waiting a bounded time for readiness. Its app entrypoint copies the current source into the writable testing workspace.

The two Pest `--list-tests` commands exercise discovery without running test bodies: the named package suite should contain two cases, and the root Feature suite should retain its existing coverage. The final `artisan test --compact` command runs the package file under the established bootstrap; `--fail-on-skipped` prevents a skipped case from being mistaken for complete coverage. `run --rm tests` removes the one-off test container afterward, not the project volumes.

Expected: the CorePackageLoader listing contains exactly the two loader cases once each; the root Feature listing still contains its existing infrastructure coverage. Both new tests then pass without skips, process errors, or leftover private config caches. Do not run this suite directly on the host or against development databases. Existing `Tests\TestCase` still performs its normal PostgreSQL checks and migrations; only the child-process loader boot has denied database access.

If a new test fails, correct the test or report a genuine Step 01 defect. Do not weaken the guard, skip a case, or add application behavior to make the test pass. After every test change, recreate the copied-source services before rerunning:

```bash
docker compose -p "$core_loader_test_project" -f docker-compose.testing.yaml up -d --force-recreate --wait --wait-timeout 240 app nginx worker-central worker-tenant
docker compose -p "$core_loader_test_project" -f docker-compose.testing.yaml run --rm tests php artisan test --compact plugins/islamdev/core/tests/Feature/PackageLoading/CoreServiceProviderTest.php --fail-on-skipped
```

Recreating the copied-source services after an edit refreshes what the test container sees. `--force-recreate` replaces those containers; it does not reset their databases or volumes. The same focused test command must then pass with the updated code.

## 8. Retain platform smoke coverage and finish regression

Check that running the package probe outside the testing environment still fails. This command intentionally runs in the development container and must exit nonzero with the existing `Unsafe test environment: APP_ENV` error, before booting the application:

```bash
docker compose -f docker-compose.yaml exec -T app php plugins/islamdev/core/tests/Helpers/core-loader-boot.php inspect
```

This negative check calls the same package fixture from the development container. Its first include should reject `APP_ENV=local` before checking private paths or booting providers. A nonzero result here is the expected evidence that the test-only entry point preserves the existing boundary.

This is the one expected failure; do not change environment variables to bypass the guard.

After the focused tests pass, run them with the existing platform coverage to check that the probe leaves the shared application usable:

```bash
docker compose -p "$core_loader_test_project" -f docker-compose.testing.yaml run --rm tests php artisan test --compact plugins/islamdev/core/tests/Feature/PackageLoading/CoreServiceProviderTest.php tests/Feature/TenantInfrastructure/Platform --fail-on-skipped
```

The combined command runs the new file together with the existing platform directory. Those root tests use actual PostgreSQL/Redis connections, checking that the new process fixtures and runner wiring have not broken the established environment. Their location and implementation remain unchanged.

Expected: new loader tests and existing real PostgreSQL/Redis platform tests all pass. Existing tests are retained unchanged.

After successful focused regression, delete only this disposable project's volumes:

```bash
docker compose -p "$core_loader_test_project" -f docker-compose.testing.yaml down --volumes --remove-orphans
```

Here `down --volumes --remove-orphans` deletes services and volumes only for the disposable project named by your variable. Run it after success, and preserve the name if you need diagnosis. This cleanup is separate from each probe's `finally`, which removes private files within the stack.

On failure, retain these volumes for diagnosis and use that exact project name for eventual cleanup. Do not reset development databases or delete development volumes.

As the final regression for the first implementation/testing pair, run the established harness:

```bash
npm ci
npm run build
bash tests/Support/check-infrastructure.sh
```

`npm ci` installs frontend packages from the existing lock, and `npm run build` prepares assets required by the infrastructure/browser boundary checks. The existing shell harness owns its own disposable Compose project, startup/persistence checks, and full serial test run. It is retained as environment-level root tooling rather than moved into Core.

It executes the full existing suite, including the explicitly discovered Core loader tests, and lifecycle checks in its own isolated project. It removes its own volumes on success and prints diagnostic cleanup instructions on failure.

## 9. Send the test diff and evidence for review

Send the complete diff for the three package-owned test/support files, Core Composer manifest, any lock metadata, and root discovery/Pest wiring. Include discovery listings, the expected safety-rejection output, focused and platform-regression outputs, Pint results, and full-harness results. Include any process-error output if a check failed; omit environment secrets.

Completion requires passing uncached/cached fresh-process boot, Core resolution and initialized provider metadata, duplicate-registration checks, startup independent of database-backed activation state, retained platform coverage, and full regression. These instructions are a proposal for the developer to apply; no passing runtime test result is claimed.

Keep the feature tracker and `docs/CURRENT_FEATURE.md` unchanged until review and verification support a requested documentation update. Generate Step 03 only after this testing step is accepted.

## Feature-plan statements requiring later alignment

Do not edit the plan in this step. The following statements now need a separately requested documentation update:

- **Delivery and verification rules, test rule 2:** replace permission to start loader tests in the root suite and move them later with package-owned loader tests from Step 02 and narrow initial runner wiring.
- **Step 02 coverage/affected areas:** explicitly include the minimum package autoload-dev and root discovery/Pest wiring; preserve the existing safety bootstrap and root platform regression.
- **Step 05 Work:** replace “Move only initial package-loading tests into Core” with expansion from existing loader-file discovery to full Core Unit/Feature discovery and shared bootstrap. Loader tests already reside in Core; remove the temporary single-file suite when broader discovery would overlap.
- **Step 06 coverage:** verify full Core discovery and shared bootstrap without duplicating the existing loader tests or discovering them twice.
- **Steps 19–24 ownership:** retain the scheduled moves of tenancy infrastructure application tests and relevant support alongside their production behavior. Step 02 moves none of them; root environment-level tools remain where appropriate.

## Inspected upstream implementation and adaptation

Inspected on 2026-10-12 at Aureus ERP revision **`070cacc4ec39939ac3ddbf3f62cbad8bbd0000a9`**, resolved from `master` through GitHub and used explicitly for all file fetches below. These observations are from repository code, not a documentation proposal. Upstream Composer constrains Laravel 13, Filament 5, Livewire 4, and Pest ^4.4; CrownFalcon's installed Pest is 5.1.3. Do not copy upstream dependency versions or environment overrides.

| Concern | Implemented upstream pattern | CrownFalcon adaptation |
| --- | --- | --- |
| Package-owned tests | [Sales TagTest](https://github.com/aureuserp/aureuserp/blob/070cacc4ec39939ac3ddbf3f62cbad8bbd0000a9/plugins/webkul/sales/tests/Feature/API/V1/TagTest.php) is executable Pest coverage in a plugin's `tests/Feature/`; it requires shared plugin helpers. The accounts test directory also exists. | Core owns `tests/Feature/PackageLoading/` and `tests/Helpers/`; keep source and tests together. |
| Development autoloading | [Accounts manifest](https://github.com/aureuserp/aureuserp/blob/070cacc4ec39939ac3ddbf3f62cbad8bbd0000a9/plugins/webkul/accounts/composer.json), [Support manifest](https://github.com/aureuserp/aureuserp/blob/070cacc4ec39939ac3ddbf3f62cbad8bbd0000a9/plugins/webkul/support/composer.json), and [Security manifest](https://github.com/aureuserp/aureuserp/blob/070cacc4ec39939ac3ddbf3f62cbad8bbd0000a9/plugins/webkul/security/composer.json) declare package `Tests` namespace mappings. | Add `IslamDev\Core\Tests\` → `tests/` in Core's manifest; use namespaced helpers rather than upstream global helper classes/manual includes. |
| PHPUnit discovery/bootstrap | [Root phpunit.xml](https://github.com/aureuserp/aureuserp/blob/070cacc4ec39939ac3ddbf3f62cbad8bbd0000a9/phpunit.xml) lists explicit plugin Feature suites and bootstraps `vendor/autoload.php`. | Add one loader file suite now; retain root `tests/bootstrap.php` to enforce isolated PostgreSQL/Redis execution. No copied array-cache/session/sync-queue overrides. |
| Pest binding | [Root Pest.php](https://github.com/aureuserp/aureuserp/blob/070cacc4ec39939ac3ddbf3f62cbad8bbd0000a9/tests/Pest.php) binds root TestCase plus DatabaseTransactions across root Feature and `../plugins/*/*/tests/Feature`. | Bind just Core's loader directory to the existing root TestCase. Do not copy a global transaction trait into worker/provisioning tests. |
| Base test class | [Root TestCase](https://github.com/aureuserp/aureuserp/blob/070cacc4ec39939ac3ddbf3f62cbad8bbd0000a9/tests/TestCase.php) refreshes the app and calls `TestBootstrapHelper::ensureERPInstalled()`. | Reuse CrownFalcon's existing isolated TestCase now; no new package TestCase until Step 05. |
| Shared support | [TestBootstrapHelper](https://github.com/aureuserp/aureuserp/blob/070cacc4ec39939ac3ddbf3f62cbad8bbd0000a9/plugins/webkul/support/tests/Helpers/TestBootstrapHelper.php) installs ERP/plugin state, runs `migrate:fresh`, maintains installed-provider flags, and supports worker databases. [SecurityHelper](https://github.com/aureuserp/aureuserp/blob/070cacc4ec39939ac3ddbf3f62cbad8bbd0000a9/plugins/webkul/support/tests/Helpers/SecurityHelper.php) creates/authenticates company-linked users and manages permission caches. | Reuse the package-owned Helpers organization, not the ERP/company assumptions, destructive installation routine, global installed-state flags, or worker-database algorithm. Core's mandatory loader must boot independently of activation state. |

Absence checks at this revision: `plugins/webkul/security/tests/` and `plugins/webkul/plugin-manager/tests/` returned 404 even though Security declares an autoload-dev test namespace. `plugins/webkul/accounts/tests/Pest.php` and `plugins/webkul/support/tests/bootstrap.php` also returned 404. Their manifest declarations therefore do not prove package-local bootstrap, base classes, or loader coverage exists. The verified implementation uses root discovery/Pest/TestCase plus shared support in a plugin; this guide does not claim Aureus provides the Core loader scenarios below.

## References

The current [Step 01 completion record](../../docs/features/step-2-core-foundation-and-access-management/implementation.md#step-01-completion-record) and [Step 01 walkthrough](step-01-establish-the-package-loader.md) establish the implemented loader. The pinned upstream inspection above supersedes the earlier guide's unresolved source-revision limitation for this testing increment.

Consulted Laravel/Pest documentation through Boost for [provider registration](https://laravel.com/framework/docs/13.x/providers) and test execution. The installed framework source was also checked for `beforeBootstrapping`, provider deduplication, Package Tools metadata, and `config:cache` behavior; Symfony Process is already an installed dependency. No new test dependency is required.
