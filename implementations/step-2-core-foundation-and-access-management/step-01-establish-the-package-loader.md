# Step 01 — Establish the package loader

Status: instructions only; implementation and verification are pending.

Approved scope: [Step 01 in the feature plan](../../docs/features/step-2-core-foundation-and-access-management/implementation.md#step-01--establish-the-package-loader). Follow the [development workflow](../../docs/my%20ai%20assisted%20workflow.md). This output uses the developer-requested `implementations/step-2-core-foundation-and-access-management/` directory.

## Objective and baseline

Replace Nwidart with Composer manifest merging and explicitly register the smallest mandatory Core package. Preserve existing application behavior, routes, migrations, tenancy paths, and test discovery. Core loading must not query tenant/module state. Internal Core organization and the shared provider base follow in Step 03; new loader tests follow in Step 02.

Inspected on 2026-10-09: Laravel 13.30.1, PHP container 8.4.25, Composer container 2.10.3, Filament 5.7.8, Livewire 4.4.3, Nwidart 13.0.0, Stancl Tenancy 3.10.1, Spatie Permission 8.3.0, Package Tools 1.93.2, Composer Merge Plugin 2.1.0. No `.ai/rules/` directory exists. Core does not exist. Both supporting libraries are installed transitively; Nwidart currently owns the merge-plugin dependency.

Prerequisites: completed tenant infrastructure, initialized development `.env`, Docker available, and the existing development services running. Run commands from the checkout root on the host unless a command explicitly enters a container. Preserve unrelated working-tree changes, including the existing relocation of tenant-infrastructure implementation documents.

## References and adaptation

Inspected Aureus `master` source on 2026-10-09: [root Composer manifest](https://github.com/aureuserp/aureuserp/blob/master/composer.json), [explicit providers](https://github.com/aureuserp/aureuserp/blob/master/bootstrap/providers.php), and [Package Tools-based provider](https://github.com/aureuserp/aureuserp/blob/master/plugins/webkul/plugin-manager/src/PackageServiceProvider.php). Immutable revision limitation: the available commit listing identifies `83c3679eaa1f63aa4f211811a51d6dfb3b19bc8d`, but fetching its files failed; it is not claimed as the verified revision of the inspected `master` files.

Reuse manifest merging and explicit provider registration. Do not copy Aureus's global installed-state route/migration gates. [Laravel 13 package documentation](https://laravel.com/framework/docs/13.x/packages#package-discovery) describes discovery for installed packages; merged local manifests do not establish independent installed-package records. Keep local provider registration exclusively in `bootstrap/providers.php`; omit local `extra.laravel.providers` metadata. [Composer Merge Plugin](https://github.com/wikimedia/composer-merge-plugin#usage) merges autoload and dependencies; extras and scripts remain unmerged. [Package Tools 1.93.2](https://github.com/spatie/laravel-package-tools/tree/1.93.2) supports Laravel 13 and its `configurePackage(Package $package): void` API was checked against the installed source.

Stancl paths remain unchanged in this increment. Their coordinated move belongs to steps 17–18; see [Stancl v3 migrations](https://tenancyforlaravel.com/docs/v3/migrations/).

## Files in this increment

| Path, relative to checkout root | Action |
| --- | --- |
| `composer.json` | Replace with the complete contents below |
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

The empty files retain required package directories in Git. Do not add migrations, routes, authentication, optional module tables, a second provider-registration mechanism, or package-test discovery in this increment.

## 1. Prepare using the current working application

```bash
cd /Users/eslamkamel/Documents/my_projects/livewire/CrownFalcon
git status --short
docker compose -f docker-compose.yaml exec -T app composer show --direct
docker compose -f docker-compose.yaml exec -T app php artisan route:list --except-vendor --no-interaction
docker compose -f docker-compose.yaml exec -T app php artisan list --raw --no-interaction
docker compose -f docker-compose.yaml exec -T app php artisan make:provider --help --no-interaction
```

Save the route and command outputs for comparison. Confirm `app/Providers/CoreServiceProvider.php` does not already exist; stop if it does, rather than overwrite unrelated work.

Stop development workers during the transition and clear caches while the old loader still works:

```bash
docker compose -f docker-compose.yaml stop worker-central worker-tenant
docker compose -f docker-compose.yaml exec -T app php artisan optimize:clear --no-interaction
docker compose -f docker-compose.yaml exec -T app php artisan make:provider CoreServiceProvider --no-interaction
mkdir -p plugins/islamdev/core/src plugins/islamdev/core/database/migrations/central plugins/islamdev/core/database/migrations/tenant plugins/islamdev/core/resources plugins/islamdev/core/routes plugins/islamdev/core/tests
mv app/Providers/CoreServiceProvider.php plugins/islamdev/core/src/CoreServiceProvider.php
touch plugins/islamdev/core/database/migrations/central/.gitkeep plugins/islamdev/core/database/migrations/tenant/.gitkeep plugins/islamdev/core/resources/.gitkeep plugins/islamdev/core/routes/.gitkeep plugins/islamdev/core/tests/.gitkeep
```

Laravel's generator may add `App\Providers\CoreServiceProvider::class` to the provider list. The complete replacement in section 4 removes that temporary entry.

## 2. Replace root `composer.json`

```json
{
    "$schema": "https://getcomposer.org/schema.json",
    "name": "laravel/laravel",
    "type": "project",
    "description": "The skeleton application for the Laravel framework.",
    "keywords": [
        "laravel",
        "framework"
    ],
    "license": "MIT",
    "require": {
        "filament/filament": "^5.0",
        "laravel/framework": "^13.17",
        "laravel/tinker": "^3.0",
        "livewire/livewire": "^4.4",
        "php": "^8.3",
        "spatie/laravel-package-tools": "^1.93.2",
        "spatie/laravel-permission": "^8.3",
        "stancl/tenancy": "^3.10",
        "wikimedia/composer-merge-plugin": "^2.1"
    },
    "require-dev": {
        "barryvdh/laravel-ide-helper": "^3.7",
        "fakerphp/faker": "^1.23",
        "laravel/boost": "^2.7",
        "laravel/pail": "^1.2.5",
        "laravel/pao": "^1.0.6",
        "laravel/pint": "^1.27",
        "mockery/mockery": "^1.6",
        "nunomaduro/collision": "^8.6",
        "pestphp/pest": "^5.1",
        "pestphp/pest-plugin-laravel": "^5.0"
    },
    "autoload": {
        "files": [
            "app/helpers.php"
        ],
        "psr-4": {
            "App\\": "app/",
            "Database\\Factories\\": "database/factories/",
            "Database\\Seeders\\": "database/seeders/"
        }
    },
    "autoload-dev": {
        "psr-4": {
            "Tests\\": "tests/"
        }
    },
    "scripts": {
        "setup": [
            "composer install",
            "@php -r \"file_exists('.env') || copy('.env.example', '.env');\"",
            "@php artisan key:generate",
            "@php artisan migrate --force",
            "npm install --ignore-scripts",
            "npm run build"
        ],
        "dev": [
            "Composer\\Config::disableProcessTimeout",
            "@php artisan dev"
        ],
        "test": [
            "@php artisan config:clear --ansi @no_additional_args",
            "@php artisan test"
        ],
        "post-autoload-dump": [
            "Illuminate\\Foundation\\ComposerScripts::postAutoloadDump",
            "@php artisan package:discover --ansi",
            "@php artisan filament:upgrade"
        ],
        "post-update-cmd": [
            "@php artisan vendor:publish --tag=laravel-assets --ansi --force"
        ],
        "post-root-package-install": [
            "@php -r \"file_exists('.env') || copy('.env.example', '.env');\""
        ],
        "post-create-project-cmd": [
            "@php artisan key:generate --ansi",
            "@php -r \"file_exists('database/database.sqlite') || touch('database/database.sqlite');\"",
            "@php artisan migrate --graceful --ansi"
        ],
        "pre-package-uninstall": [
            "Illuminate\\Foundation\\ComposerScripts::prePackageUninstall"
        ]
    },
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
    "config": {
        "optimize-autoloader": true,
        "preferred-install": "dist",
        "sort-packages": true,
        "allow-plugins": {
            "pestphp/pest-plugin": true,
            "php-http/discovery": true,
            "wikimedia/composer-merge-plugin": true
        }
    },
    "minimum-stability": "stable",
    "prefer-stable": true
}
```

Declare both loader libraries directly so removal of Nwidart cannot remove the merge plugin. The existing constraints of unrelated dependencies are preserved. Core-specific dependencies are also declared in its manifest. `merge-dev` supports future package dev mappings, but this step does not add them. `merge-extra` and `merge-scripts` are deliberately disabled; root Composer scripts remain authoritative.

## 3. Create Core manifest and replace generated provider

Create `plugins/islamdev/core/composer.json` with:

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

Replace `plugins/islamdev/core/src/CoreServiceProvider.php` entirely with:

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

The provider registers package metadata only. It does not register migration paths, query activation state, move existing tenancy services, or attach resources to a Filament panel.

## 4. Replace `bootstrap/providers.php`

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

Core loads first. Preserve the existing application providers. Do not also register Core through a package manifest or an application provider.

## 5. Remove obsolete Nwidart files

These commands delete only the inventoried obsolete configuration, unused asset loader, and generator templates:

```bash
rm config/modules.php vite-module-loader.js
rm -r stubs/nwidart-stubs
```

There are no implemented `Modules/` packages or source callers of the removed Vite helper in the inspected checkout. If your local implementation now differs, resolve that discrepancy before deleting those files. Leave unrelated stubs and `vite.config.js` unchanged.

## 6. Reconcile dependencies before booting the new provider

Do not run Artisan after the provider edit until Composer has generated its new mappings. Use the existing running app container:

```bash
docker compose -f docker-compose.yaml exec -T app composer update nwidart/laravel-modules wikimedia/composer-merge-plugin spatie/laravel-package-tools --minimal-changes --no-scripts --no-interaction --prefer-dist
docker compose -f docker-compose.yaml exec -T app composer validate --strict
docker compose -f docker-compose.yaml exec -T app composer validate --strict plugins/islamdev/core/composer.json
docker compose -f docker-compose.yaml exec -T app composer check-platform-reqs
docker compose -f docker-compose.yaml exec -T app php artisan optimize:clear --no-interaction
docker compose -f docker-compose.yaml exec -T app composer dump-autoload --optimize --strict-psr --no-interaction
```

Expected: Nwidart is removed; the merge plugin and Package Tools remain installed; Core's PSR-4 mapping is generated; the final autoload command successfully runs the existing package-discovery and Filament scripts. Review the lock diff: investigate unrelated dependency upgrades instead of accepting a broad update.

Check retained libraries and removed commands:

```bash
docker compose -f docker-compose.yaml exec -T app composer show wikimedia/composer-merge-plugin
docker compose -f docker-compose.yaml exec -T app composer show spatie/laravel-package-tools
docker compose -f docker-compose.yaml exec -T app composer show nwidart/laravel-modules
docker compose -f docker-compose.yaml exec -T app php artisan list --raw --no-interaction
docker compose -f docker-compose.yaml exec -T app php artisan route:list --except-vendor --no-interaction
```

The `composer show nwidart/laravel-modules` command must fail with “package not found”; this is the one expected nonzero result. Nwidart's `module:*` commands disappear. Existing application/tenant provisioning commands and routes remain present. Core does not appear as a separately installed `composer show islamdev/core` package: this architecture merges its manifest into the root project.

Verify autoloading and actual provider registration without writing a verification script:

```bash
docker compose -f docker-compose.yaml exec -T app php -r 'require "vendor/autoload.php"; $app = require "bootstrap/app.php"; $app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap(); $provider = $app->getProvider(IslamDev\Core\CoreServiceProvider::class); if (! $provider instanceof IslamDev\Core\CoreServiceProvider) { throw new RuntimeException("Core provider was not registered."); } echo "PASS: Core autoload and provider boot\n";'
```

Format the changed PHP. The additional explicit path ensures the new, initially untracked package file is formatted too:

```bash
docker compose -f docker-compose.yaml exec -T app vendor/bin/pint --dirty --format agent
docker compose -f docker-compose.yaml exec -T app vendor/bin/pint plugins/islamdev/core/src/CoreServiceProvider.php bootstrap/providers.php --format agent
git diff --check
```

## 7. Existing focused regression and cached boot

Run all commands in this section in the same host shell. Use a new disposable Compose project so copied source cannot retain deleted files from an older test volume. Existing `.env` credentials are inherited according to the established harness; never run these tests against development databases.

```bash
loader_test_project="crownfalcon-core-loader-$(date +%s)-$$"
docker compose -p "$loader_test_project" -f docker-compose.testing.yaml config --quiet
docker compose -p "$loader_test_project" -f docker-compose.testing.yaml up --build -d --wait --wait-timeout 240
docker compose -p "$loader_test_project" -f docker-compose.testing.yaml run --rm tests php artisan test --compact tests/Feature/TenantInfrastructure/Platform tests/Feature/TenantInfrastructure/Provisioning/CreateLocalTenantTest.php tests/Feature/TenantInfrastructure/Routing/HostRoutingTest.php --fail-on-skipped
```

Expected: existing platform configuration/database checks, tenant provisioning, and host routing pass without skipped tests.

Check configuration-cached boot in the copied testing application, then clear the cache before any further test-container startup (the safety bootstrap rejects cached configuration):

```bash
docker compose -p "$loader_test_project" -f docker-compose.testing.yaml exec -T app php artisan config:cache --no-interaction
docker compose -p "$loader_test_project" -f docker-compose.testing.yaml exec -T app php artisan route:list --except-vendor --no-interaction
docker compose -p "$loader_test_project" -f docker-compose.testing.yaml exec -T app php -r 'require "vendor/autoload.php"; $app = require "bootstrap/app.php"; $app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap(); if (! $app->configurationIsCached() || ! $app->getProvider(IslamDev\Core\CoreServiceProvider::class)) { throw new RuntimeException("Cached Core boot failed."); } echo "PASS: cached Core boot\n";'
docker compose -p "$loader_test_project" -f docker-compose.testing.yaml exec -T app php artisan config:clear --no-interaction
```

Expected: caching succeeds, route registration is preserved, and the Core provider remains loaded. If a check fails, clear the test config cache before retrying. These are immediate checks; Step 02 supplies dedicated automated loader coverage, including startup without optional-module tables and observable duplicate-registration behavior.

After focused checks pass, delete only this disposable project's test volumes:

```bash
docker compose -p "$loader_test_project" -f docker-compose.testing.yaml down --volumes --remove-orphans
```

Restart development workers to load the new autoloader:

```bash
docker compose -f docker-compose.yaml up -d --force-recreate worker-central worker-tenant
```

Before submitting review evidence, run the established full regression harness:

```bash
npm ci
npm run build
bash tests/Support/check-infrastructure.sh
```

This runs the complete existing suite plus infrastructure lifecycle checks in its own disposable project. It cleans its own volumes after success and reports retained volumes/cleanup instructions on failure. Do not run development `down --volumes`, `migrate:fresh`, or database resets.

## Failure handling

- Autoload cannot find Core: verify the exact `IslamDev` capitalization, manifest path, merge-plugin installation, and file namespace; rerun the targeted update and autoload commands. Do not add a second root PSR-4 mapping as a workaround.
- Composer update fails: keep development workers stopped, fix the reported dependency/network issue, and rerun section 6. Do not boot partially updated code or broaden to an unrestricted dependency update.
- A generated `App\Providers\CoreServiceProvider` entry remains: replace the provider list using section 4 before retrying discovery.
- Cached Nwidart references remain: clear caches as directed. Do not commit generated `bootstrap/cache` files.
- Focused tests fail: retain that disposable project's volumes for diagnosis. Restore cache-cleared state before starting another test container, and use the exact project variable for cleanup. Do not advance.
- Pint changes unrelated existing files: inspect them separately and exclude only formatter changes introduced by this run, preserving pre-existing developer edits.

## Review handoff and completion criteria

Provide the diff for this increment, including new files and deleted Nwidart templates; the Composer update/validation output and lock changes; provider-boot and cached-boot results; before/after route and command comparisons; focused test output; Pint results; and full regression output. Do not include credentials or `.env` contents.

Acceptance requires successful Composer autoload generation and application/Artisan boot, exactly one explicit Core registration, removal of the old active loader, preserved existing routes/tests, and no activation-state dependency in the new Core provider. No migration or tenant behavior changes are intended.

Wait for review of the implementation diff and immediate checks before generating Step 02. The implementation/testing pair remains incomplete until Step 02 is implemented, reviewed, and verified. Do not update the feature tracker or `docs/CURRENT_FEATURE.md` as part of this implementation.
