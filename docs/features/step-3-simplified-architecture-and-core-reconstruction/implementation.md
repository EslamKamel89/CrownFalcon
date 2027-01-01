# Simplified Architecture and Core Reconstruction — Detailed Implementation Plan

## Status and purpose

**Phase 3 · Approved roadmap · Steps 01–09 complete (Step 04 merged into Step 03).** The first pending step is [Step 10](#step-10--serialize-registration-and-retries), starting with the [local Livewire browser trial](#local-livewire-browser-trial). Use the [rewrite checkout](README.md#before-step-01). Transferred documents provide no evidence of implementation or passing checks.

[Decisions](decisions.md) · [Phase index and design rules](README.md) · [Roadmap](../../CrownFalcon%20Development%20Roadmap.md) · [Business requirements](../../Business%20Operating%20System%20Spec.md) · [Workflow](../../my%20ai%20assisted%20workflow.md)

## How to use this plan

Follow the tracker from top to bottom. Section and step numbers are stable identifiers. After Step 30, the rows follow the order in which features can be tried safely. Phase 3 has **47 steps with integrated testing**. Use the tracker as the status and evidence index. The detailed steps specify the work and acceptance checks. Step 04 was merged into Step 03. Existing identifiers 05–48 remain stable. Steps 01–30 reconstruct and verify the foundation. Steps 31–48 address outstanding requirements and final integration. See the [historical mapping](#historical-coverage-and-evidence) before consulting older files.

Apply the [approved decisions](decisions.md) over older instructions. Apply [Decision 03](decisions.md#03--feature-ownership-data-access-and-ui) throughout. Group operations by feature. Use explicit Query Builder repositories and typed DTOs. The permission key `core.panel.access` controls admission to the local administrative area. It remains stable across UI changes. Each section discussion owns its numbered steps. Use separate step and checkpoint discussions when helpful. Roles can change within one conversation. All use the same development branch.

- **Try each step.** Before moving to the next step, give the developer a verified command, browser action or focused example for that step’s immediate check. Include the starting data, expected change, one failure and what stays unchanged. Run it with only the work available at that step. For internal operations, use the guarded disposable environment and show the result without exposing secrets.
- **Developer trials.** Each section ends with a short hands-on exercise. Start with the database-free boundary, then use only a guarded disposable project. A and B are test tenants on different servers. At section handoff, combine the verified actions into a trial with fixtures, expected results and cleanup. Until a UI exists, use the verified operation through its focused example. Never add public diagnostics or bypass authorization for a trial. These are planned exercises. Report observed results separately from instructions. Trials complement automated coverage and the required step walkthrough.
- **Before the step.** Plan only its checkpoints here when authorized, after checking the current checkout and any required handoff inventories. Record each checkpoint’s objective, entry point, scope, acceptance checks and evidence. Assign one at a time with an index tree baseline. Plan batches only in the temporary discussion.
- **Before design or implementation.** Apply [Decision 02](decisions.md#02--aureus-erp-as-a-business-and-plugin-reference), including tests, infrastructure and corrections. Supply verified Aureus source and documentation references, business rules, schema choices and effects on plugin boundaries. Report gaps and explain deviations. Choose the simplest explicit operation with no reliance on global state.
- **After each implementation batch.** The assistant simplifies the change, adds and runs focused tests, updates the map and relevant docs, then shows the non-test changes and a concise result. The developer reviews behavior and implementation. Confirmation permits staging the batch and its verified tests together. Apply the same process to corrections.
- **At each checkpoint.** The assistant adds and runs broader integration, failure and regression tests across the batches. Hand off the original tree and evidence. The main discussion independently reviews all staged changes, including tests, plus remaining edits, callers and map.
- **At each step.** Verify the behavior available now. A later integration check belongs to the named consuming step and must pass there. Never defer a safety check needed by an exposed action.
- **Coverage audit.** The assistant owns test design, execution and review. Match every requirement, changed decision, failure path, immediate check and required coverage item below to evidence. Fill every test gap before acceptance. Include observable outcomes in the owning scope and unchanged state in other scopes. Never ask the developer to review tests. A missing or skipped required check blocks completion.
- **Verification.** Follow the [verification rules](../../my%20ai%20assisted%20workflow.md#7-verification-and-completion). Run the narrow suite, then the full applicable serial suite with zero skipped required cases. Include PHP lint and Pint for PHP changes, asset builds for UI work, whitespace and map validation. Report commands, outcomes, test and assertion counts, skipped checks, observed versus reported evidence and cleanup. Database, queue, cache, storage isolation and tenant checks require a uniquely named guarded disposable project. Before that exists, use database-free checks only.
- **Review.** Apply the [Simplified Architecture Rules](../../Simplified%20Architecture%20Rules.md) to every change. Check PHPDoc, explicit dependencies, complexity limits and prior approvals. Reject unnecessary complexity even when all tests pass. Have the developer trace a realistic success and failure through callers, decisions, queries, writes, rollback and cleanup. Record where a failure would be diagnosed and a change made. Require the developer to confirm they can diagnose and modify the operation independently before closing the step. No fixed file count. New scope requires an approved step before it starts.
- **Acceptance and history.** The section discussion accepts the step after all its checkpoints pass. With explicit authorization commit the accepted step once before the next step. The phase discussion accepts each section and the developer accepts the phase. Use an authorized annotated tag for each accepted section and phase. Follow the [Git rules](decisions.md#4-single-branch-development-and-git-ownership).
- **Tracking.** When authorized, update the numbered row and link its dated completion record in this file. Keep the README and current pointer aligned. A historical test report closes no step. Never infer that work from a later commit exists in the rewrite.

## Progress tracker

| Step | Output | Status | Evidence |
| --- | --- | --- | --- |
| 01 | [Establish the rewrite baseline](#step-01--establish-the-rewrite-baseline) | Complete | [Evidence](#step-01-completion-record) |
| 02 | [Remove obsolete package integrations](#step-02--remove-obsolete-package-integrations) | Complete | [Evidence](#step-02-completion-record) |
| 03 | [Build a disposable test environment](#step-03--build-a-disposable-test-environment) | Complete, including Step 04 | [Evidence](#step-03-completion-record) |
| 05 | [Register mandatory Core](#step-05--register-mandatory-core) | Complete | [Evidence](#step-05-completion-record) |
| 06 | [Establish explicit Core resources and migration ownership](#step-06--establish-explicit-core-resources-and-migration-ownership) | Complete | [Evidence](#step-06-completion-record) |
| 07 | [Define the central tenant registry](#step-07--define-the-central-tenant-registry) | Complete | [Evidence](#step-07-completion-record) |
| 08 | [Open and release explicit tenant connections](#step-08--open-and-release-explicit-tenant-connections) and verify the repository, DTO and Livewire paths | Complete | [Evidence](#step-08-completion-record) |
| 09 | [Provision restricted database resources](#step-09--provision-restricted-database-resources) | Complete | [Evidence](#step-09-completion-record) |
| 10 | [Try server-side Livewire locally](#local-livewire-browser-trial), then [serialize registration and retries](#step-10--serialize-registration-and-retries) | Not started | Pending |
| 11 | [Create the tenant users table and run single-tenant migrations](#step-11--create-the-tenant-users-table-and-run-single-tenant-migrations) | Not started | Pending |
| 12 | [Route verified hosts](#step-12--route-verified-hosts) | Not started | Pending |
| 13 | [Bind requests to explicit storage](#step-13--bind-requests-to-explicit-storage) | Not started | Pending |
| 14 | [Separate session ownership](#step-14--separate-session-ownership) and test local tenant updates | Not started | Pending |
| 15 | [Establish local users and controlled initial accounts](#step-15--establish-local-users-and-controlled-initial-accounts) | Not started | Pending |
| 16 | [Authenticate explicit local identities](#step-16--authenticate-explicit-local-identities) | Not started | Pending |
| 17 | [Store scoped roles, permissions and the Core catalogue](#step-17--store-scoped-roles-permissions-and-the-core-catalogue) | Not started | Pending |
| 18 | [Implement direct authorization decisions](#step-18--implement-direct-authorization-decisions) | Not started | Pending |
| 19 | [Serialize access changes and protect administrators](#step-19--serialize-access-changes-and-protect-administrators) | Not started | Pending |
| 20 | [Bootstrap a selected administrator](#step-20--bootstrap-a-selected-administrator) | Not started | Pending |
| 21 | [Build the login pages and share the Core layout](#step-21--build-the-login-pages-and-share-the-core-layout) | Not started | Pending |
| 22 | [Secure Livewire updates and enable protected access](#step-22--secure-livewire-updates-and-enable-protected-access) | Not started | Pending |
| 23 | [Register supported locales and translations](#step-23--register-supported-locales-and-translations) | Not started | Pending |
| 24 | [Resolve and save language preferences](#step-24--resolve-and-save-language-preferences) | Not started | Pending |
| 25 | [Add bulk tenant maintenance and controlled rollback](#step-25--add-bulk-tenant-maintenance-and-controlled-rollback) | Not started | Pending |
| 26 | [Scope cache entries and locks](#step-26--scope-cache-entries-and-locks) | Not started | Pending |
| 27 | [Isolate private storage](#step-27--isolate-private-storage) | Not started | Pending |
| 28 | [Define central and tenant job execution](#step-28--define-central-and-tenant-job-execution) | Not started | Pending |
| 29 | [Handle retries, worker reuse and scheduled execution](#step-29--handle-retries-worker-reuse-and-scheduled-execution) | Not started | Pending |
| 30 | [Reconcile the reconstructed foundation](#step-30--reconcile-the-reconstructed-foundation) | Not started | Pending |
| 31 | [Record local audit events](#step-31--record-local-audit-events) | Not started | Pending |
| 32 | [Correlate cross-database operations](#step-32--correlate-cross-database-operations) | Not started | Pending |
| 42 | [Manage roles and catalogue grants](#step-42--manage-roles-and-catalogue-grants) | Not started | Pending |
| 44 | [Persist and resolve scope defaults](#step-44--persist-and-resolve-scope-defaults) | Not started | Pending |
| 45 | [Apply and administer settings](#step-45--apply-and-administer-settings) | Not started | Pending |
| 33 | [Enforce independent tenant holds](#step-33--enforce-independent-tenant-holds) | Not started | Pending |
| 34 | [Block and restore tenant access through Artisan](#step-34--block-and-restore-tenant-access-through-artisan) | Not started | Pending |
| 38 | [Suspend and restore local accounts](#step-38--suspend-and-restore-local-accounts) | Not started | Pending |
| 39 | [Recover one account through Artisan](#step-39--recover-one-account-through-artisan) | Not started | Pending |
| 40 | [Manage platform users](#step-40--manage-platform-users) | Not started | Pending |
| 41 | [Manage tenant users](#step-41--manage-tenant-users) | Not started | Pending |
| 35 | [Register owner and creator](#step-35--register-owner-and-creator) | Not started | Pending |
| 36 | [Provision or adopt the local owner](#step-36--provision-or-adopt-the-local-owner) | Not started | Pending |
| 37 | [Complete operator onboarding](#step-37--complete-operator-onboarding) | Not started | Pending |
| 43 | [Transfer tenant ownership](#step-43--transfer-tenant-ownership) | Not started | Pending |
| 46 | [Complete fresh installation](#step-46--complete-fresh-installation) | Not started | Pending |
| 47 | [Rehearse forward migrations](#step-47--rehearse-forward-migrations) | Not started | Pending |
| 48 | [Close Core integration gaps](#step-48--close-core-integration-gaps) | Not started | Pending |

## 3.1 — Simplified foundation

Preserve the historical transfer evidence in Git. Never restore the retired manual guides. Until 3.2, use static, dependency, boot and database-free checks. No provisioning, migration or live data probes. Confirm the dependency-change scope before Step 02. Do not run install hooks that touch databases during baseline checks.

### Step 01 — Establish the rewrite baseline

**Work.** Confirm the checkout descends from `7be1278`. Verify the original documentation transfer at `6d57aaa` using Git history against the supplied source revision or original checkout, including nested paths. Report missing, conflicting and base-only files without overwriting anything. Verify the active project instructions, workflow skills and local navigation map against the actual tree. Reconcile any discrepancies. Record old migration identities, historical formats and behaviors to retain.

**Immediate verification.** Compare both inventories at handoff and distinguish later documentation edits from transfer discrepancies. Verify the base application, approved Phase 3 plan, historical records, current pointer and unique map paths. Confirm no application code was imported with the documents. Verify the installed skills and mandatory architecture rules.

**Required coverage.** Keep the recurring checks small and independent of the archive. Automate validation of unique map keys, existing paths outside `docs/`, PHP file coverage in `app/` and `tests/`, declaration metadata and links within and between the two command guides. Exercise missing paths and malformed entries. Verify the copied archive once against its source without coupling future tests to a second checkout or freezing active plans.

#### Step 01 completion record

2026-12-28 — Developer approved. The original suite passed 23 tests with 80 assertions. The final combined run below includes PHP map completeness and both command guides. Tests exclude files under `docs/` by developer request.

At `cf4c8ad`, `main` descends from `7be1278`. Comparing `1cc7d21` with `6d57aaa` at the time of transfer confirms all 83 source files match, including 70 guides. The only additions are the original README and plan under `docs/features/tenant-infrastructure/` and both guides under `implementations/tenant-infrastructure/`, unchanged from the base. Outside those trees the transfer touched only agent instructions and skills. Later revisions `150fdd2`, `16ba7f5` and `cf4c8ad` updated active guidance separately.

The following keys record the historical inventory at `1fb83d8`. The first six also existed in the rewrite base. Step 07 supersedes the four historical registry keys for tenants, domains, credentials and placement. The central and tenant permission keys below are historical evidence only. Step 17 introduces Core-owned access storage in each database.

**Central**

- `0001_01_01_000000_create_users_table`
- `0001_01_01_000001_create_cache_table`
- `0001_01_01_000002_create_jobs_table`
- `2019_09_15_000010_create_tenants_table`
- `2019_09_15_000020_create_domains_table`
- `2026_09_07_090946_create_permission_tables`
- `2026_09_14_105556_add_database_credentials_to_tenants_table`
- `2026_11_22_000031_add_server_assignment_to_tenants_table`
- `2026_12_01_000032_add_language_to_central_users_table`

**Tenant**

- `2026_12_01_000001_create_tenant_users_table`
- `2026_12_01_000002_add_language_to_tenant_users_table`
- `2026_12_10_000001_create_tenant_permission_tables`

The fresh registry requires explicit placement and encrypted credentials from registration onward. Do not import historical tenant records, infer placement or convert plaintext logins. Keep the `cf_t_` database and `cf_u_` login naming conventions. Preserve local IDs, hashes, remember tokens, nullable `language` and guard-specific grants in supported forward changes. Reconcile queued `tenant_id` payloads before switching runtimes. See the [coverage matrix](#historical-coverage-and-evidence).

### Step 02 — Remove obsolete package integrations

**Work.** Remove direct dependencies on Stancl Tenancy, Spatie Laravel Permission and Nwidart Laravel Modules with their provider registrations, traits, generated configuration, stubs and runtime hooks. Retain schema history for upgrades. Keep the platform host. The temporary login page was retired after Step 07. Block login submission and protected access until Step 22. Preserve Boost, Laravel, Livewire and Pest.

**Immediate verification.** Validate Composer files and lock diff. Verify the platform homepage renders in a database-free request and sign-in attempts are denied. From a clean dependency install, boot Artisan, list routes and build assets. Confirm no application reference resolves removed APIs and no tenant endpoint opens accidentally.

**Required coverage.** Check provider boot, route caching and the platform-only boundary without an external database. Assert removed dependencies stay absent and boot never tries to open a tenant connection. Test the host boundary in a database-free request. Step 03 verifies it through real Nginx once the isolated stack exists.

#### Step 02 completion record

2026-12-28 — Developer approved. Removed the three obsolete packages, four transitive dependencies and 82 stubs. Preserved migration names and the legacy permission schema. The full database-free suite passed 33 tests with 94 assertions and no skips after the verification corrections. Pint passed. Prior checks covered clean installation, route caching and asset build. Real PostgreSQL, session persistence and Nginx checks remain for Step 03.

### Developer trial — Check platform access without a database

Use the database-free request checks to open the platform homepage. Expect 200. GET and POST to `/admin/login` must return 403 without authentication. Request the homepage on a tenant host and expect rejection.

**Boundary.** PHPUnit uses the in-memory `array` session driver. Development Compose uses `database` and needs the central `sessions` table. The database-free trial does not establish that the homepage renders before migration. Verify persistent sessions through Nginx in Step 03. Protected pages stay closed.

## 3.2 — Isolated development and testing

Recover the safety properties of the previous stack. Keep development resources separate from every verification run.

### Step 03 — Build a disposable test environment

**Work.** Deliver one repository-root command for the complete serial suite. Adapt the archived Compose structure in `docker-compose.testing.yaml`. Use Python for orchestration and preflight validation, and PHP for runtime checks. Include dependency setup, asset builds, temporary keys, source refresh, service startup, readiness checks, all tests and teardown in that command. Replace the temporary instructions in both command references. Include both database servers and both workers now. Add future Core suites to this command through test discovery.

Provide independent test Compose projects with copied source, PHP, Nginx, PostgreSQL, pgvector and Redis. Guard environment, hosts, database names, volumes and credentials before application boot. Support fresh startup, source refresh and cleanup on failure. Run a real Redis worker on each of the platform and tenant queues. Confirm separate processes execute test jobs before and after recreation. Business job authorization and retry policy remain in Steps 28–29.

**Immediate verification.** Show a rejected unsafe configuration before any database write. Bring up a uniquely named test project, verify the guard and shared assets, then remove only that project’s resources.

**Required coverage.** Run the command twice from a clean checkout with only documented host prerequisites. Verify automatic discovery, no manual intervention and no skipped tests. Force a test failure and a skip separately. Both runs must exit nonzero, preserve diagnostics and clean up only their own resources. Prove unsafe targets fail closed, including stale copied source and cached deployment configuration. Repeat Step 02’s platform-only and denied-tenant cases through real Nginx. Verify a clean HTTP request, persistence through container recreation, and cleanup after failure. Check that development resources remain untouched.

#### Second database server (merged from Step 04)

**Work.** Give the disposable stack a second independent PostgreSQL instance with separate storage and credentials. Add guarded test support for selecting either server, pausing one, collecting redacted evidence and restoring it.

**Immediate verification.** Compare server identities, demonstrate independent data and stop only the secondary. Confirm primary health and restore both before teardown.

**Required coverage.** Reject aliased servers, wrong credentials and unsafe cleanup targets. Prove an outage cannot redirect writes, and failed setup cannot drop pre-existing objects. Run these checks in a fresh project.

#### Step 03 completion record

2026-12-28 — Section 3.2 complete, including the former Step 04. The plan retains 47 steps and resumes at Step 05.

- The main review ran `python3 tests/Support/check-infrastructure.py` successfully. All 33 tests passed with 95 assertions, no skips or warnings. The run verified migrations, Nginx boundaries, assets, database sessions, independent pgvector clusters, Redis workers before and after recreation, persistence and cleanup.
- With the secondary stopped, a write aimed at that server failed. The primary kept exactly its original marker and both servers retained their own rows after recovery. This verifies infrastructure isolation. Tenant placement begins in Step 07.
- A separate invocation with a pre-created, uniquely labeled disposable database volume refused setup before startup. The volume retained its label and was removed separately by the check that created it.
- The implementation handoff reported two fresh runs, nonzero exits and cleanup for forced failure and skip, Python type checks and a developer walkthrough.

### Developer trial — Run a disposable two-server environment

Run `python3 tests/Support/check-infrastructure.py`. Observe both workers processing test jobs and both servers holding independent data. During the secondary outage the platform and primary remain usable. Check recovery, the serial test result and cleanup.

**Boundary.** There is no tenant registry yet.

## 3.3 — Mandatory Core

Keep one mandatory package. The host application wires it explicitly. Package loading stays independent of any optional module state.

### Step 05 — Register mandatory Core

**Work.** Establish `plugins/islamdev/core/`, the `IslamDev\Core` namespace, explicit Composer autoloading and one Laravel provider registration. Keep feature code and feature tests together. Wire Pest discovery, shared helpers and a guarded test bootstrap. Keep all test cases inside their owning plugin. Core owns host and infrastructure checks. Keep shared test tooling at the root.

**Immediate verification.** Show one provider registration, a clean boot with no optional tables, correct autoload paths and separate test discovery. Rebuild cached configuration and routes.

**Required coverage.** Use a minimal fixture to verify registration exactly once, correct package resolution, Core feature and unit discovery without root test cases, and Core boot with empty application tables and no optional modules.

#### Step 05 completion record

2026-12-29 — Mandatory Core registration complete. Composer maps `IslamDev\Core\` to `plugins/islamdev/core/src/`. The host registers `CoreServiceProvider` once in `bootstrap/providers.php`. It names the package `core` through Spatie Laravel Package Tools 1.93.2, now a direct dependency. Registration requires no optional module state.

- Core owns feature, unit and infrastructure checks. The root provides the guarded bootstrap, shared Laravel test case and disposable runner. Only feature tests inherit the Laravel test case.
- `python3 tests/Support/check-infrastructure.py` passed the pre-migration boot check (1 test, 5 assertions). Rebuilt configuration and routes loaded one provider and the platform route, with no open application database connections or tables created.
- The serial suite passed 41 tests with 136 assertions and no skips or warnings. Checks covered provider resolution, test discovery, unsafe bootstrap rejection, independent PostgreSQL storage, outage recovery, Redis workers, HTTP boundaries and cleanup.
- Resource registration, migration ownership and the Section 3.3 developer trial remain for Step 06.

### Step 06 — Establish explicit Core resources and migration ownership

**Work.** Register concrete routes, commands, views and translations explicitly as they become available. Use a minimal test fixture for missing resource types. Avoid a general resource registry. Keep panel registration separate. Establish central and tenant migration directories, preserve applicable base migration names and record the historical migration mapping. Central discovery excludes tenant paths. Expose one absolute path for Core’s tenant migrations.

**Immediate verification.** List registrations and compare cached and uncached routes. Inspect central migration status on disposable central storage. Confirm there are no tenant files in that list.

**Required coverage.** Verify each declaration loads once, central setup cannot apply a tenant sentinel migration, the tenant directory excludes central files, and Artisan rejects any caller-supplied `--path` before opening a database. Verify stable names across route caching. Step 12 checks actual host routing and Step 21 checks panel routes.

#### Step 06 migration mapping

The six base files moved from `database/migrations/` to `plugins/islamdev/core/database/migrations/central/`. Step 06 preserved each ledger key. The fresh Step 07 baseline replaces the two registry creation files and removes the unused permission migration.

| Historical keys in the [Step 01 inventory](#step-01-completion-record) | Core ownership |
| --- | --- |
| Central users, cache, jobs, tenants, domains and permission tables | Same six names in the central directory. Only these ship in Step 06. |
| Central tenant credentials and server assignment | Step 07 replaces the old registry files with two Laravel creation migrations. No intermediate plaintext columns, placement backfill or registry upgrade path. |
| Tenant users | Step 11 creates `users` in each tenant database. Step 15 reads and writes accounts on the verified connection. |
| Central and tenant permissions | Step 17 creates Core-owned access tables through separate central and tenant migrations. |
| Central and tenant user language | Step 24 adds nullable `language` columns through separate migrations in their owning databases. |

`CoreMigrationPaths::central()` and `CoreMigrationPaths::tenant()` each return one absolute directory path as a string. Only the central directory is registered with Laravel. `core:migrate-central` always passes the central connection and Core’s absolute central path to Laravel internally. It exposes no `--path` option. Panel and tenant routing remain separate.

Core is mandatory. Each optional plugin owns its migrations. In Phase 4, the [plugin lifecycle](../../CrownFalcon%20Development%20Roadmap.md#resource-registration-and-lifecycle-ownership) will select migration directories for each tenant based on its enabled plugins and their dependencies. Activation will include the selected plugin and its required dependencies in setup. Execution and pending checks must use the same selection rules. Keep optional plugin paths out of `CoreMigrationPaths`.

#### Step 06 completion record

2026-12-30 — Core resource registration and migration ownership complete. The platform route, welcome view, translation namespace and central setup command are registered through Core. The Filament panel retains its own provider. The Core user and factory support the legacy user class and central web guard.

- `python3 tests/Support/check-infrastructure.py` passed 54 tests with 214 assertions, no skips or warnings. The cached and uncached platform route listings matched.
- Central status listed all six original migrations as applied. Artisan rejected caller-supplied paths before database access. The tenant fixture was discoverable in its own directory and absent from central status, history and tables.
- PostgreSQL isolation, outage recovery, Redis workers, HTTP boundaries and disposal passed. These results cover automated checks. The hands-on trial below remains separate.

### Developer trial — Inspect Core commands and migration paths

List Artisan commands and cached routes, then inspect central migration status. Each declared Core resource should appear once. In the disposable project, pass `--path` to `core:migrate-central` with the central directory and confirm Artisan rejects the option. Run the command without overrides and confirm the tenant-only fixture stays out of the central migration history.

**Boundary.** Tenant hosts remain closed until 3.6.

## 3.4 — Explicit database infrastructure

The configured default stays central for the lifetime of every process. Only the owner of a tenant connection may release it.

### Step 07 — Define the central tenant registry

**Work.** Create the final central registry directly in two Laravel migrations. Remove the obsolete registry and permission creation files from the fresh baseline. Leave the existing central user, cache and job migrations intact. Use UUID keys, unique normalized DNS labels, immutable explicit placement, encrypted runtime credentials and separate operator logins. Keep physical provisioning separate.

**Immediate verification.** Migrate a fresh disposable central database. Roll back domains then tenants, reapply both migrations and repeat setup. Confirm no pending work, verify the schema against the ERD and check explicit placement and sanitized diagnostics.

**Required coverage.** Exercise UUID references, domain ownership and cascading deletion, duplicate and reserved labels, missing or invalid placement, attempted reassignment, incomplete credential pairs, missing configuration and atomic registration failure. Recover the expected restricted username and password with the application key in a guarded test. Check that plaintext columns are absent and credentials never appear in receipts or public failures.

#### Step 07 registry contract

- Configure each stable server ID in `config/tenant_servers.php`. Set `TENANT_DB_PRIMARY_HOST` and `TENANT_DB_PRIMARY_PORT` for primary, and the corresponding secondary settings only when available. Do not repoint an assigned ID to a different cluster. Missing hosts disable selection. No default server is selected.
- Registration receives a UUID, a single DNS label, a configured server ID and a restricted password. It writes the tenant and normalized label together. Diagnostics use only the returned ID, label and server ID. The registry does not provision resources or expose a public endpoint.
- Keep operator logins outside application configuration and central storage. The provisioning caller supplies them by server ID. Only the selected login is returned in a non-serializable sensitive value. Runtime usernames retain the `cf_u_` UUID convention. Laravel encrypts the JSON username/password pair in `runtime_credentials`. Back up the application encryption key separately from the database.
- Run `2026_12_30_100003_create_central_tenants_table` followed by `2026_12_30_100004_create_central_domains_table`. New names prevent old migration records from silently skipping the final schema. Existing registry tables conflict with this fresh baseline. Stop on conflict and preserve existing data. Use a separate empty database for fresh setup. Follow the [migration lifecycle](../../Simplified%20Architecture%20Rules.md#migration-lifecycle) for future releases.
- Server configuration validation checks declared endpoints. Step 08 rejects missing or unreadable credentials before connecting and verifies the actual connection before use. Step 09 creates restricted roles and databases through the provisioning operation.

#### Step 07 completion record

2026-12-30 — The central tenant registry is complete. Core registers a tenant UUID and normalized DNS label in one central transaction. The server ID is explicit and immutable. One encrypted value holds the restricted login pair. Operator logins remain separate. The fresh baseline replaces the old registry migrations and omits the retired permission tables.

- **Registration and denial.** `TenantRegistryTest` recovered the restricted credentials with the disposable application key and checked the safe receipt. A second tenant claiming the same label failed without leaving a partial row. The original assignment survived conflicting registrations and direct SQL attempts. The tests also rejected wrong connection ownership, invalid endpoints and invalid credentials. Check `TenantServers::endpoint` for placement failures and `TenantNames::normalizeLabel` and the domain constraint together when changing the label rules.
- **Migrations and diagrams.** In a guarded project, `core:migrate-central` applied five migrations. Rolling back the last two removed domains, tenants and the placement function. Reapplying restored the same PostgreSQL schema. A subsequent run found no pending work. Both DBML files parsed. [Central](../../erd/central.dbml) matched 11 tables and 62 columns, including indexes, checks, cascade actions and the documented placement trigger. [Tenant](../../erd/tenant.dbml) has no tables yet.
- **Verification.** The focused registry, Core resource and bootstrap tests passed 53 tests with 204 assertions. `python3 tests/Support/check-infrastructure.py` passed 94 tests with 357 assertions and no skips or warnings. PostgreSQL and pgvector isolation, Nginx, Redis workers, secondary outage, persistence through recreation and teardown passed.
- **Boundary.** The development override adds two PostgreSQL services alongside central. Registration does not provision a role or database, open a tenant connection or admit a user. Step 08 owns connection isolation and the disposable Livewire trial. Section 3.4 remained open after Step 07.

#### Platform cleanup after Step 07

The developer authorized early removal of Filament, its login provider, assets, configuration and Composer hook. Earlier login checks describe the previous shell. The platform homepage remains available. Admin paths and Livewire updates return 403 on the platform, and foreign hosts receive 404. Step 08 was still pending at that point.

**Verification.** `python3 tests/Support/check-infrastructure.py` passed 94 tests with 363 assertions and no skips or warnings. The clean install, asset build, cached boot, Nginx denials, session persistence, worker isolation, secondary outage and teardown passed.

### Step 08 — Open and release explicit tenant connections

**Goal.** Prove the [Decision 03](decisions.md#03--feature-ownership-data-access-and-ui) data path from a Livewire action to the owning database and back. A user editing record 42 in A must never read or change record 42 in B or central, even if a request is replayed or the assigned server fails.

**Work.** Resolve a trusted tenant key through the central registry. Open the assigned database with its restricted login and verify the server, database and identity before passing the connection and verified scope to an operation. Keep the default central, including inside callbacks. The connection owner releases it after success, partial setup, rollback or exceptions. Keep credentials out of traces, errors, job payloads and component state.

**Test setup.** Create disposable restricted logins and separate databases for A and B using the guarded test infrastructure. Use `postgres` for central and A with distinct databases and roles, and `postgres-secondary` for B. Register both using Step 07. Confirm the actual database, login and server before the first business query. Keep operator credentials outside the runtime. Exercise missing credentials, a wrong key and altered ciphertext before opening a tenant connection.

**Fixture feature.** The entry point verifies scope and actor. The operation authorizes the action and owns the transaction. Its repository uses Query Builder on the supplied connection, maps rows to typed DTOs and performs explicit writes. Use a dedicated query for the list. Keep search, sorting and paging in that query. Return only the values the screen needs. On every update resolve trusted inputs again before loading a protected record.

**UI investigation.** Recheck Decision 02 evidence, installed versions, supported APIs and licensing. Build one disposable Livewire list and edit screen. Record which controls are available and the effort needed for custom behavior. Identify free Flux components and build missing controls with Blade, Tailwind or Livewire. Use only approved packages. If Flux is unavailable, exercise the working fallback and distinguish evaluated components from those actually tested. The initial product must work without paid UI components.

**Immediate verification.** Give A, B and the central control database a record with ID 42 and related rows with matching IDs and different markers. Use separate local actors with matching IDs and different grants. Trace one permitted edit and one denial from the screen to the observed database, guard and result. Run the signed requests in a test-only application with fixture hosts, sessions, guards and grants. The production host middleware still rejects tenant requests and Livewire updates at this step. Verify that boundary separately through Nginx. Never add a runtime bypass.

**Required automated coverage.** Observe actual reads and writes as well as final rows. Allow the explicit central registry lookup. Fail on any tenant business query reaching central or another tenant.

| Path | Evidence required in Step 08 |
| --- | --- |
| Connection | Run central → A → B → central in one process. Reject unknown placement, wrong identity, a mismatched connection, a missing database, invalid credentials and an offline server. Prove there is no fallback or leaked secret, handle, transaction or temporary registration. |
| Repository and DTOs | Load, create, edit, reread and delete a record and its associations. Verify nulls, dates and exact decimal values. Reading a DTO after cleanup must issue no SQL. Fail after related writes and verify rollback on the same connection and unchanged rows elsewhere. |
| Livewire list and form | Exercise search, filters, allowed sort columns, bounded pagination, validation, related choices and direct actions. Reject unsupported sorting, forged associations and unauthorized edits. Check both displayed and persisted values. |
| Updates | Send a valid signed update. Replay A’s state on B and central, tamper with the target, expire the session and revoke permission between requests. Reject scope and access failures before protected data loads. Resolve all submitted IDs only within the authorized scope. |
| Retained framework adapters | For each retained Eloquent path, trace actual query targets, hydration, related lookups, restoration and writes as applicable. Verify no stale instance can reconnect under another owner. Document excluded paths and keep them disabled. |
| Reuse and cleanup | Use fixture jobs with stable IDs. On one worker run A, fail B, run A again, recover B and retry. Check the central default and cleanup after each attempt. Prove no released connection or builder can be reused across scopes. |

**Acceptance.** Include the automated cases in `python3 tests/Support/check-infrastructure.py`. Record versions, connection ownership, actual targets, denial and rollback traces, cleanup, UI gaps and the effort to implement and maintain the controls. Missing isolation evidence blocks acceptance. Keep unsafe paths disabled.

**Handoff.** Record which free controls worked, what needed custom code and what remains unverified. Keep admin routes unregistered. Step 21 owns the login pages and any separately approved package changes. Step 22 repeats the request checks with real guards and sessions. Step 29 repeats the job checks with real routing.

#### Step 08 completion record

2026-12-31 — Step 08 is complete. The developer confirmed the independent debugging walkthrough. Both steps in Section 3.4 are complete. [Step 09](#step-09--provision-restricted-database-resources) begins physical provisioning.

**Verification.** `python3 tests/Support/check-infrastructure.py` passed 16 focused tests with 99 assertions and the full serial suite of 133 tests with 644 assertions. No skips or warnings. The runner removed its disposable services, network and volumes.

**Reference decisions.** [Aureus configuration](https://github.com/aureuserp/aureuserp/blob/7625e8c4954b396a6f44305e4a487b85044882fb/config/database.php) and the [plugin guide](https://github.com/aureuserp/dev-docs/blob/6a174ce69c8062394425dc661ccec63f10312844/src/master/architecture/plugins.md) show framework connections and separate Security and Table View plugins. Those sources contain no equivalent for verified per-operation tenant connections. **Adapt** the feature boundary and the [sales schema’s](https://github.com/aureuserp/aureuserp/blob/7625e8c4954b396a6f44305e4a487b85044882fb/plugins/webkul/sales/database/migrations/2025_02_05_053212_create_sales_orders_table.php) local relations, dates and exact decimals. **Simplify** the example to an order and one region. **Exclude** [order confirmation](https://github.com/aureuserp/aureuserp/blob/7625e8c4954b396a6f44305e4a487b85044882fb/plugins/webkul/sales/src/Services/OrderWorkflow.php), procurement, invoice state changes, settings and events. **Replace** implicit model access with explicit Query Builder operations. The [MIT reference application](https://github.com/aureuserp/aureuserp/blob/7625e8c4954b396a6f44305e4a487b85044882fb/composer.json) targets Laravel 13 and Filament 5. No upstream code or dependency was imported.

**Connection boundary.** [TenantConnections](../../../plugins/islamdev/core/src/Tenancy/TenantConnections.php) reads the central registration, checks the sealed pair and opens one unregistered connection. [TenantDatabase](../../../plugins/islamdev/core/src/Tenancy/TenantDatabase.php) checks the actual server address, port, database, login, effective role and restrictions before dispatch. This trial requires one directly reachable IPv4 address per endpoint and a non-owner role without memberships. Ambiguous addresses, proxies with different ports and privileged roles fail closed. Keep handles, builders and raw PDO objects inside the owning scope. The worker uses `run()`, which rejects a returned open transaction. The Decision 04 screen trial uses `open()` and disconnects in each action’s `finally` block. Disconnect runs on success and failure. The central default never changes.

**Observed behavior.** The [guarded runner](../../../tests/commands.md) used PHP 8.4.25, Laravel 13.30.1, Livewire 4.4.3, Tailwind 4.3.3 and Pest 5.1.3. Central and A used distinct databases and roles on `postgres`. B used `postgres-secondary`. Signed requests used an array session and fresh fixture request guard. Observed SQL and final rows showed that actor 7 changed order 42 and its region only in A. B’s actor 7 could read but could not edit. Replaying A on B or central failed before protected reads. Revoking A’s edit grant between requests blocked a direct save. Failure after both writes rolled back the pair. Detached values required no further SQL. A query builder retained from A failed to reconnect while B was active. B still read its own record and the default stayed central. The same Redis worker read A, failed on B during an actual outage, reread A and succeeded on a fresh B attempt after recovery.

**UI assessment.** The [fixture](../../../plugins/islamdev/core/tests/Fixtures/Tenancy/) exercises a Livewire component, a Blade view and a dedicated listing query. The signed response tests exercised native inputs, dates, selects, buttons and errors. The asset build included Tailwind, with a two-column layout defined for wider screens. Custom work covered the allowed sort keys, search, filtering, two-row pages, locked target, session binding, local choices and save authorization. Maintain those behaviors together when adding fields. Flux is absent. Its [base package](https://github.com/livewire/flux#whats-included) lists button, dropdown, icon, separator and tooltip. Its [manifest](https://github.com/livewire/flux/blob/main/composer.json) declares a proprietary license and supports Laravel 13 and Livewire 4. **Defer** installation and component testing. Browser appearance and keyboard interaction remain unverified.

**Limits.** The disposable trial uses no Eloquent path. Existing central user compatibility checks remain separate. Nginx denies tenant hosts and platform Livewire updates. No production routes, guards, migrations or ERDs changed. Steps 22 and 29 must repeat these checks with the actual authentication and job routing.

### Developer trial — Read independently from both servers

Run the disposable example with one actor allowed to edit in A and another limited to reading in B. Compare record 42 in central, A and B. Search for A’s marker and edit its related selection. Follow the operation, repository and returned DTO. Verify only A changed. Replay A’s signed update on B and locate the rejection. Pause B’s server, repeat its read and then read A. B should fail and A should retain its own marker. Restore B, retry and inspect cleanup before the next operation.

**Boundary.** Use disposable fixture databases, actors, grants, components, routes and worker jobs. Keep them out of production migrations, routes and ERDs. Step 09 begins physical provisioning. Keep interactive sign-in and protected screens closed until Step 22.

## 3.5 — Tenant provisioning

Prepare physical resources before the full migration runner exists. Keep incomplete registrations inaccessible. Use real PostgreSQL roles and independent connections in the disposable stack. Provisioning and pending checks use the same Core tenant directory. Preserve applied Core migration identities and queued work.

### Step 09 — Provision restricted database resources

**Work.** Create an application-owned operation for explicit server selection, validated labels, generated safe identifiers, restricted login, separate database and pgvector. Track which resources this attempt owns, including work outside transactions. Keep privileged credentials outside runtime connections.

**Immediate verification.** Provision on each server. Verify extension availability and permissions with the restricted login. Simulate failure after login creation and inspect only the attempt’s cleanup.

**Required coverage.** Prove resource placement and denial of cross-database and administrative access. Inject failures after each creation boundary, verify redaction and ensure pre-existing databases and logins survive.

#### Decision 04 review of Steps 01–09

[Decision 04](decisions.md#04--functional-core-imperative-shell-and-call-depth) applies to this batch. The Step 08 completion record above describes the initial verification. Steps 01–08 retain their completion records. The [Step 09 completion record](#step-09-completion-record) covers the combined verification.

| Steps | Execution and review |
| --- | --- |
| 01–02 | The map check validates a relative path before consulting the filesystem. The host middleware receives configuration explicitly, rejects a foreign host before protected paths and passes only permitted requests downstream. |
| 03 including 04 | The disposable runner reads Compose once, supplies its model to the guards and verifies worker output independently of stopping and restarting the secondary server. The fourth level keeps the command runner shared by startup and cached boot checks. |
| 05–06 | [CoreBindings](../../../plugins/islamdev/core/src/Providers/CoreBindings.php) reads endpoint configuration in a single binding used by registration, connection and provisioning. The existing pure migration paths and direct central command already separate selection from execution. No schema or migration identity changes. |
| 07 | [TenantNames](../../../plugins/islamdev/core/src/Tenancy/TenantNames.php) owns the canonical UUID, role, database, label and matching credential rules. Registration normalizes its input, encrypts the pair and inserts both rows in one central transaction. Duplicate labels roll back both inserts. |
| 08 | The screen supplies the verified scope and actor directly to the record coordinator. It releases that scope in a `finally` block on every exit. The signed-request tests retain the observed handles and check for a disconnected session and zero open transactions. A save follows `save → transaction callback → authorize → requireAccess`. Level 4 isolates the pure membership and edit rule. The equivalent lock path reuses the joined row selection. A rejected grant reads no record. The worker path `run → open → verify → matchesEndpoint` shares one direct-server rule with provisioning. |
| 09 | Provisioning validates names and pairs the operator with exactly one endpoint before opening a session. `provision → connect → matchesEndpoint` verifies the destination. `provision → initialize → execute` installs the local resources. `provision → cleanup → execute` removes only confirmed creations. Each path stays at three levels. |

**Reference review.** Reuse the [Step 08 evidence](#step-08-completion-record) for the pinned Aureus application, schema, plugin guide, versions and license. **Adapt** its feature ownership. **Replace** the workflow’s implicit service lookups with explicit inputs and deterministic rules. **Exclude** procurement, invoice changes and settings from the isolation trial. The reviewed sources provide no equivalent for CrownFalcon’s two-server provisioning or a call-depth policy. Both are local decisions.

#### Step 09 completion record

2027-01-01 — Step 09 is complete. The developer confirmed the independent debugging walkthrough. Section 3.5 continues with [Step 10](#step-10--serialize-registration-and-retries).

**Debugging.** In `TenantProvisioner::provision`, compare the expected names with the local role and database immediately after each create statement. On a database collision the database variable stays null, so cleanup removes only the newly created role. Change naming rules in `TenantNames` and placement checks in `TenantServers`. Run `python3 tests/Support/check-infrastructure.py` to verify the pure decisions and the resulting PostgreSQL permissions and cleanup.

**Verification.** The [guarded runner](../../../tests/commands.md) provisioned both servers and checked real vector queries, local DDL, denied administrative commands and rejected connections to the maintenance, central and other tenant databases. Nine injected failures, including one immediately after enabling login, preserved both servers’ database and role inventories and left the attempted UUID absent from the central registry. A separate cleanup interruption verified the operator warning, disabled login and manual recovery. Invalid operator credentials, public access and collisions were rejected. The asset build and worker outage and recovery checks passed. The focused Pest run passed 68 tests with 283 assertions. The full serial run passed 148 tests with 871 assertions, no skips or warnings. The runner removed the disposable services, network and volumes.

**Scope.** [TenantProvisioner](../../../plugins/islamdev/core/src/Tenancy/TenantProvisioner.php) takes a canonical UUID, label, explicit server ID and operator logins keyed by server. Only the selected operator opens administrative sessions. This requires PHP 8.4 with [pg_change_password](https://www.php.net/manual/en/function.pg-change-password.php), a direct IPv4 endpoint, a maintenance database named `postgres` and the vector extension available on the server. The operator needs permission to manage roles, create databases and install vector. The operation rejects clusters where the new role can already connect to another database. Operators must restrict [public database access](https://www.postgresql.org/docs/18/ddl-priv.html) on the cluster first.

**Ownership.** Create a non-login role and a database with [connections disabled](https://www.postgresql.org/docs/18/sql-createdatabase.html). Revoke public access before opening the database. Install vector and grant the role local schema creation for migrations. Enable login last. The [receipt](../../../plugins/islamdev/core/src/Tenancy/ProvisionedTenant.php) holds the restricted password in a non-serializable value. Step 10 owns registration, serialization of concurrent requests and retries. Provisioning adds no tables, routes or ERD changes. The public landing page previews setup in the browser. It does not invoke provisioning.

**Fresh servers.** [PostgreSQL initialization](../../../docker/postgres/README.md) revokes public access to the default databases before platform setup. The guarded runner checked both fresh clusters. Existing volumes do not rerun initialization. Provisioning rejects unsafe access without altering existing databases.

**Recovery.** Record each owned name only after PostgreSQL acknowledges creation. On failure, release the new database session, drop only the database created here, then drop only the role created here. A collision grants no ownership. If cleanup fails, inspect the assigned server for the UUID-derived names before retrying. A process crash or lost acknowledgement can leave resources requiring operator inspection. No automatic takeover or forced disconnect occurs.

**Reference decision.** Reuse Step 08’s review of the [Aureus database configuration](https://github.com/aureuserp/aureuserp/blob/7625e8c4954b396a6f44305e4a487b85044882fb/config/database.php) and [plugin guide](https://github.com/aureuserp/dev-docs/blob/6a174ce69c8062394425dc661ccec63f10312844/src/master/architecture/plugins.md). Neither describes an equivalent two-server provisioning workflow or cleanup contract. **Adapt** feature ownership to mandatory Core. **Exclude** plugin installation and business migrations. Use direct PostgreSQL administrative calls for cluster operations and retain Step 08 for runtime access.

### Step 10 — Serialize registration and retries

#### Local Livewire browser trial

**Do this first.** Move the first server-side Livewire interaction forward from Step 22. Make it usable in the development browser before starting registration work. Start with a server-side filter on the landing FAQ. Keep individual answers usable without JavaScript. Use the same path to try new UI with sample data during later steps.

**Boundary.** Enable this only in local development and guarded tests on the verified platform host. Allow only explicitly selected public components and actions with no privileged effects. Keep normal session, CSRF and signed snapshot checks. Reject an entire request before running any action if it contains an unapproved component or action. Keep tenant updates, login, provisioning, protected data and writes closed. Outside the trial environments retain the existing update denial.

**Browser check.** Filter the FAQ, inspect a successful update request and confirm the server returns only matching questions. Clear the filter to restore all questions. Verify an empty result and a second interaction without reloading.

**Required coverage.** Exercise real signed updates through Nginx with cached and uncached routes. Verify wrong hosts, invalid CSRF tokens, altered snapshots, direct calls to unapproved actions, mixed batches and disabled environments fail without effects. Keep the Step 08 fixtures out of development routes. Recheck the trial when host routing changes in Step 12.

#### Registration and retries

**Work.** Coordinate provisioning by normalized label before registry creation. Bind retries to the original tenant and server. Persist the reservation and setup progress centrally. A registry row and valid credentials alone never establish readiness. Distinguish recoverable progress from conflicts and keep incomplete tenants inaccessible. Expose a thin local/testing-only Artisan caller.

**Immediate verification.** Repeat a request, race two requests for one label and retry with a conflicting server. Verify a single reservation and no automatic adoption. Confirm non-local command denial.

**Required coverage.** Run the operation and command independently. Use competing processes, interrupted attempts and cleanup failures. Assert stable identities, no leaked secrets, no takeover, no duplicate resources and no premature readiness.

### Step 11 — Create the tenant users table and run single-tenant migrations

**Work.** Add `2026_12_01_000001_create_tenant_users_table` to Core’s tenant directory. Create the tenant `users` table without creating accounts or shared session, cache or queue tables. Use `CoreMigrationPaths::tenant()` for both execution and pending checks. Reject mismatched connections and keep migration history in the verified tenant database.

Use the same runner for provisioning and two Artisan commands that migrate one registered tenant or report its status. Require an explicit tenant key, resolve its assignment each time and release the connection on success or failure. Status must leave the schema and history unchanged. Reuse these commands for each later tenant schema change. Mark database setup complete only after migrations and pending checks succeed. Only the local fixture flow may make a workspace available at this stage. Later onboarding also requires the independent admission decision in Step 33.

**Immediate verification.** Provision B. Interrupt A after database creation and before migration. Check that status reports the users migration as pending without creating a migration history table. Resume provisioning and verify one `users` table and one local migration record. Run A’s migration again and confirm no work remains. Verify B and central have unchanged migration histories.

**Required coverage.** Exercise fresh and populated Core histories on both servers, failed migrations, retries, missing or unknown targets, wrong connections and identical filenames across scopes. Confirm status and execution agree, existing data survives, no shared infrastructure tables appear and an incomplete tenant stays inaccessible.

### Developer trial — Provision two tenants and check migration status

Provision A and B on different servers with the local Artisan command. Check each tenant’s status and confirm the users migration ran once. Repeat A’s provisioning and migration. Expect one registration per tenant, empty `users` tables and unchanged migration histories. Retry A on B’s server and confirm the conflict leaves placement and central data unchanged.

**Boundary.** Only disposable fixtures are ready. Browser routing and owner onboarding come later.

## 3.6 — Tenant HTTP access

Resolve identity once at the trusted boundary. Application methods receive the verified result explicitly. Keep session state bound to the verified host.

### Step 12 — Route verified hosts

**Work.** Validate platform, wildcard subdomains, reserved names and proxy assumptions. Resolve tenant hosts centrally, reject unknown or incomplete registrations and keep shared assets reachable. Replace the platform-only host filter with explicit host routing. Require Step 11 setup completion for tenant routes. Keep platform routes off tenant hosts and tenant routes off the platform host. Verify the [local Livewire trial](#local-livewire-browser-trial) still works on the platform and rejects tenant updates. Preserve the existing login submission and protected route denials through Step 21.

**Immediate verification.** Check the Step 06 registrations on both host boundaries and exercise valid and invalid hosts through real Nginx with cached and uncached routes. Demonstrate rejection before opening a tenant database.

**Required coverage.** Cover spoofed forwarded hosts, nested or malformed labels, unknown tenants, reserved names, conflicting routes and shared assets. Prove request parameters cannot retarget a resolved host.

### Step 13 — Bind requests to explicit storage

**Work.** Pass the verified identity and connection into a tenant operation. Show a simple welcome page with a safe workspace label. Keep the page session-free until Step 14. Separate central-only routes from tenant work. Keep the central decision point available for later holds. Return a controlled failure on an outage and clean up after handler exceptions and early returns.

**Immediate verification.** Use disposable fixtures for the storage checks. Read distinct markers in successive requests to A, B and platform. Interrupt a request to B and verify the next platform request uses only central storage.

**Required coverage.** Use one application process for alternating hosts, identical primary keys, unknown placement, offline secondary, exception and recovery. Verify no fallback, cross-host reads, retained tenant or credentials in responses.

### Step 14 — Separate session ownership

**Work.** Resolve the host before opening a session. Isolate Redis keys, use host-only cookies and validate session ownership on every request. Retain session rotation, expiry and CSRF protection without process-wide configuration switches. Update the guarded HTTP checks that used database sessions in Step 03 to verify the actual Redis session owner.

**Local Livewire trial.** Once session isolation passes, extend the [Step 10 trial](#local-livewire-browser-trial) to explicitly selected public components on ready local tenant hosts. Bind signed state to the verified host and owning session. Recheck both before accessing tenant storage. Reject expired sessions and cross-host or cross-session replay, including a valid platform snapshot sent to a tenant. Keep protected actions closed.

**Immediate verification.** Seed identical session IDs with distinct values on three hosts. Replay a cookie and a foreign owner marker. Confirm only the issuing scope can recover state.

**Required coverage.** Verify absent, expired, malformed, replayed and deliberately misowned sessions. Exercise real cookie attributes, CSRF rejection and exception cleanup. Prove no platform or sibling session is overwritten.

### Developer trial — Visit separate workspaces with isolated sessions

In one browser, open the platform, A and B. Check each welcome page and the host-only session cookies in the browser tools. Visit an unknown tenant and expect rejection. Try a server-side interaction on each local welcome page. Return to A and confirm its session is intact.

**Boundary.** Welcome pages expose no credentials or database details. Account access is still closed.

## 3.7 — Platform and tenant authentication

Use the verified host and storage before credential lookup. Identical IDs and emails confer no shared identity.

### Step 15 — Establish local users and controlled initial accounts

**Work.** Use a Core account repository on the supplied connection for the existing central `users` table or the Step 11 tenant table. Return typed account data. Keep accounts independent and preserve compatible records, hashed credentials and local references. Provide a controlled way to create the initial unprivileged platform account with no credentials in command arguments, logs or results. At this step, provide unprivileged tenant accounts through guarded disposable fixtures only. Administrator bootstrap remains separate. Step 36 creates or adopts the owner’s local account.

**Immediate verification.** Use fresh and upgraded Step 11 databases on both servers. Insert matching IDs and emails with different attributes. Read them explicitly and confirm a missing tenant user cannot resolve centrally.

**Required coverage.** Verify schema compatibility, preserved hashes, independent uniqueness and local foreign keys. Reject wrong-scope lookups and stale identity reuse. Check migrations do not duplicate shared infrastructure tables.

### Step 16 — Authenticate explicit local identities

**Work.** Use `web` for platform and `tenant` for workspace. Verify credentials, restore sessions, handle remember tokens, rotate session IDs on login and invalidate the owning session on logout. Bind the authenticated identity to its verified scope and preserve Laravel credential protections. If a framework authentication adapter requires Eloquent, justify it and verify the guard, owning connection and lifetime during login, restoration, token writes and failure. Pass verified identity data to business operations.

**Immediate verification.** Supply a runnable terminal example in the disposable project using Step 15 accounts with matching IDs and emails and distinct credentials. Call the authentication operation with the verified host, guard and connection. Show the scope, guard and outcome without printing credentials or session IDs. Attempt cross-host restoration, then log out of one scope and inspect retained access in the others. Keep interactive sign-in closed until Step 22.

**Required coverage.** Exercise valid and invalid credentials, token rotation, replay, independent logout and forced failures. Alternate hosts in one process. Verify credential updates and remember-token writes touch only the selected account.

### Developer trial — Authenticate matching local identities

Run the Step 16 example. Sign in to the platform with `web` and A with `tenant`. Try A’s password on B and expect denial, then sign in with B’s own password. Sign out of A and verify that the platform and B still recognize their own sessions.

**Boundary.** Use the authentication operation here. Interactive sign-in arrives in Step 22.

## 3.8 — Explicit roles and permissions

Use Core-owned storage and ordinary PHP decisions. Verify direct and role-based grants independently in each database.

### Step 17 — Store scoped roles, permissions and the Core catalogue

**Work.** Create roles, permissions and assignments with separate Core migrations for central and tenant databases. Link grants and memberships directly to local users. Replace the interim absence checks for the new tables with schema and isolation tests. Keep the retired polymorphic tables absent. Initialize the catalogue explicitly and repeatably in each owning database. Preserve all seven permission names, including the two settings grants required by the administrator role. Step 44 introduces the settings operations and their authorization checks. Keep new users unprivileged. Never create an administrator by default.

**Immediate verification.** Run `core:migrate-central` for the platform. Use the Step 11 commands to upgrade A and verify B still reports the migration as pending. Upgrade B, compare with fresh provisioning and confirm existing users survived. Initialize the catalogue twice in all three scopes, including direct and role-based grant fixtures. Compare row counts and stored assignments. Step 18 verifies effective permissions. Reject wrong-scope and wrong-guard inputs.

**Required coverage.** Verify all seven names, unique assignments, role and direct grant combinations, local foreign keys and safe reruns. Reject orphan assignments and prove that matching account IDs in other databases receive no grants.

### Step 18 — Implement direct authorization decisions

**Work.** Read effective grants from the owning database. Implement local admission, user and role decisions through direct calls. Compare effective direct and inherited grants against the Step 17 fixtures. Require `core.panel.access` for admission and the specific grant for each protected operation. Apply them to protected HTTP and Livewire actions in Step 22. Separate self-service preferences from scope administration.

**Immediate verification.** Run the scoped decision example on matching Step 16 identities. Give only A’s actor `core.panel.access` and `core.roles.view` through an ordinary fixture role. Check that A can view roles but cannot edit them. Revoke the view grant and repeat in the same session. The platform and B must remain denied.

**Required coverage.** Exercise direct decisions and denial after revocation in one reused process. Verify real sign-in and direct action denial in Step 22 and worker reuse in Step 29. Cover matching identities, generic ability name collisions, mere navigation visibility and own-scope restrictions. Verify no cache flush or restart is required.

### Step 19 — Serialize access changes and protect administrators

**Work.** Resolve the actor and affected records locally inside the transaction. Apply self-escalation restrictions, prevent changes to the reserved administrator role and protect roles held by the actor. Serialize conflicting account, role and grant changes and verify a usable administrator remains before commit.

**Immediate verification.** Use isolated fixtures with an existing eligible administrator to perform a permitted change and force a last-administrator failure. Verify rollback and absence of partial grants. Inspect the operation from lock acquisition through cleanup.

**Required coverage.** Exercise self-grants, self-removal, indirect escalation, deletion, role edits, direct and inherited revocation. Race conflicting writes from independent database sessions and verify a usable administrator survives. Verify other tenants proceed independently.

### Step 20 — Bootstrap a selected administrator

**Work.** Expose a trusted operator command and reusable operation requiring an explicit platform or registered tenant target and an existing local user. Reconcile the reserved role and catalogue under the same lock. Reject conflicting existing role definitions, preserve credentials and restore caller resources on every exit.

**Immediate verification.** Bootstrap central and one tenant separately, interrupt and repeat. Check seven role grants, single assignment, the local admission decision and missing-user rejection without account creation.

**Required coverage.** Verify explicit confirmation, invalid targets, absent users, partial grants, concurrent retries, stale callers and wrong-scope records. Exercise command and service on both servers. Verify no implicit login, unrelated change or unauthorized repair.

### Developer trial — Grant administrator access in one scope

Use Artisan to bootstrap an existing account in A. Inspect its seven grants through the scoped decision example. Check the same local ID in B and expect no new rights. Repeat with a missing account and expect rejection without creation.

**Boundary.** The login pages and interactive sign-in follow in 3.9.

## 3.9 — Livewire administration

Use the [shared Core layout](../../Business%20Operating%20System%20Spec.md#44-user-interface-and-module-integration) for platform administration and tenant workspaces. Keep authorization in the operations from 3.8. The layout shares markup only.

### Step 21 — Build the login pages and share the Core layout

**Work.** Use the Step 08 results to build the two login pages with Livewire, Blade, Tailwind and verified free controls. Core owns the header, sidebar and page structure. Reserve space for the Step 24 language selector. Each area supplies its own authorized navigation and actions.

| Area | Host | Entry | Login | Guard |
| --- | --- | --- | --- | --- |
| Platform administration | Platform host | `/admin` | `/admin/login` | `web` |
| Tenant workspace | Verified tenant host | `/workspace` | `/workspace/login` | `tenant` |

Keep Step 14 session ownership and the Step 16 identity boundary. Serve the login pages and shared assets. Keep credential submission, protected pages and login component updates closed until Step 22. Retain only the local public interactions from Steps 10 and 14. Keep route registration stable across hosts and cached boots.

**Transition.** Register the two login routes explicitly. Update host restrictions and tests together to allow only the intended login views. Keep submission and protected access blocked. Obtain approval before adding packages, including Flux.

**Immediate verification.** Visit both login pages and try the wrong host. Compare routes and guest behavior before and after route caching. Confirm one login per area, a usable layout and closed submissions.

**Required coverage.** Exercise a clean dependency install, asset build and real Nginx requests. Verify the free UI works without a paid license. Check wrong hosts, cached registration, repeated boot, shared assets, direct submission and signed updates. Verify no old route grants access or processes credentials.

### Step 22 — Secure Livewire updates and enable protected access

**Work.** Replace the temporary local update allowance with the verified update policy in all environments. Retest public interactions and remove trial-only screens. Enable login, logout and protected dashboards together with their safeguards. Resolve the host, owning session and guard on each request. Bind signed component state to its original scope. For a protected action, establish the local actor, verify Step 18 admission and recheck the action grant before accessing protected data. Pass the verified identity and connection to the feature. Reject missing, mismatched or stale state. Guest login must work without a pre-existing authenticated actor. Keep shared scripts available.

**Immediate verification.** Sign in to each area with a bootstrapped account, check independent logout, reject invalid credentials and confirm immediate denial after revocation. Submit valid login updates, then replay signed state on another host and alter the target identifier. Verify rejection before mutation.

**Required coverage.** Repeat the Step 08 record and replay cases through the real host, session, authentication and authorization boundaries. Keep the sample records in disposable fixtures. Use the existing grants to test the decisions before the role and user screens exist. Verify layout reuse never leaks navigation, actions or actor data across hosts. Use actual signed snapshots and browser-equivalent requests across platform and both tenants. Cover missing ownership, tampering, component replay, expired sessions, direct calls and a later healthy request. Include an authenticated user without `core.panel.access`, revocation during a session, guest redirects, wrong-host attempts and cached routes. Repeat protected HTTP requests and direct component calls after revocation.

### Developer trial — Sign in to both areas and revoke access

Use Step 20 to bootstrap an administrator in each scope and Step 19 to grant `core.panel.access` to a separate ordinary account in A. Open `/admin` on the platform and `/workspace` on A and B. Sign in with each local administrator, then log out of B. In a separate browser session, sign in to A as the ordinary user. Have A’s administrator revoke that grant through the verified operation. Their next protected action must fail while the platform stays signed in.

**Boundary.** Use fixtures for grant changes until the administration screens arrive.

## 3.10 — Localization

Retain the behavior of the historical localization work. Keep application defaults distinct from user preferences and later scope settings.

### Step 23 — Register supported locales and translations

**Work.** Define the deployment registry with label, native name, optional flag and explicit direction. Ship Arabic and English Core catalogues. Validate enabled, default and fallback locales. Use named package keys and reusable display helpers for direction, numbers and Gregorian dates.

**Immediate verification.** Switch the configured default, add a third locale without code changes, exercise fallback and inspect layout direction and formatted values. Verify invalid deployment configuration fails clearly.

**Required coverage.** Cover missing keys, unknown locales, malformed registry entries, RTL and LTR, fallback labels and date and number formatting. Verify stored timestamps and application timezone do not change.

### Step 24 — Resolve and save language preferences

**Work.** Add nullable `language` with `2026_12_01_000032_add_language_to_central_users_table` centrally and `2026_12_01_000002_add_language_to_tenant_users_table` in tenants. Run `core:migrate-central` and upgrade existing tenants with the Step 11 commands before enabling preference writes.

Read the supported query value, owning session, verified user preference and application default at the boundary. Pass these values explicitly to resolve the locale in that order. Persist a query choice only in the owning session. Add the language selector to the shared Core layout. Recheck ownership before saving a self-service preference. Restore presentation state after HTTP execution, including exceptions. Repeat the check in a real worker in Step 29.

**Immediate verification.** Compare a fresh tenant with a tenant upgraded from Step 17. Confirm the older-dated language migration runs once even when permissions are already recorded. Follow a selector link through login. Save a local preference and compare session and database values. Revoke access before a second save and verify denial. Alternate users in one application process.

**Required coverage.** Verify fresh and incremental central and tenant upgrades preserve accounts and grants. Verify a second run preserves saved preferences. Cover guest and signed-in precedence, unsupported choices, previously saved locales that have since been disabled, session ownership, direct saves under another identity and scope replay. Verify request cleanup and translated feedback in both areas. Synchronize the owning session on a successful preference save. Step 44 adds the scope default below the saved preference.

### Developer trial — Switch languages and save a preference

Choose Arabic on A’s login page and follow the choice into the workspace. Save Arabic as the account preference and sign in with a fresh session. Expect right-to-left layout while B stays in English. Try an unsupported language and confirm the valid choice survives.

**Boundary.** Step 29 checks worker cleanup. Section 3.20 adds scope defaults after audit and role administration.

## 3.11 — Tenant maintenance and storage

Maintenance uses the same Core tenant directory as provisioning and pending checks. Derive cache, lock and private file ownership from verified scope. Exercise concrete operations without a generic storage layer.

### Step 25 — Add bulk tenant maintenance and controlled rollback

**Work.** Extend the Step 11 migration and status commands to all tenants only when explicitly requested. Add controlled rollback for one or all tenants. Keep rebuilds behind isolated local/testing safeguards. Resolve each assignment afresh, report failures by tenant and release each connection.

**Immediate verification.** Start with a reversible fixture migration pending on both servers. Run a bulk upgrade with B offline. Inspect the exit status, A’s success and B’s failure. Restore B and retry. Roll back only the fixture on A and verify B and central remain unchanged.

**Required coverage.** Reject empty, conflicting, invalid and unsafe targets. Verify rollback stays local, partial outages are reported, existing rows survive normal upgrades, and a later healthy run converges without rerunning completed work.

### Step 26 — Scope cache entries and locks

**Work.** Derive explicit cache and lock namespaces from stable tenant identity or the platform scope. Pass scoped storage to consumers. Confine invalidation and ownership-sensitive lock release. Keep authorization reads uncached.

**Immediate verification.** Write one logical key and acquire the same named lock in three scopes. Invalidate or release only A. Verify central and B remain intact.

**Required coverage.** Use real Redis to verify collisions, expiry, contention, wrong-owner release and recovery from exceptions. Include a reused process and an unavailable cache. Check no broad flush reaches unrelated data.

### Step 27 — Isolate private storage

**Work.** Resolve private paths from trusted scope and storage configuration. Keep writes, reads, listing and deletion inside that root. Validate relative paths and authorize later downloads at their entry points.

**Immediate verification.** Store different content at the same relative path in A, B and central. Delete A’s copy, reject traversal and check Nginx cannot serve private files.

**Required coverage.** Exercise relative and absolute path escapes, links outside the root, matching names, unauthorized access and failed writes. Confirm cleanup is confined to owned temporary resources.

### Developer trial — Recover a bulk upgrade and isolate files and cache

In the disposable project, repeat the interrupted bulk upgrade with the reversible fixture. Check all tenants’ status after recovery and confirm A’s migration ran only once. Use the scoped storage example to write the same cache key and private filename in both tenants. Remove A’s copies and verify B’s remain. Try fetching B’s private file through Nginx and expect denial.

**Boundary.** Background processing comes next. No public download route is needed.

## 3.12 — Queues and scheduling

Keep queue transport, failed-job history and job execution scope distinct. Pass identifiers, never live database connections or secrets.

### Step 28 — Define central and tenant job execution

**Work.** Use the separate worker services established in Step 03 to verify business job routing. Use small concrete jobs or test fixtures without building a common job framework. Declare central work explicitly. For tenant work, carry a stable tenant identifier, validate it against the intended queue, look up the current assignment and pass an explicit connection to the handler. Keep operational failure records central.

**Immediate verification.** Dispatch one central job and one per server. Inspect sanitized payloads and database markers. Reject missing or conflicting identity before application work.

**Required coverage.** Run real Redis workers. Verify tenant and central routing, malformed payload rejection, stable placement, equal business IDs and absence of credentials or serialized tenant models. Confirm jobs survive worker and container recreation.

### Step 29 — Handle retries, worker reuse and scheduled execution

**Work.** Define idempotent execution, retry limits, terminal failures and guaranteed cleanup. Establish a simple explicit central or per-tenant scheduled invocation with overlap control. Avoid a generic plugin scheduler. Keep unavailable tenants from contaminating subsequent attempts.

**Immediate verification.** Keep `worker-tenant` on the `tenant` queue and `worker-central` on `platform`. On one tenant worker, process A, fail B during a secondary outage, retry B after recovery and process A again. Run platform jobs before, during and after the outage on the separate platform worker. Invoke scheduled work twice with contention.

**Required coverage.** Repeat the Step 08 cleanup and stale connection checks with the actual tenant jobs. Resolve the owning connection on each attempt before invoking a feature operation. Verify worker identity and queue routing throughout each sequence. Check connection release, scoped storage, failure records, Step 18 revocation and Step 24 locale restoration independently on each reused worker after success and failure. Include a failed platform job followed by a healthy one. Cover invalid tenant IDs, overlapping schedules, server outages, pending work after restart and bounded cleanup.

### Developer trial — Recover failed work in a reused worker

Record the two worker IDs. Run A’s job, stop B’s server and run B’s job. Check that B fails within its retry limit while the platform worker still completes its own work. Restore B, retry its failed job once and run A again on the original tenant worker. Verify one completed effect for B and no inherited language or grants on either worker. Start two overlapping scheduled runs and confirm only one enters.

**Boundary.** The reconstruction comparison is still pending.

## 3.13 — Historical compatibility

Stop before new product capabilities. Compare the reconstructed behavior against Phase 1 and Phase 2 Steps 01–58. Historical passing results cannot close this step.

### Step 30 — Reconcile the reconstructed foundation

**Work.** Build a requirement-to-evidence comparison from the historical suites. Classify each case as retained, reproduced, replaced with a behavioral check, or explicitly unresolved. Close identified compatibility gaps only. Compare provisioning time, representative request queries and worker cleanup against repeatable measurements under comparable conditions.

**Immediate verification.** Walk through fresh setup, a populated Core upgrade fixture, tenant switching, login, role revocation and an outage. Record the comparison method, missing evidence, observed differences and developer’s independent trace. Do not treat raw test counts as parity.

**Required coverage.** Run isolated fresh and upgrade regressions with real Nginx, Redis, two servers and a reused worker. Compare login, logout, admission and direct action denials by outcome. A removed provider or changed form markup alone is not a regression. Cross-check the evidence matrix, resolve unexplained regressions, and require the developer to trace and diagnose a failure independently. Keep 3.14 blocked until accepted.

### Developer trial — Rehearse fresh setup and a forward migration

Start once from empty storage and once from a populated Core fixture. Confirm existing users and grants survive the upgrade. Visit both tenants, sign in and revoke one test user’s access. Interrupt B, locate the failed connection and show why A still works. Restore B and repeat the request. Compare the results with the historical evidence and explain any differences. Use only fixtures built on the Step 07 registry for the migration rehearsal.

**Boundary.** Stop until Step 30 is accepted. Start with local and cross-database audit checks, then use the role screens to verify audited access changes.

## 3.14 — Scoped audit history and role management

Steps 31 and 32 establish the audit guarantees required by the role screens in Step 42. These new capabilities have no historical completion evidence.

### Step 31 — Record local audit events

**Work.** Add append-only storage in each owning database. Write action, scoped actor, scoped target, timestamp, safe change details and stable operation identity with the local mutation. Explicitly distinguish trusted operator provenance from local account identity. Instrument existing security writes and bootstrap.

**Immediate verification.** Apply migrations to old and fresh scopes. Perform a role change and force an audit write failure. Confirm local atomicity, no cross-database foreign keys, and no credential material in events.

**Required coverage.** Check actor attribution across matching IDs, append-only behavior, redaction and rollback. Retry and race the same operation. Confirm one success event per operation and affected scope, without conflating distinct actions.

### Step 32 — Correlate cross-database operations

**Work.** Use the existing operator bootstrap targeting a tenant as the first consumer. Keep recovery specific to that operation and avoid a distributed transaction framework. Carry explicit actor provenance and a stable operation identifier across scopes. Persist enough local progress for callers to distinguish completed, incomplete and conflicting requests. Reconcile required events before reporting success. Keep each database commit independent.

**Immediate verification.** Interrupt the operator bootstrap between the tenant grant and central confirmation. Verify incomplete status, then resume without duplicating the completed local write. Reject changed inputs under an existing identifier.

**Required coverage.** Exercise failures before and after each local commit and lost responses. Confirm stable correlation and accurate actor provenance on tenant events. Distinguish a trusted operator from a platform account acting through an authorized operation. Never infer a local actor from a matching ID. Reject false success and duplicate mutations.

### Step 42 — Manage roles and catalogue grants

**Work.** Expose scoped role management in both areas with localized Livewire forms and server-side checks on every action. Use Step 18 decisions, Step 19 serialized writes and Step 31 local audit events. Allow only deployed permissions in the local catalogue. Protect reserved and actor-held roles. Do not allow arbitrary permission creation or optional module management. Test settings grants as catalogue entries here. Steps 44 and 45 verify their effect.

**Immediate verification.** Use Step 19 to assign an ordinary role to an existing fixture account with `core.panel.access`. As a separate administrator, grant and revoke `core.roles.view` on that role. Verify immediate effects on the next request and job and inspect the local audit entries. Attempt protected edits and a forged permission submission.

**Required coverage.** Verify direct actions, user assignment boundaries, concurrent role edits, rollback, stale snapshots and worker visibility. Exercise both languages, reserved grants and matching role names across databases.

### Developer trial — Resume bootstrap and audit a role change

Interrupt an operator bootstrap after the tenant grant and before central confirmation. Resume with the same operation ID. Expect one administrator role assignment and one matching success record per affected scope.

In A’s workspace, grant role viewing to the ordinary role from Step 42. Open the role list as the assigned user. Revoke the grant as the administrator and refresh the user’s page. Expect denial, two local grant changes in the audit history and no change to B or the platform.

**Boundary.** Inspect events through the disposable read-only example. Use existing accounts until the user screens arrive. An audit viewer is outside this phase.

## 3.20 — Core settings

Limit settings to administration display name, default locale and display timezone. Independent platform and tenant values live in their owning databases.

### Step 44 — Persist and resolve scope defaults

**Work.** Store the three Core values directly without a settings registry. Add local settings storage, audit and validation. Use Step 18’s local grant checks to require `core.panel.access` plus `core.settings.view` to inspect settings or `core.settings.manage` to change them. Keep display defaults available on the login page. Verify the operations here and repeat the checks on Livewire actions in Step 45. Keep Step 24 self-service language preferences independent of settings administration. Default to application name, enabled application locale and application timezone. Require a bounded nonblank name, enabled locale and valid timezone. Insert scope locale below saved user language. Before migration allow presentation defaults only.

**Immediate verification.** Give platform and A different settings and leave B unset. Check fallback and invalid input. Confirm query, session and user values still take precedence. Verify missing tables prevent writes.

**Required coverage.** Exercise fresh and upgraded stores, absent values, disabled locales, invalid timezones, permission failures, audit rollback and identical keys. Verify tenants never inherit platform customizations and old timestamps are unchanged.

### Step 45 — Apply and administer settings

**Work.** Add guarded Livewire settings pages to both areas. Use the shared layout with scoped navigation and actions. Apply branding, supported translations and Gregorian display timezone in the owning scope. Keep storage, schedules and application timezone unchanged. Release presentation state after every operation.

**Immediate verification.** Save different brands, locales and timezones. Compare displays of one timestamp in three scopes. Attempt a direct save after access is revoked.

**Required coverage.** Verify visible branding, direction, localized controls and dates, denied direct updates and cross-scope replay. Alternate scopes in one process and a reused worker after success and failure. Verify stored values and schedules remain stable.

### Developer trial — Compare branding, languages and timezones

Use the Step 42 role screens to grant settings access to an ordinary role already assigned to a fixture user in A only. Save different names, locales and timezones on the platform and A as their respective administrators. Leave B unset. In fresh sessions compare the same timestamp and each heading. In A override the scope locale with a saved user language and then a session choice. Open the settings form as the fixture user. As an administrator, revoke the role’s manage grant. Confirm the user’s pending save fails and the stored values remain unchanged.

**Boundary.** Settings affect presentation only. Tenant holds follow in Section 3.15.

## 3.15 — Tenant access controls

These checks run centrally after verified host resolution and before tenant storage access, including shared Livewire updates.

### Step 33 — Enforce independent tenant holds

**Work.** Add central onboarding and operator holds. Existing ready tenants retain access on upgrade. Never turn an incomplete Step 10 reservation into a ready tenant. Apply one explicit admission decision to all tenant application entry points before tenant database work. Recheck eligibility when tenant jobs and scheduled work run, including work queued before a hold. Leave explicitly authorized maintenance and setup available. Deny application access if eligibility cannot be established.

**Immediate verification.** Activate both holds in a fixture. Release one, replay an existing session and confirm denial without a tenant connection. Release the second and confirm access resumes.

**Required coverage.** Cover login, protected pages, direct endpoints, role and settings updates from existing sessions, queued and scheduled work, central registry failure and unaffected platform maintenance. Retry after release and recheck both holds and the local grant. Prove denial precedes tenant SQL and does not affect another tenant.

### Step 34 — Block and restore tenant access through Artisan

**Work.** Require authorized actor, target tenant and reason. Serialize and audit changes to the operator hold only. Protect newer decisions from stale retries. Keep onboarding release private to its owning flow.

**Immediate verification.** Block, restore and replay the old block. Verify the resulting state, central audit and unrelated onboarding hold. Reject unauthorized or incomplete commands.

**Required coverage.** Exercise both operations and command entry points with conflicting attempts, duplicate requests, a held tenant and central audit failure. Verify effective access returns only after every hold clears.

### Developer trial — Block a workspace with an active session

While signed in to A, block it through Artisan with a reason. Refresh and expect denial while B still works. Restore access to A and confirm it reopens. On a fixture with both holds, clear only the operator hold. Access must remain blocked. Check the central audit entry.

**Boundary.** Only the owning onboarding flow can release its hold. Next, verify account recovery while an operator hold remains active.

## 3.17 — Account lifecycle

Keep one local identity and authorization boundary for each operation. Preserve historical references and usable administration.

### Step 38 — Suspend and restore local accounts

**Work.** Add active-by-default state to both user schemas. Serialize authorized changes with role and permission writes. Exclude suspended users from usable administrators. Revoke existing sessions and remember tokens, reject suspended sign-in and recheck protected actions. Preserve credentials, roles and references. Audit both transitions.

**Immediate verification.** Suspend an account with two sessions. Check immediate denial in one and restore without touching the other. Confirm both old sessions remain invalid and a fresh sign-in succeeds.

**Required coverage.** Exercise central and both tenants, matching IDs, direct Livewire actions, remember tokens, forward migrations and fresh login after restore. Race suspension with role edits and account changes that threaten the last administrator.

### Step 39 — Recover one account through Artisan

**Work.** Require explicit authorized actor, local target and reason. Accept the replacement credential securely, hash it, revoke existing sign-in state and record a safe audit. Preserve suspension, holds and roles. Step 35 adds the check that recovery preserves owner and creator references. Permit authorized maintenance under a tenant hold. Reject stale recovery replays.

**Immediate verification.** Recover an account while its tenant is held. Check other accounts, tokens and hold state. After release verify only a new eligible login works. Replay an old recovery after a newer one.

**Required coverage.** Exercise service and command with invalid actors, wrong targets, outage, audit failure, suspension and overlapping retries. Verify old sessions cannot return and sensitive inputs never reach process arguments, logs, audit or output.

### Developer trial — Invalidate sessions and recover an account

Use a non-administrator fixture account with `core.panel.access`. Sign in twice. Suspend and restore the account through the authorized operation, leaving one session idle. Both old sessions must fail. Recover the password through Artisan and confirm only a fresh login with the replacement succeeds.

**Boundary.** Account administration screens come next.

## 3.18 — Administration interfaces

Livewire screens in both areas call the same authorized operations as other entry points. Use dedicated list queries, typed results and the scoped account repository. Recheck the actor and all submitted identifiers on every action. Use localized labels, validation and feedback, including RTL. Validate on the server and enforce every direct action separately from navigation visibility.

### Step 40 — Manage platform users

**Work.** Provide a central user list, create and edit forms, permitted role assignment, suspension and restoration. Validate local uniqueness and inputs. Exclude ownership fields from user forms and reject them on direct writes. Keep credential recovery on its controlled operator path. Step 35 adds ownership references and verifies their protection against account changes.

**Immediate verification.** As an administrator, create a platform account for a prospective owner and assign an ordinary role from Step 42. As a restricted viewer, try creating a different valid account. Verify no partial account, role or audit change and no tenant account creation.

**Required coverage.** Exercise pages and direct actions as guest, viewer, manager and administrator. Include unauthorized fields, escalation, stale state, validation failures and last-administrator protection. Confirm only central records change.

### Step 41 — Manage tenant users

**Work.** Reuse the forms where clear. Bind all lookups and writes to the verified workspace. Provide local list, creation, editing, permitted roles, suspension and restoration. Reject caller-supplied identifiers that attempt to retarget another database or server.

**Immediate verification.** Create and edit users with matching IDs in two tenants. Change access after rendering and retry a workspace action. Confirm denial and unaffected sibling and platform data.

**Required coverage.** Verify direct and rendered actions, role options, cross-host replay, holds, suspended actors, matching identities, authorization changes mid-session and isolated validation errors on both servers.

### Developer trial — Manage users and roles in both areas

In `/admin` and `/workspace`, create separate users and assign ordinary roles. Sign in as a viewer, attempt a forbidden edit and verify no data changes. As an administrator, suspend and restore the workspace user. Have them sign in again, revoke their only role granting view access and confirm their next view request fails.

**Boundary.** A platform account alone conveys no tenant ownership. Use it in the onboarding trial that follows.

## 3.16 — Tenant ownership and onboarding

Provide operator-driven setup. Phase 5 owns automatic production orchestration, credential invitations, module initialization and production readiness.

### Step 35 — Register owner and creator

**Work.** Use the platform accounts prepared in Step 40. Add distinct central references to platform owner and initiating account. Protect linked records from deletion. Verify that user edits, suspension, restoration and recovery cannot reassign either reference. Bind requests to actor, tenant, owner and placement. Integrate the onboarding hold atomically with new registration before any tenant request can enter. Leave existing Step 07 registrations without an owner unclaimed until explicit adoption. Never import archived registry data.

**Immediate verification.** Use the operation with authorized fixtures to compare an owner initiating setup with an operator acting for that owner. Customer self-service arrives in Phase 8. Attempt access during registration. Reject a mismatched retry without changing either database.

**Required coverage.** Verify new and existing Core records, foreign keys, blocked orphaning, unauthorized delegation and concurrent attempts for different owners. Exercise suspension, recovery and platform user edits against linked accounts and reject forged ownership fields without partial writes. Confirm no domain can serve a new tenant before its hold is effective.

### Step 36 — Provision or adopt the local owner

**Work.** Reuse provisioning and administrator bootstrap. Create the first independent tenant-local account on a new tenant. For adoption, require an explicitly selected existing Core tenant and an account in its own database. Store the local ID with its tenant identity. Preserve credentials, grants and placement on retry and never infer adoption from email or ID.

**Immediate verification.** Create a first local administrator on one server and explicitly adopt an existing account on the other. Interrupt between user creation and grant. Confirm a retry resumes the same account and the tenant remains held.

**Required coverage.** Force failure after provisioning, account creation and assignment. Verify creator, owner, local identity, grants and credentials remain stable. Race competing claims and reject implicit matching, unrelated tenant accounts and partial completion. Repeat account recovery and workspace edits on the linked local administrator and verify the tenant and owner references remain intact.

### Step 37 — Complete operator onboarding

**Work.** Expose the reusable workflow through an authorized Artisan entry point with hidden initial credential input. Reconcile ownership, local administrator and required audit events. Report incomplete work safely. Allow the operator flow to release only its onboarding hold after confirmation. Keep setup and release distinct for later automation.

**Immediate verification.** Onboard one tenant per server. Interrupt and resume with the same operation ID. Confirm the owner can sign in with the tenant-local account when eligible. An independent operator hold must still block access.

**Required coverage.** Exercise command, service, adoption and recovery across outages and concurrent retries. Assert no credential exposure in arguments, logs, history, audit or results. Verify sign-in, single grants, correlated events and no release on incomplete work.

### Developer trial — Onboard an owner through Artisan

Prepare two platform accounts through the Step 40 user screen. As an authorized operator, onboard an owner on each server through Artisan. Interrupt one setup after local account creation and try signing in. Access must remain closed. Resume the same operation, confirm one owner and sign in when all holds clear.

**Boundary.** Production automation, invitations and module setup belong to later phases.

## 3.19 — Ownership transfer

Use the administration screens to prepare the successor accounts. Only the authorized operator workflow may transfer ownership.

### Step 43 — Transfer tenant ownership

**Work.** Expose the operation through a thin Artisan command. Require an authorized operator, reason, tenant, expected owner, selected successor and explicit local account. Coordinate local active-administrator verification with competing access changes. Serialize and audit the central transfer. Preserve creator, holds and grants. Remove only the former owner’s ownership-derived authority.

**Immediate verification.** Transfer while a hold remains active. Compare local grants and central references. Replay the completed request and attempt a stale transfer. Verify pre-commit failure leaves ownership unchanged.

**Required coverage.** Exercise eligibility under holds, competing transfers, concurrent local suspension or grant removal, wrong-scope accounts and lost responses. Confirm one ownership transition, one matching success audit, retained creator and no implicit role revocation.

### Developer trial — Transfer ownership to a verified successor

Select a platform successor and an eligible local administrator prepared through user administration and controlled bootstrap. Transfer through Artisan and check the new owner, unchanged creator and retained local grants. Submit a different transfer with the stale previous owner and expect rejection.

**Boundary.** Transfer leaves credentials and holds unchanged. Fresh setup and upgrade rehearsals follow.

## 3.21 — Core integration and verification

Complete fresh setup, supported migration and operator recovery before opening Phase 4. Keep historical applications out of the new runtime.

### Step 46 — Complete fresh installation

**Work.** Consolidate a repeatable fresh setup and operator recovery procedure. Verify root boot, central migrations, initial platform account and bootstrap. Create prospective owners through platform administration before two-server onboarding. Check scoped administration, pending migrations and independently usable workspaces. Fix only demonstrated integration gaps.

**Immediate verification.** Start with empty volumes, follow the procedure twice and recreate containers. Verify credentials, persistence, stable routes, pending work and zero unexpected migrations.

**Required coverage.** Exercise a clean deployment with real HTTP, authentication and worker processes. Verify primary and secondary onboarding and recovery after restart. Use a test-only contribution to prove explicit route, scoped navigation, Livewire component, translation and eligible migration registration once. Verify first setup and both areas work without a paid UI license. Production paths remain Core-only.

### Step 47 — Rehearse forward migrations

**Work.** Provide a non-destructive upgrade and recovery procedure for supported Core installations. Verify backups and restore on disposable data. Verify recorded placement, migration names, local identities, grants and queued work. Account explicitly for any incompatible payloads before switching runtimes. Stop on ambiguous ownership or data loss.

**Immediate verification.** Start with a populated disposable Core installation using the Step 07 registry. Apply pending forward migrations. Compare data, migration histories, effective grants and work inventories. Repeat safely, rehearse recovery and provision another tenant on the secondary.

**Required coverage.** Verify preservation, idempotency, failed and resumed upgrades, active-by-default existing accounts, operator bootstrap, explicit adoption and independent server maintenance. Ensure pending jobs are processed once or explicitly reconciled without loss. No destructive reset can count as an upgrade.

### Step 48 — Close Core integration gaps

**Work.** Reconcile the evidence matrix and operational procedures. Confirm the reproducible commands and status of the historical comparison against the preserved original checkout. Resolve demonstrated interactions among onboarding, access changes, recovery, settings, audit and outages. Update the actual checkout’s map and hand off stable registration, migration eligibility and job boundaries to Phase 4. Record the developer’s independent debugging exercise.

**Immediate verification.** Trace a real operation from entry to cleanup, diagnose a controlled failure, locate the change point and demonstrate a small behavior change in isolation. Review query and performance evidence. If no defect remains, record the review without manufacturing a refactor.

**Required coverage.** Exercise platform operator → two tenants → owner sign-in → user and role changes → settings → suspension, recovery and transfer → independent holds → outage and retry. Check audit provenance and isolation at each transition. Run all regressions and verify teardown, then require explicit developer acceptance before closing the phase.

### Developer trial — Run the full operator and administrator journey

Start from empty disposable storage, bootstrap the platform administrator and create the owner accounts. Onboard two tenants and use the Livewire screens to manage users, roles and settings. Exercise recovery, ownership transfer and holds. Interrupt one server, diagnose the failure, resume and verify unaffected data. Repeat the supported upgrade and restore rehearsal separately, then verify teardown.

**Boundary.** Phase 4 module activation and Phase 5 automation remain outside Core. Phase closure requires developer acceptance.

## Historical coverage and evidence

Use these as minimum evidence requirements. Cite the new tests, observed checks and any approved deviations in the relevant completion records. Preserve business outcomes and isolation guarantees even when the implementation and test helpers change.

| Historical requirement | Phase 3 sections | Evidence to retain |
| --- | --- | --- |
| [Phase 1, Steps 1–12](../step-1-tenant-infrastructure/implementation.md) | 3.1–3.6, 3.9, 3.11–3.13, 3.21 | Fresh volumes, domain and real asset routing, restricted databases, storage/session isolation, restart and pending work recovery |
| [Phase 2, Steps 01–06](../step-2-core-foundation-and-access-management/implementation.md#step-01--establish-the-package-loader) | 3.3, 3.21 | One mandatory Core, explicit registration, no duplicate discovery, separate test scopes |
| Phase 2, Steps 07–14 | 3.10, 3.12, 3.20 | Configurable languages, fallback, RTL, session selection and cleanup |
| Phase 2, Steps 15–28 | 3.3–3.6, 3.11–3.12 | Tenant-local history, single-tenant upgrades and status, bulk recovery, routing, storage, jobs, concurrent provisioning and recovery |
| Phase 2, Steps 29–44 | 3.2, 3.4–3.6, 3.11–3.12 | Two distinct PostgreSQL instances, explicit placement, repository and DTO isolation, unavailable secondary without fallback, reused processes |
| Phase 2, Steps 45–52 | 3.5–3.10, 3.12 | Tenant users schema, independent accounts, equal identifiers, authenticated and guest sessions, the Livewire login transition, signed updates and self-service preferences |
| [Phase 2, Steps 53–58](../step-2-core-foundation-and-access-management/implementation.md#step-58-completion-record) | 3.8–3.9, 3.12–3.14 | Direct and role-based grants, immediate revocation, direct action denial, bootstrap safety and concurrent administrator protection |
| [Unbuilt Steps 59–62](../step-2-core-foundation-and-access-management/implementation.md#step-59--record-scoped-core-audit-history) | 3.14, 3.15 | Local audit atomicity, correlation across stores and independent tenant holds |
| Unbuilt Steps 63–70 | 3.17, 3.16, 3.19 | Held onboarding, recovery, explicit adoption, suspension, session invalidation and transfer |
| Unbuilt Steps 71–80 | 3.14, 3.20, 3.18 | Authorized administration, three validated settings, visible isolation and language precedence |
| Unbuilt Steps 81–84 | 3.21 | Fresh and upgrade journeys, recovery and integration evidence before handoff |

## Definition of done

- The developer accepts the independent walkthrough and can locate, diagnose and modify a critical operation without AI. Document one example with its expected data flow and actual evidence.
- Confirm acceptance of each section, including its reproducible developer trial and the review of Aureus business rules, schema adaptations and plugin boundaries. Trace operations using explicit inputs, including successful and failed work in a reused process.
- No runtime path depends on Stancl Tenancy, Spatie Laravel Permission, Nwidart, global tenant switching or the former Core. Trace authorization, transactions, queries and effects independently of Livewire. Verify the shared layout and separate access rules without paid components. Record the Step 21 package outcome and confirm the old login provider cannot serve requests.
- All 47 steps have reviewed diffs, passing evidence and no untested required behavior. The compatibility comparison covers behavioral regressions, preserved data and explained performance differences. Fresh installation and supported forward migrations from populated Core databases are repeatable in disposable projects.
- Historical evidence remains in Git and the feature records. The rewrite’s map, operator procedures, architecture and progress agree with that checkout. Record limitations and the exact handoff to [Phase 4](../../CrownFalcon%20Development%20Roadmap.md#resource-registration-and-lifecycle-ownership). Optional activation and production automation have no implementation status here.
