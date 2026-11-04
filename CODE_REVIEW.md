# Code Review — Core Tenant Migration Paths (Steps 17–18)

## 1. Feature Overview

**Purpose:** Move tenant migration ownership into mandatory Core and give provisioning, tenant commands and pending checks one shared eligibility policy.

**Expected behavior:** Core is always eligible; additional directories can be supplied for a particular tenant without rewriting consumers. Directory aliases must not execute twice, duplicate migration identities must fail clearly, and central directories must stay out of tenant discovery. Existing migration names/history/data survive path changes. Operations restore the caller's context.

**Main components:** Configuration, `TenantMigrationPaths`, Core's provider, three command adapters and their shared runner, the existing provisioning command, and permanent test fixtures.

**Entry points:** `tenants:create-local {subdomain}`, `tenants:migrate`, `tenants:rollback`, `tenants:migrate-fresh`, and Pest tests. This feature adds no HTTP entry point, activation store, scheduler or queued migration orchestration.

**Review boundary:** The completed Steps 17–18 from this chat, not the unstarted Step 19. Comparison base is checked-out `HEAD` **cc81988010da80dd7fb67ef7fa25073505476886**, whose tracked diff matches the cumulative feature changes supplied by the developer. Untracked implementation/test files are included explicitly; ordinary `git diff` alone omits them. There are 10 tracked changed/deleted files and eight added untracked source/test files before this report. Documentation also contains progress/formatting changes; it is evidence context rather than executable behavior. No source rename is detected: the deleted root placeholder's Core counterpart is already tracked and unchanged.

**Evidence:** Repository inspection only for this review. The developer reported all Step 17 tests and all Step 18 checks passed; no command logs were attached. The 24-case test count below is derived from code, not a newly observed run. No implementation was changed or tests executed for this report.

## 2. Ordered File Map

The following order is also used in Section 3. Paths refer to the current checkout.

| Order | File | Status | Responsibility | Why Read Now |
| --- | --- | --- | --- | --- |
| 1 | [config/tenancy.php:1](/Users/eslamkamel/Documents/my_projects/livewire/CrownFalcon/config/tenancy.php:1) | Modified | Core-only configuration baseline | Know the initial eligible directory. |
| 2 | [plugins/islamdev/core/src/Tenancy/Services/TenantMigrationPaths.php:1](/Users/eslamkamel/Documents/my_projects/livewire/CrownFalcon/plugins/islamdev/core/src/Tenancy/Services/TenantMigrationPaths.php:1) | Added, untracked | Normalize and validate the eligible set | Understand the central contract before its consumers. |
| 3 | [plugins/islamdev/core/src/CoreServiceProvider.php:1](/Users/eslamkamel/Documents/my_projects/livewire/CrownFalcon/plugins/islamdev/core/src/CoreServiceProvider.php:1) | Modified | Expose package paths; bind command adapters | See how the application selects this implementation. |
| 4 | [plugins/islamdev/core/src/Tenancy/Commands/Concerns/RunsTenantMigrations.php:1](/Users/eslamkamel/Documents/my_projects/livewire/CrownFalcon/plugins/islamdev/core/src/Tenancy/Commands/Concerns/RunsTenantMigrations.php:1) | Added, untracked | Tenant iteration, execution boundaries and restoration | Shared behavior for all three commands. |
| 5 | [plugins/islamdev/core/src/Tenancy/Commands/MigrateTenants.php:1](/Users/eslamkamel/Documents/my_projects/livewire/CrownFalcon/plugins/islamdev/core/src/Tenancy/Commands/MigrateTenants.php:1) | Added, untracked | Run pending eligible migrations | Smallest concrete consumer. |
| 6 | [plugins/islamdev/core/src/Tenancy/Commands/RollbackTenantMigrations.php:1](/Users/eslamkamel/Documents/my_projects/livewire/CrownFalcon/plugins/islamdev/core/src/Tenancy/Commands/RollbackTenantMigrations.php:1) | Added, untracked | Roll back eligible migrations | Understand the reverse operation. |
| 7 | [plugins/islamdev/core/src/Tenancy/Commands/MigrateTenantsFresh.php:1](/Users/eslamkamel/Documents/my_projects/livewire/CrownFalcon/plugins/islamdev/core/src/Tenancy/Commands/MigrateTenantsFresh.php:1) | Added, untracked | Validate, wipe, then migrate | Understand destructive behavior explicitly. |
| 8 | [app/Console/Commands/CreateLocalTenant.php:1](/Users/eslamkamel/Documents/my_projects/livewire/CrownFalcon/app/Console/Commands/CreateLocalTenant.php:1) | Modified | Provision and verify an unsaved or existing tenant | Connect commands to the provisioning lifecycle. |
| 9 | [plugins/islamdev/core/tests/Helpers/TenantMigrationTestPaths.php:1](/Users/eslamkamel/Documents/my_projects/livewire/CrownFalcon/plugins/islamdev/core/tests/Helpers/TenantMigrationTestPaths.php:1) | Added, untracked | In-memory per-tenant test eligibility | Understand how tests extend the real resolver. |
| 10 | [plugins/islamdev/core/tests/Helpers/TenantMigrationScopeProbe.php:1](/Users/eslamkamel/Documents/my_projects/livewire/CrownFalcon/plugins/islamdev/core/tests/Helpers/TenantMigrationScopeProbe.php:1) | Added, untracked | Own disposable resources and observations | Understand test safety before assertions. |
| 11 | [plugins/islamdev/core/tests/Feature/Tenancy/TenantMigrationScopeTest.php:1](/Users/eslamkamel/Documents/my_projects/livewire/CrownFalcon/plugins/islamdev/core/tests/Feature/Tenancy/TenantMigrationScopeTest.php:1) | Added, untracked | Permanent behavioral coverage | Read the evidence against the contract. |
| 12 | [tests/Support/ProvisioningProbe.php:1](/Users/eslamkamel/Documents/my_projects/livewire/CrownFalcon/tests/Support/ProvisioningProbe.php:1) | Modified | Move live provisioning migration fixtures | Check compatibility with existing coverage. |
| 13 | [plugins/islamdev/core/tests/Helpers/CentralMigrationProbe.php:1](/Users/eslamkamel/Documents/my_projects/livewire/CrownFalcon/plugins/islamdev/core/tests/Helpers/CentralMigrationProbe.php:1) | Modified | Locate the live central-test tenant sentinel | Connect prior central tests to the new path. |
| 14 | [plugins/islamdev/core/tests/Helpers/central-migration-boot.php:1](/Users/eslamkamel/Documents/my_projects/livewire/CrownFalcon/plugins/islamdev/core/tests/Helpers/central-migration-boot.php:1) | Modified | Execute existing central migration scenarios | Understand the corresponding child lookup. |
| 15 | `database/migrations/tenant/.gitkeep` | Deleted | Remove the old empty tenant placeholder | Account for the directory ownership change. |
| 16 | [docs/CURRENT_FEATURE.md:1](/Users/eslamkamel/Documents/my_projects/livewire/CrownFalcon/docs/CURRENT_FEATURE.md:1) | Modified | Current feature and next step | Read the summarized project state. |
| 17 | [docs/features/step-2-core-foundation-and-access-management/README.md:1](/Users/eslamkamel/Documents/my_projects/livewire/CrownFalcon/docs/features/step-2-core-foundation-and-access-management/README.md:1) | Modified | Feature progress and navigation | Find completion/evidence links. |
| 18 | [docs/features/step-2-core-foundation-and-access-management/implementation.md:1](/Users/eslamkamel/Documents/my_projects/livewire/CrownFalcon/docs/features/step-2-core-foundation-and-access-management/implementation.md:1) | Modified | Requirements and completion records | Separate approved intent from reported results. |
| 19 | [tests/Support/TenantFixtures.php:1](/Users/eslamkamel/Documents/my_projects/livewire/CrownFalcon/tests/Support/TenantFixtures.php:1) | Unchanged support | Create/drop restricted tenant resources | Underlying resource owner used by the probe. |
| 20 | [tests/bootstrap.php:1](/Users/eslamkamel/Documents/my_projects/livewire/CrownFalcon/tests/bootstrap.php:1) | Unchanged support | Reject unsafe testing environments | Establish where tests may execute. |
| 21 | [tests/TestCase.php:1](/Users/eslamkamel/Documents/my_projects/livewire/CrownFalcon/tests/TestCase.php:1) | Unchanged support | Bootstrap app; run central migrations; clean fixtures | Understand shared test prerequisites. |
| 22 | [plugins/islamdev/core/src/Tenancy/Listeners/EnsureCentralMigrationConnection.php:1](/Users/eslamkamel/Documents/my_projects/livewire/CrownFalcon/plugins/islamdev/core/src/Tenancy/Listeners/EnsureCentralMigrationConnection.php:1) | Unchanged support | Guard Core central migration connections | Understand the existing scope guard and its limit. |
| 23 | [vendor/laravel/framework/src/Illuminate/Database/Migrations/Migrator.php:1](/Users/eslamkamel/Documents/my_projects/livewire/CrownFalcon/vendor/laravel/framework/src/Illuminate/Database/Migrations/Migrator.php:1) | Unchanged installed dependency | Discover, order, execute and record migrations | Confirm framework behavior delegated to by the adapters. |

