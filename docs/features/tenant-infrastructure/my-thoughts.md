# Future Direction: Core, Tenant Management, and Modules

## Status and Scope

- This document records future architectural intent, not completed implementation.
- Do not change the current step or reorder the approved twelve-step infrastructure plan automatically.
- Plan this work separately after completing tenant infrastructure, unless explicitly instructed otherwise.
- Prefer simple implementations using the installed module package, Stancl Tenancy, Laravel, and Filament.
- The future preferences below supersede conflicting earlier thoughts in this document, but do not amend the current infrastructure plan, roadmap, or business specification.

## Module Ownership

All application functionality belongs to a module.

Outside modules:

- Docker and Nginx.
- Shared application configuration.
- Minimal bootstrap code required to register and run modules.
- Environment-level verification tooling.

**Core** is mandatory and owns the shared foundation of the Business Operating System:

- Tenant identification, isolation, registry, and provisioning.
- Platform administration.
- Platform and tenant authentication, users, roles, and permissions.
- Shared settings and module coordination.
- Related commands, jobs, middleware, migrations, Filament resources, and tests.

Business modules such as Inventory, Purchasing, and Sales own their business features and depend on Core. Core coordinates the system; it does not absorb every business module.

## Agreed Future Roadmap Sequence

Keep the two future major milestones, with basic module structure included in the first. These are roadmap milestones after tenant infrastructure, not steps in the current twelve-step infrastructure plan.

### 2. Core Foundation and Access Management

Implement in this order:

1. Establish stable module identities, provider loading, and central/tenant migration locations using the installed module package. Keep Core mandatory and available without optional module activation.
2. Move existing foundation functionality into Core incrementally, preserving behavior and passing regression tests after each move.
3. Implement platform accounts, tenant users, authentication, roles, permissions, and basic settings inside that established module structure.

Each phase must produce a testable result before proceeding: Core loads and its migration locations resolve; moved functionality retains its existing behavior; accounts and access rules work within their intended database and host boundaries.

### 3. Tenant Module Management

Build on the existing module structure and access system. Add optional module discovery, declared dependencies, tenant-specific activation/deactivation, module migrations, and access enforcement. Basic provider loading already belongs to milestone 2; this milestone adds discovery for management and tenant availability rather than introducing a second loading mechanism.

Verify dependency ordering, refusal to deactivate a required dependency, tenant-specific availability, and access enforcement as each behavior is added. Keep module availability and user permission as separate checks: activating a module does not grant every tenant user access to it.

Core must not depend on optional business modules or wait for their activation to provide authentication or module coordination. Implement authentication in its final module location from the beginning, so later activation work consumes it without requiring a structural rewrite. This sequence reduces avoidable rewrites; it does not imply that future features can never require changes.

This is the agreed direction for a later roadmap update. The existing roadmap and business specification remain unchanged by this document.

## Database and Access Boundaries

Module location does not determine database ownership.

- **Central database:** platform accounts, tenant registry, domains, provisioning state, and global platform data.
- **Tenant database:** tenant users, roles, permissions, settings, and business records.
- Preserve the shared User model’s active-connection behavior; records and authentication remain separate.
- Keep platform management routes restricted to the platform domain and authorized platform administrators.
- Preserve database, session, cache, filesystem, and queue isolation during modularization.

## Tenant Schema

Add tenant tables only when their features require them.

| Tables                                      | Requirement                                       |
| ------------------------------------------- | ------------------------------------------------- |
| `users`                                     | Tenant authentication                             |
| `password_reset_tokens`                     | Database-backed tenant password reset, if enabled |
| Roles, permissions, and relationship tables | Tenant access management                          |
| Tenant settings tables                      | When settings storage is defined                  |
| `sessions`                                  | Not needed with Redis sessions                    |
| `cache`, `cache_locks`                      | Not needed with Redis cache and locks             |
| `jobs`                                      | Not needed with Redis queue transport             |
| `failed_jobs`, `job_batches`                | Remain central under the current configuration    |

Do not copy platform migration files wholesale. The default users migration creates `users`, `password_reset_tokens`, and `sessions` together, which is not the required tenant schema.

During the future Core foundation and access management milestone, create a dedicated tenant authentication migration containing `users` and, if database-backed password reset is enabled, `password_reset_tokens`. Omit `sessions` because sessions use Redis. Keep the existing platform migrations in place; do not copy the cache or jobs migrations into the tenant migration directory. Apply the tenant authentication migrations to both existing and newly created tenants, and test authentication and password-reset isolation when those features are introduced.

When moving tenant migrations into Core:

- Configure Stancl’s migration paths.
- Update provisioning, migration commands, health checks, and tests consistently.
- Preserve migration identities so existing migrations do not run again accidentally.
- Apply new migrations to both existing and newly created tenants.

The current local provisioning command explicitly uses `database/migrations/tenant`; changing Stancl configuration alone is insufficient.

## Production Provisioning

