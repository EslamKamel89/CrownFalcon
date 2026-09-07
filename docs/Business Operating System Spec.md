# CrownFalcon — Business Operating System Master Technical Specification

## 0. Document Purpose

This document is the **Single Source of Truth (SSOT)** for **CrownFalcon**, a Laravel-based Business Operating System (BOS).

It is intended to be consumed by an LLM acting as:

- software architect
- senior Laravel developer
- code reviewer
- debugging assistant
- implementation planner
- technical instructor

An LLM receiving this specification MUST treat the architectural decisions explicitly marked as **DECIDED** as constraints unless the user explicitly asks to reconsider them.

The system is intended to evolve into a reusable, modular, multi-tenant SaaS platform capable of hosting multiple business-management capabilities.

The first business domain/product built on top of the BOS is an **Inventory Management system**, but the BOS itself must remain business-domain-agnostic.

---

# 1. Product Vision

## 1.1 Core idea

The product is a **Business Operating System**, not merely an inventory application.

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

Business capabilities are implemented as independent modules.

Examples:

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
Payment
    ↓
Tenant creation
    ↓
Tenant database provisioning
    ↓
Core initialization
    ↓
Requested module activation
    ↓
Module migrations
    ↓
Module initialization
    ↓
Tenant ready
    ↓
User immediately accesses the platform
```

There should be **no manual administrator intervention** required for normal customer onboarding.

---

# 3. Technology Direction

## 3.1 Primary framework

The application is intended to use:

- Laravel
- Filament
- relational database
- queue/background jobs where appropriate
- Redis where appropriate
- Docker for development/deployment where appropriate

The exact infrastructure choices can evolve, but the architecture must remain compatible with Laravel's conventions.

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

The first implementation should therefore focus on **activation**, not package distribution.

---

# 5. Module Distribution Model

## DECIDED

All supported modules are included in the application's codebase/deployment.

Conceptually:

```text
app/
modules/
    Core/
    Products/
    Customers/
    Inventory/
    Sales/
```

or an equivalent structure.

The exact filesystem structure is not yet fixed and may be decided during implementation.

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

There should not initially be a package-management system.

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

The first module is the **Core module**.

Core is inspired conceptually by the way systems such as Frappe separate foundational platform functionality from business modules.

Core is the root dependency of the system.

Conceptually:

```text
                    Core
                     │
        ┌────────────┼────────────┐
        ↓            ↓            ↓
    Products      Customers    Suppliers
        │            │
        └──────┬─────┘
               ↓
           Inventory
               ↓
             Sales
```

Every business module should depend on Core, either explicitly or implicitly.

---

# 14. Core Responsibilities

Core should contain platform capabilities that make sense independently of business domains.

Potential Core responsibilities:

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
├── Common application configuration
├── Shared UI/navigation infrastructure
├── Base contracts/interfaces
└── Shared application services
```

Core MUST NOT become a dumping ground for business functionality.

---

# 15. Core Boundary Rule

Use this test:

> Would this capability make sense if Products, Inventory, Sales, and Accounting did not exist?

If yes, it is a candidate for Core.

If the capability exists specifically because of a business domain, it should generally be another module.

Examples:

```text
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
├── Events
├── Services
├── Filament integration
└── Extension points
```

The exact PHP interfaces/classes are not predetermined.

The implementation should be designed so every module behaves consistently.

---

# 18. Module Extension System

This is a critical architectural requirement.

Modules should be able to extend other modules without modifying their source code.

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

Instead, the architecture should provide extension mechanisms such as:

- registries
- contracts
- events
- hooks
- service providers
- dynamic relationships
- schema extension mechanisms
- Filament extension mechanisms

The exact mechanism should be chosen based on the concrete use case.

---

# 19. Module-to-Module Communication

Modules should communicate through stable contracts rather than reaching deeply into each other's internals.

Preferred:

```text
Sales
   ↓
Inventory contract/service
   ↓
Inventory
```

Avoid:

```text
Sales
   ↓
Inventory internal model implementation
   ↓
Inventory internal database details
```

Modules should expose stable APIs/services when another module needs their functionality.

---

# 20. Permissions

Core owns the authorization infrastructure.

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

At minimum:

```text
Core
├── users
├── roles
├── permissions
├── settings
├── audit/activity
└── module state as appropriate

Business modules
├── products
├── customers
├── inventory
├── sales
└── etc.
```

The exact division between platform-level and tenant-level module state must be carefully designed.

---

# 24. Tenant Isolation

A tenant must never be able to access another tenant's database or business data through normal application execution.

Tenant context must determine:

```text
current tenant
    ↓
tenant database connection
    ↓
tenant application data
```