**Important dependencies:** Configuration supplies the baseline; the provider's path helper supplies its literal directory. The resolver validates that baseline and any test contribution. Command adapters and provisioning independently call that same resolver. The shared runner owns tenant context; Laravel owns migration execution and history. Test eligibility changes the candidate set while preserving the production validation method. The package test case, `tests/Pest.php` and `phpunit.xml` are unchanged discovery support; Steps 17–18 do not change them.

## 3. Contract-First Review

JSON throughout this section is a conceptual rendering of PHP objects, arguments and return values. It is not an HTTP/API payload format. Exceptions are shown separately from return values. For `void` methods, `null` depicts the absence of a returned value. Paths use the isolated container's `/var/www/html` layout.

### 1. Configuration

[config/tenancy.php:197](/Users/eslamkamel/Documents/my_projects/livewire/CrownFalcon/config/tenancy.php:197)

**Responsibility:** Declare the Core tenant baseline and default command parameters. **Expected contract (documented):** Core only in production; no tenant paths registered with the central migrator. Optional module eligibility belongs to milestone 3.

**Input:** `{}` — this is a loaded configuration file, not a callable with arguments. **External conditions:** application paths and environment-derived tenancy configuration. **Output excerpt:**

```json
{"migration_parameters":{"--force":true,"--path":["/var/www/html/plugins/islamdev/core/database/migrations/tenant"],"--realpath":true}}
```

**Side effects:** Loading configuration defines values; it does not migrate databases. **Gap/assumption:** Configuration is trusted deployment input. It is not a list automatically discovered from deployed plugins.

### 2. Eligible path resolver

[plugins/islamdev/core/src/Tenancy/Services/TenantMigrationPaths.php:15](/Users/eslamkamel/Documents/my_projects/livewire/CrownFalcon/plugins/islamdev/core/src/Tenancy/Services/TenantMigrationPaths.php:15)

**Responsibility:** Return a fresh validated eligible directory list. **Expected contract (documented):** absolute deterministic paths, alias deduplication, mandatory Core, duplicate-name rejection, no optional-state query, and support for unsaved tenants.

