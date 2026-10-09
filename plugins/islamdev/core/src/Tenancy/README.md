# Tenancy

Owns the tenant registry, provisioning, database placement, and tenant-context lifecycle.

This directory is an organizational scaffold. It does not claim that the described behavior is implemented; introduce classes and move existing behavior only in their approved steps.

## Folder responsibilities

| Folder | Intended contents |
| --- | --- |
| `Models/` | Tenant registry and placement models. |
| `Services/` | Shared provisioning and database-server resolution operations. |
| `Http/Middleware/` | Tenant identification, request routing, and isolation boundaries. |
| `Listeners/` | Initialization, teardown, and restoration of tenant context. |
| `Jobs/` | Tenant-aware background operations. |
| `Console/Commands/` | Tenant provisioning and maintenance commands. |

## Boundaries

Preserve existing request, session, cache, filesystem, and worker isolation during incremental moves. Development and production callers share one provisioning service; the development command alone carries the local/testing restriction. Database placement is explicit, with no automatic balancing, relocation, or fallback.

PHP classes use the `IslamDev\Core\Tenancy` namespace prefix. Core owns registration; these folders are internal responsibilities of one mandatory package, not independently installed plugins.

Migrations, routes, translation/view resources, and tests belong to the corresponding package directories outside `src/`. Remove a folder's `.gitkeep` when it gains real files.

See the [Core foundation plan](../../../../../docs/features/step-2-core-foundation-and-access-management/implementation.md) for implementation order and verification requirements.
