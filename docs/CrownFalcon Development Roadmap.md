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

**Tenant infrastructure completed — 2026-10-05:** All twelve steps are complete. Steps 7–11 provide isolated PostgreSQL/Redis and application/worker tests. Step 12 completes real Nginx and shared asset checks, fresh-volume startup, persistence and pending-job recovery after container recreation, full regression, and developer-confirmed browser checks. The reported suite passed 114 tests and 2,803 assertions without skips. See the [completion record](features/tenant-infrastructure/implementation.md#step-12-completion-record). The next feature remains for the developer to select; this does not change the active feature pointer.

This sequence is the proposed replacement for the SSOT’s existing milestone order. The specification remains unchanged until a separate documentation update.