**`__construct(Filesystem $files)` and `eligiblePaths(Tenant $tenant)`:** Store the filesystem dependency and obtain the candidate list. Conceptual inputs: `{"files":"Illuminate\\Filesystem\\Filesystem"}` and `{"tenant":{"id":"tenant-a","exists":false}}`. External condition: `tenancy.migration_parameters.--path`. Constructor returns `null`; `eligiblePaths()` returns the configured list or throws `LogicException` for a non-list value. Neither changes the database or filesystem.

**`resolve(Tenant $tenant)`:** Make candidates safe and consistent for downstream discovery.

```json
{"tenant":{"id":"tenant-a","exists":false}}
```

External conditions: filesystem directories/readability, configured baseline and the extension implementation. Default success:

```json
["/var/www/html/plugins/islamdev/core/database/migrations/tenant"]
```

Test extension success:

```json
["/var/www/html/plugins/islamdev/core/database/migrations/tenant","/work/core-migrations18-example/eligible"]
```

The second outcome requires the extension to supply the second directory. Invalid/relative/missing paths, an empty set, missing Core, central/root paths or repeated migration basenames across distinct directories throw **`LogicException`**; there is no partial list return. Side effects: filesystem reads only. No activation state, directory scan of all deployed plugins, DB query or retained resolved-path cache.

**Contract limit:** The method validates directories and names, not migration PHP bodies or their explicit database connections. Extra directory order is preserved; Laravel later orders files by migration identity, so directory order is not dependency orchestration.

### 3. Core provider

[plugins/islamdev/core/src/CoreServiceProvider.php:33](/Users/eslamkamel/Documents/my_projects/livewire/CrownFalcon/plugins/islamdev/core/src/CoreServiceProvider.php:33)

**Responsibility:** Publish Core's canonical source location and select the adapters. **Expected contract:** central and tenant registration stay separate; existing command names are reused.

- `tenantMigrationPath()` input `{}`; external condition: package location. Output `"/var/www/html/plugins/islamdev/core/database/migrations/tenant"`; no side effects or database access.
- `packageRegistered()` input `{}`; external condition: service container and Stancl registrations. Output `null`; side effects: singleton bindings from Stancl `Migrate`, `Rollback`, `MigrateFresh` keys to the three Core adapters, plus the existing locale binding.
- Existing `bootingPackage()` still registers **only** `centralMigrationPath()` with `loadMigrationsFrom()` and retains central/localization listeners. This surrounding behavior is significant, although its migration behavior was not added by Step 17.

No additional command-name registration or provider activation lookup is introduced. Binding precedence depends on the existing application/provider boot sequence; it was inspected rather than executed in this review.

### 4. Shared tenant command runner

[plugins/islamdev/core/src/Tenancy/Commands/Concerns/RunsTenantMigrations.php:17](/Users/eslamkamel/Documents/my_projects/livewire/CrownFalcon/plugins/islamdev/core/src/Tenancy/Commands/Concerns/RunsTenantMigrations.php:17)

**Responsibility:** Execute a supplied migration operation for selected tenants and restore caller state. **Expected contract:** current-operation eligibility; tenant connection; no leaked input/context; observable failure.

**Purpose and explicit inputs:** `runTenantMigrations(callable $operation, string $startingEvent, string $completedEvent)`:

```json
{"operation":"callable(paths): int","startingEvent":"Stancl\\Tenancy\\Events\\MigratingDatabase","completedEvent":"Stancl\\Tenancy\\Events\\DatabaseMigrated"}
```

**External conditions:** Command options such as `{"tenants":["tenant-a"]}`, configured defaults, tenant registry records, caller's initialized tenant/default connection, listeners and operation result. Selection is not an explicit PHP parameter to this method.

**Possible return values:** `0` after every selected operation succeeds; the actual nonzero operation status such as `1` on a returned failure. No selected records in the implicit all-tenant cursor also yields `0` with no operations. Invalid overrides or unknown explicit tenants throw `LogicException`. Initialization/resolver/migration/listener failures may propagate other exceptions; they are not converted into a structured error object.

**Side effects:** Tenant initialization/end events, database connection changes, console output, lifecycle start/completion events and delegated migration writes. Completion events follow zero status. Caller context is restored in `finally`; original command options are restored before exit. Already completed tenants are not rolled back if a later tenant fails.

**Assumptions/gaps:** Empty/omitted `--tenants` selects all tenants. Context cleanup can itself throw, so `finally` expresses an attempted restoration rather than an unconditional guarantee under infrastructure failure. A completion event follows the framework's returned status, whose meaning also depends on options such as `--pretend` and `--graceful`.

### 5. Pending migration command

[plugins/islamdev/core/src/Tenancy/Commands/MigrateTenants.php:15](/Users/eslamkamel/Documents/my_projects/livewire/CrownFalcon/plugins/islamdev/core/src/Tenancy/Commands/MigrateTenants.php:15)

**Responsibility/expected contract:** `MigrateTenants::handle()` executes the full eligible set via Laravel against `tenant`.

**Explicit input:** `{}`. **External command input example:** `{"--tenants":["tenant-a"],"--force":true}`. Other external conditions come from the shared runner, migration history and pending files. Return: `0` on framework success, `1` if execution is declined, or an exception on ordinary migration failure. Side effects: pending migration bodies and tenant migration-history rows, plus runner events/context changes. Already-applied names normally yield a no-op. It exposes inherited Laravel options; success is not necessarily a schema change.

### 6. Rollback command

[plugins/islamdev/core/src/Tenancy/Commands/RollbackTenantMigrations.php:15](/Users/eslamkamel/Documents/my_projects/livewire/CrownFalcon/plugins/islamdev/core/src/Tenancy/Commands/RollbackTenantMigrations.php:15)

