# Simplified Architecture and Core Reconstruction

**Phase 3** is the approved successor to [Phase 1](../step-1-tenant-infrastructure/README.md) and [Phase 2](../step-2-core-foundation-and-access-management/README.md). The original implementation stops at [Phase 2 Step 58](../step-2-core-foundation-and-access-management/implementation.md#step-58-completion-record). Phase 3 rebuilds that behavior, then implements the remaining Core requirements once.

**Status as of 2026-12-14.** Planning only. No rewrite checkout, reference transfer, implementation or tests are recorded as complete. First pending work is [Step 01 — Establish the rewrite baseline](implementation.md#step-01--establish-the-rewrite-baseline). Follow the [progress tracker](implementation.md#progress-tracker) and [shared workflow](../../my%20ai%20assisted%20workflow.md).

## Before Step 01

1. **Developer prepares a separate checkout** based on `7be1278484eabb1b7fd2b6d27d07f2feb1df0a8a` (`7be1278`). Preserve the original branch as a runnable reference. The inspected application snapshot is `1fb83d8`. The Phase 3 planning files were written later and must be included in the transfer.
2. **Developer manually copies both complete directories** from the original checkout, `docs/` and `implementations/`, to the same paths in the new checkout, including nested files. Preserve the updated shared docs, both historical feature folders, all prior guides and this Phase 3 folder. Keep the source copies. Compare with the base’s older `tenant-infrastructure/` paths and resolve collisions deliberately. Use the copied numbered feature folders as the reference. Do not run the historical guides as setup scripts.
3. **Verify the handoff before implementation.** Record the actual documentation revision or a source inventory if uncommitted, compare relative paths and file contents, and confirm the new checkout has the intended base. Keep the original application, its credentials, generated files, databases and volumes separate. Read the target’s own rules. The old root map describes another tree and must not be used as the new index.

This transfer is manual. Generating a guide never creates a branch, copies these trees or runs a Git operation. On the rewrite checkout, shared documents and Phase 3 are active guidance. Phases 1 and 2 and their guides are evidence and examples. Their old numbering, runtime hooks, next steps and commands do not govern Phase 3.

## What the base provides

At `7be1278`, Laravel, PHP 8.4 Docker, PostgreSQL 18 with pgvector, Nginx, platform host configuration, wildcard routing, Filament, Livewire, Tailwind, Boost and Pest are available as a starting point. The base still declares `stancl/tenancy`, `spatie/laravel-permission` and `nwidart/laravel-modules`. It contains package wiring and migrations. It predates the subsequent provisioning, isolated test stack, Core package and navigation map. Inspect the actual target files and installed versions before generating code.

## Design rules

- **One readable operation.** Use a plain PHP method with explicit inputs and constructor dependencies. Keep validation, actor resolution, authorization, query execution, transaction boundaries, audit, failure handling and cleanup visible in execution order. Prefer composition. Add a layer only for a concrete need. Avoid generic repositories, container lookups in business logic, hidden queries and package overrides.
- **Explicit database ownership.** Keep the default central. Resolve the platform or tenant from a validated host, trusted command target or job identity. Resolve placement centrally. Pass the verified identity and restricted connection to every tenant operation. Recheck actor scope before using its local ID. Release every owned resource on success or failure. Never use a fallback server, global tenant switch or mutable tenant singleton.
- **Direct authorization.** Resolve local users, roles and grants by explicit queries. Use ordinary methods. Guard every effect, including direct Livewire calls. Require `core.panel.access` plus the requested capability from `core.users.view`, `core.users.manage`, `core.roles.view`, `core.roles.manage`, `core.settings.view` and `core.settings.manage`. The reserved `core-administrator` role requires all seven grants. Count a local, eligible account with usable credentials and that complete role. Recheck after serialized changes. Avoid permission caching unless measured need and a separate decision justify it.
- **Small framework boundary.** Keep Laravel, Filament, Livewire, Tailwind, PostgreSQL, Pest and Boost. Prefer Laravel Query Builder for visible reads and writes. Use Eloquent selectively, with explicit database ownership. Keep framework authentication, validation, encryption and hashing. Use Redis where justified. UI adapters call the same operations as authorized non-UI entry points. Limit framework callbacks, events and magic methods to integrations that require them.
- **One mandatory Core.** Keep explicit autoloading and provider registration independent of tenant state. Place Security, Tenancy, Localization and Settings inside Core. Reserve module coordination for Phase 4. No parallel Core, package replacement engine or automatic runtime discovery. Justify new dependencies and obtain approval before changing them.
- **Maintainability.** Review a real operation with realistic inputs. The developer should be able to predict the storage, decision, writes, side effects and failure path, then find where to debug or change it without AI. A passing test suite alone is insufficient.

## Plan

Each section contains one or more numbered pairs. Each odd step delivers an implementation with immediate checks. The following even step delivers its dedicated tests. Generate only the requested guide under `implementations/step-3-simplified-architecture-and-core-reconstruction/` after handoff.

| Approved section | Local steps |
| --- | --- |
| [3.1 — Simplified foundation](implementation.md#31--simplified-foundation) | 01–04 |
| [3.2 — Isolated development and testing](implementation.md#32--isolated-development-and-testing) | 05–08 |
| [3.3 — Core package structure](implementation.md#33--core-package-structure) | 09–12 |
| [3.4 — Explicit database infrastructure](implementation.md#34--explicit-database-infrastructure) | 13–16 |
| [3.5 — Tenant registration and provisioning](implementation.md#35--tenant-registration-and-provisioning) | 17–20 |
| [3.6 — Tenant migrations and maintenance](implementation.md#36--tenant-migrations-and-maintenance) | 21–24 |
| [3.7 — HTTP tenant resolution](implementation.md#37--http-tenant-resolution) | 25–28 |
| [3.8 — Sessions, cache and files](implementation.md#38--sessions-cache-and-files) | 29–34 |
| [3.9 — Queues, workers and scheduling](implementation.md#39--queues-workers-and-scheduling) | 35–38 |
| [3.10 — Platform and tenant authentication](implementation.md#310--platform-and-tenant-authentication) | 39–42 |
| [3.11 — Filament and Livewire integration](implementation.md#311--filament-and-livewire-integration) | 43–46 |
| [3.12 — Explicit roles and permissions](implementation.md#312--explicit-roles-and-permissions) | 47–54 |
| [3.13 — Localization](implementation.md#313--localization) | 55–58 |
| [3.14 — Historical compatibility checkpoint](implementation.md#314--historical-compatibility-checkpoint) | 59–60 |
| [3.15 — Scoped audit history](implementation.md#315--scoped-audit-history) | 61–64 |
| [3.16 — Tenant access controls](implementation.md#316--tenant-access-controls) | 65–68 |
| [3.17 — Tenant ownership and onboarding](implementation.md#317--tenant-ownership-and-onboarding) | 69–74 |
| [3.18 — Account lifecycle](implementation.md#318--account-lifecycle) | 75–80 |
| [3.19 — Administration interfaces](implementation.md#319--administration-interfaces) | 81–86 |
| [3.20 — Core settings](implementation.md#320--core-settings) | 87–90 |
| [3.21 — Core integration and verification](implementation.md#321--core-integration-and-verification) | 91–96 |

## Reference policy and exclusions

Start from the [historical coverage matrix](implementation.md#historical-coverage-and-evidence). Read only the relevant old material. Reuse evidence about requirements, known failures and expected outcomes. Reproduce security and isolation behavior with new tests. Replace package-specific assertions when their mechanism disappears. Keep historical verification separate from new results.

Reuse the [Aureus localization findings](../step-2-core-foundation-and-access-management/implementation.md#aureus-localization-research-and-adoption) and [registration research](../step-2-core-foundation-and-access-management/implementation.md#resource-registration-and-availability-contract) for behavior and organization. Retain stable registration and separate panel contributions. The old loader, global installation state and third-party tenancy and permission mechanisms do not carry over.

The [roadmap](../../CrownFalcon%20Development%20Roadmap.md) assigns optional modules to Phase 4 and automated production provisioning to Phase 5. Plans, payments, customer onboarding, Website, Blog, new business domains, automatic balancing, relocation and failover are outside Phase 3. No language rewrite, UI redesign, microservices or dual runtime.
