# Tenant-aware queues and worker lifecycle

Planned coverage for Step 11 of the [tenant infrastructure plan](../../../../docs/features/step-1-tenant-infrastructure/implementation.md).

- Real Redis dispatch and worker execution using Stancl tenant identity and initialization.
- Tenant A followed by B, central jobs dispatched from tenant context, and separate queue behavior.
- Refusal of uninitialized dispatch, missing tenants, and broken credentials without fallback writes.
- Commit/rollback dispatch, retries, terminal failures, central failed-job records, and context cleanup.
- Worker readiness, timeout versus retry interval, replacement, and pending-job survival. Keep real worker/container checks explicit.

This folder reserves the scope; tests have not been implemented here yet.
