# Current Feature

- **Active feature:** [Core foundation and access management](features/step-2-core-foundation-and-access-management/README.md).
- **Current step:** [Step 29 — Define configured database servers](features/step-2-core-foundation-and-access-management/implementation.md#step-29--define-configured-database-servers) — not started.
- **Last completed:** Step 28 — Test provisioning retries, concurrency, and cleanup, on 2026-11-18. Reviewed coverage and developer-confirmed passing checks are recorded in the [completion record](features/step-2-core-foundation-and-access-management/implementation.md#step-28-completion-record). Steps 01–28 and the first fourteen implementation/testing pairs are complete.
- **Immediate objective:** When requested, prepare Step 29 to define stable configured PostgreSQL server IDs, a compatibility default, validated connection parameters and separately supplied administrator credentials. Reject unknown/invalid configuration and URL overrides without fallback or secret disclosure; preserve restricted tenant runtime credentials.

Read this entry point first when starting feature work. Keep detailed scope, progress, decisions, and verification in the feature folder. An explicit user request to work on another feature takes precedence.

Update this pointer when a documentation update is requested and review plus verification support the new step. Keep completed feature folders under `docs/features/` as history.
