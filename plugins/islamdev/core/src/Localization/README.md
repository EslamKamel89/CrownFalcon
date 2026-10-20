# Localization

Owns language selection, locale resolution, and locale lifecycle handling for requests and background work.

This directory is an organizational scaffold. It does not claim that the described behavior is implemented; introduce classes and move existing behavior only in their approved steps.

## Folder responsibilities

| Folder | Intended contents |
| --- | --- |
| `Services/` | Enabled-locale validation, preference resolution, and locale lifecycle operations. |
| `Http/Middleware/` | Apply the resolved locale after the request scope is identified and before validation or rendering. |

## Boundaries

Support an extensible configured locale registry, including direction metadata. Preference resolution and missing-translation fallback are separate contracts. The planned request flow follows Aureus: supported query `lang` → session `locale` → current-user `language` → default. Query switching persists only in the current boundary's session; unsupported query values are ignored. Later owning-scope defaults apply before the application default, while profile saves separately persist user preferences. Retain strict deployment configuration validation. These selection/persistence capabilities are planned, not implemented by this scaffold. Isolate guest preferences by session boundary and restore locale state across requests, exceptions, and reused workers. Translation resources live in the package resources directory, outside src; this area does not provide a translation editor.

PHP classes use the `IslamDev\Core\Localization` namespace prefix. Core owns registration; these folders are internal responsibilities of one mandatory package, not independently installed plugins.

Migrations, routes, translation/view resources, and tests belong to the corresponding package directories outside `src/`. Remove a folder's `.gitkeep` when it gains real files.

See the [Core foundation plan](../../../../../docs/features/step-2-core-foundation-and-access-management/implementation.md) for implementation order and verification requirements.
