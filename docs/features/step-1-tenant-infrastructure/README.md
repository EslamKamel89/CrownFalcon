# Tenant Infrastructure

> **Historical Phase 1 · Complete.** The original verification applies to this version only. Use [Phase 3](../step-3-simplified-architecture-and-core-reconstruction/README.md) for the reconstruction and outstanding work. Earlier workflow, package choices and sequencing below are retained for reference.

## Objective

Build a reproducible Docker development environment and implement tenant infrastructure in twelve small, independently verifiable milestones.

A developer must be able to create a tenant with one command and immediately access its subdomain without changing DNS or Nginx configuration. Each tenant must have an isolated PostgreSQL database and restricted login, with isolation extending to sessions, cache, private files, and queued jobs.

## Status

- **Plan:** Approved.
- **Implementation:** All twelve steps completed. Step 12 and tenant infrastructure completed on 2026-10-05 following diff review, reported automated verification, and developer confirmation of all manual browser checks. See the [Step 12 completion record](implementation.md#step-12-completion-record).
- **Next milestone:** None within this completed feature. See [Current feature](../../CURRENT_FEATURE.md).
- **Verification:** Seeding and Filament login were reported successful; remaining Step 1 runtime checks are assumed passing by explicit developer instruction, not independently observed. See the [Step 1 record](implementation.md#step-1-completion-record). Step 2 has supplied HTTP/asset results and confirmed browser, authentication, and restart checks; see its [completion record](implementation.md#step-2-completion-record).

The [implementation plan](implementation.md) contains the work, immediate checks, and expected output for each milestone. Complete and verify one milestone before proceeding to the next.

## Implementation Workflow

ChatGPT Work generates one implementation Markdown file at a time in `implementations/step-1-tenant-infrastructure/`, using `step-NN-short-description.md`. The [Step 1 implementation file](../../../implementations/step-1-tenant-infrastructure/step-01-run-laravel-with-postgresql-in-docker.md) was generated and manually implemented with the accepted changes recorded below. Its earlier instructions are superseded where they differ from this record. The [Step 2 implementation file](../../../implementations/step-1-tenant-infrastructure/step-02-nginx-and-wildcard-subdomains.md) has been manually implemented and reviewed. The [Step 3 implementation file](../../../implementations/step-1-tenant-infrastructure/step-03-create-tenant-database-and-login.md) has also been manually implemented and reviewed, with its encryption requirement superseded by the decision below. The [Step 4 implementation file](../../../implementations/step-1-tenant-infrastructure/step-04-connect-tenant-subdomains-to-databases.md) has been manually implemented and reviewed, with the shared User model decision recorded below superseding its central-only User instructions. The [Step 5 implementation file](../../../implementations/step-1-tenant-infrastructure/step-05-isolate-cache-sessions-and-files.md) has been manually implemented and reviewed. The [Step 6 implementation file](../../../implementations/step-1-tenant-infrastructure/step-06-run-tenant-aware-background-jobs.md) has been manually implemented and reviewed. The [Step 7 implementation file](../../../implementations/step-1-tenant-infrastructure/step-07-isolated-testing-environment-and-platform-infrastructure.md) has been manually implemented and reviewed, with the accepted environment changes recorded below. The [Step 8 implementation file](../../../implementations/step-1-tenant-infrastructure/step-08-test-tenant-provisioning-and-database-isolation.md) has been manually implemented and reviewed. The [Step 9 implementation file](../../../implementations/step-1-tenant-infrastructure/step-09-test-subdomain-routing-and-request-isolation.md) has been manually implemented and reviewed for its application-test scope; its real Nginx checks move to Step 12. The [Step 10 implementation file](../../../implementations/step-1-tenant-infrastructure/step-10-test-cache-sessions-and-private-files.md) has been manually implemented and reviewed, with the Redis failure-test correction recorded below. The [Step 11 implementation file](../../../implementations/step-1-tenant-infrastructure/step-11-test-queues-and-worker-lifecycle.md) has been manually implemented and reviewed with the accepted worker coordination changes below. The [Step 12 implementation file](../../../implementations/step-1-tenant-infrastructure/step-12-fresh-setup-and-full-regression.md) has been implemented and reviewed, including directly applied remaining checks authorized by the developer. Automated verification and manual browser checks are confirmed complete.

The developer reads the file, implements it manually, runs its checks, and pastes the diff and verification results into the ChatGPT Work discussion. ChatGPT Work reviews the actual changes and advances only after findings are resolved and the required checks pass.

During generation, only that step's implementation file is created. During review, no files are edited. Updates to this plan, progress, or the current-feature pointer require a documentation request. See the [development workflow](../../my%20ai%20assisted%20workflow.md) for the full flow.

## Agreed Approach

Use the existing Laravel and Stancl Tenancy setup. Keep one local Docker Compose stack, one shared PHP image, and straightforward configuration. Add services only when their milestone needs them. Prefer Stancl's documented recommendations, bootstrappers, and middleware; keep custom behavior limited to required gaps and explain deviations.

| Concern | Decision |
| --- | --- |
| Local runtime | Docker Compose; PHP 8.4 with PHP-FPM |
| Web entry point | Nginx forwarding to PHP-FPM over an internal Docker network |
| Application instances | One; no separate load-balancer service yet |
| Database | PostgreSQL 18 with pgvector enabled in the platform and tenant databases |
| Database isolation | One platform database; one database and restricted login per tenant |
| Tenancy implementation | Existing Stancl Tenancy package |
| Platform domain | `localhost` |
| Tenant addressing | Dynamic, single-level subdomains such as `acme.localhost` |
| Local DNS | Browser loopback handling for `*.localhost`; verify in a current Chrome or Firefox, without custom DNS setup |
| Local protocol | HTTP initially |
| Shared state | Redis for cache, sessions, and queues, with explicit connection boundaries |
| Shared assets | Preserve the existing `npm run build` workflow; Nginx serves `public/build` for all tenants. No separate Vite service, configuration, or per-tenant build |
| Development tenant creation | A local/test-only Artisan command |
| Verification | Immediate checks in every step; isolated PostgreSQL/Redis and Pest coverage in Steps 7–11, followed by fresh setup and full regression in Step 12 |

Pin container image versions and preserve existing dependency lockfiles. For local development, PostgreSQL administration uses `POSTGRES_PASSWORD` from `.env`; the separate secret-file approach was removed. Laravel connects using a separate restricted application role. The source-mounted `.env` is accessible inside the app container, so role separation does not imply that administration credentials are inaccessible there. Production credential handling remains part of later deployment work.

### Implemented in Step 1

- `docker-compose.yaml` starts PostgreSQL/pgvector, PHP-FPM, and basic Nginx browser access on port 8000. At Step 1, PostgreSQL and PHP-FPM had no published host ports; Step 3 adds local-only PostgreSQL access for pgAdmin.
- The app entrypoint installs and validates dependencies, clears configuration cache, and applies pending central migrations before starting PHP-FPM. Seeding remains manual.
- PostgreSQL initialization creates the platform database, restricted role, and vector extension on fresh storage; a named volume preserves data.
- Administration credentials use `.env`. No secret file, host `start.sh`, or `LOCAL_UID`/`LOCAL_GID` configuration is required; Compose user matching is currently omitted.
- At Step 1 completion, cache, sessions, and queues used the database. Step 5 has since moved cache and sessions to Redis; Step 6 has moved queue transport to Redis.

Step 2 implements the localhost domain boundary and shared asset serving. Step 3 adds command-driven tenant provisioning. Step 4 connects registered tenant subdomains to their databases; unknown tenants remain 404 responses. Step 5 adds Redis cache/session isolation and private-file isolation. The existing asset workflow is preserved; a separate load balancer remains deferred.

Dynamic subdomain support has no fixed list of tenants in DNS or Nginx. The two tenants used in verification are examples for proving isolation, not a tenant limit.

### Implemented in Step 3

The existing app container can create tenant databases, restricted logins, pgvector, and subdomain registrations. Repeated healthy creation preserves data; failures restore central context and clean up resources created by the attempt. At Step 3 completion, only the database tenancy bootstrapper was enabled; Step 5 adds cache, filesystem, and Redis bootstrappers. PostgreSQL is published as `127.0.0.1:5432:5432` for local pgAdmin access.

The developer confirmed all applicable verification checks passed. The earlier encryption assertion is no longer a completion requirement; hidden serialization remains required. See the [Step 3 completion record](implementation.md#step-3-completion-record).

### Implemented in Step 4

`HandleTenantRequests` replaces the temporary platform-only guard. It validates single-level subdomains, permits only tenant-domain routes on tenant hosts, initializes Stancl tenancy, opens the tenant database connection, and restores central context after normal and failed requests. The landing page was stateless in Step 4 and shows tenant identity and uses the existing shared compiled assets. Platform routes and Filament remain restricted to the platform domain.

One `App\Models\User` model follows the active database connection: central on platform requests and tenant during tenant requests. Model code is shared; records and authentication are not synchronized. Tenant user tables and authentication remain deferred. At Step 4 completion, platform session, cache, and queue storage used central database connections. Step 5 moves cache and sessions to isolated Redis storage; Step 6 moves queue transport to Redis while failed-job metadata stays central.

The developer confirmed all Step 4 checks passed; runtime checks were not independently rerun during review. See the [Step 4 completion record](implementation.md#step-4-completion-record).

### Implemented in Step 5

Redis runs internally with a healthcheck, append-only persistence, and a named volume. Cache and sessions use separate Redis connections; a third, unprefixed connection now carries queue transport following Step 6.

Stancl's cache tags isolate tenant cache, and `RedisTenancyBootstrapper` prefixes only the sessions connection. Tenant routes now use `web` and `ScopeSessions`, with host-only cookies. Private files use tenant-specific `local` disk roots; public storage and compiled assets remain shared. Public tenant-asset routes and automatic local-disk serving are disabled.

Request cleanup clears resolved session/auth state. `BootstrapTenancySafely` limits cleanup to completed bootstrappers when initialization fails. The developer confirmed all isolation, failure recovery, browser, restart, and provisioning checks passed; runtime checks were not independently rerun during review. See the [Step 5 completion record](implementation.md#step-5-completion-record).

### Implemented in Step 6

Separate platform and tenant workers share the app PHP image and wait for app initialization. Both use the unprefixed Redis queue connection, with distinct queue names. Stancl's `QueueTenancyBootstrapper` carries tenant identity and initializes job context; central jobs stay central, and failed-job metadata remains in PostgreSQL's central database.

Small queue hooks reject tenant dispatch without initialized tenancy and clear tenancy/session/auth state after every attempt, including retryable failures. The developer confirmed all Step 6 checks passed; runtime checks were not independently rerun during review. See the [completion record](implementation.md#step-6-completion-record), including the non-functional cleanup note.

### Implemented in Step 7

Pest runs against separate PostgreSQL/pgvector and Redis services, using a disposable application copy and a read-only source mount. Platform tests cover migrations, restricted database privileges, vector queries, Redis connections, and owned tenant fixture cleanup. Unit tests reject unsafe test targets before Laravel boots.

Tests intentionally inherit the main `.env` so changes to application configuration can surface failures. Overrides isolate database/Redis targets and credentials, set `APP_ENV=testing`, and prevent external mail/broadcast delivery. Required behavior should be asserted rather than silently overridden; configurable settings should drive the tests. Test-only shutdown uses `down --volumes`.

The developer confirmed successful verification. See the [Step 7 completion record](implementation.md#step-7-completion-record) for the coverage checklist and follow-ups resolved in Step 8. Runtime checks were not independently rerun during review.

### Implemented in Step 8

Real PostgreSQL tests cover provisioning, tenant-only migrations, pgvector, restricted logins, cross-database denial, hidden credentials, label/environment restrictions, repeat creation, and refusal to rebuild unhealthy tenants. Failure tests verify resource preservation, cleanup, central restoration, and lock release. A concurrency test observes two real Artisan processes waiting on the same advisory lock before verifying that only one tenant is created.

Step 7's follow-ups are resolved: rejected configuration values are redacted, with a regression test, and configuration assertions preserve the deliberate main `.env` inheritance. The developer confirmed all tests passed; runtime tests were not independently rerun. See the [Step 8 completion record](implementation.md#step-8-completion-record).

### Implemented in Step 9

Application HTTP tests cover platform and tenant hosts, endpoint restrictions, tenant database selection, central registry access, and restoration after successful requests, controller exceptions, and broken credentials. The developer confirmed all implemented tests passed; runtime tests were not independently rerun.

Real Nginx checks were skipped and explicitly moved to Step 12 by agreement. The placeholder was skipped at Step 9; Step 12 now replaces it with real Nginx coverage. See the [Step 9 completion record](implementation.md#step-9-completion-record).

### Implemented in Step 10

Tests cover cache and context-lock isolation, session IDs and cookie replay, platform authentication and logout, private files and shared public storage, and restoration after controller and bootstrap failures. `context_lock()` scopes lock names explicitly while retaining Laravel's locking implementation. The Redis failure test recreates the manager to apply changed configuration and restores the original manager afterward.

The developer confirmed all tests passed; review syntax checks passed, and runtime tests were not independently rerun. See the [Step 10 completion record](implementation.md#step-10-completion-record). Actual Nginx protection and compiled-asset delivery were subsequently verified in Step 12.

### Implemented in Step 11

One testing Compose file now includes the development service structure plus the Pest runner, with isolated volumes and a shared application copy. Queue tests cover Stancl payloads, database and shared-state isolation, transactions, retries, terminal failures, invalid tenants, and cleanup after every attempt. Parity checks run in Pest.

The lifecycle test controls real Compose workers through a test-only startup gate and Laravel's graceful restart signal. The wait loop recreates paused markers after app startup removes them. The developer confirmed the complete suite passed after this fix. See the [completion record](implementation.md#step-11-completion-record). Actual container recreation and deferred Nginx checks were subsequently verified in Step 12.

## Scope

This feature includes:

- A working Docker development environment with Nginx, PostgreSQL/pgvector, and Redis, preserving the existing frontend tooling.
- A tenant registry with connection credentials hidden from model serialization. Credentials remain plaintext for current development by explicit developer decision; encryption is deferred.
- An explicit development command that creates a tenant database, restricted login, and subdomain registration.
- Subdomain identification, database switching, and central-context restoration.
- Isolation of tenant databases, sessions, cache, private files, and queued jobs.
- Immediate verification of each milestone, automated coverage of all accepted behavior from Steps 1–6, and a documented setup that works from a fresh checkout.

Keep the admin panel, tenant registry, and platform state central. The shared User model follows the active connection, with separate records in each database. Do not introduce a business module just to demonstrate tenancy.

## Completed Milestones

All twelve milestones are complete. Steps 7–11 cover the testing foundation, provisioning, application requests, shared-state isolation, and queue/worker behavior. Step 12 completes real Nginx coverage, persistence across container recreation, fresh setup checks, full regression, and manual browser verification.

Step 12 uses the single `docker-compose.testing.yaml`, preserving the development service structure, isolated data/storage, main `.env` inheritance, and controlled worker startup. No separate web-testing Compose file was added. See the [accepted stack decision](implementation.md#accepted-testing-stack-decision--steps-1112) and [completion record](implementation.md#step-12-completion-record).

## Work Deferred

The following remain separate tasks:

- Tenant credential encryption, deferred by the developer; it is not a requirement for the current step.
- Production deployment files and production image packaging.
- HTTPS, a load-balancer VPS, multiple application instances, and private networking between VPSs.
- Production backup and restore verification.
- Tenant authentication and tenant Filament panels.
- Core and business modules.
- Automated customer onboarding, general-purpose provisioning, and billing.

The development service boundaries and runtime versions must remain suitable for later production packaging. Use ordinary Docker Compose and Artisan commands before introducing command wrappers, and reuse Stancl rather than building a custom tenancy framework.

## Definition of Done

The following completion criteria are satisfied on the evidence recorded for each step:

- A fresh checkout can start the documented Docker environment.
- New tenant subdomains work without DNS or Nginx changes.
- Every tenant has a separate PostgreSQL database and restricted login.
- pgvector works in the platform and tenant databases.
- Requests, sessions, cache, private files, and jobs remain isolated.
- Steps 7–11 pass against isolated test services, with every accepted behavior from Steps 1–6 mapped to a named test or infrastructure check. Step 12 passes the deferred real Nginx tests without skips, fresh-setup checks, and full regression verification.
- Every milestone has passing verification evidence. Step 1 currently uses the developer-authorized assumption recorded above; this is not independently observed runtime evidence.

## Project Context

- [Current feature](../../CURRENT_FEATURE.md)
- [Development workflow](../../my%20ai%20assisted%20workflow.md)
- [Business Operating System specification](../../Business%20Operating%20System%20Spec.md)
- [Development roadmap](../../CrownFalcon%20Development%20Roadmap.md)

The repository remains the implementation source of truth. Completed work is identified explicitly above; remaining scope describes approved intent, not implemented capabilities.

## Development setup and verification

Prerequisites: Docker with Compose v2, Git, and a Node version supported by the committed Vite dependency. Run commands from the repository root. Preserve `composer.lock` and `package-lock.json`.

### First startup

Create `.env` only if it does not exist. Preserve an existing `APP_KEY`.

```bash
test -f .env || cp .env.example .env
npm ci
npm run build
docker compose up --build -d --wait --wait-timeout 240
```

For a new `.env` with an empty `APP_KEY`, generate it once:

```bash
docker compose exec app php artisan key:generate --no-interaction
docker compose restart worker-central worker-tenant
```

The app entrypoint installs Composer dependencies and applies pending **central** migrations before PHP-FPM starts. PostgreSQL creates the platform database, restricted role and vector extension only on fresh database storage. Seeding is manual.

On a fresh platform database only:

```bash
docker compose exec app php artisan db:seed --no-interaction
docker compose exec app php artisan tenants:create-local acme --no-interaction
docker compose exec app php artisan tenants:create-local beta --no-interaction
```

The current seeder creates `admin@gmail.com` with the factory's local password `password`; it is not idempotent. Do not seed repeatedly. Use these credentials only for local development. Tenant creation is repeat-safe for a healthy existing tenant.

In a current Chrome or Firefox, open the platform at `http://localhost:8000`, log into `/admin`, then open `http://acme.localhost:8000` and `http://beta.localhost:8000`. Check that registered tenant pages render and an unregistered subdomain returns 404. Platform admin endpoints remain unavailable on tenant hosts. Livewire scripts and valid updates are available on registered tenant subdomains; snapshots from another tenant or the platform are rejected. Browser resolution is a manual check; internal Nginx tests supply the Host header and do not verify browser DNS.

Shared CSS and JavaScript are built once with `npm run build`. Stop a running Vite dev server and remove its stale `public/hot` file before verifying the compiled build. No tenant-specific Vite configuration is needed.

### Ordinary work and shutdown

```bash
docker compose up -d
npm run build
docker compose exec app php artisan migrate:status --database=central --no-interaction
docker compose down
```

`down` preserves named PostgreSQL and Redis volumes. Restarting the app applies pending central migrations; seeding remains manual. After changing the PHP image or copied entrypoint use `docker compose up --build -d`. After changing job code restart the worker containers with `docker compose restart worker-central worker-tenant`.

### Test checks

Tests inherit application settings from the main `.env`; only isolated targets/credentials and test environment/delivery settings are overridden. Configuration drift should fail a test, not be hidden by extra overrides.

Build assets, then run the existing single test stack:

```bash
npm run build
docker compose -f docker-compose.testing.yaml up --build -d --force-recreate app nginx worker-central worker-tenant
docker compose -f docker-compose.testing.yaml run --rm tests php artisan test --compact --fail-on-skipped
docker compose -f docker-compose.testing.yaml down
```

The testing app copies source and assets when it starts. Restart/recreate it after source or asset changes. For a clean regression run without stale copied files, use `bash tests/Support/check-infrastructure.sh`. This creates its own fresh project, checks startup and persistence, recreates containers with queued work, then runs the whole suite. It removes its own test volumes on success and retains them on failure for diagnosis.

### Destructive resets

Delete only the disposable test stack's volumes when intentionally resetting tests:

```bash
docker compose -p crownfalcon-tests -f docker-compose.testing.yaml down --volumes --remove-orphans
```

**Development reset — destroys development PostgreSQL and Redis data, including tenant databases:**

```bash
docker compose -p crownfalcon -f docker-compose.yaml down --volumes --remove-orphans
```

Development private files are bind-mounted from the checkout and are not deleted by the volume reset. Never use a destructive reset as a persistence check. Editing `.env` passwords does not rotate passwords already stored in PostgreSQL; preserve them or deliberately rotate them separately.

### Step 12 completion — 2026-10-05

The developer-reported disposable fresh-stack check passed automatic migrations before Pest, manual seeding, repeat provisioning, PostgreSQL/Redis/private-file persistence, replacement of both worker containers with jobs pending, correct job execution after recreation, and rejection of app startup with invalid database credentials. The complete suite passed: **114 tests, 2,803 assertions, no skipped tests**. Pint, PHP/Bash syntax checks and the compiled asset build passed. This run used `--skip-build` with the existing testing PHP image; every runtime check used fresh isolated volumes, removed on success. Development data was preserved.

Nginx checks use testing-only routes for tenant identity/database assertions. Registered tenant hosts allow Livewire scripts and valid updates; cross-context snapshots remain rejected, and platform administration remains platform-only. The developer additionally confirmed browser wildcard subdomain resolution, platform admin login/logout, and rendered CSS/JavaScript all passed. Review found no blocking issues; PHP/Bash syntax and Compose configuration were checked independently, while the full runtime suite was not rerun during review. Step 12 and this feature are complete.
