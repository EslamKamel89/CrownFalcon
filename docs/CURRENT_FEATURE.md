# Current Feature

- **Active feature:** [Core foundation and access management](features/step-2-core-foundation-and-access-management/README.md).
- **Current step:** [Step 28 — Test provisioning retries, concurrency, and cleanup](features/step-2-core-foundation-and-access-management/implementation.md#step-28--test-provisioning-retries-concurrency-and-cleanup) — not started.
- **Last completed:** Step 27 — Make provisioning retry and failure contracts explicit, on 2026-11-18. Reviewed implementation and developer-confirmed passing checks are recorded in the [completion record](features/step-2-core-foundation-and-access-management/implementation.md#step-27-completion-record). Steps 01–27 and the first thirteen implementation/testing pairs are complete; Steps 27–28 await dedicated Step 28 testing.
- **Immediate objective:** When requested, prepare Step 28 dedicated coverage for provisioning retries, coordinated real-process concurrency, failure phases, resource ownership, cleanup, lock release and central restoration. Preserve the shared migration-path resolver; do not add orchestration or server selection.

Read this entry point first when starting feature work. Keep detailed scope, progress, decisions, and verification in the feature folder. An explicit user request to work on another feature takes precedence.

Update this pointer when a documentation update is requested and review plus verification support the new step. Keep completed feature folders under `docs/features/` as history.
