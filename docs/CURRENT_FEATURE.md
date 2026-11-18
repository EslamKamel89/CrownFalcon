# Current Feature

- **Active feature:** [Core foundation and access management](features/step-2-core-foundation-and-access-management/README.md).
- **Current step:** [Step 31 — Persist tenant server assignments](features/step-2-core-foundation-and-access-management/implementation.md#step-31--persist-tenant-server-assignments) — not started.
- **Last completed:** Step 30 — Test server configuration resolution, on 2026-11-18. Applied coverage and assistant-observed focused, combined, full-suite/infrastructure checks and cleanup are recorded in the [completion record](features/step-2-core-foundation-and-access-management/implementation.md#step-30-completion-record). Steps 01–30 and the first fifteen implementation/testing pairs are complete.
- **Immediate objective:** When requested, prepare Step 31 to persist explicit tenant server assignments centrally, backfill existing tenants to their current server without moving databases or changing credentials, validate new placement and prevent ordinary reassignment. Define controlled errors for removed/unconfigured assignments; preserve the approved later integration boundaries.

Read this entry point first when starting feature work. Keep detailed scope, progress, decisions, and verification in the feature folder. An explicit user request to work on another feature takes precedence.

Update this pointer when a documentation update is requested and review plus verification support the new step. Keep completed feature folders under `docs/features/` as history.
