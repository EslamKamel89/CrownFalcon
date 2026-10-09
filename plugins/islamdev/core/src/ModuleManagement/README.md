# Module Management

Owns tenant-specific availability of optional modules in the later module-management milestone.

This directory is an organizational scaffold. It does not claim that the described behavior is implemented; introduce classes and move existing behavior only in their approved steps.

## Folder responsibilities

| Folder | Intended contents |
| --- | --- |
| `Models/` | Tenant-scoped module lifecycle and activation state, when introduced. |
| `Services/` | Module discovery for management, dependency resolution, activation, deactivation, and availability checks. |

## Boundaries

Composer autoloading and provider registration are separate from tenant activation. Core must boot before optional-module state tables exist and remains mandatory. Activation uses already-deployed code and never invokes Composer. Keep lifecycle state and caches isolated by tenant; enforce dependencies independently of user permissions.

PHP classes use the `IslamDev\Core\ModuleManagement` namespace prefix. Core owns registration; these folders are internal responsibilities of one mandatory package, not independently installed plugins.

Migrations, routes, translation/view resources, and tests belong to the corresponding package directories outside `src/`. Remove a folder's `.gitkeep` when it gains real files.

See the [Core foundation plan](../../../../../docs/features/step-2-core-foundation-and-access-management/implementation.md) for implementation order and verification requirements.
