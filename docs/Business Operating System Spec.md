# CrownFalcon — Business Operating System Master Technical Specification

## 0. Document Purpose

This specification defines the product requirements for **CrownFalcon**, a Laravel-based Business Operating System (BOS).

It is intended to be consumed by an LLM acting as:

- software architect
- senior Laravel developer
- code reviewer
- debugging assistant
- implementation planner
- technical instructor

Treat **DECIDED** requirements as constraints. The [approved decisions](features/step-3-simplified-architecture-and-core-reconstruction/decisions.md) supersede conflicting older guidance throughout development. Ask only when an unresolved decision prevents correct work. Continue independent work.

The system is intended to evolve into a reusable, modular, multi-tenant SaaS platform capable of hosting multiple business-management capabilities.

The product being built is the **Business Operating System**. After its platform foundation, use small **Website and Blog** modules adapted from Aureus ERP's `website` and `blogs` plugins to validate it, preserving **Blog → Website**. Broader domain modules are later work, outside the BOS MVP. The BOS remains business-domain-agnostic.

This specification describes intended behavior and architecture. [Phase 1](features/step-1-tenant-infrastructure/README.md) is complete on the historical implementation. [Phase 2](features/step-2-core-foundation-and-access-management/README.md) stopped after Step 58. [Phase 3](features/step-3-simplified-architecture-and-core-reconstruction/README.md) reconstructs those behaviors from `7be1278` and completes the outstanding Core requirements. See [Current feature](CURRENT_FEATURE.md) for status, the [roadmap](CrownFalcon%20Development%20Roadmap.md) for order and the [workflow](my%20ai%20assisted%20workflow.md) for assistant-owned testing within each step.

---

# 1. Product Vision

## 1.1 Core idea

The product is a reusable **Business Operating System**. Website and Blog supply a small, real domain for proving its capabilities; they do not turn the project into a full website suite or define the platform around publishing.

The BOS provides reusable infrastructure for business applications:

- authentication
- users
- roles
- permissions
- settings
- tenancy
- subscriptions
- billing
- module management
- module dependencies
- database provisioning
- auditing
- notifications
- shared business infrastructure
- extensibility

Business capabilities are implemented as independent modules. Website and Blog are the selected validation pair. Other domain names used throughout this specification illustrate future extensibility, dependency graphs, or integration; they do not require implementing those modules for the BOS MVP.

Examples:

- Website
- Blog
- Products
- Customers
- Suppliers
- Inventory
- Purchasing
- Sales
- Accounting
- HR
- CRM
- POS
- etc.

The system must allow a tenant to activate only the capabilities it needs.

### Commercial products

**DECIDED — CrownFalcon uses one maintained codebase with independently deployable commercial products.** Each product shares the mandatory Core and can reuse business modules. Keep industry-specific behavior in modules within the same codebase so new products can launch without maintaining separate forks.

For example, a general ERP and a restaurant management product could share Inventory and Purchasing. The restaurant product could release a kitchen order feature without requiring a simultaneous ERP deployment.

## 1.2 Product Name

### DECIDED

The product name is **CrownFalcon**.

- Use the exact spelling and capitalization **CrownFalcon** in product-facing references.
- CrownFalcon names the entire platform, including Core and all business modules.
- **Business Operating System (BOS)** remains the architectural description and abbreviation used throughout this specification.

---

# 2. Primary Architectural Goal

The central architectural goal is:

> Build a modular Laravel application in which business functionality is represented by independently activatable modules with explicit dependencies, while the platform automatically provisions isolated tenants and activates the appropriate modules without human intervention.

The system should eventually support this lifecycle:

```text
User registration
    ↓
Plan selection
    ↓
Trial or paid subscription confirmed
    ↓
Tenant creation with onboarding hold
    ↓
Tenant database provisioning
    ↓
Core initialization
    ↓
Resolve required modules and dependencies
    ↓
Migrate and initialize each module before activation
    ↓
Tenant ready
    ↓
User enters the workspace when all holds are clear
```

There should be **no manual administrator intervention** required for normal customer onboarding.

---

# 3. Technology Direction

## 3.1 Primary framework

The application is intended to use:

- Laravel
- Livewire and free Flux UI components for administration and tenant workspaces
- relational database
- queue/background jobs where appropriate
- Redis where appropriate
- Docker for development/deployment where appropriate