Tenant context switching must be explicit, reliable, and testable.

---

# 25. Tenant Provisioning

The customer experience should be fully automated.

Desired flow:

```text
User
 ↓
Register
 ↓
Select subscription plan
 ↓
Complete payment
 ↓
Tenant created
 ↓
Subdomain generated
 ↓
Tenant database created
 ↓
Core migrations executed
 ↓
Required modules activated
 ↓
Module migrations executed
 ↓
Initial tenant data seeded
 ↓
Tenant owner/admin created
 ↓
Tenant marked READY
 ↓
User redirected to tenant
```

No human intervention should be required for successful normal provisioning.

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
- correct tenant context initialization

---

# 27. Provisioning Must Be Asynchronous

Tenant provisioning should NOT be implemented as one huge synchronous HTTP request.

Preferred:

```text
Payment confirmed
    ↓
ProvisionTenant job/workflow
    ↓
Create tenant
    ↓
Create database
    ↓
Run migrations
    ↓
Initialize Core
    ↓
Activate modules
    ↓
Seed data
    ↓
Create owner
    ↓
Mark READY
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

Potentially:

```text
suspended
cancelled
archived
```

later.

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

The exact pricing and limits are not yet specified.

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

---

# 32. First Business Product

The first concrete business product built using the BOS is an **Inventory Management system**.

The first target domain is small/medium businesses, initially with relevance to Egypt and the GCC.

Initial business capabilities include:

```text
Products
Categories
Units
Brands
Stock management
Stock adjustments
Stock history
Suppliers
Purchasing
Receiving
Customers
Sales
Returns
Reports
```

These should be implemented as modules where architecturally appropriate rather than automatically placing everything into one giant Inventory module.

Potential decomposition:

```text
Core
Products
Customers
Suppliers
Inventory
Purchasing
Sales
```

The final boundaries should be determined during implementation.

---

# 33. First Complete Business Workflow

Do not attempt to implement the entire ERP first.

The first meaningful vertical slice should demonstrate:

```text
Product
   ↓
Purchase
   ↓
Receive stock
   ↓
Inventory increases
   ↓
Sale
   ↓
Inventory decreases
```

This validates:

- module boundaries
- dependencies
- database architecture
- tenant isolation
- business events
- permissions
- module integration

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

Each module owns its database schema.

Conceptually:

```text
Products
└── migrations/

Inventory
└── migrations/

Sales
└── migrations/
```

When activating a module for a tenant:

```text
Resolve dependencies
    ↓
Activate dependency
    ↓
Run dependency migrations
    ↓
Activate target
    ↓
Run target migrations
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

The Module Manager is the central infrastructure component.

Responsibilities:

```text
Module discovery
Module metadata
Module registry
Module dependency resolution
Dependency validation
Activation
Deactivation
Lifecycle execution
Module state
Module migration coordination
Module registration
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

The Dependency Resolver should be a separate component from the Module Manager.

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

Core should eventually provide audit logging.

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

Business-critical state changes should eventually be auditable.

---

# 42. Events and Asynchronous Processing

The architecture should use events where modules need loose coupling.

Example:

```text
Sales Order Confirmed
        ↓
Event
        ↓
Inventory listener
        ↓
Reserve/deduct stock
```

Another example:

```text
Payment Successful
        ↓
TenantProvisioningRequested
        ↓
Provisioning worker
```

Events should be used where they genuinely reduce coupling, not merely because event-driven architecture is fashionable.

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

---

# 44. Filament Integration

Filament is expected to be the primary administrative UI framework.

Modules should be able to provide:

```text
Resources
Pages
Widgets
Actions
Navigation items
Tables
Forms
Filters
```

The Core/Module infrastructure should provide controlled registration points.

A module should not have to modify a central giant Filament file.

Preferred conceptual model:

```text
Module
   ↓
Service Provider / Registration
   ↓
Filament registration
```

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

## Milestone 1 — Module System

Build:

```text
Core
Products
```

with:

- module metadata
- module discovery
- dependency declaration
- dependency resolver
- activation
- deactivation
- migration handling
- module state

Success criterion:

```text
Products → Core
```

works correctly.

---

## Milestone 2 — Dependency Chains

Add:

```text
Customers
Inventory
Sales
```

and demonstrate:

```text
Sales
├── Inventory
│   └── Products
└── Customers
```

Success criteria:

- dependencies activate automatically
- duplicate activation is safe
- missing dependencies fail clearly
- circular dependencies fail clearly
- deactivation protects dependents

---

## Milestone 3 — Core Module

Implement:

- users
- roles
- permissions
- settings
- module registry
- audit foundation

---

## Milestone 4 — Tenant Infrastructure

Implement:

```text
Platform DB
Tenant DB
```

and:

```text
Create tenant
Create tenant database
Run Core migrations
Initialize tenant
```

---

## Milestone 5 — Module/Tenant Integration

Implement:

```text
Tenant
 ↓
