# CrownFalcon Development Roadmap

This roadmap builds the Business Operating System (BOS): its reusable platform, tenant infrastructure, access management, and module lifecycle. Website and Blog are deliberately small domain modules used to validate that platform after its foundation exists. Broader domain products come later. Each feature is planned and implemented separately; its feature documentation records actual progress.

Start with [Current feature](CURRENT_FEATURE.md) for the active priority and step. Feature documents remain under `docs/features/` throughout planning, implementation, and completion.

1. **[Tenant infrastructure](features/step-1-tenant-infrastructure/README.md)** — Completed: platform and tenant databases, tenant identification, routing, and isolation.
2. **Core foundation and access management** — Build on the established Aureus-style package layout under `plugins/islamdev/<plugin>/`, Composer manifest merging, and the shared provider extending Spatie Laravel Package Tools. Establish one mandatory Core with separate central/tenant migration paths. Move the existing foundation into mandatory Core incrementally, extract a shared tenant-provisioning service for development and production, add and test tenant database placement across servers, then implement platform accounts, tenant users, authentication, roles, permissions, and basic settings there. Follow the Step 2 sequence below.
3. **Tenant module management** — Build on Step 2’s package loading: add optional package discovery for management, dependency resolution, tenant-specific activation/deactivation, migrations on the assigned database server, and access enforcement. Keep code/provider loading separate from tenant availability; replace Aureus’s global installed-state checks with tenant-aware state and caches. Core remains available independently of optional activation.
4. **Automated tenant provisioning** — Have authorized production UI actions, commands, onboarding, and background jobs call the shared Core provisioning service established in Step 2. Add orchestration, production credential configuration, status reporting, controlled retries, owner creation, module initialization, and readiness checks around that service. Preserve its tested provisioning algorithm; do not create a separate production implementation.
5. **Plans and subscriptions** — Plans, module entitlements, limits, and subscription lifecycle.
6. **Payments and billing** — Payment integration, billing events, and subscription updates.
7. **Customer onboarding** — Registration through payment, automatic provisioning, and access to a ready tenant.
8. **Website module** — Adapt Aureus ERP's `website` plugin as the first business module. Place it in `plugins/islamdev/website/`, keep the initial scope small, and establish independent tenant operation on Core. Consume the shared provider declarations, separate Filament plugin convention, tenant availability enforcement, and eligible migration resolver established in milestones 2–3; do not introduce another loading mechanism.
9. **Blog module** — Adapt Aureus ERP's `blogs` plugin in `plugins/islamdev/blogs/` with the settled dependency `Blog → Website`. Prove dependency activation, blocked Website deactivation while Blog is active, module access rules, and tenant isolation.
10. **BOS MVP validation and release preparation** — Verify the complete platform journey using Website/Blog: onboarding, provisioning, tenant isolation, dependency activation/deactivation, permissions, migrations, recovery, and operational readiness. Broader ERP modules are not required for this milestone. This regression complements verification at every earlier step.

**Later domain expansion:** Products, Customers, Suppliers, Inventory, Purchasing, and Sales are possible subsequent capabilities. Select and scope them separately after BOS validation; their previous proposed sequence is not a committed part of the BOS MVP. Any later domain release has its own validation criteria.

**Planning decisions:** Preserve completed tenant infrastructure; establish Core before optional module management; retain SaaS onboarding before the business modules; use Website then Blog as the small validation pair; defer broader domain expansion until after BOS MVP validation. Module availability and user permissions are separate checks.

Each major feature is divided into small implementation/testing pairs. Generate the implementation output first, review its diff and immediate checks, then generate its dedicated testing output. Complete testing and review before the next implementation. Follow the [development workflow](my%20ai%20assisted%20workflow.md).

**Scaling requirements:** Step 2 introduces explicit tenant database placement across PostgreSQL servers and verifies it against two independent instances. The completed single-server infrastructure does not yet demonstrate this capability. Automatic capacity balancing, relocation of existing tenants, failover, and central write-primary/read-replica support remain separate later work. Production networking and operational recovery require their own verification; Step 2 does not claim automatic scaling or production readiness. These additions are not retroactive requirements for completed tenant infrastructure.