**Responsibility/expected contract:** `RollbackTenantMigrations::handle()` rolls back eligible files on the selected tenant through Laravel.

Explicit input `{}`; external options example `{"--tenants":["tenant-a"],"--step":1,"--force":true}`. History batches and file availability affect the result. Return: `0`, a framework failure code, or a thrown exception. Side effects: applicable `down()` methods, history deletions and rollback lifecycle events. No new rollback algorithm is implemented. **Assumption:** Files needed to reverse historical migrations remain available/eligible. Laravel's missing-file warnings are not proof that every requested schema change occurred.

### 7. Fresh command

[plugins/islamdev/core/src/Tenancy/Commands/MigrateTenantsFresh.php:18](/Users/eslamkamel/Documents/my_projects/livewire/CrownFalcon/plugins/islamdev/core/src/Tenancy/Commands/MigrateTenantsFresh.php:18)

**Responsibility/expected contract:** Validate the eligible set before wiping, then rebuild the selected tenant from it.

Explicit `handle()` input `{}`; external options example `{"--tenants":["tenant-a"],"--drop-views":false,"--step":false}`. Success returns `0`; a nonzero wipe/migrate status is returned; exceptions propagate. Side effects: **all tables** on the selected tenant are wiped, optional views are wiped, then eligible migrations and history are rebuilt. This can destroy tables belonging to code not currently in the eligible set. No backup/recovery transaction spans the wipe and rebuild.

A rejected path set leaves the database unwiped. A failure after a successful wipe can leave an empty or partially rebuilt tenant. Restoring the caller's connection does not restore deleted tenant data. This matches a destructive maintenance command, not an upgrade strategy.

### 8. Existing provisioning command

[app/Console/Commands/CreateLocalTenant.php:295](/Users/eslamkamel/Documents/my_projects/livewire/CrownFalcon/app/Console/Commands/CreateLocalTenant.php:295)

**Responsibility:** Keep the existing local/testing provisioning lifecycle while sharing migration eligibility. **Expected contract:** pre-registry operation works; execution and pending checks use the same policy; existing tenants are not silently rebuilt.

| Significant method | Conceptual explicit input | External conditions | Actual output / exception | Side effects |
| --- | --- | --- | --- | --- |
| `handle()` (unchanged flow, modified callees) | `{}` | `subdomain=acme`, environment, registry, lock, PostgreSQL credentials | `0` on creation/healthy repeat; `1` on validation/caught operation failure | Existing role/database/vector provisioning, registry transaction and cleanup; console phase message |
| `runTenantMigrations(Tenant $tenant)` | `{"tenant":{"id":"uuid-a","exists":false,"tenancy_db_name":"cf_t_<suffix>"}}` | Credentials/bootstrap and eligible files | `null`; nonzero nested result becomes `RuntimeException`; other exceptions propagate to caller | Initializes tenant, runs real `migrate`, restores central context |
| `checkHealth(Tenant $tenant, PDO $admin)` (changed call) | `{"tenant":{"id":"uuid-a"},"admin":"PDO administrator connection"}` | Existing role/database grants, vector connection and pending state | `null`, or a validation/DB/pending exception | Checks existing resources and switches/restores tenant context; no rebuild |
| `checkPendingMigrations(Tenant $tenant)` | `{"tenant":{"id":"uuid-a"}}` | Tenant history and complete eligible set | `null` if none pending; `RuntimeException("Tenant has pending migrations.")` otherwise; resolver/DB errors can propagate | Database/filesystem reads only |

The outer provisioning command catches operation exceptions and returns a generic phase failure. The pending exception message is not the public command's output contract. Existing credentials, environment/subdomain validation and cleanup helpers are otherwise unchanged except formatting. **Scope limit:** `handle()` explicitly restores central, whereas the maintenance runner restores its caller; local provisioning already rejects noncentral entry.

### 9. Test eligibility implementation

[plugins/islamdev/core/tests/Helpers/TenantMigrationTestPaths.php:14](/Users/eslamkamel/Documents/my_projects/livewire/CrownFalcon/plugins/islamdev/core/tests/Helpers/TenantMigrationTestPaths.php:14)

**Responsibility/expected contract:** Add per-tenant test directories without bypassing production validation.

Input `{"tenant":{"id":"tenant-a"}}`; external object state `{"additionalByTenant":{"tenant-a":["/work/test/eligible"]}}` and baseline configuration. Output is the baseline followed by the selected tenant's supplied directories. Missing map entry returns baseline only. No DB/filesystem mutation; final production `resolve()` still validates the output. The map is an in-memory fixture, not optional-plugin activation data.

### 10. Resource-owning test probe

[plugins/islamdev/core/tests/Helpers/TenantMigrationScopeProbe.php:1](/Users/eslamkamel/Documents/my_projects/livewire/CrownFalcon/plugins/islamdev/core/tests/Helpers/TenantMigrationScopeProbe.php:1)

**Responsibility/expected contract:** Arrange real test resources safely and release only resources it owns, including after failures. All values below are conceptual PHP arguments; generated tokens are variable.

