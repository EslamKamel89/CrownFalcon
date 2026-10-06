# Test environment guard

Step 7's `TestEnvironmentTest.php` belongs here. See the [tenant infrastructure plan](../../../../docs/features/step-1-tenant-infrastructure/implementation.md).

Test rejection of unsafe environment values before Laravel boots: non-testing environment, SQLite fallback, development database/Redis targets, administrator application login, and database URL overrides. Verify a failing exit status and a useful error message without accessing development resources.

These tests exercise the standalone bootstrap guard and do not need Laravel's feature-test base class. `TestEnvironmentTest.php` is an empty placeholder; no tests have been implemented in this folder yet.
