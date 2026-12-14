# Tenant Infrastructure Implementation Plan

> **Historical Phase 1 · Complete.** The original verification applies to this version only. Use [Phase 3](../step-3-simplified-architecture-and-core-reconstruction/README.md) for the reconstruction and outstanding work. Earlier workflow, package choices and sequencing below are retained for reference.

## Execution Rules

This is the approved, simplified plan for the [tenant infrastructure feature](README.md).

- ChatGPT Work inspects the current repository and generates one implementation Markdown file at a time in `implementations/step-1-tenant-infrastructure/step-NN-short-description.md`. This document remains the overall approved plan.
- The developer manually implements the current milestone, runs its immediate checks, and pastes the diff and verification results for ChatGPT Work to review.
- Resolve review findings and missing verification before generating the next numbered file. Reinspect the repository before each step; existing scaffolding is not proof that the behavior works.
- During generation, create only the requested step file. During review, describe corrections without editing application files. Do not batch-generate steps or apply their code.
- Each step file must provide complete, copy-ready working code, exact paste locations, and every required command, with no omitted implementation or undocumented follow-up work. Keep explanations minimal and necessary, following the complete-code requirements in the development workflow.
- Add services only when their milestone requires them.
- The developer verifies each step immediately with concrete browser, command, or database checks and runs existing focused tests where safely supported. Steps 7–11 add dedicated testing infrastructure and regression coverage; no check may reset or clean up unrelated development data. Run Laravel Pint after PHP changes.
- Preserve existing tests, dependency lockfiles, local data, and unrelated changes.
- Follow the project's [development workflow](../../my%20ai%20assisted%20workflow.md). Approval of this plan does not itself authorize autonomous source-code implementation.
- Update this progress table and the current-step pointer when documentation updates are requested and supported by review and verification evidence. Otherwise report the status in the discussion; generation and review do not authorize tracking-file edits.

## Progress and Verification