Phase 3 retains PHP, Laravel, Livewire, Tailwind CSS, PostgreSQL, Pest and Boost. Use Redis for concrete isolation and queue needs. Phase 3 Step 02 removed Stancl Tenancy, Spatie Laravel Permission and Nwidart Laravel Modules. Follow [Decision 03](features/step-3-simplified-architecture-and-core-reconstruction/decisions.md#03--feature-ownership-data-access-and-ui) for database ownership. Use feature operations, purpose-specific repositories with explicit Query Builder connections and typed DTOs. Follow [section 44](#44-user-interface-and-module-integration) for screen ownership. There is no active login screen. Step 08 evaluates a disposable Livewire screen. Step 21 adds login pages and Step 22 enables sign-in. Keep Laravel’s authentication, validation, hashing and encryption facilities. Check the installed versions on the actual checkout.

Apply the mandatory [Simplified Architecture Rules](Simplified%20Architecture%20Rules.md) from Phase 3 onward. Follow the [explicit design rules](features/step-3-simplified-architecture-and-core-reconstruction/README.md#design-rules). Write ordinary PHP methods with visible dependencies and side effects. Resolve a trusted scope before selecting storage, pass the connection and identity explicitly, and check authorization before mutation. Keep transaction boundaries and cleanup visible. Prohibit implicit tenant switching, package method overrides for business logic, hidden listeners and unnecessary abstractions. New dependencies require an explicit justification and approval. A solo developer must be able to trace and debug each critical operation independently.

**Simplicity is the primary design rule.** Choose the smallest implementation that preserves the required behavior, safety and isolation. Use clear names and direct calls. Inject stable collaborators. At the entry point verify the inputs required for that operation, such as actor identity, scope and storage. Pass them explicitly and recheck local authority before protected effects. Business rules must not read global state, resolve the current tenant or actor through helpers, look up services in the container or depend on process defaults. Keep unavoidable framework state at the boundary and restore it on success and failure.

For example, a user ID of 7 can exist in two databases. An operation receives the verified scope, owning connection and actor identity. It checks the actor locally before writing. The previous request’s user, database or cached permissions cannot determine the outcome.

## 3.2 Aureus ERP Reference

Aureus ERP is the mandatory reference for business behavior, applicable database structures and plugin organization. Apply [Decision 02](features/step-3-simplified-architecture-and-core-reconstruction/decisions.md#02--aureus-erp-as-a-business-and-plugin-reference) before design or implementation, including configuration, infrastructure, tests, integrations, refactoring and fixes. Inspect relevant [source](https://github.com/aureuserp/aureuserp) and [developer documentation](https://github.com/aureuserp/dev-docs). Reuse verified research while applicable. Report absent equivalents or unavailable evidence accurately.

Adopt or adapt the business model, database relationships, workflows and plugin boundaries where applicable. Explain those choices and significant differences in the discussion. CrownFalcon owns its screens, execution flow and implementation. Avoid speculative compatibility layers. Check versions, licensing and database ownership before reuse.

The selected first pair comes from Aureus's Website (`website`) and Blog (`blogs`) plugins. Its [Blog provider](https://github.com/aureuserp/aureuserp/blob/master/plugins/webkul/blogs/src/BlogServiceProvider.php) declares Website as a dependency, and its [provider documentation](https://devdocs.aureuserp.com/master/plugins/service-provider.html) explains dependency-first installation and blocked removal. CrownFalcon adapts these as tenant-activated modules; application-wide plugin installation alone is insufficient.

Aureus is a reference, not proof of CrownFalcon implementation or a requirement to copy entire plugins. Preserve CrownFalcon's database and access boundaries. Supported module code remains included in the deployment; activation does not download Composer packages.

---

# 4. Fundamental Terminology

The following terminology MUST be used consistently.

## 4.1 Platform

The global BOS application.

The platform owns:

- accounts
- tenants
- subscriptions
- plans
- billing state
- tenant metadata
- domain/subdomain information
- global module availability
- provisioning state

## 4.2 Tenant

A business/customer using the BOS.

A tenant owns its own:

- users
- roles
- permissions
- settings
- business data
- active modules
- module-specific data

## 4.3 Core Module

The foundational module that every tenant requires.

Core provides platform-level functionality required by other modules.

Core is special and should not be treated exactly like an optional business module.

## 4.4 Business Module

A functional module implementing a specific business capability.

Examples:

- Products
- Customers
- Inventory
- Sales
- Purchasing

## 4.5 Module Activation

Activation means making an already-present module available to a tenant.

**IMPORTANT:**

The current architecture does NOT treat module activation as package installation.

Module source code is already part of the application/deployment.

There is intentionally NO runtime:

```bash
composer require ...
```

for activating a module.

There is intentionally NO requirement for Composer to fetch module source code from a package repository during tenant activation.

Phase 4 focuses on tenant activation of deployed code.

---

# 5. Module Distribution Model

## DECIDED

Each product deployment includes Core and all modules that product supports. Within a deployment, each tenant can activate only modules the product offers. Product deployment and tenant activation remain separate decisions.

The agreed package layout is:

```text
plugins/islamdev/
    core/
        composer.json
        src/
        database/
            migrations/
                central/
                tenant/
        resources/
        routes/
        tests/
    website/
    blogs/
```

Use `islamdev` as CrownFalcon’s package vendor: Composer names such as `islamdev/core`, `islamdev/website`, and `islamdev/blogs`, with PHP namespace roots `IslamDev\Core`, `IslamDev\Website`, and `IslamDev\Blog`. Package manifests must define the corresponding PSR-4 mappings. Aureus’s `webkul` vendor is an upstream name, not a required part of its architecture; retain it only in upstream source references.

Each package owns its Composer manifest, source, migrations, resources, routes, and tests. Website and Blog follow the same package convention as they are introduced. Modules are the product concept; packages are their code organization.

Phase 3 uses explicit Composer autoload mappings and one deliberate registration path per package. Verify clean installs, test discovery, route caching and duplicate registration protection. Core uses a package-tools provider for explicit registration. This does not require a manifest merger or automatic discovery for optional plugins.

Deployment makes code available. Activation never invokes Composer. Phase 4 owns tenant-specific module availability independent of provider registration.

**Resource registration.** Separate stable provider declarations from the screens and navigation a verified user may access. Register routes, views, assets, commands and translations consistently across tenants. Check optional availability at execution independently of permissions. Select eligible tenant migration paths explicitly for every run. Jobs and scheduled operations carry explicit scopes, release their resources and define retry behavior. See the [ownership contract](CrownFalcon%20Development%20Roadmap.md#resource-registration-and-lifecycle-ownership) for Phase 3 Core, Phase 4 optional lifecycle and Phase 5 production automation.

The important invariant is:

> Module code exists before activation.

Therefore:

```text
module exists
    ≠
module active
```

A module can exist in the application but be inactive for a tenant.

---

# 6. No Runtime Install Command

## DECIDED

Do NOT implement a Composer-based runtime installation system as the first architecture.

There should not initially be:

```bash
composer require bos/inventory
```

as part of tenant onboarding.

There should not initially be a runtime marketplace/package downloader.

There should not initially be a custom package repository.

Keep Composer and autoload setup at build time. Never download or install packages during tenant activation.

The application is deployed with its supported modules already present.

The important runtime operation is:

```text
activate module
```

and:

```text
deactivate module
```

---

# 7. Module Lifecycle

The initial lifecycle is:

```text
Available
    ↓
Inactive
    ↓
Active
```

Potential future states may include:

```text
Installed
Inactive
Active
Updating
Failed
Uninstalling
```

but these are NOT required for the initial implementation.

The initial system should keep lifecycle complexity minimal.

---

# 8. Module Activation

When a tenant activates a module:

```text
Activate Module
    ↓
Verify module exists
    ↓
Read module metadata
    ↓
Resolve dependencies
    ↓
Verify dependency compatibility
    ↓
Activate dependencies if necessary
    ↓
Run required migrations/setup
    ↓
Register module functionality
    ↓
Mark module active
```

Activation MUST be deterministic and safe to retry.

If activation fails halfway through, the system must not silently report the module as active.

---

# 9. Module Deactivation

A module may be deactivated only when doing so does not violate the dependency graph.

Example:

```text
Core
  ↑
Products
  ↑
Inventory
  ↑
Sales
```

If:

```text
Inventory → Products
```

then Products cannot be deactivated while Inventory depends on it.

Attempting:

```text
deactivate Products
```

must produce a clear dependency error.

Example conceptual response:

```text
Cannot deactivate Products.

The following active modules depend on Products:
- Inventory
- Sales
```

---

# 10. Module Dependency System

The module system MUST support dependency chains.

Example:

```text
Sales
├── Inventory
│   └── Products
└── Customers
```

Activating Sales must therefore resolve:

```text
Sales
    ↓
Inventory
    ↓
Products

Sales
    ↓
Customers
```

A valid activation order could be:

```text
Core
Products
Customers
Inventory
Sales
```

The exact ordering must be generated from the dependency graph rather than manually hardcoded.

---

# 11. Dependency Requirements

Each module should declare metadata describing:

- module identifier
- module name
- module version
- dependencies
- optional metadata
- possibly permissions
- possibly navigation entries
- possibly configuration

Conceptually:

```php
[
    'id' => 'sales',
    'name' => 'Sales',
    'version' => '1.0.0',

    'dependencies' => [
        'core' => '^1.0',
        'products' => '^1.0',
        'customers' => '^1.0',
        'inventory' => '^1.0',
    ],
]
```

The exact representation is an implementation decision.

---

# 12. Dependency Resolver

The dependency resolver must eventually support:

## Direct dependencies

```text
Sales → Inventory
```

## Transitive dependencies

```text
Sales → Inventory → Products
```

## Multiple dependencies

```text
Sales → Products
Sales → Customers
Sales → Inventory
```

## Shared dependencies

```text
Sales → Products
Inventory → Products
```

Products should only be activated once.

## Circular dependency detection

Example:

```text
A → B
B → C
C → A
```

This MUST be rejected.

## Missing dependency detection

Example:

```text
Sales → Accounting
```

when Accounting does not exist.

The system MUST report the missing module.

## Version compatibility

Eventually:

```text
Sales requires Products ^2.0
```

must reject an incompatible Products version.

The first implementation may use a simplified version system if necessary, but the architecture should not prevent proper semantic-version constraints later.

---

# 13. Core Module

## DECIDED

The foundation is **one mandatory Core package** at `plugins/islamdev/core/`. Security, Tenancy, Module Management, and Settings are separate internal responsibilities, not independently installed or activated foundation modules.

Core adapts Aureus’s mandatory foundation. Register Core explicitly through Laravel. Security and module coordination remain internal responsibilities.

Core is the root dependency of the system.

The first business dependency chain is:

```text
Blog → Website → Core
Blog → Core
```

The arrows mean “depends on.” Website can operate without Blog. Core remains available before optional activation and cannot depend on either business module.

Every business module must declare its dependency on Core explicitly.

---

# 14. Core Responsibilities

Core should contain platform capabilities that make sense independently of business domains.

Required Core ownership includes tenant identification, isolation, registry, provisioning, platform administration, platform and tenant authentication, users, roles, permissions, shared settings, and module coordination. Their commands, jobs, middleware, migrations, Livewire screens, views and application tests belong with Core.

Core capabilities, introduced as their features require them:

```text
Core
├── Users
├── Roles
├── Permissions
├── Settings
├── Module registry
├── Module activation state
├── Audit/activity infrastructure
├── Notifications infrastructure
├── Attachments/files
├── Localization infrastructure
├── Shared UI/navigation infrastructure
├── Base contracts/interfaces
└── Shared application services
```

Core MUST NOT become a dumping ground for business functionality.

All application functionality belongs to an owning module. Docker/Nginx, shared application configuration, minimal module bootstrap code, and environment-level verification tooling may remain outside modules. Keep application tests with their owning modules and shared application test support in Core.

Use Aureus as a reference for organization. Keep separate central and tenant records. Do not import unrelated company, employee or partner relationships.

Reconstruct Core in small, verified steps on the new foundation. Preserve observable behavior and existing data through supported upgrades. Keep the original implementation available separately as a reference. Complete authentication and access management before optional module activation.

---

# 15. Core Boundary Rule

Use this test:

> Would this capability make sense if Products, Inventory, Sales, and Accounting did not exist?

If yes, it is a candidate for Core.

If the capability exists specifically because of a business domain, it should generally be another module.

Examples:

```text
Website pages  → Website
Blog posts     → Blog
Users          → Core
Roles          → Core
Permissions    → Core
Settings       → Core
Audit Log      → Core

Products       → Products
Warehouses     → Inventory
Stock Moves    → Inventory
Sales Orders   → Sales
Invoices       → Sales/Accounting
```

---

# 16. Core Must Be Special

Core should have these properties:

- always available
- always active for every tenant
- cannot be deactivated
- cannot depend on business modules
- provides foundational contracts
- has minimal dependencies
- has a stable public API

Dependency direction must remain downward:

```text
Sales ──────→ Core
Inventory ──→ Core
Products ───→ Core
```

Never:

```text
Core → Sales
Core → Inventory
```

This prevents circular architectural coupling.

---

# 17. Module Contract

Each module should eventually conform to a common module contract.

Conceptually:

```text
Module
├── Identity
├── Metadata
├── Version
├── Dependencies
├── Lifecycle
├── Migrations
├── Permissions
├── Settings
├── Navigation
├── Explicit operations
├── Services
├── Livewire screens and Blade views
└── Extension points
```

These are possible responsibilities. Introduce a concrete interface, class or extension point only when required by an actual consumer.

The implementation should be designed so every module behaves consistently.

---

# 18. Module Extension System

Industry plugins may depend on general ERP plugins. General plugins must remain usable independently of every industry plugin. For example, Products can gain support for multiple barcodes while Automotive owns vehicle compatibility and the rules for matching parts to vehicles.

Reuse existing operations first. A general plugin may change to support a reusable capability or to expose a narrow extension point required by a current consumer. Introduce the extension point only alongside its first real use. Follow the [general ERP and industry plugin rules](Simplified%20Architecture%20Rules.md#general-erp-and-industry-plugins).

Example:

```text
Products
```

provides a Product entity.

Inventory may need to add:

```text
stock quantity
warehouse quantities
stock movement history
```

Sales may need:

```text
sales statistics
last sold date
```

Accounting may need:

```text
cost account
revenue account
tax configuration
```

Products should NOT contain:

```php
if (Inventory::active()) { ... }

if (Sales::active()) { ... }

if (Accounting::active()) { ... }
```

because this creates tight coupling.

Use explicit registration and ordinary calls to named operations. Introduce a contract or registry only for a demonstrated integration. Keep Livewire callbacks focused on input, explicit operation calls and display.

The exact mechanism should be chosen based on the concrete use case.

---

# 19. Module-to-Module Communication

Modules should communicate through stable contracts rather than reaching deeply into each other's internals.

Preferred:

```text
Sales
   ↓
Inventory reservation operation
   ↓
Inventory
```

Avoid:

```text
Sales
   ↓
Inventory internal repository
   ↓
Inventory internal database details
```

Call a named operation or published query on the owning module. Supply verified scope, actor and the owning connection as applicable. Keep repository implementations and tables private to the owner. Introduce a separate interface only when a concrete consumer needs it.

---

# 20. Permissions

Phase 3 uses application-owned roles and permissions in each owning database. For administration, require local admission (`core.panel.access`) and the requested capability, including on direct actions. Keep grants uncached unless measured need justifies a separate design. Preserve valid assignments during supported forward migrations, prevent self-escalation and serialize changes so that a usable administrator remains. Module availability is an additional requirement in Phase 4.

Core owns the authorization infrastructure. Module availability and user permission are separate checks: activation never grants every tenant user access.

Business modules register their own permissions.

Example:

```text
Inventory
├── inventory.view
├── inventory.create
├── inventory.update
├── inventory.delete
├── inventory.adjust
└── inventory.transfer

Sales
├── sales.view
├── sales.create
├── sales.update
├── sales.refund
└── sales.manage
```

Core owns:

```text
Users
Roles
Permissions
Role assignment
Permission checking
```

Modules own:

```text
Which permissions they need
```

---

# 21. Multi-Tenant Architecture

## DECIDED

Use a **hybrid database architecture**.

There will be:

```text
Platform Database
```

and:

```text
Tenant Database(s)
```

The platform database contains global/platform-level information.

Each tenant has its own tenant database containing tenant-specific application and business data.

Module location does not determine database ownership. Keep the default connection central. Pass the verified scope and its connection into business operations, including user queries. Restrict platform management routes to the platform domain and authorized platform administrators.

## Database-scoped user identities and references

Core Security owns the account contract. Return typed user data from explicit local queries. Restrict Eloquent to justified framework adapters such as authentication, and verify their connection and guard. The platform database and each tenant database own separate `users` tables and records managed by their respective migration paths.

Resolve the platform or tenant context before looking up or authorizing a user. Platform authentication resolves users centrally, and tenant authentication resolves users in the active tenant database. Matching IDs or emails across databases never establish shared identity or access.

Authorized administrators can suspend and restore accounts in their own scope. Suspension preserves user records and their references while revoking access in that scope. Restoration requires a fresh sign-in, and suspension must preserve at least one usable administrator. Authorized operators can recover credentials for an explicitly selected account in its own scope. Recovery revokes existing sessions and remember-me credentials while preserving roles, account suspension, tenant ownership, and tenant-wide holds. See the [Core implementation and verification plan](features/step-3-simplified-architecture-and-core-reconstruction/implementation.md#317--account-lifecycle).

Enforce direct business-record references to users with ordinary foreign keys within the owning database. For example, a tenant invoice's `created_by_user_id` references that tenant's `users.id`. Resolve the actor in that context before assigning the reference. The same rule applies to platform records and platform users.

## Database Scaling Requirements

Phase 3 reconstructs explicit placement of tenant databases across a configured set of PostgreSQL servers with stable identifiers. Persist the tenant’s assignment centrally and use it for provisioning, migrations, requests, commands, health checks, and queued jobs. Preserve recorded assignments. Backfill missing legacy placement only from a verified historical primary without moving databases. Reject ambiguous placement. Keep restricted tenant credentials separate from server administration credentials. Verify routing, isolation, retries, cleanup, failure handling without fallback, and successive jobs for different tenants in one worker using two independent PostgreSQL instances with separate storage.

Automatic balancing, failover, and relocation of existing tenants remain later work. Relocation requires its own design for data transfer, metadata, queued work, recovery, and isolation. Production provisioning must reuse Phase 3’s server selection rather than introduce another routing mechanism.

The rewrite starting commit uses one PostgreSQL service. Separate databases provide isolation but do not demonstrate multi-server placement or relocation. Scaling one tenant's own database across servers is a separate design if needed.

Plan central database write-primary and read-only replica connections later, with deliberate routing, replication-lag handling, and reads that must immediately observe writes. Read replicas do not distribute writes. Central replicas and production operational readiness remain later work. Explicit multi-server placement must be demonstrated again in Phase 3; none of these capabilities is claimed as completed or imposed retroactively on tenant infrastructure.

---

# 22. Platform Database Responsibilities

The platform database should contain information such as:

```text
users/accounts
tenants
subscriptions
plans
payments
billing state
tenant database connection metadata
tenant domain/subdomain
tenant provisioning status
global module catalog
tenant/module activation metadata
platform-level configuration
```

The exact schema will be designed during implementation.

---

# 23. Tenant Database Responsibilities

Each tenant database contains tenant-owned data.

As features are introduced, tenant-owned schema includes:

```text
Core
├── users
├── roles
├── permissions
├── settings
├── audit/activity
└── module state as appropriate

Business modules
├── website pages
├── blog posts and categories
├── products
├── customers
├── inventory
├── sales
└── etc.
```

The exact division between platform-level and tenant-level module state must be carefully designed.

Add tables only when their features require them. Provision the tenant `users` table in Step 11. Connect local account queries and introduce controlled accounts in Step 15. Add `password_reset_tokens` only if database-backed password reset is enabled. Add roles, permissions, relationships, and settings with their features. Apply new migrations to both existing and new tenants; verify authentication and password-reset isolation when introduced.

Do not copy central migrations wholesale. The default users migration also creates `sessions`; Redis sessions do not need that tenant table. Redis cache/locks and queue transport do not require tenant `cache`, `cache_locks`, or `jobs` tables. In the Phase 3 design, `failed_jobs` and `job_batches` remain central. Preserve existing platform migrations and their identities during supported upgrades.

Revise tests that assert tenant users or permissions are absent when those features arrive, preserving the guarantee that only intended tenant migrations run.

---

# 24. Tenant Isolation

A tenant must never be able to access another tenant's database or business data through normal application execution.

The operation receives a verified tenant identity and its restricted connection.

```text
verified tenant identity and central placement
    ↓
restricted connection for that tenant
    ↓
tenant application data
```

Derive context from verified inputs at the boundary. Resolve central placement for each tenant operation, explicitly pass restricted storage access and release resources on success and failure. Never switch the application-wide default. Preserve session, cache, filesystem and queue isolation even when reusing a process.

---

# 25. Tenant Provisioning

The customer experience should be fully automated. The platform records the tenant’s owner and initiating user as explicit references to platform accounts. In self-service, the initiating user is the owner. When an operator acts on behalf of another user, retain both identities. The owner’s tenant administrator account is a separate user record in the tenant database. For a new tenant it is the first local user. Existing tenants and accounts in the supported Step 07 registry require explicit owner assignment and adoption. Historical registry imports are outside this workflow. An authorized operator can transfer ownership to an explicitly designated platform owner and an eligible tenant-local administrator. Preserve the original creator and audit the change. The [ownership transfer operation](features/step-3-simplified-architecture-and-core-reconstruction/implementation.md#319--ownership-transfer) follows user and role administration. Separate tenant-local role grants continue to follow local access policy.

Core foundation delivers the reusable owner setup operation and its Artisan operator entry point. The operation composes server-aware provisioning, platform ownership, tenant-local account setup, and the local administrator grant. It supports resuming partial setup without changing the owner, server assignment, or existing credentials. Newly onboarded tenants begin under an onboarding hold. The owning flow clears it when the required setup is complete. See the [Core onboarding plan](features/step-3-simplified-architecture-and-core-reconstruction/implementation.md#316--tenant-ownership-and-onboarding).

The customer flow combines Phases 5–8. Phase 3 supplies the operator workflow and reusable Core operations. Phase 5 automates an authorized provisioning request. Phase 6 owns eligibility for a trial or subscription. Phase 7 verifies payments. Phase 8 connects these operations to registration. Under the [launch offer](CrownFalcon%20Launch%20Pricing.md), every plan includes three months without a credit card. Converting to paid service keeps the same tenant, owner, data and placement.

```text
User
 ↓
Register
 ↓
Select subscription plan
 ↓
Confirm trial eligibility or paid access
 ↓
Register tenant, subdomain, platform owner and creator under the onboarding hold
 ↓
Tenant database created
 ↓
Core migrations executed
 ↓
First tenant-local administrator created
 ↓
Migrate, initialize and activate the required modules in dependency order
 ↓
Owner credential setup or invitation prepared
 ↓
Readiness verified and only the onboarding hold cleared
 ↓
User redirected when tenant access is open
```

No human intervention should be required for successful normal provisioning.

Reuse Core’s server-aware provisioner and owner onboarding operation from authorized platform Livewire actions and background jobs. Keep the local/testing command for infrastructure fixtures. Phase 5 handles execution scheduling, credential invitations, module initialization, and production readiness.

Preserve separate databases and restricted logins, pgvector, required migrations, safe repeated/concurrent attempts, and cleanup that preserves pre-existing resources. Add authorized production access, credential handling, status/failure reporting, controlled retries, initial tenant setup, and readiness checks before access. Reuse the explicit Core operations and test every production entry point.

---

# 26. Tenant Subdomains

Each tenant should receive an automatically generated subdomain.

Conceptually:

```text
acme.example.com
company.example.com
tenant-123.example.com
```

The exact naming/slug strategy is an implementation decision.

The system must ensure:

- uniqueness
- valid hostname format
- reserved-name protection
- safe tenant lookup
- explicit verification of tenant identity and database placement

---

# 27. Provisioning Must Be Asynchronous

In Phase 5, run automated provisioning outside the customer HTTP request. Phase 3 provides explicitly invoked operator commands and reusable operations.

Preferred:

```text
Authorized setup request recorded
    ↓
ProvisionTenant job/workflow
    ↓
Register tenant and ownership under the onboarding hold
    ↓
Create database
    ↓
Run migrations
    ↓
Initialize Core under the onboarding hold
    ↓
Verify platform ownership and first local administrator
    ↓
Activate modules and seed required data
    ↓
Prepare secure credential delivery and verify readiness
    ↓
Mark READY and clear only the onboarding hold
```

Long-running work should use queues/background jobs.

---

# 28. Provisioning State Machine

Tenant provisioning should have explicit states.

Conceptually:

```text
pending
    ↓
provisioning
    ↓
ready
```

Failure states should be represented explicitly:

```text
provisioning_failed
```

Later provisioning lifecycle extensions may include cancellation and archival. Provisioning state and tenant access are separate. A ready tenant can still be under an operator hold.

Core stores onboarding and operator holds independently. An authorized operator can block or restore tenant access with a reason, and Core records the actor and change centrally. A tenant with an active hold cannot use tenant application routes, including Livewire actions from existing sessions. Platform operators retain authorized maintenance access. Each workflow clears only its own hold. Future subscription or billing policy may introduce its own hold.

The system must be able to identify exactly where provisioning failed.

---

# 29. Idempotency

Provisioning operations MUST be designed to be safely retryable.

For example, if:

```text
Database creation ✓
Core migration ✓
Inventory migration ✗
```

the system should not create a second tenant when the workflow is retried.

It should understand the existing provisioning state and continue/recover safely.

---

# 30. Subscription Architecture

Plans and modules should be separate concepts.

Do NOT make:

```text
Plan = module list
```

the fundamental domain model.

Instead:

```text
Plan
├── price
├── billing interval
├── limits
└── allowed modules/capabilities
```

Then:

```text
Subscription
    ↓
Tenant
    ↓
Enabled modules
```

Example:

```text
Starter
├── Products
└── Customers

Business
├── Products
├── Customers
├── Inventory
└── Sales

Enterprise
├── Products
├── Customers
├── Inventory
├── Sales
└── Accounting
```

The [CrownFalcon launch pricing](CrownFalcon%20Launch%20Pricing.md) sets the four founding prices and trial terms. Plan limits and module allocations remain proposals.

---

# 31. Subscription Lifecycle

The platform should eventually model:

```text
trial
active
past_due
grace_period
suspended
cancelled
archived
```

Billing state must not be scattered throughout business modules.

Subscription/billing state belongs to platform-level infrastructure.

## Payment providers

Phase 7 will use **Paddle** as the first payment provider for CrownFalcon subscriptions. This decision applies only to payments from tenants to CrownFalcon.

**Provider independence is mandatory.** Only the payment adapters and their explicit configuration and wiring may know which providers are in use. All other CrownFalcon code, including billing, UI, jobs and tenant modules, must use CrownFalcon’s own payment terms and types. It must never branch on a provider name or depend on a provider’s SDK, identifiers, payloads, statuses or errors.

Platform billing calls a small, injected payment interface limited to the operations it needs. Each adapter maps CrownFalcon references to external identifiers, calls the provider, verifies incoming notifications and translates results into CrownFalcon payment outcomes. Platform billing alone decides how verified outcomes affect subscriptions and access.

**Phase 7 acceptance check.** Replace the Paddle adapter with a test adapter through wiring alone. Run the same checkout, renewal and failed payment scenarios without changing application code or its expected outcomes. Verify that an invalid notification cannot change billing state or grant access.

---

# 32. BOS Validation Modules: Website and Blog

## DECIDED

Adapt a small scope from Aureus ERP's **Website** (`website`) and **Blog** (`blogs`) plugins as CrownFalcon's first domain modules for validating the BOS. Implement Website first, then Blog. Both depend on mandatory Core; Blog additionally depends on Website. The pair and direction are settled.

Website must work independently of Blog. Blog activation requires Website for that tenant; Website deactivation is blocked while Blog remains active. Define detailed entities, fields, UI, and adaptation boundaries during feature planning, keeping each implementation small and reviewable. Core continues to own authentication and access management.

Inventory Management and related Products, Customers, Suppliers, Purchasing, and Sales modules are possible later domain expansions. Their selection, target users, scope, and sequence require separate planning. They are not BOS MVP requirements; no stock, sales, purchasing, or accounting workflow is required to validate the platform.

---

# 33. BOS Validation Workflow

After the platform foundation, the small Website/Blog workflow provides observable proof that the BOS can host dependent domain modules:

```text
Tenant activates Website
   ↓
Tenant manages and publishes website content
   ↓
Tenant activates Blog with Website as a dependency
   ↓
Authorized user manages and publishes blog content
   ↓
Visitors access published content on that tenant's website
```

Verify independent Website operation, dependency ordering, safe repeated activation, blocked prerequisite deactivation, module permissions, intended migrations, and tenant isolation. Inactive modules must not expose their functionality. Keep public content access separate from editing permissions.

A possible later ERP slice could follow Products → Purchasing → receiving stock → inventory increase → Sales → inventory decrease. Plan that domain separately if selected; it does not gate BOS completion or release.

---

# 34. Module Versioning

Module versions should be explicit.

Example:

```text
Products 1.0.0
Inventory 1.2.0
Sales 1.0.0
```

Eventually tenants may run different module versions during upgrades.

Example:

```text
Tenant A
Products 1.0.0

Tenant B
Products 1.1.0
```

The architecture must eventually support module-specific migrations/upgrades.

This is NOT required to be fully implemented in the first milestone, but the initial architecture should not make it impossible.

---

# 35. Module Migrations

Each package owns its database schema. Keep separate `database/migrations/central/` and `database/migrations/tenant/` directories. Phase 3 establishes one explicit eligibility decision for provisioning, maintenance, pending checks and recovery. Central setup must never discover tenant paths. In Phase 3 only Core tenant migrations are eligible in production. Phase 4 adds eligible optional paths and controlled activation setup. Cover new tenants and supported forward migrations from the Step 07 registry.

Run central migrations only on the central connection. Run tenant migrations explicitly for the intended tenant on its assigned database server. Preserve migration filenames/identities when moving existing migrations so they are not executed again. Optional package migrations must obey tenant activation state, not Aureus’s application-wide installation state.

When activating a module for a tenant:

```text
Resolve dependencies
    ↓
Run dependency migrations/setup and mark dependency active
    ↓
Run target migrations/setup
    ↓
Mark target active for this tenant after setup succeeds
```

Migration ownership must remain clear.

A module should not arbitrarily modify another module's tables without a deliberate extension mechanism.

---

# 36. Module Activation and Database State

The system must distinguish:

```text
Module exists in application code
```

from:

```text
Module is active for tenant
```

and:

```text
Module schema is initialized for tenant
```

These are different states.

Conceptually:

```text
Code exists
    ↓
Available
    ↓
Requested
    ↓
Dependency validation
    ↓
Schema initialized
    ↓
Active
```

The initial implementation may simplify this representation, but the conceptual distinction must remain clear.

---

# 37. Module Manager

Module management is a Core responsibility introduced in Phase 4. Keep deployed registration stable. Check availability for the verified tenant at execution time using explicit inputs. Do not depend on process-wide installation flags, static lookups or a global current tenant. Scope any justified cache by tenant and invalidate it on lifecycle changes.

Responsibilities:

```text
Explicit registration of deployed module metadata
Module dependency resolution
Dependency validation
Activation
Deactivation
Lifecycle execution
Module state
Module migration coordination
```

It should NOT own:

- payment processing
- tenant creation
- business logic
- product logic
- sales logic

Those belong to their respective systems/modules.

---

# 38. Dependency Resolver

In Phase 4 keep dependency resolution independently testable. Pass declared dependencies and applicable state explicitly. The following names describe responsibilities and do not require one class per item.

Conceptually:

```text
ModuleManager
      ↓
DependencyResolver
      ↓
DependencyGraph
      ↓
ActivationPlan
```

This separation makes the dependency system independently testable.

The resolver should eventually support:

```text
resolve(module)
validate(graph)
detectCycles()
validateVersions()
getActivationOrder()
getDependents()
```

The exact API is not predetermined.

---

# 39. Dependency Graph Example

Given:

```text
Core: []
Products: [Core]
Customers: [Core]
Inventory: [Core, Products]
Sales: [Core, Products, Customers, Inventory]
```

The resolver should produce an order equivalent to:

```text
Core
Products
Customers
Inventory
Sales
```

Multiple valid topological orders may exist when dependencies do not constrain the relative order.

The implementation should not unnecessarily depend on one arbitrary order.

---

# 40. Deactivation Dependency Rules

Given:

```text
Sales → Inventory → Products → Core
```

valid:

```text
deactivate Sales
deactivate Inventory
deactivate Products
```

only when their dependents have already been deactivated.

Core cannot be deactivated.

The system should preferably explain why an operation is rejected.

---

# 41. Auditability

Phase 3 adds scoped audit history for Core security and onboarding operations. Store platform events centrally and tenant events in the owning tenant database. Record action, actor and scope, target, timestamp, and safe change details. Correlate related events across databases and prevent duplicate success events on retry. Exclude credentials and other secrets. Later modules reuse the writer for their own events.

The system should be able to answer:

```text
Who activated this module?
When?
For which tenant?
What changed?
Did the activation succeed?
```

Example conceptual event:

```text
Tenant: Acme
User: Ahmed
Action: Activate Module
Module: Inventory
Result: Success
Timestamp: ...
```

Core audits tenant access changes and reasons, owner onboarding and transfer, account suspension and restoration, and operator credential recovery. An audit viewer and broader domain event coverage follow their owning workflows.

---

# 42. Events and Asynchronous Processing

Coordinate business steps with ordinary calls. For example, when confirming an order requires reserving stock, the order operation calls the inventory operation explicitly and handles refusal before reporting success. Never hide stock changes behind an event or observer.

Schedule provisioning explicitly after the authorized request is durable. Recover a failed dispatch. At execution, recheck the target and the authority for that request. For customer signup, verify the trial or paid subscription. A duplicate delivery or later payment must never provision a second tenant. Record the outcome. Audit events are stored facts and must never trigger implicit business actions.

---

# 43. Business Workflow Architecture

The BOS must eventually support workflows that cross modules.

Example:

```text
Sales
  ↓
Inventory
  ↓
Payment
  ↓
Accounting
```

Each module owns its domain.

The platform provides mechanisms for coordinating cross-module behavior.

Avoid turning the Core module into a giant business workflow engine unless a real requirement emerges.

## Feature execution

A protected Livewire request must establish scope and local identity before loading protected data. Treat every field, identifier and action argument as untrusted. Validate inputs and pass explicit values into the same feature operation used by other authorized callers. The operation checks permission, owns the transaction and coordinates changes, locks and audit. Repositories use Laravel Query Builder on the supplied connection and map rows to native typed data transfer objects (DTOs). Keep connections, secrets and private DTO fields out of browser state.

For example, editing a Blog post requires an active Blog module and local edit permission. If permission is revoked after the editor opens, reject the next save and preserve the post. A visitor reading the published post has a separate public path.

---

# 44. User interface and module integration

**DECIDED — Administrative screens.** Use Livewire with Blade, Tailwind CSS and free Flux UI components for both platform administration and tenant workspaces. The initial product must work without any paid UI components or Flux Pro license. Build missing controls with Blade, Tailwind or Livewire. Verify the free component set and implementation effort in Step 08. Package changes require separate approval.

**Shared layout.** Core owns one administrative layout with the header, sidebar, language selector and page structure. Each area supplies its own authorized navigation, content and actions. Keep the platform entry at `/admin` on the platform host and the tenant entry at `/workspace` on each verified tenant host. Sharing markup never shares sessions, guards, grants, account identity or database connections. A reused worker or cached view must not retain another scope's navigation.

**Public pages.** Website and Blog render published content with Blade and Tailwind by default. Each product may have a distinct public design. Add Livewire interaction where it helps visitors. Public pages do not require the administrative layout or editing privileges. Verify the tenant host, module availability and publication state before serving content.

**Module contributions.** Each plugin explicitly registers its own routes, views, translations and components. Modules can contribute navigation, pages, widgets, tables, forms, filters and actions. Check activation and permission at execution, including on direct requests and subsequent Livewire updates. Keep business decisions in the owning operation. Core provides the layout and navigation structure without importing optional business modules.

**Delivery.** Core establishes scoped authentication before enabling interactive sign-in and protected screens in Phase 3 Step 22. User and role management require local admission and feature grants. Phase 5 automates production provisioning through the same authorized operations. Phase 8 connects registration, trial or paid eligibility and provisioning for customer onboarding.

## Interface localization

For interface localization, adopt Aureus ERP's structure: one `app.supported_locales` registry keyed by locale identifier with display/native names (`label`, `native`), optional `flag`, and explicit boolean `rtl`; environment-backed application default and translation fallback locales; package-owned `resources/lang/{locale}/` PHP catalogues with namespaced functional keys; and explicit translation registration. Core owns the shared localization foundation, initially shipping Arabic and English while allowing more configured languages. Shared presentation derives direction from metadata. Follow Aureus's supported query `lang` → session `locale` → current-user `language` → default resolution, with registry-driven current-URL query links, ignored unsupported query values, and session-only persistence of query choices. A separate self-service profile operation saves the current user's supported preference and synchronizes the session when changed. Later scoped defaults apply after query/session/user preferences and before the application default. Preserve CrownFalcon's mandatory Core ownership, platform/tenant session boundaries, deployment-configuration validation, and request/worker locale restoration. Record content translation remains later Website/Blog scope. The [feature’s pinned Aureus research and adoption record](features/step-2-core-foundation-and-access-management/implementation.md#aureus-localization-research-and-adoption) explains the upstream implementation and CrownFalcon adaptations. Phase 3 [section 3.10](features/step-3-simplified-architecture-and-core-reconstruction/implementation.md#310--localization) restores localization and profile preferences. Section 3.20 implements the three scoped settings, administration display name, default locale and display timezone. A tenant never inherits platform customizations. Display formatting must preserve stored timestamps and scheduling semantics.

---

# 45. Navigation

Modules should be able to register their navigation.

Example:

```text
Inventory
├── Products
├── Warehouses
├── Stock Movements
└── Adjustments
```

If Inventory is inactive, its navigation should not appear for that tenant.

---

# 46. Permissions and Navigation

Navigation visibility and authorization are separate concerns.

Do not assume:

```text
hidden navigation = unauthorized
```

Authorization must always be enforced at the actual action/resource/service level.

---

# 47. Security Requirements

Tenant isolation is a primary security boundary.

The system must protect against:

- cross-tenant data access
- tenant context confusion
- unauthorized module activation
- unauthorized administrative operations
- privilege escalation
- unsafe tenant database switching
- accessing inactive module functionality
- billing/subscription bypass

Never rely solely on frontend visibility for authorization.

---

# 48. What NOT to Build Initially

The first implementation should explicitly avoid unnecessary complexity.

Do NOT initially build:

- module marketplace
- runtime package downloads
- Composer-based module installation
- public plugin ecosystem
- multi-vendor plugin publishing
- automatic module code updates
- distributed plugin repository
- complicated module GUI
- microservices
- event sourcing
- CQRS everywhere
- custom dependency/package solver beyond what is actually required
- complete ERP functionality
- every possible business domain

The first objective is to prove the architecture.

---

# 49. Development Milestones

Follow the [development roadmap](CrownFalcon%20Development%20Roadmap.md) for the authoritative feature sequence:

1. Tenant infrastructure — completed historical implementation.
2. Core foundation and access management — archived through Step 58. Later steps are outstanding requirements.
3. [Simplified architecture and Core reconstruction](features/step-3-simplified-architecture-and-core-reconstruction/implementation.md) — explicit tenancy, authorization and registration, historical behavior verification and remaining Core functionality.
4. Tenant module management — dependency ordering, activation, deactivation, migration eligibility and tenant-aware execution checks.
5. Automated tenant provisioning — production orchestration using the verified Core operations.
6. Plans and subscriptions.
7. Payments and billing.
8. Customer onboarding.
9. Website — adapt Aureus’s `website` plugin.
10. Blog — adapt Aureus’s `blogs` plugin, preserving Blog → Website.
11. BOS MVP validation and release preparation with Website and Blog.

Broader domain modules, including the previously proposed ERP sequence, are deferred to separately selected and scoped work after BOS validation. They are not additional prerequisites for this MVP.

Verify Core availability without optional activation, separate migration scopes, reconstructed behavior, correct placement on two servers and access boundaries across panels, hosts and databases before Phase 4. Module management must test dependency order, safe repeated activation, missing/circular dependencies, blocked prerequisite deactivation, tenant-specific availability, and permissions separately from activation.

Follow the [shared workflow](my%20ai%20assisted%20workflow.md). Implement directly in developer-confirmed batches within each assigned checkpoint. Review and commit each accepted step with explicit authorization. The assistant writes, executes and reviews focused batch tests and broader checkpoint tests, then closes every step coverage gap before acceptance. These milestones describe future work except where explicitly recorded complete.

---

# 50. BOS MVP Success Definition

The MVP validates the Business Operating System through the small Website/Blog pair. Success requires the platform journey below, with automatic onboarding and provisioning followed by normal user publishing actions:

```text
Customer registers
       ↓
Selects a plan and starts a trial without a credit card
       ↓
Tenant, subdomain, owner and creator registered under the onboarding hold
       ↓
Tenant database created
       ↓
Core initialized and local administrator created
       ↓
Website, then Blog migrated, initialized and activated
       ↓
Readiness confirmed, onboarding hold cleared and remaining holds checked
       ↓
Eligible customer enters the workspace
       ↓
Customer publishes website and blog content
       ↓
Customer converts to paid access on the same tenant
       ↓
Published content, tenant-specific dependencies and access rules remain intact
```

No human operator should be required for normal onboarding. Validate this workflow when Website and Blog are ready, including tenant isolation, module migration and activation behavior, dependency enforcement, permissions, failure recovery, and operational readiness. The BOS MVP ends at this platform validation; broader domain products and their release checks follow only when separately selected.

---

# 51. Architectural Principles

The implementation MUST follow these principles.

## Principle 1 — Keep Core small

Core is infrastructure, not a business dumping ground.

## Principle 2 — Dependency direction is downward

Business modules depend on Core.

Core does not depend on business modules.

## Principle 3 — Modules own their domains

Website owns website content. Blog owns blogging and depends on Website.

Inventory owns inventory behavior.

Sales owns sales behavior.

Products owns products behavior.

## Principle 4 — Prefer contracts over internal coupling

A module should consume another module's public services/contracts rather than its internal implementation.

## Principle 5 — Activation is tenant-specific

A module can exist in the application but be inactive for a particular tenant.

## Principle 6 — Code is deployed once

The first architecture does not download module source code per tenant.

## Principle 7 — Tenant data is isolated

Each tenant has its own tenant database.

## Principle 8 — Platform data belongs to the platform

Store platform accounts, billing, tenant provisioning and platform-wide information in the platform database. Access these records through explicit operations. Platform-wide ownership never implies global runtime state.

## Principle 9 — Provisioning is automated

A valid trial or paid signup should lead to a ready-to-use tenant without human intervention. A payment for an existing tenant updates its subscription.

## Principle 10 — Make operations retryable

Provisioning, activation, and background workflows should be designed for failure and retry.

## Principle 11 — Avoid premature abstraction

Do not build a runtime marketplace, package downloader, automatic balancing, or sophisticated plugin ecosystem before the core use case requires it. Use explicit package registration and verify multi-server placement in Phase 3.

## Principle 12 — Build vertical slices

Group each plugin by the operations users perform. Keep input validation, typed data and screens near their feature. Share a calculation, repository or rule within its owning plugin when features need the same behavior. A UI change in one feature should not require editing unrelated features.

Every major milestone should produce working software. Arrange sections in dependency order so the developer can try a useful outcome after each one. Include a [developer trial](my%20ai%20assisted%20workflow.md#planning-around-working-capabilities) with a successful path and a safe failure.

---

# 52. Recommended Mental Model

The entire architecture can be understood as four runtime layers. These describe responsibilities and database context, not separate code ownership: platform administration and tenancy application code belong to Core; domain code belongs to business modules.

```text
┌─────────────────────────────────────────────┐
│                SaaS Platform                │
│                                             │
│ Accounts / Billing / Plans / Tenants        │
└──────────────────────┬──────────────────────┘
                       │
┌──────────────────────▼──────────────────────┐
│               Tenant Runtime                │
│                                             │
│ Tenant DB / Tenant Context / Active Modules │
└──────────────────────┬──────────────────────┘
                       │
┌──────────────────────▼──────────────────────┐
│                 Core Module                 │
│                                             │
│ Users / Permissions / Settings / Audit      │
└──────────────────────┬──────────────────────┘
                       │
┌──────────────────────▼──────────────────────┐
│               Business Modules              │
│                                             │
│ Website / Blog / Later domain modules       │
└─────────────────────────────────────────────┘
```

---

# 53. LLM Implementation Rules

When an LLM is asked to implement this project:

1. Follow the [Phase 3 design rules](features/step-3-simplified-architecture-and-core-reconstruction/README.md#design-rules). Reuse the historical capabilities through explicit operations and avoid additional redesign without approval.
2. Respect the hybrid platform/tenant database model.
3. Do not introduce Composer-based runtime module installation unless explicitly requested.
4. Treat module activation as the primary module lifecycle operation.
5. Treat Core as the root module.
6. Keep Core independent of business modules.
7. Use explicit module dependencies.
8. Resolve dependency chains automatically.
9. Detect circular dependencies.
10. Prevent deactivation of modules with active dependents.
11. Keep tenant-specific module state isolated.
12. Do not put tenant business data in the platform database.
13. Do not put platform billing/account data in tenant databases unless there is a deliberate reason.
14. Make provisioning idempotent and retryable.
15. Apply Decision 03 and section 44. Use explicit operations, Query Builder repositories, typed DTOs and the appropriate administrative or public UI.
16. Do not introduce unnecessary packages when the functionality is simple enough to implement cleanly.
17. Explain architectural decisions before implementing complex infrastructure.
18. When changing an existing subsystem, preserve unrelated behavior.
19. Prefer incremental implementation over creating the entire system at once.
20. Apply the approved decisions first when older guidance conflicts. Flag unresolved issues. Reject hidden dependencies on global state and unnecessary abstractions.
21. Apply Decision 02 before design and implementation and during review. Preserve Blog → Website as the first business pair.
22. Keep application functionality and tests with their owning modules; preserve all isolation boundaries during incremental moves.
23. Follow Decision 01 for discussion scope, batch confirmation, Git ownership, independent review and integrated testing at batch, checkpoint and step level.
24. Use Pest browser testing where browser behavior requires it and the project supports it; keep tests focused on single behaviors.
25. Preserve Phase 1 and Phase 2 documentation as history. Use updated shared documents for future requirements and workflow.

---

# 54. Important Future Considerations

The [roadmap](CrownFalcon%20Development%20Roadmap.md) already assigns tenant migrations, holds and restore rehearsals to Phase 3, trials to Phase 6 and billing notifications to Phase 7. Additional work beyond those requirements may include the following.

- module upgrades
- module version compatibility
- subscription plan changes
- tenant cancellation
- production backup scheduling and tenant restoration
- custom domains
- module marketplace
- external module packages
- module licensing
- multi-vendor modules
- API exposure
- advanced audit logs
- observability
- distributed queues
- automatic tenant database balancing, failover, and safe relocation (explicit multi-server placement is part of Phase 3)
- central write-primary/read-replica routing and consistency
- large-scale tenant management

Plan these capabilities in small production-focused steps. Explicit tenant database distribution and its dedicated tests belong to Phase 3. Advanced scaling and production operational verification remain later work, separate from completed local infrastructure. Other future concerns should not expand the first business module pair unnecessarily.

---

# 55. Final Architectural Summary

The intended BOS is:

```text
                    BUSINESS OPERATING SYSTEM
                              │
             ┌────────────────┴────────────────┐
             │                                 │
       Platform Database                 Tenant Database
             │                                 │
      ┌──────┼────────┐                  ┌─────┴─────┐
      │      │        │                  │           │
    Users  Billing  Tenants            Core     Business Modules
                                                │
                                      ┌─────────┼─────────┐
                                      ↓         ↓         ↓
                                  Website     Blog     Future domains
```

The module model is:

```text
Module code is deployed
        ↓
Module metadata declares dependencies
        ↓
Tenant requests activation
        ↓
Dependency graph resolved
        ↓
Dependencies activated first
        ↓
Migrations/setup executed
        ↓
Tenant setup verified
        ↓
Module marked active
```

The tenancy model is:

```text
Platform
    ↓
Customer
    ↓
Subscription
    ↓
Tenant
    ↓
Tenant Database
    ↓
Core
    ↓
Selected Business Modules
```

The ultimate customer experience is:

```text
Register
  ↓
Choose plan
  ↓
Pay
  ↓
Tenant automatically provisioned
  ↓
Subdomain automatically created
  ↓
Database automatically initialized
  ↓
Modules automatically activated
  ↓
Platform immediately usable
```

After the historical Phase 1 and Phase 2 work, the next technical sequence is:

> **Reconstruct and complete mandatory Core under Phase 3’s explicit architecture. Verify behavioral compatibility and developer maintainability before Phase 4 tenant module management.**

Production provisioning, subscriptions, billing, and onboarding follow the roadmap. The small domain pair used to validate the BOS is:

> **Website, then Blog**, adapted from Aureus ERP with **Blog → Website** and both depending on Core. BOS MVP validation follows this pair. Broader domain modules are separate later work.

The long-term objective is:

> **A reusable Laravel Business Operating System in which business capabilities can be composed per tenant, while platform infrastructure, tenant isolation, billing, provisioning, authorization, and module lifecycle remain centralized and reusable.**
