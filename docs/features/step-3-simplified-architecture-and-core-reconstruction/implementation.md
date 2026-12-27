# Simplified Architecture and Core Reconstruction — Detailed Implementation Plan

## Status and purpose

**Phase 3 · Approved roadmap · No implementation started.** The first pending step is [Step 01](#step-01--establish-the-rewrite-baseline). Prepare the [rewrite checkout and manual reference copy](README.md#before-step-01) first. This plan is authored on the original branch. It does not constitute a branch transfer, a clean installation or a passing check.

[Decisions](decisions.md) · [Phase index and design rules](README.md) · [Roadmap](../../CrownFalcon%20Development%20Roadmap.md) · [Business requirements](../../Business%20Operating%20System%20Spec.md) · [Workflow](../../my%20ai%20assisted%20workflow.md)

## How to use this plan

Sections 3.1–3.21 implement the approved roadmap in order. Phase 3 has **48 steps with integrated testing**. Use the tracker as the status and evidence index. The detailed steps specify the work and acceptance checks. Steps 01–30 reconstruct and verify the foundation. Steps 31–48 address outstanding requirements and final integration. See the [historical mapping](#historical-coverage-and-evidence) before consulting older files.

Apply the [approved decisions](decisions.md) over older instructions. Each section discussion owns its numbered steps. Use a fresh main discussion for each step and one temporary conversation branch per checkpoint. All use the same development branch. Standalone guides are optional.

- **Before the step.** Plan only its checkpoints here when authorized, after checking the current checkout and any required handoff inventories. Record each checkpoint’s objective, entry point, scope, acceptance checks and evidence. Assign one at a time with an index tree baseline. Plan batches only in the temporary discussion.
- **Before design or implementation.** Apply [Decision 02](decisions.md#02--aureus-erp--mandatory-architectural-reference), including tests, infrastructure and corrections. Supply verified Aureus source and documentation references, choices and plugin portability impact. Report gaps and explain deviations. Choose the simplest explicit operation with no reliance on global state.
- **After each batch.** The assistant simplifies the change, adds and runs focused tests, updates the map and relevant docs, then shows the non-test changes and a concise result. The developer reviews behavior and implementation. Confirmation permits staging the batch and its verified tests together. Apply the same process to corrections.
- **At each checkpoint.** The assistant adds and runs broader integration, failure and regression tests across the batches. Hand off the original tree and evidence. The main discussion independently reviews all staged changes, including tests, plus remaining edits, callers and map.
- **At each step.** The assistant owns test design, execution and review. Match every requirement, changed decision, failure path, immediate check and required coverage item below to evidence. Fill every test gap before acceptance. Include observable outcomes in the owning scope and unchanged state in other scopes. Never ask the developer to review tests. A missing or skipped required check blocks completion.
- **Verification.** Follow the [verification rules](../../my%20ai%20assisted%20workflow.md#7-verification-and-completion). Run the narrow suite, then the full applicable serial suite with zero skipped required cases. Include PHP lint and Pint for PHP changes, asset builds for UI work, whitespace and map validation. Report commands, outcomes, test and assertion counts, skipped checks, observed versus reported evidence and cleanup. Database, queue, cache, storage isolation and tenant checks require a uniquely named guarded disposable project. Before that exists, use database-free checks only.
- **Review.** Have the developer trace one concrete input through callers, decisions, queries, writes, rollback and cleanup. Record where a failure would be diagnosed and a change made. Check Aureus alignment and reject hidden state dependencies or speculative layers. If the execution path cannot be explained, simplify before proceeding. No fixed file count. New scope requires an approved step before it starts.
- **Acceptance and history.** The section discussion accepts the step after all its checkpoints pass. With explicit authorization commit the accepted step once before the next step. The phase discussion accepts each section and the developer accepts the phase. Use an authorized annotated tag for each accepted section and phase. Follow the [Git rules](decisions.md#4-single-branch-development-and-git-ownership).
- **Tracking.** When authorized, update the numbered row and link its dated completion record in this file. Keep the README and current pointer aligned. A generated guide or a historical test report closes no step. Never infer that work from a later commit exists in the rewrite.

## Progress tracker

| Step | Output | Status | Evidence |
| --- | --- | --- | --- |
| 01 | [Establish the rewrite baseline](#step-01--establish-the-rewrite-baseline) | Current, awaiting checkout | Pending |
| 02 | [Remove obsolete package integrations](#step-02--remove-obsolete-package-integrations) | Not started | Pending |
| 03 | [Build a disposable test environment](#step-03--build-a-disposable-test-environment) | Not started | Pending |
| 04 | [Add the second database server](#step-04--add-the-second-database-server) | Not started | Pending |
| 05 | [Register mandatory Core](#step-05--register-mandatory-core) | Not started | Pending |
| 06 | [Separate Core resources and migration scopes](#step-06--separate-core-resources-and-migration-scopes) | Not started | Pending |
| 07 | [Define the central tenant registry](#step-07--define-the-central-tenant-registry) | Not started | Pending |
| 08 | [Open and release explicit tenant connections](#step-08--open-and-release-explicit-tenant-connections) | Not started | Pending |
| 09 | [Provision restricted database resources](#step-09--provision-restricted-database-resources) | Not started | Pending |
| 10 | [Serialize registration and retries](#step-10--serialize-registration-and-retries) | Not started | Pending |
| 11 | [Run explicit tenant migrations](#step-11--run-explicit-tenant-migrations) | Not started | Pending |
| 12 | [Implement tenant maintenance commands](#step-12--implement-tenant-maintenance-commands) | Not started | Pending |
| 13 | [Route verified hosts](#step-13--route-verified-hosts) | Not started | Pending |
| 14 | [Bind requests to explicit storage](#step-14--bind-requests-to-explicit-storage) | Not started | Pending |
| 15 | [Separate session ownership](#step-15--separate-session-ownership) | Not started | Pending |
| 16 | [Scope cache entries and locks](#step-16--scope-cache-entries-and-locks) | Not started | Pending |
| 17 | [Isolate private storage](#step-17--isolate-private-storage) | Not started | Pending |
| 18 | [Define central and tenant job execution](#step-18--define-central-and-tenant-job-execution) | Not started | Pending |
| 19 | [Handle retries and process reuse](#step-19--handle-retries-and-process-reuse) | Not started | Pending |
| 20 | [Establish local user storage](#step-20--establish-local-user-storage) | Not started | Pending |
| 21 | [Authenticate explicit local identities](#step-21--authenticate-explicit-local-identities) | Not started | Pending |
| 22 | [Connect the two panels](#step-22--connect-the-two-panels) | Not started | Pending |
| 23 | [Secure shared Livewire updates](#step-23--secure-shared-livewire-updates) | Not started | Pending |
| 24 | [Store scoped grants and the Core catalogue](#step-24--store-scoped-grants-and-the-core-catalogue) | Not started | Pending |
| 25 | [Enforce explicit decisions and panel admission](#step-25--enforce-explicit-decisions-and-panel-admission) | Not started | Pending |
| 26 | [Serialize access mutations](#step-26--serialize-access-mutations) | Not started | Pending |
| 27 | [Bootstrap a selected administrator](#step-27--bootstrap-a-selected-administrator) | Not started | Pending |
| 28 | [Register supported locales and translations](#step-28--register-supported-locales-and-translations) | Not started | Pending |
| 29 | [Resolve and save language preferences](#step-29--resolve-and-save-language-preferences) | Not started | Pending |
| 30 | [Reconcile the reconstructed foundation](#step-30--reconcile-the-reconstructed-foundation) | Not started | Pending |
| 31 | [Record local audit events](#step-31--record-local-audit-events) | Not started | Pending |
| 32 | [Correlate cross-database operations](#step-32--correlate-cross-database-operations) | Not started | Pending |
| 33 | [Enforce independent tenant holds](#step-33--enforce-independent-tenant-holds) | Not started | Pending |
| 34 | [Block and restore tenant access through Artisan](#step-34--block-and-restore-tenant-access-through-artisan) | Not started | Pending |
| 35 | [Register owner and creator](#step-35--register-owner-and-creator) | Not started | Pending |
| 36 | [Provision or adopt the local owner](#step-36--provision-or-adopt-the-local-owner) | Not started | Pending |
| 37 | [Complete operator onboarding](#step-37--complete-operator-onboarding) | Not started | Pending |
| 38 | [Suspend and restore local accounts](#step-38--suspend-and-restore-local-accounts) | Not started | Pending |
| 39 | [Recover one account through Artisan](#step-39--recover-one-account-through-artisan) | Not started | Pending |
| 40 | [Transfer tenant ownership](#step-40--transfer-tenant-ownership) | Not started | Pending |
| 41 | [Manage platform users](#step-41--manage-platform-users) | Not started | Pending |
| 42 | [Manage tenant users](#step-42--manage-tenant-users) | Not started | Pending |
| 43 | [Manage roles and catalogue grants](#step-43--manage-roles-and-catalogue-grants) | Not started | Pending |
| 44 | [Persist and resolve scope defaults](#step-44--persist-and-resolve-scope-defaults) | Not started | Pending |
| 45 | [Apply and administer settings](#step-45--apply-and-administer-settings) | Not started | Pending |
| 46 | [Complete fresh installation](#step-46--complete-fresh-installation) | Not started | Pending |
| 47 | [Rehearse legacy upgrades](#step-47--rehearse-legacy-upgrades) | Not started | Pending |
| 48 | [Close Core integration gaps](#step-48--close-core-integration-gaps) | Not started | Pending |

## 3.1 — Simplified foundation

The developer prepares the checkout and manually copies both reference trees before Step 01. Until 3.2, use static, dependency, boot and database-free checks. No provisioning, migration or live data probes. Confirm the dependency-change scope before Step 02. Do not run install hooks that touch databases during baseline checks.

### Step 01 — Establish the rewrite baseline

**Work.** Confirm the checkout descends from `7be1278`. Verify the developer’s manual copy of `docs/` and `implementations/` against the supplied source revision or original checkout, including nested paths. Report missing, conflicting and base-only files without overwriting anything. Align the target’s Boost project guideline and both agent files with the transferred decisions, shared workflow and applicable target rules. Check the [workflow skills](../../CrownFalcon%20Workflow%20Skills.md) against the handoff inventory. Build its navigation map from the actual tree including installed skills. Record old migration identities, historical formats and behaviors to retain.

**Immediate verification.** Compare both inventories and their content before editing active records. Verify the base application, approved Phase 3 plan and decisions, historical guides, current pointer and unique map paths. Check that agent instructions agree on direct implementation, batch approval, Git ownership, assistant-owned testing, mandatory Aureus research and explicit state. Confirm no application code was imported with the documents.

**Required coverage.** Automate validation of unique map keys, existing paths and declaration metadata plus the project’s active documentation links. Exercise missing paths and malformed entries. Verify the copied archive once against its source without coupling future tests to a second checkout or freezing active plans.

### Step 02 — Remove obsolete package integrations

**Work.** Remove direct dependencies on Stancl Tenancy, Spatie Laravel Permission and Nwidart Laravel Modules with their provider registrations, traits, generated configuration, stubs and runtime hooks. Retain schema history for upgrades. Keep the platform host and Filament login route, with protected access closed until its replacement is ready. Preserve Boost, Laravel, Filament, Livewire and Pest.

**Immediate verification.** Validate Composer files and lock diff. From a clean dependency install, boot Artisan, list routes and build assets. Confirm no application reference resolves removed APIs and no tenant endpoint opens accidentally.

**Required coverage.** Check provider boot, route caching and the platform-only boundary without an external database. Assert removed dependencies stay absent and boot never tries to open a tenant connection. Test the host boundary in a database-free request. Step 03 verifies it through real Nginx once the isolated stack exists.

## 3.2 — Isolated development and testing

Recover the safety properties of the previous stack. Keep development resources separate from every verification run.

### Step 03 — Build a disposable test environment

**Work.** Provide independent test Compose projects with copied source, PHP, Nginx, PostgreSQL, pgvector and Redis. Guard environment, hosts, database names, volumes and credentials before application boot. Support fresh startup, source refresh and cleanup on failure. Keep worker services disabled until queues exist.

**Immediate verification.** Show a rejected unsafe configuration before any database write. Bring up a uniquely named test project, verify the guard and shared assets, then remove only that project’s resources.

**Required coverage.** Prove unsafe targets fail closed, including stale copied source and cached deployment configuration. Repeat Step 02’s platform-only and denied-tenant cases through real Nginx. Verify a clean HTTP request, persistence through container recreation, and cleanup after failure. Check that development resources remain untouched.

### Step 04 — Add the second database server

**Work.** Give the disposable stack a second independent PostgreSQL instance with separate storage and credentials. Add guarded test support for selecting either server, pausing one, collecting redacted evidence and restoring it.

**Immediate verification.** Compare server identities, demonstrate independent data and stop only the secondary. Confirm primary health and restore both before teardown.

**Required coverage.** Reject aliased servers, wrong credentials and unsafe cleanup targets. Prove an outage cannot redirect writes, and failed setup cannot drop pre-existing objects. Run these checks in a fresh project.

## 3.3 — Core package structure

Keep one mandatory package. The host application wires it explicitly. Package loading stays independent of any optional module state.

### Step 05 — Register mandatory Core

**Work.** Establish `plugins/islamdev/core/`, the `IslamDev\Core` namespace, explicit Composer autoloading and one Laravel provider registration. Keep feature code and feature tests together. Wire Pest discovery, shared helpers and a guarded test bootstrap. Preserve a separate root infrastructure suite.

**Immediate verification.** Show one provider registration, a clean boot with no optional tables, correct autoload paths and separate test discovery. Rebuild cached configuration and routes.

**Required coverage.** Use a minimal fixture to verify registration exactly once, correct package resolution, separation of root and package tests, and Core boot with empty application tables and no optional modules.

### Step 06 — Separate Core resources and migration scopes

**Work.** Declare routes, commands, views and translations explicitly. Keep panel registration separate. Establish central and tenant migration directories, preserve applicable base migration names and record the historical migration mapping. Central discovery excludes tenant paths. Expose one Core-only list for tenant work.

**Immediate verification.** List registrations and compare cached and uncached routes. Inspect central migration status on disposable central storage. Confirm there are no tenant files in that list.

**Required coverage.** Verify each declaration loads once, central setup cannot apply a tenant sentinel migration, tenant paths exclude central files, and duplicate or unknown paths fail. Verify the same route names on both host boundaries.

## 3.4 — Explicit database infrastructure

The configured default stays central for the lifetime of every process. Only the owner of a tenant connection may release it.

### Step 07 — Define the central tenant registry

**Work.** Implement stable server identifiers, immutable explicit tenant placement, unique normalized domain and tenant keys, and separate provisioning and restricted runtime credentials. Define protected storage and redaction. Map legacy placements only through a verified historical primary. Do not move databases.

**Immediate verification.** Use a fresh registry and a disposable primary-only fixture. Confirm explicit placement, reject unknown IDs and attempted reassignment, and inspect sanitized diagnostics.

**Required coverage.** Exercise duplicate labels, reserved domains, placement backfill, repeat upgrades, conflicting assignments and missing configuration. Verify credentials never appear in serialized records or public failures.

### Step 08 — Open and release explicit tenant connections

**Work.** Resolve a registered tenant by trusted key in central storage. Open its selected database using the restricted login. Pass the verified tenant identity and connection together to the operation. Release resources in a visible cleanup path, including partial connection failures. Never mutate the global default or use an ambient tenant singleton.

**Immediate verification.** Use isolated server fixtures to read different markers from A, B and central. Force B offline and then read A. Verify the default stayed central even inside the operation.

**Required coverage.** Exercise central → A → B → central in one process with matching record IDs. Reject mismatched tenant and connection, missing database, invalid login, unknown placement and unreachable server. Verify no fallback, leaked handle or reused credentials.

## 3.5 — Tenant registration and provisioning

Prepare physical resources before the full migration runner exists. Keep incomplete registrations inaccessible. Use real PostgreSQL roles and independent connections in the disposable stack.

### Step 09 — Provision restricted database resources

**Work.** Create an application-owned operation for explicit server selection, validated labels, generated safe identifiers, restricted login, separate database and pgvector. Track which resources this attempt owns, including work outside transactions. Keep privileged credentials outside runtime connections.

**Immediate verification.** Provision on each server. Verify extension availability and permissions with the restricted login. Simulate failure after login creation and inspect only the attempt’s cleanup.

**Required coverage.** Prove resource placement and denial of cross-database and administrative access. Inject failures after each creation boundary, verify redaction and ensure pre-existing databases and logins survive.

### Step 10 — Serialize registration and retries

**Work.** Coordinate provisioning by normalized label before registry creation. Bind retries to the original tenant and server. Reserve domains safely, distinguish recoverable progress from conflicts and report incomplete setup without publishing an unready tenant. Expose a thin local/testing-only Artisan caller.

**Immediate verification.** Repeat a request, race two requests for one label and retry with a conflicting server. Verify a single reservation and no automatic adoption. Confirm non-local command denial.

**Required coverage.** Run the operation and command independently. Use competing processes, interrupted attempts and cleanup failures. Assert stable identities, no leaked secrets, no takeover, no duplicate resources and no premature readiness.

## 3.6 — Tenant migrations and maintenance

Provisioning, maintenance and pending checks must share one policy for eligible tenant paths. Preserve historical migration identities and queued work.

### Step 11 — Run explicit tenant migrations

**Work.** Execute only eligible migrations on a supplied tenant connection. Keep history local and reject scope mismatches. Integrate the runner and pending check into provisioning. Publish a local fixture only after successful checks. Leave operator onboarding able to require a hold from registration.

**Immediate verification.** Apply on A, inspect B and central, repeat on A, then finish a previously interrupted provision. Compare pending status and migration history before and after.

**Required coverage.** Cover fresh and legacy histories, failed and retried migrations, wrong connections, identical file names across scopes, and agreement between execution and health checks. Verify provisioning never declares an incomplete schema ready.

### Step 12 — Implement tenant maintenance commands

**Work.** Provide explicit selected-tenant and deliberate all-tenant migration, status and controlled rollback operations. Preserve historical local/testing rebuild capability only behind isolated destructive safeguards. Resolve each assignment afresh, report failures by tenant and release each connection.

**Immediate verification.** Run a selected upgrade, a disposable rollback and a mixed-server batch with an outage. Inspect exit status, per-tenant results and untouched scopes.

**Required coverage.** Reject empty, conflicting, invalid and unsafe targets. Verify rollback stays local, partial outages are reported, existing rows survive normal upgrades, and a later healthy run converges without rerunning completed work.

## 3.7 — HTTP tenant resolution

Resolve identity once at the trusted boundary. Application methods receive the verified result explicitly.

### Step 13 — Route verified hosts

**Work.** Validate platform, wildcard subdomains, reserved names and proxy assumptions. Resolve tenant hosts centrally, reject unknown or incomplete registrations and keep shared assets reachable. Keep platform routes off tenant hosts and tenant routes off the platform host.

**Immediate verification.** Exercise valid and invalid hosts through real Nginx with cached and uncached routes. Demonstrate rejection before opening a tenant database.

**Required coverage.** Cover spoofed forwarded hosts, nested or malformed labels, unknown tenants, reserved names, conflicting routes and shared assets. Prove request parameters cannot retarget a resolved host.

### Step 14 — Bind requests to explicit storage

**Work.** Pass the verified identity and connection into a tenant operation. Separate central-only routes from tenant work. Keep the central decision point available for later holds. Return a controlled failure on an outage and clean up after handler exceptions and early returns.

**Immediate verification.** Read distinct markers in successive requests to A, B and platform. Interrupt a request to B and verify the next platform request uses only central storage.

**Required coverage.** Use one application process for alternating hosts, identical primary keys, unknown placement, offline secondary, exception and recovery. Verify no fallback, cross-host reads, retained tenant or credentials in responses.

## 3.8 — Sessions, cache and files

Resource identifiers belong to a verified platform or tenant scope. Shared keys and reused processes must be safe.

### Step 15 — Separate session ownership

**Work.** Resolve the host before opening a session. Isolate Redis keys, use host-only cookies and validate session ownership on every request. Retain session rotation, expiry and CSRF protection without process-wide configuration switches.

**Immediate verification.** Seed identical session IDs with distinct values on three hosts. Replay a cookie and a foreign owner marker. Confirm only the issuing scope can recover state.

**Required coverage.** Verify absent, expired, malformed, replayed and deliberately misowned sessions. Exercise real cookie attributes, CSRF rejection and exception cleanup. Prove no platform or sibling session is overwritten.

### Step 16 — Scope cache entries and locks

**Work.** Derive explicit cache and lock namespaces from stable tenant identity or the platform scope. Pass scoped storage to consumers. Confine invalidation and ownership-sensitive lock release. Keep authorization reads uncached.

**Immediate verification.** Write one logical key and acquire the same named lock in three scopes. Invalidate or release only A. Verify central and B remain intact.

**Required coverage.** Use real Redis to verify collisions, expiry, contention, wrong-owner release and recovery from exceptions. Include a reused process and an unavailable cache. Check no broad flush reaches unrelated data.

### Step 17 — Isolate private storage

**Work.** Resolve private paths from trusted scope and storage configuration. Keep writes, reads, listing and deletion inside that root. Validate relative paths and authorize later downloads at their entry points.

**Immediate verification.** Store different content at the same relative path in A, B and central. Delete A’s copy, reject traversal and check Nginx cannot serve private files.

**Required coverage.** Exercise relative and absolute path escapes, links outside the root, matching names, unauthorized access and failed writes. Confirm cleanup is confined to owned temporary resources.

## 3.9 — Queues, workers and scheduling

Keep queue transport, failed-job history and job execution scope distinct. Pass identifiers, never live database connections or secrets.

### Step 18 — Define central and tenant job execution

**Work.** Wire separate queue responsibilities and real worker services. Declare central work explicitly. For tenant work, carry a stable tenant identifier, validate it against the intended queue, look up the current assignment and pass an explicit connection to the handler. Keep operational failure records central.

**Immediate verification.** Dispatch one central job and one per server. Inspect sanitized payloads and database markers. Reject missing or conflicting identity before application work.

**Required coverage.** Run real Redis workers. Verify tenant and central routing, malformed payload rejection, stable placement, equal business IDs and absence of credentials or serialized tenant models. Confirm jobs survive worker and container recreation.

### Step 19 — Handle retries and process reuse

**Work.** Define idempotent execution, retry limits, terminal failures and guaranteed cleanup. Establish a simple explicit central or per-tenant scheduled invocation with overlap control. Avoid a generic plugin scheduler. Keep unavailable tenants from contaminating subsequent attempts.

**Immediate verification.** Process A, failed B, central, recovered B and A in one worker. Invoke scheduled work twice with contention. Inspect connection, storage and failure state after each attempt.

**Required coverage.** Prove one long-lived worker handles retries, exceptions, invalid tenants and server outages without residual context. Exercise overlapping scheduled runs, individual tenant failures, pending work after restart and bounded cleanup.

## 3.10 — Platform and tenant authentication

Use the verified host and storage before credential lookup. Identical IDs and emails confer no shared identity.

### Step 20 — Establish local user storage

**Work.** Keep one Core user representation with independent central and tenant records. Bind every lookup and write to the supplied database. Establish user migrations, compatible central records, hashed credentials and local references. Provide a controlled way to create the initial unprivileged platform account with no credentials in command arguments, logs or results. Administrator bootstrap remains separate. Keep queue, cache and session infrastructure out of tenant user migrations.

**Immediate verification.** Apply fresh and upgrade paths on both servers. Insert matching IDs and emails with different attributes. Read them explicitly and confirm a missing tenant user cannot resolve centrally.

**Required coverage.** Verify schema compatibility, preserved hashes, independent uniqueness and local foreign keys. Reject wrong-scope lookups and stale identity reuse. Check migrations do not duplicate shared infrastructure tables.

### Step 21 — Authenticate explicit local identities

**Work.** Use `web` for platform and `tenant` for workspace. Verify credentials, restore sessions, handle remember tokens, rotate session IDs on login and invalidate the owning session on logout. Bind the authenticated identity to its verified scope and preserve Laravel credential protections.

**Immediate verification.** Sign in independently with matching identifiers and different credentials. Attempt cross-host restoration and log out of one scope. Inspect retained access in the others.

**Required coverage.** Exercise valid and invalid credentials, token rotation, replay, independent logout and forced failures. Alternate hosts in one process. Verify credential updates and remember-token writes touch only the selected account.

## 3.11 — Filament and Livewire integration

Keep UI adapters thin. Deny protected access by default until the permission checks in 3.12 are wired. Do not introduce a temporary allow-all rule.

### Step 22 — Connect the two panels

**Work.** Register the platform panel at `/admin` and tenant panel at `/workspace` with distinct hosts, guards and login/logout handlers. Keep shared assets and route caches stable. Forward the authenticated scope explicitly to operations. Preserve the restricted admission boundary.

**Immediate verification.** Visit both login pages and wrong-host paths. Inspect route names, guard selection and guest redirects before and after route caching. Confirm protected content is closed.

**Required coverage.** Verify real Nginx assets, host restrictions, guest access, credential validation, logout and cached registration without tenant-specific boot state. Verify no protected page opens without a grant.

### Step 23 — Secure shared Livewire updates

**Work.** Re-establish host, session and guard on every update. Bind signed component state to its original scope and verify ownership before invoking actions. Reject mismatched, missing or stale state. Keep public login and shared scripts operational.

**Immediate verification.** Submit valid login updates, then replay signed state on another host and alter the target identifier. Verify rejection before mutation.

**Required coverage.** Use actual signed snapshots and browser-equivalent requests across platform and both tenants. Cover missing ownership, tampering, component replay, expired sessions, direct calls and a later healthy request. Revisit protected actions after admission is connected.

## 3.12 — Explicit roles and permissions

Use application-owned storage and ordinary PHP decisions. Preserve the meaning of historic direct and role grants without importing the old permission engine.

### Step 24 — Store scoped grants and the Core catalogue

**Work.** Define local roles, permissions, assignments and a repeatable catalogue initializer on explicit connections. Preserve existing access data using verified legacy mappings, including historical user discriminators. Keep new users unprivileged. Never create an administrator by default.

**Immediate verification.** Initialize twice in three scopes, including a historical grant fixture. Compare row counts and effective permissions. Reject wrong-scope and wrong-guard inputs.

**Required coverage.** Verify all seven names, unique assignments, role and direct grant combinations, old pivot mapping, local constraints and safe reruns. Conflicting or ambiguous mappings must fail without silently elevating accounts.

### Step 25 — Enforce explicit decisions and panel admission

**Work.** Read effective grants from the owning database. Implement user, role and settings decisions through direct calls. Require panel permission and the specific operation permission. Recheck protected HTTP and Livewire actions. Separate self-service preferences from scope administration.

**Immediate verification.** Grant panel access on A only and compare both other hosts. Revoke it during a session and attempt the next protected request and a direct component action.

**Required coverage.** Exercise direct decisions, real panel sign-in, denial after revocation and a reused worker. Cover matching identities, generic ability name collisions, mere navigation visibility and own-scope restrictions. Verify no cache flush or restart is required.

### Step 26 — Serialize access mutations

**Work.** Resolve the actor and affected records locally inside the transaction. Apply self-escalation restrictions, prevent changes to the reserved administrator role and protect roles held by the actor. Serialize conflicting account, role and grant changes and verify a usable administrator remains before commit.

**Immediate verification.** Use isolated fixtures to perform a permitted change and force a last-administrator failure. Verify rollback and absence of partial grants. Inspect the operation from lock acquisition through cleanup.

**Required coverage.** Exercise self-grants, self-removal, indirect escalation, deletion, role edits, direct and inherited revocation. Race conflicting writes from independent database sessions and verify a usable administrator survives. Verify other tenants proceed independently.

### Step 27 — Bootstrap a selected administrator

**Work.** Expose a trusted operator command and reusable operation requiring an explicit platform or registered tenant target and an existing local user. Reconcile the reserved role and catalogue under the same lock. Reject ambiguous legacy collisions, preserve credentials and restore caller resources on every exit.

**Immediate verification.** Bootstrap central and one tenant separately, interrupt and repeat. Check seven role grants, single assignment, correct panel entry and missing-user rejection without account creation.

**Required coverage.** Verify explicit confirmation, invalid targets, absent users, partial grants, concurrent retries, stale callers and wrong-scope records. Exercise command and service on both servers. Verify no implicit login, unrelated change or unauthorized repair.

## 3.13 — Localization

Retain the behavior of the historical localization work. Keep application defaults distinct from user preferences and later scope settings.

### Step 28 — Register supported locales and translations

**Work.** Define the deployment registry with label, native name, optional flag and explicit direction. Ship Arabic and English Core catalogues. Validate enabled, default and fallback locales. Use named package keys and reusable display helpers for direction, numbers and Gregorian dates.

**Immediate verification.** Switch the configured default, add a third locale without code changes, exercise fallback and inspect panel direction and formatted values. Verify invalid deployment configuration fails clearly.

**Required coverage.** Cover missing keys, unknown locales, malformed registry entries, RTL and LTR, fallback labels and date and number formatting. Verify stored timestamps and application timezone do not change.

### Step 29 — Resolve and save language preferences

**Work.** Read the supported query value, owning session, verified user preference and application default at the boundary. Pass these values explicitly to resolve the locale in that order. Persist a query choice only in the owning session. Add the language selector and authorized self-service save with owner recheck. Restore presentation state after HTTP and queue execution, including exceptions.

**Immediate verification.** Follow a selector link through login. Save a local preference and compare session and database values. Revoke access before a second save and verify denial. Alternate users in one worker.

**Required coverage.** Cover guest and signed-in precedence, unsupported choices, disabled legacy values, session ownership, direct saves under another identity and scope replay. Verify worker restoration and translated panel feedback. Reserve scope defaults for 3.20.

## 3.14 — Historical compatibility checkpoint

Stop before new product capabilities. Compare the reconstructed behavior against Phase 1 and Phase 2 Steps 01–58. Historical passing results cannot close this step.

### Step 30 — Reconcile the reconstructed foundation

**Work.** Build a requirement-to-evidence comparison from the historical suites. Classify each case as retained, reproduced, replaced with a behavioral check, or explicitly unresolved. Close identified compatibility gaps only. Compare provisioning time, representative request queries and worker cleanup against repeatable measurements under comparable conditions.

**Immediate verification.** Walk through fresh setup, a legacy upgrade fixture, tenant switching, login, role revocation and an outage. Record the comparison method, missing evidence, observed differences and developer’s independent trace. Do not treat raw test counts as parity.

**Required coverage.** Run isolated fresh and upgrade regressions with real Nginx, Redis, two servers and a reused worker. Cross-check the evidence matrix, resolve unexplained regressions, and require the developer to trace and diagnose a failure independently. Keep 3.15 blocked until accepted.

## 3.15 — Scoped audit history

Begin the requirements previously planned in historical Steps 59–84. These capabilities have no historical completion evidence.

### Step 31 — Record local audit events

**Work.** Add append-only storage in each owning database. Write action, scoped actor, scoped target, timestamp, safe change details and stable operation identity with the local mutation. Explicitly distinguish trusted operator provenance from local account identity. Instrument existing security writes and bootstrap.

**Immediate verification.** Apply migrations to old and fresh scopes. Perform a role change and force an audit write failure. Confirm local atomicity, no cross-database foreign keys, and no credential material in events.

**Required coverage.** Check actor attribution across matching IDs, append-only behavior, redaction and rollback. Retry and race the same operation. Confirm one success event per operation and affected scope, without conflating distinct actions.

### Step 32 — Correlate cross-database operations

**Work.** Use the existing operator bootstrap targeting a tenant as the first consumer. Carry explicit actor provenance and a stable operation identifier across scopes. Persist enough local progress for callers to distinguish completed, incomplete and conflicting requests. Reconcile required events before reporting success. Keep each database commit independent.

**Immediate verification.** Interrupt the operator bootstrap between the tenant grant and central confirmation. Verify incomplete status, then resume without duplicating the completed local write. Reject changed inputs under an existing identifier.

**Required coverage.** Exercise failures before and after each local commit and lost responses. Confirm stable correlation, explicit platform actor provenance on tenant events and no false success or duplicate mutations.

## 3.16 — Tenant access controls

These checks run centrally after verified host resolution and before tenant storage access, including shared Livewire updates.

### Step 33 — Enforce independent tenant holds

**Work.** Add central onboarding and operator holds. Existing tenants retain access on upgrade. Apply one explicit admission decision to all tenant application entry points before tenant database work. Leave authorized platform maintenance available and deny access if eligibility cannot be established.

**Immediate verification.** Activate both holds in a fixture. Release one, replay an existing session and confirm denial without a tenant connection. Release the second and confirm access resumes.

**Required coverage.** Cover login, protected pages, direct endpoints, component updates, existing sessions, central registry failure and unaffected platform maintenance. Prove denial precedes tenant SQL and does not affect another tenant.

### Step 34 — Block and restore tenant access through Artisan

**Work.** Require authorized actor, target tenant and reason. Serialize and audit changes to the operator hold only. Protect newer decisions from stale retries. Keep onboarding release private to its owning flow.

**Immediate verification.** Block, restore and replay the old block. Verify the resulting state, central audit and unrelated onboarding hold. Reject unauthorized or incomplete commands.

**Required coverage.** Exercise both operations and command entry points with conflicting attempts, duplicate requests, a held tenant and central audit failure. Verify effective access returns only after every hold clears.

## 3.17 — Tenant ownership and onboarding

Provide operator-driven setup. Phase 5 owns automatic production orchestration, credential invitations, module initialization and production readiness.

### Step 35 — Register owner and creator

**Work.** Add distinct central references to platform owner and initiating account. Protect linked records from deletion. Bind requests to actor, tenant, owner and placement. Integrate the onboarding hold atomically with new registration before any tenant request can enter. Leave legacy registrations unclaimed until explicit adoption.

**Immediate verification.** Compare authorized self-service attribution with an operator acting for a different owner. Attempt access during registration. Reject a mismatched retry without changing either database.

**Required coverage.** Verify fresh and legacy records, foreign keys, blocked orphaning, unauthorized delegation and concurrent attempts for different owners. Confirm no domain can serve a new tenant before its hold is effective.

### Step 36 — Provision or adopt the local owner

**Work.** Reuse provisioning and administrator bootstrap. Create the first independent tenant-local account on a new tenant. For adoption require the selected legacy tenant and account explicitly. Store the local ID with its tenant identity. Preserve credentials, grants and placement on retry and never infer adoption from email or ID.

**Immediate verification.** Create a first local administrator on one server and explicitly adopt an existing account on the other. Interrupt between user creation and grant. Confirm a retry resumes the same account and the tenant remains held.

**Required coverage.** Force failure after provisioning, account creation and assignment. Verify creator, owner, local identity, grants and credentials remain stable. Race competing claims and reject implicit matching, unrelated tenant accounts and partial completion.

### Step 37 — Complete operator onboarding

**Work.** Expose the reusable workflow through an authorized Artisan entry point with hidden initial credential input. Reconcile ownership, local administrator and required audit events. Report incomplete work safely. Allow the operator flow to release only its onboarding hold after confirmation. Keep setup and release distinct for later automation.

**Immediate verification.** Onboard one tenant per server. Interrupt and resume with the same operation ID. Confirm the intended owner can sign in when eligible and an independent operator hold remains effective.

**Required coverage.** Exercise command, service, adoption and recovery across outages and concurrent retries. Assert no credential exposure in arguments, logs, history, audit or results. Verify sign-in, single grants, correlated events and no release on incomplete work.

## 3.18 — Account lifecycle

Keep one local identity and authorization boundary for each operation. Preserve historical references and usable administration.

### Step 38 — Suspend and restore local accounts

**Work.** Add active-by-default state to both user schemas. Serialize authorized changes with role and permission writes. Exclude suspended users from usable administrators. Revoke existing sessions and remember tokens, reject suspended sign-in and recheck protected actions. Preserve credentials, roles and references. Audit both transitions.

**Immediate verification.** Suspend an account with two sessions. Check immediate denial in one and restore without touching the other. Confirm both old sessions remain invalid and a fresh sign-in succeeds.

**Required coverage.** Exercise central and both tenants, matching IDs, direct Livewire actions, remember tokens, legacy upgrades and fresh login after restore. Race suspension with role edits and account changes that threaten the last administrator.

### Step 39 — Recover one account through Artisan

**Work.** Require explicit authorized actor, local target and reason. Accept the replacement credential securely, hash it, revoke existing sign-in state and record a safe audit. Preserve suspension, holds, roles and owner. Permit authorized maintenance under a tenant hold. Reject stale recovery replays.

**Immediate verification.** Recover an account while its tenant is held. Check other accounts, tokens and hold state. After release verify only a new eligible login works. Replay an old recovery after a newer one.

**Required coverage.** Exercise service and command with invalid actors, wrong targets, outage, audit failure, suspension and overlapping retries. Verify old sessions cannot return and sensitive inputs never reach process arguments, logs, audit or output.

### Step 40 — Transfer tenant ownership

**Work.** Require an authorized operator, reason, tenant, expected owner, selected successor and explicit local account. Coordinate local active-administrator verification with competing access changes. Serialize and audit the central transfer. Preserve creator, holds and grants. Remove only the former owner’s ownership-derived authority.

**Immediate verification.** Transfer while a hold remains active. Compare local grants and central references. Replay the completed request and attempt a stale transfer. Verify pre-commit failure leaves ownership unchanged.

**Required coverage.** Exercise eligibility under holds, competing transfers, concurrent local suspension or grant removal, wrong-scope accounts and lost responses. Confirm one ownership transition, one matching success audit, retained creator and no implicit role revocation.

## 3.19 — Administration interfaces

Each panel is an adapter to authorized operations. Use localized labels, validation and feedback, including RTL. Validate on the server and enforce every direct action separately from navigation visibility.

### Step 41 — Manage platform users

**Work.** Provide central list, create and edit operations and panel forms, allowed role assignment, suspension and restoration. Validate local uniqueness and inputs. Protect ownership references. Keep recovery and owner transfer on their controlled operator paths.

**Immediate verification.** Use an authorized administrator and a restricted viewer. Verify a rejected direct write leaves no partial account, role or audit change. Check the tenant panels remain separate.

**Required coverage.** Exercise pages and direct actions as guest, viewer, manager and administrator. Include unauthorized fields, escalation, stale state, validation failures, linked owners and last-administrator protection. Confirm only central records change.

### Step 42 — Manage tenant users

**Work.** Reuse the forms where clear. Bind all lookups and writes to the verified workspace. Provide local list, creation, editing, permitted roles, suspension and restoration. Reject caller-supplied identifiers that attempt to retarget another database or server.

**Immediate verification.** Create and edit users with matching IDs in two tenants. Change access after rendering and retry a workspace action. Confirm denial and unaffected sibling and platform data.

**Required coverage.** Verify direct and rendered actions, role options, cross-host replay, holds, suspended actors, matching identities, authorization changes mid-session and isolated validation errors on both servers.

### Step 43 — Manage roles and catalogue grants

**Work.** Expose scoped role management in both panels. Allow only deployed permissions in the local catalogue. Protect reserved and actor-held roles, enforce serialized decisions and audit writes. Do not allow arbitrary permission creation or optional module management.

**Immediate verification.** Grant and revoke access through an ordinary role. Verify immediate effects on the next request and job. Attempt protected edits and a forged permission submission.

**Required coverage.** Verify direct actions, user assignment boundaries, concurrent role edits, rollback, stale snapshots and worker visibility. Exercise both languages, reserved grants and matching role names across databases.

## 3.20 — Core settings

Limit settings to administration display name, default locale and display timezone. Independent platform and tenant values live in their owning databases.

### Step 44 — Persist and resolve scope defaults

**Work.** Add local settings storage, explicit read and write decisions, audit and validation. Default to application name, enabled application locale and application timezone. Require a bounded nonblank name, enabled locale and valid timezone. Insert scope locale below saved user language. Before migration allow presentation defaults only.

**Immediate verification.** Give platform and A different settings and leave B unset. Check fallback and invalid input. Confirm query, session and user values still take precedence. Verify missing tables prevent writes.

**Required coverage.** Exercise fresh and upgraded stores, absent values, disabled locales, invalid timezones, permission failures, audit rollback and identical keys. Verify tenants never inherit platform customizations and old timestamps are unchanged.

### Step 45 — Apply and administer settings

**Work.** Add guarded pages to both panels. Apply branding, supported translations and Gregorian display timezone in the owning scope. Keep storage, schedules and application timezone unchanged. Release presentation state after every operation.

**Immediate verification.** Save different brands, locales and timezones. Compare displays of one timestamp in three scopes. Attempt a direct save after access is revoked.

**Required coverage.** Verify visible branding, direction, localized controls and dates, denied direct updates and cross-scope replay. Alternate scopes in one process and a reused worker after success and failure. Verify stored values and schedules remain stable.

## 3.21 — Core integration and verification

Complete fresh setup, supported migration and operator recovery before opening Phase 4. Keep historical applications out of the new runtime.

### Step 46 — Complete fresh installation

**Work.** Consolidate a repeatable fresh setup and operator recovery procedure. Verify root boot, central migrations, initial platform account and bootstrap, two-server onboarding, scoped administration, pending checks and independently usable workspaces. Fix only demonstrated integration gaps.

**Immediate verification.** Start with empty volumes, follow the procedure twice and recreate containers. Verify credentials, persistence, stable routes, pending work and zero unexpected migrations.

**Required coverage.** Exercise a clean deployment with real HTTP, authentication and worker processes. Verify primary and secondary onboarding and recovery after restart. Use a test-only contribution to prove explicit route, panel, translation and eligible migration registration once. Production paths remain Core-only.

### Step 47 — Rehearse legacy upgrades

**Work.** Provide a non-destructive upgrade and recovery procedure for the supported historical fixtures. Verify backups and restore on disposable data. Reconcile primary placement, migration names, local identities, legacy grants and queued work. Account explicitly for any incompatible payloads before switching runtimes. Stop on ambiguous ownership or data loss.

**Immediate verification.** Upgrade a pre-Core tenant and a Phase 2 installation through Step 58. Compare data, migration histories, effective grants and work inventories. Repeat safely, rehearse recovery and provision another tenant on the secondary.

**Required coverage.** Verify preservation, idempotency, failed and resumed upgrades, active-by-default existing accounts, operator bootstrap, explicit adoption and independent server maintenance. Ensure pending jobs are processed once or explicitly reconciled without loss. No destructive reset can count as an upgrade.

### Step 48 — Close Core integration gaps

**Work.** Reconcile the evidence matrix and operational procedures. Confirm the reproducible commands and status of the historical comparison against the preserved original checkout. Resolve demonstrated interactions among onboarding, access changes, recovery, settings, audit and outages. Update the actual checkout’s map and hand off stable registration, migration eligibility and job boundaries to Phase 4. Record the developer’s independent debugging exercise.

**Immediate verification.** Trace a real operation from entry to cleanup, diagnose a controlled failure, locate the change point and demonstrate a small behavior change in isolation. Review query and performance evidence. If no defect remains, record the review without manufacturing a refactor.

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
- Confirm each section has been accepted and its Aureus research, adaptations and plugin portability reviewed. Trace operations using explicit inputs, including successful and failed work in a reused process.
- No runtime path depends on Stancl Tenancy, Spatie Laravel Permission, Nwidart, global tenant switching or the former Core. Business checks remain visible outside Filament and Livewire.
- All 48 steps have reviewed diffs, passing evidence and no untested required behavior. The compatibility comparison covers behavioral regressions, preserved data and explained performance differences. Both supported upgrade paths and fresh installation are repeatable in disposable projects.
- The reference material is preserved. The rewrite’s map, operator procedures, architecture and progress agree with that checkout. Record limitations and the exact handoff to [Phase 4](../../CrownFalcon%20Development%20Roadmap.md#resource-registration-and-lifecycle-ownership). Optional activation and production automation have no implementation status here.
