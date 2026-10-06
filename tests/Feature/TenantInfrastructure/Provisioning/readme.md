# Tenant provisioning and database isolation

Planned coverage for Step 8 of the [tenant infrastructure plan](../../../../docs/features/step-1-tenant-infrastructure/implementation.md).

- Tenant database, restricted role, domain registration, pgvector, and tenant-only migrations.
- Valid and invalid labels, environment restrictions, central-context requirements, and invalid configuration.
- Repeated and concurrent creation, unhealthy existing tenants, and pending migrations.
- Failure cleanup, lock release, central-context restoration, and preservation of existing resources.
- Denial of cross-tenant/platform database access and database/role creation; hidden credential serialization.

This folder reserves the scope; tests have not been implemented here yet.