Active modules
 ↓
Module activation
 ↓
Tenant-specific migrations
```

A tenant must be able to have a different set of active modules from another tenant.

---

## Milestone 6 — Automated Provisioning

Implement:

```text
Registration
 ↓
Payment
 ↓
Tenant provisioning
 ↓
Database
 ↓
Core
 ↓
Modules
 ↓
READY
```

Use asynchronous jobs for long-running operations.

---

## Milestone 7 — First Business Workflow

Implement:

```text
Products
Purchasing
Inventory
Sales
```

and prove an end-to-end workflow.

---

## Milestone 8 — Subscription Enforcement

Connect:

```text
Plan
 ↓
Subscription
 ↓
Allowed modules
 ↓
Tenant module activation
```

---

# 50. First MVP Success Definition

The BOS MVP is NOT "a complete ERP."

The MVP succeeds when this entire flow works automatically:

```text
Customer registers
       ↓
Selects plan
       ↓
Pays
       ↓
Tenant created
       ↓
Subdomain created
       ↓
Tenant database created
       ↓
Core initialized
       ↓
Requested modules activated
       ↓
Module migrations completed
       ↓
Owner account created
       ↓
Customer redirected to tenant
       ↓
Customer creates a product
       ↓
Customer performs a business workflow
```

No human operator should be required.

---

# 51. Architectural Principles

The implementation MUST follow these principles.

## Principle 1 — Keep Core small

Core is infrastructure, not a business dumping ground.

## Principle 2 — Dependency direction is downward

Business modules depend on Core.

Core does not depend on business modules.

## Principle 3 — Modules own their domains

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

## Principle 8 — Platform data is global

Account, billing, tenant provisioning, and global platform information belongs in the platform database.

## Principle 9 — Provisioning is automated

A successful payment should eventually lead to a ready-to-use tenant without human intervention.

## Principle 10 — Make operations retryable

Provisioning, activation, and background workflows should be designed for failure and retry.

## Principle 11 — Avoid premature abstraction

Do not implement a marketplace, package manager, distributed architecture, or sophisticated plugin ecosystem before the core use case requires it.

## Principle 12 — Build vertical slices

Every major milestone should produce working software.

---

# 52. Recommended Mental Model

The entire architecture can be understood as four layers:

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
│ Users / Permissions / Settings / Events     │
└──────────────────────┬──────────────────────┘
                       │
┌──────────────────────▼──────────────────────┐
│               Business Modules              │
│                                             │
│ Products / Inventory / Sales / Accounting   │
└─────────────────────────────────────────────┘
```

---

# 53. LLM Implementation Rules

When an LLM is asked to implement this project:

1. Do not redesign the architecture unnecessarily.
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
15. Prefer Laravel-native mechanisms where appropriate.
16. Do not introduce unnecessary packages when the functionality is simple enough to implement cleanly.
17. Explain architectural decisions before implementing complex infrastructure.
18. When changing an existing subsystem, preserve unrelated behavior.
19. Prefer incremental implementation over creating the entire system at once.
20. Treat this specification as the architectural baseline, but explicitly identify conflicts or ambiguities rather than silently inventing requirements.

---

# 54. Important Future Considerations

These are expected future concerns but are NOT first-milestone requirements:

- module upgrades
- module version compatibility
- tenant migration orchestration
- subscription plan changes
- billing webhooks
- trial periods
- tenant suspension
- tenant cancellation
- backups
- tenant restoration
- custom domains
- module marketplace
- external module packages
- module licensing
- multi-vendor modules
- API exposure
- advanced audit logs
- observability
- distributed queues
- horizontal scaling
- large-scale tenant management

The architecture should avoid blocking these capabilities, but they should not drive premature complexity in the first implementation.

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
                                  Products  Inventory   Sales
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
Module registered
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
Pay
  ↓
Choose/use plan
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

The first technical priority is therefore:

> **Build the module system and dependency-aware activation mechanism first.**

The second technical priority is:

> **Build the hybrid multi-tenant infrastructure and automated tenant provisioning on top of the module system.**

The first business capability is:

> **Inventory Management**, implemented as a collection of properly bounded business modules rather than as one monolithic application.

The long-term objective is:

> **A reusable Laravel/Filament Business Operating System in which business capabilities can be composed per tenant, while platform infrastructure, tenant isolation, billing, provisioning, authorization, and module lifecycle remain centralized and reusable.**
