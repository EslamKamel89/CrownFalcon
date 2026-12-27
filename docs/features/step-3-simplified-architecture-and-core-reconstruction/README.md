# Simplified Architecture and Core Reconstruction

**Phase 3** is the approved successor to [Phase 1](../step-1-tenant-infrastructure/README.md) and [Phase 2](../step-2-core-foundation-and-access-management/README.md). The original implementation stops at [Phase 2 Step 58](../step-2-core-foundation-and-access-management/implementation.md#step-58-completion-record). Phase 3 rebuilds that behavior, then implements the remaining Core requirements once.

**Status.** Planning only. The rewrite checkout contains the transferred references. Implementation and testing remain pending. First pending work is [Step 01 — Establish the rewrite baseline](implementation.md#step-01--establish-the-rewrite-baseline). Follow the [progress tracker](implementation.md#progress-tracker) and [shared workflow](../../my%20ai%20assisted%20workflow.md).

The [approved decisions](decisions.md) supersede older instructions. Decision 01 governs planning, direct implementation, confirmation and review. Decision 02 requires Aureus ERP research before design and implementation. Simplicity, explicit dependencies and independence from global state take priority over upstream conventions.

## Before Step 01

Use the simplified `main` (formerly `codex/simplified-architecture`), based on `7be1278484eabb1b7fd2b6d27d07f2feb1df0a8a` (`7be1278`). The original application is preserved on `archive/phase-2-main`. The inspected application snapshot was `1fb83d8`. The later transfer at `6d57aaa` includes the Phase 3 plan and historical material in `docs/` and `implementations/`. Preserve both trees and the older base-only paths. Do not repeat the transfer or run old guides.

The [nine workflow skills](../../CrownFalcon%20Workflow%20Skills.md) and updated workflow came later from `a413ddf`. When Step 01 is requested, verify the transfer revision against the original inventory separately from subsequent active documentation changes. Keep credentials, generated files, databases and volumes separate. Use the target checkout’s own rules and index.

On the rewrite checkout, shared documents and Phase 3 are active guidance. Phases 1 and 2 and their guides are evidence and examples. Their old numbering, runtime hooks, next steps and commands do not govern Phase 3.

## What the base provides

At `7be1278`, Laravel, PHP 8.4 Docker, PostgreSQL 18 with pgvector, Nginx, platform host configuration, wildcard routing, Filament, Livewire, Tailwind, Boost and Pest are available as a starting point. The base still declares `stancl/tenancy`, `spatie/laravel-permission` and `nwidart/laravel-modules`. It contains package wiring and migrations. It predates the subsequent provisioning, isolated test stack, Core package and navigation map. Inspect the actual target files and installed versions before designing or implementing changes.

## Design rules

The [Simplified Architecture Rules](../../Simplified%20Architecture%20Rules.md) are mandatory for every step. Apply their PHPDoc requirements, complexity limits and review criteria to proposed and applied changes.

- **Simplicity first.** Start with the smallest correct operation and an example the developer can follow. Keep business decisions independent of global state. Pass verified inputs explicitly and inject stable collaborators. Never obtain the actor, tenant, grants or connection through globals, static caches, a mutable singleton or a service locator. Keep framework-specific session, authentication and presentation state at the boundary. Restore any temporary framework state even on failure.
- **One readable operation.** Use a plain PHP method with explicit inputs and constructor dependencies. Keep validation, actor resolution, authorization, query execution, transaction boundaries, audit, failure handling and cleanup visible in execution order. Prefer composition. Add a layer only for a concrete need. Avoid generic repositories, container lookups in business logic, hidden queries and package overrides.
- **Explicit database ownership.** Keep the default central. Resolve the platform or tenant from a validated host, trusted command target or job identity. Resolve placement centrally. Pass the verified identity and restricted connection to every tenant operation. Recheck actor scope before using its local ID. Release every owned resource on success or failure. Never use a fallback server, global tenant switch or mutable tenant singleton.
- **Direct authorization.** Resolve local users, roles and grants by explicit queries. Use ordinary methods. Guard every effect, including direct Livewire calls. Require `core.panel.access` plus the requested capability from `core.users.view`, `core.users.manage`, `core.roles.view`, `core.roles.manage`, `core.settings.view` and `core.settings.manage`. The reserved `core-administrator` role requires all seven grants. Count a local, eligible account with usable credentials and that complete role. Recheck after serialized changes. Avoid permission caching unless measured need and a separate decision justify it.
- **Small framework boundary.** Keep Laravel, Filament, Livewire, Tailwind, PostgreSQL, Pest and Boost. Prefer Laravel Query Builder for visible reads and writes. Use Eloquent selectively, with explicit database ownership. Keep framework authentication, validation, encryption and hashing. Use Redis where justified. UI adapters call the same operations as authorized non-UI entry points. Limit framework callbacks, events and magic methods to integrations that require them.
- **One mandatory Core.** Keep explicit autoloading and provider registration independent of tenant state. Place Security, Tenancy, Localization and Settings inside Core. Reserve module coordination for Phase 4. No parallel Core, package replacement engine or automatic runtime discovery. Justify new dependencies and obtain approval before changing them.
- **Maintainability.** Review a realistic success and a denial or failure. The developer must be able to predict the storage, decision, writes, side effects and failure path, then find where to debug or change it without AI. Reject unnecessary complexity even when all tests pass.

## Plan

The 21 sections contain 48 steps. The assistant creates and runs focused tests after each batch, broader tests at checkpoint completion and a full coverage audit before closing each step. The developer reviews application behavior and implementation. The assistant reviews test code. Use a dedicated discussion for each section and a main discussion for each step. Record checkpoints in the plan just before the current step. Implement in a temporary conversation per checkpoint and stage each batch only after developer confirmation. Standalone guides are optional and require an explicit request.

| Approved section | Local steps |
| --- | --- |
| [3.1 — Simplified foundation](implementation.md#31--simplified-foundation) | 01–02 |
| [3.2 — Isolated development and testing](implementation.md#32--isolated-development-and-testing) | 03–04 |
| [3.3 — Core package structure](implementation.md#33--core-package-structure) | 05–06 |
| [3.4 — Explicit database infrastructure](implementation.md#34--explicit-database-infrastructure) | 07–08 |
| [3.5 — Tenant registration and provisioning](implementation.md#35--tenant-registration-and-provisioning) | 09–10 |
| [3.6 — Tenant migrations and maintenance](implementation.md#36--tenant-migrations-and-maintenance) | 11–12 |
| [3.7 — HTTP tenant resolution](implementation.md#37--http-tenant-resolution) | 13–14 |
| [3.8 — Sessions, cache and files](implementation.md#38--sessions-cache-and-files) | 15–17 |
| [3.9 — Queues, workers and scheduling](implementation.md#39--queues-workers-and-scheduling) | 18–19 |
| [3.10 — Platform and tenant authentication](implementation.md#310--platform-and-tenant-authentication) | 20–21 |
| [3.11 — Filament and Livewire integration](implementation.md#311--filament-and-livewire-integration) | 22–23 |
| [3.12 — Explicit roles and permissions](implementation.md#312--explicit-roles-and-permissions) | 24–27 |
| [3.13 — Localization](implementation.md#313--localization) | 28–29 |
| [3.14 — Historical compatibility checkpoint](implementation.md#314--historical-compatibility-checkpoint) | 30 |
| [3.15 — Scoped audit history](implementation.md#315--scoped-audit-history) | 31–32 |
| [3.16 — Tenant access controls](implementation.md#316--tenant-access-controls) | 33–34 |
| [3.17 — Tenant ownership and onboarding](implementation.md#317--tenant-ownership-and-onboarding) | 35–37 |
| [3.18 — Account lifecycle](implementation.md#318--account-lifecycle) | 38–40 |
| [3.19 — Administration interfaces](implementation.md#319--administration-interfaces) | 41–43 |
| [3.20 — Core settings](implementation.md#320--core-settings) | 44–45 |
| [3.21 — Core integration and verification](implementation.md#321--core-integration-and-verification) | 46–48 |

## Reference policy and exclusions

Start from the [historical coverage matrix](implementation.md#historical-coverage-and-evidence). Read only the relevant old material. Reuse evidence about requirements, known failures and expected outcomes. Reproduce security and isolation behavior with new tests. Replace package-specific assertions when their mechanism disappears. Keep historical verification separate from new results.

Apply [Decision 02](decisions.md#02--aureus-erp--mandatory-architectural-reference) at every level. Inspect relevant upstream source and developer documentation, record the alignment and portability impact in the discussion and review significant deviations. Reuse the [Aureus localization findings](../step-2-core-foundation-and-access-management/implementation.md#aureus-localization-research-and-adoption) and [registration research](../step-2-core-foundation-and-access-management/implementation.md#resource-registration-and-availability-contract) for behavior and organization where still current and applicable. Retain stable registration and separate panel contributions. The old loader, global installation state and third-party tenancy and permission mechanisms do not carry over.

The [roadmap](../../CrownFalcon%20Development%20Roadmap.md) assigns optional modules to Phase 4 and automated production provisioning to Phase 5. Plans, payments, customer onboarding, Website, Blog, new business domains, automatic balancing, relocation and failover are outside Phase 3. No language rewrite, UI redesign, microservices or dual runtime.
