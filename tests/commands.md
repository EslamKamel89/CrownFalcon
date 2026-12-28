# Run all CrownFalcon tests

From the checkout root on macOS or Linux, use Python 3.9 or newer, Git and a running local Docker engine with Compose v2 and BuildKit. Allow Docker access to the system temporary directory and network access for image and dependency builds. No host PHP, Composer, Node, development containers or environment file is required.

```bash
python3 tests/Support/check-infrastructure.py
```

Each invocation copies tracked and non-ignored untracked source, including pending edits. Rerun after edits to refresh the copy. The runner builds locked dependencies and assets, generates credentials, validates the private Compose project and checks unsafe inputs before starting services. Python uses only the standard library. The container entrypoint independently checks the environment before running application commands. PHP checks preparation, outage and recovery inside the app container. Follow [RUN], [PASS] and [FAIL] messages for progress.

Nginx checks use database sessions on disposable PostgreSQL. The runner checks two independent pgvector servers, a secondary outage, real platform and tenant Redis workers, rejected hosts, platform access, shared assets and persisted sessions and Redis data after container replacement. Pest then runs all configured suites serially with array sessions. Add new checks to the discovered suites or the runner so this command stays complete.

Failures, warnings and skipped tests return a nonzero status. Read the first failure in the terminal. The runner removes its project containers, network, volumes and temporary copy on normal exit or failure. Docker retains reusable build layers and the test PHP image. Never run this Compose file against development resources.
