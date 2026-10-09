# Settings

Owns the minimum platform and tenant settings store and its administration.

This directory is an organizational scaffold. It does not claim that the described behavior is implemented; introduce classes and move existing behavior only in their approved steps.

## Folder responsibilities

| Folder | Intended contents |
| --- | --- |
| `Models/` | Settings records belonging to the current platform or tenant scope. |
| `Services/` | Settings defaults, validation, persistence, and scoped retrieval. |
| `Filament/Platform/` | Platform settings administration. |
| `Filament/Tenant/` | Tenant settings administration. |

## Boundaries

Read and write settings only within their intended scope. Scope defaults and preferences must use the configured enabled-locale registry. Keep locale resolution in Localization; Settings supplies persisted scope defaults when its schema is implemented.

PHP classes use the `IslamDev\Core\Settings` namespace prefix. Core owns registration; these folders are internal responsibilities of one mandatory package, not independently installed plugins.

Migrations, routes, translation/view resources, and tests belong to the corresponding package directories outside `src/`. Remove a folder's `.gitkeep` when it gains real files.

See the [Core foundation plan](../../../../../docs/features/step-2-core-foundation-and-access-management/implementation.md) for implementation order and verification requirements.
