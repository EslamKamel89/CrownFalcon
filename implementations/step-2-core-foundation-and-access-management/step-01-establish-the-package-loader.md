# Step 01 — Establish the package loader

Status: walkthrough ready; implementation and verification are pending.

In this step, you will create the smallest Core package, connect its manifest to Composer, replace Nwidart, and check that the application still boots. Work through the sections in order. Each section explains the next change and what you should see before continuing.

Approved scope: [Establish the package loader](../../docs/features/step-2-core-foundation-and-access-management/implementation.md#step-01--establish-the-package-loader). Follow the [development workflow](../../docs/my%20ai%20assisted%20workflow.md). This file is in the implementation directory you requested.

## 1. Start from the working application

Use the completed tenant-infrastructure environment, with Docker running, development services available, and `.env` already initialized. All commands below run from the host checkout; commands starting with `docker compose ... exec` run inside the named container.

First, inspect your working tree and capture the commands and routes that already exist:

```bash
cd /Users/eslamkamel/Documents/my_projects/livewire/CrownFalcon
git status --short
docker compose -f docker-compose.yaml exec -T app composer show --direct
docker compose -f docker-compose.yaml exec -T app php artisan route:list --except-vendor --no-interaction
docker compose -f docker-compose.yaml exec -T app php artisan list --raw --no-interaction
```

Keep the route and command outputs for comparison at the end. Preserve unrelated changes, including any relocation of earlier implementation documents.

The inspected baseline is Laravel 13.30.1, Filament 5.7.8, Livewire 4.4.3, Stancl Tenancy 3.10.1, Spatie Permission 8.3.0, and Nwidart 13.0.0. The PHP container uses PHP 8.4.25 and Composer 2.10.3. Package Tools 1.93.2 and Composer Merge Plugin 2.1.0 are already installed indirectly; Nwidart currently supplies the merge-plugin dependency. No Core package or `.ai/rules/` directory exists in that baseline.

**Checkpoint:** the existing application boots, and you have its route/command baseline. If your checkout already contains a Core implementation, reconcile that difference before following the create instructions.

## 2. Pause workers and prepare the package folder

Pause development workers so they do not run against changing dependencies. Clear Laravel's caches while Nwidart is still installed:

```bash
docker compose -f docker-compose.yaml stop worker-central worker-tenant
docker compose -f docker-compose.yaml exec -T app php artisan optimize:clear --no-interaction
```

Now create Core's directories:

```bash
mkdir -p plugins/islamdev/core/src
mkdir -p plugins/islamdev/core/database/migrations/central
mkdir -p plugins/islamdev/core/database/migrations/tenant
mkdir -p plugins/islamdev/core/resources plugins/islamdev/core/routes plugins/islamdev/core/tests
touch plugins/islamdev/core/database/migrations/central/.gitkeep
touch plugins/islamdev/core/database/migrations/tenant/.gitkeep
touch plugins/islamdev/core/resources/.gitkeep plugins/islamdev/core/routes/.gitkeep plugins/islamdev/core/tests/.gitkeep
```

Each `.gitkeep` is an empty file that retains its directory in Git. The migration directories are separate from the start; their contents and registration arrive in later steps.

**Checkpoint:** `plugins/islamdev/core/` has its package structure, and development workers are stopped.

## 3. Give Core its own Composer manifest

Composer needs to know the package's dependencies and namespace before it can load Core classes. Create `plugins/islamdev/core/composer.json` with these complete contents:

```json
{
    "name": "islamdev/core",
    "description": "Mandatory CrownFalcon foundation package.",
    "type": "library",
    "license": "MIT",
    "require": {
        "php": "^8.3",
        "illuminate/support": "^13.17",
        "spatie/laravel-package-tools": "^1.93.2"
    },
    "autoload": {
        "psr-4": {
            "IslamDev\\Core\\": "src/"
        }
    }
}
```

`IslamDev\\Core\\` maps to this package's `src/` directory. The package declares the framework and Package Tools dependencies it uses. Provider registration will be explicit in Laravel's bootstrap file, so this manifest has no `extra.laravel.providers` entry.

## 4. Generate the provider, then place it inside Core

Confirm that `app/Providers/CoreServiceProvider.php` does not already exist. Use Laravel's generator while the current application can still boot:

```bash
docker compose -f docker-compose.yaml exec -T app php artisan make:provider --help --no-interaction
docker compose -f docker-compose.yaml exec -T app php artisan make:provider CoreServiceProvider --no-interaction
mv app/Providers/CoreServiceProvider.php plugins/islamdev/core/src/CoreServiceProvider.php
```

Replace the moved `plugins/islamdev/core/src/CoreServiceProvider.php` entirely with:

```php
<?php

namespace IslamDev\Core;

use Spatie\LaravelPackageTools\Package;
use Spatie\LaravelPackageTools\PackageServiceProvider;

class CoreServiceProvider extends PackageServiceProvider
{
    public function configurePackage(Package $package): void
    {
        $package->name('core');
    }
}
```

This is enough for Package Tools to recognize Core. It registers package metadata and has no tenant-state lookup. Existing tenancy behavior stays in its current location for this step.

Laravel's generator may have registered the temporary `App\Providers\CoreServiceProvider` class. Fix that immediately by replacing `bootstrap/providers.php` entirely with:

```php
<?php

return [
    IslamDev\Core\CoreServiceProvider::class,
    App\Providers\AppServiceProvider::class,
    App\Providers\Filament\AdminPanelProvider::class,
    App\Providers\TenancyServiceProvider::class,
    Spatie\Permission\PermissionServiceProvider::class,
];
```

Core loads first, followed by the existing application providers. This is the only local-package provider-registration convention.

**Checkpoint:** the class lives under Core with the correct namespace, and the bootstrap list references it exactly once. **From here until section 7 completes, do not run Artisan or restart the application:** Composer has not generated the new autoload mapping yet.

## 5. Connect package manifests to root Composer

Open root `composer.json`. You only need two targeted changes; leave its other sections intact.

First, locate its top-level `"require"` object, currently containing `"nwidart/laravel-modules": "^13.0"`. Replace that whole object, including its trailing comma, with:

```json
    "require": {
        "php": "^8.3",
        "filament/filament": "^5.0",
        "laravel/framework": "^13.17",
        "laravel/tinker": "^3.0",
        "livewire/livewire": "^4.4",
        "spatie/laravel-package-tools": "^1.93.2",
        "spatie/laravel-permission": "^8.3",
        "stancl/tenancy": "^3.10",
        "wikimedia/composer-merge-plugin": "^2.1"
    },
```

This removes Nwidart and makes the two loader libraries direct dependencies. Keeping the merge plugin explicitly is essential: removing its current owner must not remove the replacement loader.

Next, locate this exact top-level block:

```json
    "extra": {
        "laravel": {
            "dont-discover": []
        }
    },
```

Replace it with:

```json
    "extra": {
        "laravel": {
            "dont-discover": []
        },
        "merge-plugin": {
            "include": [
                "plugins/*/*/composer.json"
            ],
            "recurse": false,
            "replace": false,
            "ignore-duplicates": false,
            "merge-dev": true,
            "merge-extra": false,
            "merge-scripts": false
        }
    },
```

The glob tells Composer to read package manifests during dependency and autoload setup. Package scripts and extra metadata remain unmerged; root scripts and explicit Laravel provider registration remain authoritative. Development mappings can be merged when introduced in their later step.

The existing `config.allow-plugins` already contains `"wikimedia/composer-merge-plugin": true`; keep that entry. Do not hand-edit `composer.lock`.

**Checkpoint:** root Composer now describes the replacement loader, and Core's manifest describes its own namespace. The actual dependency transition happens in section 7.

## 6. Remove the obsolete loader files

The dependency change also makes Nwidart's configuration, templates, and unused asset loader obsolete. The inspected source has no implemented `Modules/` packages and no caller of `vite-module-loader.js`; the current Vite configuration uses root assets directly.

Delete these exact obsolete paths:

```bash
rm config/modules.php vite-module-loader.js
rm -r stubs/nwidart-stubs
```

These are deletions of the old loader's files. If you have added local modules or callers since the inspected baseline, resolve them before deleting. Keep unrelated stubs and `vite.config.js`.

## 7. Update dependencies and rebuild autoloading

The file edits are now complete. Use the existing running app container to reconcile the lock file without running application scripts during the transition:

```bash
docker compose -f docker-compose.yaml exec -T app composer update nwidart/laravel-modules wikimedia/composer-merge-plugin spatie/laravel-package-tools --minimal-changes --no-scripts --no-interaction --prefer-dist
docker compose -f docker-compose.yaml exec -T app composer validate --strict
docker compose -f docker-compose.yaml exec -T app composer validate --strict plugins/islamdev/core/composer.json
docker compose -f docker-compose.yaml exec -T app composer check-platform-reqs
docker compose -f docker-compose.yaml exec -T app php artisan optimize:clear --no-interaction
docker compose -f docker-compose.yaml exec -T app composer dump-autoload --optimize --strict-psr --no-interaction
```

The first command removes Nwidart and generates the merged autoload mappings. Only after that succeeds can Artisan safely boot the new provider. The final autoload command runs the existing package-discovery and Filament scripts.

**Checkpoint:** both Composer manifests validate, platform requirements pass, and autoload generation finishes successfully. Review `composer.lock`: Nwidart should disappear and both loader libraries should remain. Investigate unrelated dependency upgrades before continuing.

If dependency resolution or downloads fail, keep workers stopped, fix the reported problem, and rerun this section. Do not broaden to an unrestricted Composer update or boot a partially updated application.

## 8. Check development boot and finish the transition

Check the retained dependencies:

```bash
docker compose -f docker-compose.yaml exec -T app composer show wikimedia/composer-merge-plugin
docker compose -f docker-compose.yaml exec -T app composer show spatie/laravel-package-tools
```

Then check the removed dependency separately:

```bash
docker compose -f docker-compose.yaml exec -T app composer show nwidart/laravel-modules
```

That last command should return “package not found” with a nonzero exit status. Core itself will not appear as a separately installed `composer show islamdev/core` package: its manifest is merged into the root project.

Now compare Laravel's command and route lists with your baseline:

```bash
docker compose -f docker-compose.yaml exec -T app php artisan list --raw --no-interaction
docker compose -f docker-compose.yaml exec -T app php artisan route:list --except-vendor --no-interaction
```

Nwidart's `module:*` commands should be gone. Existing application routes and tenant-provisioning commands should still be available.

Check that Laravel actually loaded Core's provider:

```bash
docker compose -f docker-compose.yaml exec -T app php -r 'require "vendor/autoload.php"; $app = require "bootstrap/app.php"; $app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap(); $provider = $app->getProvider(IslamDev\Core\CoreServiceProvider::class); if (! $provider instanceof IslamDev\Core\CoreServiceProvider) { throw new RuntimeException("Core provider was not registered."); } echo "PASS: Core autoload and provider boot\n";'
```

Expected output: `PASS: Core autoload and provider boot`.

Format the changed PHP. The explicit paths also cover the initially untracked provider file:

```bash
docker compose -f docker-compose.yaml exec -T app vendor/bin/pint --dirty --format agent
docker compose -f docker-compose.yaml exec -T app vendor/bin/pint plugins/islamdev/core/src/CoreServiceProvider.php bootstrap/providers.php --format agent
git diff --check
```

Review any unrelated formatter changes separately and preserve pre-existing developer edits. Once these checks pass, restart the development workers so they load the new autoloader:

```bash
docker compose -f docker-compose.yaml up -d --force-recreate worker-central worker-tenant
```

**Checkpoint:** development boot works, Core is registered, and the workers have been recreated with the new dependencies.

## 9. Run the existing focused tests in isolation

Keep the same host shell open through sections 9 and 10 so the test-project variable remains available. Use a new disposable Compose project so copied source cannot retain deleted files from an older test volume. Existing `.env` credentials are inherited according to the established harness; never run these tests against development databases.

```bash
loader_test_project="crownfalcon-core-loader-$(date +%s)-$$"
docker compose -p "$loader_test_project" -f docker-compose.testing.yaml config --quiet
docker compose -p "$loader_test_project" -f docker-compose.testing.yaml up --build -d --wait --wait-timeout 240
docker compose -p "$loader_test_project" -f docker-compose.testing.yaml run --rm tests php artisan test --compact tests/Feature/TenantInfrastructure/Platform tests/Feature/TenantInfrastructure/Provisioning/CreateLocalTenantTest.php tests/Feature/TenantInfrastructure/Routing/HostRoutingTest.php --fail-on-skipped
```

Expected: existing platform configuration/database checks, tenant provisioning, and host routing pass without skipped tests.

**Checkpoint:** the existing platform, provisioning, and host-routing tests pass. New loader test code belongs to Step 02.

## 10. Check cached boot, then clean up the test environment

Check configuration-cached boot in the copied testing application, then clear the cache before any further test-container startup (the safety bootstrap rejects cached configuration):

```bash
docker compose -p "$loader_test_project" -f docker-compose.testing.yaml exec -T app php artisan config:cache --no-interaction
docker compose -p "$loader_test_project" -f docker-compose.testing.yaml exec -T app php artisan route:list --except-vendor --no-interaction
docker compose -p "$loader_test_project" -f docker-compose.testing.yaml exec -T app php -r 'require "vendor/autoload.php"; $app = require "bootstrap/app.php"; $app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap(); if (! $app->configurationIsCached() || ! $app->getProvider(IslamDev\Core\CoreServiceProvider::class)) { throw new RuntimeException("Cached Core boot failed."); } echo "PASS: cached Core boot\n";'
docker compose -p "$loader_test_project" -f docker-compose.testing.yaml exec -T app php artisan config:clear --no-interaction
```

Expected: caching succeeds, route registration is preserved, and the Core provider remains loaded. If a check fails, clear the test config cache before retrying. These are immediate checks; Step 02 supplies dedicated automated loader coverage, including startup without optional-module tables and observable duplicate-registration behavior.

After these checks pass, delete only this disposable project's test volumes:

```bash
docker compose -p "$loader_test_project" -f docker-compose.testing.yaml down --volumes --remove-orphans
```

If a check fails, keep that project's volumes for diagnosis. Clear its configuration cache before starting another test container; use the same `loader_test_project` value when you eventually clean it up. Never delete development volumes or reset development databases.

## 11. Run full regression and send the result for review

The focused checks establish the immediate behavior. Now run the existing infrastructure harness for the complete regression:

```bash
npm ci
npm run build
bash tests/Support/check-infrastructure.sh
```

This runs the complete existing suite plus infrastructure lifecycle checks in its own disposable project. It cleans its own volumes after success and reports retained volumes/cleanup instructions on failure. Do not run development `down --volumes`, `migrate:fresh`, or database resets.

Before sending your changes, inspect the diff and check whitespace:

```bash
git diff --check
git diff --stat
git status --short
```

Include new package files in the review diff as well as tracked changes and deleted templates. Send:

- The implementation diff and Composer lock changes.
- Composer update, validation, and platform-check results.
- Before/after route and command comparisons, plus provider and cached-boot outputs.
- Pint, focused-test, and full-regression results.

Keep credentials and `.env` contents out of the evidence. Acceptance requires working autoload/application boot, exactly one explicit Core registration, removal of the active Nwidart loader, preserved existing behavior, and no activation-state dependency in Core loading.

Wait for review before generating Step 02. This implementation is not the completion of its implementation/testing pair. Keep feature progress and `docs/CURRENT_FEATURE.md` unchanged during this step.

## Troubleshooting

- **Core class cannot be found:** check `IslamDev` capitalization, the manifest path, merge-plugin installation, and the provider namespace. Rerun section 7; do not add a second root PSR-4 mapping.
- **Temporary App provider cannot be found:** apply the complete `bootstrap/providers.php` replacement in section 4.
- **Nwidart appears in cached configuration:** clear caches as directed. Do not commit generated `bootstrap/cache` files.
- **Regression fails:** resolve the failure and provide new evidence before advancing.

## Changed-path reference

| Path, relative to checkout root | Action |
| --- | --- |
| `composer.json` | Replace the exact blocks specified in the walkthrough |
| `composer.lock` | Regenerate using the targeted Composer update below; do not hand-edit |
| `bootstrap/providers.php` | Replace with the complete contents below |
| `plugins/islamdev/core/composer.json` | Create |
| `plugins/islamdev/core/src/CoreServiceProvider.php` | Generate, move, then replace |
| `plugins/islamdev/core/database/migrations/central/.gitkeep` | Create empty file |
| `plugins/islamdev/core/database/migrations/tenant/.gitkeep` | Create empty file |
| `plugins/islamdev/core/resources/.gitkeep` | Create empty file |
| `plugins/islamdev/core/routes/.gitkeep` | Create empty file |
| `plugins/islamdev/core/tests/.gitkeep` | Create empty file |
| `config/modules.php` | Delete obsolete Nwidart configuration |
| `vite-module-loader.js` | Delete unused Nwidart asset loader; current Vite config does not import it |
| `stubs/nwidart-stubs/` | Delete obsolete Nwidart generator templates |

The empty files retain the package directories in Git. Migration moves, authentication, module activation, and package-test discovery belong to their later planned steps.

## Source references

Inspected Aureus `master` source on 2026-10-09: [root Composer manifest](https://github.com/aureuserp/aureuserp/blob/master/composer.json), [explicit providers](https://github.com/aureuserp/aureuserp/blob/master/bootstrap/providers.php), and [Package Tools-based provider](https://github.com/aureuserp/aureuserp/blob/master/plugins/webkul/plugin-manager/src/PackageServiceProvider.php). Immutable revision limitation: the available commit listing identifies `83c3679eaa1f63aa4f211811a51d6dfb3b19bc8d`, but fetching its files failed; it is not claimed as the verified revision of the inspected `master` files.

Reuse manifest merging and explicit provider registration. Do not copy Aureus's global installed-state route/migration gates. [Laravel 13 package documentation](https://laravel.com/framework/docs/13.x/packages#package-discovery) describes discovery for installed packages; merged local manifests do not establish independent installed-package records. Keep local provider registration exclusively in `bootstrap/providers.php`; omit local `extra.laravel.providers` metadata. [Composer Merge Plugin](https://github.com/wikimedia/composer-merge-plugin#usage) merges autoload and dependencies; extras and scripts remain unmerged. [Package Tools 1.93.2](https://github.com/spatie/laravel-package-tools/tree/1.93.2) supports Laravel 13 and its `configurePackage(Package $package): void` API was checked against the installed source.

Stancl paths remain unchanged in this increment. Their coordinated move belongs to steps 17–18; see [Stancl v3 migrations](https://tenancyforlaravel.com/docs/v3/migrations/).
