# Isolation unit tests

Pure key or path construction logic, if extracted into standalone code. Actual Redis, session, and filesystem isolation remain feature tests in Step 10.

This folder mirrors the feature-test organization. Add unit tests only when independent logic warrants them; do not duplicate integration tests or refactor production code solely to fill this folder.

See the [tenant infrastructure plan](../../../../docs/features/step-1-tenant-infrastructure/implementation.md). No unit tests are implemented here yet.
