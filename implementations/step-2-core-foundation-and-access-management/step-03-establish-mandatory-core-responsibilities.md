# Step 03 — Establish mandatory Core responsibilities

Status: implementation lesson only; code changes and verification are pending.

[Approved Step 03](../../docs/features/step-2-core-foundation-and-access-management/implementation.md#step-03--establish-mandatory-core-responsibilities) follows the completed loader implementation/testing pair. Apply this lesson in order. It explains the provider changes and their effect on boot without repeating basic PHP syntax.

## 1. Check what already exists

Use the existing development Docker stack, with `.env` initialized. Run commands from the host checkout unless they explicitly enter a container:

```bash
cd /Users/eslamkamel/Documents/my_projects/livewire/CrownFalcon
git status --short
docker compose -f docker-compose.yaml exec -T app composer show spatie/laravel-package-tools
docker compose -f docker-compose.yaml exec -T app php artisan make:class --help --no-interaction
```

The inspected checkout uses Laravel 13.30.1, PHP 8.4.25 in Docker, and Package Tools 1.93.3. The version check confirms that the provider code below matches the installed library. The generator help confirms the class command before using it. Preserve unrelated working-tree changes.

Core already has:

- `composer.json` identifying `islamdev/core`, with production and test namespace mappings.
- A concrete `CoreServiceProvider` that directly extends Spatie's provider and sets the package name `core`.
- Explicit registration of that concrete provider, first in `bootstrap/providers.php`.
- Internal Security, Tenancy, Module Management, Settings, and Localization folders with responsibility documentation.
- Separate empty central/tenant migration directories and package-owned loader tests.

These existing folders satisfy the organizational part of Step 03. Reuse them. Existing application behavior still lives outside Core until its scheduled move; do not populate the folders with placeholder services or move tenancy code in this step.

The final application diff for this step should contain only:

| Path relative to checkout root | Action |
| --- | --- |
| `plugins/islamdev/core/src/PackageServiceProvider.php` | Create the shared abstract base |
| `plugins/islamdev/core/src/CoreServiceProvider.php` | Replace with the complete code below |

Core's Composer manifest, root provider list, resources, routes, migrations, and test wiring require no edits in this increment. Root Composer currently supplies Core's runtime dependencies; the previously discussed package dependency metadata improvement is not included here.

**Checkpoint:** the loader works, the responsibility folders already exist, and you are adding a shared provider boundary rather than implementing the later services.

## 2. Create the shared package-provider base

Generate the initial generic class and move it into Core. Use `make:class` because this is an abstract base, not another concrete application provider to register. Confirm neither source nor destination file already exists; inspect existing work instead of overwriting it.

```bash
docker compose -f docker-compose.yaml exec -T app php artisan make:class PackageServiceProvider --no-interaction
mv app/PackageServiceProvider.php plugins/islamdev/core/src/PackageServiceProvider.php
```

Replace the moved `plugins/islamdev/core/src/PackageServiceProvider.php` entirely with:

```php
<?php

namespace IslamDev\Core;

use Spatie\LaravelPackageTools\PackageServiceProvider as BasePackageServiceProvider;

abstract class PackageServiceProvider extends BasePackageServiceProvider
{
}
```

### Why the base is abstract and has no methods yet

This class is the shared parent for CrownFalcon package providers. Marking it `abstract` prevents it from being registered or constructed as a working package. A concrete child must supply the `configurePackage()` implementation required by Spatie.

The empty body is intentional. It inherits Spatie's existing registration and boot methods without changing them. We are not adding an empty business service; the approved step explicitly requires this shared provider base, and inheritance already gives it working behavior.

In Package Tools 1.93.3, the inherited `register()` method creates the package metadata object, determines its resource base path, calls the concrete child's `configurePackage()`, checks that a name was supplied, registers configuration, and calls the registration hook. The inherited `boot()` method processes the resources that were actually declared and calls the boot hook.

Copying these methods into our base would make us responsible for maintaining a second version of that lifecycle. Keeping them inherited preserves the behavior already tested in Step 02. Resource paths continue to be derived from the concrete provider's location, so this base does not redirect future packages' resources into Core.

Do not register this abstract class in `bootstrap/providers.php`. The application must register a concrete provider that identifies a real package.

**Checkpoint:** the shared base exists in Core, with no additional registrations or runtime behavior. No Composer mapping change is needed because it is under the existing `IslamDev\Core` mapping.

## 3. Connect Core to the shared base and name its identity

Replace `plugins/islamdev/core/src/CoreServiceProvider.php` entirely with:

```php
<?php

namespace IslamDev\Core;

use Spatie\LaravelPackageTools\Package;

class CoreServiceProvider extends PackageServiceProvider
{
    public const string NAME = 'core';

    public function configurePackage(Package $package): void
    {
        $package->name(self::NAME);
    }
}
```

### What changes in this provider

Core now extends our package-owned base. That base still extends Spatie, so the inherited startup behavior remains the same. The inheritance chain is:

```text
CoreServiceProvider
    → IslamDev\Core\PackageServiceProvider
        → Spatie\LaravelPackageTools\PackageServiceProvider
```

The `NAME` constant gives Core's package identity an explicit declaration. `public const string` is supported by the project's PHP 8.4 runtime. `self::NAME` passes that declared value to Package Tools; the resulting package name is still `core`, so the existing loader tests retain the same expected result. `islamdev/core` remains the Composer package name; `core` is the name configured inside Package Tools.

The `configurePackage(Package $package): void` signature stays exactly as Spatie requires. Spatie's inherited registration method calls it on this concrete provider. We only declare the name because this increment introduces no resource files or business bindings to register.

There is no `register()` or `boot()` override, no database-backed mandatory flag, and no activation lookup. Core remains mandatory through its unconditional concrete registration in the application bootstrap. Its availability does not depend on future module-state tables.

### Keep the existing internal responsibilities

Security, Tenancy, Module Management, and Settings remain internal areas of one Core package. Localization's existing scaffold also remains. Their README files identify ownership; they do not create separate providers or imply that the planned classes already exist.

No Filament plugin is introduced here. Later platform/tenant panel registration will explicitly target the appropriate panel and authentication/database context. Likewise, empty migration directories are not registered as a global combined migration path; the scoped migration work remains in steps 15–18.

**Checkpoint:** the concrete provider now uses the shared base, its configured name is unchanged, and it remains free of database and optional-module dependencies.

## 4. Rebuild autoloading and check startup

Rebuild the optimized autoloader so the new class is included, then run the existing application commands:

```bash
docker compose -f docker-compose.yaml exec -T app composer dump-autoload --dev --optimize --strict-psr --no-interaction
docker compose -f docker-compose.yaml exec -T app php artisan list --raw --no-interaction
docker compose -f docker-compose.yaml exec -T app php artisan route:list --except-vendor --no-interaction
```

The autoload command includes development mappings and runs the established package-discovery/Filament scripts. `--strict-psr` makes mapping errors fail explicitly. There is no dependency update in this step.

The command and route listings should retain the existing application behavior. Neither of the new class relationships creates routes or commands by itself.

Check the new inheritance and identity directly:

```bash
docker compose -f docker-compose.yaml exec -T app php -r 'require "vendor/autoload.php"; if (! (new ReflectionClass(IslamDev\Core\PackageServiceProvider::class))->isAbstract() || ! is_subclass_of(IslamDev\Core\CoreServiceProvider::class, IslamDev\Core\PackageServiceProvider::class) || ! is_subclass_of(IslamDev\Core\PackageServiceProvider::class, Spatie\LaravelPackageTools\PackageServiceProvider::class) || IslamDev\Core\CoreServiceProvider::NAME !== "core") { throw new RuntimeException("Core provider structure is incorrect."); } echo "PASS: shared provider inheritance and Core identity\n";'
```

This is an immediate class-structure check, not a new verification script or automated test. It verifies that the base cannot be instantiated, Core uses it, it still inherits Spatie, and the name is unchanged. Existing loader tests below check actual application registration; Step 04 supplies dedicated new coverage.

Read `bootstrap/providers.php` and confirm that its single Core entry still names `CoreServiceProvider`. Do not add `PackageServiceProvider` or replace the concrete entry with it.

Format the changed PHP, including the initially untracked new file:

```bash
docker compose -f docker-compose.yaml exec -T app vendor/bin/pint --dirty --format agent
docker compose -f docker-compose.yaml exec -T app vendor/bin/pint plugins/islamdev/core/src/PackageServiceProvider.php plugins/islamdev/core/src/CoreServiceProvider.php --format agent
git diff --check
```

Review any unrelated formatter changes separately while preserving pre-existing edits. The explicit file paths ensure the new base is formatted even if `--dirty` does not include untracked files.

Refresh development workers after successful startup checks:

```bash
docker compose -f docker-compose.yaml up -d --force-recreate worker-central worker-tenant
```

This recreates worker containers with the changed code; it does not delete their volumes or queued data.

## 5. Run the existing tests in the isolated environment

Use a new testing Compose project so its application receives the current source. Keep the same host shell open through cleanup:

```bash
core_foundation_test_project="crownfalcon-core-foundation-$(date +%s)-$$"
docker compose -p "$core_foundation_test_project" -f docker-compose.testing.yaml config --quiet
docker compose -p "$core_foundation_test_project" -f docker-compose.testing.yaml up --build -d --wait --wait-timeout 240
docker compose -p "$core_foundation_test_project" -f docker-compose.testing.yaml run --rm tests php artisan test --compact plugins/islamdev/core/tests/Feature/PackageLoading/CoreServiceProviderTest.php --fail-on-skipped
```

The project variable gives this run its own containers and volumes. Compose validates the configuration, builds/starts services, and waits a bounded time for readiness. Its existing entrypoint copies the checkout into the testing workspace. The final command runs only the existing loader file; skipped coverage is a failure.

Expected: both Step 02 loader tests pass. They should still observe the real registered provider and metadata named `core`, one declaration/instance, database-independent startup, and cached boot in a fresh process. These checks protect against accidentally changing Core's startup while adding its shared parent.

Then run the loader coverage with the existing platform regression:

```bash
docker compose -p "$core_foundation_test_project" -f docker-compose.testing.yaml run --rm tests php artisan test --compact plugins/islamdev/core/tests/Feature/PackageLoading/CoreServiceProviderTest.php tests/Feature/TenantInfrastructure/Platform --fail-on-skipped
```

Expected: loader and real PostgreSQL/Redis platform tests pass together. Do not edit or move these tests in this implementation step.

If you change the PHP after a failed check, refresh the copied-source containers before rerunning the focused tests:

```bash
docker compose -p "$core_foundation_test_project" -f docker-compose.testing.yaml up -d --force-recreate --wait --wait-timeout 240 app nginx worker-central worker-tenant
docker compose -p "$core_foundation_test_project" -f docker-compose.testing.yaml run --rm tests php artisan test --compact plugins/islamdev/core/tests/Feature/PackageLoading/CoreServiceProviderTest.php --fail-on-skipped
```

Recreating services refreshes source; it does not reset the testing database. Resolve genuine provider failures rather than weakening the loader expectations.

After successful focused verification, remove only this disposable project's containers and volumes:

```bash
docker compose -p "$core_foundation_test_project" -f docker-compose.testing.yaml down --volumes --remove-orphans
```

On failure, keep that project's volumes for diagnosis and retain its name for eventual cleanup. Never use development `down --volumes` or reset development databases.

Before submitting the implementation, run the established full regression harness:

```bash
npm ci
npm run build
bash tests/Support/check-infrastructure.sh
```

The first two commands prepare frontend assets used by existing infrastructure checks. The root harness owns another isolated project, runs lifecycle checks and the complete suite, and removes its own volumes on success. On failure it reports retained volumes and the exact cleanup command. Its location and safety checks stay unchanged.

**Checkpoint:** class structure, application boot, loader behavior, and existing regression checks pass. This verifies the implementation increment; it does not replace Step 04's dedicated mandatory-Core tests.

## 6. Submit the implementation for review

Provide the complete diff for the two provider files, the inheritance-check result, autoload output, route/command checks, Pint results, focused/platform tests, and full regression output. Include the new file in the diff; omit secrets and `.env` contents.

If autoloading fails, check the file/class names and the complete replacement contents, then rerun section 4. If Laravel reports that an abstract provider cannot be instantiated, remove any accidental registration of the base and retain the concrete Core entry. If tests fail, stay on this step and provide the failure output.

Acceptance requires the shared base to live in Core, Core's stable `core` identity and single unconditional registration, preserved internal responsibility boundaries, and working startup without optional-module state. No additional resource registration or application behavior is intended.

Do not update progress tracking or generate Step 04 until this diff and verification are reviewed. The developer applies this lesson; the lesson itself is not completed implementation.

## Source notes for this implementation

This adapts Aureus's shared-provider arrangement, inspected at revision `070cacc4ec39939ac3ddbf3f62cbad8bbd0000a9`:

- [Shared PackageServiceProvider](https://github.com/aureuserp/aureuserp/blob/070cacc4ec39939ac3ddbf3f62cbad8bbd0000a9/plugins/webkul/plugin-manager/src/PackageServiceProvider.php) extends Spatie but replaces its registration/boot lifecycle and adds installed-state gates. CrownFalcon borrows the shared parent organization and retains Spatie's implementation.
- [Security provider](https://github.com/aureuserp/aureuserp/blob/070cacc4ec39939ac3ddbf3f62cbad8bbd0000a9/plugins/webkul/security/src/SecurityServiceProvider.php) and [Support provider](https://github.com/aureuserp/aureuserp/blob/070cacc4ec39939ac3ddbf3f62cbad8bbd0000a9/plugins/webkul/support/src/SupportServiceProvider.php) are separate mandatory foundations upstream. CrownFalcon keeps their applicable responsibilities inside one Core instead.
- [Security Filament plugin](https://github.com/aureuserp/aureuserp/blob/070cacc4ec39939ac3ddbf3f62cbad8bbd0000a9/plugins/webkul/security/src/SecurityPlugin.php) is separate from its application provider. CrownFalcon preserves that boundary and postpones panel integration to the planned access-management steps.
- [Aureus provider documentation](https://github.com/aureuserp/dev-docs/blob/1ca7ff075efc85eeef6517f3a4b347d2949fb9a1/src/master/plugins/service-provider.md) describes its customized API; it is not the standard Spatie contract used here.

The installed Package Tools 1.93.3 source was checked for `configurePackage()`, registration/boot inheritance, and concrete-provider resource paths. The installed Laravel class generator was checked for its command and output location. Previously inspected documentation/source results were sufficient for this small increment; no new package API or dependency is introduced.