| Method/group and purpose | Input JSON | External conditions | Return JSON / exception | Side effects |
| --- | --- | --- | --- | --- |
| `__construct()` establishes isolated owner | `{}` | Guarded testing bootstrap, central default, credentials | `null`; `RuntimeException` on unsafe context/resource failure | Creates unique workspace/subdirectories; installs test resolver |
| `path()`, `table()`, `identity()`, `validateName()` name resources | `{"area":"eligible"}` or `{"name":"core"}` | Probe token/package path | Directory/table/identity string; validator returns `null`; invalid names/area throw | None |
| `migration()` writes anonymous test migration | `{"area":"core","name":"core","fails":false}` | Owned writable directory; no existing same file | File path; `RuntimeException` on collision/write failure | Exclusively creates recorded fixture file; its future `up()` creates/inserts marker and may throw, `down()` drops the marker table |
| `moveIntoCore()` tests unchanged historical move | `{"path":"/work/test/legacy/<identity>.php"}` | Recorded legacy file; destination absent | Core file path or exception | Renames file, records destination; asserts byte identity |
| `remove()` removes recorded fixture | `{"path":"/work/test/eligible/<identity>.php"}` | File is recorded and exists | `null` or exception | Unlinks that fixture |
| `create()` provisions unsaved candidate | `{"extra":true}` | Existing provisioning command and optional fixture directory | Simplified `{"id":"uuid-a","exists":true}`; failed setup assertion/exception | Reserves ownership before provisioning, installs tenant map entry, creates actual tenant resources |
| `label()` returns owned tenant label | `{"tenant":{"id":"uuid-a"}}` | Probe's label map | Label string | None |
| `command()` calls actual maintenance command | `{"command":"tenants:migrate","tenant":{"id":"uuid-a"},"options":{}}` | App bindings, selected tenant/files | `0`, nonzero status, or propagated exception | Real selected-tenant command effects |
| `within()` observes/arranges a tenant | `{"tenant":{"id":"uuid-a"},"callback":"Closure"}` | Caller context, tenant bootstrap | Callback's actual value; exception propagates | Temporarily changes and restores tenancy/connection |
| `snapshot()` / `snapshotConnection()` capture data | `{"tenant":{"id":"uuid-a"}}` or `{"connection":"central"}` | Real schema/data | `{"tables":["migrations"],"rows":{"migrations":[]}}` | Reads; tenant variant temporarily changes context |
| `hasTable()` / `history()` observe schema/history | `{"tenant":{"id":"uuid-a"},"name":"core"}` or tenant alone | Live tenant database | `true`/`false`, or list of actual history row objects with IDs/names/batches | Reads and temporary context change |
| `centralConnection()` allocates standalone central fixture DB | `{}` | Guarded test administrator and absent generated DB | `"core18_central"` or exception | Creates owned database, installs test connection configuration |
| `cleanup()` releases owned resources | `{}` | Recorded files, fixture-owned tenants, optional standalone DB | `null`; throws recorded cleanup error | Restores resolver/configuration; drops owned DBs/roles/registry rows; removes recorded fixtures/workspace |

**Gap/limit:** Force-killed PHP cannot run `finally`; recovery requires disposing of that isolated testing project. Snapshot comparisons include tables and data/history rows, not a comprehensive schema/sequence/privilege snapshot. Helper assertions are setup safeguards, not substitutes for test assertions about outcomes.

### 11. Permanent Feature tests

[plugins/islamdev/core/tests/Feature/Tenancy/TenantMigrationScopeTest.php:1](/Users/eslamkamel/Documents/my_projects/livewire/CrownFalcon/plugins/islamdev/core/tests/Feature/Tenancy/TenantMigrationScopeTest.php:1)

**Responsibility:** Exercise requirements against actual PostgreSQL and commands. Test closures take no arguments or their declared dataset argument: `{"command":"tenants:rollback"}`, `{"kind":"missing"}`, `{"tenantCaller":true}`, or `{"override":{"--database":"central"}}`. External conditions are arranged by each owned probe. Test closures return `null`; failed expectations raise assertion failures, not application error responses. Side effects are disposable files/databases/context changes cleaned in `finally`.

The 13 declarations expand to **24 cases**: unsaved Core baseline; central/tenant/ineligible separation; actual historical move; second-directory pending detection/repair; alias normalization; duplicate rejection for three commands; four invalid directory cases; four invalid baselines; reused application A/B and B/A; two caller-context failure/recovery cases; three override cases; rollback; selected-tenant fresh. An event listener records actual `DatabaseMigrated` tenant IDs; it does not fake tenancy events.

**Coverage limits:** The central sentinel uses an explicit temporary directory and separate connection; it does not itself prove ordinary Core central discovery. Existing central compatibility tests supply that complementary coverage. No optional-plugin lifecycle, multiple database servers or production readiness is established.

### 12. Existing provisioning probe

[tests/Support/ProvisioningProbe.php:89](/Users/eslamkamel/Documents/my_projects/livewire/CrownFalcon/tests/Support/ProvisioningProbe.php:89)

**Responsibility/expected contract:** Existing provisioning tests must place live temporary migrations in Core's new tenant location. `migration()` takes `{}`; external conditions are the isolated bootstrap, resolver and writable Core directory. Output is a generated migration file path; write failures throw `RuntimeException`. Side effects: writes the existing success/failure fixture. Other methods are unchanged apart from formatting. Using resolver result `[0]` assumes mandatory Core remains first, which production `resolve()` enforces.

### 13. Existing central migration probe

[plugins/islamdev/core/tests/Helpers/CentralMigrationProbe.php:41](/Users/eslamkamel/Documents/my_projects/livewire/CrownFalcon/plugins/islamdev/core/tests/Helpers/CentralMigrationProbe.php:41)

**Responsibility/expected contract:** Keep prior central compatibility tests meaningful after the tenant directory move. Constructor input `{}`; external conditions include safe isolated config and writable sentinel path. Output `null` or setup exception; side effects remain its existing owned databases/files/cache workspace. The changed lookup uses `resolve(new Tenant)[0]` for the tenant sentinel. `run(mode)` and `cleanup()` were not behaviorally changed by this feature and retain subprocess/ownership responsibilities.

### 14. Existing central migration child script

[plugins/islamdev/core/tests/Helpers/central-migration-boot.php:169](/Users/eslamkamel/Documents/my_projects/livewire/CrownFalcon/plugins/islamdev/core/tests/Helpers/central-migration-boot.php:169)

