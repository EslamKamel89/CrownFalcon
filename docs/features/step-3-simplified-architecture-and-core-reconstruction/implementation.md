# Simplified Architecture and Core Reconstruction — Detailed Implementation Plan

## Status and purpose

**Phase 3 · Approved roadmap · No implementation started.** The first pending output is [Step 01](#step-01--establish-the-rewrite-baseline). Use the [rewrite checkout](README.md#before-step-01). Transferred documents provide no evidence of implementation or passing checks.

[Phase index and design rules](README.md) · [Roadmap](../../CrownFalcon%20Development%20Roadmap.md) · [Business requirements](../../Business%20Operating%20System%20Spec.md) · [Workflow](../../my%20ai%20assisted%20workflow.md)

## How to use this plan

Sections 3.1–3.21 implement the approved roadmap in order. The **96 step numbers are local to Phase 3**. Use the tracker as the status and evidence index. The detailed steps specify the work and acceptance checks. Steps 01–60 reconstruct and verify the foundation. Steps 61–96 address outstanding requirements and final integration. See the [historical mapping](#historical-coverage-and-evidence) before consulting older files.

- **Odd step.** Start after the preceding pair closes, except for Step 01. Deliver the bounded change, run existing relevant regressions and demonstrate the immediate checks listed below. Keep new permanent tests for the following step. Preserve existing tests and only adapt wiring or prerequisites needed to keep them executable.
- **Even step.** Start only after reviewing the preceding implementation diff and accepting its checks. Deliver permanent, focused coverage for the stated outcomes, including denial and cleanup. Verify the observable result in the owning scope and the unchanged state in other scopes. Resolve any implementation defects and rerun affected checks before closing the pair.
- **Every pair.** Follow the [verification rules](../../my%20ai%20assisted%20workflow.md#7-verification-and-completion). Run the narrow suite, then the full applicable serial suite with zero skipped required cases. Include PHP lint and Pint for PHP changes, asset builds for UI work, whitespace and map validation. Report commands, outcomes, test and assertion counts, skipped checks, observed versus reported evidence and cleanup. Database, queue, storage and tenant checks require a uniquely named guarded disposable project. Before that exists, use database-free checks only.
- **Review.** Apply the [Simplified Architecture Rules](../../Simplified%20Architecture%20Rules.md) to every guide and diff. Check PHPDoc, explicit dependencies, complexity limits and prior approvals. Reject unnecessary complexity even when all tests pass. Have the developer trace a realistic success and failure through callers, decisions, queries, writes, rollback and cleanup. Record where a failure would be diagnosed and a change made. Require the developer to confirm they can diagnose and modify the operation independently before closing the pair. No fixed file count. New scope requires an approved pair before it starts.
- **Tracking.** When authorized, update the numbered row and link its dated completion record in this file. Keep the README and current pointer aligned. A generated guide or a historical test report closes no step. Never infer that work from a later commit exists in the rewrite.

## Progress tracker

| Step | Output | Type | Status | Evidence |
| --- | --- | --- | --- | --- |
| 01 | [Establish the rewrite baseline](#step-01--establish-the-rewrite-baseline) | Implementation | Current, not started | Pending |
| 02 | [Test baseline integrity](#step-02--test-baseline-integrity) | Tests for Step 01 | Not started | Pending |
| 03 | [Remove obsolete package integrations](#step-03--remove-obsolete-package-integrations) | Implementation | Not started | Pending |
| 04 | [Test the reduced application](#step-04--test-the-reduced-application) | Tests for Step 03 | Not started | Pending |
| 05 | [Build a disposable test environment](#step-05--build-a-disposable-test-environment) | Implementation | Not started | Pending |
| 06 | [Test stack isolation](#step-06--test-stack-isolation) | Tests for Step 05 | Not started | Pending |
| 07 | [Add the second database server](#step-07--add-the-second-database-server) | Implementation | Not started | Pending |
| 08 | [Test two-server safety](#step-08--test-two-server-safety) | Tests for Step 07 | Not started | Pending |
| 09 | [Register mandatory Core](#step-09--register-mandatory-core) | Implementation | Not started | Pending |
| 10 | [Test Core loading and discovery](#step-10--test-core-loading-and-discovery) | Tests for Step 09 | Not started | Pending |
| 11 | [Separate Core resources and migration scopes](#step-11--separate-core-resources-and-migration-scopes) | Implementation | Not started | Pending |
| 12 | [Test resource ownership](#step-12--test-resource-ownership) | Tests for Step 11 | Not started | Pending |
| 13 | [Define the central tenant registry](#step-13--define-the-central-tenant-registry) | Implementation | Not started | Pending |
| 14 | [Test registry invariants](#step-14--test-registry-invariants) | Tests for Step 13 | Not started | Pending |
| 15 | [Open and release explicit tenant connections](#step-15--open-and-release-explicit-tenant-connections) | Implementation | Not started | Pending |
| 16 | [Test connection ownership](#step-16--test-connection-ownership) | Tests for Step 15 | Not started | Pending |
| 17 | [Provision restricted database resources](#step-17--provision-restricted-database-resources) | Implementation | Not started | Pending |
| 18 | [Test resource provisioning](#step-18--test-resource-provisioning) | Tests for Step 17 | Not started | Pending |
| 19 | [Serialize registration and retries](#step-19--serialize-registration-and-retries) | Implementation | Not started | Pending |
| 20 | [Test registration and recovery](#step-20--test-registration-and-recovery) | Tests for Step 19 | Not started | Pending |
| 21 | [Run explicit tenant migrations](#step-21--run-explicit-tenant-migrations) | Implementation | Not started | Pending |
| 22 | [Test migration separation](#step-22--test-migration-separation) | Tests for Step 21 | Not started | Pending |
| 23 | [Implement tenant maintenance commands](#step-23--implement-tenant-maintenance-commands) | Implementation | Not started | Pending |
| 24 | [Test maintenance targeting](#step-24--test-maintenance-targeting) | Tests for Step 23 | Not started | Pending |
| 25 | [Route verified hosts](#step-25--route-verified-hosts) | Implementation | Not started | Pending |
| 26 | [Test hostname boundaries](#step-26--test-hostname-boundaries) | Tests for Step 25 | Not started | Pending |
| 27 | [Bind requests to explicit storage](#step-27--bind-requests-to-explicit-storage) | Implementation | Not started | Pending |
| 28 | [Test request isolation](#step-28--test-request-isolation) | Tests for Step 27 | Not started | Pending |
| 29 | [Separate session ownership](#step-29--separate-session-ownership) | Implementation | Not started | Pending |
| 30 | [Test session and cookie isolation](#step-30--test-session-and-cookie-isolation) | Tests for Step 29 | Not started | Pending |
| 31 | [Scope cache entries and locks](#step-31--scope-cache-entries-and-locks) | Implementation | Not started | Pending |
| 32 | [Test Redis isolation](#step-32--test-redis-isolation) | Tests for Step 31 | Not started | Pending |
| 33 | [Isolate private storage](#step-33--isolate-private-storage) | Implementation | Not started | Pending |
| 34 | [Test private file boundaries](#step-34--test-private-file-boundaries) | Tests for Step 33 | Not started | Pending |
| 35 | [Define central and tenant job execution](#step-35--define-central-and-tenant-job-execution) | Implementation | Not started | Pending |
| 36 | [Test job routing](#step-36--test-job-routing) | Tests for Step 35 | Not started | Pending |
| 37 | [Handle retries and process reuse](#step-37--handle-retries-and-process-reuse) | Implementation | Not started | Pending |
| 38 | [Test worker and scheduler recovery](#step-38--test-worker-and-scheduler-recovery) | Tests for Step 37 | Not started | Pending |
| 39 | [Establish local user storage](#step-39--establish-local-user-storage) | Implementation | Not started | Pending |
| 40 | [Test account ownership](#step-40--test-account-ownership) | Tests for Step 39 | Not started | Pending |
| 41 | [Authenticate explicit local identities](#step-41--authenticate-explicit-local-identities) | Implementation | Not started | Pending |
| 42 | [Test authentication boundaries](#step-42--test-authentication-boundaries) | Tests for Step 41 | Not started | Pending |
| 43 | [Connect the two panels](#step-43--connect-the-two-panels) | Implementation | Not started | Pending |
| 44 | [Test panel routing](#step-44--test-panel-routing) | Tests for Step 43 | Not started | Pending |
| 45 | [Secure shared Livewire updates](#step-45--secure-shared-livewire-updates) | Implementation | Not started | Pending |
| 46 | [Test component isolation](#step-46--test-component-isolation) | Tests for Step 45 | Not started | Pending |
| 47 | [Store scoped grants and the Core catalogue](#step-47--store-scoped-grants-and-the-core-catalogue) | Implementation | Not started | Pending |
| 48 | [Test catalogue and assignment integrity](#step-48--test-catalogue-and-assignment-integrity) | Tests for Step 47 | Not started | Pending |
| 49 | [Enforce explicit decisions and panel admission](#step-49--enforce-explicit-decisions-and-panel-admission) | Implementation | Not started | Pending |
| 50 | [Test permissions at execution time](#step-50--test-permissions-at-execution-time) | Tests for Step 49 | Not started | Pending |
| 51 | [Serialize access mutations](#step-51--serialize-access-mutations) | Implementation | Not started | Pending |
| 52 | [Test administrator safety](#step-52--test-administrator-safety) | Tests for Step 51 | Not started | Pending |
| 53 | [Bootstrap a selected administrator](#step-53--bootstrap-a-selected-administrator) | Implementation | Not started | Pending |
| 54 | [Test bootstrap and recovery](#step-54--test-bootstrap-and-recovery) | Tests for Step 53 | Not started | Pending |
| 55 | [Register supported locales and translations](#step-55--register-supported-locales-and-translations) | Implementation | Not started | Pending |
| 56 | [Test locale metadata and presentation](#step-56--test-locale-metadata-and-presentation) | Tests for Step 55 | Not started | Pending |
| 57 | [Resolve and save language preferences](#step-57--resolve-and-save-language-preferences) | Implementation | Not started | Pending |
| 58 | [Test preference precedence and cleanup](#step-58--test-preference-precedence-and-cleanup) | Tests for Step 57 | Not started | Pending |
| 59 | [Reconcile the reconstructed foundation](#step-59--reconcile-the-reconstructed-foundation) | Implementation | Not started | Pending |
| 60 | [Test reconstruction parity](#step-60--test-reconstruction-parity) | Tests for Step 59 | Not started | Pending |
| 61 | [Record local audit events](#step-61--record-local-audit-events) | Implementation | Not started | Pending |
| 62 | [Test audit integrity](#step-62--test-audit-integrity) | Tests for Step 61 | Not started | Pending |
| 63 | [Correlate cross-database operations](#step-63--correlate-cross-database-operations) | Implementation | Not started | Pending |
| 64 | [Test audit reconciliation](#step-64--test-audit-reconciliation) | Tests for Step 63 | Not started | Pending |
| 65 | [Enforce independent tenant holds](#step-65--enforce-independent-tenant-holds) | Implementation | Not started | Pending |
| 66 | [Test hold enforcement](#step-66--test-hold-enforcement) | Tests for Step 65 | Not started | Pending |
| 67 | [Block and restore tenant access through Artisan](#step-67--block-and-restore-tenant-access-through-artisan) | Implementation | Not started | Pending |
| 68 | [Test operator hold changes](#step-68--test-operator-hold-changes) | Tests for Step 67 | Not started | Pending |
| 69 | [Register owner and creator](#step-69--register-owner-and-creator) | Implementation | Not started | Pending |
| 70 | [Test held registration and attribution](#step-70--test-held-registration-and-attribution) | Tests for Step 69 | Not started | Pending |
| 71 | [Provision or adopt the local owner](#step-71--provision-or-adopt-the-local-owner) | Implementation | Not started | Pending |
| 72 | [Test owner identity and retries](#step-72--test-owner-identity-and-retries) | Tests for Step 71 | Not started | Pending |
| 73 | [Complete operator onboarding](#step-73--complete-operator-onboarding) | Implementation | Not started | Pending |
| 74 | [Test end-to-end operator onboarding](#step-74--test-end-to-end-operator-onboarding) | Tests for Step 73 | Not started | Pending |
| 75 | [Suspend and restore local accounts](#step-75--suspend-and-restore-local-accounts) | Implementation | Not started | Pending |
| 76 | [Test suspension and revocation](#step-76--test-suspension-and-revocation) | Tests for Step 75 | Not started | Pending |
| 77 | [Recover one account through Artisan](#step-77--recover-one-account-through-artisan) | Implementation | Not started | Pending |
| 78 | [Test operator credential recovery](#step-78--test-operator-credential-recovery) | Tests for Step 77 | Not started | Pending |
| 79 | [Transfer tenant ownership](#step-79--transfer-tenant-ownership) | Implementation | Not started | Pending |
| 80 | [Test ownership transitions](#step-80--test-ownership-transitions) | Tests for Step 79 | Not started | Pending |
| 81 | [Manage platform users](#step-81--manage-platform-users) | Implementation | Not started | Pending |
| 82 | [Test platform administration](#step-82--test-platform-administration) | Tests for Step 81 | Not started | Pending |
| 83 | [Manage tenant users](#step-83--manage-tenant-users) | Implementation | Not started | Pending |
| 84 | [Test tenant administration](#step-84--test-tenant-administration) | Tests for Step 83 | Not started | Pending |
| 85 | [Manage roles and catalogue grants](#step-85--manage-roles-and-catalogue-grants) | Implementation | Not started | Pending |
| 86 | [Test role administration](#step-86--test-role-administration) | Tests for Step 85 | Not started | Pending |
| 87 | [Persist and resolve scope defaults](#step-87--persist-and-resolve-scope-defaults) | Implementation | Not started | Pending |
| 88 | [Test settings ownership and precedence](#step-88--test-settings-ownership-and-precedence) | Tests for Step 87 | Not started | Pending |
| 89 | [Apply and administer settings](#step-89--apply-and-administer-settings) | Implementation | Not started | Pending |
| 90 | [Test settings interfaces and cleanup](#step-90--test-settings-interfaces-and-cleanup) | Tests for Step 89 | Not started | Pending |
| 91 | [Complete fresh installation](#step-91--complete-fresh-installation) | Implementation | Not started | Pending |
| 92 | [Test fresh installation](#step-92--test-fresh-installation) | Tests for Step 91 | Not started | Pending |
| 93 | [Rehearse legacy upgrades](#step-93--rehearse-legacy-upgrades) | Implementation | Not started | Pending |
| 94 | [Test upgrade and recovery](#step-94--test-upgrade-and-recovery) | Tests for Step 93 | Not started | Pending |
| 95 | [Close Core integration gaps](#step-95--close-core-integration-gaps) | Implementation | Not started | Pending |
| 96 | [Test the complete Core journey](#step-96--test-the-complete-core-journey) | Tests for Step 95 | Not started | Pending |

## 3.1 — Simplified foundation

Preserve both reference trees in the existing rewrite checkout. Until 3.2, use static, dependency, boot and database-free checks. No provisioning, migration or live data probes. Confirm the dependency-change scope before Step 03. Do not run install hooks that touch databases during baseline checks.

### Step 01 — Establish the rewrite baseline

**Work.** Confirm the checkout descends from `7be1278`. Verify the transferred snapshot at `6d57aaa` of `docs/` and `implementations/` against the supplied source revision or original checkout, including nested paths. Report missing, conflicting and base-only files without overwriting anything. Reconcile the target’s project instructions with the explicit design and build its navigation map from the actual tree. Record old migration identities, historical formats and behaviors to retain.

**Immediate verification.** Compare both inventories at handoff and distinguish later documentation edits from transfer discrepancies. Verify the base application, approved Phase 3 plan, historical guides, current pointer and unique map paths. Confirm no application code was imported with the documents.

### Step 02 — Test baseline integrity

**Required coverage.** Automate validation of unique map keys, existing paths and declaration metadata plus the project’s active documentation links. Exercise missing paths and malformed entries. Verify the copied archive once against its source without coupling future tests to a second checkout or freezing active plans.

### Step 03 — Remove obsolete package integrations

**Work.** Remove direct dependencies on Stancl Tenancy, Spatie Laravel Permission and Nwidart Laravel Modules with their provider registrations, traits, generated configuration, stubs and runtime hooks. Retain schema history for upgrades. Keep the platform host and Filament login route, with protected access closed until its replacement is ready. Preserve Boost, Laravel, Filament, Livewire and Pest.

**Immediate verification.** Validate Composer files and lock diff. From a clean dependency install, boot Artisan, list routes and build assets. Confirm no application reference resolves removed APIs and no tenant endpoint opens accidentally.

### Step 04 — Test the reduced application

**Required coverage.** Check provider boot, route caching and the platform-only boundary without an external database. Assert removed dependencies stay absent and boot never tries to open a tenant connection. Exercise actual HTTP behavior once the isolated stack exists.

## 3.2 — Isolated development and testing

Recover the safety properties of the previous stack. Keep development resources separate from every verification run.

### Step 05 — Build a disposable test environment

**Work.** Provide independent test Compose projects with copied source, PHP, Nginx, PostgreSQL, pgvector and Redis. Guard environment, hosts, database names, volumes and credentials before application boot. Support fresh startup, source refresh and cleanup on failure. Keep worker services disabled until queues exist.

**Immediate verification.** Show a rejected unsafe configuration before any database write. Bring up a uniquely named test project, verify the guard and shared assets, then remove only that project’s resources.

### Step 06 — Test stack isolation

**Required coverage.** Prove unsafe targets fail closed, including stale copied source and cached deployment configuration. Verify a clean HTTP request, persistence through container recreation, and cleanup after failure. Check that development resources remain untouched.

### Step 07 — Add the second database server

**Work.** Give the disposable stack a second independent PostgreSQL instance with separate storage and credentials. Add guarded test support for selecting either server, pausing one, collecting redacted evidence and restoring it.

**Immediate verification.** Compare server identities, demonstrate independent data and stop only the secondary. Confirm primary health and restore both before teardown.

### Step 08 — Test two-server safety

**Required coverage.** Reject aliased servers, wrong credentials and unsafe cleanup targets. Prove an outage cannot redirect writes, and failed setup cannot drop pre-existing objects. Run these checks in a fresh project.

## 3.3 — Core package structure

Keep one mandatory package. The host application wires it explicitly. Package loading stays independent of any optional module state.

### Step 09 — Register mandatory Core

**Work.** Establish `plugins/islamdev/core/`, the `IslamDev\Core` namespace, explicit Composer autoloading and one Laravel provider registration. Keep feature code and feature tests together. Wire Pest discovery, shared helpers and a guarded test bootstrap. Preserve a separate root infrastructure suite.

**Immediate verification.** Show one provider registration, a clean boot with no optional tables, correct autoload paths and separate test discovery. Rebuild cached configuration and routes.

### Step 10 — Test Core loading and discovery

**Required coverage.** Use a minimal fixture to verify registration exactly once, correct package resolution, separation of root and package tests, and Core boot with empty application tables and no optional modules.

### Step 11 — Separate Core resources and migration scopes

**Work.** Declare routes, commands, views and translations explicitly. Keep panel registration separate. Establish central and tenant migration directories, preserve applicable base migration names and record the historical migration mapping. Central discovery excludes tenant paths. Expose one Core-only list for tenant work.

**Immediate verification.** List registrations and compare cached and uncached routes. Inspect central migration status on disposable central storage. Confirm there are no tenant files in that list.

### Step 12 — Test resource ownership

**Required coverage.** Verify each declaration loads once, central setup cannot apply a tenant sentinel migration, tenant paths exclude central files, and duplicate or unknown paths fail. Verify the same route names on both host boundaries.

## 3.4 — Explicit database infrastructure

The configured default stays central for the lifetime of every process. Only the owner of a tenant connection may release it.

### Step 13 — Define the central tenant registry

**Work.** Implement stable server identifiers, immutable explicit tenant placement, unique normalized domain and tenant keys, and separate provisioning and restricted runtime credentials. Define protected storage and redaction. Map legacy placements only through a verified historical primary. Do not move databases.

**Immediate verification.** Use a fresh registry and a disposable primary-only fixture. Confirm explicit placement, reject unknown IDs and attempted reassignment, and inspect sanitized diagnostics.

### Step 14 — Test registry invariants

**Required coverage.** Exercise duplicate labels, reserved domains, placement backfill, repeat upgrades, conflicting assignments and missing configuration. Verify credentials never appear in serialized records or public failures.

### Step 15 — Open and release explicit tenant connections

**Work.** Resolve a registered tenant by trusted key in central storage. Open its selected database using the restricted login. Pass the verified tenant identity and connection together to the operation. Release resources in a visible cleanup path, including partial connection failures. Never mutate the global default or use an ambient tenant singleton.

**Immediate verification.** Use isolated server fixtures to read different markers from A, B and central. Force B offline and then read A. Verify the default stayed central even inside the operation.

### Step 16 — Test connection ownership

**Required coverage.** Exercise central → A → B → central in one process with matching record IDs. Reject mismatched tenant and connection, missing database, invalid login, unknown placement and unreachable server. Verify no fallback, leaked handle or reused credentials.

## 3.5 — Tenant registration and provisioning

Prepare physical resources before the full migration runner exists. Keep incomplete registrations inaccessible. Use real PostgreSQL roles and independent connections in the disposable stack.

### Step 17 — Provision restricted database resources

**Work.** Create an application-owned operation for explicit server selection, validated labels, generated safe identifiers, restricted login, separate database and pgvector. Track which resources this attempt owns, including work outside transactions. Keep privileged credentials outside runtime connections.

**Immediate verification.** Provision on each server. Verify extension availability and permissions with the restricted login. Simulate failure after login creation and inspect only the attempt’s cleanup.

### Step 18 — Test resource provisioning

**Required coverage.** Prove resource placement and denial of cross-database and administrative access. Inject failures after each creation boundary, verify redaction and ensure pre-existing databases and logins survive.

### Step 19 — Serialize registration and retries

**Work.** Coordinate provisioning by normalized label before registry creation. Bind retries to the original tenant and server. Reserve domains safely, distinguish recoverable progress from conflicts and report incomplete setup without publishing an unready tenant. Expose a thin local/testing-only Artisan caller.

**Immediate verification.** Repeat a request, race two requests for one label and retry with a conflicting server. Verify a single reservation and no automatic adoption. Confirm non-local command denial.

### Step 20 — Test registration and recovery

**Required coverage.** Run the operation and command independently. Use competing processes, interrupted attempts and cleanup failures. Assert stable identities, no leaked secrets, no takeover, no duplicate resources and no premature readiness.

## 3.6 — Tenant migrations and maintenance

Provisioning, maintenance and pending checks must share one policy for eligible tenant paths. Preserve historical migration identities and queued work.

### Step 21 — Run explicit tenant migrations

**Work.** Execute only eligible migrations on a supplied tenant connection. Keep history local and reject scope mismatches. Integrate the runner and pending check into provisioning. Publish a local fixture only after successful checks. Leave operator onboarding able to require a hold from registration.

**Immediate verification.** Apply on A, inspect B and central, repeat on A, then finish a previously interrupted provision. Compare pending status and migration history before and after.

### Step 22 — Test migration separation

**Required coverage.** Cover fresh and legacy histories, failed and retried migrations, wrong connections, identical file names across scopes, and agreement between execution and health checks. Verify provisioning never declares an incomplete schema ready.

### Step 23 — Implement tenant maintenance commands

**Work.** Provide explicit selected-tenant and deliberate all-tenant migration, status and controlled rollback operations. Preserve historical local/testing rebuild capability only behind isolated destructive safeguards. Resolve each assignment afresh, report failures by tenant and release each connection.

**Immediate verification.** Run a selected upgrade, a disposable rollback and a mixed-server batch with an outage. Inspect exit status, per-tenant results and untouched scopes.

### Step 24 — Test maintenance targeting

**Required coverage.** Reject empty, conflicting, invalid and unsafe targets. Verify rollback stays local, partial outages are reported, existing rows survive normal upgrades, and a later healthy run converges without rerunning completed work.

## 3.7 — HTTP tenant resolution

Resolve identity once at the trusted boundary. Application methods receive the verified result explicitly.

### Step 25 — Route verified hosts

**Work.** Validate platform, wildcard subdomains, reserved names and proxy assumptions. Resolve tenant hosts centrally, reject unknown or incomplete registrations and keep shared assets reachable. Keep platform routes off tenant hosts and tenant routes off the platform host.

**Immediate verification.** Exercise valid and invalid hosts through real Nginx with cached and uncached routes. Demonstrate rejection before opening a tenant database.

### Step 26 — Test hostname boundaries

**Required coverage.** Cover spoofed forwarded hosts, nested or malformed labels, unknown tenants, reserved names, conflicting routes and shared assets. Prove request parameters cannot retarget a resolved host.

### Step 27 — Bind requests to explicit storage

**Work.** Pass the verified identity and connection into a tenant operation. Separate central-only routes from tenant work. Keep the central decision point available for later holds. Return a controlled failure on an outage and clean up after handler exceptions and early returns.

**Immediate verification.** Read distinct markers in successive requests to A, B and platform. Interrupt a request to B and verify the next platform request uses only central storage.

### Step 28 — Test request isolation

**Required coverage.** Use one application process for alternating hosts, identical primary keys, unknown placement, offline secondary, exception and recovery. Verify no fallback, cross-host reads, retained tenant or credentials in responses.

## 3.8 — Sessions, cache and files

Resource identifiers belong to a verified platform or tenant scope. Shared keys and reused processes must be safe.

### Step 29 — Separate session ownership

**Work.** Resolve the host before opening a session. Isolate Redis keys, use host-only cookies and validate session ownership on every request. Retain session rotation, expiry and CSRF protection without process-wide configuration switches.

**Immediate verification.** Seed identical session IDs with distinct values on three hosts. Replay a cookie and a foreign owner marker. Confirm only the issuing scope can recover state.

### Step 30 — Test session and cookie isolation

**Required coverage.** Verify absent, expired, malformed, replayed and deliberately misowned sessions. Exercise real cookie attributes, CSRF rejection and exception cleanup. Prove no platform or sibling session is overwritten.

### Step 31 — Scope cache entries and locks

**Work.** Derive explicit cache and lock namespaces from stable tenant identity or the platform scope. Pass scoped storage to consumers. Confine invalidation and ownership-sensitive lock release. Keep authorization reads uncached.

**Immediate verification.** Write one logical key and acquire the same named lock in three scopes. Invalidate or release only A. Verify central and B remain intact.

### Step 32 — Test Redis isolation

**Required coverage.** Use real Redis to verify collisions, expiry, contention, wrong-owner release and recovery from exceptions. Include a reused process and an unavailable cache. Check no broad flush reaches unrelated data.

### Step 33 — Isolate private storage

**Work.** Resolve private paths from trusted scope and storage configuration. Keep writes, reads, listing and deletion inside that root. Validate relative paths and authorize later downloads at their entry points.

**Immediate verification.** Store different content at the same relative path in A, B and central. Delete A’s copy, reject traversal and check Nginx cannot serve private files.

### Step 34 — Test private file boundaries

**Required coverage.** Exercise relative and absolute path escapes, links outside the root, matching names, unauthorized access and failed writes. Confirm cleanup is confined to owned temporary resources.

## 3.9 — Queues, workers and scheduling

Keep queue transport, failed-job history and job execution scope distinct. Pass identifiers, never live database connections or secrets.

### Step 35 — Define central and tenant job execution

**Work.** Wire separate queue responsibilities and real worker services. Declare central work explicitly. For tenant work, carry a stable tenant identifier, validate it against the intended queue, look up the current assignment and pass an explicit connection to the handler. Keep operational failure records central.

**Immediate verification.** Dispatch one central job and one per server. Inspect sanitized payloads and database markers. Reject missing or conflicting identity before application work.

### Step 36 — Test job routing

**Required coverage.** Run real Redis workers. Verify tenant and central routing, malformed payload rejection, stable placement, equal business IDs and absence of credentials or serialized tenant models. Confirm jobs survive worker and container recreation.

### Step 37 — Handle retries and process reuse

**Work.** Define idempotent execution, retry limits, terminal failures and guaranteed cleanup. Establish a simple explicit central or per-tenant scheduled invocation with overlap control. Avoid a generic plugin scheduler. Keep unavailable tenants from contaminating subsequent attempts.

**Immediate verification.** Process A, failed B, central, recovered B and A in one worker. Invoke scheduled work twice with contention. Inspect connection, storage and failure state after each attempt.

### Step 38 — Test worker and scheduler recovery

**Required coverage.** Prove one long-lived worker handles retries, exceptions, invalid tenants and server outages without residual context. Exercise overlapping scheduled runs, individual tenant failures, pending work after restart and bounded cleanup.

## 3.10 — Platform and tenant authentication

Use the verified host and storage before credential lookup. Identical IDs and emails confer no shared identity.

### Step 39 — Establish local user storage

**Work.** Keep one Core user representation with independent central and tenant records. Bind every lookup and write to the supplied database. Establish user migrations, compatible central records, hashed credentials and local references. Provide a controlled way to create the initial unprivileged platform account with no credentials in command arguments, logs or results. Administrator bootstrap remains separate. Keep queue, cache and session infrastructure out of tenant user migrations.

**Immediate verification.** Apply fresh and upgrade paths on both servers. Insert matching IDs and emails with different attributes. Read them explicitly and confirm a missing tenant user cannot resolve centrally.

### Step 40 — Test account ownership

**Required coverage.** Verify schema compatibility, preserved hashes, independent uniqueness and local foreign keys. Reject wrong-scope lookups and stale identity reuse. Check migrations do not duplicate shared infrastructure tables.

### Step 41 — Authenticate explicit local identities

**Work.** Use `web` for platform and `tenant` for workspace. Verify credentials, restore sessions, handle remember tokens, rotate session IDs on login and invalidate the owning session on logout. Bind the authenticated identity to its verified scope and preserve Laravel credential protections.

**Immediate verification.** Sign in independently with matching identifiers and different credentials. Attempt cross-host restoration and log out of one scope. Inspect retained access in the others.

### Step 42 — Test authentication boundaries

**Required coverage.** Exercise valid and invalid credentials, token rotation, replay, independent logout and forced failures. Alternate hosts in one process. Verify credential updates and remember-token writes touch only the selected account.

## 3.11 — Filament and Livewire integration

Keep UI adapters thin. Deny protected access by default until the permission checks in 3.12 are wired. Do not introduce a temporary allow-all rule.

### Step 43 — Connect the two panels

**Work.** Register the platform panel at `/admin` and tenant panel at `/workspace` with distinct hosts, guards and login/logout handlers. Keep shared assets and route caches stable. Forward the authenticated scope explicitly to operations. Preserve the restricted admission boundary.

**Immediate verification.** Visit both login pages and wrong-host paths. Inspect route names, guard selection and guest redirects before and after route caching. Confirm protected content is closed.

### Step 44 — Test panel routing

**Required coverage.** Verify real Nginx assets, host restrictions, guest access, credential validation, logout and cached registration without tenant-specific boot state. Verify no protected page opens without a grant.

### Step 45 — Secure shared Livewire updates

**Work.** Re-establish host, session and guard on every update. Bind signed component state to its original scope and verify ownership before invoking actions. Reject mismatched, missing or stale state. Keep public login and shared scripts operational.

**Immediate verification.** Submit valid login updates, then replay signed state on another host and alter the target identifier. Verify rejection before mutation.

### Step 46 — Test component isolation

**Required coverage.** Use actual signed snapshots and browser-equivalent requests across platform and both tenants. Cover missing ownership, tampering, component replay, expired sessions, direct calls and a later healthy request. Revisit protected actions after admission is connected.

## 3.12 — Explicit roles and permissions

Use application-owned storage and ordinary PHP decisions. Preserve the meaning of historic direct and role grants without importing the old permission engine.

### Step 47 — Store scoped grants and the Core catalogue

**Work.** Define local roles, permissions, assignments and a repeatable catalogue initializer on explicit connections. Preserve existing access data using verified legacy mappings, including historical user discriminators. Keep new users unprivileged. Never create an administrator by default.

**Immediate verification.** Initialize twice in three scopes, including a historical grant fixture. Compare row counts and effective permissions. Reject wrong-scope and wrong-guard inputs.

### Step 48 — Test catalogue and assignment integrity

**Required coverage.** Verify all seven names, unique assignments, role and direct grant combinations, old pivot mapping, local constraints and safe reruns. Conflicting or ambiguous mappings must fail without silently elevating accounts.

### Step 49 — Enforce explicit decisions and panel admission

**Work.** Read effective grants from the owning database. Implement user, role and settings decisions through direct calls. Require panel permission and the specific operation permission. Recheck protected HTTP and Livewire actions. Separate self-service preferences from scope administration.

**Immediate verification.** Grant panel access on A only and compare both other hosts. Revoke it during a session and attempt the next protected request and a direct component action.

### Step 50 — Test permissions at execution time

**Required coverage.** Exercise direct decisions, real panel sign-in, denial after revocation and a reused worker. Cover matching identities, generic ability name collisions, mere navigation visibility and own-scope restrictions. Verify no cache flush or restart is required.

### Step 51 — Serialize access mutations

**Work.** Resolve the actor and affected records locally inside the transaction. Apply self-escalation restrictions, prevent changes to the reserved administrator role and protect roles held by the actor. Serialize conflicting account, role and grant changes and verify a usable administrator remains before commit.

**Immediate verification.** Use isolated fixtures to perform a permitted change and force a last-administrator failure. Verify rollback and absence of partial grants. Inspect the operation from lock acquisition through cleanup.

### Step 52 — Test administrator safety

**Required coverage.** Exercise self-grants, self-removal, indirect escalation, deletion, role edits, direct and inherited revocation. Race conflicting writes from independent database sessions and verify a usable administrator survives. Verify other tenants proceed independently.

### Step 53 — Bootstrap a selected administrator

**Work.** Expose a trusted operator command and reusable operation requiring an explicit platform or registered tenant target and an existing local user. Reconcile the reserved role and catalogue under the same lock. Reject ambiguous legacy collisions, preserve credentials and restore caller resources on every exit.

**Immediate verification.** Bootstrap central and one tenant separately, interrupt and repeat. Check seven role grants, single assignment, correct panel entry and missing-user rejection without account creation.

### Step 54 — Test bootstrap and recovery

**Required coverage.** Verify explicit confirmation, invalid targets, absent users, partial grants, concurrent retries, stale callers and wrong-scope records. Exercise command and service on both servers. Verify no implicit login, unrelated change or unauthorized repair.

## 3.13 — Localization

Retain the behavior of the historical localization work. Keep application defaults distinct from user preferences and later scope settings.

### Step 55 — Register supported locales and translations

**Work.** Define the deployment registry with label, native name, optional flag and explicit direction. Ship Arabic and English Core catalogues. Validate enabled, default and fallback locales. Use named package keys and reusable display helpers for direction, numbers and Gregorian dates.

**Immediate verification.** Switch the configured default, add a third locale without code changes, exercise fallback and inspect panel direction and formatted values. Verify invalid deployment configuration fails clearly.

### Step 56 — Test locale metadata and presentation

**Required coverage.** Cover missing keys, unknown locales, malformed registry entries, RTL and LTR, fallback labels and date and number formatting. Verify stored timestamps and application timezone do not change.

### Step 57 — Resolve and save language preferences

**Work.** Apply supported query, session, current user and application default in that order. Persist a query choice only in the owning session. Add the language selector and authorized self-service save with owner recheck. Restore presentation state after HTTP and queue execution, including exceptions.

**Immediate verification.** Follow a selector link through login. Save a local preference and compare session and database values. Revoke access before a second save and verify denial. Alternate users in one worker.

### Step 58 — Test preference precedence and cleanup

**Required coverage.** Cover guest and signed-in precedence, unsupported choices, disabled legacy values, session ownership, direct saves under another identity and scope replay. Verify worker restoration and translated panel feedback. Reserve scope defaults for 3.20.

## 3.14 — Historical compatibility checkpoint

Stop before new product capabilities. Compare the reconstructed behavior against Phase 1 and Phase 2 Steps 01–58. Historical passing results cannot close these steps.

### Step 59 — Reconcile the reconstructed foundation

**Work.** Build a requirement-to-evidence comparison from the historical suites. Classify each case as retained, reproduced, replaced with a behavioral check, or explicitly unresolved. Close identified compatibility gaps only. Compare provisioning time, representative request queries and worker cleanup against repeatable measurements under comparable conditions.

**Immediate verification.** Walk through fresh setup, a legacy upgrade fixture, tenant switching, login, role revocation and an outage. Record the comparison method, missing evidence, observed differences and developer’s independent trace. Do not treat raw test counts as parity.

### Step 60 — Test reconstruction parity

**Required coverage.** Run isolated fresh and upgrade regressions with real Nginx, Redis, two servers and a reused worker. Cross-check the evidence matrix, resolve unexplained regressions, and require the developer to trace and diagnose a failure independently. Keep 3.15 blocked until accepted.

## 3.15 — Scoped audit history

Begin the requirements previously planned in historical Steps 59–84. These capabilities have no historical completion evidence.

### Step 61 — Record local audit events

**Work.** Add append-only storage in each owning database. Write action, scoped actor, scoped target, timestamp, safe change details and stable operation identity with the local mutation. Explicitly distinguish trusted operator provenance from local account identity. Instrument existing security writes and bootstrap.

**Immediate verification.** Apply migrations to old and fresh scopes. Perform a role change and force an audit write failure. Confirm local atomicity, no cross-database foreign keys, and no credential material in events.

### Step 62 — Test audit integrity

**Required coverage.** Check actor attribution across matching IDs, append-only behavior, redaction and rollback. Retry and race the same operation. Confirm one success event per operation and affected scope, without conflating distinct actions.

### Step 63 — Correlate cross-database operations

**Work.** Use the existing operator bootstrap targeting a tenant as the first consumer. Carry explicit actor provenance and a stable operation identifier across scopes. Persist enough local progress for callers to distinguish completed, incomplete and conflicting requests. Reconcile required events before reporting success. Keep each database commit independent.

**Immediate verification.** Interrupt the operator bootstrap between the tenant grant and central confirmation. Verify incomplete status, then resume without duplicating the completed local write. Reject changed inputs under an existing identifier.

### Step 64 — Test audit reconciliation

**Required coverage.** Exercise failures before and after each local commit and lost responses. Confirm stable correlation, explicit platform actor provenance on tenant events and no false success or duplicate mutations.

## 3.16 — Tenant access controls

These checks run centrally after verified host resolution and before tenant storage access, including shared Livewire updates.

### Step 65 — Enforce independent tenant holds

**Work.** Add central onboarding and operator holds. Existing tenants retain access on upgrade. Apply one explicit admission decision to all tenant application entry points before tenant database work. Leave authorized platform maintenance available and deny access if eligibility cannot be established.

**Immediate verification.** Activate both holds in a fixture. Release one, replay an existing session and confirm denial without a tenant connection. Release the second and confirm access resumes.

### Step 66 — Test hold enforcement

**Required coverage.** Cover login, protected pages, direct endpoints, component updates, existing sessions, central registry failure and unaffected platform maintenance. Prove denial precedes tenant SQL and does not affect another tenant.

### Step 67 — Block and restore tenant access through Artisan

**Work.** Require authorized actor, target tenant and reason. Serialize and audit changes to the operator hold only. Protect newer decisions from stale retries. Keep onboarding release private to its owning flow.

**Immediate verification.** Block, restore and replay the old block. Verify the resulting state, central audit and unrelated onboarding hold. Reject unauthorized or incomplete commands.

### Step 68 — Test operator hold changes

**Required coverage.** Exercise both operations and command entry points with conflicting attempts, duplicate requests, a held tenant and central audit failure. Verify effective access returns only after every hold clears.

## 3.17 — Tenant ownership and onboarding

Provide operator-driven setup. Phase 5 owns automatic production orchestration, credential invitations, module initialization and production readiness.

### Step 69 — Register owner and creator

**Work.** Add distinct central references to platform owner and initiating account. Protect linked records from deletion. Bind requests to actor, tenant, owner and placement. Integrate the onboarding hold atomically with new registration before any tenant request can enter. Leave legacy registrations unclaimed until explicit adoption.

**Immediate verification.** Compare authorized self-service attribution with an operator acting for a different owner. Attempt access during registration. Reject a mismatched retry without changing either database.

### Step 70 — Test held registration and attribution

**Required coverage.** Verify fresh and legacy records, foreign keys, blocked orphaning, unauthorized delegation and concurrent attempts for different owners. Confirm no domain can serve a new tenant before its hold is effective.

### Step 71 — Provision or adopt the local owner

**Work.** Reuse provisioning and administrator bootstrap. Create the first independent tenant-local account on a new tenant. For adoption require the selected legacy tenant and account explicitly. Store the local ID with its tenant identity. Preserve credentials, grants and placement on retry and never infer adoption from email or ID.

**Immediate verification.** Create a first local administrator on one server and explicitly adopt an existing account on the other. Interrupt between user creation and grant. Confirm a retry resumes the same account and the tenant remains held.

### Step 72 — Test owner identity and retries

**Required coverage.** Force failure after provisioning, account creation and assignment. Verify creator, owner, local identity, grants and credentials remain stable. Race competing claims and reject implicit matching, unrelated tenant accounts and partial completion.

### Step 73 — Complete operator onboarding

**Work.** Expose the reusable workflow through an authorized Artisan entry point with hidden initial credential input. Reconcile ownership, local administrator and required audit events. Report incomplete work safely. Allow the operator flow to release only its onboarding hold after confirmation. Keep setup and release distinct for later automation.

**Immediate verification.** Onboard one tenant per server. Interrupt and resume with the same operation ID. Confirm the intended owner can sign in when eligible and an independent operator hold remains effective.

### Step 74 — Test end-to-end operator onboarding

**Required coverage.** Exercise command, service, adoption and recovery across outages and concurrent retries. Assert no credential exposure in arguments, logs, history, audit or results. Verify sign-in, single grants, correlated events and no release on incomplete work.

## 3.18 — Account lifecycle

Keep one local identity and authorization boundary for each operation. Preserve historical references and usable administration.

### Step 75 — Suspend and restore local accounts

**Work.** Add active-by-default state to both user schemas. Serialize authorized changes with role and permission writes. Exclude suspended users from usable administrators. Revoke existing sessions and remember tokens, reject suspended sign-in and recheck protected actions. Preserve credentials, roles and references. Audit both transitions.

**Immediate verification.** Suspend an account with two sessions. Check immediate denial in one and restore without touching the other. Confirm both old sessions remain invalid and a fresh sign-in succeeds.

### Step 76 — Test suspension and revocation

**Required coverage.** Exercise central and both tenants, matching IDs, direct Livewire actions, remember tokens, legacy upgrades and fresh login after restore. Race suspension with role edits and account changes that threaten the last administrator.

### Step 77 — Recover one account through Artisan

**Work.** Require explicit authorized actor, local target and reason. Accept the replacement credential securely, hash it, revoke existing sign-in state and record a safe audit. Preserve suspension, holds, roles and owner. Permit authorized maintenance under a tenant hold. Reject stale recovery replays.

**Immediate verification.** Recover an account while its tenant is held. Check other accounts, tokens and hold state. After release verify only a new eligible login works. Replay an old recovery after a newer one.

### Step 78 — Test operator credential recovery

**Required coverage.** Exercise service and command with invalid actors, wrong targets, outage, audit failure, suspension and overlapping retries. Verify old sessions cannot return and sensitive inputs never reach process arguments, logs, audit or output.

### Step 79 — Transfer tenant ownership

**Work.** Require an authorized operator, reason, tenant, expected owner, selected successor and explicit local account. Coordinate local active-administrator verification with competing access changes. Serialize and audit the central transfer. Preserve creator, holds and grants. Remove only the former owner’s ownership-derived authority.

**Immediate verification.** Transfer while a hold remains active. Compare local grants and central references. Replay the completed request and attempt a stale transfer. Verify pre-commit failure leaves ownership unchanged.

### Step 80 — Test ownership transitions

**Required coverage.** Exercise eligibility under holds, competing transfers, concurrent local suspension or grant removal, wrong-scope accounts and lost responses. Confirm one ownership transition, one matching success audit, retained creator and no implicit role revocation.

## 3.19 — Administration interfaces

Each panel is an adapter to authorized operations. Use localized labels, validation and feedback, including RTL. Validate on the server and enforce every direct action separately from navigation visibility.

### Step 81 — Manage platform users

**Work.** Provide central list, create and edit operations and panel forms, allowed role assignment, suspension and restoration. Validate local uniqueness and inputs. Protect ownership references. Keep recovery and owner transfer on their controlled operator paths.

**Immediate verification.** Use an authorized administrator and a restricted viewer. Verify a rejected direct write leaves no partial account, role or audit change. Check the tenant panels remain separate.

### Step 82 — Test platform administration

**Required coverage.** Exercise pages and direct actions as guest, viewer, manager and administrator. Include unauthorized fields, escalation, stale state, validation failures, linked owners and last-administrator protection. Confirm only central records change.

### Step 83 — Manage tenant users

**Work.** Reuse the forms where clear. Bind all lookups and writes to the verified workspace. Provide local list, creation, editing, permitted roles, suspension and restoration. Reject caller-supplied identifiers that attempt to retarget another database or server.

**Immediate verification.** Create and edit users with matching IDs in two tenants. Change access after rendering and retry a workspace action. Confirm denial and unaffected sibling and platform data.

### Step 84 — Test tenant administration

**Required coverage.** Verify direct and rendered actions, role options, cross-host replay, holds, suspended actors, matching identities, authorization changes mid-session and isolated validation errors on both servers.

### Step 85 — Manage roles and catalogue grants

**Work.** Expose scoped role management in both panels. Allow only deployed permissions in the local catalogue. Protect reserved and actor-held roles, enforce serialized decisions and audit writes. Do not allow arbitrary permission creation or optional module management.

**Immediate verification.** Grant and revoke access through an ordinary role. Verify immediate effects on the next request and job. Attempt protected edits and a forged permission submission.

### Step 86 — Test role administration

**Required coverage.** Verify direct actions, user assignment boundaries, concurrent role edits, rollback, stale snapshots and worker visibility. Exercise both languages, reserved grants and matching role names across databases.

## 3.20 — Core settings

Limit settings to administration display name, default locale and display timezone. Independent platform and tenant values live in their owning databases.

### Step 87 — Persist and resolve scope defaults

**Work.** Add local settings storage, explicit read and write decisions, audit and validation. Default to application name, enabled application locale and application timezone. Require a bounded nonblank name, enabled locale and valid timezone. Insert scope locale below saved user language. Before migration allow presentation defaults only.

**Immediate verification.** Give platform and A different settings and leave B unset. Check fallback and invalid input. Confirm query, session and user values still take precedence. Verify missing tables prevent writes.

### Step 88 — Test settings ownership and precedence

**Required coverage.** Exercise fresh and upgraded stores, absent values, disabled locales, invalid timezones, permission failures, audit rollback and identical keys. Verify tenants never inherit platform customizations and old timestamps are unchanged.

### Step 89 — Apply and administer settings

**Work.** Add guarded pages to both panels. Apply branding, supported translations and Gregorian display timezone in the owning scope. Keep storage, schedules and application timezone unchanged. Release presentation state after every operation.

**Immediate verification.** Save different brands, locales and timezones. Compare displays of one timestamp in three scopes. Attempt a direct save after access is revoked.

### Step 90 — Test settings interfaces and cleanup

**Required coverage.** Verify visible branding, direction, localized controls and dates, denied direct updates and cross-scope replay. Alternate scopes in one process and a reused worker after success and failure. Verify stored values and schedules remain stable.

## 3.21 — Core integration and verification

Complete fresh setup, supported migration and operator recovery before opening Phase 4. Keep historical applications out of the new runtime.

### Step 91 — Complete fresh installation

**Work.** Consolidate a repeatable fresh setup and operator recovery procedure. Verify root boot, central migrations, initial platform account and bootstrap, two-server onboarding, scoped administration, pending checks and independently usable workspaces. Fix only demonstrated integration gaps.

**Immediate verification.** Start with empty volumes, follow the procedure twice and recreate containers. Verify credentials, persistence, stable routes, pending work and zero unexpected migrations.

### Step 92 — Test fresh installation

**Required coverage.** Exercise a clean deployment with real HTTP, authentication and worker processes. Verify primary and secondary onboarding and recovery after restart. Use a test-only contribution to prove explicit route, panel, translation and eligible migration registration once. Production paths remain Core-only.

### Step 93 — Rehearse legacy upgrades

**Work.** Provide a non-destructive upgrade and recovery procedure for the supported historical fixtures. Verify backups and restore on disposable data. Reconcile primary placement, migration names, local identities, legacy grants and queued work. Account explicitly for any incompatible payloads before switching runtimes. Stop on ambiguous ownership or data loss.

**Immediate verification.** Upgrade a pre-Core tenant and a Phase 2 installation through Step 58. Compare data, migration histories, effective grants and work inventories. Repeat safely, rehearse recovery and provision another tenant on the secondary.

### Step 94 — Test upgrade and recovery

**Required coverage.** Verify preservation, idempotency, failed and resumed upgrades, active-by-default existing accounts, operator bootstrap, explicit adoption and independent server maintenance. Ensure pending jobs are processed once or explicitly reconciled without loss. No destructive reset can count as an upgrade.

### Step 95 — Close Core integration gaps

**Work.** Reconcile the evidence matrix and operational procedures. Confirm the reproducible commands and status of the historical comparison against the preserved original checkout. Resolve demonstrated interactions among onboarding, access changes, recovery, settings, audit and outages. Update the actual checkout’s map and hand off stable registration, migration eligibility and job boundaries to Phase 4. Record the developer’s independent debugging exercise.

**Immediate verification.** Trace a real operation from entry to cleanup, diagnose a controlled failure, locate the change point and demonstrate a small behavior change in isolation. Review query and performance evidence. If no defect remains, record the review without manufacturing a refactor.

### Step 96 — Test the complete Core journey

**Required coverage.** Exercise platform operator → two tenants → owner sign-in → user and role changes → settings → suspension, recovery and transfer → independent holds → outage and retry. Check audit provenance and isolation at each transition. Run all regressions and verify teardown, then require explicit developer acceptance before closing the phase.

## Historical coverage and evidence

Use these as minimum evidence requirements. Cite the new tests, observed checks and any approved deviations in the relevant completion records. Preserve business outcomes and isolation guarantees even when the implementation and test helpers change.

| Historical requirement | Phase 3 sections | Evidence to retain |
| --- | --- | --- |
| [Phase 1, Steps 1–12](../step-1-tenant-infrastructure/implementation.md) | 3.1–3.11, 3.14, 3.21 | Fresh volumes, domain and real asset routing, restricted databases, storage/session isolation, restart and pending work recovery |
| [Phase 2, Steps 01–06](../step-2-core-foundation-and-access-management/implementation.md#step-01--establish-the-package-loader) | 3.3, 3.21 | One mandatory Core, explicit registration, no duplicate discovery, separate test scopes |
| Phase 2, Steps 07–14 | 3.13, 3.20 | Configurable languages, fallback, RTL, session selection and cleanup |
| Phase 2, Steps 15–28 | 3.3–3.9 | Separate migration history, routing, storage, commands, jobs, concurrent provisioning and recovery |
| Phase 2, Steps 29–44 | 3.2, 3.4–3.9 | Two distinct PostgreSQL instances, explicit placement, unavailable secondary without fallback, reused processes |
| Phase 2, Steps 45–52 | 3.10–3.13 | Independent accounts, equal identifiers, authenticated and guest sessions, signed updates and self-service preferences |
| [Phase 2, Steps 53–58](../step-2-core-foundation-and-access-management/implementation.md#step-58-completion-record) | 3.12, 3.14 | Legacy grants, immediate revocation, direct action denial, bootstrap safety and concurrent administrator protection |
| [Unbuilt Steps 59–62](../step-2-core-foundation-and-access-management/implementation.md#step-59--record-scoped-core-audit-history) | 3.15–3.16 | Local audit atomicity, correlation across stores and independent tenant holds |
| Unbuilt Steps 63–70 | 3.17–3.18 | Held onboarding, recovery, explicit adoption, suspension, session invalidation and transfer |
| Unbuilt Steps 71–80 | 3.19–3.20 | Authorized administration, three validated settings, visible isolation and language precedence |
| Unbuilt Steps 81–84 | 3.21 | Fresh and upgrade journeys, recovery and integration evidence before handoff |

## Definition of done

- The developer accepts the independent walkthrough and can locate, diagnose and modify a critical operation without AI. Document one example with its expected data flow and actual evidence.
- No runtime path depends on Stancl Tenancy, Spatie Laravel Permission, Nwidart, global tenant switching or the former Core. Business checks remain visible outside Filament and Livewire.
- All pairs have reviewed diffs and passing evidence. The compatibility comparison covers behavioral regressions, preserved data and explained performance differences. Both supported upgrade paths and fresh installation are repeatable in disposable projects.
- The reference material is preserved. The rewrite’s map, operator procedures, architecture and progress agree with that checkout. Record limitations and the exact handoff to [Phase 4](../../CrownFalcon%20Development%20Roadmap.md#resource-registration-and-lifecycle-ownership). Optional activation and production automation have no implementation status here.
