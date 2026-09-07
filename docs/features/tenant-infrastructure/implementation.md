# Tenant Infrastructure Implementation Plan

## Execution Rules

This is the approved, simplified plan for the [tenant infrastructure feature](README.md).

- ChatGPT Work inspects the current repository and generates one implementation Markdown file at a time in `implementations/tenant-infrastructure/step-NN-short-description.md`. This document remains the overall approved plan.
- The developer manually implements the current milestone, runs its immediate checks, and pastes the diff and verification results for ChatGPT Work to review.
- Resolve review findings and missing verification before generating the next numbered file. Reinspect the repository before each step; existing scaffolding is not proof that the behavior works.
- During generation, create only the requested step file. During review, describe corrections without editing application files. Do not batch-generate steps or apply their code.
- Each step file must provide complete, copy-ready working code, exact paste locations, and every required command, with no omitted implementation or undocumented follow-up work. Keep explanations minimal and necessary, following the complete-code requirements in the development workflow.
- Add services only when their milestone requires them.
- The developer runs focused tests after each relevant change and Laravel Pint after PHP changes.
- Preserve existing tests, dependency lockfiles, local data, and unrelated changes.
- Follow the project's [development workflow](../../my%20ai%20assisted%20workflow.md). Approval of this plan does not itself authorize autonomous source-code implementation.
- Update this progress table and the current-step pointer when documentation updates are requested and supported by review and verification evidence. Otherwise report the status in the discussion; generation and review do not authorize tracking-file edits.

## Progress and Verification

| Step | Milestone | Status | Verification evidence |
| --- | --- | --- | --- |
| 1 | Laravel and PostgreSQL in Docker | Not started | Pending |
| 2 | Safe automated testing | Not started | Pending |
| 3 | Nginx and wildcard subdomains | Not started | Pending |
| 4 | Tenant database and login creation | Not started | Pending |
| 5 | Subdomain resolution and database isolation | Not started | Pending |
| 6 | Cache, session, and file isolation | Not started | Pending |
| 7 | Tenant-aware background jobs | Not started | Pending |
| 8 | Fresh-setup verification | Not started | Pending |

## Step 1 — Run Laravel with PostgreSQL in Docker

### Build

- Add PHP-FPM and PostgreSQL with pgvector to Compose.
- Use PHP 8.4 and PostgreSQL 18 with pinned image versions.
- Install the PHP extensions required by the existing lockfile, including PostgreSQL and Redis support.
- Configure Laravel's default connection as an explicitly named `central` PostgreSQL connection.
- Create the platform database and its restricted login.
- Enable pgvector in the platform database.
- Use persistent development storage.
- Keep database administration credentials available only to explicit management operations, outside the application source mount.
- Run migrations explicitly; never automatically reset or migrate databases during normal startup.

### Verify Immediately

- Artisan runs inside Docker and connects to PostgreSQL.
- Existing migrations succeed; running them again changes nothing.
- A vector-distance query returns the expected result.
- The platform login cannot create databases or roles.
- Data survives restarting the containers.

### Finished Result

Laravel and PostgreSQL work together inside Docker.

## Step 2 — Make Automated Testing Safe and Easy

### Build

- Add a separate test Compose configuration using the same PHP and PostgreSQL images.
- Give tests their own database service, network, credentials, and disposable storage.
- Configure feature tests to use PostgreSQL instead of SQLite.
- Keep existing tests and write new tests in Pest.
- Allow a single test file to run without Nginx, DNS, or frontend services.
- Provide a small test helper for creating and cleaning up temporary tenant databases. Do not wrap database creation in transactions.

### Verify Immediately

- A PostgreSQL-backed feature test passes twice consecutively.
- Cleanup leaves no test data behind.
- Development data remains unchanged.
- Invalid test configuration fails instead of falling back to the development database.

### Finished Result

Every remaining milestone can add focused tests immediately.

## Step 3 — Open the Application Through Nginx and Wildcard Subdomains

### Build

- Add Nginx, forwarding PHP requests to PHP-FPM over Docker's internal network.
- Use `crownfalcon.test` for the platform.
- Configure local dnsmasq and the Mac's domain-specific resolver so arbitrary subdomains resolve locally.
- Accept the platform domain and single-level tenant subdomains.
- Restrict platform routes and the existing admin panel to the platform domain.
- Return a controlled 404 for unknown tenants.
- Serve only Laravel's public directory and reject unrelated hosts.
- Add Node.js 24 and Vite for frontend development, with access restricted to the local application domains.

### Verify Immediately

- The platform homepage and admin login load through Nginx.
- An invented subdomain resolves without adding DNS or Nginx entries.
- Unknown tenant pages return 404.
- The platform admin panel is unavailable on tenant subdomains.
- Environment files and unrelated hosts are inaccessible.
- Vite updates appear in the browser.
- Compiled assets load after Vite is stopped.

### Finished Result

A usable development environment with dynamic subdomain routing. No actual tenant needs to exist yet.

## Step 4 — Create a Tenant with Its Own Database and Login

