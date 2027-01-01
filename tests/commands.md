# Run all CrownFalcon tests

From the checkout root on macOS or Linux, use Python 3.9 or newer, Git and a running local Docker engine with Compose v2 and BuildKit. Allow Docker access to the system temporary directory and network access for image and dependency builds. No host PHP, Composer, Node, development containers or environment file is required.

```bash
python3 tests/Support/check-infrastructure.py
```

Each invocation copies tracked and non-ignored untracked source, including pending edits. Rerun after edits to refresh the copy. The runner builds locked dependencies and assets, generates credentials, validates the private Compose project and checks unsafe inputs before starting services. Python uses only the standard library. The container entrypoint independently checks the environment before running application commands. PHP checks preparation, outage and recovery inside the app container. Follow [RUN], [PASS] and [FAIL] messages for progress.

Before migrations, the runner exercises Core on an empty database. It rebuilds configuration and route caches inside a temporary container and verifies that the cached application loads Core exactly once. The runner compares the cached and uncached `platform.home` route listings. Removing the container clears its temporary caches.

The runner calls `core:migrate-central` and prints central migration status. The Core suite temporarily adds a tenant migration inside the disposable copy. It verifies that central setup leaves the tenant table absent and that the central ledger and status exclude the tenant migration. It removes the fixture even after a failed assertion. Registry tests exercise the real central schema, validate placement, recover encrypted runtime credentials using the disposable key and verify that rejected registrations leave no partial rows. No development credentials are required.

Nginx checks use database sessions on disposable PostgreSQL. The runner checks two independent pgvector servers, a secondary outage, real platform and tenant Redis workers, rejected hosts, platform access, shared assets and persisted sessions and Redis data after container replacement.

After recovery, the runner creates disposable databases and restricted logins on both servers. It registers them through Core, plus a login whose database is intentionally absent. Watch for the same worker to report `A Atlas`, `unavailable`, `A Atlas` and `B Atlas` in order. A changed process, an unexpected marker or a failed check stops the run.

The [Step 08 trial](../docs/features/step-3-simplified-architecture-and-core-reconstruction/implementation.md#step-08-completion-record) runs through signed HTTP requests inside the test application. The fixture screen is unavailable over the normal Nginx routes. The runner checks those denials separately and runs focused connection checks before the full suite.

The [Step 09 provisioning check](../plugins/islamdev/core/tests/Support/provisioning-check.php) receives disposable operator credentials through standard input in a separate test container. It checks both servers, database and login collisions, rejected administrative access, pgvector, foreign database denial and cleanup after interrupted setup. Nine interruptions cover setup through successful login activation. Each checks both server inventories and the absence of a central registration. A separate interruption during cleanup verifies that an incomplete role cannot log in and the operator receives a safe warning. The focused Pest run exercises pure rules, registration, connection isolation and provisioning inputs. No operator login is passed to the app or workers.

Pest runs the Core suite serially with array sessions. Core owns the host tests and infrastructure checks. The root test directory holds shared tooling. Within `plugins/islamdev/core/tests/`, the Core suite discovers both `Feature/` and `Unit/`. Only feature tests use the host's Laravel test case. The test bootstrap rejects direct runs outside the disposable project. Use the command above for the complete run.

Failures, warnings and skipped tests return a nonzero status. Read the first failure in the terminal. The runner removes its project containers, network, volumes and temporary copy on normal exit or failure. Docker retains reusable build layers and the test PHP image. Never run this Compose file against development resources.
