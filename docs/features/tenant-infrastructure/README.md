# Tenant Infrastructure

## Objective

Build a reproducible Docker development environment and implement tenant infrastructure in eight small, independently verifiable milestones.

A developer must be able to create a tenant with one command and immediately access its subdomain without changing DNS or Nginx configuration. Each tenant must have an isolated PostgreSQL database and restricted login, with isolation extending to sessions, cache, private files, and queued jobs.

## Status

- **Plan:** Approved.
- **Implementation:** Not started under this plan; existing scaffolding is not verified completion.
- **Next milestone:** [Step 1 — Run Laravel with PostgreSQL in Docker](implementation.md#step-1--run-laravel-with-postgresql-in-docker).
- **Verification:** Pending for all eight milestones.

The [implementation plan](implementation.md) contains the work, immediate checks, and expected output for each milestone. Complete and verify one milestone before proceeding to the next.

## Implementation Workflow

ChatGPT Work generates one implementation Markdown file at a time in `implementations/tenant-infrastructure/`, using `step-NN-short-description.md`. The first file will be `step-01-run-laravel-with-postgresql-in-docker.md`; it has not been generated yet.

The developer reads the file, implements it manually, runs its checks, and pastes the diff and verification results into the ChatGPT Work discussion. ChatGPT Work reviews the actual changes and advances only after findings are resolved and the required checks pass.

During generation, only that step's implementation file is created. During review, no files are edited. Updates to this plan, progress, or the current-feature pointer require a documentation request. See the [development workflow](../../my%20ai%20assisted%20workflow.md) for the full flow.

## Agreed Approach

Use the existing Laravel and Stancl Tenancy setup. Keep one local Docker Compose stack, one shared PHP image, and straightforward configuration. Add services only when their milestone needs them.

| Concern | Decision |
| --- | --- |
| Local runtime | Docker Compose; PHP 8.4 with PHP-FPM |
| Web entry point | Nginx forwarding to PHP-FPM over an internal Docker network |
| Application instances | One; no separate load-balancer service yet |
| Database | PostgreSQL 18 with pgvector enabled in the platform and tenant databases |
| Database isolation | One platform database; one database and restricted login per tenant |
| Tenancy implementation | Existing Stancl Tenancy package |
| Platform domain | `crownfalcon.test` |
| Tenant addressing | Dynamic, single-level subdomains such as `acme.crownfalcon.test` |
| Local DNS | dnsmasq with the Mac's domain-specific resolver |
| Local protocol | HTTP initially |
| Shared state | Redis for cache, sessions, and queues, with explicit connection boundaries |
| Frontend tooling | Node.js 24 and Vite |
| Development tenant creation | A local/test-only Artisan command |
| Testing | Focused tests against separate PostgreSQL and Redis services |

Pin container image versions and preserve existing dependency lockfiles. Keep database administration credentials outside the application source mount and available only to explicit management operations.

Dynamic subdomain support has no fixed list of tenants in DNS or Nginx. The two tenants used in verification are examples for proving isolation, not a tenant limit.

## Scope

This feature includes:

- A working Docker development environment with Nginx, PostgreSQL/pgvector, Redis, and frontend tooling.
- A tenant registry and encrypted connection credentials.
- An explicit development command that creates a tenant database, restricted login, and subdomain registration.
- Subdomain identification, database switching, and central-context restoration.
- Isolation of tenant databases, sessions, cache, private files, and queued jobs.
- Automated tests and a documented setup that works from a fresh checkout.

Keep the existing user model, admin panel, and platform tables explicitly central. Do not introduce a business module just to demonstrate tenancy.

## Work Deferred

The following remain separate tasks:

- Production deployment files and production image packaging.
- HTTPS, a load-balancer VPS, multiple application instances, and private networking between VPSs.
- Production backup and restore verification.
- Tenant authentication and tenant Filament panels.
- Core and business modules.
- Automated customer onboarding, general-purpose provisioning, and billing.

The development service boundaries and runtime versions must remain suitable for later production packaging. Use ordinary Docker Compose and Artisan commands before introducing command wrappers, and reuse Stancl rather than building a custom tenancy framework.

## Definition of Done

The feature is complete when:

- A fresh checkout can start the documented Docker environment.
- New tenant subdomains work without DNS or Nginx changes.
- Every tenant has a separate PostgreSQL database and restricted login.
- pgvector works in the platform and tenant databases.
- Requests, sessions, cache, private files, and jobs remain isolated.
- Tests run against separate PostgreSQL and Redis services.
- Every milestone has passing verification evidence.

## Project Context

- [Current feature](../../CURRENT_FEATURE.md)
- [Development workflow](../../my%20ai%20assisted%20workflow.md)
- [Business Operating System specification](../../Business%20Operating%20System%20Spec.md)
- [Development roadmap](../../CrownFalcon%20Development%20Roadmap.md)

The repository remains the implementation source of truth. This document and the implementation plan describe approved intent; they do not establish that a capability is already implemented.
