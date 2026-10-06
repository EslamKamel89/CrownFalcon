# Provisioning unit tests

Pure validation or identifier logic extracted from provisioning, if such standalone logic is introduced. Database creation, permissions, migrations, and cleanup remain feature tests in Step 8.

This folder mirrors the feature-test organization. Add unit tests only when independent logic warrants them; do not duplicate integration tests or refactor production code solely to fill this folder.

See the [tenant infrastructure plan](../../../../docs/features/step-1-tenant-infrastructure/implementation.md). No unit tests are implemented here yet.
