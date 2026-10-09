# Security

Owns authentication and authorization for platform and tenant administration.

This directory is an organizational scaffold. It does not claim that the described behavior is implemented; introduce classes and move existing behavior only in their approved steps.

## Folder responsibilities

| Folder | Intended contents |
| --- | --- |
| `Models/` | The shared User model and scoped role/permission models, when needed. |
| `Policies/` | Authorization rules for Core resources and actions. |
| `Services/` | Authentication, permission handling, and administrator bootstrap operations. |
| `Filament/Platform/` | Platform user and access-management administration. |
| `Filament/Tenant/` | Tenant user and access-management administration. |

## Boundaries

Platform and tenant identities are separate database records and authentication contexts, even when IDs or emails match. Scope permissions and cached permission state to the current context. Module activation does not grant user permissions.

PHP classes use the `IslamDev\Core\Security` namespace prefix. Core owns registration; these folders are internal responsibilities of one mandatory package, not independently installed plugins.

Migrations, routes, translation/view resources, and tests belong to the corresponding package directories outside `src/`. Remove a folder's `.gitkeep` when it gains real files.

See the [Core foundation plan](../../../../../docs/features/step-2-core-foundation-and-access-management/implementation.md) for implementation order and verification requirements.
