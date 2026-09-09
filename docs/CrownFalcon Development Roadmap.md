# CrownFalcon Development Roadmap

This roadmap defines the order of major development tasks. Each feature is planned and implemented separately; its feature documentation records actual progress.

Start with [Current feature](CURRENT_FEATURE.md) for the active priority and step. Feature documents remain under `docs/features/` throughout planning, implementation, and completion.

1. **[Tenant infrastructure](features/tenant-infrastructure/README.md)** — Platform and tenant databases, tenant identification, routing, and isolation.
2. **Core module and access management** — Platform accounts, tenant users, authentication, roles, permissions, and basic settings.
3. **Module management** — Discovery, dependencies, tenant-specific activation, deactivation, migrations, and access enforcement.
4. **Automated tenant provisioning** — Background tenant setup, Core initialization, module activation, owner creation, and recovery from failures.
5. **Plans and subscriptions** — Plans, module entitlements, limits, and subscription lifecycle.
6. **Payments and billing** — Payment integration, billing events, and subscription updates.
7. **Customer onboarding** — Registration through payment, automatic provisioning, and access to a ready tenant.
8. **Business foundation modules** — Products, Customers, Suppliers, and supporting catalog features.
9. **Inventory management** — Warehouses, stock movements, adjustments, and stock history.
10. **Purchasing and receiving** — Purchase orders and receiving goods into inventory.
11. **Sales and stock deduction** — Sales transactions connected to inventory.
12. **MVP validation and release preparation** — Complete customer journey, business workflow, security, recovery, and operational readiness.

**Planning decisions:** Establish tenancy before module management; complete SaaS onboarding before the business workflow; validate each feature within its own task.

**After tenant infrastructure:** Complete the [dedicated automated testing environment](features/tenant-infrastructure/implementation.md#deferred--automated-testing-environment) as a separate follow-up task. It has been removed from the tenant infrastructure milestones; immediate verification remains part of each infrastructure step.

This sequence is the proposed replacement for the SSOT’s existing milestone order. The specification remains unchanged until a separate documentation update.
