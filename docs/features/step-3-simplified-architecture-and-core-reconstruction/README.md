# Simplified Architecture and Core Reconstruction

**Phase 3** is the approved successor to [Phase 1](../step-1-tenant-infrastructure/README.md) and [Phase 2](../step-2-core-foundation-and-access-management/README.md). The original implementation stops at [Phase 2 Step 58](../step-2-core-foundation-and-access-management/implementation.md#step-58-completion-record). Phase 3 rebuilds that behavior, then implements the remaining Core requirements once.

**Status.** Steps 01–07 complete (Step 04 merged into Step 03). See the [Step 07 evidence](implementation.md#step-07-completion-record). Next is [Step 08 — Open and release explicit tenant connections](implementation.md#step-08--open-and-release-explicit-tenant-connections). See the [progress tracker](implementation.md#progress-tracker).

The [approved decisions](decisions.md) supersede older instructions. Decision 01 governs planning, direct implementation, confirmation and review. Decision 02 requires Aureus ERP research before design and implementation. [Decision 03](decisions.md#03--feature-ownership-data-access-and-ui) defines feature ownership, explicit data access and the Livewire and free Flux UI direction. [Step 08](implementation.md#step-08--open-and-release-explicit-tenant-connections) must prove tenant isolation and evaluate a disposable Livewire screen. The previous login shell was removed after Step 07. Package changes require separate approval. Simplicity, explicit dependencies and independence from global state take priority over upstream conventions.

## Before Step 01

Use the simplified `main` (formerly `codex/simplified-architecture`), based on `7be1278484eabb1b7fd2b6d27d07f2feb1df0a8a` (`7be1278`). The original application is preserved on `archive/phase-2-main`. The inspected application snapshot was `1fb83d8`. The transfer at `6d57aaa` is recorded in Step 01. Preserve historical feature records in `docs/`. Never repeat the transfer or restore the retired manual guides.

The [nine workflow skills](../../CrownFalcon%20Workflow%20Skills.md) and updated workflow came later from `a413ddf`. When Step 01 is requested, verify the transfer revision against the original inventory separately from subsequent active documentation changes. Keep credentials, generated files, databases and volumes separate. Use the target checkout’s own rules and index.

On the rewrite checkout, shared documents and Phase 3 are active guidance. Phase 1 and 2 records are evidence and examples. Their old numbering, runtime hooks, next steps and commands do not govern Phase 3.

## What the base provides

At `7be1278`, Laravel, PHP 8.4 Docker, PostgreSQL 18 with pgvector, Nginx, platform host configuration, wildcard routing, Filament, Livewire, Tailwind, Boost and Pest are available as a starting point. The base still declares `stancl/tenancy`, `spatie/laravel-permission` and `nwidart/laravel-modules`. It contains package wiring and migrations. It predates the subsequent provisioning, isolated test stack, Core package and navigation map. Inspect the actual target files and installed versions before designing or implementing changes.

## Design rules

The [Simplified Architecture Rules](../../Simplified%20Architecture%20Rules.md) are mandatory for every step. Apply their PHPDoc requirements, complexity limits and review criteria to proposed and applied changes.

- **Simplicity first.** Start with the smallest correct operation and an example the developer can follow. Keep business decisions independent of global state. Pass verified inputs explicitly and inject stable collaborators. Never obtain the actor, tenant, grants or connection through globals, static caches, a mutable singleton or a service locator. Keep framework-specific session, authentication and presentation state at the boundary. Restore any temporary framework state even on failure.
- **One readable operation.** Use a plain PHP method with explicit inputs and constructor dependencies. Keep validation, actor resolution, authorization, query execution, transaction boundaries, audit, failure handling and cleanup visible in execution order. Prefer composition. Add a layer only for a concrete need. Avoid generic repositories, container lookups in business logic, hidden queries and package overrides.
- **Explicit database ownership.** Keep the default central. Resolve the platform or tenant from a validated host, trusted command target or job identity. Resolve placement centrally. Pass the verified identity and restricted connection to every tenant operation. Recheck actor scope before using its local ID. Release every owned resource on success or failure. Never use a fallback server, global tenant switch or mutable tenant singleton.
- **Direct authorization.** Resolve local users, roles and grants by explicit queries. Use ordinary methods. Guard every effect, including direct Livewire calls. Require `core.panel.access` plus the requested capability from `core.users.view`, `core.users.manage`, `core.roles.view`, `core.roles.manage`, `core.settings.view` and `core.settings.manage`. The reserved `core-administrator` role requires all seven grants. Count a local, eligible account with usable credentials and that complete role. Recheck after serialized changes. Avoid permission caching unless measured need and a separate decision justify it.
- **Small framework boundary.** Keep Laravel, Livewire, Tailwind, PostgreSQL, Pest and Boost. Share the Core layout across platform and workspace screens. Keep navigation, actions, sessions and guards separate. Use free Flux components and fill gaps with Blade, Tailwind or Livewire. Pass the verified connection into Query Builder repositories and return typed DTOs. Keep framework authentication, validation, encryption and hashing. Use Redis where justified. UI adapters call the same operations as authorized non-UI entry points. Limit framework callbacks, events and magic methods to integrations that require them.
- **One mandatory Core.** Keep explicit autoloading and provider registration independent of tenant state. Place Security, Tenancy, Localization and Settings inside Core. Reserve module coordination for Phase 4. No parallel Core, package replacement engine or automatic runtime discovery. Justify new dependencies and obtain approval before changing them.
- **Maintainability.** Review a realistic success and a denial or failure. The developer must be able to predict the storage, decision, writes, side effects and failure path, then find where to debug or change it without AI. Reject unnecessary complexity even when all tests pass.

## Plan

Follow the rows below in delivery order. The 21 sections and 47 steps retain their identifiers. Step 42 moves into Section 3.14 so you can try role changes as soon as auditing is available. Try each step’s immediate check as it lands, then use the linked trial to exercise the whole section.

Step 08 uses a disposable Livewire example. Tenant welcome pages arrive at Step 13. Try isolated authentication at Step 16, inspect the login pages in Step 21 and enter protected dashboards in Step 22. After Step 30 acceptance, audit work leads directly to roles and settings. Tenant holds and account recovery precede the user screens. Create platform users before onboarding owners and transferring ownership.

The assistant creates and runs focused tests after each batch, broader tests at checkpoint completion and a full coverage audit before closing each step. The developer reviews application behavior and implementation. The assistant reviews test code. Use separate section and step discussions when helpful. Record checkpoints in the plan just before the current step. Implement in the same conversation or a checkpoint branch and stage each batch only after developer confirmation.

| Approved section | Steps in delivery order | Developer trial |
| --- | --- | --- |
| [3.1 — Simplified foundation](implementation.md#31--simplified-foundation) | 01–02 | [Check platform access without a database](implementation.md#developer-trial--check-platform-access-without-a-database) |
| [3.2 — Isolated development and testing](implementation.md#32--isolated-development-and-testing) | 03 | [Run a disposable two-server environment](implementation.md#developer-trial--run-a-disposable-two-server-environment) |
| [3.3 — Mandatory Core](implementation.md#33--mandatory-core) | 05–06 | [Inspect Core commands and migration paths](implementation.md#developer-trial--inspect-core-commands-and-migration-paths) |
| [3.4 — Explicit database infrastructure](implementation.md#34--explicit-database-infrastructure) | 07–08 | [Verify the data path and Livewire isolation on both servers](implementation.md#developer-trial--read-independently-from-both-servers) |
| [3.5 — Tenant provisioning](implementation.md#35--tenant-provisioning) | 09–11 | [Provision two tenants and check migration status](implementation.md#developer-trial--provision-two-tenants-and-check-migration-status) |
| [3.6 — Tenant HTTP access](implementation.md#36--tenant-http-access) | 12–14 | [Visit separate workspaces with isolated sessions](implementation.md#developer-trial--visit-separate-workspaces-with-isolated-sessions) |
| [3.7 — Platform and tenant authentication](implementation.md#37--platform-and-tenant-authentication) | 15–16 | [Authenticate matching local identities](implementation.md#developer-trial--authenticate-matching-local-identities) |
| [3.8 — Explicit roles and permissions](implementation.md#38--explicit-roles-and-permissions) | 17–20 | [Grant administrator access in one scope](implementation.md#developer-trial--grant-administrator-access-in-one-scope) |
| [3.9 — Livewire administration](implementation.md#39--livewire-administration) | 21–22 | [Sign in to both areas and revoke access](implementation.md#developer-trial--sign-in-to-both-areas-and-revoke-access) |
| [3.10 — Localization](implementation.md#310--localization) | 23–24 | [Switch languages and save a preference](implementation.md#developer-trial--switch-languages-and-save-a-preference) |
| [3.11 — Tenant maintenance and storage](implementation.md#311--tenant-maintenance-and-storage) | 25–27 | [Recover a bulk upgrade and isolate files and cache](implementation.md#developer-trial--recover-a-bulk-upgrade-and-isolate-files-and-cache) |
| [3.12 — Queues and scheduling](implementation.md#312--queues-and-scheduling) | 28–29 | [Recover failed work in a reused worker](implementation.md#developer-trial--recover-failed-work-in-a-reused-worker) |
| [3.13 — Historical compatibility](implementation.md#313--historical-compatibility) | 30 | [Rehearse fresh setup and a forward migration](implementation.md#developer-trial--rehearse-fresh-setup-and-a-forward-migration) |
| [3.14 — Scoped audit history and role management](implementation.md#314--scoped-audit-history-and-role-management) | 31–32, 42 | [Resume bootstrap and audit a role change](implementation.md#developer-trial--resume-bootstrap-and-audit-a-role-change) |
| [3.20 — Core settings](implementation.md#320--core-settings) | 44–45 | [Compare branding, languages and timezones](implementation.md#developer-trial--compare-branding-languages-and-timezones) |
| [3.15 — Tenant access controls](implementation.md#315--tenant-access-controls) | 33–34 | [Block a workspace with an active session](implementation.md#developer-trial--block-a-workspace-with-an-active-session) |
| [3.17 — Account lifecycle](implementation.md#317--account-lifecycle) | 38–39 | [Invalidate sessions and recover an account](implementation.md#developer-trial--invalidate-sessions-and-recover-an-account) |
| [3.18 — Administration interfaces](implementation.md#318--administration-interfaces) | 40–41 | [Manage users and roles in both areas](implementation.md#developer-trial--manage-users-and-roles-in-both-areas) |
| [3.16 — Tenant ownership and onboarding](implementation.md#316--tenant-ownership-and-onboarding) | 35–37 | [Onboard an owner through Artisan](implementation.md#developer-trial--onboard-an-owner-through-artisan) |
| [3.19 — Ownership transfer](implementation.md#319--ownership-transfer) | 43 | [Transfer ownership to a verified successor](implementation.md#developer-trial--transfer-ownership-to-a-verified-successor) |
| [3.21 — Core integration and verification](implementation.md#321--core-integration-and-verification) | 46–48 | [Run the full operator and administrator journey](implementation.md#developer-trial--run-the-full-operator-and-administrator-journey) |

## Reference policy and exclusions

Start from the [historical coverage matrix](implementation.md#historical-coverage-and-evidence). Read only the relevant old material. Reuse evidence about requirements, known failures and expected outcomes. Reproduce security and isolation behavior with new tests. Replace package-specific assertions when their mechanism disappears. Keep historical verification separate from new results.

Apply [Decision 02](decisions.md#02--aureus-erp-as-a-business-and-plugin-reference) at every level. Inspect relevant upstream source and developer documentation, record the business rules, schema choices and impact on plugin boundaries in the discussion and review significant deviations. Reuse the [Aureus localization findings](../step-2-core-foundation-and-access-management/implementation.md#aureus-localization-research-and-adoption) and [registration research](../step-2-core-foundation-and-access-management/implementation.md#resource-registration-and-availability-contract) for behavior and organization where still current and applicable. Retain stable registration and separate platform and workspace contributions. The old loader, global installation state and third-party tenancy and permission mechanisms do not carry over.

The [roadmap](../../CrownFalcon%20Development%20Roadmap.md) assigns optional modules to Phase 4 and automated production provisioning to Phase 5. Plans, payments, customer onboarding, Website, Blog, new business domains, automatic balancing, relocation and failover are outside Phase 3. The shared Livewire layout and login pages are in scope. Defer unrelated visual redesigns. Keep a single application runtime and the existing implementation language.