| Step | Milestone                                   | Status                 | Verification evidence                                                              |
| ---- | ------------------------------------------- | ---------------------- | ---------------------------------------------------------------------------------- |
| 1    | Laravel and PostgreSQL in Docker            | Completed — 2026-09-09 | [Reported results and developer-authorized assumptions](#step-1-completion-record) |
| 2    | Nginx and wildcard subdomains               | Completed — 2026-09-14 | [Reviewed diff and developer verification](#step-2-completion-record) |
| 3    | Tenant database and login creation          | Completed — 2026-09-14 | [Reviewed diff and developer-confirmed checks](#step-3-completion-record) |
| 4    | Subdomain resolution and database isolation | Completed — 2026-09-19 | [Reviewed diff and developer-confirmed checks](#step-4-completion-record) |
| 5    | Cache, session, and file isolation          | Completed — 2026-09-19 | [Reviewed diff and developer-confirmed checks](#step-5-completion-record) |
| 6    | Tenant-aware background jobs                | Completed — 2026-09-23 | [Reviewed diff and developer-confirmed checks](#step-6-completion-record) |
| 7    | Isolated testing environment and platform infrastructure | Completed — 2026-09-29 | [Reviewed diff and developer-confirmed verification](#step-7-completion-record) |
| 8    | Tenant provisioning and database isolation tests | Completed — 2026-09-30 | [Reviewed diff and developer-confirmed tests](#step-8-completion-record) |
| 9    | Subdomain routing and request isolation tests | Completed — 2026-09-30 | [Reviewed application tests; Nginx checks moved to Step 12](#step-9-completion-record) |
| 10   | Cache, session, and private-file isolation tests | Completed — 2026-10-03 | [Reviewed diff and developer-confirmed tests](#step-10-completion-record) |
| 11   | Tenant-aware queues and worker lifecycle tests | Completed — 2026-10-04 | [Reviewed diff, marker fix, and developer-confirmed full suite](#step-11-completion-record) |
| 12   | Fresh setup and full regression | Completed — 2026-10-05 | [Reviewed diff, reported automated results, and confirmed browser checks](#step-12-completion-record) |

## Step 1 — Run Laravel with PostgreSQL in Docker

### Build

- Add PHP-FPM, PostgreSQL with pgvector, and basic Nginx browser access to `docker-compose.yaml`.
- Use PHP 8.4 and PostgreSQL 18 with pinned image versions.
- Install the PHP extensions required by the existing lockfile, including PostgreSQL and Redis support.
- Configure Laravel's default connection as an explicitly named `central` PostgreSQL connection.
- Create the platform database and its restricted login.
- Enable pgvector in the platform database.
- Use persistent development storage.
- Use `POSTGRES_PASSWORD` from `.env` for local database administration, with separate restricted credentials for Laravel. Do not require a secret file.
- Initialize the application inside its container entrypoint and automatically apply pending central migrations before PHP-FPM starts. Stop startup if initialization fails; never reset development data automatically.
- Keep seeding manual. Do not require a host `start.sh` or UID/GID variables while Compose user matching is omitted.

### Verify Immediately

- Artisan runs inside Docker and connects to PostgreSQL.
- Existing migrations succeed; running them again changes nothing.
- A vector-distance query returns the expected result.
- The platform login cannot create databases or roles.
- Data survives restarting the containers.
- Manual seeding and admin login work through Nginx.

### Finished Result

Laravel and PostgreSQL work together inside Docker, with basic browser access through Nginx.

### Step 1 Completion Record

**Completed on 2026-09-09 at the developer's request.** The developer manually implemented the step and supplied the implementation diff. Completion relies on the explicit instruction to assume the remaining runtime checks pass; it does not represent independent execution of those checks by ChatGPT Work.

| Evidence                                                                            | Result and source                                                       |
| ----------------------------------------------------------------------------------- | ----------------------------------------------------------------------- |
| Manual seeding and Filament admin login through Nginx                               | Reported successful by the developer                                    |
| Laravel boot, `central` connection, and automatic migrations                        | Assumed passing by developer instruction                                |
| pgvector enabled and vector query succeeds                                          | Assumed passing by developer instruction                                |
| Application role cannot create databases or roles                                   | Assumed passing by developer instruction                                |
| Data persists across container restarts without deleting the volume                 | Assumed passing by developer instruction                                |
| Shell syntax, changed PHP syntax, Compose configuration, and diff whitespace checks | Passed during review; these are static checks, not runtime verification |

The [generated Step 1 file](../../../implementations/step-1-tenant-infrastructure/step-01-run-laravel-with-postgresql-in-docker.md) remains a historical implementation proposal. The actual repository and accepted decisions here supersede its secret-file approach, UID/GID matching, manual-migration requirement, and deferred Nginx setup. The historical Step 1 file remains unchanged. The revised Step 2 instructions are linked below.

#### Accepted Startup and Database Behavior

- Normal startup uses `docker compose up`. Use `docker compose up --build` after changing the image or its copied entrypoint. Preserve the existing `APP_KEY`.
- PostgreSQL must become healthy before the app starts. For a command beginning with `php-fpm`, the app entrypoint runs Composer install without scripts, clears Laravel configuration cache, runs Composer's `post-autoload-dump` scripts, checks platform requirements, validates PHP-FPM configuration, and runs central migrations before delegating to the original PHP entrypoint with `exec`.
- Initialization runs on every app start; migrations apply only pending changes. Other commands passed through `docker compose run` skip this initialization block. `docker compose exec` does not rerun the entrypoint.
- PostgreSQL initialization creates the restricted application role and platform database, restricts PUBLIC permissions, and enables vector. The executable `10-create-platform.sh` runs only against fresh storage; its prefix controls initialization order.
- Changing `.env` credentials does not rotate passwords stored in an existing PostgreSQL volume. Persistence verification must retain that volume.
- Laravel uses the `central` connection through Docker hostname `postgres`. Compose supplies an empty `DB_URL` so individual database settings are used.
- Cache, sessions, and queues use the database for now. Redis, tenant provisioning, and tenant isolation remain later milestones.

#### Outstanding Review Notes

- Resolved in Step 2: Nginx now publishes `127.0.0.1:8000:80`, restricting browser access to the local computer.
- Nginx starts after the app container starts, but does not wait for app initialization to finish. Brief startup 502 responses are possible.
- The manual seeder creates a fixed-email user and is not idempotent; repeating it may fail on the unique email constraint.
- The pasted PHP formatting should be normalized using the project's Pint command. Formatting was not applied during review.

The [Step 2 instructions](../../../implementations/step-1-tenant-infrastructure/step-02-nginx-and-wildcard-subdomains.md) have been manually implemented and reviewed; completion evidence is recorded below.

## Step 2 — Nginx and Wildcard Subdomains

### Build

- Extend the basic Nginx configuration introduced in Step 1 for platform and wildcard tenant domains, retaining PHP-FPM forwarding over Docker's internal network.
- Use `localhost:8000` for the platform and dynamic single-level subdomains such as `acme.localhost:8000`.
- Use browser loopback handling for `*.localhost`; verify an invented subdomain in a current Chrome or Firefox before changing routing. No custom DNS service or Mac resolver installation is required.
- Accept the platform domain and single-level tenant subdomains.
- Restrict platform routes and the existing admin panel to the platform domain.
- Return a controlled 404 for unknown tenants.
- Serve only Laravel's public directory and reject unrelated hosts.
- Preserve the existing asset workflow: `npm run build` generates shared files in `public/build`, served by Nginx on platform and tenant hosts. Do not add a Vite service, change Vite configuration, or introduce per-tenant builds.

### Verify Immediately

- The platform homepage and admin login load through Nginx.
- An invented subdomain resolves without adding DNS or Nginx entries.
- Unknown tenant pages return 404.
- The platform admin panel is unavailable on tenant subdomains.
- Environment files and unrelated hosts are inaccessible.
- One compiled asset build loads through Nginx on both platform and tenant hosts without a Vite development server.

### Finished Result

A usable development environment with dynamic subdomain routing. No actual tenant needs to exist yet.

### Step 2 Completion Record

**Completed on 2026-09-14.** The repository matched the submitted implementation diff. Review found no functional issues within this milestone's scope.

| Evidence | Result and source |
| --- | --- |
| Platform homepage and admin login endpoint | Developer supplied HTTP 200 results |
| Tenant GET/POST requests, nested or invalid subdomains, unrelated hosts, and IP-based admin access | Developer supplied expected HTTP 404 results |
| Unknown tenant response | Supplied response is plain `Not Found`, with no session cookie or debug output |
| Environment file, Composer manifest, and arbitrary PHP protection | Developer supplied expected 403/404 results |
| Shared compiled CSS and JavaScript | Developer supplied HTTP 200 results for the same build on platform and tenant hosts |
| Two invented subdomains in the browser without host overrides | Developer confirmed passing |
| Filament authentication | Developer confirmed successful login |
| Routing and assets after container restart | Developer confirmed passing |
| Changed PHP syntax, Compose configuration, and staged diff whitespace | Passed read-only checks during review |

The platform domain is `localhost`. Nginx accepts single-level tenant subdomains, serves public shared assets, and rejects unrelated hosts. At Step 2 completion, the global `EnsurePlatformHost` middleware rejected non-platform dynamic requests before platform handlers executed, and the old tenant demo route was commented out. Provisioning followed in Step 3; Step 4 has since replaced this temporary platform-only boundary with tenant resolution and database switching.

The existing `npm run build` workflow remains unchanged. No DNS service, Node container, or separate Vite configuration was added.

Formatting follow-up: Pint was requested, but its execution was not confirmed. Do not treat syntax or whitespace checks as proof that Pint ran. The commented-out tenant demo code can also be removed as cleanup when that file is next edited.

Step 3 has since been implemented and reviewed; its completion record follows.

## Step 3 — Create a Tenant with Its Own Database and Login

### Build

- Add an application tenant model using Stancl's database and domain support.
- Reuse the existing tenant and domain tables.
- Add explicit connection metadata columns and hide credentials from serialization. Store credentials as plaintext for this development step by explicit developer decision; encryption is deferred.
- Connect this metadata to Stancl's supported database configuration so it uses the tenant's database name, username, and stored password. Preserve `APP_KEY`.
- Store subdomain labels such as `acme`, rather than complete domain names.
- Remove automatic database creation/deletion from tenant model events.
- Use a separate administrator connection with the existing `POSTGRES_PASSWORD` and Docker hostname `postgres`. Keep the normal `central` connection on its restricted application role.
- Enable only the database tenancy bootstrapper for now. Introduce cache/filesystem isolation in Step 5 and queue integration in Step 6.
- Establish `database/migrations/tenant` as the tenant-only migration path. Verify migration execution there without copying platform users, sessions, cache, or queue tables into tenant databases.
- Add one command:

```shell
docker compose exec app php artisan tenants:create-local acme
```

The command accepts one subdomain label and runs only in local/testing environments inside the existing app container. No management container or new service is needed. It:

1. Validates the subdomain.
2. Creates a database and restricted tenant login.
3. Removes public access to the database.
4. Enables pgvector using administration credentials.
5. Runs tenant-only migrations using the restricted tenant login.
6. Registers the tenant's subdomain after setup succeeds.

Generate internal database identifiers from the tenant UUID, never directly from user input. Use Stancl's existing connection switching; no custom database manager is needed for this command-driven setup. Restore central context and close tenant connections after success or failure. Keep registry writes explicitly on the central database. PostgreSQL database creation must run outside a transaction.

Accept lowercase letters, digits, and internal hyphens, up to 63 characters. Reject dots, leading/trailing hyphens, and reserved labels: `www`, `admin`, `api`, `mail`, `assets`, and `vite`.

A repeated command for an existing healthy tenant succeeds with an “already exists” message and preserves its data. Inconsistent existing registration, credentials, or database resources cause an error without deletion or recreation. Failed setup cleans up only resources created by that attempt. Serialize concurrent attempts for the same label and retain unique subdomain registration.

Keep Step 2's `EnsurePlatformHost` guard and platform routes unchanged. Registered tenant hosts still return 404 until Step 4; this step prepares databases, not browser access.

### Verify Immediately

- Create tenants A and B.
- Each receives its own database and login, with pgvector working.
- A's login cannot connect to B's database or the platform database.
- Neither tenant login can create roles or databases.
- Repeating creation preserves existing data.
- Tenant migrations use only the tenant migration path and restricted login.
- Invalid input and failed setup leave no new registered tenant or resources from that attempt; pre-existing resources remain intact.
- Inconsistent existing tenants fail without destructive changes; concurrent creation does not duplicate registration.
- Central context is restored after successful and failed provisioning.
- Platform login still works, and newly registered tenant hosts still return 404.
- The command refuses production execution.

### Finished Result

Developers can prepare a tenant database, restricted login, and subdomain registration with one command in the existing app container. Browser access follows in Step 4.

### Step 3 Completion Record

**Completed on 2026-09-14.** The developer manually implemented the step, supplied the diff and console results, and subsequently confirmed all applicable verification steps passed.

| Evidence | Result and source |
| --- | --- |
| Creation of `acme` and `beta`; healthy repeated creation | Successful console output supplied by the developer |
| Vector query, restricted login, tenant-only migration repository, absence of platform tables | Initial console output showed these checks passing for the first tenant; developer subsequently confirmed the complete verification passed |
| Invalid labels, injected migration failure, cleanup, central-context restoration, inconsistent existing tenant refusal, and production refusal | Successful console output supplied by the developer |
| Hidden serialization, cross-database connection denial, record preservation, concurrency, browser regression, and restart | Developer confirmed all applicable checks passed; these results were not independently executed during review |
| Encryption at rest | Initial assertion failed as expected for plaintext storage; explicitly removed from the current requirements by the developer |
| PostgreSQL host binding | Repository now uses `127.0.0.1:5432:5432`, resolving the review finding about all-interface exposure |

**Accepted change:** Tenant usernames and passwords remain plaintext in the central registry for current development. They remain hidden from model serialization. Encryption is deferred; do not reintroduce encryption or its verification assertion as an implicit prerequisite for Step 4.

The [generated Step 3 file](../../../implementations/step-1-tenant-infrastructure/step-03-create-tenant-database-and-login.md) remains historical instructions. Its encrypted casts and encryption assertion are superseded by this decision. This documentation update does not modify that implementation file.

Provisioning uses the existing app container and a separate administrator connection. Registry writes remain central; tenant migrations use the restricted tenant login. The developer refactored the command into smaller methods. Automatic database creation/deletion jobs are disabled, and only the database tenancy bootstrapper is active.

At Step 3 completion, Step 2's platform-only guard still returned 404 for registered tenant pages. Step 4 has since enabled tenant browser access while preserving the shared asset workflow.

## Step 4 — Connect Tenant Subdomains to the Correct Database

### Build

- Use Stancl's subdomain identification middleware.
- Replace Step 2's temporary platform-only guard with platform/tenant routing. Retain the platform-domain restriction for Filament and reject unknown tenant hosts before platform handlers can execute.
- Initialize the tenant before tenant-dependent middleware executes.
- Reuse Step 3's metadata and connection configuration, including the current plaintext-credentials decision; do not add another provisioning or credential mechanism.
- Fail if credentials or the tenant database are missing; never fall back to the platform connection.
- Restore central context after requests, including failed requests.
- Keep the admin panel, tenant registry, and platform state central. Use one shared User model that follows the active database connection, with separate platform and tenant records. Tenant user tables and authentication remain deferred.
- Provide a minimal tenant landing page showing the resolved tenant identity.
- Keep tenant verification routes stateless until Step 5. Do not start platform database sessions, use tenant cache, or dispatch tenant jobs from these routes. Keep existing platform state on explicitly central connections while tenancy changes the default database connection.

Use disposable verification records and local-only verification routes to prove data isolation, with exact setup and cleanup instructions in the implementation file. Do not expose verification routes in production or add a business module just for testing.

### Verify Immediately

- A and B open their respective tenant pages.
- Records with identical IDs contain different values in each database.
- A request through A cannot read or change B's data.
- Sequential A → B → platform requests use the correct connections.
- The same sequence works after an exception.
- Missing database credentials produce a failure, not another tenant's data.
- Unknown tenant hosts remain controlled 404 responses, and platform admin handlers remain inaccessible from tenant hosts.
- A newly created third tenant works without restarting Nginx.
- Tenant pages load the existing shared compiled assets through Nginx.

### Finished Result

Tenant subdomains reliably select isolated databases.

### Step 4 Completion Record

**Completed on 2026-09-19.** The developer supplied the implementation diff, review found no blocking code issue for this scope, and the developer subsequently confirmed all checks were performed successfully. Runtime results are developer-confirmed; they were not independently executed during review, and no detailed Step 4 console output was supplied.

| Verification | Evidence |
| --- | --- |
| Platform and tenant pages; unknown/invalid hosts; blocked platform handlers on tenant hosts | Developer confirmation of all checks |
| Different values for identical record IDs; prevention of cross-tenant reads and writes | Developer confirmation of all checks |
| Sequential tenant A → tenant B → platform requests, including after exceptions | Developer confirmation of all checks |
| Missing credentials/database fail without fallback; tenant connection and domain context cleanup | Developer confirmation of all checks |
| Shared User model resolves to tenant or central as appropriate; effective platform state connections remain central | Developer confirmation following the review's revised verification instructions |
| New tenant without Nginx restart; shared assets; stateless tenant responses; platform login/logout and restart regression | Developer confirmation of all checks, including browser checks |

**Accepted decisions and implementation:**

- `HandleTenantRequests` replaces `EnsurePlatformHost`. It checks strict single-level hostnames and tenant route domains before invoking Stancl subdomain identification, forces a tenant database connection, and ends tenancy in `finally`.
- Tenant routes were stateless at Step 4 completion. Step 5 subsequently enabled isolated sessions, cache, and private files; tenant authentication remains deferred; Step 6 subsequently adds tenant-aware jobs.
- One `App\Models\User` follows the default connection. Do not add `CentralConnection` to this model. Verify the resolved connection with `(new User)->getConnection()->getName()`: `tenant` inside tenant requests and `central` on the platform. Shared model code does not share user records or authentication.
- Session, database cache/locks, database queue, batching, and failed-job storage use configuration defaults of `central`, retaining environment overrides. Effective values must remain central until later milestones deliberately change the storage configuration.
- Tenant credentials remain plaintext under the Step 3 decision. Shared assets continue to use `npm run build` and Nginx.

The [Step 4 implementation file](../../../implementations/step-1-tenant-infrastructure/step-04-connect-tenant-subdomains-to-databases.md) remains the generated instructions. Its central-only User instructions and assertions are superseded by the [accepted decision](../../../implementations/step-1-tenant-infrastructure/step-04-decisions.md) and this record. This documentation update does not revise those files.

Step 5 has since completed Redis cache/session and private-file isolation; see its completion record below.

## Step 5 — Isolate Cache, Sessions, and Files

### Build

- Add Redis to development. Separate Redis test storage is introduced in Step 7.
- Configure distinct Redis connections for cache, sessions, and queue transport.
- Use Stancl's cache, Redis, and filesystem bootstrappers. Redis session isolation uses `RedisTenancyBootstrapper`; there is no separate session bootstrapper in the installed version.
- Enable these bootstrappers here, after configuring their stores. Do not apply the tag-based tenant cache bootstrapper to the current database cache store.
- Apply session isolation before Laravel starts the session.
- Keep session cookies host-only.
- Store tenant files in separate private locations; keep shared application assets global.
- Restore central state when tenancy ends.

### Verify Immediately

- A and B can use the same cache key without sharing values.
- Clearing A's cache leaves B's values intact.
- Replaying A's session identifier on B cannot retrieve A's session data.
- Identical file paths resolve to different tenant files.
- Central behavior is restored after normal and failed requests.

### Finished Result

Tenant isolation covers application state as well as database records.

### Step 5 Completion Record

**Completed on 2026-09-19.** The developer supplied the implementation diff and confirmed all checks passed. Review found no blocking issue for the current scope. Runtime results are developer-confirmed, not independently executed during review; detailed console output was not supplied.

| Verification | Evidence |
| --- | --- |
| Redis readiness, separate connections, and host-only session configuration | Developer confirmation of all checks |
| Identical cache keys remain isolated; clearing A preserves B and central cache and sessions | Developer confirmation of all checks |
| Session-cookie replay between tenants and platform cannot retrieve another context's session | Developer confirmation of all checks |
| Identical private filenames resolve to separate roots; private files are not publicly served | Developer confirmation of all checks |
| Central state restored after normal requests, exceptions, missing credentials, and partial Redis initialization failure | Developer confirmation of all checks |
| Shared compiled assets, platform login/logout, new tenant provisioning, and restart/session persistence | Developer confirmation of all checks, including browser checks |

**Implemented behavior and accepted configuration:**

- Redis uses `redis:7.4.11-alpine`, a healthcheck, append-only persistence, and `redis_data`; it has no host-published port. The app waits for Redis readiness.
- Cache and sessions use distinct Redis connections/databases. Only `sessions` is tenant-prefixed. The reserved `queue` connection uses database 3 and remains outside `tenancy.redis.prefixed_connections`; the queue driver was still `database` at Step 5 completion and moved to Redis in Step 6.
- Stancl's database, cache, filesystem, and Redis bootstrappers are enabled. Tenant routes use `web` followed by `ScopeSessions`; initialization still happens in the global request guard before sessions start. Step 4's no-session assertion is superseded.
- The local disk is private, throws on write failures, and uses tenant-specific `app/private` roots. Automatic local-disk serving and Stancl public tenant-asset routes are disabled. The public disk and built assets remain shared.
- Request cleanup forgets resolved session and auth state. The small `BootstrapTenancySafely` listener preserves Stancl's bootstrappers and events while limiting failed-initialization cleanup to completed bootstrappers. Revisit this behavior when enabling more bootstrappers or multiple Redis-prefixed connections.
- The developer retained environment-configurable Redis prefixes, cache connections, and persistence settings. This is accepted for the verified configuration: keep persistent connections disabled and the cache/session connections separate.
- Prefer Stancl's documented recommendations for subsequent tenancy work. Explain any required custom behavior rather than introducing another isolation mechanism.

The [Step 5 implementation file](../../../implementations/step-1-tenant-infrastructure/step-05-isolate-cache-sessions-and-files.md) remains the manual instructions. Tenant authentication, queue workers, and the queue tenancy bootstrapper are not implemented by this step.

Step 6 has since completed queue integration using this Redis connection and central failed-job storage; see its completion record below.

## Step 6 — Run Tenant-Aware Background Jobs

### Build

- Add workers using the existing PHP image.
- Configure separate platform and tenant queue connections and queue names.
- Mark platform jobs as central.
- Keep queue transport on an unprefixed Redis connection.
- Use Stancl to carry tenant identity into jobs.
- Enable the queue tenancy bootstrapper here, reusing the tenant connection configuration established in Step 3.
- Store failed-job metadata centrally.
- Ensure worker timeout is shorter than the retry interval.
- Refuse to execute tenant work when its tenant cannot be resolved.

### Verify Immediately

Use real Redis, disposable verification tenants, and a bounded worker process for these checks.

- A tenant job writes only to its tenant database.
- A worker processes A followed by B without leaking context.
- A failed or retried job does not contaminate the next job.
- Platform jobs use the central database.
- A job for a missing tenant fails without writing elsewhere.
- Pending jobs survive a worker restart.

### Finished Result

Background jobs respect tenant isolation.

### Step 6 Completion Record

**Status:** Completed on 2026-09-23 following review of the implementation diff and developer confirmation that all checks passed with no issues. Runtime verification was developer-reported and was not independently rerun during review.

| Verification | Evidence |
| --- | --- |
| Tenant jobs write only to their own database; A followed by B stays isolated | Developer confirmation of all checks |
| Retryable and terminal failures restore context without contaminating subsequent jobs | Developer confirmation of all checks |
| Platform jobs remain central, including dispatch from tenant context | Developer confirmation of all checks |
| Missing-tenant jobs fail without writing elsewhere; failed-job records remain central | Developer confirmation of all checks |
| Pending jobs survive worker replacement; existing isolation and browser behavior remain working | Developer confirmation of all checks |

**Implemented behavior and accepted configuration:**

- `central` is the default queue connection. Redis-backed `central` and `tenant` connections use `platform` and `tenants` queues respectively, with `after_commit` enabled. The central connection has `central: true`.
- Stancl's queue bootstrapper manages tenant payloads and initialization. Redis queue transport uses the existing unprefixed `queue` connection; failed-job metadata remains central.
- Queue hooks reject tenant dispatch without initialized tenancy and unresolved tenant job context. `JobAttempted` cleanup ends tenancy and forgets resolved session/auth state after every attempt, including retries.
- Workers share `crownfalcon-php:local`, run as `www-data`, and wait for the app's PHP-FPM healthcheck. Their `pull_policy: never` requires building the app image before starting workers on a fresh setup.
- Worker timeout is 60 seconds, below the 90-second retry interval; workers use three attempts, a three-second backoff, automatic restart, and a 75-second stop grace period.
- `LocalQueueProbe` is a local-only verification job using disposable tables; it does not introduce a business feature.

**Non-functional review follow-up:** The inspected provider still lacks `: void` on the new `bootQueue()` method, and PHP formatting cleanup was requested. Functional completion is recorded as authorized; adding the return type and running `vendor/bin/pint --dirty --format agent` have not been independently confirmed. No application files were changed during this documentation update.

The [Step 6 implementation file](../../../implementations/step-1-tenant-infrastructure/step-06-run-tenant-aware-background-jobs.md) remains the manual instructions. Step 7 has since been implemented and reviewed; see its completion record below.

## Testing Coverage Rules — Steps 7–12

The approved twelve-step plan supersedes the earlier decision to defer automated testing until after tenant infrastructure. Steps 1–6 retain their completion records; Steps 7–11 add automated coverage, and the former final verification moves to Step 12.

- Use the installed Pest tooling. Preserve existing tests and adapt their environment where needed; add no unnecessary dependencies or testing framework.
- Run real PostgreSQL/pgvector, Redis, and filesystem operations where integration and isolation are the behavior under test. Exercise Stancl's own bootstrappers and middleware rather than recreating tenancy in test helpers. Keep tenancy events active; avoid blanket event fakes. Follow [Stancl testing guidance](https://tenancyforlaravel.com/docs/v3/testing/) and [queue guidance](https://tenancyforlaravel.com/docs/v3/queues/).
- Keep test databases, roles, Redis data, private files, networks, and volumes separate from development. Fail closed on invalid test configuration. Clean up only resources owned by the test run, including after failures.
- Keep ordinary focused Pest tests runnable without Nginx, DNS, or frontend builds. Use a small real-container suite for Nginx, startup, persistence, and worker lifecycle behavior.
- Run focused tests after each change and the complete suite at each milestone handoff. Start sequentially; parallel execution is not required.
- Maintain a coverage checklist in this feature's documentation as tests are implemented. Map every accepted behavior and immediate verification requirement from Steps 1–6 to a named test or infrastructure check, including meaningful rejection and recovery paths. Track gaps explicitly and resolve them before feature completion. Line coverage alone is insufficient.
- Every testing step must deliver passing behavioral tests immediately. No setup-only milestone or generated test file counts as verified coverage.

## Step 7 — Isolated Testing Environment and Platform Infrastructure

### Build and Testing Scope

- Add a separate test Compose configuration using the existing PHP and PostgreSQL/pgvector images, dedicated Redis, credentials, network, and disposable storage.
- Configure Pest and PostgreSQL without SQLite fallback or development database access. Before Step 7, the example-only suite used SQLite, array cache/sessions, and synchronous queues; Step 7 replaces those test-environment assumptions where real integrations are required.
- Provide minimal shared setup/cleanup for temporary tenant databases and roles, without wrapping database creation in transactions or applying a default-connection refresh strategy across tenant databases.
- Test central database selection, platform migrations, vector queries, restricted platform-role privileges, and denial of unsafe test configuration.

### Verify Immediately

Run the platform suite twice. Both runs must pass, leave development data unchanged, and clean up their resources. Deliberately invalid test configuration must fail before any destructive operation. Test cleanup after a failing case as well as success.

### Finished Result

A repeatable isolated test environment with passing platform infrastructure tests and a command for running a focused test file.

### Step 7 Completion Record

**Status:** Completed on 2026-09-29 at the developer's explicit request following diff review and confirmation that Step 7 completed successfully. Runtime checks are developer-reported, not independently executed during review. The follow-ups recorded at completion were subsequently resolved in Step 8.

**Implemented and accepted decisions:**

- `docker-compose.testing.yaml` uses separate PostgreSQL/pgvector and Redis services on an internal test network with no published ports. The runner copies source and installed dependencies from a read-only mount into `/var/www/html`, excluding development environment files, caches, assets, and storage.
- The runner creates an empty `.env`; actual settings come from Compose. Tests intentionally inherit the main `.env` through `env_file`. This supersedes the generated proposal to pin all application behavior in Compose.
- Keep overrides for test isolation (PostgreSQL/Redis targets and credentials), `APP_ENV=testing`, and preventing external mail/broadcast effects. Assert required cache/session/queue behavior instead of overriding it so incompatible development configuration produces a failure. Configurable values, such as the platform domain, should drive applicable tests.
- A pre-bootstrap guard rejects unsafe database/Redis targets, SQLite fallback, cached configuration, and an unexpected workspace. Laravel feature setup verifies effective connection configuration before applying pending central migrations.
- `TenantFixtures` reuses the existing provisioning command and tracks only its owned database, role, and registry entries. Cleanup is tested after both successful and exceptional fixture use. No global database refresh or transaction wraps tenant database creation.
- Test files are grouped under `tests/Feature/TenantInfrastructure/Platform/` and `tests/Unit/TenantInfrastructure/Platform/`. Future-scope README placeholders are not implemented tests.
- The developer omitted the proposed tmpfs mounts. Application copies are container-local; test shutdown now uses `docker compose -f docker-compose.testing.yaml down --volumes` to remove attached test volumes. This command change was observed in the repository; shutdown was not independently executed.

| Accepted behavior | Implemented coverage / evidence |
| --- | --- |
| Central PostgreSQL identity and application role | `PlatformInfrastructureTest.php`: platform connection test |
| Platform migrations and data preserved on repeat migration | Platform migrations test |
| Platform pgvector query | Vector distance test |
| Application role denied database/role creation | Permission-denial dataset |
| Separate real Redis connections and probe cleanup | Redis connection test |
| Owned tenant database, role, and registry cleanup after success/failure | Fixture cleanup dataset |
| Reject unsafe environment, database and Redis targets, admin login, and DB URL | `TestEnvironmentTest.php`: rejection dataset |
| Successful Step 7 verification | Developer confirmation; runtime commands were not independently rerun |
| Full provisioning, routing, state isolation, jobs, startup/persistence | Remain assigned to Steps 8–12; not claimed as covered by Step 7 |

**Review follow-ups resolved in Step 8:**

- `tests/bootstrap.php` now reports only the rejected variable name. A regression test verifies that a rejected `DB_URL` password does not appear in output.
- `ConfigurationContractTest.php` asserts required cache/session/queue settings while preserving main `.env` inheritance. The developer confirmed all tests passed.

The [Step 7 implementation file](../../../implementations/step-1-tenant-infrastructure/step-07-isolated-testing-environment-and-platform-infrastructure.md) is historical guidance where it differs from these accepted decisions. Step 8 has since been implemented and reviewed; see its completion record below.

## Step 8 — Tenant Provisioning and Database Isolation Tests

### Build and Testing Scope

- Test the existing creation command: database, restricted role, domain registration, pgvector, and tenant-only migrations; platform tables must not be copied into tenant databases.
- Test accepted and rejected labels, environment restrictions, central-context requirements, and invalid provisioning configuration.
- Test repeated and concurrent creation, existing unhealthy tenants, pending migrations, and preservation of existing resources.
- Test failures during provisioning and migration, cleanup of only newly owned resources, lock release, and restoration of central context.
- Verify tenant A cannot connect to tenant B or the platform database, and cannot create databases or roles. Test hidden credential serialization; plaintext storage remains the accepted behavior.

### Verify Immediately

Run the provisioning suite against real PostgreSQL. Successful and failed attempts must leave the expected registry, databases, and roles, without orphan resources or damage to existing tenants. Repeat the suite to prove cleanup and repeatability.

### Finished Result

Automated evidence for tenant creation, privilege boundaries, idempotency, concurrency, and failure recovery.

### Step 8 Completion Record

**Status:** Completed on 2026-09-30 following diff review and developer confirmation that all tests passed. Review found no functional blockers. Runtime tests were not independently rerun; the supplied implementation matches the generated test logic apart from formatting.

| Scope | Implemented coverage |
| --- | --- |
| Database, restricted login, domain registration, pgvector, tenant-only migrations, hidden plaintext credentials | `CreateLocalTenantTest.php` creation test |
| Healthy repeat creation preserves data and registry | Creation test rerun and snapshots |
| Valid/invalid/reserved labels; local/testing allowance; production and noncentral-context refusal | Creation test datasets and rejection cases |
| Invalid provisioning configuration and unchanged resources | Configuration rejection dataset |
| Cross-tenant/platform database denial and tenant role privilege restrictions | Real PostgreSQL connection and DDL denial tests |
| Unhealthy credentials, elevated privileges, public grants, membership, ownership, missing database/vector, pending migrations | `ProvisioningFailureTest.php` |
| Conflicting resources preserved; vector, migration, and registry failures cleaned up; successful retry | Failure tests with resource snapshots and survivor data |
| Central restoration and advisory lock release | Independent connection checks in `ProvisioningProbe` |
| Two concurrent same-label commands produce one tenant without orphan resources | `ConcurrentProvisioningTest.php`, using observed PostgreSQL lock contention |
| Step 7 configuration inheritance assertions and credential redaction | `ConfigurationContractTest.php` and added `TestEnvironmentTest.php` regression |

`TenantFixtures` supports explicit labels and ownership registration while retaining Step 7 compatibility. `ProvisioningProbe` supplies snapshots, independent connections, controlled UUIDs for collision cases, and temporary migrations written only into the disposable test application copy. Real Stancl events and bootstrappers remain enabled; no provisioning implementation was replaced with mocks.

**Verification evidence:** The developer confirmed all tests passed. No independent runtime execution or specific test-count claim is recorded. PHP formatting cleanup was recommended during review; its execution has not been independently confirmed.

The new `my-thoughts.md` records future Core/module and tenant-management intent. It does not reorder this plan or authorize modularization during the remaining infrastructure steps.

The [Step 8 implementation file](../../../implementations/step-1-tenant-infrastructure/step-08-test-tenant-provisioning-and-database-isolation.md) remains the manual instructions. Step 9 has since been implemented and reviewed; see its completion record below.

## Step 9 — Subdomain Routing and Request Isolation Tests

### Build and Testing Scope

- Test platform and dynamic single-level tenant routes, unknown tenants, malformed/unrelated hosts, and unsupported tenant paths and methods.
- Verify platform-only Filament and package endpoints, including tenant attempts to access login and Livewire update endpoints.
- Verify database selection, tenant identity, central registry access, and the shared User model's active connection using isolated test fixtures; do not introduce tenant authentication.
- Test broken credentials and central-context restoration after successful and failed requests, including successive A, B, and platform requests in one application process.
- Real Nginx HTTP checks are assigned to Step 12 by the accepted scope change below; they are not required for Step 9 completion.

### Verify Immediately

Run focused application request tests. Registered tenants must reach their own data, unknown tenants must receive 404, broken connections must fail without central fallback, and protected platform endpoints must remain inaccessible from tenant hosts.

### Finished Result

Automated application evidence for routing and request isolation. Real web-server boundaries and shared asset checks remain required in Step 12.

### Step 9 Completion Record

**Status:** Completed on 2026-09-30 following diff review, developer confirmation that all implemented tests passed, and explicit agreement to move the real Nginx checks to Step 12. Runtime tests were not independently rerun.

| Scope | Implemented coverage / evidence |
| --- | --- |
| Platform home, login, health endpoint, and admin redirect | `HostRoutingTest.php` |
| Dynamic tenant identities, unknown tenants, malformed/unrelated hosts | `HostRoutingTest.php` |
| Platform/admin/Livewire endpoint restrictions; unknown paths and unsupported methods | `HostRoutingTest.php` |
| Consecutive A, B, platform, and A requests; actual database and data selection | `RequestIsolationTest.php` with `RequestProbe` |
| Shared User connection and central tenant/domain registry access | Request context assertions |
| Controller failure and missing/invalid credentials; no controller dispatch on connection failure; subsequent healthy requests | Request failure and recovery tests |
| Central connection, tenancy, and domain-resolver restoration | `RequestProbe::assertCentral()` after requests |
| Real Nginx host filtering, protected files, PHP restrictions, and shared assets | Deferred to Step 12; no passing automated coverage claimed |

The developer skipped the proposed web-server test stack. `NginxBoundaryTest.php` explicitly marked real Nginx coverage skipped at Step 9 completion; that placeholder was not passing coverage. Step 12 subsequently replaced it with passing real HTTP checks. Earlier manual HTTP/asset evidence remains historical evidence, not a substitute for the deferred automated checks.

The [Step 9 implementation file](../../../implementations/step-1-tenant-infrastructure/step-09-test-subdomain-routing-and-request-isolation.md) remains historical instructions. This accepted scope change supersedes its requirement to run the real web-server checks before Step 9 completion. Step 10 has since been implemented and reviewed; see its completion record below.

## Step 10 — Cache, Session, and Private-File Isolation Tests

### Build and Testing Scope

- Test identical cache keys and locks across central, tenant A, and tenant B, including clearing one tenant's cache without affecting other cache entries or sessions.
- Test identical session identifiers, cross-host cookie replay, host-only cookies, session scoping, and platform login/logout. Do not add tenant login.
- Test identical private filenames, tenant-specific roots, read/write isolation, central restoration, and rejection of public access to private files. Shared public assets must remain available.
- Test session/auth state cleanup between requests and restoration after exceptions and partial bootstrap failures, including Redis initialization failure.

### Verify Immediately

Run against real Redis and isolated file storage. One context must never read, overwrite, or clear another's state. Normal and failure cases must restore central behavior for the next request and remove test-owned files and keys.

### Finished Result

Automated coverage of cache, session, private-file isolation, and shared-state failure recovery.

### Step 10 Completion Record

**Status:** Completed on 2026-10-03 following diff review and developer confirmation that all tests passed. No functional blockers were found. PHP syntax checks passed during review; runtime tests were not independently rerun. Formatting with the project's Pint command was recommended, not independently confirmed.

| Scope | Implemented coverage |
| --- | --- |
| Identical cache keys; clearing one tenant preserves other caches and sessions | `CacheIsolationTest.php` |
| Context-specific locks, competing owners, release, cache-clear survival, positive lifetimes | `context_lock()` in `app/helpers.php` and lock tests |
| Identical session IDs, cross-host cookie replay, host-only cookies, session-owner rejection on the actual tenant route | `SessionIsolationTest.php` and `StateProbe` |
| Platform guard login, session regeneration, authentication cleanup, real panel access and logout invalidation | Platform authentication test |
| Private filenames, read/write/delete isolation, private visibility, separate roots, shared public storage | `FilesystemIsolationTest.php` |
| Application-level rejection of private-file serving paths | Filesystem HTTP assertions; actual Nginx protection remains Step 12 |
| Controller exception, Redis initialization failure, final bootstrap listener failure, subsequent healthy requests | `StateRecoveryTest.php` |
| Central database/cache/filesystem/Redis/session/auth restoration and test-owned resource cleanup | `StateProbe` and existing tenant fixtures |

**Accepted implementation details:**

- Stancl cache tags do not scope Laravel atomic lock names. `context_lock()` adds an explicit central/tenant namespace and delegates locking to Laravel. Tenant-sensitive locks must use this helper; bare `Cache::lock()` remains global.
- The Redis failure test recreates the Redis manager after changing the test password, then restores the original manager and configuration in `finally`. This corrects the generated proposal: purging a connection alone does not refresh the manager's captured configuration.
- Tests use real Redis, private storage, cookies, and Stancl bootstrappers. The login probe exercises the panel guard; it does not test the Filament credential form UI or CSRF. A brief, restored `app.env` configuration change reproduces the panel's existing local-only access policy without changing test service targets.
- The `playground.php` changes are debugging convenience, not verification coverage. Real Nginx and compiled-asset checks remain deferred to Step 12.

The [Step 10 implementation file](../../../implementations/step-1-tenant-infrastructure/step-10-test-cache-sessions-and-private-files.md) remains historical instructions where superseded by the accepted Redis test correction. Step 11 has since been implemented and reviewed; see its completion record below.

### Accepted Testing Stack Decision — Steps 11–12

Use one `docker-compose.testing.yaml` for all testing. Step 11 brought its structure as close as practical to `docker-compose.yaml`: `app`, `nginx`, `postgres`, `redis`, `worker-central`, and `worker-tenant`, plus a `tests` runner. Match image versions, service names, runtime commands, app initialization, Nginx configuration, health checks, startup dependencies, worker permissions, shutdown behavior, and Redis persistence settings.

Keep a separate Compose project, test credentials and databases, isolated networks and volumes, and test-only writable application storage. Continue inheriting the main `.env`; limit overrides to isolation, testing mode, and preventing external delivery. Adapt existing environment guards and tests to any service-name changes while preserving rejection of development targets. This structure is implemented; accepted worker coordination changes are recorded in the Step 11 completion record.

Focused runs may start only their required services from this same file. Queue tests must control worker startup so background workers cannot consume jobs before assertions are ready. The developer confirmed the full suite passed on the unified stack after the Step 11 fix. Step 12 reuses it for real Nginx, assets, startup, persistence, and regression checks; do not introduce a separate web-testing Compose file.

## Step 11 — Tenant-Aware Queues and Worker Lifecycle Tests

### Build and Testing Scope

- Establish the single development-matching test stack described above and verify existing Steps 7–10 before adding worker tests.

- Exercise real Redis dispatch and bounded worker processes using Stancl tenant payloads and initialization.
- Test tenant database writes, A followed by B, central jobs dispatched from tenant context, and separate platform/tenant queue behavior.
- Test rejection of tenant dispatch without initialized tenancy, missing or unresolvable tenants, and broken tenant connections without fallback writes.
- Test after-commit dispatch and rollback, retries after idempotent writes, terminal failure, central failed-job records, and context cleanup after every attempt.
- Verify worker timeout remains below the retry interval, startup waits for app initialization, pending jobs survive worker-process restart, and subsequent jobs run successfully after failure.

### Verify Immediately

Run the queue suite with real workers. Assert persisted job outcomes and failure records, restored database/cache/session/filesystem context, and successful processing after worker-process restart. Clean up only test-owned queues, jobs, and tenant resources.

### Finished Result

Automated evidence for isolated job execution, transaction boundaries, retries, failure recovery, and worker lifecycle.

### Step 11 Completion Record

**Status:** Completed on 2026-10-04 following diff review, direct application of the paused-marker fix, and developer confirmation that the complete suite passed afterward. PHP/shell syntax and Compose validation passed during review. Runtime tests were developer-run, not independently rerun by the assistant.

| Scope | Implemented coverage |
| --- | --- |
| Unified development-matching services, shared test application copy, isolated storage and inherited `.env` | `docker-compose.testing.yaml` and test entrypoint |
| Runtime images, build settings, health checks, worker commands, permissions and dependencies; no published ports or fixed service container names | `ComposeParityTest.php` |
| Test stack identity, service targets, credentials/workspace safeguards, secret redaction | Updated test bootstrap, base test case, and environment tests |
| Stancl tenant payloads, A/B isolation, central dispatch from tenant context, separate queues | `QueueIsolationTest.php` |
| Commit-only dispatch, rollback, refusal of tenant dispatch without tenancy | Queue isolation tests |
| Retry idempotency, terminal failures recorded centrally, missing/unresolvable tenants, broken credentials without central fallback | `QueueFailureTest.php` |
| Database, cache, filesystem, Redis, session and authentication restoration after every attempt | Bounded real worker and `JobAttempted` journal assertions |
| Actual Compose worker-process restart, pending-job recovery, distinct process identities | `WorkerLifecycleTest.php` |

**Accepted changes from the generated instructions:**

- Workers start as dependencies of `tests` and wait at a test-only entrypoint gate. Pest opens the gate when assertions are ready, uses Laravel's `queue:restart`, then waits for Compose's restart policy to return workers to the gate. No separate lifecycle flag or host orchestration is required.
- A random per-process component in the test job's worker identity avoids confusing reused hostnames/PIDs with the same process. Final cleanup uses a distinct restart token and waits for paused workers before removing fixtures.
- Compose parity is checked inside the ordinary Pest suite with the installed Symfony YAML parser rather than a separate host Python check.
- The reviewed marker edge case is fixed: the wait loop recreates each worker's paused marker, so app startup deleting markers cannot leave already-waiting workers permanently unreported. The developer reran the complete suite successfully after this change. No separate targeted app-only restart result was supplied.
- Lifecycle coverage demonstrates graceful worker-process restart within existing containers. It does not claim container recreation coverage; that was subsequently verified in Step 12.

**Developer-reported verification commands:**

```bash
docker compose -f docker-compose.testing.yaml run --build --rm tests
docker compose -f docker-compose.testing.yaml down --volumes --remove-orphans
```

The first command runs the suite, including lifecycle and parity tests. The second deletes the isolated test stack and its volumes; it is a destructive test reset, not the normal persistence-preserving shutdown. Real Nginx coverage was deferred at Step 11 completion and has since passed in Step 12.

The [Step 11 implementation file](../../../implementations/step-1-tenant-infrastructure/step-11-test-queues-and-worker-lifecycle.md) is historical guidance where it differs from these accepted changes. Step 12 has since been generated, implemented, reviewed, and completed; see its completion record below.

## Step 12 — Fresh Setup and Full Regression

### Build

- Use the unified `docker-compose.testing.yaml` established in Step 11 for the Nginx boundary tests deferred from Step 9. Reuse the development Nginx configuration and shared `npm run build` workflow. Replace the explicitly skipped placeholder with real HTTP checks; do not add another testing Compose file.
- Cover platform and dynamic tenant host routing, unknown/malformed/unrelated hosts, protected dotfiles and non-public project files, PHP execution restrictions, and shared compiled assets on platform and tenant subdomains. Include platform endpoint restrictions through Nginx.

- Finish the development setup instructions in the tenant feature documentation.
- Document startup, migrations, tenant creation, immediate verification checks, asset builds, and shutdown.
- Keep normal shutdown non-destructive.
- Document volume deletion separately as a destructive reset.
- Provide verification evidence for review. Update the feature progress and current-step pointer when a documentation update is requested, only after review and checks pass.

### Verify Immediately

Using a disposable Compose project and fresh volumes:

1. Build and start the environment.
2. Confirm startup ordering, automatic pending platform migrations, initialization failure preventing service readiness, and manual seeding.
3. Create two tenants through the existing app container and confirm repeating creation preserves their data.
4. Open the platform and tenant pages.
5. Repeat the database and shared-state isolation checks from Steps 3–5.
6. Process tenant and platform jobs.
7. Restart services and confirm PostgreSQL and Redis data remain without deleting volumes. Also verify pending-job recovery after actual worker container recreation; Step 11 covered worker-process restart within existing containers.
8. Run the existing `npm run build` workflow and verify shared compiled assets on platform and tenant pages.
9. Run the deferred real Nginx tests without skips, including host filtering, file protection, PHP restrictions, and shared asset responses. In-process Laravel requests alone do not verify these boundaries.

Run all suites from Steps 7–11 and the complete existing application suite against the disposable setup. Run `vendor/bin/pint --dirty --format agent` after PHP changes. Complete the coverage checklist: every accepted feature from Steps 1–6 must have a passing named test or infrastructure check. Record browser checks and any remaining manual verification explicitly; do not describe manual evidence as automated coverage.

### Finished Result

Another developer can reproduce the working environment without relying on existing local state.

### Step 12 Completion Record

**Status:** Completed on 2026-10-05 following diff review with no blocking findings, developer-reported automated verification, and explicit confirmation that all manual browser checks passed. This completes the twelve-step tenant infrastructure feature.

| Scope | Evidence |
| --- | --- |
| Real Nginx host filtering, protected files, PHP restrictions and shared compiled assets | `NginxBoundaryTest.php`; skipped placeholder replaced with real HTTP checks |
| Tenant and platform Livewire updates/scripts, correct tenant database, cross-context snapshot rejection | `TenantLivewireRoutingTest.php` and real Nginx Livewire checks |
| Automatic central migrations before Pest, manual seeding, repeat provisioning | `infrastructure-check.php prepare` |
| PostgreSQL, Redis and private-file persistence; pending jobs after actual worker container replacement | `check-infrastructure.sh` container ID checks and `infrastructure-check.php verify` |
| Initialization failure prevents PHP-FPM readiness | `infrastructure-check.php failure` |
| Complete regression | Reported 114 tests, 2,803 assertions, no skipped tests |
| Formatting and build | Pint and compiled asset build reported passing |
| Browser wildcard subdomains, platform admin login/logout and rendered CSS/JavaScript | Developer explicitly confirmed all passed |

Review independently checked syntax for 14 changed PHP files, Bash syntax, Compose configuration, and diff whitespace. The full runtime suite and browser checks were not independently rerun during review. The reported fresh-volume run used `--skip-build` with the existing testing PHP image; it proves fresh runtime/data initialization, not an independent clean image rebuild. Development data was preserved.

Accepted implementation details:

- One testing Compose file serves the entire suite and the disposable lifecycle check; application settings still inherit the main `.env`.
- Testing-only `/test/ping`, `/test/context`, and `/test/livewire` routes provide stable Nginx probes. Browser verification covers actual tenant page rendering and assets separately.
- Registered tenant hosts now permit the named Livewire script and update routes. This supersedes the earlier blanket Livewire restriction; platform administration remains platform-only. Updates use Stancl session scoping, and signed snapshot tenant identity rejects cross-context replay.
- Development setup instructions distinguish ordinary shutdown from destructive resets. The non-blocking review note about the ordinary shutdown example in `tests/commands.md` remains a separate cleanup outside this documentation-only update.

Earlier completion records remain historical evidence. Deferred encryption, tenant authentication, business modules and production deployment work are not part of this completion. No next feature has been selected.

## Completion and Later Work

Use the [definition of done](README.md#definition-of-done) to determine whether the feature is complete. Step 1 is complete on the documented basis above, including the developer-authorized runtime assumptions. Step 2 is complete on the review and verification basis recorded above. Step 3 is complete with plaintext credentials explicitly accepted and all applicable checks confirmed by the developer. Step 4 is complete following diff review and developer confirmation of all checks, with the shared User model decision accepted. Step 5 is complete following diff review and developer confirmation of all isolation and regression checks. Step 6 is complete following diff review and developer confirmation of all queue and regression checks, with the non-functional follow-up recorded above. Step 7 is complete on the developer-confirmed basis recorded above, with its follow-ups resolved in Step 8. Step 8 is complete following diff review and developer confirmation that all tests passed. Step 9 is complete for its approved application-test scope; its deferred real Nginx coverage was completed in Step 12. Step 10 is complete following diff review and developer confirmation that all tests passed. Step 11 is complete following review, the paused-marker fix, and developer-confirmed full-suite success. Step 12 completed on 2026-10-05 using the single development-matching testing Compose file, with reported automated checks and confirmed manual browser verification. All twelve steps and the tenant infrastructure feature are complete. Assumed results must not be described as independently observed evidence.

Production packaging, HTTPS, the load-balancer VPS, private networking between VPSs, and backup/restore verification remain later steps. They will build on these service boundaries without expanding this initial implementation.