**Responsibility:** Resolve the same live sentinel path in the subprocess. Conceptual CLI input `{"argv":["central-migration-boot.php","guard-path","<24-hex-token>"]}`. External conditions: parent-owned databases/workspace and safe bootstrap. Script success prints `{"mode":"guard-path","passed":true}`; setup/assertion errors throw and cause process failure. Side effects remain existing scoped schema/history test operations. Only imports and sentinel location changed; the script is not a new migration entry point for production.

### 15. Deleted root placeholder

`database/migrations/tenant/.gitkeep` has no callable/input/output/side effects. Its deletion removes the obsolete empty placeholder. Core's already-tracked `.gitkeep` retains the production tenant directory. No production migration body was moved, so the historical-move test is a representative compatibility fixture rather than evidence of a real tenant schema migration having occurred.

### 16. Current-feature pointer

[docs/CURRENT_FEATURE.md:1](/Users/eslamkamel/Documents/my_projects/livewire/CrownFalcon/docs/CURRENT_FEATURE.md:1)

**Responsibility/expected contract:** Record current progress briefly. No functions; conceptual input is reviewed implementation plus reported checks, output is Markdown. It points to unstarted Step 19 and records completed Steps 01–18/nine pairs. Side effects: documentation only. It is not test execution evidence.

### 17. Feature README

[docs/features/step-2-core-foundation-and-access-management/README.md:1](/Users/eslamkamel/Documents/my_projects/livewire/CrownFalcon/docs/features/step-2-core-foundation-and-access-management/README.md:1)

**Responsibility:** Summarize accepted decisions and navigate to the detailed records. No callable contract; output is feature Markdown. It distinguishes mandatory Core migration foundations from future optional lifecycle work. Documentation-only side effects.

### 18. Detailed plan and completion records

[docs/features/step-2-core-foundation-and-access-management/implementation.md:702](/Users/eslamkamel/Documents/my_projects/livewire/CrownFalcon/docs/features/step-2-core-foundation-and-access-management/implementation.md:702)

**Responsibility/expected contract:** Define acceptance requirements, preserve historical decisions, record review/evidence limits and identify the next step. No runtime inputs/returns. Steps 17–18 are marked complete, with developer-reported checks; Step 19 remains unstarted. The progress table now agrees with the detailed status. These records do not extend production authorization or make future module lifecycle work implemented.

### 19. Unchanged tenant fixture support

[tests/Support/TenantFixtures.php:15](/Users/eslamkamel/Documents/my_projects/livewire/CrownFalcon/tests/Support/TenantFixtures.php:15)

`create(?string $label = null)` receives `{"label":"probe-example"}`, requires an unused domain and working local/testing provisioning, and returns an actual Tenant. It invokes provisioning and records ownership. `remember(Tenant)` receives a tenant and returns `null`, retaining its DB/role identifiers for cleanup. `cleanup()` receives `{}`, returns `null` or throws, and removes only validated owned databases, roles and central rows. These existing effects explain the new probe's safety and why it does not use a plain model factory to simulate provisioning.

### 20. Unchanged test safety bootstrap

[tests/bootstrap.php:1](/Users/eslamkamel/Documents/my_projects/livewire/CrownFalcon/tests/bootstrap.php:1)

This script has conceptual input `{}` and external process environment/filesystem markers. It returns no value (`null`) or throws `RuntimeException` when testing conditions do not match. It loads the autoloader only after validating the isolated environment. No application data is created by it. The new probe explicitly requires it before resource creation.

### 21. Unchanged application test case

[tests/TestCase.php:14](/Users/eslamkamel/Documents/my_projects/livewire/CrownFalcon/tests/TestCase.php:14)

`setUp()`/`tearDown()` input `{}`; external conditions are the isolated application, databases and fixture state. Outputs `null` or assertion/cleanup failure. Effects include central migration setup, environment assertions and fixture cleanup. The unchanged Core test case extends it; Pest and PHPUnit discover the new Feature file through established paths. This is why tests are real infrastructure tests and must remain serial.

### 22. Unchanged central migration guard

[plugins/islamdev/core/src/Tenancy/Listeners/EnsureCentralMigrationConnection.php:19](/Users/eslamkamel/Documents/my_projects/livewire/CrownFalcon/plugins/islamdev/core/src/Tenancy/Listeners/EnsureCentralMigrationConnection.php:19)

`handle(MigrationStarted $event)` conceptual input `{"event":{"migration":"Core central migration object","method":"up"}}`; external conditions are source file location and migrator/schema connection. It returns `null` for allowed or out-of-scope migration files; wrong central connections throw `LogicException`. Side effects: validation only. It guards **Core central files**, not every tenant migration body. This distinction matters when describing scope isolation.

### 23. Unchanged Laravel migrator

[vendor/laravel/framework/src/Illuminate/Database/Migrations/Migrator.php:578](/Users/eslamkamel/Documents/my_projects/livewire/CrownFalcon/vendor/laravel/framework/src/Illuminate/Database/Migrations/Migrator.php:578)

`getMigrationFiles($paths)` receives `{"paths":["/work/test/eligible"]}` and returns a PHP associative map conceptually like `{"2099_01_01_180000_example":"/work/test/eligible/2099_01_01_180000_example.php"}`. Filesystem contents affect its result; it reads files but does not execute migrations. `runMigration($migration, $method, $name)` receives conceptual `{"migration":"Migration object","method":"up","name":"2099_..."}`; it uses the migration's connection setting, dispatches execution events and uses a per-migration schema transaction when supported/enabled. Returns no public service payload; migration exceptions propagate. The new resolver rejects duplicate identities before this framework discovery can collapse duplicate keys.

