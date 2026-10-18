# Step 06 — Test package discovery and bootstrap

Status: instructions only; code changes and verification are pending.

Prerequisite: Step 05 reviewed and accepted. Scope: [Step 06](../../docs/features/step-2-core-foundation-and-access-management/implementation.md#step-06--test-package-discovery-and-bootstrap). Follow the current [workflow](../../docs/my%20ai%20assisted%20workflow.md): apply complete files in order, then provide the diff and execution evidence.

## 1. Prepare the package test locations

From the host checkout, with the initialized development `.env` and development Docker services available:

```bash
cd /Users/eslamkamel/Documents/my_projects/livewire/CrownFalcon
git status --short
docker compose -f docker-compose.yaml exec -T app composer show --direct
docker compose -f docker-compose.yaml exec -T app php artisan make:test --help --no-interaction
mkdir -p plugins/islamdev/core/tests/Feature/Bootstrap plugins/islamdev/core/tests/Unit/Bootstrap
```

Inspected versions: PHP container 8.4.25, Laravel 13.30.1, Pest 5.1.3, PHPUnit 13.3.1, and Package Tools 1.93.3. Preserve unrelated changes.

Confirm the temporary generator files and final destinations below do not already exist. Generate and immediately relocate each new test; no new test remains in the root suite:

```bash
docker compose -f docker-compose.yaml exec -T app php artisan make:test CoreApplicationTest --pest --no-interaction
mv tests/Feature/CoreApplicationTest.php plugins/islamdev/core/tests/Feature/Bootstrap/CoreApplicationTest.php
docker compose -f docker-compose.yaml exec -T app php artisan make:test CoreTestDiscoveryTest --pest --unit --no-interaction
mv tests/Unit/CoreTestDiscoveryTest.php plugins/islamdev/core/tests/Unit/Bootstrap/CoreTestDiscoveryTest.php
docker compose -f docker-compose.yaml exec -T app php artisan make:test CoreBootstrapSafetyTest --pest --unit --no-interaction
mv tests/Unit/CoreBootstrapSafetyTest.php plugins/islamdev/core/tests/Unit/Bootstrap/CoreBootstrapSafetyTest.php
```

Only these three package-owned files change. Existing loader tests, helpers, bootstrap, TestCase, root discovery/Pest configuration, Composer metadata, and infrastructure tests/support stay unchanged. No new application behavior or dependency is needed.

## 2. Add the Core application smoke test

**Replace** `plugins/islamdev/core/tests/Feature/Bootstrap/CoreApplicationTest.php` with these complete contents:

```php
<?php

namespace IslamDev\Core\Tests\Feature\Bootstrap;

use IslamDev\Core\Tests\TestCase as CoreTestCase;

it('serves the platform home through the package application test base', function () {
    expect($this)->toBeInstanceOf(CoreTestCase::class);

    $this->get(route('platform.home'))->assertOk();
});
```

This sits outside the former PackageLoading-only directory. It verifies the broader Core Feature binding and exercises an actual application request using the existing named platform route. It adds one integration smoke case, not a duplicate host/tenant matrix. Existing root routing tests retain detailed boundary coverage.

## 3. Verify real discovery without recursively running tests

**Replace** `plugins/islamdev/core/tests/Unit/Bootstrap/CoreTestDiscoveryTest.php` with these complete contents:

```php
<?php

namespace IslamDev\Core\Tests\Unit\Bootstrap;

use DOMDocument;
use IslamDev\Core\Tests\TestCase as CoreTestCase;
use RuntimeException;
use Symfony\Component\Process\Process;

it('discovers package and root tests once through the normal runner', function () {
    expect($this)->not->toBeInstanceOf(CoreTestCase::class);

    $root = dirname(__DIR__, 6);
    $listing = tempnam('/work', 'core-discovery-');

    if ($listing === false) {
        throw new RuntimeException('Could not create the private discovery listing.');
    }

    try {
        $process = new Process(
            [PHP_BINARY, $root.'/vendor/bin/pest', '--list-tests-xml', $listing],
            $root,
        );
        $process->setTimeout(30);
        $process->mustRun();

        $document = new DOMDocument;

        if (! $document->load($listing, LIBXML_NONET)) {
            throw new RuntimeException('The test discovery listing is not valid XML.');
        }

        $counts = [
            'loader' => 0,
            'application' => 0,
            'discovery' => 0,
            'root_feature' => 0,
        ];

        foreach ($document->getElementsByTagName('testClass') as $class) {
            $name = $class->getAttribute('name');
            $methodCount = $class->getElementsByTagName('testMethod')->length;

            if (str_ends_with($name, '\\CoreServiceProviderTest')) {
                $counts['loader'] += $methodCount;
            }

            if (str_ends_with($name, '\\CoreApplicationTest')) {
                $counts['application'] += $methodCount;
            }

            if (str_ends_with($name, '\\CoreTestDiscoveryTest')) {
                $counts['discovery'] += $methodCount;
            }

            if ($name === 'Tests\\Feature\\ExampleTest') {
                $counts['root_feature'] += $methodCount;
            }
        }

        expect($counts)->toBe([
            'loader' => 4,
            'application' => 1,
            'discovery' => 1,
            'root_feature' => 1,
        ]);

        $ids = [];

        foreach ($document->getElementsByTagName('testMethod') as $method) {
            $ids[] = $method->getAttribute('id');
        }

        expect($ids)->toHaveCount(count(array_unique($ids)));
    } finally {
        if (is_file($listing) && ! unlink($listing)) {
            throw new RuntimeException('Could not remove the private discovery listing.');
        }
    }
});
```

The child runner uses the real default suites and shared bootstrap, but `--list-tests-xml` only enumerates tests; it never executes this test again. The 30-second timeout bounds the child process. XML avoids matching human-readable console formatting. The existing PHPUnit DOM dependency is used without adding another library.

The expected counts protect the four existing loader cases, the new Feature smoke case, this Core Unit case, and an existing root Feature case. The final assertion rejects duplicated test IDs across the complete listing. This Unit test deliberately has no Laravel application base and uses a repository-relative path instead of `base_path()`.

## 4. Exercise the existing safety guard through Core's entry point

**Replace** `plugins/islamdev/core/tests/Unit/Bootstrap/CoreBootstrapSafetyTest.php` with these complete contents:

```php
<?php

namespace IslamDev\Core\Tests\Unit\Bootstrap;

use Symfony\Component\Process\Process;

it('rejects development execution through the shared package bootstrap', function () {
    $root = dirname(__DIR__, 6);
    $process = new Process(
        [PHP_BINARY, $root.'/plugins/islamdev/core/tests/bootstrap.php'],
        $root,
        ['APP_ENV' => 'local'],
    );
    $process->setTimeout(10);
    $process->run();

    expect($process->isSuccessful())->toBeFalse();
    expect($process->getOutput().$process->getErrorOutput())
        ->toContain('Unsafe test environment: APP_ENV');
});

it('rejects database URL overrides without exposing secrets through the package bootstrap', function () {
    $root = dirname(__DIR__, 6);
    $secret = 'core-bootstrap-secret-that-must-not-appear';
    $process = new Process(
        [PHP_BINARY, $root.'/plugins/islamdev/core/tests/bootstrap.php'],
        $root,
        ['DB_URL' => 'pgsql://postgres:'.$secret.'@postgres/postgres'],
    );
    $process->setTimeout(10);
    $process->run();

    expect($process->isSuccessful())->toBeFalse();
    expect($process->getOutput().$process->getErrorOutput())
        ->toContain('Unsafe test environment: DB_URL')
        ->not->toContain($secret);
});
```

These checks call the real package bootstrap and its existing root guard. They add no second safety implementation. The root tests retain the full unsafe-environment matrix; the two package cases verify forwarding and secret redaction at the new entry point. These child processes fail before connecting to any overridden database target.

## 5. Format and run focused coverage

```bash
docker compose -f docker-compose.yaml exec -T app vendor/bin/pint --dirty --format agent
docker compose -f docker-compose.yaml exec -T app vendor/bin/pint plugins/islamdev/core/tests/Feature/Bootstrap/CoreApplicationTest.php plugins/islamdev/core/tests/Unit/Bootstrap/CoreTestDiscoveryTest.php plugins/islamdev/core/tests/Unit/Bootstrap/CoreBootstrapSafetyTest.php --format agent
git diff --check
```

The explicit file paths cover initially untracked tests. Review unrelated formatter changes separately and preserve pre-existing edits.

Use a fresh isolated testing project. Keep this host shell open through cleanup:

```bash
core_bootstrap_test_project="crownfalcon-core-bootstrap-$(date +%s)-$$"
docker compose -p "$core_bootstrap_test_project" -f docker-compose.testing.yaml config --quiet
docker compose -p "$core_bootstrap_test_project" -f docker-compose.testing.yaml up --build -d --wait --wait-timeout 240
docker compose -p "$core_bootstrap_test_project" -f docker-compose.testing.yaml run --rm tests php artisan test --compact plugins/islamdev/core/tests/Feature/Bootstrap/CoreApplicationTest.php plugins/islamdev/core/tests/Unit/Bootstrap --fail-on-skipped
```

Expected: four new cases pass without skips: one Feature smoke case, one discovery case, and two bootstrap-safety cases. The child listing also sees the unchanged four loader tests and root suite. Do not run these tests on the host or against development data; the existing inherited safety checks still apply.

Verify suite discovery and filtering explicitly:

```bash
docker compose -p "$core_bootstrap_test_project" -f docker-compose.testing.yaml run --rm tests vendor/bin/pest --list-tests --testsuite=CoreUnit
docker compose -p "$core_bootstrap_test_project" -f docker-compose.testing.yaml run --rm tests vendor/bin/pest --list-tests --testsuite=CoreFeature
docker compose -p "$core_bootstrap_test_project" -f docker-compose.testing.yaml run --rm tests php artisan test --compact --testsuite=CoreFeature --filter='serves the platform home through the package application test base' --fail-on-skipped
docker compose -p "$core_bootstrap_test_project" -f docker-compose.testing.yaml run --rm tests php artisan test --compact --testsuite=CoreUnit,CoreFeature --fail-on-skipped
```

Expected: CoreUnit lists three cases; CoreFeature lists five. The filtered command runs one smoke case. The combined package suites run eight cases once each. Do not add direct PHPUnit file entries or overlapping suite directories to make missing cases appear.

If a file changes after a failure, refresh copied source and rerun the focused checks:

```bash
docker compose -p "$core_bootstrap_test_project" -f docker-compose.testing.yaml up -d --force-recreate --wait --wait-timeout 240 app nginx worker-central worker-tenant
docker compose -p "$core_bootstrap_test_project" -f docker-compose.testing.yaml run --rm tests php artisan test --compact plugins/islamdev/core/tests/Feature/Bootstrap/CoreApplicationTest.php plugins/islamdev/core/tests/Unit/Bootstrap --fail-on-skipped
```

If discovery counts fail, inspect the listing and suite configuration before changing expectations. A lost Core base binding, missing root suite, or duplicated loader entry is a Step 05 defect to resolve. Keep failure output; do not skip the test or bypass the environment guard.

## 6. Retain root regression and clean up

Run root configuration/environment checks explicitly, then the full suite without suite filters:

```bash
docker compose -p "$core_bootstrap_test_project" -f docker-compose.testing.yaml run --rm tests php artisan test --compact tests/Feature/TenantInfrastructure/Platform/ConfigurationContractTest.php tests/Unit/TenantInfrastructure/Platform/TestEnvironmentTest.php --fail-on-skipped
docker compose -p "$core_bootstrap_test_project" -f docker-compose.testing.yaml run --rm tests php artisan test --compact --fail-on-skipped
```

Expected: root configuration/safety checks and the complete suite pass without skips. With no unrelated test changes, the previous 118-test baseline increases by four to 122 tests. Assertion counts may change; record the actual output.

After successful regression, delete only this disposable project's containers and volumes:

```bash
docker compose -p "$core_bootstrap_test_project" -f docker-compose.testing.yaml down --volumes --remove-orphans
```

On failure, retain its volumes for diagnosis and save the project name for eventual cleanup. Never delete development volumes or reset development databases.

For the existing startup/persistence/worker lifecycle harness:

```bash
npm ci
npm run build
bash tests/Support/check-infrastructure.sh
```

The build provides assets for existing infrastructure checks. The unchanged root harness uses its own isolated project, cleans it after success, and prints diagnostic cleanup instructions on failure. Existing infrastructure tests and support stay at the root until their scheduled ownership moves.

## 7. Provide review evidence

Send all three new files in the diff, suite/test listings, filtered/focused/root/full-suite results, Pint output, and root harness output. Include process errors when diagnosing failures; omit credentials and `.env` contents.

Acceptance requires meaningful Core application execution through its base, Core Unit discovery without an application binding, existing loader/new smoke/root discovery exactly once, preserved shared-bootstrap rejection/redaction, and passing existing regression. No application service or binding is added solely for tests.

Wait for review before marking Steps 05–06 complete or generating Step 07. Do not edit tracking as part of implementing this file.

## Sources and implementation limits

Step 05's [implementation guide](step-05-enable-package-test-discovery.md) records the existing Aureus adaptation and source revision `070cacc4ec39939ac3ddbf3f62cbad8bbd0000a9`. This test increment introduces no new upstream architecture. The package-owned test pattern is retained; ERP installation and global transaction helpers are not imported.

The installed PHPUnit 13.3.1 `ListTestsAsXmlCommand` source was inspected for its `testClass`/`testMethod` XML output and test IDs; installed Pest 5.1.3 source was inspected for generated class naming. Discovery matching uses class-name suffixes rather than full Pest-generated namespaces. Existing root safety tests provide the subprocess conventions. Boost search is unavailable; the existing inspected documentation and installed sources establish the APIs used here.

These are proposed implementation instructions. Syntax checks on the Markdown's code blocks are not a claim that the runtime suite was executed.
