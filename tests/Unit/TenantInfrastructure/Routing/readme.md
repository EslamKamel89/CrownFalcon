# Routing unit tests

Pure host parsing or matching logic, if extracted into standalone code. HTTP routing, middleware, tenant resolution, and database switching remain feature tests in Step 9.

This folder mirrors the feature-test organization. Add unit tests only when independent logic warrants them; do not duplicate integration tests or refactor production code solely to fill this folder.

See the [tenant infrastructure plan](../../../../docs/features/step-1-tenant-infrastructure/implementation.md). No unit tests are implemented here yet.