### Build

- Add an application tenant model using Stancl's database and domain support.
- Reuse the existing tenant and domain tables.
- Add explicit connection metadata columns; encrypt stored credentials and hide them from serialization.
- Store subdomain labels such as `acme`, rather than complete domain names.
- Remove automatic database creation/deletion from tenant model events.
- Add one command:

```shell
php artisan tenants:create-local {subdomain}
```

The command runs only in local/testing environments through a management container. It:

1. Validates the subdomain.
2. Creates a database and restricted tenant login.
3. Removes public access to the database.
4. Enables pgvector using administration credentials.
5. Runs tenant migrations.
6. Registers the tenant's subdomain after setup succeeds.

Generate internal database identifiers from the tenant UUID, never directly from user input. Use Stancl's existing connection switching; no custom database manager is needed for this command-driven setup.

Accept lowercase letters, digits, and internal hyphens, up to 63 characters. Reject dots, leading/trailing hyphens, duplicates, and reserved labels: `www`, `admin`, `api`, `mail`, `assets`, and `vite`.

A repeated command for an existing healthy tenant preserves its data. Failed setup cleans up only resources created by that attempt. Serialize concurrent attempts for the same label.

### Verify Immediately

- Create tenants A and B.
- Each receives its own database and login, with pgvector working.
- A's login cannot connect to B's database or the platform database.
- Neither tenant login can create roles or databases.
- Repeating creation preserves existing data.
- Invalid input and failed setup leave no routable tenant.
- The command refuses production execution.

### Finished Result

Developers can create arbitrary tenants with one command.

## Step 5 — Connect Tenant Subdomains to the Correct Database

### Build

- Use Stancl's subdomain identification middleware.
- Initialize the tenant before tenant-dependent middleware executes.
- Read connection details from the tenant registry.
- Fail if credentials or the tenant database are missing; never fall back to the platform connection.
- Restore central context after requests, including failed requests.
- Keep the existing user model, admin panel, and platform tables explicitly central.
- Provide a minimal tenant landing page showing the resolved tenant identity.

Use test-only records and routes to prove data isolation. Do not add a business module just for testing.

### Verify Immediately

- A and B open their respective tenant pages.
- Records with identical IDs contain different values in each database.
- A request through A cannot read or change B's data.
- Sequential A → B → platform requests use the correct connections.
- The same sequence works after an exception.
- Missing database credentials produce a failure, not another tenant's data.
- A newly created third tenant works without restarting Nginx.
- Vite works on tenant pages.

### Finished Result

Tenant subdomains reliably select isolated databases.

## Step 6 — Isolate Cache, Sessions, and Files

### Build

- Add Redis to development and separate Redis storage to the test environment.
- Configure distinct Redis connections for cache, sessions, and queue transport.
- Use Stancl's cache, Redis session, and filesystem bootstrappers.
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

## Step 7 — Run Tenant-Aware Background Jobs

### Build

- Add workers using the existing PHP image.
- Configure separate platform and tenant queue connections and queue names.
- Mark platform jobs as central.
- Keep queue transport on an unprefixed Redis connection.
- Use Stancl to carry tenant identity into jobs.
- Store failed-job metadata centrally.
- Ensure worker timeout is shorter than the retry interval.
- Refuse to execute tenant work when its tenant cannot be resolved.

### Verify Immediately

Use real Redis and a bounded worker process for these tests.

- A tenant job writes only to its tenant database.
- A worker processes A followed by B without leaking context.
- A failed or retried job does not contaminate the next job.
- Platform jobs use the central database.
- A job for a missing tenant fails without writing elsewhere.
- Pending jobs survive a worker restart.

### Finished Result

Background jobs respect tenant isolation.

## Step 8 — Verify the Complete Setup from Scratch

### Build

- Finish the development setup instructions in the tenant feature documentation.
- Document startup, migrations, tenant creation, focused tests, asset builds, and shutdown.
- Keep normal shutdown non-destructive.
- Document volume deletion separately as a destructive reset.
- Provide verification evidence for review. Update the feature progress and current-step pointer when a documentation update is requested, only after review and checks pass.

### Verify Immediately

Using a disposable Compose project and fresh volumes:

1. Build and start the environment.
2. Run platform migrations.
3. Create two tenants.
4. Open the platform and tenant pages.
5. Run the database and shared-state isolation tests.
6. Process tenant and platform jobs.
7. Restart services and confirm data remains.
8. Build frontend assets and verify pages without Vite.

Run focused tests after each relevant change and `vendor/bin/pint --dirty --format agent` after PHP changes. Request the complete application test suite with `php artisan test --compact` as the final regression check.

### Finished Result

Another developer can reproduce the working environment without relying on existing local state.

## Completion and Later Work

Use the [definition of done](README.md#definition-of-done) to determine whether the feature is complete. All milestones remain pending until their checks have actually passed.

Production packaging, HTTPS, the load-balancer VPS, private networking between VPSs, and backup/restore verification remain later steps. They will build on these service boundaries without expanding this initial implementation.
