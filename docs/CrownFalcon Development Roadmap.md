# CrownFalcon Development Roadmap

CrownFalcon builds a Business Operating System (BOS). A mandatory Core provides the platform for tenant-specific modules. Website and Blog validate the first dependency chain. Broader business domains follow BOS validation.

Read [Current feature](CURRENT_FEATURE.md) first. The older “Step” headings on this roadmap denote phases. Step numbers are local to their phase. For example, Phase 2 Step 59 describes the old audit proposal. Phase 3 Step 30 reviews reconstruction. Audit work in Phase 3 begins at Step 31.

## Development rules

Follow the [approved decisions](features/step-3-simplified-architecture-and-core-reconstruction/decisions.md) over conflicting older guidance. Plan phases here, sections in the feature README, and steps and just-in-time checkpoints in its implementation plan. Use separate discussions for phases, sections, steps and checkpoints when helpful. Plan and implement batches in the checkpoint conversation. Each parent reviews and accepts its children.

Organize future plans around small working capabilities in dependency order. Each section must end with a [developer trial](my%20ai%20assisted%20workflow.md#planning-around-working-capabilities) that can run using the work delivered so far.

After handoff, use one development branch. Follow [Decision 01](features/step-3-simplified-architecture-and-core-reconstruction/decisions.md#4-single-branch-development-and-git-ownership) for checkpoint baselines, developer-confirmed staging, one authorized commit per accepted step and annotated tags for accepted sections and phases.

Apply [Decision 02](features/step-3-simplified-architecture-and-core-reconstruction/decisions.md#02--aureus-erp--mandatory-architectural-reference) throughout development. Study Aureus ERP source and documentation before design or implementation. Favor compatible plugin structure and terminology while preserving simple, explicit operations, isolation and security. Explain deviations and assess portability in review.

## Approved sequence

| Phase | Outcome | Status |
| --- | --- | --- |
| 1 | [Tenant infrastructure](features/step-1-tenant-infrastructure/README.md) | Completed, historical |
| 2 | [Core foundation and access management](features/step-2-core-foundation-and-access-management/README.md) | Archived after Step 58, partial |
| 3 | [Simplified architecture and Core reconstruction](features/step-3-simplified-architecture-and-core-reconstruction/README.md) | Steps 01–06 complete (Step 04 merged into Step 03), Step 07 next |
| 4 | Tenant module management | Planned |
| 5 | Automated tenant provisioning | Planned |
| 6 | Plans and subscriptions | Planned |
| 7 | Payments and billing | Planned |
| 8 | Customer onboarding | Planned |
| 9 | Website module | Planned |
| 10 | Blog module | Planned |
| 11 | BOS MVP validation and release preparation | Planned |

## Step 1 — Tenant Infrastructure

All twelve original steps closed on 2026-10-05. See the [completion record](features/step-1-tenant-infrastructure/implementation.md#step-12-completion-record) for the original setup, isolation and regression evidence. That record applies to the historical implementation. The Phase 3 starting commit predates most of this work.

## Step 2 — Core Foundation and Access Management

The original architecture reached [Step 58](features/step-2-core-foundation-and-access-management/implementation.md#step-58-completion-record) on 2026-12-14. It demonstrated mandatory package loading, localization, migration boundaries, provisioning, placement on two servers, scoped authentication, panel admission, permissions and administrator bootstrap. Preserve its implementation and testing records. Stop the original sequence here. Steps 59–84 describe outstanding requirements, with no completion claim.

References inside archived materials use the old numbering. Old milestones 3–10 correspond to current phases 4–11. Historical references to the old loader, global database switching, permission package or cache are implementation history. Use the current [business specification](Business%20Operating%20System%20Spec.md) and Phase 3 design for new work.

## Step 3 — Simplified Architecture and Core Reconstruction

The rewrite checkout descends from `7be1278`. Preserve the [handoff references](features/step-3-simplified-architecture-and-core-reconstruction/README.md#before-step-01). The archived branch `archive/phase-2-main` remains the reference through Phase 2 Step 58.

The [Simplified Architecture Rules](Simplified%20Architecture%20Rules.md) govern Phase 3 and every later phase. Reject unnecessary complexity even when all checks pass. Require explicit data flow, accurate PHPDoc and independent developer walkthroughs before closing each step.

Keep Laravel, Filament, Livewire, Tailwind, PostgreSQL, Pest and Boost. Retain Redis for justified uses. Remove Stancl Tenancy, Spatie Laravel Permission and Nwidart. Prefer straightforward PHP operations, direct authorization, explicit database and transaction ownership, visible side effects and business logic independent of global state. Pass verified scope, actor and storage explicitly. The default connection stays central. The developer must be able to trace, diagnose and change critical operations independently.

The [detailed plan](features/step-3-simplified-architecture-and-core-reconstruction/implementation.md) contains 47 implementation steps. Step 03 includes the former Step 04. Identifiers remain stable. Follow the rows in delivery order, including after the Step 30 review. Each section links to a hands-on trial from the section index. The assistant adds focused batch tests, broader checkpoint coverage and a final step audit. The developer reviews implementation without reviewing tests. Follow the [workflow](my%20ai%20assisted%20workflow.md) one confirmed batch at a time. The [section index](features/step-3-simplified-architecture-and-core-reconstruction/README.md#plan) maps the approved 21 sections to local steps.

| Milestone | Sections | Steps | What the developer can try |
| --- | --- | --- | --- |
| Run the application | 3.1–3.3 | 01–06 | Check the platform boundary, exercise both database servers and Redis workers in Step 03, then inspect mandatory Core registration in Steps 05–06. |
| Create and visit tenants | 3.4–3.6 | 07–14 | Provision on either server, check the tenant users table, migrate one tenant, inspect status, retry safely, visit separate workspaces and compare host-only sessions. |
| Sign in and use the panels | 3.7–3.10 | 15–24 | Try authentication at Step 16. Upgrade tenant permissions, bootstrap local administrators and enter protected dashboards at Step 22. Apply language migrations and save a preference. |
| Complete infrastructure | 3.11–3.12 | 25–29 | Recover an interrupted bulk upgrade, roll back one disposable migration, isolate cache, locks and files, retry tenant jobs while the separate platform worker continues and verify scheduled overlap protection. |
| Accept reconstruction | 3.13 | 30 | Rehearse upgrades and outages, compare performance and independently diagnose a failure. Block new capabilities until acceptance. |
| Audit changes and configure access | 3.14, 3.20 | 31–32, 42, 44–45 | Resume an interrupted bootstrap, edit roles in both panels, revoke settings access and compare local defaults. |
| Control access and prepare accounts | 3.15, 3.17, 3.18 | 33–34, 38–41 | Block one workspace, suspend and recover accounts, then use both user screens to prepare accounts safely. |
| Onboard and transfer ownership | 3.16, 3.19 | 35–37, 43 | Onboard an existing platform owner through Artisan, resume an interruption and transfer ownership to a verified successor. |
| Verify Core | 3.21 | 46–48 | Repeat fresh setup, supported legacy upgrades, complete journeys and operator recovery before Phase 4. |

### Required High-Value Integration Checks

Follow the [coverage matrix](features/step-3-simplified-architecture-and-core-reconstruction/implementation.md#historical-coverage-and-evidence). Require real isolated PostgreSQL instances with independent storage, Redis, Nginx, workers and clean teardown. Retain evidence for repeated and concurrent provisioning, interrupted setup, legacy migration identities, central and tenant command targeting, restricted credentials, queued work, session and Livewire replay, matching IDs, administrator safety, audit reconciliation, independent holds and operator recovery. An unavailable server must fail without fallback. The next healthy request or job must remain usable.

Use explicit placement. Automatic capacity balancing, relocation, failover, central replicas and production deployment readiness require separate work. The operator path in Phase 3 can finish Core setup, including explicitly authorized legacy adoption. The automated flow in Phase 5 controls its own release of the onboarding hold after readiness checks.

### Resource Registration and Lifecycle Ownership

| Phase | Responsibility |
| --- | --- |
| 3 — Core | Explicit autoload and provider registration, separate panel contributions, stable cached routes, Core-only migration eligibility, explicit command, job and scheduled execution boundaries. Verify composition using a test-only contribution. |
| 4 — Tenant modules | Deployed optional package metadata, dependency resolution, activation and deactivation, setup, scoped state, permission contributions and enforcement at execution time. |
| 5 — Automated provisioning | Authorized production Filament actions and workers reuse Core owner setup and Phase 4 module initialization. Add status, retries, credential setup or invitations and readiness. Preserve independent operator holds. |
| 6–8 — Commercial lifecycle | Plans define entitlements, limits and subscriptions. Payments update billing state. Customer onboarding joins registration, payment, provisioning and ready access. Keep billing and subscription holds independent. |
| 9–10 — Website and Blog | Adapt a small scope from Aureus’s `website` and `blogs` plugins under `plugins/islamdev/`. Verify Website independently, then Blog → Website, including blocked prerequisite removal and isolated data. |
| 11 — BOS validation | Demonstrate the full customer journey, migrations, module activation and deactivation, access, failure recovery and operational readiness. Select later domains separately after validation. |

When Website, Blog, or a later module introduces its first direct business-record reference to a user, verify both actor resolution in the owning database and foreign-key enforcement against that database’s `users.id`. Include a matching-ID case across contexts. See the [database-scoped user rules](Business%20Operating%20System%20Spec.md#database-scoped-user-identities-and-references).

Phase 4 must plan explicit steps with integrated test coverage for the following before optional modules can execute:

- Check availability for the explicitly verified tenant at routes, commands, direct panel/resource actions, and explicitly invoked operations. Keep deployed registration stable and separate availability from user permissions. No provider-boot decision may freeze one tenant's activation state into cached routes or a reused worker.
- Extend the shared migration resolver with active plugins and dependency ordering. Activation uses an explicit setup scope for the new plugin and dependencies; seeders and setup hooks run deliberately on the intended database/server, never automatically during provider boot. Central migrations remain deployment-scoped.
- Define queued and in-flight job behavior when a module is deactivated, including execution-time checks, retry/cancellation policy, verified tenant identity and resource cleanup. Specify what happens to work already running; do not assume a dispatch-time check is sufficient.
- Define scheduled work as explicitly central or tenant-scoped. Select eligible tenants, recheck availability at execution, define overlap and retry behavior, and release owned resources and restore unavoidable framework state after each success or failure. No unified tenant-aware scheduling mechanism is assumed from the Aureus loader.
- Scope state caches to tenants and invalidate them after lifecycle changes. Verify tenant A enabled / tenant B disabled with cached routes and reused workers, including direct actions, queued work, scheduled execution, migrations, and failure recovery.

Do not build a universal resource scanner. Register views, translations, components, assets and bindings through documented provider APIs. Keep business effects in direct calls. Specialized contribution registries require a concrete consumer. Module settings and permission catalogues remain package-owned, with runtime availability and authorization applied to their consumers.

Phase 4 extends the single eligibility policy used by setup, normal execution and pending checks. Phase 5 must reuse the tested provisioning operation. Neither phase introduces an alternative Core, loader or migration runner.