**Tenant infrastructure completed — 2026-10-05:** All twelve steps are complete. Steps 7–11 provide isolated PostgreSQL/Redis and application/worker tests. Step 12 completes real Nginx and shared asset checks, fresh-volume startup, persistence and pending-job recovery after container recreation, full regression, and developer-confirmed browser checks. The reported suite passed 114 tests and 2,803 assertions without skips. See the [completion record](features/step-1-tenant-infrastructure/implementation.md#step-12-completion-record). The next feature remains for the developer to select; this does not change the active feature pointer.

This is the development sequence referenced by the business specification. The completed tenant-infrastructure folder remains historical; the shared specification and workflow incorporate the subsequent decisions recorded in its thoughts document. This roadmap does not select or start the next feature automatically.

## Step 2 — Core Foundation and Access Management

**Approved outcome:** A usable, tested mandatory Core with shared provisioning, isolated platform/tenant access, and tenants operating across two database servers, ready for Step 3’s optional module management.

**Localization baseline:** Follow Aureus ERP's `app.supported_locales` registry (`label`, `native`, optional `flag`, boolean `rtl`), package-owned `resources/lang/{locale}/` PHP catalogues, namespaced functional keys, and provider `->hasTranslations()` registration. The detailed plan's existing Steps 07–14 establish this foundation before access-management screens; their order and scope remain unchanged. Follow Aureus's supported query `lang` → session `locale` → user `language` → default precedence, ignoring unsupported query values and persisting query choices only in the session. Preserve CrownFalcon's mandatory Core ownership, validated deployment defaults, and platform/tenant request and worker isolation. Later scoped settings insert the owning-scope default before the application default. See the [pinned upstream findings and adoption decisions](features/step-2-core-foundation-and-access-management/implementation.md#aureus-localization-research-and-adoption).

The twelve tasks below record the milestone sequence, including completed work. Follow the [feature plan’s remaining sequence](features/step-2-core-foundation-and-access-management/implementation.md#order-of-remaining-work) for current implementation prerequisites. Each task may require several small implementation/testing pairs; these task numbers are not implementation-file numbers. Generate one requested implementation output, review its diff and immediate checks, then generate its dedicated testing output. Complete each pair before the next implementation and run existing relevant regression tests throughout. Prepare the two-server test environment when server-aware behavior begins; do not defer its tests to the final task.

1. **Establish package loading.** Adopt `plugins/islamdev/<plugin>/`, the `islamdev` Composer vendor, and the `IslamDev` PHP namespace root. Each package has its own `composer.json`, `src/`, `database/`, `resources/`, `routes/`, and `tests/`. Merge package manifests using `wikimedia/composer-merge-plugin` and establish the shared provider extending Spatie Laravel Package Tools. Replace Nwidart wiring with one tested loading mechanism. Verify autoloading and provider registration without duplicates.
2. **Establish mandatory Core.** Create `plugins/islamdev/core/` (`islamdev/core`, `IslamDev\Core`), including ownership of the shared package provider. Keep Security, Tenancy, Module Management, and Settings as distinct internal responsibilities in one package. Verify Core loads without optional activation or a populated module-state table.
3. **Separate migration and test discovery.** Establish central and tenant migration paths and package test discovery. Verify each migration scope runs only on its intended database connection. Preserve existing migration identities and prevent unintended reruns when files move. Use one shared per-operation eligible tenant migration-path resolver for execution and pending checks, initially Core only; tenant paths never enter the central migrator list.
4. **Move existing infrastructure into Core.** Move tenant models, routing/middleware, isolation behavior, jobs, commands, and their tests incrementally. Update namespaces, registration, discovery, and migration references together. Preserve existing behavior before extending it. Establish package-owned route/command declarations and ordinary Laravel provider hooks; keep cached route registration stable across tenants. Document central/tenant job targeting and restoration, and the future scheduled-task execution contract. Optional-module execution enforcement remains Step 3.
5. **Extract the provisioning service.** Move the tested logic from `app/Console/Commands/CreateLocalTenant.php` into Core’s Tenancy responsibility. One service supports development and production, owning database and restricted login creation, pgvector, migrations, tenant/domain registration, safe repeated/concurrent attempts, and failure cleanup. Keep the command as a thin local/testing caller with input handling and result presentation. Its environment restriction stays in the command; the service enforces provisioning invariants for every caller and does not depend on console interaction. Verify extraction before adding server selection.
6. **Introduce database-server assignments.** Maintain configured PostgreSQL servers with stable identifiers and persist each tenant’s explicit assignment centrally. Map existing tenants to the current server without relocating databases. Keep restricted tenant credentials separate from server administration credentials.
7. **Make provisioning and runtime server-aware.** Extend the shared service and existing Stancl integration so provisioning, migrations, health checks, requests, commands, and queued jobs consistently use the assigned server. Verify against two independent PostgreSQL instances with separate storage, including controlled failure without fallback and context restoration.
8. **Establish platform and tenant authentication.** Preserve the shared User model and separate central/tenant records under the [database-scoped user identity and reference rules](Business%20Operating%20System%20Spec.md#database-scoped-user-identities-and-references). Use the established tenant user schema to verify distinct authentication contexts and isolated sessions across database servers before connecting the platform and tenant panels. Permission-based admission follows in task 9.
9. **Implement roles and permissions.** Establish local role and permission storage, verify cache and in-memory isolation, then enforce permission-based panel admission and bootstrap administrators in each scope. Core also defines and verifies scoped account suspension and restoration, including session revocation and last-administrator protection. Task 10 exposes the management actions that use these policies.
10. **Provide the minimum administration UI.** Separate package service-provider registration from Filament plugin registration. Provide distinct platform and tenant administration boundaries by panel, host, authentication context, and database. Expose the user/access-management operations required by Step 2. Aureus’s `admin`/`customer` identities do not define these boundaries. Automated production onboarding and provisioning orchestration remain Step 4.
11. **Implement narrowly defined basic settings.** Use Aureus ERP’s settings organization and relevant settings as the starting point. Select and document the concrete settings required by Core during feature planning, with explicit platform/tenant ownership, storage, authorization, and isolation. Follow its organization of models, policies, resources, and settings without importing unrelated company/partner/employee functionality.
12. **Verify the complete Core foundation.** Verify fresh setup and compatibility with existing tenants, run the complete regression checks, and demonstrate two tenants on different database servers authenticating and using Core independently. Complete the integration checks below and resolve findings before Step 3. This final verification complements the dedicated tests after every implementation increment.

### Required High-Value Integration Checks

- Provisioning retries, concurrency, cleanup, and restoration of central context.
- Migration separation and compatibility with existing tenants.
- Requests and reused workers switching between database servers.
- Controlled failure when a selected server is unavailable, without connecting elsewhere.
- Authentication, permissions, and settings isolation, including tenants with matching user IDs or email addresses.
- Platform users and tenant users accessing only their intended administration boundaries.

### Package, Migration, and Access Tests

Use dedicated testing outputs to verify the package-loader transition, Core availability before optional module state exists, and correct package test discovery. Verify that central migration runs cannot execute tenant migrations and tenant runs cannot execute central migrations; preserve existing migration identities. Verify platform/tenant panel and authentication boundaries, separate user records, and permission/settings isolation when context changes, including reused workers. Multi-server behavior has the additional coverage below.

### Shared Provisioning Service Tests

Follow the extraction with its own testing output. Verify the service directly for successful provisioning, repeated/concurrent attempts, failure cleanup, preservation of existing resources, and central-context restoration. Verify that the command delegates to the service, preserves its observable results, and rejects use outside local/testing. Exercise the service without a console caller and confirm it has no local/testing-only restriction, using isolated test infrastructure for every database operation. Later production entry points require their own authorization and orchestration tests; the extraction does not claim full production deployment readiness.

### Dedicated Multi-Server Tests

| Behavior | Required evidence |
| --- | --- |
| Provisioning | Database, restricted login, pgvector, and required migrations are created on the selected server, without creating them on another server. |
| Connection routing | Requests, tenant-aware commands, and migrations read/write only the assigned tenant database. |
| Context switching | Requests and a reused queue worker switch between tenants on different servers and restore central context afterward. |
| Failure handling | An unknown or unavailable server produces a controlled failure; no fallback connects to another tenant or server. Subsequent healthy tenant operations still work. |
| Retries, concurrency, and cleanup | Repeated and concurrent attempts remain safe; cleanup affects only resources created by the attempt on the selected server and preserves existing resources. |
| Compatibility and isolation | Existing tenants continue to use the default server, existing isolation tests pass, and restricted credentials cannot access other tenants' databases. |

Explicit server selection is the initial placement policy. Automatic balancing, tenant relocation, failover, and central replicas are outside Step 2. Administration UI in Step 2 supports its Core capabilities. Production provisioning entry points and automated onboarding orchestration remain milestone 4; they will call the same server-aware Core provisioning service used by the development/testing command.

### Step 3 Boundary

The shared provider and package metadata conventions belong to Step 2; Step 3 extends them with tenant-specific optional module lifecycle management, not a second package loader or a separate mandatory Plugin Manager module. Register deployed code independently of individual tenant activation. Enforce availability on routes, actions, resources, and jobs using the current tenant. Tenant-state caches and in-memory lookups must not leak between tenants or reused workers. Core’s central migrations run centrally; optional tenant migrations run only against the intended tenant database/server.


### Resource Registration and Lifecycle Ownership

**Approved refinement — 2026-11-01.** Preserve completed Core implementation Steps 01–16. Apply the detailed [resource contract](features/step-2-core-foundation-and-access-management/implementation.md#resource-registration-and-availability-contract) to unstarted steps without changing completion status.

| Milestone | Responsibility |
| --- | --- |
| 2 — Core foundation | Shared provider and package declarations, ordinary Laravel hooks, separate Filament plugin, stable registration/cached routes, migration-path resolver, Core consumers, explicit command/job/context contracts and scheduler handoff |
| 3 — Tenant module management | Tenant-specific optional availability, dependencies, activation/deactivation, setup hooks and permission contributions, scoped caches, execution enforcement, eligible migrations and scheduled work |
| 4 — Automated provisioning | Authorized production callers and onboarding orchestration around the existing Core service and milestone 3 lifecycle; no duplicate provisioning or module runner |
| 8–9 — Website and Blog | Consume the existing conventions and lifecycle, preserving Blog → Website; demonstrate real module contributions and isolation |

Milestone 2 verifies that one test package can contribute a route, a panel integration, a translation, and an explicitly eligible tenant migration through Core’s conventions. Milestone 3 adds tenant-specific activation and execution checks on top of those conventions. See the [Core integration checks](features/step-2-core-foundation-and-access-management/implementation.md#step-72--test-fresh-setup-and-existing-install-upgrade).

Milestone 4 reuses the Core provisioner and the [administrator setup operation](features/step-2-core-foundation-and-access-management/implementation.md#step-57--implement-core-authorization-policies-and-administrator-bootstrap). It owns owner account creation and production onboarding. Core verifies that the existing tenant can be reused when provisioning succeeded but administrator setup was interrupted.

When Website, Blog, or a later module introduces its first direct business-record reference to a user, verify both actor resolution in the owning database and foreign-key enforcement against that database’s `users.id`. Include a matching-ID case across contexts. See the [database-scoped user rules](Business%20Operating%20System%20Spec.md#database-scoped-user-identities-and-references).

Step 3 must plan explicit implementation/testing pairs for the following before optional modules can execute:

- Apply current-tenant availability checks at routes, commands, direct panel/resource actions, and listener/observer side effects. Keep deployed registration stable and separate availability from user permissions. No provider-boot decision may freeze one tenant's activation state into cached routes or a reused worker.
- Extend the shared migration resolver with active plugins and dependency ordering. Activation uses an explicit setup scope for the new plugin and dependencies; seeders and setup hooks run deliberately on the intended database/server, never automatically during provider boot. Central migrations remain deployment-scoped.
- Define queued and in-flight job behavior when a module is deactivated, including execution-time checks, retry/cancellation policy, tenant identity, and context restoration. Specify what happens to work already running; do not assume a dispatch-time check is sufficient.
- Define scheduled work as explicitly central or tenant-scoped. Select eligible tenants, recheck availability at execution, define overlap and retry behavior, and restore context after each success/failure. No unified tenant-aware scheduling mechanism is assumed from the Aureus loader.
- Scope state caches to tenants and invalidate them after lifecycle changes. Verify tenant A enabled / tenant B disabled with cached routes and reused workers, including direct actions, queued work, scheduled execution, migrations, and failure recovery.

Do not build a universal resource scanner. Views, translations, components, assets, bindings, listeners, and observers use standard provider/package hooks; specialized contribution registries require a concrete consumer. Module settings and permission catalogues remain package-owned, with runtime availability and authorization applied to their consumers.

The existing Core sequence assigns these bounded conventions to their relevant pairs (17–24, 51–70), then verifies composition in 71–74. Step 73 is not a new architecture phase. If detailed planning reveals substantial additional behavior, explicitly add an implementation/testing pair to the unstarted sequence before generation; never hide it inside a behavior-preserving move or rewrite completed steps.
