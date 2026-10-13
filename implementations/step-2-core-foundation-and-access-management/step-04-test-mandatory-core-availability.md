# Step 04 — Test mandatory Core availability

Status: instructions only; implementation and verification are pending.

Scope: [Step 04](../../docs/features/step-2-core-foundation-and-access-management/implementation.md#step-04--test-mandatory-core-availability). Step 03 is reviewed and the developer confirmed passing tests. Follow the current [workflow](../../docs/my%20ai%20assisted%20workflow.md): complete final files in implementation order, with only necessary explanations.

## 1. Confirm the existing setup

Run from the host checkout, with the initialized development `.env` and development Docker services available:

```bash
cd /Users/eslamkamel/Documents/my_projects/livewire/CrownFalcon
git status --short
docker compose -f docker-compose.yaml exec -T app composer show --direct
```

Inspected versions: PHP container 8.4.25, Laravel 13.30.1, Pest 5.1.3, Stancl Tenancy 3.10.1, and Package Tools 1.93.3. Preserve unrelated working-tree changes.

This step modifies only the already-discovered Core test file. No generator, dependency change, migration, new test helper, or discovery/bootstrap change is needed.

Reuse Step 02's existing fresh-process tests for uncached/database-independent startup and cached boot. Add central registration and real central → tenant A → tenant B → central availability checks. Core has no business-service binding yet; assert its real provider and initialized package metadata rather than introducing services solely for tests.

The existing database-denial fixture exercises startup without access to activation tables through Laravel's database manager. It does not create a physically empty database or validate arbitrary direct-PDO behavior. The new context test uses actual PostgreSQL tenant databases and the existing fixture ownership/cleanup conventions.

## 2. Replace the Core loader test file

**Replace** `plugins/islamdev/core/tests/Feature/PackageLoading/CoreServiceProviderTest.php` with these complete final contents:

```php
<?php

use Illuminate\Support\Facades\DB;
use IslamDev\Core\CoreServiceProvider;
use IslamDev\Core\PackageServiceProvider;
use IslamDev\Core\Tests\Helpers\CoreLoaderProbe;
use Spatie\LaravelPackageTools\PackageServiceProvider as SpatiePackageServiceProvider;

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

it('registers concrete Core through its shared base in central context', function () {
    $provider = $this->app->getProvider(CoreServiceProvider::class);

    expect($provider)->toBeInstanceOf(PackageServiceProvider::class);
    expect((new ReflectionClass(PackageServiceProvider::class))->isAbstract())->toBeTrue();
    expect($this->app->getLoadedProviders())->not->toHaveKey(PackageServiceProvider::class);
    expect(CoreServiceProvider::NAME)->toBe('core');
    expect(DB::getDefaultConnection())->toBe('central');
    expect(DB::selectOne('SELECT current_database() AS name')->name)->toBe('crownfalcon_test');
});

it('keeps Core available across real tenant and central context changes', function () {
    $provider = $this->app->getProvider(CoreServiceProvider::class);
    $packageProperty = new ReflectionProperty(SpatiePackageServiceProvider::class, 'package');

    expect($provider)->toBeInstanceOf(CoreServiceProvider::class);

    try {
        $tenantA = $this->tenantFixtures->create('core-availability-a');
        $tenantB = $this->tenantFixtures->create('core-availability-b');

        $contexts = [
            [null, 'central', 'crownfalcon_test'],
            [$tenantA, 'tenant', $tenantA->tenancy_db_name],
            [$tenantB, 'tenant', $tenantB->tenancy_db_name],
            [null, 'central', 'crownfalcon_test'],
        ];

        foreach ($contexts as [$tenant, $connection, $database]) {
            if ($tenant === null) {
                tenancy()->end();
            } else {
                tenancy()->initialize($tenant);
            }

            expect(DB::getDefaultConnection())->toBe($connection);
            expect(DB::selectOne('SELECT current_database() AS name')->name)->toBe($database);
            expect($this->app->getProvider(CoreServiceProvider::class))->toBe($provider);
            expect($this->app->getProviders(CoreServiceProvider::class))->toHaveCount(1);
            expect($packageProperty->getValue($provider)->name)->toBe('core');
        }
    } finally {
        $this->tenantFixtures->cleanup();
    }
});
```

Keep `CoreLoaderProbe`, its executable fixture, `tests/TestCase.php`, the root safety bootstrap, PHPUnit/Pest wiring, and both application providers unchanged.

The first two tests are retained. The third verifies that central application boot actually registers a concrete Core provider through the shared abstract base; the base itself is not an additional registration. The fourth checks both the real active database and the same registered Core provider/metadata through each context switch.

The two fixed fixture labels make this case identifiable. Existing `TenantFixtures` refuses to adopt pre-existing tenant records and owns its created databases/logins. Its cleanup runs in `finally`, including after partial provisioning or assertions fail, and the existing root TestCase teardown remains a fallback. Keep the suite serial; do not manually delete a tenant with a colliding label to force a pass.

These four tests cover the present mandatory-Core registration, not future authentication, permissions, settings, or optional-module services.

## 3. Format and run the focused tests

```bash
docker compose -f docker-compose.yaml exec -T app vendor/bin/pint --dirty --format agent
docker compose -f docker-compose.yaml exec -T app vendor/bin/pint plugins/islamdev/core/tests/Feature/PackageLoading/CoreServiceProviderTest.php --format agent
git diff --check
```

The explicit path formats the modified test without relying solely on dirty-file detection. Inspect unrelated formatter changes separately and preserve prior developer edits.

Start a fresh isolated testing project. Keep this host shell open through cleanup:

```bash
core_availability_test_project="crownfalcon-core-availability-$(date +%s)-$$"
docker compose -p "$core_availability_test_project" -f docker-compose.testing.yaml config --quiet
docker compose -p "$core_availability_test_project" -f docker-compose.testing.yaml up --build -d --wait --wait-timeout 240
docker compose -p "$core_availability_test_project" -f docker-compose.testing.yaml run --rm tests vendor/bin/pest --list-tests --testsuite=CorePackageLoader
docker compose -p "$core_availability_test_project" -f docker-compose.testing.yaml run --rm tests php artisan test --compact plugins/islamdev/core/tests/Feature/PackageLoading/CoreServiceProviderTest.php --fail-on-skipped
```

Expected: the suite lists exactly four tests, each once, and all four pass without skips. The copied testing application inherits the existing safety checks and connects only to its isolated PostgreSQL/Redis services. Do not execute this test directly on the host or against development databases.

If you change the test after a failure, recreate the copied-source services and rerun the focused file:

```bash
docker compose -p "$core_availability_test_project" -f docker-compose.testing.yaml up -d --force-recreate --wait --wait-timeout 240 app nginx worker-central worker-tenant
docker compose -p "$core_availability_test_project" -f docker-compose.testing.yaml run --rm tests php artisan test --compact plugins/islamdev/core/tests/Feature/PackageLoading/CoreServiceProviderTest.php --fail-on-skipped
```

If a fixture label already exists, retain the failed isolated project for diagnosis and repeat against a new isolated project. The fixture intentionally refuses to take ownership of another record. Do not weaken the safety bootstrap, fake database transitions, or remove assertions to bypass a failure.

## 4. Check platform regression and clean up

After the focused file passes:

```bash
docker compose -p "$core_availability_test_project" -f docker-compose.testing.yaml run --rm tests php artisan test --compact plugins/islamdev/core/tests/Feature/PackageLoading/CoreServiceProviderTest.php tests/Feature/TenantInfrastructure/Platform --fail-on-skipped
```

Expected: all four Core cases and existing real PostgreSQL/Redis platform tests pass. Existing platform tests remain at the root until the scheduled ownership moves.

After successful focused regression, remove only this disposable project's resources:

```bash
docker compose -p "$core_availability_test_project" -f docker-compose.testing.yaml down --volumes --remove-orphans
```

On failure, preserve its volumes for diagnosis and retain its project name for eventual cleanup. Never run development volume deletion or database resets.

Run the complete existing regression harness before review:

```bash
npm ci
npm run build
bash tests/Support/check-infrastructure.sh
```

The frontend build supplies assets for existing infrastructure checks. The unchanged root harness creates its own disposable project, performs lifecycle verification and the complete suite, then removes its own volumes on success. It reports diagnostic cleanup instructions on failure.

## 5. Provide review evidence

Send the complete modified-test diff, discovery listing, Pint results, focused test output, combined platform regression output, and full-harness result. Include any failure output without secrets or `.env` contents.

Acceptance: the abstract shared provider is used through actual central Core registration; fresh-process loader coverage remains passing; Core remains registered once with unchanged metadata across real tenant/central transitions; fixture resources are cleaned up; the existing suite remains runnable and passing.

Only after review and verification can Steps 03–04 be recorded as a completed pair. Do not update tracking or generate Step 05 as part of applying these instructions.

## Sources and boundaries

The preceding [Step 03 implementation](step-03-establish-mandatory-core-responsibilities.md) records Aureus source revision `070cacc4ec39939ac3ddbf3f62cbad8bbd0000a9` and its shared-provider adaptation. This step tests that implementation; it introduces no new upstream design or dependency.

The test follows the existing `TenantFixtures` and PostgreSQL platform test patterns. Pest assertions were checked against its [official expectations documentation](https://pestphp.com/docs/expectations). Boost documentation search is unavailable in this session; the required Laravel/Stancl APIs are already exercised by the repository's existing tests and the earlier inspected source.

This file contains proposed code and commands. No passing runtime result is claimed by its generation.
