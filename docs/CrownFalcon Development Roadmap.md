# CrownFalcon Development Roadmap

CrownFalcon builds a Business Operating System (BOS). A mandatory Core provides the platform for tenant-specific modules. Website and Blog validate the first dependency chain. Broader business domains follow BOS validation.

Read [Current feature](CURRENT_FEATURE.md) first. The older “Step” headings on this roadmap denote phases. Step numbers are local to their phase. For example, Phase 2 Step 59 describes the old audit proposal. Phase 3 Step 30 reviews reconstruction. Audit work in Phase 3 begins at Step 31.

## Development rules

Follow the [approved decisions](features/step-3-simplified-architecture-and-core-reconstruction/decisions.md) over conflicting older guidance. Plan phases here, sections in the feature README, and steps and just-in-time checkpoints in its implementation plan. Use separate discussions for phases, sections, steps and checkpoints when helpful. Plan and implement batches in the checkpoint conversation. Each parent reviews and accepts its children.

Organize future plans around small working capabilities in dependency order. Each section must end with a [developer trial](my%20ai%20assisted%20workflow.md#planning-around-working-capabilities) that can run using the work delivered so far.

After handoff, use one development branch. Follow [Decision 01](features/step-3-simplified-architecture-and-core-reconstruction/decisions.md#4-single-branch-development-and-git-ownership) for checkpoint baselines, developer-confirmed staging, one authorized commit per accepted step and annotated tags for accepted sections and phases.

Apply [Decision 02](features/step-3-simplified-architecture-and-core-reconstruction/decisions.md#02--aureus-erp-as-a-business-and-plugin-reference) throughout development. Study Aureus ERP source and documentation before design or implementation. Favor compatible plugin structure and terminology while preserving simple, explicit operations, isolation and security. Review applicable business flows, schema choices and plugin dependencies. CrownFalcon owns the UI and implementation.

## Approved sequence

| Phase | Outcome | Status |
| --- | --- | --- |
| 1 | [Tenant infrastructure](features/step-1-tenant-infrastructure/README.md) | Completed, historical |
| 2 | [Core foundation and access management](features/step-2-core-foundation-and-access-management/README.md) | Archived after Step 58, partial |
| 3 | [Simplified architecture and Core reconstruction](features/step-3-simplified-architecture-and-core-reconstruction/README.md) | Steps 01–09 complete (Step 04 merged into Step 03), Step 10 next, starting with the local Livewire trial |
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

Keep Laravel, Livewire, Tailwind, PostgreSQL, Pest and Boost. Use Redis where justified. Stancl Tenancy, Spatie Laravel Permission and Nwidart were removed in Step 02. Under [Decision 03](features/step-3-simplified-architecture-and-core-reconstruction/decisions.md#03--feature-ownership-data-access-and-ui), group work by feature inside the owning plugin. Pass verified scope, actor and connection to explicit operations. Use focused Query Builder repositories, dedicated list queries and typed DTOs. Keep authorization, transactions and effects visible. Business logic must be independent of global state. The default connection stays central.

Use Livewire, Blade, Tailwind and free Flux UI components for administration. Build missing controls without paid dependencies. Core supplies the shared layout. Platform administration and each tenant workspace have separate actions, navigation, guards and sessions. There is no active login screen. Step 08 verified the feature path on a disposable Livewire screen. Step 21 adds the login pages and checks the shared layout with sign-in still disabled. Step 22 enables protected access only after testing real sessions, guards and signed updates. Package changes require separate approval. See [specification section 44](Business%20Operating%20System%20Spec.md#44-user-interface-and-module-integration).

The [detailed plan](features/step-3-simplified-architecture-and-core-reconstruction/implementation.md) contains 47 implementation steps. Step 03 includes the former Step 04. Identifiers remain stable. Follow the rows in delivery order. After Step 30, deliver audited role changes before settings and user management. Create and protect accounts before assigning or transferring ownership. Each section links to a hands-on trial from the section index. The assistant adds focused batch tests, broader checkpoint coverage and a final step audit. The developer reviews implementation without reviewing tests. Follow the [workflow](my%20ai%20assisted%20workflow.md) one confirmed implementation batch at a time. The [section index](features/step-3-simplified-architecture-and-core-reconstruction/README.md#plan) maps the approved 21 sections to local steps.

| Milestone | Sections | Steps | What the developer can try |
| --- | --- | --- | --- |
| Run the application | 3.1–3.3 | 01–06 | Check the platform boundary, exercise the two disposable PostgreSQL servers and Redis workers in Step 03, then inspect mandatory Core registration in Steps 05–06. |
| Create and visit tenants | 3.4–3.6 | 07–14 | Trace an isolated edit and a rejected replay in Step 08. Try server-side Livewire on the local platform first in Step 10. Provision on either server, migrate one tenant, check status and retry. Compare host-only sessions and try local tenant updates in Step 14. |
| Sign in and use both areas | 3.7–3.10 | 15–24 | Try authentication from the terminal in Step 16. Migrate local permissions and bootstrap administrators. Inspect the closed Livewire login pages in Step 21, then sign in and revoke access in Step 22. Save a language preference in Step 24. |
| Complete infrastructure | 3.11–3.12 | 25–29 | Recover an interrupted bulk upgrade, roll back one disposable migration, isolate cache, locks and files, retry tenant jobs while the separate platform worker continues and verify scheduled overlap protection. |
| Accept reconstruction | 3.13 | 30 | Rehearse upgrades and outages, compare performance and independently diagnose a failure. Block new capabilities until acceptance. |
| Audit changes and configure access | 3.14, 3.20 | 31–32, 42, 44–45 | Resume an interrupted bootstrap, edit roles in both areas, revoke settings access and compare local defaults. |
| Control access and prepare accounts | 3.15, 3.17, 3.18 | 33–34, 38–41 | Block one workspace, suspend and recover accounts, then use both user screens to prepare accounts safely. |
| Onboard and transfer ownership | 3.16, 3.19 | 35–37, 43 | Onboard an existing platform owner through Artisan, resume an interruption and transfer ownership to a verified successor. |
| Verify Core | 3.21 | 46–48 | Repeat fresh setup, supported Core forward migrations, complete journeys and operator recovery before Phase 4. |

### Required High-Value Integration Checks

Follow the [coverage matrix](features/step-3-simplified-architecture-and-core-reconstruction/implementation.md#historical-coverage-and-evidence). Require real isolated PostgreSQL instances with independent storage, Redis, Nginx, workers and clean teardown. Retain evidence for repeated and concurrent provisioning, interrupted setup, applied Core migration identities, central and tenant command targeting, restricted credentials, queued work, session and Livewire replay, matching IDs through repositories and UI controls, cleanup after failed transactions, administrator safety, audit reconciliation, independent holds and operator recovery. An unavailable server must fail without fallback. The next healthy request or job must remain usable.

Development runs central, primary and secondary as three services. The guarded test stack runs two PostgreSQL servers. In the Step 08 trial, use distinct central and tenant A databases on the first server and place B on the second. Never point tests at development services.

Use explicit placement. Automatic capacity balancing, relocation, failover, central replicas and production deployment readiness require separate work. Phase 3 operators can set up a new tenant or explicitly link an existing Core tenant and local account to an owner. Rehearse forward migrations on populated Core databases with the Step 07 registry. No archived registry import or credential conversion is planned. The automated flow in Phase 5 controls its own release of the onboarding hold after readiness checks.

### Resource Registration and Lifecycle Ownership

| Phase | Responsibility |
| --- | --- |
| 3 — Core | Explicit autoload and provider registration, a shared layout with separate platform and workspace contributions, stable cached routes, Core-only migration eligibility, explicit command, job and scheduled execution boundaries. Verify composition using a test-only contribution. |
| 4 — Tenant modules | Deployed optional package metadata, dependency resolution, activation and deactivation, setup, scoped state, explicit feature and permission contributions and enforcement at execution time. |
| 5 — Automated provisioning | Authorized production Livewire actions and workers reuse Core owner setup and Phase 4 module initialization. Verify the authorized operation and worker before billing exists. Add status, retries, credential setup or invitations and readiness. Preserve independent operator holds. |
| 6 — Plans and subscriptions | Record plan entitlements, limits and subscription state centrally. Support the [launch offer](CrownFalcon%20Launch%20Pricing.md) with a three-month trial on every plan, without a credit card. Proposed limits and module allocations remain open. |
| 7 — Payments and billing | Use Paddle first through an injected adapter. Verify [provider independence](Business%20Operating%20System%20Spec.md#payment-providers) by swapping in a test adapter. Test conversion, renewal, failed payment and invalid notifications. Only verified billing outcomes may change paid access. |
| 8 — Customer onboarding | Connect registration and an eligible trial or paid subscription to Phase 5 provisioning. Verify one tenant per request, safe retry and conversion without reprovisioning. Keep billing, subscription and operator restrictions independent. |
| 9–10 — Website and Blog | Adapt a small scope from Aureus’s `website` and `blogs` plugins under `plugins/islamdev/`. Verify Website independently, then Blog → Website. Deny public access to drafts and disabled modules. Verify isolated data and blocked prerequisite removal. Use the administrative layout for editors. Serve published pages with independent Blade and Tailwind designs and optional Livewire interaction. |
| 11 — BOS validation | Demonstrate trial signup without payment, Website and Blog publishing, paid conversion on the same tenant, migrations, deactivation, access, failure recovery and operational readiness. Select later domains separately after validation. |

When Website, Blog, or a later module introduces its first direct business-record reference to a user, verify both actor resolution in the owning database and foreign-key enforcement against that database’s `users.id`. Include a matching-ID case across contexts. See the [database-scoped user rules](Business%20Operating%20System%20Spec.md#database-scoped-user-identities-and-references).

Phase 4 must plan explicit steps with integrated test coverage for the following before optional modules can execute:

- Check availability for the explicitly verified tenant at routes, commands, direct requests, Livewire updates and explicitly invoked operations. Keep deployed registration stable and separate availability from user permissions. No provider-boot decision may freeze one tenant's activation state into cached routes or a reused worker.
- Extend Core’s migration selection with active plugins and dependency ordering. During activation, migrate and initialize dependencies before the target. Publish each module only after its setup succeeds on the verified tenant database. Check that interrupted setup can resume without duplicate effects. Keep seeders and setup out of provider boot. Central migrations remain deployment-scoped.
- Define queued and in-flight job behavior when a module is deactivated, including execution-time checks, retry/cancellation policy, verified tenant identity and resource cleanup. Specify what happens to work already running; do not assume a dispatch-time check is sufficient.
- Define scheduled work as explicitly central or tenant-scoped. Select eligible tenants, recheck availability at execution, define overlap and retry behavior, and release owned resources and restore unavoidable framework state after each success or failure. No unified tenant-aware scheduling mechanism is assumed from the Aureus loader.
- Scope state caches to tenants and invalidate them after lifecycle changes. Verify tenant A enabled / tenant B disabled with cached routes and reused workers, including direct actions, queued work, scheduled execution, migrations, and failure recovery.

Do not build a universal resource scanner. Register views, translations, components, assets and bindings through documented provider APIs. Keep business effects in direct calls. Specialized contribution registries require a concrete consumer. Module settings and permission catalogues remain package-owned, with runtime availability and authorization applied to their consumers.

Phase 4 extends the single eligibility policy used by setup, normal execution and pending checks. Phase 5 must reuse the tested provisioning operation. Neither phase introduces an alternative Core, loader or migration runner.