## 4. Execution-Path Tracing

### Workflow A — Successful tenant migration and a later no-op

Trigger: operator calls `tenants:migrate --tenants=tenant-a`.

1. **Core provider / `packageRegistered()`** supplies the adapter through Stancl's existing command key. Container resolution leads to **`MigrateTenants::handle()`**; no new tenant-dependent provider registration occurs.
2. **`RunsTenantMigrations::runTenantMigrations()`** receives the migration callback and lifecycle event classes. It captures caller tenancy/default connection and input options, rejects path/schema/non-tenant connection overrides, and applies supported configured defaults. Why: callers must not replace the eligible set with a partial or central path.
3. **The same runner** finds tenant A and initializes it. Existing tenancy bootstrappers supply A's restricted connection and tenant context. The runner now calls **`TenantMigrationPaths::resolve(A)`**, after initialization rather than provider boot, so later tenant-specific eligibility can be evaluated in the proper operation.
4. **Resolver / `eligiblePaths()` → `resolve()`** obtains candidates, canonicalizes/deduplicates directories, rejects central/invalid paths and conflicting migration basenames, and returns Core first. It retains no selected path set between tenants.
5. **Runner** prints the tenant ID and emits `MigratingDatabase(A)`, then invokes the callback. **`MigrateTenants::handle()` callback** sets database `tenant`, the complete absolute path list and `realpath=true`, then calls Laravel's ancestor `MigrateCommand::handle()`, bypassing Stancl's old iteration loop.
6. **Laravel migrator** reads migration history, obtains pending names, executes bodies and records successful migrations. PostgreSQL may wrap each body in its own transaction; there is no transaction spanning the whole tenant set. A failed later migration does not undo earlier successful migrations.
7. **Runner** receives status `0`, emits `DatabaseMigrated(A)`, then ends tenancy, purges the temporary connection and restores the original tenant if any and the original default connection. Its outer `finally` restores input options.
8. On a later identical call, the same directories and historical names are resolved, but the history filters already-applied migrations out. The command can return `0` without executing any migration body.

```mermaid
sequenceDiagram
    participant Operator
    participant Adapter as Core command adapter
    participant Runner as Shared tenant runner
    participant Tenancy
    participant Paths as Eligible path resolver
    participant Laravel as Laravel migrator
    participant DB as Selected tenant database
    Operator->>Adapter: tenants:migrate, tenant A
    Adapter->>Runner: callback + lifecycle events
    Runner->>Tenancy: initialize(A)
    Runner->>Paths: resolve(A)
    Paths-->>Runner: validated absolute directories
    Runner->>Adapter: operation(paths)
    Adapter->>Laravel: migrate on tenant connection
    Laravel->>DB: read history, run pending migrations, log success
    Laravel-->>Runner: command status
    Runner->>Tenancy: end A; restore caller context
    Runner-->>Operator: status or propagated exception
```

### Workflow B — Provisioning before registry creation and health reporting

Trigger: `tenants:create-local acme`.

1. **`CreateLocalTenant::handle()`** validates environment, subdomain and central entry; validates admin configuration; acquires the existing central PostgreSQL advisory lock for the label. Why: repeated/concurrent callers must not independently create the same tenant resources.
2. **`existingTenantIsHealthy()`** looks up the domain. Existing record: delegate to **`checkHealth(tenant, admin)`** and return success only when valid. No existing domain: **`prepareTenant()`** creates an unsaved UUID-backed candidate; existing helpers create restricted role/database, grants and pgvector outside the central registry transaction.
3. **`runTenantMigrations(candidate)`** initializes this unsaved tenant, resolves its eligible directories and invokes low-level Laravel `migrate` explicitly on `tenant`. It deliberately does not use the registry-iterating maintenance command, because the candidate does not exist in that registry yet. `finally` restores central.
4. **`checkHealth()`** validates credentials/database ownership and connection/vector behavior, then **`checkPendingMigrations(tenant)`** compares recorded names with all files from the same resolver. Success returns no value; any unrecorded eligible name throws a pending exception. Deployed-but-ineligible directories never enter this comparison.
5. New tenant success: **`registerTenant()`** saves tenant/domain together in a central transaction, then the command returns `0`. The transaction covers registry writes, not PostgreSQL database creation or all tenant migrations.
6. Failure: **outer `catch`** emits the phase-level error, restores central and attempts cleanup of unregistered resources. **Outer `finally`** closes administrative connections and releases the advisory lock. Existing tenants are not rebuilt. Cleanup failure can require operator action; no automatic retry loop is introduced.

Important alternative: adding a new eligible migration to an existing tenant causes the health path to return command status `1` without applying it. Maintenance must migrate it explicitly. The next health check can succeed once the new name is recorded.

### Workflow C — Invalid eligibility, rollback and destructive fresh

Trigger: maintenance on a tenant with duplicate identities in distinct eligible directories.

1. **Shared runner** initializes the tenant and calls **`resolve()`** before the operation callback.
2. **Resolver** sees the repeated basename and throws `LogicException`. The migration/rollback/wipe callback is never invoked. The runner's `finally` restores context and command options; the caller observes the exception/failing command rather than a partial eligible list.
3. After the offending contribution is corrected, the same application can execute a healthy operation. Step 18 checks this recovery and no leaked path/input state.

For valid rollback, **`RollbackTenantMigrations::handle()` callback → Laravel `RollbackCommand::handle()`** selects the relevant historical batch/step and calls matching `down()` methods from the full eligible set; it removes successful history entries. Tenant B is not selected and should remain unchanged.

For valid fresh, **`MigrateTenantsFresh::handle()` callback** first invokes `db:wipe --database=tenant --force`, checks its status, then invokes Laravel `migrate` using the already resolved full set. Validation precedes the destructive operation to avoid wiping a tenant merely because its path set is invalid. Wipe success followed by migration failure is still a partial destructive failure: data has already been removed, and context restoration cannot reverse it.