Prefer reusing the existing `app/Console/Commands/CreateLocalTenant.php` provisioning implementation for production. Its detailed tests, restricted database logins, concurrency handling, repeated-attempt checks, and failure cleanup are a foundation to preserve rather than rebuild.

The command is currently restricted to local/testing by an explicit environment check, its name, and its description. That restriction describes its present entry point; it does not mean the tested provisioning logic must be discarded for production.

When production provisioning is planned, adapt this implementation for production use and make the same operation available to platform UI, commands, and background jobs. Extract shared logic into Core only where those entry points need it; avoid duplicating or rewriting the working algorithm. Rename or retain a local wrapper as appropriate. Review and deliberately update the environment restriction as part of that future work, together with the production requirements below.

Preserve:

- Separate tenant database and restricted login.
- pgvector and required tenant migrations.
- Safe repeated attempts and concurrent requests.
- Failure cleanup that preserves existing resources.

Add:

- Authorized access.
- Production credential handling.
- Provisioning status, failure reporting, and controlled retries.
- Initial tenant setup and readiness checks before access is enabled.

Reuse Stancl’s lifecycle and jobs where they satisfy these requirements. Existing passing tests support reuse; add coverage for the production entry points and requirements when they are introduced. Avoid duplicating provisioning logic across entry points.

## Filament

- Use the existing platform panel for tenant management.
- Place its resources and supporting application code in Core.
- Configure module resource discovery explicitly.
- Have UI actions call the shared provisioning operation and display its status.
- Treat tenant-facing panels and tenant authentication as separate work.
- Basic module registration does not require implementing the full module activation system immediately.

## Simple Website Modules Before Broader ERP Features

The development roadmap currently proposes these later major features:

- Business foundation modules: Products, Customers, Suppliers, and catalog features.
- Inventory management.
- Purchasing and receiving.
- Sales and stock deduction.
- MVP validation and release preparation.

For future replanning, prefer starting with a simple **Website module** and **one supporting module that Website depends on**. Use that real dependency to exercise the module dependency graph before expanding into the broader ERP features above. The supporting module's purpose and exact feature scope remain to be decided; do not invent them during tenant infrastructure.

These are major roadmap features, not Steps 8–12 of the current tenant-infrastructure plan. Complete the current infrastructure plan first. When revising the later roadmap separately, define the order of the two modules and their dependency tests, then decide where the broader business features and release validation belong. This document does not replace the roadmap's numbered steps by itself.

Keep the first implementation small. Demonstrate the dependency through discovery, tenant activation, and the relevant access/deactivation rules once those module-management features exist. Do not introduce the full ERP workflow merely to prove that modules can depend on one another.

## Aureus ERP as a Design Reference

Aureus ERP is an important reference for CrownFalcon's module system; the idea of installable modules is inspired by it.

Before designing or implementing future module discovery, dependencies, activation, or related architecture, research Aureus ERP's official documentation and source code. Study its Website module specifically before planning CrownFalcon's Website module. Prefer adapting established patterns that fit CrownFalcon over inventing equivalent mechanisms from scratch.

Record the relevant sources and explain any meaningful differences. Aureus is a reference, not evidence that CrownFalcon already implements those patterns. Preserve CrownFalcon's tenant isolation, mandatory Core module, and Stancl integration when adapting ideas.

The researched Aureus pattern supports the sequence above:

- Security and Plugin Manager are always-active core plugins; optional business plugins use their foundation. See the [official plugin architecture](https://devdocs.aureuserp.com/master/architecture/plugins.html).
- Plugin Manager marks itself with `isCore()`. The shared provider loads routes and migrations for core or installed plugins. See the [Plugin Manager provider](https://github.com/aureuserp/aureuserp/blob/master/plugins/webkul/plugin-manager/src/PluginManagerServiceProvider.php) and [shared package provider](https://github.com/aureuserp/aureuserp/blob/master/plugins/webkul/plugin-manager/src/PackageServiceProvider.php).
- Optional plugins declare dependencies; installation handles dependencies first, and uninstallation is blocked when installed dependents remain. See the [service provider documentation](https://devdocs.aureuserp.com/master/plugins/service-provider.html).

Adapt the mandatory-foundation pattern, not necessarily Aureus's exact plugin layout. These sources describe its architecture, not its historical development order, and do not establish tenant-specific activation equivalent to CrownFalcon's requirements. CrownFalcon must enforce availability per tenant rather than assume application-wide installation state is sufficient.

The term “installable modules” describes the inspiration. Under the current business specification, supported module code is already included in the deployment, and modules are activated per tenant; tenant activation does not require downloading packages through Composer. Keep that distinction unless a separate future decision explicitly changes the specification.

## Migration and Verification Rules

- Move code incrementally; preserve behavior before adding features.
- Update namespaces, registration, discovery, migration paths, and test discovery together.
- Keep application tests with their owning modules; place shared application test support in Core.
- Run relevant regression tests after each move.
- When tenant users and permissions are introduced, revise tests that currently assert those tables are absent. Preserve the requirement that only intended tenant migrations run.
- Continue generating one complete implementation file at a time, followed by manual implementation, verification, and diff review.