### Workflow D — Migration failure with another tenant as caller

Trigger: tenant B is initialized; a maintenance command selects tenant A and one of A's pending migrations throws.

1. **Runner** captures B/default `tenant`, then initializes A, which switches away from B through the existing tenancy lifecycle.
2. **Laravel `runMigration()`** executes the failing body. For PostgreSQL transactional schema operations with `withinTransaction=true`, the failing migration's transaction rolls back. Earlier completed migrations are not part of that transaction.
3. The exception escapes the callback under normal options. **Runner inner `finally`** ends A, purges the tenant connection and reinitializes saved B; the nested `finally` restores the saved default connection. **Outer `finally`** restores the command's original input options. The caller sees the exception, with B restored if cleanup succeeds.
4. **Step 18 failure tests** inspect actual current database, initialized tenant, schema/data/history snapshots and later recovery. Their chosen failing migration is the only newly pending migration, so exact snapshot preservation is an assertion for that fixture, not a promise of whole-command atomicity.

### Workflow E — Test ownership and actual historical compatibility

Trigger: Pest runs `TenantMigrationScopeTest` in the guarded testing Compose stack.

1. **Existing test case** boots the app and central schema. **New probe constructor** checks the testing environment, creates a unique workspace and replaces only the resolver instance with the test subclass.
2. **Probe `migration()`** writes exclusive token-specific anonymous migration fixtures into owned temporary directories or Core's tenant directory in the copied testing tree. **`create()`** records candidate resource ownership before calling real provisioning; the unsaved ID supplies the fixture's per-tenant eligibility key.
3. Scope cases execute real commands and compare real DB/schema/history observations. For the historical case, a real legacy migration executes first; **`moveIntoCore()`** renames that exact file and checks its bytes. Repeat tenant execution must preserve the original IDs/names/batches and marker data.
4. Every test **`finally → cleanup()`** restores the resolver, delegates owned tenant cleanup, drops the optional standalone central fixture database, restores its connection configuration and removes recorded migration files/workspace. A hard process kill bypasses PHP cleanup; the guide instructs disposal of that unique testing project's volumes before a fresh run.

## 5. Review Summary

### Contract gaps

The central migration directory is excluded from tenant **discovery**, but the implementation does not enforce a universal prohibition on tenant migration bodies selecting another connection. The existing central listener applies only to Core central source files. Treat this as a limit of the current isolation guarantee, and document the trusted-migration convention; do not read the path resolver as a sandbox for arbitrary PHP. Optional tenant-specific module eligibility and dependency ordering remain explicitly future work, not missing Step 17 implementation.

### Important assumptions

- Deployment configuration and package migration code are trusted. Directory ordering alone does not determine plugin dependency order.
- Maintenance commands are privileged operator actions. Empty tenant selection targets every registered tenant; fresh is destructive to every selected tenant, including tables outside the current eligible set.
- Existing migration files remain available for rollback. Missing-file warnings and zero status alone do not demonstrate all intended reversals.
- Normal exception cleanup works while connections/bootstrap infrastructure remain usable. Cleanup itself can fail and can mask an earlier exception; code inspection cannot promise recovery from every infrastructure failure.

### Potential correctness problems and boundary conditions

No reproduced blocking defect is established for the current Core-only default paths and the reviewed normal migration fixtures. Two concrete behaviors deserve attention before interpreting the guarantees more broadly:

1. **Connection scope is not checked for tenant migration bodies.** File: `TenantMigrationPaths::resolve()` and unchanged `EnsureCentralMigrationConnection::handle()`; framework reference: Laravel `Migrator::runMigration()` at line 432. Trigger: a future eligible tenant migration declares `protected $connection = 'central'` and uses the selected default/schema connection. Expected under a strict scope-isolation contract: reject schema/history connection mismatch before execution. Actual: Laravel honors the migration's connection, the tenant migrator history remains tenant-scoped, and the current central-file guard does not apply to a file located in the tenant directory. A migration can therefore execute schema changes centrally while being recorded in tenant history. Current tenant fixtures do not exercise this case. This is a contract-hardening question for trusted package migrations, not an observed existing production schema corruption.
2. **Completion events mean zero command status, not necessarily completed schema work.** Files: `MigrateTenants::handle()` line 15 and shared runner lines 59–65; Laravel `MigrateCommand::handle()` lines 84–103. Trigger: inherited `--graceful` plus a migration exception, or `--pretend`. Expected if a consumer treats `DatabaseMigrated` as proof that all pending migrations ran: actual schema/history completion. Actual: Laravel can return success after catching an error with `--graceful`, or after simulating queries, and the runner emits `DatabaseMigrated`. These options retain framework semantics and no new consumer depending on stronger semantics was found in the reviewed feature. Document the meaning before attaching such consumers; ordinary provisioning does not pass those flags.

### Unverified behavior

The developer reported all checks passed, and completion records explicitly label that evidence as developer-confirmed. This review did not independently execute focused/full tests, formatting/build commands or cleanup; it makes no fresh pass-count claim. Dataset expansion indicates 24 cases, not a measured result. Multi-server routing, optional activation/deactivation, production operational recovery and cross-process eligibility caches are outside these changes. Forced-kill cleanup, migration-body connection overrides, `--graceful`/`--pretend` event semantics, and listener/cleanup failures are not demonstrated by the supplied Step 18 test cases.

**Artifact verification:** All changed source/test/documentation files in the selected scope are accounted for; Section 3 follows the file-map order; inputs/returns and exceptions are distinguished; traces and line references were checked against the current checkout. This report creates no implementation or progress changes.
