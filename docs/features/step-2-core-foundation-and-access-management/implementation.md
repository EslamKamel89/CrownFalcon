# Core Foundation and Access Management — Detailed Implementation Plan

> **Historical Phase 2 · Archived after Step 58.** Steps 01–58 were completed on the original architecture. Steps 59–84 remain unimplemented here. The old roadmap numbers 3–10 refer to today’s phases 4–11. Use [Phase 3](../step-3-simplified-architecture-and-core-reconstruction/README.md) for the reconstruction and outstanding work. Earlier workflow, package choices and sequencing below are retained for reference.

## Status and purpose

**Status:** Archived after Step 58. Step 01 — Establish the package loader is completed on 2026-10-09 following diff review and the developer's confirmation that all Step 01 tests passed. Step 02 — Test package loading is completed on 2026-10-13 following diff review and developer-confirmed passing tests. The first implementation/testing pair is complete. Step 03 — Establish mandatory Core responsibilities is completed on 2026-10-13 following diff review and developer-confirmed passing tests; Step 04 — Test mandatory Core availability is completed on 2026-10-13 following diff review and supplied full-suite evidence: 118 tests passed with 2,877 assertions. Steps 01–04 and both implementation/testing pairs are complete. Step 05 — Enable package test discovery is completed on 2026-10-18 following diff review and developer-confirmed passing checks. Step 06 — Test package discovery and bootstrap is completed on 2026-10-18 following diff review and developer-confirmed passing checks. Steps 01–06 and the first three implementation/testing pairs are complete. Step 07 — Establish Core translations and language conventions is completed on 2026-10-19 following diff review and developer-confirmed passing checks. Step 08 — Test translation loading and fallback is completed on 2026-10-20 following diff review and developer-confirmed passing tests. Steps 01–08 and the first four implementation/testing pairs are complete. Step 09 — Establish locale resolution and guest preference persistence is completed on 2026-10-20 following diff review and developer-confirmed passing checks. Step 10 — Test locale precedence and guest persistence is completed on 2026-10-22 following diff review and developer-confirmed passing tests. Steps 01–10 and the first five implementation/testing pairs are complete. Step 11 — Isolate locale across requests and background work is completed on 2026-10-22 following diff review and developer-confirmed passing tests. Step 12 — Test request and worker locale restoration is completed on 2026-10-25 following diff review and developer-confirmed passing checks. Steps 01–12 and the first six implementation/testing pairs are complete. Step 13 — Establish RTL/LTR and localized presentation conventions is completed on 2026-10-25 following diff review and developer-confirmed passing checks. Step 14 — Test localized presentation and direction is completed on 2026-10-27 following diff review and developer-confirmed passing tests. Steps 01–14 and the first seven implementation/testing pairs are complete. Step 15 — Move central migrations into Core is completed on 2026-10-27 following diff review and developer-confirmed passing checks. Step 16 — Test central migration compatibility is completed on 2026-11-01 following diff review and developer-confirmed passing checks. Steps 01–16 and the first eight implementation/testing pairs are complete. Step 17 — Establish the tenant migration path is completed on 2026-11-01 following diff review and developer-confirmed passing tests. Step 18 — Test migration scope separation is completed on 2026-11-04 following diff review and developer-confirmed passing checks. Steps 01–18 and the first nine implementation/testing pairs are complete. Step 19 — Move tenant registry and request routing into Core is completed on 2026-11-09 following diff review and developer-reported passing checks. Step 20 — Test Core routing boundaries is completed on 2026-11-14 following code review and developer-confirmed passing tests. Steps 01–20 and the first ten implementation/testing pairs are complete. Step 21 — Move session, cache, and filesystem isolation into Core is completed on 2026-11-14 following diff review and developer-confirmed passing checks. Step 22 — Test moved isolation behavior is completed on 2026-11-14 following code review and developer-confirmed passing checks. Steps 01–22 and the first eleven implementation/testing pairs are complete. Step 23 — Move queue and command ownership into Core is completed on 2026-11-14 following diff review and developer-confirmed passing checks. Step 24 — Test ownership and queued-job compatibility is completed on 2026-11-16 following code review and developer-confirmed passing checks. Steps 01–24 and the first twelve implementation/testing pairs are complete. Step 25 — Extract the shared provisioning service is completed on 2026-11-16 following code review and developer-confirmed passing checks. Step 26 — Test service extraction and command delegation is completed on 2026-11-16 following code review, assistant-observed focused checks and developer-confirmed complete checks. Steps 01–26 and the first thirteen implementation/testing pairs are complete. Step 27 — Make provisioning retry and failure contracts explicit is completed on 2026-11-18 following diff review and developer-confirmed passing checks. Step 28 — Test provisioning retries, concurrency, and cleanup is completed on 2026-11-18 following diff review and developer-confirmed passing checks. Steps 01–28 and the first fourteen implementation/testing pairs are complete. Step 29 — Define configured database servers is completed on 2026-11-18 following diff review and developer-confirmed passing checks. Step 30 — Test server configuration resolution is completed on 2026-11-18 following implementation, review and assistant-observed passing checks. Steps 01–30 and the first fifteen implementation/testing pairs are complete. Step 31 — Persist tenant server assignments is completed on 2026-11-22 following code review and assistant-observed passing acceptance, focused and full-suite/infrastructure checks. Step 32 — Test placement migration and invariants is completed on 2026-11-22 following test/map review and assistant-observed focused, combined and full-suite/infrastructure checks. Steps 01–32 and the first sixteen implementation/testing pairs are complete. Step 33 — Prepare the two-server integration environment is completed on 2026-11-23 following applied diff review and assistant-observed passing acceptance, focused and full regression checks. Step 34 — Test two-server fixture safety is completed on 2026-11-23 following test and map review and assistant-observed passing checks. Steps 01–34 and the first seventeen implementation/testing pairs are complete. Step 35 — Provision on the assigned database server is completed on 2026-11-23 following diff review and assistant-observed two-server acceptance, focused regression, and full serial regression and lifecycle checks. Step 36 — Test server-aware provisioning is completed on 2026-11-23 following diff review and assistant-observed focused, combined, and full serial regression and lifecycle checks. Steps 35–36 form the eighteenth completed pair. Step 37 — Route tenant request connections by placement is completed on 2026-11-26 following diff review and assistant-observed two-server request, focused regression, and full serial regression and lifecycle checks. Step 38 — Test cross-server request routing is completed on 2026-11-26 following diff review and assistant-observed focused, related, and full serial regression and lifecycle checks. Steps 37–38 form the nineteenth completed pair. Step 39 — Route tenant maintenance through the assigned server is completed on 2026-11-26 following diff review and assistant-observed two-server maintenance, focused regression, and full serial regression and lifecycle checks. Step 40 — Test server-aware maintenance operations is completed on 2026-11-26 following diff review and assistant-observed focused, related, and full serial regression and lifecycle checks. Steps 39–40 form the twentieth completed pair. Step 41 — Switch server context safely in reused workers is completed on 2026-11-29 following diff review and assistant-observed reused-worker acceptance and regression checks. Step 42 — Test cross-server worker reuse is completed on 2026-11-29 following diff review and assistant-observed focused, full-suite, and lifecycle checks. Steps 41–42 form the twenty-first completed pair. Step 43 — Handle unavailable database servers predictably is completed on 2026-11-29 following diff review and assistant-observed outage, recovery, and regression checks. Step 44 — Test outages and recovery without fallback is completed on 2026-11-29 following diff review and assistant-observed live outage, recovery, and regression checks. Steps 43–44 form the twenty-second completed pair. Step 45 — Move the shared User model into Core is completed on 2026-12-01 following diff review and assistant-observed compatibility, focused, and full serial checks. Step 46 — Test shared User model compatibility is completed on 2026-12-01 after review and assistant-observed focused and full serial checks. Steps 45–46 form the twenty-third completed pair. Step 47 — Add tenant authentication schema is completed on 2026-12-01 after review and assistant-observed two-server, focused, and full serial checks. Step 48 — Test tenant authentication migrations is completed on 2026-12-01 after review and assistant-observed dedicated, related, and full serial checks. Steps 47–48 form the twenty-fourth completed pair. Steps 49–50 are complete as of 2026-12-05 following review and passing verification. Step 51 is complete as of 2026-12-05 following review and passing verification. Step 52 is complete as of 2026-12-05 following review and passing verification. Step 53 is complete as of 2026-12-10 following review and passing verification. Step 54 is complete as of 2026-12-10 following review and passing verification. Step 55 is complete as of 2026-12-10 following review and passing verification. Step 56 is complete as of 2026-12-10 following review and passing verification. Step 57 is complete as of 2026-12-14 following review and passing verification. Step 58 is complete as of 2026-12-14, closing Steps 57–58. Steps 59–84 were never started on this architecture. This is the detailed plan and progress record for roadmap milestone 2, not a set of executable implementation instructions. Step numbers below belong to this feature, not to the roadmap's twelve task numbers.

Build a usable mandatory Core that owns the existing infrastructure, provides shared tenant provisioning, operates tenants across configured database servers, and supports isolated platform and tenant administration. Establish configurable multilingual localization and RTL/LTR support early, before authentication and administration screens. Complete the foundation before optional module management. Website and Blog are later adaptations of Aureus ERP plugins, with `Blog → Website`; neither is needed here.

Sources of intent: [Development roadmap](../../CrownFalcon%20Development%20Roadmap.md#step-2--core-foundation-and-access-management), [Business specification](../../Business%20Operating%20System%20Spec.md), and [Development workflow](../../my%20ai%20assisted%20workflow.md). The completed tenant-infrastructure folder remains historical and unchanged. The [active-feature pointer](../../CURRENT_FEATURE.md) now identifies this feature and its next pending step, following the developer's requested documentation update.

## Repository starting point

This section records the pre-Step-01 baseline; the [Step 01 completion record](#step-01-completion-record) describes the implemented transition. At that baseline, the repository had Nwidart in `composer.json` and `config/modules.php`. Root Composer had no package-manifest merge configuration. Tenant models, middleware, listeners, commands, jobs, and providers currently live under `app/`; application infrastructure tests live under `tests/Feature/TenantInfrastructure/` with shared support under `tests/Support/`. Root PHPUnit/Pest discovery currently targets the root test folders.

`app/Console/Commands/CreateLocalTenant.php` already performs provisioning, uses a central advisory lock, checks existing tenants, and restores central context. It contains the local/testing restriction. Its migration execution and health checks reference `database/migrations/tenant`. Preserve the tested behavior during extraction before adding server selection.

`app/Models/User.php` is shared through the active database connection; `config/auth.php` currently defines the `web` guard. The central database already has user and permission migrations. These baseline facts did not prove tenant authentication, tenant permissions, Core packaging, or multi-server routing. Step 01 establishes Core package loading only; the other capabilities remain planned. The completed infrastructure's reported results are a regression baseline, not verification of this feature.

Before generating each step, inspect its actual current files, installed dependency versions, and preceding reviewed changes. Resolve differences from this starting point in that step's instructions.

## Current baseline for the remaining work

Steps 01–48 and their completion records document the transition from the original application. For Steps 49 onward, use the installed Core package and its shared Security `User` model. Core owns the central and eligible tenant migration paths. Each scope already has a `users` table and nullable `language`; matching IDs and emails across databases are covered by Step 48. The platform `web` guard and existing platform admin provider are the compatibility baseline. The tenant guard/provider, tenant panel, tenant permission storage, and permission-based admission are subsequent work.

## Fixed boundaries

- Use `plugins/islamdev/core/`, Composer name `islamdev/core`, and PHP namespace `IslamDev\Core`. One mandatory Core contains Security, Tenancy, Module Management, and Settings responsibilities. Introduce only the classes each increment needs.
- Each package owns `composer.json`, `src/`, `database/`, `resources/`, `routes/`, and `tests/`. Root Composer merges `plugins/*/*/composer.json`. Core owns the shared provider extending Spatie Laravel Package Tools. Replace Nwidart; do not retain two active loaders.
- Keep provider loading independent of optional tenant activation. Core must boot without module-state tables. Step 3 supplies optional lifecycle state, dependency resolution, and availability enforcement.
- Package migrations have separate `database/migrations/central/` and `database/migrations/tenant/` paths. Preserve historical filenames and migration records when moving existing migrations.
- Localization is an early Core capability: configuration-driven multilingual translation loading, locale resolution, guest preference persistence, request/worker isolation, and RTL/LTR presentation precede authentication and management UI. Later schemas and settings attach persisted preferences/defaults to this foundation.
- Core Security owns one connection-neutral Eloquent `User` model. The platform and each tenant own their `users` table and records through their respective migration scopes. Resolve the platform or tenant context before looking up or authorizing a user. Matching IDs or emails never establish shared identity or access across databases. Authentication, sessions, and administration remain isolated by context.
- Direct business-record references to users stay within the database that owns the record. For example, a tenant invoice's `created_by_user_id` references that tenant's `users.id` through an ordinary foreign key. Resolve the actor in the destination context before assigning the reference, since a foreign key only verifies that the ID exists locally. See the [database-scoped user identity decision](../../Business%20Operating%20System%20Spec.md#database-scoped-user-identities-and-references).
- One provisioning service works for development and production callers. Only the development/testing command has the environment restriction. Production entry points and onboarding orchestration remain roadmap milestone 4.
- Server IDs refer to explicitly configured PostgreSQL instances. Persist placement centrally. Existing tenants remain on their current server. No fallback, balancing, relocation, failover, or central replicas are introduced.
- Docker/Nginx, environment configuration, minimal application bootstrap, and environment-level test tooling may remain outside Core. Move application behavior and its tests into Core incrementally.

## Configurable language contract

Adopt Aureus ERP's localization structure as the baseline: `config/app.php` owns `app.supported_locales`, keyed by locale identifier with `label`, `native`, optional `flag`, and an explicit boolean `rtl`. Keep `app.locale` and `app.fallback_locale` configurable through `APP_LOCALE` and `APP_FALLBACK_LOCALE`. Derive direction from `rtl`; do not maintain a second direction registry. Initially ship Arabic and English, while supporting additional configured languages without application-code changes.

Each package owns `resources/lang/{locale}/` PHP catalogues, organized by functional area and mirroring relevant Filament paths. Core uses `plugins/islamdev/core/resources/lang/{locale}/` and `core::` keys, for example `core::messages.welcome` and, when the corresponding page exists, `core::filament/pages/profile.fields.language`. Register translations with `->hasTranslations()` through Core's existing Spatie Package Tools provider inheritance. Prefer these namespaced PHP catalogues for Core interface text; Aureus also loads JSON translations, but this does not require introducing a parallel JSON catalogue for the same strings.

The application supports an extensible set of languages, not a fixed Arabic/English pair. Deployment configuration owns the enabled-locale registry, application default, translation fallback, and each locale’s direction and display names. Platform/tenant administrators choose their scope default from that registry; users and guests choose preferences from the same registry. This scope does not require a translation editor or deployment-configuration management UI. Follow the [research and adaptation record](#aureus-localization-research-and-adoption) when generating localization steps; use Aureus's query/session-first preference flow within CrownFalcon's isolation requirements.

Adding a language means supplying its translation resources and registering/enabling it through configuration, then rebuilding configuration caches and refreshing long-lived workers through the normal deployment process. Selectors and validation must pick up that registry automatically. A locale’s inclusion does not automatically translate missing strings: those use the configured translation fallback. The fallback for a missing translation key is distinct from the preference-resolution chain that selects the active locale.

If a language is disabled, existing user, guest, or scope preferences may become stale. Skip unsupported query and persisted values and continue through the resolution chain; never fail a request or silently rewrite another user’s preference. Invalid application default/fallback configuration must fail validation clearly. Test disabling a selected locale, enabling a third locale, regional identifiers, a non-English fallback, and an RTL locale other than Arabic using small test catalogues. Arabic and English remain initial shipped languages and useful direction checks, not an architectural limit.

## Aureus reference and adaptation

Use Aureus as the starting point, recording the inspected upstream revision in each relevant implementation output. Its [root Composer manifest](https://github.com/aureuserp/aureuserp/blob/master/composer.json) demonstrates merged plugin manifests. Its [package provider](https://github.com/aureuserp/aureuserp/blob/master/plugins/webkul/plugin-manager/src/PackageServiceProvider.php) extends Spatie Package Tools and registers package resources. CrownFalcon adapts that structure into mandatory Core, with explicit database scope rather than upstream global installed-state migration and route gates.

Inspect Aureus Security's models, policies, resources, plugin registration, and settings when generating the corresponding steps. Reuse organization and suitable small behaviors; do not import company, partner, employee, or customer-panel assumptions. The upstream `webkul` name does not become CrownFalcon's namespace. Avoid importing Aureus's full dependency list.

### Aureus localization research and adoption

**Research recorded:** 2026-10-18. **Inspected source revision:** `44862a7d7d373ca4a37ab887e1c7fe50ff04caf7`. The developer requested staying close to Aureus's actual localization structure. This is an adopted design and source-research record, not implementation or passing-test evidence. At the time of this research, Step 07 had not started; its subsequent implementation is recorded in the [Step 07 completion record](#step-07-completion-record). The pinned sources below record the initial comparison; the 2026-10-20 locale-flow reinspection below governs Steps 09 onward. Earlier completion records retain their own historical upstream revisions.

| Concern               | Observed Aureus implementation                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                | CrownFalcon adoption                                                                                                                                                                                                                                                                                                                                                                                                               |
| --------------------- | ----------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------- | ---------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------- |
| Registry and defaults | [`config/app.php`](https://github.com/aureuserp/aureuserp/blob/44862a7d7d373ca4a37ab887e1c7fe50ff04caf7/config/app.php) defines `supported_locales` with `label`, `native`, `flag`, and boolean `rtl`. It registers `en`, `ar`, `es`, `pt_BR`, and `fr`; application and translation fallback locales come from environment-backed configuration.                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                             | Use the same configuration location, keys, and metadata shape. Initially supply `ar` and `en`; adding another locale requires configuration and resources. Flags are optional presentation metadata, not language identity.                                                                                                                                                                                                        |
| Package catalogues    | Support and Security own `resources/lang/{locale}/` PHP files organized under functional paths such as `filament/pages/profile.php`. The [English profile catalogue](https://github.com/aureuserp/aureuserp/blob/44862a7d7d373ca4a37ab887e1c7fe50ff04caf7/plugins/webkul/support/resources/lang/en/filament/pages/profile.php) and [Arabic counterpart](https://github.com/aureuserp/aureuserp/blob/44862a7d7d373ca4a37ab887e1c7fe50ff04caf7/plugins/webkul/support/resources/lang/ar/filament/pages/profile.php) illustrate matching nested keys.                                                                                                                                                                                                                                                                                                                                                                                                                            | Preserve locale directories, functional file organization, and package namespaces under `islamdev/core`; introduce only catalogues needed by the current step.                                                                                                                                                                                                                                                                     |
| Provider loading      | [`SecurityServiceProvider`](https://github.com/aureuserp/aureuserp/blob/44862a7d7d373ca4a37ab887e1c7fe50ff04caf7/plugins/webkul/security/src/SecurityServiceProvider.php) declares `->hasTranslations()`. The [shared provider](https://github.com/aureuserp/aureuserp/blob/44862a7d7d373ca4a37ab887e1c7fe50ff04caf7/plugins/webkul/plugin-manager/src/PackageServiceProvider.php) loads namespaced PHP catalogues, package JSON translations, and JSON overrides from the application language vendor path. Translation loading is outside installed-state route/migration gates.                                                                                                                                                                                                                                                                                                                                                                                            | Declare `->hasTranslations()` on Core using its existing Spatie inheritance. Keep translations available without optional activation or settings/user tables. Do not copy Aureus's custom provider lifecycle or installed-state gates.                                                                                                                                                                                             |
| Request selection     | [`SetLocale`](https://github.com/aureuserp/aureuserp/blob/44862a7d7d373ca4a37ab887e1c7fe50ff04caf7/app/Http/Middleware/SetLocale.php) accepts only registry keys and resolves query `lang` → session `locale` → user `language` → a supported configured default. A valid query selection updates the session, not the user record. It is appended to the [web middleware](https://github.com/aureuserp/aureuserp/blob/44862a7d7d373ca4a37ab887e1c7fe50ff04caf7/bootstrap/app.php) and included in panel middleware.                                                                                                                                                                                                                                                                                                                                                                                                                                                          | Reuse supported-value checks, session persistence, and application-locale application in Steps 09–12. Adopt this query/session-first flow, including ignoring unsupported input and session-only query persistence. Keep middleware and shared selector resources in mandatory Core, and integrate after the current platform/tenant session is available; do not copy Aureus's app-level ownership or customer identity boundary. |
| Profile preference    | The [profile page](https://github.com/aureuserp/aureuserp/blob/44862a7d7d373ca4a37ab887e1c7fe50ff04caf7/plugins/webkul/support/src/Filament/Pages/Profile.php) builds options from registry metadata. A supported saved language updates the user and, when changed, the application locale and session.                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                      | Reuse registry-driven choices when user preferences are introduced in their scheduled steps. Step 07 must not add user-schema or profile dependencies.                                                                                                                                                                                                                                                                             |
| Switchers             | [`HasRtlSupport`](https://github.com/aureuserp/aureuserp/blob/44862a7d7d373ca4a37ab887e1c7fe50ff04caf7/plugins/webkul/support/src/Traits/HasRtlSupport.php) configures the third-party language switcher but hides it inside/outside panels and excludes admin/customer. The [customer panel](https://github.com/aureuserp/aureuserp/blob/44862a7d7d373ca4a37ab887e1c7fe50ff04caf7/app/Providers/Filament/CustomerPanelProvider.php) explicitly registers a [custom registry-driven view](https://github.com/aureuserp/aureuserp/blob/44862a7d7d373ca4a37ab887e1c7fe50ff04caf7/resources/views/filament/components/language-switcher.blade.php), which uses `lang` query links. An [authentication switcher view](https://github.com/aureuserp/aureuserp/blob/44862a7d7d373ca4a37ab887e1c7fe50ff04caf7/resources/views/filament/components/auth-language-switcher.blade.php) remains hard-coded to Arabic/English; its presence alone does not establish active registration. | Follow the registry-driven selector pattern in Step 09. Do not reproduce the two-language-only view or add the third-party switcher dependency merely because upstream includes it.                                                                                                                                                                                                                                                |
| Direction and views   | `HasRtlSupport` derives RTL locales from registry metadata, supplies shared view variables and Blade helpers, and registers Filament render hooks. Its [script](https://github.com/aureuserp/aureuserp/blob/44862a7d7d373ca4a37ab887e1c7fe50ff04caf7/plugins/webkul/support/resources/views/rtl/script.blade.php) sets document `lang`/`dir`; its [styles](https://github.com/aureuserp/aureuserp/blob/44862a7d7d373ca4a37ab887e1c7fe50ff04caf7/plugins/webkul/support/resources/views/rtl/styles.blade.php) apply broad RTL overrides, keep email/URL/telephone inputs LTR, and select an Arabic font for RTL. Some overridden Filament navigation views also read `filament-panels::layout.direction`.                                                                                                                                                                                                                                                                      | Follow shared metadata-driven direction and mixed-text handling in Step 13. Check native Filament behavior before adding overrides; ensure document, shared helpers, and navigation agree. Do not apply an Arabic-only font assumption to every RTL language. Map regional translation identifiers to valid HTML language tags where needed.                                                                                       |

The [official resources documentation](https://devdocs.aureuserp.com/master/plugins/resources.html) corroborates `resources/lang`, `->hasTranslations()`, and namespaced keys that mirror Filament paths. Aureus's root manifest also includes Spatie translatable and its Filament integration; its [admin panel](https://github.com/aureuserp/aureuserp/blob/44862a7d7d373ca4a37ab887e1c7fe50ff04caf7/app/Providers/Filament/AdminPanelProvider.php) passes registry locale keys to the content-translation plugin. That concerns translatable record content and does not require those dependencies for Core interface localization. Tenant-authored content remains Website/Blog scope.

**Adopted flow and required CrownFalcon adaptations:**

- **Preference precedence and input handling:** Adopt Aureus's supported query `lang` → session `locale` → current user `language` → configured default order for both guests and authenticated users. Ignore unsupported or non-string query/session values rather than returning a validation error or changing the session. A supported query choice writes session `locale` only when changed; it never writes the user record. Profile preference writes remain a separate authenticated operation. This 2026-10-20 decision supersedes the earlier user-first and invalid-query-rejection requirements; historical completed-step records remain unchanged.
- **Configuration validity:** Aureus tolerates unsupported application defaults by trying the translation fallback, then the first supported locale, then `en`. CrownFalcon validates configured application default/fallback membership and metadata clearly rather than silently repairing invalid deployment configuration. Stale persisted preferences still fall through safely. Translation fallback remains distinct from preference resolution.
- **Lifecycle isolation:** The inspected middleware sets the application locale and returns the downstream response without a restoration block. It does not establish CrownFalcon's request/exception/real-worker restoration guarantees. Keep Steps 11–12 and their later multi-server regression coverage.
- **Testing:** Reuse the behavioral ideas from the middleware tests and [profile tests](https://github.com/aureuserp/aureuserp/blob/44862a7d7d373ca4a37ab887e1c7fe50ff04caf7/plugins/webkul/support/tests/Feature/Locale/ProfileLanguageUpdateTest.php): supported/default choices, ignored stale values, session persistence, profile persistence, and unrelated-field preservation. Do not import ERP installation helpers or treat upstream test source as proof that CrownFalcon passes. Retain the approved third-locale, non-English fallback, non-Arabic RTL, tenant-boundary, and worker checks.

**Locale-flow reinspection and adoption — 2026-10-20:** Inspected current Aureus revision `36744b5972f2b0cfdf602bea5418bbb57acdc844`. Its [middleware](https://github.com/aureuserp/aureuserp/blob/36744b5972f2b0cfdf602bea5418bbb57acdc844/app/Http/Middleware/SetLocale.php), [middleware tests](https://github.com/aureuserp/aureuserp/blob/36744b5972f2b0cfdf602bea5418bbb57acdc844/plugins/webkul/support/tests/Feature/Locale/SetLocaleMiddlewareTest.php), [registry-driven selector](https://github.com/aureuserp/aureuserp/blob/36744b5972f2b0cfdf602bea5418bbb57acdc844/resources/views/filament/components/language-switcher.blade.php), [web registration](https://github.com/aureuserp/aureuserp/blob/36744b5972f2b0cfdf602bea5418bbb57acdc844/bootstrap/app.php), and [customer panel integration](https://github.com/aureuserp/aureuserp/blob/36744b5972f2b0cfdf602bea5418bbb57acdc844/app/Providers/Filament/CustomerPanelProvider.php) confirm the flow above. The selector preserves the current URL and other query parameters through `fullUrlWithQuery(['lang' => $code])`; switching reloads that same host/path, without a separate language-change endpoint. Register middleware on web requests and explicitly on panels whose middleware stack needs it, after session startup and tenant identification. Reuse Core-owned integration for the existing tenant-aware Livewire update route without replacing its session-owner or snapshot checks. These sources establish upstream behavior, not CrownFalcon implementation or passing checks.

**CrownFalcon compatibility contract:** Keep `IslamDev\Core` ownership, package translation resources, the existing strict `LocaleConfiguration` validation, and current platform/tenant session, authentication, and host boundaries. Aureus's defensive default chain is supported `app.locale` → supported `app.fallback_locale` → first enabled locale → `en`; CrownFalcon rejects invalid deployment configuration at boot, so valid operation reaches its application default without needing silent repair or hard-coded language fallback. Do not weaken the completed configuration contract to copy those defensive branches. Step 09 introduces no user/settings schema and reads no future preference column. Later user integration supplies the current boundary's saved preference. In Steps 77–80, insert a supported owning-scope default after user preference and before the application default: supported query → supported session → supported current-user preference → supported owning-scope default → application default. Until then the scope default equals the application default. Request/exception/worker restoration remains CrownFalcon-specific work in Steps 11–12; do not claim Aureus's middleware already provides it.

**Step boundaries:** Step 07 adopts the registry, catalogue layout, key convention, and translation-provider declaration; Step 08 tests them. Selector/resolution, lifecycle isolation, and presentation are assigned to Steps 09–14; current completion status is recorded in the progress tracker. Later user/settings integration remains in its existing scheduled steps. No unrelated step or completion status changes follow from this research.

## Delivery and verification rules

There are **36 implementation/testing pairs, 74 steps**. Every odd step changes one bounded capability; the immediately following even step creates or extends tests for it. Work in order. No implementation files are generated by this plan.

Each requested output will be `implementations/core-foundation-and-access-management/step-NN-short-description.md`. Use the title below to derive the descriptive filename. Generate only the requested output, containing complete code, exact paths, setup commands, immediate checks, and review handoff, as required by the workflow.

For every implementation step:

1. Inspect the current affected code and installed versions; consult relevant package documentation before choosing APIs.
2. Make only that increment in the generated instructions. Preserve current behavior outside its stated change.
3. Include existing focused regression checks and immediate observable checks. Test namespace/discovery repairs needed to keep existing tests runnable belong with a move.
4. Review the developer's diff and results before generating its test step. The pair is still incomplete at this point.

For every test step:

1. Create or extend focused Pest tests for the preceding behavior, including its specified failure cases. Reuse existing meaningful coverage instead of duplicating it.
2. Keep package-loader tests and their support code in Core from Step 02, with the minimum explicit discovery/bootstrap wiring needed to run them. Step 05 establishes full Core Unit/Feature discovery and shared bootstrap. Steps 19–24 move tenancy infrastructure application tests and relevant support alongside their application behavior. Keep environment-level tooling at the root where appropriate.
3. Exercise actual PostgreSQL connections for provisioning, migrations, permissions, and server isolation. Use real workers/processes when proving worker reuse or concurrency. Fakes cannot establish these boundaries.
4. Use isolated testing infrastructure, deterministic fixture identifiers, explicit cleanup, and bounded process waits. Never reset development data. Preserve the existing infrastructure test harness conventions.
5. Run the narrowest applicable checks, supply the diff and results, and resolve failures before advancing. Run Pint for changed PHP. At phase boundaries request the complete regression suite through the project's documented testing environment.

Use HTTP/component tests for access-management behavior and manual browser checks for rendered interaction. Do not assume a browser-testing dependency is installed. Do not install additional testing dependencies merely to follow this plan.

Temporary executable PHP checks use only the root `playground.php`, following the [shared workflow decision](../../my%20ai%20assisted%20workflow.md#temporary-checks-use-playgroundphp). Supply complete temporary file contents, direct execution commands in the isolated testing project, and backup/restoration and probe cleanup instructions. Do not use inline PHP, Tinker snippets, or separate temporary scripts. Keep permanent coverage in Pest and retain existing permanent test helpers; this decision does not change step order or completion status.

## Order of remaining work

Historical sequence only. The first item closed with Step 58. The remaining items are inputs to Phase 3 sections 3.15–3.21.

1. **53–58:** Establish scoped permission storage, isolate permission state, then enforce policies and bootstrap local administrators.
2. **59–62:** Establish scoped audit history, then build the tenant-wide access gate and audited operator holds.
3. **63–64:** Implement platform tenant ownership and retry-safe first-administrator onboarding under an onboarding hold.
4. **65–68:** Implement account suspension and session revocation, then reuse revocation for operator credential recovery.
5. **69–70:** Transfer ownership to an explicitly selected platform owner and eligible tenant-local administrator.
6. **71–76:** Add authorized platform user, tenant user, and role management in that order.
7. **77–80:** Establish scoped settings persistence and default resolution before exposing settings pages.
8. **81–84:** Verify fresh setup, nondestructive upgrade, interrupted onboarding, and the complete Core journey.

## Roadmap coverage

| Approved task                            | Detailed steps                                       |
| ---------------------------------------- | ---------------------------------------------------- |
| 1. Package loading                       | 01–02                                                |
| 2. Mandatory Core                        | 03–04                                                |
| 3. Migration and test discovery          | 05–06, 15–18                                         |
| Approved early localization scope        | 07–14; persistence/UI integration in 47–52 and 77–80 |
| 4. Move infrastructure                   | 19–24                                                |
| 5. Shared provisioning service           | 25–28                                                |
| 6. Database-server assignments           | 29–32                                                |
| 7. Server-aware provisioning and runtime | 33–44                                                |
| 8. Platform and tenant authentication    | 45–52                                                |
| Core audit, tenant access, and owner lifecycle | 59–64, 69–70 |
| 9. Roles, permissions, and account access | 53–58, 65–68                                                |
| 10. Minimum administration UI            | 71–76                                                |
| 11. Basic settings                       | 77–80                                                |
| 12. Complete verification                | 81–84                                                |

## Progress tracker

Update status only from reviewed implementation and verification evidence. Use **Not started**, **In progress**, **Awaiting review**, or **Completed — YYYY-MM-DD**. An implementation step may be accepted while its paired test step remains pending; the pair is complete only after both are verified. Replace “Pending” with a link to the relevant completion record when evidence is recorded; do not mark a step complete because instructions were generated.

| Step | Milestone                                                                                                                                        | Status                 | Verification evidence                           |
| ---- | ------------------------------------------------------------------------------------------------------------------------------------------------ | ---------------------- | ----------------------------------------------- |
| 1    | [Establish the package loader](#step-01--establish-the-package-loader)                                                                           | Completed — 2026-10-09 | [Completion record](#step-01-completion-record) |
| 2    | [Test package loading](#step-02--test-package-loading)                                                                                           | Completed — 2026-10-11 | [Completion record](#step-02-completion-record) |
| 3    | [Establish mandatory Core responsibilities](#step-03--establish-mandatory-core-responsibilities)                                                 | Completed — 2026-10-13 | [Completion record](#step-03-completion-record) |
| 4    | [Test mandatory Core availability](#step-04--test-mandatory-core-availability)                                                                   | Completed — 2026-10-13 | [Completion record](#step-04-completion-record) |
| 5    | [Enable package test discovery](#step-05--enable-package-test-discovery)                                                                         | Completed — 2026-10-15 | [Completion record](#step-05-completion-record) |
| 6    | [Test package discovery and bootstrap](#step-06--test-package-discovery-and-bootstrap)                                                           | Completed — 2026-10-18 | [Completion record](#step-06-completion-record) |
| 7    | [Establish Core translations and language conventions](#step-07--establish-core-translations-and-language-conventions)                           | Completed — 2026-10-19 | [Completion record](#step-07-completion-record) |
| 8    | [Test translation loading and fallback](#step-08--test-translation-loading-and-fallback)                                                         | Completed — 2026-10-20 | [Completion record](#step-08-completion-record) |
| 9    | [Establish locale resolution and guest preference persistence](#step-09--establish-locale-resolution-and-guest-preference-persistence)           | Completed — 2026-10-20 | [Completion record](#step-09-completion-record) |
| 10   | [Test locale precedence and guest persistence](#step-10--test-locale-precedence-and-guest-persistence)                                           | Completed — 2026-10-21 | [Completion record](#step-10-completion-record) |
| 11   | [Isolate locale across requests and background work](#step-11--isolate-locale-across-requests-and-background-work)                               | Completed — 2026-10-22 | [Completion record](#step-11-completion-record) |
| 12   | [Test request and worker locale restoration](#step-12--test-request-and-worker-locale-restoration)                                               | Completed — 2026-10-24 | [Completion record](#step-12-completion-record) |
| 13   | [Establish RTL/LTR and localized presentation conventions](#step-13--establish-rtlltr-and-localized-presentation-conventions)                    | Completed — 2026-10-25 | [Completion record](#step-13-completion-record) |
| 14   | [Test localized presentation and direction](#step-14--test-localized-presentation-and-direction)                                                 | Completed — 2026-10-26 | [Completion record](#step-14-completion-record) |
| 15   | [Move central migrations into Core](#step-15--move-central-migrations-into-core)                                                                 | Completed — 2026-10-27 | [Completion record](#step-15-completion-record) |
| 16   | [Test central migration compatibility](#step-16--test-central-migration-compatibility)                                                           | Completed — 2026-10-28 | [Completion record](#step-16-completion-record) |
| 17   | [Establish the tenant migration path](#step-17--establish-the-tenant-migration-path)                                                             | Completed — 2026-11-01 | [Completion record](#step-17-completion-record) |
| 18   | [Test migration scope separation](#step-18--test-migration-scope-separation)                                                                     | Completed — 2026-11-04 | [Completion record](#step-18-completion-record) |
| 19   | [Move tenant registry and request routing into Core](#step-19--move-tenant-registry-and-request-routing-into-core)                               | Completed — 2026-11-09 | [Completion record](#step-19-completion-record) |
| 20   | [Test Core routing boundaries](#step-20--test-core-routing-boundaries)                                                                           | Completed — 2026-11-14 | [Completion record](#step-20-completion-record) |
| 21   | [Move session, cache, and filesystem isolation into Core](#step-21--move-session-cache-and-filesystem-isolation-into-core)                       | Completed — 2026-11-14 | [Completion record](#step-21-completion-record) |
| 22   | [Test moved isolation behavior](#step-22--test-moved-isolation-behavior)                                                                         | Completed — 2026-11-14 | [Completion record](#step-22-completion-record) |
| 23   | [Move queue and command ownership into Core](#step-23--move-queue-and-command-ownership-into-core)                                               | Completed — 2026-11-14 | [Completion record](#step-23-completion-record) |
| 24   | [Test ownership and queued-job compatibility](#step-24--test-ownership-and-queued-job-compatibility)                                             | Completed — 2026-11-16 | [Completion record](#step-24-completion-record) |
| 25   | [Extract the shared provisioning service](#step-25--extract-the-shared-provisioning-service)                                                     | Completed — 2026-11-16 | [Completion record](#step-25-completion-record) |
| 26   | [Test service extraction and command delegation](#step-26--test-service-extraction-and-command-delegation)                                       | Completed — 2026-11-16 | [Completion record](#step-26-completion-record) |
| 27   | [Make provisioning retry and failure contracts explicit](#step-27--make-provisioning-retry-and-failure-contracts-explicit)                       | Completed — 2026-11-18 | [Completion record](#step-27-completion-record)                                         |
| 28   | [Test provisioning retries, concurrency, and cleanup](#step-28--test-provisioning-retries-concurrency-and-cleanup)                               | Completed — 2026-11-18 | [Completion record](#step-28-completion-record)                                         |
| 29   | [Define configured database servers](#step-29--define-configured-database-servers)                                                               | Completed — 2026-11-18 | [Completion record](#step-29-completion-record)                                         |
| 30   | [Test server configuration resolution](#step-30--test-server-configuration-resolution)                                                           | Completed — 2026-11-18 | [Completion record](#step-30-completion-record)                                         |
| 31   | [Persist tenant server assignments](#step-31--persist-tenant-server-assignments)                                                                 | Completed 2026-11-22 | Assistant-observed checks passed |
| 32   | [Test placement migration and invariants](#step-32--test-placement-migration-and-invariants)                                                     | Completed — 2026-11-22 | [Completion record](#step-32-completion-record) |
| 33   | [Prepare the two-server integration environment](#step-33--prepare-the-two-server-integration-environment)                                       | Completed — 2026-11-23 | [Completion record](#step-33-completion-record) |
| 34   | [Test two-server fixture safety](#step-34--test-two-server-fixture-safety)                                                                       | Completed — 2026-11-23 | [Completion record](#step-34-completion-record) |
| 35   | [Provision on the assigned database server](#step-35--provision-on-the-assigned-database-server)                                                 | Completed — 2026-11-23 | [Completion record](#step-35-completion-record) |
| 36   | [Test server-aware provisioning](#step-36--test-server-aware-provisioning)                                                                       | Completed — 2026-11-23 | [Completion record](#step-36-completion-record) |
| 37   | [Route tenant request connections by placement](#step-37--route-tenant-request-connections-by-placement)                                         | Completed — 2026-11-26 | [Completion record](#step-37-completion-record) |
| 38   | [Test cross-server request routing](#step-38--test-cross-server-request-routing)                                                                 | Completed — 2026-11-26 | [Completion record](#step-38-completion-record) |
| 39   | [Route tenant maintenance through the assigned server](#step-39--route-tenant-maintenance-through-the-assigned-server)                           | Completed — 2026-11-26 | [Completion record](#step-39-completion-record) |
| 40   | [Test server-aware maintenance operations](#step-40--test-server-aware-maintenance-operations)                                                   | Completed — 2026-11-26 | [Completion record](#step-40-completion-record) |
| 41   | [Switch server context safely in reused workers](#step-41--switch-server-context-safely-in-reused-workers)                                       | Completed — 2026-11-29 | [Completion record](#step-41-completion-record) |
| 42   | [Test cross-server worker reuse](#step-42--test-cross-server-worker-reuse)                                                                       | Completed — 2026-11-29 | [Completion record](#step-42-completion-record) |
| 43   | [Handle unavailable database servers predictably](#step-43--handle-unavailable-database-servers-predictably)                                     | Completed — 2026-11-29 | [Completion record](#step-43-completion-record) |
| 44   | [Test outages and recovery without fallback](#step-44--test-outages-and-recovery-without-fallback)                                               | Completed — 2026-11-29 | [Completion record](#step-44-completion-record) |
| 45   | [Move the shared User model into Core](#step-45--move-the-shared-user-model-into-core)                                                           | Completed — 2026-12-01 | [Completion record](#step-45-completion-record) |
| 46   | [Test shared User model compatibility](#step-46--test-shared-user-model-compatibility)                                                           | Completed — 2026-12-01 | [Completion record](#step-46-completion-record) |
| 47   | [Add tenant authentication schema](#step-47--add-tenant-authentication-schema)                                                                   | Completed — 2026-12-01 | [Completion record](#step-47-completion-record) |
| 48   | [Test tenant authentication migrations](#step-48--test-tenant-authentication-migrations)                                                         | Completed — 2026-12-01 | [Completion record](#step-48-completion-record) |
| 49   | [Separate platform and tenant authentication contexts](#step-49--separate-platform-and-tenant-authentication-contexts)                           | Completed — 2026-12-05 | [Completion record](#step-49-completion-record) |
| 50   | [Test authentication boundary isolation](#step-50--test-authentication-boundary-isolation)                                                       | Completed — 2026-12-05 | [Completion record](#step-50-completion-record) |
| 51   | [Establish platform and tenant panel entry points](#step-51--establish-platform-and-tenant-panel-entry-points)                                   | Completed — 2026-12-05 | [Completion record](#step-51-completion-record) |
| 52   | [Test panel entry boundaries](#step-52--test-panel-entry-boundaries)                                                                             | Completed — 2026-12-05 | [Completion record](#step-52-completion-record) |
| 53   | [Establish scoped roles and permission storage](#step-53--establish-scoped-roles-and-permission-storage)                                         | Completed — 2026-12-10 | [Completion record](#step-53-completion-record) |
| 54   | [Test permission schema and relationships](#step-54--test-permission-schema-and-relationships)                                                   | Completed — 2026-12-10 | [Completion record](#step-54-completion-record) |
| 55   | [Isolate permission caches and in-memory state](#step-55--isolate-permission-caches-and-in-memory-state)                                         | Completed — 2026-12-10 | [Completion record](#step-55-completion-record) |
| 56   | [Test permission state across context changes](#step-56--test-permission-state-across-context-changes)                                           | Completed — 2026-12-10 | [Completion record](#step-56-completion-record) |
| 57   | [Implement Core authorization policies and administrator bootstrap](#step-57--implement-core-authorization-policies-and-administrator-bootstrap) | Completed — 2026-12-14 | [Completion record](#step-57-completion-record) |
| 58   | [Test policies and bootstrap safety](#step-58--test-policies-and-bootstrap-safety)                                                               | Completed — 2026-12-14 | [Completion record](#step-58-completion-record) |
| 59   | [Record scoped Core audit history](#step-59--record-scoped-core-audit-history) | Not started | Pending |
| 60   | [Test scoped Core audit history](#step-60--test-scoped-core-audit-history) | Not started | Pending |
| 61   | [Enforce and manage tenant-wide access](#step-61--enforce-and-manage-tenant-wide-access) | Not started | Pending |
| 62   | [Test tenant-wide access holds](#step-62--test-tenant-wide-access-holds) | Not started | Pending |
| 63   | [Establish tenant ownership and operator onboarding](#step-63--establish-tenant-ownership-and-operator-onboarding) | Not started | Pending |
| 64   | [Test tenant ownership and operator onboarding](#step-64--test-tenant-ownership-and-operator-onboarding) | Not started | Pending |
| 65   | [Suspend and restore local user access](#step-65--suspend-and-restore-local-user-access) | Not started | Pending |
| 66   | [Test account suspension and restoration](#step-66--test-account-suspension-and-restoration) | Not started | Pending |
| 67   | [Recover scoped account credentials through Artisan](#step-67--recover-scoped-account-credentials-through-artisan) | Not started | Pending |
| 68   | [Test operator credential recovery](#step-68--test-operator-credential-recovery) | Not started | Pending |
| 69   | [Transfer tenant ownership through Artisan](#step-69--transfer-tenant-ownership-through-artisan) | Not started | Pending |
| 70   | [Test tenant ownership transfer](#step-70--test-tenant-ownership-transfer) | Not started | Pending |
| 71   | [Add platform user administration](#step-71--add-platform-user-administration)                                                                   | Not started            | Pending                                         |
| 72   | [Test platform user administration](#step-72--test-platform-user-administration)                                                                 | Not started            | Pending                                         |
| 73   | [Add tenant user administration](#step-73--add-tenant-user-administration)                                                                       | Not started            | Pending                                         |
| 74   | [Test tenant user administration](#step-74--test-tenant-user-administration)                                                                     | Not started            | Pending                                         |
| 75   | [Add role and permission administration](#step-75--add-role-and-permission-administration)                                                       | Not started            | Pending                                         |
| 76   | [Test access-management UI](#step-76--test-access-management-ui)                                                                                 | Not started            | Pending                                         |
| 77   | [Implement the minimum scoped settings store](#step-77--implement-the-minimum-scoped-settings-store)                                             | Not started            | Pending                                         |
| 78   | [Test settings defaults, persistence, and isolation](#step-78--test-settings-defaults-persistence-and-isolation)                                 | Not started            | Pending                                         |
| 79   | [Expose and apply basic settings](#step-79--expose-and-apply-basic-settings)                                                                     | Not started            | Pending                                         |
| 80   | [Test settings administration and visible behavior](#step-80--test-settings-administration-and-visible-behavior)                                 | Not started            | Pending                                         |
| 81   | [Complete fresh-setup and upgrade integration](#step-81--complete-fresh-setup-and-upgrade-integration)                                           | Not started            | Pending                                         |
| 82   | [Test fresh setup and existing-install upgrade](#step-82--test-fresh-setup-and-existing-install-upgrade)                                         | Not started            | Pending                                         |
| 83   | [Close remaining Core integration gaps](#step-83--close-remaining-core-integration-gaps)                                                         | Not started            | Pending                                         |
| 84   | [Test the complete Core journey and close the feature](#step-84--test-the-complete-core-journey-and-close-the-feature)                           | Not started            | Pending                                         |

## Detailed steps

The progress tracker records current status; future steps remain **not started**. Unless stated otherwise, each implementation depends on the preceding pair being verified; each test step depends on the immediately preceding implementation being reviewed.

### Step 01 — Establish the package loader

**Type:** Implementation. **Prerequisite:** Existing tenant infrastructure baseline inspected; this plan is the requested scope.

**Affected areas:** Root `composer.json`/lock, `bootstrap/providers.php`, `config/modules.php`, and the initial Core manifest/provider.

**Work:** Inventory existing Nwidart references and package versions. Add compatible manifest merging and Package Tools dependencies; introduce the smallest Core package needed to boot. Configure PSR-4 mappings and exactly one explicit provider-registration convention; do not assume merged metadata automatically registers providers. Remove obsolete Nwidart dependency/configuration/wiring in the same transition.

**Acceptance:** Composer autoload generation and application/Artisan boot succeed; existing routes and tests remain available. No tenant-state lookup is required to load code.

**Immediate checks:** Run the existing focused checks for the affected areas and demonstrate the acceptance behavior. New coverage is delivered separately in Step 02.

### Step 01 completion record

**Completed:** 2026-10-09. Its testing step was completed on 2026-10-13; see the [Step 02 completion record](#step-02-completion-record). The first implementation/testing pair is now complete.

**Implementation guide:** [Step 01 — Establish the package loader](../../../implementations/step-2-core-foundation-and-access-management/step-01-establish-the-package-loader.md).

**Review and verification:** The developer supplied the implementation diff, which was reviewed against the current checkout. Root and Core Composer manifest validation, Core provider PHP syntax, and whitespace checks passed during review. The developer subsequently confirmed that all Step 01 tests passed and requested this completion record. Detailed runtime logs, test counts, and individual command outputs were not supplied in the discussion; the test result is developer-reported, not an independently rerun suite.

**Implemented changes and decisions:**

- Core is one mandatory local package at `plugins/islamdev/core/`, with Composer name `islamdev/core` and namespace `IslamDev\Core`. Its manifest maps that namespace to `src/`.
- Root Composer owns the runtime loader dependencies: `wikimedia/composer-merge-plugin` at `^2.1` and `spatie/laravel-package-tools` at `^1.93`. The lock removes Nwidart and updates Package Tools from 1.93.2 to 1.93.3; no other package versions changed in the reviewed lock diff.
- Root Composer merges `plugins/*/*/composer.json`. Recursion, replacement, duplicate ignoring, extra merging, and script merging are disabled; development merging is enabled. Root scripts remain authoritative.
- Local package providers are registered explicitly in `bootstrap/providers.php`. Core is first and appears once; existing application providers remain. Merged local manifest metadata is not relied upon for provider discovery.
- `CoreServiceProvider` extends Spatie Package Tools and configures the package name `core`. It has no activation-state query, migration registration, or Filament panel registration. A shared provider base remains work for Step 03.
- Nwidart is removed from root dependencies and the lock. Its configuration and unused Vite module loader are deleted; Nwidart stubs are absent from the inspected checkout. There is one active package-loading approach.
- Core owns `src/`, `database/`, `resources/`, `routes/`, and `tests/`. Empty central and tenant migration directories are separate from the outset, but existing migrations and their configured paths have not moved.
- Security, Tenancy, Settings, Module Management, and Localization have documented internal folder scaffolds. These are organizational boundaries, not implemented services or independently activated packages. Their presence does not complete later steps.
- Existing application tenancy behavior, authentication, provisioning, and root test discovery remain in their current locations. Optional activation, infrastructure moves, and dedicated package-loader tests remain in their scheduled steps.

**Dependency ownership note:** The implemented Core manifest currently has an empty `require` object and consumes dependencies supplied by the root application. Review recommended declaring PHP, Illuminate Support, and Package Tools in Core as well. That recommendation has not been applied in the inspected checkout; it is a package metadata improvement, not a demonstrated runtime blocker. Do not assume the standalone dependency contract from the guide was implemented.

### Step 02 — Test package loading

**Type:** Tests for Step 01. **Prerequisite:** Its implementation diff and immediate checks accepted.

**New or extended coverage:** Create package-owned boot tests that resolve a Core class and verify actual provider registration and initialized package metadata. Core currently has no business-service binding; do not introduce one solely for testing. Detect duplicate declarations and registered instances. Exercise boot independent of database-backed activation state and cached boot in a fresh process; retain existing platform regression. Include narrowly scoped Composer development autoloading, PHPUnit discovery, and Pest base-class wiring while preserving root safety checks.

**Completion evidence:** Test diff, focused execution results, and any specified process/browser evidence. Investigate failures in the preceding implementation before advancing; the pair is complete only after review and passing required checks.

### Step 02 completion record

**Completed:** 2026-10-13. **Pair status:** Steps 01–02 complete. Step 03 was subsequently completed; see its [completion record](#step-03-completion-record).

**Study lesson:** [Step 02 — Test package loading](../../../implementations/step-2-core-foundation-and-access-management/step-02-test-package-loading.md).

**Review and verification:** The developer supplied the Step 02 diff and confirmed that the step is completed and all tests passed. The package-owned files and runner wiring were inspected against the current checkout and the lesson; no blocking functional finding was identified. This completion records developer-reported passing results, not an independently rerun suite. Detailed command logs, discovery listings, test counts, and separate formatting results were not supplied in this message.

**Implemented changes and decisions:**

- Loader tests live at `plugins/islamdev/core/tests/Feature/PackageLoading/CoreServiceProviderTest.php`; their support class and executable boot fixture live in Core's `tests/Helpers/`. No existing root infrastructure test or support code was moved.
- Core's Composer `autoload-dev` maps `IslamDev\Core\Tests\` to `tests/`. Root Composer's existing development manifest merging supplies that mapping; no additional runtime service or test-only binding was added.
- Root PHPUnit adds one explicit `CorePackageLoader` file suite. Existing Unit/Feature suites and `bootstrap="tests/bootstrap.php"` remain intact.
- Root Pest binds the loader directory to the existing `Tests\TestCase`, preserving the original root Feature binding. Full package discovery and a shared Core bootstrap remain Step 05 work.
- `CoreLoaderProbe` starts actual PHP subprocesses with a 30-second timeout. Each probe owns private configuration, service, package, route, and event cache paths under a unique `/work/core-loader-*` directory, removed through `finally` cleanup.
- The executable fixture includes the unchanged root environment safety bootstrap before loading the real application. The database-manager guard is installed before provider registration and denies configured database-driver connection creation. Successful inspection establishes startup independence from database-backed activation state through that manager; it does not replace real tenancy/database isolation coverage or prove arbitrary direct-PDO behavior.
- Tests verify a booted application, container resolution of a Core class, actual registered provider metadata named `core`, one explicit/effective declaration, and one registered instance. Declaration counts catch duplicates that Laravel's provider deduplication could otherwise hide. Nwidart must no longer be autoloadable.
- Cached coverage generates a private configuration cache, then consumes it in a separate process. The inspection process is guarded; Laravel's internal fresh application used by `config:cache` is not claimed to share the fixture's guard. Shared worker cache files remain untouched.
- The test layout adapts the inspected Aureus revision `070cacc4ec39939ac3ddbf3f62cbad8bbd0000a9`: package-owned Feature tests and development namespaces, explicit root discovery/Pest binding, and package-owned helpers. It does not import ERP installation, global installed-plugin flags, destructive bootstrap routines, or company assumptions. Source links and inspection details remain in the study lesson.
- Steps 19–24 retain responsibility for moving tenancy infrastructure application tests and relevant support with the code they exercise. Environment-level tooling remains at the root where appropriate.

**Scope note:** The supplied diff also changes `playground.php` for local experimentation. It is not loader-test coverage or a new Core capability, and is excluded from this step's completion scope. Formatting-only differences in the supplied PHP/XML do not change the tested behavior; the project's Pint requirement still applies to changed PHP.

### Step 03 — Establish mandatory Core responsibilities

**Type:** Implementation. **Prerequisite:** Step 02 verified.

**Affected areas:** Core `src/`, provider, resources/routes ownership, and minimal package metadata.

**Work:** Give Core a stable identity and organize Security, Tenancy, Module Management, and Settings internally. Put the shared package-provider base in Core. Register only present capabilities; do not create empty service abstractions, optional-state tables, or placeholder business modules.

**Acceptance:** Core is available before any tenant or optional-module state exists and has no dependency on Website/Blog. Package registration stays separate from Filament registration.

**Immediate checks:** Run the existing focused checks for the affected areas and demonstrate the acceptance behavior. New coverage is delivered separately in Step 04.

### Step 03 completion record

**Completed:** 2026-10-13. Its dedicated testing step is also completed; see the [Step 04 completion record](#step-04-completion-record). The Steps 03–04 pair is complete.

**Implementation lesson:** [Step 03 — Establish mandatory Core responsibilities](../../../implementations/step-2-core-foundation-and-access-management/step-03-establish-mandatory-core-responsibilities.md).

**Review and verification:** The supplied diff matches the two provider files in the current checkout and the intended implementation. No blocking functional finding was identified. The developer confirmed Step 03 is completed and all tests passed. This records developer-reported results; the assistant did not rerun the suite. Detailed command outputs, test counts, and separate Pint results were not supplied in this message.

**Implemented changes and decisions:**

- Added abstract `IslamDev\Core\PackageServiceProvider` inside mandatory Core. It extends Spatie's provider without overriding registration, boot, resource processing, or lifecycle hooks.
- `CoreServiceProvider` now extends the package-owned shared base. It declares `public const string NAME = 'core'` and passes `self::NAME` to its existing `configurePackage()` method; the configured metadata name remains unchanged.
- The abstract base is an inheritance boundary, not an additional registered provider or business service. Existing single, unconditional registration of the concrete Core provider remains the startup convention.
- Reused the existing internal Security, Tenancy, Module Management, Settings, and Localization organization. No empty service abstractions or separate mandatory foundation packages were introduced.
- No activation-state query, optional-module table, dependency on Website/Blog, additional application binding, or Filament plugin was added. Migration/resource registration and application behavior moves remain in their scheduled steps.
- This applies the shared-provider organization researched in Aureus revision `070cacc4ec39939ac3ddbf3f62cbad8bbd0000a9`, while retaining the installed Spatie lifecycle rather than copying Aureus's global installed-state gates or custom lifecycle overrides. The lesson contains pinned source links.

Existing loader coverage remains the immediate regression baseline. New central/fresh-install/tenant-context mandatory-Core coverage belongs to Step 04; passing existing tests does not mark that future testing step complete. Formatting in the supplied PHP differs from the lesson, without changing behavior; the project's Pint requirement remains applicable.

### Step 04 — Test mandatory Core availability

**Type:** Tests for Step 03. **Prerequisite:** Its implementation diff and immediate checks accepted.

**New or extended coverage:** Create tests for central boot, fresh-install boot before optional tables, and tenant boot using existing fixtures. Verify Core services remain available across context changes without consulting optional activation state.

**Completion evidence:** Test diff, focused execution results, and any specified process/browser evidence. Investigate failures in the preceding implementation before advancing; the pair is complete only after review and passing required checks.

### Step 04 completion record

**Completed:** 2026-10-13. **Pair status:** Steps 03–04 complete; Steps 01–04 are complete overall. Step 05 was subsequently completed; see its [completion record](#step-05-completion-record).

**Implementation instructions:** [Step 04 — Test mandatory Core availability](../../../implementations/step-2-core-foundation-and-access-management/step-04-test-mandatory-core-availability.md).

**Reviewed changes:** Extended Core's existing `tests/Feature/PackageLoading/CoreServiceProviderTest.php` with two cases; retained both original fresh-process loader cases and all existing root tests. The supplied diff matches the inspected checkout. Review found no blocking issues.

**Coverage established:**

- Central application boot registers the concrete Core provider through the shared abstract package-provider base. The abstract base itself is not an additional registered provider, and Core's identity remains `core`.
- Real PostgreSQL central → tenant A → tenant B → central transitions verify both the default connection and the database reached by an actual query. The same Core provider remains registered exactly once with unchanged package metadata throughout.
- Existing fresh-process coverage remains passing for startup without database-backed activation state through Laravel's database manager and cached boot in a separate process. No application binding or service was added solely for testing.
- Existing tenant fixtures own the two deterministic labels and their generated databases/logins; `finally` cleanup remains active, with the root TestCase teardown as a fallback. No existing infrastructure tests/support were moved and no discovery or safety-bootstrap changes were needed.

**Supplied verification evidence:** The developer ran `docker compose -f docker-compose.testing.yaml run --rm tests php artisan test --fail-on-skipped`. The pasted output reports **118 tests passed, 2,877 assertions, 26.34 seconds**, including all four Core cases, root environment safeguards, real PostgreSQL/Redis platform/provisioning/isolation checks, queue/worker checks, and routing/Nginx coverage. No failed or skipped tests were shown. The subsequent testing-project `down --volumes --remove-orphans` output confirms removal of its containers, volumes, and network.

These are reviewed developer-supplied execution results, not an assistant rerun. Separate Pint output and the additional `check-infrastructure.sh` startup/persistence harness output were not supplied; do not claim either from the suite transcript. The suite and diff support acceptance of Step 04 and completion of the pair. Full Core Unit/Feature discovery and shared bootstrap were subsequently established in [Step 05](#step-05-completion-record); loader tests remain in Core.

### Step 05 — Enable package test discovery

**Type:** Implementation. **Prerequisite:** Step 04 verified.

**Affected areas:** Core test namespace, `phpunit.xml`, `tests/Pest.php`, `tests/bootstrap.php`, and package development autoloading.

**Work:** Expand the narrow loader-file discovery established in Step 02 to full Core Unit/Feature discovery and shared bootstrap with the required application TestCase binding. Preserve the existing isolated infrastructure safety checks. Loader tests and their helpers already reside in Core; do not move or duplicate them. Replace overlapping single-file discovery when introducing broader suites so each test runs once. Leave the tenancy infrastructure application test/support moves for steps 19–24; keep environment-level tooling at the root where appropriate.

**Acceptance:** A focused Core test and a root infrastructure test both execute through the normal runner; filtering and bootstrap protections continue to work.

**Immediate checks:** Run the existing focused checks for the affected areas and demonstrate the acceptance behavior. New coverage is delivered separately in Step 06.

### Step 05 completion record

**Completed:** 2026-10-18. Its dedicated testing step is also completed; see the [Step 06 completion record](#step-06-completion-record). The Steps 05–06 pair is complete.

**Implementation instructions:** [Step 05 — Enable package test discovery](../../../implementations/step-2-core-foundation-and-access-management/step-05-enable-package-test-discovery.md).

**Review and verification:** The developer supplied the implementation diff and confirmed all Step 05 checks passed. The relevant files were inspected against the checkout and intended wiring; no blocking functional finding was identified. This records developer-reported passing checks, not an independently rerun suite. Detailed listings, execution logs, test counts, formatting output, and harness output were not supplied for this step. The Step 04 count of 118 tests / 2,877 assertions remains historical evidence, not a newly measured Step 05 result.

**Implemented change index and decisions:**

- Root `phpunit.xml` replaces the single-file `CorePackageLoader` suite with directory-based `CoreUnit` and `CoreFeature` suites. Existing root `Unit` and `Feature` suites remain, with no overlapping loader-file registration.
- Added empty `plugins/islamdev/core/tests/Unit/` with `.gitkeep`. This establishes discovery for future Unit tests; it does not add Unit behavior coverage.
- PHPUnit now enters through `plugins/islamdev/core/tests/bootstrap.php`. That file delegates directly to the unchanged root `tests/bootstrap.php`, preserving environment/workspace checks before Composer autoloading. The root guard remains environment-owned tooling rather than a copied second guard.
- Core's fresh-process loader fixture now includes the same package bootstrap. Its provider observations, database-denial guard, private-cache behavior, and application-bootstrap path are otherwise unchanged.
- Added abstract `IslamDev\Core\Tests\TestCase`, inheriting root `Tests\TestCase`. Core reuses existing safe application setup, real PostgreSQL checks, fixture ownership, and teardown without duplicating them.
- Root Pest keeps root Feature tests on `Tests\TestCase` and binds all Core Feature tests to Core's base. Core Unit tests have no application-base binding by default. The existing package development namespace mapping remains sufficient; no dependency or Composer manifest change was required.
- Coverage-source configuration now includes `plugins/islamdev/core/src` alongside `app`. This adds source eligibility, not a coverage dependency or a claim that coverage was measured.
- Loader tests and their helpers stay in Core. No existing infrastructure tests/support or Docker/Nginx tooling moved. Tenancy application tests and relevant support still move with their production behavior in steps 19–24; environment-level tools remain at the root where appropriate.

Dedicated verification of broader discovery, shared bootstrap, and a meaningful package smoke test was subsequently completed in [Step 06](#step-06-completion-record). Formatting-only differences in the supplied PHP do not change behavior; the project Pint requirement remains applicable.

### Step 06 — Test package discovery and bootstrap

**Type:** Tests for Step 05. **Prerequisite:** Its implementation diff and immediate checks accepted.

**New or extended coverage:** Add a small meaningful Core application smoke test using the package namespace. Verify full Core discovery and shared bootstrap include the existing loader tests and new smoke test exactly once, and retain the root suite. Reuse existing loader coverage rather than duplicating it. Exercise the existing test-environment guard rather than inventing a second harness.

**Completion evidence:** Test diff, focused execution results, and any specified process/browser evidence. Investigate failures in the preceding implementation before advancing; the pair is complete only after review and passing required checks.

### Step 06 completion record

**Completed:** 2026-10-18. **Pair status:** Steps 05–06 complete; Steps 01–06 and the first three pairs are complete overall. **Next at completion (historical):** Step 07 — Establish Core translations and language conventions; not started.

**Implementation instructions:** [Step 06 — Test package discovery and bootstrap](../../../implementations/step-2-core-foundation-and-access-management/step-06-test-package-discovery-and-bootstrap.md).

**Review and verification:** The supplied three-file diff matches the inspected checkout and the intended coverage. No blocking functional finding was identified. The developer confirmed completion and that all checks passed. This records developer-reported results, not an independently rerun suite. Detailed execution logs, current test/assertion counts, discovery listings, Pint output, and harness output were not supplied in this message; do not promote the guide's predicted counts to measured results.

**Implemented coverage and decisions:**

- Added package-owned `tests/Feature/Bootstrap/CoreApplicationTest.php`: asserts the broader Core Feature binding supplies `IslamDev\Core\Tests\TestCase`, then serves the existing named `platform.home` route successfully. Its location outside PackageLoading exercises the expanded discovery/binding rather than duplicating the loader scenarios.
- Added package-owned `tests/Unit/Bootstrap/CoreTestDiscoveryTest.php`: verifies a plain Unit context without Core's application base, then launches the real default runner with `--list-tests-xml`. Listing does not execute test bodies, preventing recursive test execution.
- The discovery case parses PHPUnit XML, expects the existing four loader cases, one package application smoke case, one discovery case, and the existing root Feature example once each. It also checks all listed method IDs for duplicates. These explicit fixture expectations must be reviewed when the referenced test classes change; do not silently weaken them.
- The discovery subprocess has a 30-second timeout; its unique `/work/core-discovery-*` listing is deleted in `finally`. DOM parsing disables network access through `LIBXML_NONET`. No custom discovery implementation or application binding was added.
- Added package-owned `tests/Unit/Bootstrap/CoreBootstrapSafetyTest.php`: two bounded subprocess cases exercise the real package bootstrap and existing root guard. They reject development `APP_ENV` and a `DB_URL` override; combined stdout/stderr must not disclose the supplied URL password.
- All three files use the Core test namespace and existing development autoloading. The four loader tests, shared bootstrap, base classes, runner configuration, root tests, and infrastructure support remain unchanged. No dependency or production-code change was needed.

The added coverage completes the discovery/shared-bootstrap pair without moving tenancy infrastructure tests or introducing new business services. The planned next work is translations/language conventions in Step 07; this record does not claim localization is implemented.

### Step 07 — Establish Core translations and language conventions

**Type:** Implementation. **Prerequisite:** Step 06 verified.

**Affected areas:** Core `resources/lang/{locale}/` catalogues, `CoreServiceProvider`, and `config/app.php` locale configuration, following the [Aureus adoption record](#aureus-localization-research-and-adoption).

**Work:** Adopt Aureus's `app.supported_locales` associative registry keyed by locale identifier, with `label`, `native`, optional `flag`, and explicit boolean `rtl`; derive RTL/LTR direction from that metadata. Include Arabic (`ar`) and English (`en`) initially without hard-coding them as the only choices. Store Core PHP translations in `plugins/islamdev/core/resources/lang/{locale}/`, using functional file paths and nested keys under `core::`; mirror relevant Filament paths as those capabilities are introduced. Register Core translations with `->hasTranslations()` through the existing Spatie Package Tools inheritance, without copying Aureus's custom provider lifecycle. Preserve `APP_LOCALE`/`APP_FALLBACK_LOCALE` configuration and require both configured values to reference enabled locales. English may be the initial configured value. Validate unique locale identifiers, required metadata, and boolean `rtl` values. Adding a language requires configuration and translation resources, not changes to resolver, validation, selectors, or layout logic. Read direction from locale metadata rather than testing whether the locale is Arabic. Cover Core messages and validation attributes; reuse compatible framework/Filament translations where available and supply missing Core translations. Every subsequent screen/action must use translation keys when introduced. Keep tenant-authored content translation and its dependencies for Website/Blog. Do not introduce a selector, preference persistence, or RTL panel hooks in this step.

**Acceptance:** Core translations resolve without optional modules or settings/user tables. Missing keys use the configured translation fallback; required Core interface keys have translations for the initially shipped languages. A third locale can be enabled through configuration and resources without code changes. Configuration cannot claim that untranslated content has been translated.

**Immediate checks:** Run existing focused checks and demonstrate the acceptance behavior. New coverage follows in Step 08.

### Step 07 completion record

**Completed:** 2026-10-19. Its dedicated testing step was subsequently completed on 2026-10-20; see the [Step 08 completion record](#step-08-completion-record). The Steps 07–08 pair is complete.

**Implementation instructions:** [Step 07 — Establish Core translations and language conventions](../../../implementations/step-2-core-foundation-and-access-management/step-07-establish-core-translations-and-language-conventions.md).

**Review and verification:** The developer supplied the implementation diff and confirmed Step 07 is completed and all its tests passed. The relevant configuration, provider, validator, and four catalogues match the inspected checkout. No blocking functional finding was identified. Passing checks are developer-reported; the assistant did not independently execute the application checks or rerun the suite. Detailed command logs, current test/assertion counts, formatting output, and separate diagnostic/cache-check outputs were not supplied in this message. Do not treat the guide's expected outputs or historical suite counts as newly measured results. This acceptance does not complete the dedicated Step 08 testing scope.

**Implemented changes and decisions:**

- `config/app.php` now defines `app.supported_locales` using Aureus's runtime locale-keyed metadata shape. English (`en`) and Arabic (`ar`) initially supply `label`, `native`, and strict boolean `rtl`. Existing environment-backed `app.locale`, `app.fallback_locale`, and Faker configuration remain unchanged; optional flag assets and selectors are not introduced.
- Added `IslamDev\Core\Localization\Services\LocaleConfiguration`. `registry()` assembles the metadata map from a non-empty list, rejects duplicate identifiers before associative overwrite, and validates identifiers and metadata. `validate()` also checks non-empty registry configuration and enabled default/fallback membership. Required display/native names must be non-empty strings; `rtl` must be boolean; optional `flag`, when supplied, must be a non-empty string. Regional/script identifiers use underscore-separated subtags.
- `CoreServiceProvider` declares `->hasTranslations()` through the existing shared Spatie provider inheritance. Its `bootingPackage()` calls the parent hook and validates configuration before resources load. The developer used `#[Override]` and configuration helpers; these preserve the intended behavior. No custom loader lifecycle, optional activation gate, database lookup, or additional provider registration was added.
- Added English and Arabic `resources/lang/{locale}/messages.php` and `validation.php` under Core. They contain shared welcome/saved messages, placeholder support, required/email/in validation messages, and name/email/language attributes under `core::` keys. Namespaced validation messages and attributes must be passed to the relevant validator; they do not globally replace Laravel's validation catalogue or establish complete third-party Arabic coverage. No pluralized Core string is introduced by this increment.
- Removed the now-unneeded empty `resources/.gitkeep` and `src/Localization/Services/.gitkeep`. Other organizational scaffolds remain. No dependency, migration, authentication, settings, session, request/worker lifecycle, or rendered RTL implementation was introduced.
- The implementation follows the localization structure researched at Aureus revision `44862a7d7d373ca4a37ab887e1c7fe50ff04caf7`, with CrownFalcon's approved strict configuration validation and duplicate-safe assembly. Catalogue registration remains independent of future user/settings tables and optional module state.

**Temporary diagnostics and workflow:** The supplied `playground.php` changes exercise initial translations, placeholders, Arabic validation, a temporary third-locale catalogue, non-English fallback, unknown-key behavior, and a separate cached-configuration mode through the existing isolated test bootstrap. The temporary probe is removed in `finally` and in-process configuration/locale values are restored. These are diagnostic checks, not permanent Pest coverage or production behavior, and their source alone is not runtime evidence. The developer also recorded the [shared playground-only workflow decision](../../my%20ai%20assisted%20workflow.md#temporary-checks-use-playgroundphp); future guides must preserve/restore existing playground contents and refresh copied testing source as specified there. The playground is excluded from Core's permanent implementation scope. Existing historical implementation instructions remain unchanged.

Dedicated configuration, translation, and cache coverage was subsequently completed in [Step 08](#step-08-completion-record). Query/session locale selection and persistence were subsequently completed in Steps 09–10, request/worker restoration in Steps 11–12, and presentation implementation in Step 13. Dedicated presentation testing was subsequently completed in Step 14; database-backed user preferences and scope defaults remain later work.

### Step 08 — Test translation loading and fallback

**Type:** Tests for Step 07. **Prerequisite:** Its implementation diff and immediate checks accepted.

**New or extended coverage:** Create focused tests for configured locale resolution, `core::` namespaces loading from `resources/lang/{locale}/`, placeholders, plural forms used by Core, validation messages, and an intentionally absent key using a non-English configured fallback. Enable a third locale through `app.supported_locales` and test translation resources with no application-code changes. Test invalid defaults/fallbacks, duplicate identifiers, invalid boolean `rtl` metadata, and configuration-cache behavior. Verify required Core key parity for shipped catalogues without assuming all third-party catalogues are identical.

**Completion evidence:** Test diff, focused execution results, and specified worker/browser evidence. Resolve findings before the next implementation; both halves must pass review to complete the pair.

### Step 08 completion record

**Completed:** 2026-10-20. **Pair status:** Steps 07–08 complete. Steps 01–08 and the first four implementation/testing pairs are complete overall. **Next at completion (historical):** Step 09 — Establish locale resolution and guest preference persistence; not started.

**Implementation instructions:** [Step 08 — Test translation loading and fallback](../../../implementations/step-2-core-foundation-and-access-management/step-08-test-translation-loading-and-fallback.md).

**Review and verification:** The developer supplied the six-file diff and confirmed Step 08 is completed and all tests passed. The files were inspected against the checkout and the intended Step 07 behavior; no blocking functional finding was identified. Passing results are developer-reported, not an independently rerun suite. Detailed execution logs, focused/full-suite test and assertion counts, Composer/Pint output, and discovery listings were not supplied in this message. Do not promote historical suite counts or instructions' expected results to newly measured evidence.

**Implemented coverage and decisions:**

- Added package-owned `tests/Feature/Localization/CoreTranslationsTest.php`. It loads actual English/Arabic `core::` messages with fallback disabled, checks welcome placeholders, compares shipped catalogue paths and nested keys, and requires non-empty string translations. Parity is scoped to Core resources, not every third-party catalogue.
- The same Feature file enables regional locale `pt_BR` using registry metadata and a permanent test catalogue at `tests/Fixtures/Localization/lang/vendor/core/pt_BR/messages.php`. It adds a supported application translation path without registering a replacement `core` namespace or modifying production resources. The fixture supplies a Portuguese welcome string and intentionally omits `saved`, proving fallback to the actual Arabic Core catalogue. Unknown-key behavior and translated required/email/in validation messages and attributes are also covered for both shipped languages. Modified configuration and locale values are restored; the existing Feature base supplies a fresh application per case.
- Added framework-free `tests/Unit/Localization/Services/LocaleConfigurationTest.php`. Coverage includes successful regional and non-Arabic RTL metadata (`pt_BR`, `fa`), optional flag metadata, duplicate identifiers before overwrite, invalid definition/registry containers, invalid identifiers and metadata, strict boolean direction, and unsupported or null defaults/fallbacks. This verifies configuration contracts, not rendered RTL presentation.
- Added `tests/Helpers/LocalizationProbe.php` and permanent executable fixture `tests/Helpers/localization-boot.php`. Each probe owns a unique private `/work/core-localization-*` directory and configuration/service/package/route/event cache paths, uses a 30-second subprocess timeout, enters through the existing package safety bootstrap, and cleans private caches in `finally`. The helper returns an unstarted process; successful cases execute it with `mustRun()`, while expected failure cases use `run()` and inspect exit/output.
- Added `tests/Feature/Localization/LocalizationBootstrapTest.php`. Fresh inspection proves Arabic configuration and actual Core catalogue loading while database-manager connections are denied before provider registration. Separate processes create and consume cached configuration, preserving serialized Arabic values even when later process environment values request English. Further cases reject unsupported deployment defaults/fallbacks and deliberately malformed direction metadata in a private cached registry.
- The executable fixture differs from the guide by catching `Throwable` around kernel bootstrap, writing the exception class/message to stderr, and returning exit status 1. The tests still require both failure status and the specific expected configuration message; an unrelated boot failure is not accepted. This is test-fixture error reporting, not a production exception-handler change.
- The database-denial claim applies to the guarded inspection application through Laravel's database manager. Laravel's internal fresh application used by `config:cache` is not claimed to inherit the guard, nor is arbitrary direct PDO access intercepted. No development/shared cache, optional-module table, user/settings schema, or real tenant data is modified by the probe.
- Existing discovery, Core/root test bases, loader tests, infrastructure tests/support, production configuration/catalogues, and dependencies remain unchanged. These are permanent Pest tests and fixtures, so no temporary playground diagnostic was introduced. Formatting-only differences from the guide do not change behavior; the project's Pint requirement remains applicable.

**Scope:** No pluralized string was introduced in Step 07, so no artificial pluralization case was added. This pair completes translation loading/fallback and locale configuration validation. Selectors, guest preference persistence, authenticated precedence, request/worker locale restoration, and rendered language/direction remain in their scheduled steps and are not established by this completion.

### Step 09 — Establish locale resolution and guest preference persistence

**Type:** Implementation. **Prerequisite:** Step 08 verified.

**Affected areas:** Core locale resolver, existing scoped sessions, request integration, and validated language selection.

**Work:** Follow Aureus's `SetLocale` request flow: supported query `lang` → supported session `locale` → supported current-user `language` → application default. Use strict string membership checks against `app.supported_locales`. Ignore unsupported/non-string query or stale session values and continue resolution; do not overwrite a valid session choice with invalid input. Persist a supported query choice to session `locale` only when changed, and apply the resolved application locale before validation/rendering. Build a shared Core-owned selector from registry metadata using current-URL links with `lang`, preserving other query parameters and the current host/path; no separate language-change endpoint or user-record write is needed. Integrate after tenant identification and session startup, preserving existing route, session-owner, and tenant-aware Livewire checks. Use Core middleware/resources rather than adding a second loader or copying Aureus's app/customer structure. Define resolver inputs for later user/scope integration, but do not query future preference columns or settings tables; initially absent user preferences and scope defaults resolve to the application default. Retain strict deployment configuration validation from Steps 07–08. Lifecycle restoration follows in Steps 11–12.

**Acceptance:** Guests and current authenticated sessions can choose any configured enabled locale through the registry-driven selector and retain it in their platform/tenant session. Query choices override session values; session values override any later supplied user preference. Invalid choices are ignored, and query switching never changes a user record. One Core resolution contract supports later database-backed preferences and scope defaults without premature schema dependencies.

**Immediate checks:** Run existing focused checks and demonstrate the acceptance behavior. New coverage follows in Step 10.

### Step 09 completion record

**Completed:** 2026-10-20. Its dedicated testing step was subsequently completed on 2026-10-22; see the [Step 10 completion record](#step-10-completion-record). The Steps 09–10 pair is complete.

**Implementation instructions:** [Step 09 — Establish locale resolution and guest preference persistence](../../../implementations/step-2-core-foundation-and-access-management/step-09-establish-locale-resolution-and-guest-preference-persistence.md).

**Review and verification:** The developer supplied the implementation diff and confirmed all checks passed. The relevant production files were inspected against the checkout and the approved Step 09 contract; no blocking functional finding was identified. Passing checks are developer-reported; the assistant did not independently rerun application tests, the playground, or browser checks. Detailed command output, focused/full-suite counts, Pint/autoload results, and individual browser observations were not supplied in this message. The guide's expected output and historical test counts are not newly measured evidence. This acceptance does not complete Step 10's permanent test coverage or the request/worker restoration scope of later steps.

**Implemented changes and decisions:**

- Added Core `Localization/Services/LocaleResolver.php`. It accepts explicit query, session, user, and scope inputs, checks strict string membership against the enabled registry, and resolves supported query → session → user → scope → application default. Unsupported/stale candidates fall through; an unsupported application default throws rather than silently repairing deployment configuration. User/scope inputs establish the future contract without querying a database.
- Added Core `Localization/Http/Middleware/SetLocale.php`. Current request integration supplies the query and existing session only, persists a supported query value to session `locale` when changed, applies the resolved application locale, and ignores unsupported/non-string query values. It neither resolves a user nor reads future preference/settings schema; it never writes a user record. Removed the now-populated middleware folder's `.gitkeep`.
- Appended `SetLocale` to `web` in `bootstrap/app.php`. Explicit middleware priority places applicable tenant session-owner checks before locale selection/persistence and locale selection before `SubstituteBindings`. Existing global tenant identification, tenant route constraints, tenant-aware Livewire update registration, and snapshot protections remain unchanged. Middleware priority controls relative order when a class is present; it does not attach both tenant scope checks to every route.
- Extended `CoreServiceProvider` with `->hasViews()` through the existing Package Tools inheritance, retaining translation registration and strict configuration validation. Added a Core-owned registry-driven selector using native locale labels and current-URL `lang` links that preserve other query parameters. Its `wire:ignore` wrapper preserves original page links during Livewire form rerenders; language selection reloads the page.
- Added a minimal translated Core platform home and changed only `platform.home`'s view target; the starter welcome file remains available. Included the shared selector and translated identity/connection messages in the existing tenant home. Both shipped message catalogues received matching language, platform-home, tenant-ID, and connection keys. No flags, selector dependencies, migrations, or new endpoints were introduced.
- Integrated the Core selector into the existing admin login and topbar through Filament render hooks, with explicit panel locale middleware. No persistent replay registration, new panel, profile-save operation, authentication boundary change, or database-backed preference integration was added.
- This implementation follows the inspected Aureus locale-selection flow at revision `36744b5972f2b0cfdf602bea5418bbb57acdc844`, adapted to mandatory Core ownership, strict configuration validity, and current platform/tenant sessions. At Step 09 completion, the middleware did not restore ambient locale on teardown; Steps 11–12 subsequently implemented and tested that behavior.

**Temporary diagnostic and cleanup:** The supplied diff also replaces root `playground.php` with Step 09 diagnostics using the isolated test bootstrap and existing tenant fixtures. It checks resolver precedence, stale/non-string inputs, a third/disabled locale, real scoped sessions, selector query preservation, and login rendering. It resets the application locale explicitly between diagnostic requests, so it does not establish production request/worker restoration. The developer broadened the host-only cookie check to accept both `null` and an empty domain; both represent absence of an explicit cookie domain. This diagnostic is not permanent regression coverage or production implementation. At review time the playground replacement remained staged; exact backup restoration and copied-test-source refresh are therefore not independently confirmed and remain cleanup before finalizing the feature diff, following the shared workflow. Preserve the developer's backup and unrelated playground edits; do not reset the file from Git. No playground or application files were edited during this documentation update.

**Subsequent testing:** Step 10 subsequently added permanent resolver/request/session/selector coverage, including third/disabled locales and absence of future preference/settings reads; see its completion record. Actual database-backed user and scope precedence remains in the later authentication/settings steps. Locale restoration, complete RTL/LTR presentation, and formatting remain in their scheduled steps. Step 10 completes the fifth pair through reviewed permanent tests and developer-confirmed passing results; the temporary diagnostic alone did not establish completion.

### Step 10 — Test locale precedence and guest persistence

**Type:** Tests for Step 09. **Prerequisite:** Its implementation diff and immediate checks accepted.

**New or extended coverage:** Create tests for each resolution branch using explicit resolver inputs: query overrides session/user, session overrides user, and user is used only without a supported query/session choice. Cover ignored unsupported/non-string query values, stale session/user values, unchanged session on invalid input, session-only persistence without user writes, selector URL/query preservation, and guest A/B/platform separation. Prove startup works without future preference/settings schema. Also cover a third enabled locale and a previously selected locale being disabled. Later authentication/settings tests must exercise actual database-backed precedence.

**Completion evidence:** Test diff, focused execution results, and specified worker/browser evidence. Resolve findings before the next implementation; both halves must pass review to complete the pair.

### Step 10 completion record

**Completed:** 2026-10-22. **Pair status:** Steps 09–10 complete. Steps 01–10 and the first five implementation/testing pairs are complete overall. **Next at completion (historical):** Step 11 — Isolate locale across requests and background work; not started.

**Implementation instructions:** [Step 10 — Test locale precedence and guest persistence](../../../implementations/step-2-core-foundation-and-access-management/step-10-test-locale-precedence-and-guest-persistence.md).

**Review and verification:** The developer supplied the four-file diff, declared Step 10 complete, and confirmed all tests passed. The relevant files were inspected against the checkout and the approved scope; no blocking functional finding was identified. Passing tests are developer-reported, not an independently rerun suite. Detailed focused/full-suite logs and counts, autoload/Pint output, and individual manual browser observations were not supplied in this message. Do not treat expected outputs, historical counts, or the HTTP assertions as new browser-execution evidence. Manual interaction remains distinct from the automated coverage described below.

**Implemented coverage and decisions:**

- Added framework-free Core `tests/Unit/Localization/Services/LocaleResolverTest.php`. Explicit inputs cover supported query → session → user → scope → application precedence, stale candidates at each level, a non-English default, regional third-locale and non-Arabic RTL metadata, exact string-key checks, disabled preferences, and rejection of an unsupported application default even when another preference is supported. Future user/scope branches are resolver contracts, not database-backed integration evidence.
- Added Core `tests/Feature/Localization/CoreLocaleRequestsTest.php` using the existing package/application test base, tenant fixtures, and `Tests\Support\StateProbe`. HTTP cases cover default selection, supported query persistence, ignored unsupported/array/empty input without overwriting a valid choice, stale preferences without rewriting them, configured third-locale persistence and subsequent disabling, and unchanged authenticated user attributes after session-only query selection.
- Real scoped-session checks replay a cookie across platform/A/B and seed matching session IDs with independent preferences. A foreign tenant owner is rejected before a supported query can alter its stored locale. Unknown tenant and malformed-host requests cannot reach the testing page. Existing fixtures/support own resource cleanup; no array-session substitute, database-reset trait, or new testing dependency was introduced.
- Added package-owned `tests/Fixtures/Localization/locale-page.blade.php`. It includes the actual Core selector and renders a translated message and active locale. Tests inspect semantic link content, current selection, host/path, and retained query parameters rather than production home-page layouts or CSS. The existing Step 08 Portuguese catalogue fixture supplies the regional third-locale message.
- Extended existing `routes/testing.php` with platform and tenant `/test/locale` endpoints and explicit diagnostic view data. Existing testing-only guards, domain constraints, `web`, tenant session-owner checks, and prior Livewire/ping/context routes remain intact. No production route, resolver, middleware, selector, catalogue, dependency, or Docker configuration changed.
- The platform request case records executed SQL after setup and requires no queries while serving the fixture page. This establishes absence of preference/settings reads for that request; Step 08's existing guarded bootstrap tests remain the separate boot-without-database evidence. Neither assertion intercepts arbitrary direct PDO access.

**Testing approach and limits:** The developer chose existing Pest unit/HTTP tests plus manual UI checks after researching browser automation. No Pest browser plugin or Playwright runtime is installed by this step. HTTP cookie replay proves server-side defenses, not browser cookie-jar host policy or JavaScript behavior. The request helper deliberately resets the application locale before each request to isolate preference/persistence behavior; this is not production request/exception/worker restoration. That lifecycle behavior remains Steps 11–12. No permanent playground change is needed for Step 10; the historical Step 09 cleanup note is not treated as independently verified by this diff.

**Subsequent progress and remaining scope:** Steps 11–12 subsequently completed request/background-worker locale restoration and its dedicated tests. Step 13 completed the shared RTL/LTR presentation and formatting implementation; Step 14 dedicated testing was subsequently completed on 2026-10-27; see its [completion record](#step-14-completion-record). Saved-user preference integration and database-backed scope defaults remain in their scheduled later steps.

### Step 11 — Isolate locale across requests and background work

**Type:** Implementation. **Prerequisite:** Step 10 verified.

**Affected areas:** Core request locale lifecycle and integration with existing tenant job initialization/teardown.

**Work:** Apply locale after tenant/session identification and, when available, authentication resolution, but before validation and rendering. Clear resolved locale on teardown and exception. Background operations use their target scope default; user-directed localized output may carry an explicit validated recipient locale, never ambient dispatcher state. Integrate with existing queue hooks now and preserve this behavior when moving them into Core later. Use the current single-server fixtures; repeat coverage across servers in the later worker steps.

**Acceptance:** Requests and reused workers can switch configured locales across tenants and central context without leakage, including failures. Early behavior does not depend on the future authentication implementation.

**Immediate checks:** Run existing focused checks and demonstrate the acceptance behavior. New coverage follows in Step 12.

### Step 11 completion record

**Completed:** 2026-10-22. Its dedicated testing step was subsequently completed on 2026-10-25; see the [Step 12 completion record](#step-12-completion-record). The Steps 11–12 pair is complete.

**Implementation instructions:** [Step 11 — Isolate locale across requests and background work](../../../implementations/step-2-core-foundation-and-access-management/step-11-isolate-locale-across-requests-and-background-work.md).

**Review and verification:** The developer supplied the implementation/diagnostic diff, declared Step 11 complete, and confirmed all tests passed. The five permanent implementation files were inspected against the checkout and approved scope; no blocking functional finding was identified. Passing checks are developer-reported; the assistant did not independently execute the suite, request diagnostic, or reused-worker diagnostic. Detailed focused/full-suite logs and counts, autoload/Pint output, and the diagnostic output/exit status were not supplied in this message. Expected guide output and diagnostic source are not newly measured runtime evidence. This acceptance does not complete Step 12's permanent coverage.

**Implemented changes and decisions:**

- Added Core `Localization/Services/LocaleContext.php`. It retains the captured application default, resolves supported scope/explicit locale inputs through the existing resolver, resets the application/translator baseline, and wraps localized callbacks in `try/finally` to restore the enclosing locale. Missing or stale explicit recipient values fall through to the supported scope/application default; no ambient dispatcher preference is captured.
- `CoreServiceProvider::packageRegistered()` binds the context as a singleton; `bootingPackage()` eagerly resolves it after strict locale configuration validation. This captures the validated deployment default before request state mutates `app.locale`, including cached-configuration boot. Translation/view registration remains unchanged; no database lookup, user/settings schema, dependency, or additional provider is introduced.
- Core `SetLocale` now resolves against the captured default and executes downstream processing inside `LocaleContext::run()`. Existing query/session precedence, strict enabled-registry membership checks, supported query persistence, and ignored invalid inputs remain intact. Actual saved-user and scope-default storage integration remains scheduled later.
- Existing global `HandleTenantRequests` resets locale at request entry and in the final teardown block. Nested cleanup ensures locale reset still executes if tenancy/session/auth teardown throws. Existing host matching, tenant initialization, session reset, and Livewire endpoint protections remain in place. The selected locale remains active during ordinary route/view/error rendering; explicit localization is needed for deferred rendering introduced in future work.
- Existing `TenancyServiceProvider` resets locale in its named `central`/`tenant` processing callback after Stancl's target identification, and in nested `JobAttempted` teardown. It preserves dispatch/tenant guards, payload generation, connection configuration, and session/auth cleanup. Current scope defaults equal the captured application default because no scoped settings store exists. Other queue connections and synchronous dispatch retain their existing behavior; explicit localized operations use the context service. Existing job classes and serialized payloads are unchanged.
- This follows Aureus's selection structure inspected at revision `f899d1fdc18c882310d3bc6b0b8bb2d66cb81726`, adding CrownFalcon's required lifecycle protection. The inspected upstream middleware/tests do not establish request/exception/worker restoration; do not attribute this extension or its verification to Aureus.

**Temporary diagnostic and cleanup:** The supplied playground diff exercises translated Arabic tenant output, the following tenant/platform defaults, localized exception output, nested exceptional callbacks, and five jobs in one real reused worker. It dispatches from an Arabic ambient locale, checks explicit/absent/stale recipient behavior, injects a terminal failure, and observes application/translator and tenancy restoration after each attempt. A unique shared Redis queue allows tenant-produced and central-produced payloads to be processed by a dedicated worker through the existing central connection; default worker queues and guards are not changed. The probe defines its temporary job/controller modes in the root playground, uses the existing isolated bootstrap/tenant fixtures, and scopes failed-row/queue/observation cleanup to its random run. This is immediate diagnostic code, not permanent tests or production behavior. At documentation review, `playground.php` had returned to its prior short contents and was not modified in Git status; the Step 11 diagnostic was no longer present. Exact backup equality, copied-source refresh, and Docker resource cleanup were not independently executed or measured by the assistant.

**Subsequent testing:** Step 12 subsequently added permanent request, exception, nested-operation, stale/third-locale, and real-worker restoration tests; see its completion record. Existing Step 10 requests still reset locale explicitly as test isolation and are not restoration evidence. Later settings/authentication steps supply database-backed defaults/preferences; later server-aware worker steps repeat isolation across database servers. Shared RTL/LTR presentation and formatting were subsequently implemented in Step 13; dedicated Step 14 testing was subsequently completed on 2026-10-27.

### Step 12 — Test request and worker locale restoration

**Type:** Tests for Step 11. **Prerequisite:** Its implementation diff and immediate checks accepted.

**New or extended coverage:** Exercise Arabic tenant → English tenant → central sequences in one application process and a real reused worker. Include an exception, a job with no explicit locale, and explicit recipient locale. Include a third configured locale and stale job locale after configuration changes. Assert localized output and restoration rather than only inspecting configuration.

**Completion evidence:** Test diff, focused execution results, and specified worker/browser evidence. Resolve findings before the next implementation; both halves must pass review to complete the pair.

### Step 12 completion record

**Completed:** 2026-10-25. **Pair status:** Steps 11–12 complete. Steps 01–12 and the first six implementation/testing pairs are complete overall. **Next at completion (historical):** Step 13 — Establish RTL/LTR and localized presentation conventions; not started.

**Implementation instructions:** [Step 12 — Test request and worker locale restoration](../../../implementations/step-2-core-foundation-and-access-management/step-12-test-request-and-worker-locale-restoration.md).

**Review and verification:** The developer supplied the three-file diff, declared Step 12 complete, and confirmed all checks passed. The relevant test/support files were inspected against the checkout and approved scope; no blocking functional finding was identified. Passing results are developer-reported; the assistant did not independently execute the focused cases, full suite, or worker subprocesses. Detailed command logs, test/assertion counts, and autoload/Pint output were not supplied in this message. The source assertions and guide's expected results are not newly measured execution evidence. Formatting and the helper job's non-final class declaration do not change the reviewed behavior.

**Implemented coverage and decisions:**

- Added package-owned `tests/Feature/Localization/LocaleLifecycleTest.php`. Context cases verify that the captured boot default survives active-locale changes, nested callbacks produce the selected translations and restore their enclosing locale on exceptions, third-locale output works through the existing Portuguese fixture, and stale explicit choices fall through to supported scope/application defaults.
- Request cases reuse the stable `/test/locale` page and `StateProbe`, without the Step 10 helper's explicit reset between visits. They exercise Arabic tenant A → English tenant B → platform → persisted A sequences in one application and assert translated output plus neutral application/config/translator and central state after each request. An in-test route/error renderer verifies localized exception output before restoration and a healthy following request. Early invalid-host rejection and failed tenant initialization also restore the default. These test-only runtime registrations do not modify production route/exception configuration.
- Added permanent `tests/Helpers/LocaleLifecycleProbeJob.php`. It uses the existing isolated safety bootstrap, validates the random run identifier and actual target tenant, records active database and translated output inside the explicit locale callback, records enclosing-locale restoration in `finally`, and deliberately contaminates ambient locale afterward. Production queue cleanup must remove that contamination. The intentional throwing case checks callback and attempt-level restoration separately.
- Added permanent `tests/Helpers/locale-worker.php`. It validates bounded arguments, boots through the existing Core test safety entry point, enables/disables the regional test locale in process, revalidates configuration, and registers a post-boot `JobAttempted` observer. Recorded state includes the application/config/translator locale, translated baseline output, central connection/tenant state, PID, and exception message. Worker limits bound job count, time, tries, and timeout; the parent subprocess has a separate timeout.
- The reused-worker matrix runs with both English and Arabic deployment defaults. A unique shared Redis queue carries tenant A, tenant B, central work dispatched from A, third-locale work, failing A, and following central work. Tenant-produced payloads retain Stancl identification; central-produced payloads omit it. One dedicated worker consumes this queue through the existing central Redis connection, asserting scope/database, actual translations, one PID, callback restoration, attempt teardown, and the expected terminal failure followed by recovery. Default Compose worker queues, tenant connection guards, and production queue configuration remain unchanged.
- A separate case dispatches a supported `pt_BR` recipient choice, then executes it in a fresh worker with that locale disabled. It asserts English fallback output and restored state, proving execution-time revalidation rather than reliance on the dispatcher's registry. Journals, random queues, and failed rows are cleaned in `finally`; the existing Feature base owns tenant fixture cleanup. No fake queue, manually dispatched lifecycle event, or playground probe substitutes for a real worker.
- Existing package autoload/discovery, translations, fixture views/routes, application lifecycle code, dependencies, Docker configuration, and previous tests remain unchanged. All three added files are permanent test/support code, so no temporary playground changes or restoration are part of Step 12.

**Scope and limits:** This completes permanent single-server request/exception and named-queue locale-restoration coverage for the current application-default scope behavior. Tests do not claim cleanup after a hard-killed PHP process, real-browser JavaScript/layout behavior, database-backed user/scope locale settings, or operation across multiple database servers. Later authentication/settings and server-aware worker steps retain those responsibilities. Shared RTL/LTR presentation and formatting were subsequently implemented in Step 13; dedicated Step 14 testing was subsequently completed on 2026-10-27.

### Step 13 — Establish RTL/LTR and localized presentation conventions

**Status:** Completed on 2026-10-25 following implementation review and developer-confirmed passing checks. See the [completion record](#step-13-completion-record). Step 14 dedicated testing was subsequently completed on 2026-10-27; see its [completion record](#step-14-completion-record).

**Type:** Implementation. **Prerequisite:** Step 12 verified.

**Affected areas:** Core shared presentation resources, existing administration integration, and formatting conventions.

**Work:** Set document language and direction from the resolved locale’s configured metadata; support regional locale identifiers with an explicit mapping where translation-file and HTML language-tag formats differ. Establish direction-aware layout conventions for navigation, forms, tables, icons, and mixed Arabic/Latin text before adding management resources. Use translated labels, validation messages, and user-facing actions. Define locale-aware number/date display, Gregorian dates initially, and application timezone until scoped timezone settings exist. Preserve machine values, database timestamps, identifiers, and scheduling semantics; use unambiguous validated form inputs. Apply the foundation to the existing panel and require future panels to reuse it.

**Acceptance:** Configured RTL and LTR languages render with readable shared components and consistent display formatting; Arabic and English are initial verification cases, not special-case branches. Switching languages preserves the user’s current authorization and database scope.

**Immediate checks:** Run existing focused checks and demonstrate the acceptance behavior. Dedicated coverage was subsequently completed in Step 14.

### Step 13 completion record

**Completed:** 2026-10-25. **Pair status:** Steps 13–14 are now complete following Step 14 acceptance on 2026-10-27. **Next at Step 13 completion (historical):** Step 14 — Test localized presentation and direction; not started at that time.

**Implementation instructions:** [Step 13 — Establish RTL/LTR and localized presentation conventions](../../../implementations/step-2-core-foundation-and-access-management/step-13-establish-rtl-ltr-and-localized-presentation-conventions.md).

**Review and verification:** The developer supplied the eleven-file implementation diff, declared Step 13 complete, and confirmed all checks passed. The relevant current service, provider, and view files were inspected against the supplied diff and approved scope. Passing checks are developer-reported; the assistant did not independently run the tests, inline presentation check, build, formatter, or browser checks for this completion update. No detailed command output, test/assertion counts, or individual browser observations were supplied. Permanent presentation coverage was subsequently completed in Step 14; the implementation guide's expected results are not independently measured evidence.

**Implemented behavior and decisions:**

- Core's `LocalePresentation` resolves the current or explicit locale through the existing resolver and captured deployment default, maps underscore identifiers to hyphenated HTML language tags, and derives direction from the registry's strict `rtl` metadata. It captures no request locale and introduces no new preference storage.
- Number display uses `Number::format` with an explicit locale, checks finite values and precision from 0 through 20, and rejects formatter failure. It does not adopt Aureus's forced-English RTL currency policy or introduce financial settings.
- Date/date-time display copies supplied `DateTimeInterface` values to `CarbonImmutable`, applies the application timezone (currently UTC) and instance locale, and renders Gregorian dates with localized month names and optional 24-hour time. Underlying values are unchanged. Date-only domain values and input parsing are not implemented by these instant-display methods.
- Core's `FilamentLocaleDirection` loads the original Filament layout catalogue before adding its metadata-derived `direction` line, preserving other catalogue entries. The provider synchronizes at boot and on `LocaleUpdated`, including changes/restoration through the existing `LocaleContext`. Filament retains its native server-rendered layout and direction-aware components; no vendor view replacement or document-direction JavaScript is added. The use of the Event facade instead of the guide's event-dispatcher access preserves the same listener behavior.
- Reusable Core partials provide document attributes, isolated number/date output, and LTR email/URL/telephone input styling. The style partial is registered through Filament's `HEAD_END` hook and included by the application layout and platform home. The selector retains current-URL query links, adds language/direction metadata per option, and isolates native labels with `bdi`; authentication, authorization, host/path/query behavior, and session persistence continue through existing code.
- The application layout, platform home, and tenant home use the shared document-attributes partial. **Observed difference from the guide:** tenant home changes only the opening HTML attributes; it does not include the shared presentation styles or wrap the tenant label/identifier with `bdi`. That page currently has no technical input controls, so the omitted style include has no current control to affect. Mixed Arabic/Latin tenant-label and identifier presentation is included in the Step 14 manual checklist. No individual browser observations were supplied with Step 14 completion, and this record does not claim those wrappers were implemented.
- No dependencies, CSS build sources, middleware priority, schemas, user preferences, scope settings, queue lifecycle behavior, testing routes, or permanent tests changed. Shared formatting partials are available for actual data-bearing screens; no artificial example amounts/dates were added to production pages.

**Aureus adaptation reference:** Research for this step inspected revision `8f6e1079fa14ff3178a078c50aea856bfc1d00a5`: [RTL support trait](https://github.com/aureuserp/aureuserp/blob/8f6e1079fa14ff3178a078c50aea856bfc1d00a5/plugins/webkul/support/src/Traits/HasRtlSupport.php), [document script](https://github.com/aureuserp/aureuserp/blob/8f6e1079fa14ff3178a078c50aea856bfc1d00a5/plugins/webkul/support/resources/views/rtl/script.blade.php), [RTL styles](https://github.com/aureuserp/aureuserp/blob/8f6e1079fa14ff3178a078c50aea856bfc1d00a5/plugins/webkul/support/resources/views/rtl/styles.blade.php), and [money helper](https://github.com/aureuserp/aureuserp/blob/8f6e1079fa14ff3178a078c50aea856bfc1d00a5/plugins/webkul/support/src/helpers.php). Adopt metadata-driven presentation and technical-text direction while using native Filament behavior, server-rendered document attributes, instance-local formatting, and existing CrownFalcon lifecycle isolation. Broad RTL CSS reversal, remote Arabic fonts for every RTL language, and forced-English currency formatting were not adopted.

**Scope and limits:** This establishes shared presentation behavior, not a completed presentation test suite or management UI. Step 14 subsequently added permanent checks for server-rendered attributes, a non-Arabic RTL locale, regional tags, catalogue preservation, formatting and unchanged values, locale restoration, and selector behavior. Its guide also specifies manual navigation/forms/tables/focus/mixed-text checks; individual browser observations were not supplied at completion. Database-backed preferences, scoped timezone/default settings, financial formatting policy, and record-content translation remain later work. The seventh implementation/testing pair was subsequently completed in Step 14.

### Step 14 — Test localized presentation and direction

**Status:** Completed on 2026-10-27 following diff review and developer-confirmed passing tests. See the [completion record](#step-14-completion-record). Steps 13–14 and the first seven implementation/testing pairs are complete.

**Type:** Tests for Step 13. **Prerequisite:** Its implementation diff and immediate checks accepted.

**New or extended coverage:** Create HTTP/component checks for lang/dir, translated labels/validation, representative number/date formatting, unchanged underlying values, and language switching. Include manual Arabic/English browser checks for navigation, forms, tables, keyboard focus, and mixed-direction text; Exercise a non-Arabic RTL test locale to prove direction follows configuration; do not add a browser dependency.

**Completion evidence:** Test diff, focused execution results, and specified worker/browser evidence. Resolve findings before the next implementation; both halves must pass review to complete the pair.

### Step 14 completion record

**Completed:** 2026-10-27. **Pair status:** Steps 13–14 complete. Steps 01–14 and the first seven implementation/testing pairs are complete overall. **Next at completion (historical):** Step 15 — Move central migrations into Core; not started at that time. Step 15 was subsequently completed; see its [completion record](#step-15-completion-record).

**Implementation instructions:** [Step 14 — Test localized presentation and direction](../../../implementations/step-2-core-foundation-and-access-management/step-14-test-localized-presentation-and-direction.md).

**Review and verification:** The developer attached the five-file implementation diff, declared Step 14 complete, and confirmed all tests passed. The new Feature test and two translation files match the attached diff; the testing-route and fixture changes were inspected against the guide and current checkout. No blocking functional finding was identified. Passing tests are developer-reported: the assistant did not independently run the focused/Core/infrastructure/full suites, formatting, build, or browser checks for this documentation update. Command logs, test/assertion counts, and individual manual browser observations were not supplied. The assertions below describe coverage, not independently measured results.

**Implemented coverage and support:**

- `LocalePresentationTest.php` uses the existing framework-backed Core Feature base, `StateProbe`, real session cookies, and DOM assertions over the stable `/test/locale` fixture. English/Arabic cases check server-rendered `lang`/`dir`, translated text/actions, actual formatting partials, machine-readable time attributes, original view values, and neutral application/config/translator/direction state after requests.
- Configured `pt_BR` verifies HTML `pt-BR`, unchanged translation identifier, and contrasting decimal separators. A non-Arabic RTL `fa` entry verifies registry direction with Core catalogue fallback. Real Filament login responses retain English/Arabic labels; changing only test-only Persian direction metadata to LTR verifies that the bridge follows metadata rather than Filament's native Persian translation.
- Formatter cases cover explicit locales within an Arabic callback, precision boundaries, negative values, disabled-locale fallback, invalid precision, infinity, and NaN. Arabic digit/separator and directional-mark normalization tolerates equivalent ICU output while retaining numeric-value and precision assertions. Known English/Portuguese values are fixed expectations rather than copies of the implementation's formatting algorithm.
- Mutable date coverage verifies Gregorian translated output, UTC date rollover, a second application timezone, and unchanged caller timestamp/timezone/instance locale. A nested exceptional callback verifies Filament direction restoration and preservation of unrelated layout translations.
- The fixture's POST form returns localized required/email errors with 422, accepts valid canonical decimal/date strings without conversion, and performs no record writes. It retains the original GET view data and route names; test-only translation/view namespaces, form/table markup, and known sample values reuse the real Core partials without coupling assertions to production home-page markup.
- Real selector-link requests preserve authentication, the current user record, host/path/query parameters, tenant identity/database scope, and persisted direction on revisits. Escaping checks retain readable isolated text while rejecting raw script markup in sample text and selector metadata.
- The existing testing-only guard and tenant session middleware remain in place. No dependencies, committed Docker configuration, production presentation services/views, middleware order, previous tests, or worker fixtures changed. Existing Step 12 coverage remains responsible for real reused-worker behavior; this step adds no browser automation dependency.

**Scope and evidence limits:** This completes the approved presentation testing step based on the reviewed diff and developer-reported passing tests. DOM/HTTP tests do not establish computed CSS, visible focus, keyboard interaction, or every production navigation/table screen's appearance. The guide retains the manual Arabic/English checklist and temporary localhost browser override; no individual results were supplied, so this record does not claim those observations or that the tenant home's previously omitted `bdi` wrappers were added. The fixture validation proves canonical input behavior for the fixture, not implementation of future management forms. Protected panel authorization, database-backed user/scope preferences, scoped timezones, financial formatting policy, and record-content translation remain their scheduled later responsibilities.

### Step 15 — Move central migrations into Core

**Type:** Implementation. **Prerequisite:** Step 14 verified.

**Affected areas:** Existing root central migrations and Core `database/migrations/central/`; startup and migration registration.

**Work:** Inventory each existing migration and its owning scope. Move central application migrations without renaming them or rewriting already-applied schemas. Register the central path only for central execution; update startup and setup references. Keep tenant migration registration out of the global central list.

**Acceptance:** Fresh central setup works; an existing central database reports moved migrations as already applied and retains its data. Tenant provisioning still works with its current path.

**Immediate checks:** Run the existing focused checks for the affected areas and demonstrate the acceptance behavior. Dedicated coverage was subsequently accepted in [Step 16](#step-16-completion-record).

### Step 15 completion record

**Completed:** 2026-10-27. **Pair status:** Steps 15–16 are now complete following Step 16 acceptance on 2026-11-01; see its [completion record](#step-16-completion-record). **Next at Step 15 completion (historical):** Step 16 — Test central migration compatibility; not started at that time.

**Implementation instructions:** [Step 15 — Move central migrations into Core](../../../implementations/step-2-core-foundation-and-access-management/step-15-move-central-migrations-into-core.md).

**Review and verification:** The developer supplied the implementation diff, declared Step 15 complete, and confirmed all checks passed. The attached diff matches the current checkout. Inspection confirms seven exact migration renames with unchanged contents and the provider, listener, Composer, and infrastructure-helper changes described below. No blocking functional finding was identified in the reviewed implementation. Passing checks are developer-reported: the assistant did not independently execute migrations, the upgrade fixture, the playground, focused tests, the complete infrastructure/full-suite run, formatting, or build checks for this documentation update. Individual command logs and test/assertion counts were not supplied; this record does not invent them.

**Implemented ownership and execution boundaries:**

- All seven historical root central migrations now live in `plugins/islamdev/core/database/migrations/central/`, retaining their original filenames and contents: users/password resets/sessions; cache/locks; jobs/batches/failures; tenants; domains; permissions/roles; and tenant database credentials. No new schema migration or migration-history rewrite was introduced.
- `CoreServiceProvider::centralMigrationPath()` supplies the package path. The concrete provider registers only that central directory through `loadMigrationsFrom()` and registers `EnsureCentralMigrationConnection` for `MigrationStarted`, independently of optional module state and without a boot-time database query. Existing localization registration remains intact.
- The listener identifies Core central migrations by their source path and checks both the migrator's history connection and the migration's effective schema connection against `tenancy.database.central_connection`. It throws before actual migration methods execute on the wrong connection, including after a tenant switch in an already-booted application and for the credential migration's explicit connection.
- Both Composer setup migration invocations explicitly select `central`. Docker startup and root test setup already selected that connection and remain unchanged. The existing infrastructure helper now includes registered migrator paths, asserts the Core path is registered, and requires the seven historical files, avoiding a false pass from the emptied root directory.
- Stancl migration configuration, the root tenant placeholder, provisioning execution, and pending-tenant-migration health checks retain the current `database/migrations/tenant` path. Moving tenant paths remains Step 17. Dependencies, models, and authentication/permission schemas are unchanged.

**Evidence and scope limits:** The developer's all-checks-passed confirmation covers the guide's immediate acceptance and regression checks, including fresh central setup, preserved-volume upgrade/no-op migration behavior, scoped tenant provisioning, temporary rejection checks, focused suites, and the complete infrastructure/full-suite check. Detailed per-check output was not attached, so these outcomes remain developer-confirmed rather than independently measured. At Step 15 acceptance, permanent fresh/upgrade and scope compatibility coverage awaited Step 16, so the eighth pair was then incomplete. That coverage was subsequently accepted in the [Step 16 completion record](#step-16-completion-record), completing the pair. The listener guards real migration methods, not earlier destructive maintenance such as `db:wipe`; `--pretend` bypasses `MigrationStarted` and is not guard verification.

**Diagnostic deviation:** The supplied diff also changes `playground.php` to bootstrap the application through the regular autoloader before its existing debug stop. It contains no permanent Step 15 behavior or regression test. This differs from the guide's exact-playground-restoration instruction; it is recorded as a separate local diagnostic edit, excluded from Step 15's feature scope and completion evidence. This documentation update leaves that file untouched and does not treat the edit as an approved development-database verification path.

### Step 16 — Test central migration compatibility

**Type:** Tests for Step 15. **Prerequisite:** Its implementation diff and immediate checks accepted.

**Status:** Completed on 2026-11-01 following diff review and developer-confirmed passing checks. See the [completion record](#step-16-completion-record). Steps 15–16 and the first eight implementation/testing pairs are complete.

**New or extended coverage:** Add disposable fresh-central and pre-move-upgrade fixtures. Run real migration execution, assert existing records survive and old migrations do not run again, and prove tenant-only migrations are not executed centrally.

**Completion evidence:** Test diff, focused execution results, and any specified process/browser evidence. Investigate failures in the preceding implementation before advancing; the pair is complete only after review and passing required checks.

### Step 16 completion record

**Completed:** 2026-11-01. **Pair status:** Steps 15–16 complete. Steps 01–16 and the first eight implementation/testing pairs are complete overall. **Next at completion (historical):** Step 17 — Establish the tenant migration path; not started at that time. Step 17 was subsequently completed; see its [completion record](#step-17-completion-record).

**Implementation instructions:** [Step 16 — Test central migration compatibility](../../../implementations/step-2-core-foundation-and-access-management/step-16-test-central-migration-compatibility.md).

**Review and verification:** The developer supplied the twelve-file testing diff, declared Step 16 complete, and confirmed all checks passed. All twelve attached file contents match the current checkout. The Feature test, two permanent helpers, seven historical migration fixtures, and two test-only migration templates were reviewed against the guide and Step 15 behavior; no blocking functional finding was identified. Passing checks are developer-reported: the assistant did not independently run the focused file, existing package/platform/provisioning regressions, complete suite, formatting, or build checks for this documentation update. Command logs, measured test/assertion counts, and individual cleanup observations were not supplied. The eight cases below describe implemented coverage, not independently observed execution results.

**Implemented coverage and fixtures:**

- The fresh-central case runs real migration discovery through Core against an empty disposable PostgreSQL database. It checks all seven historical migration identities and their execution origins, the expected central tables and credential columns, absence of automatic user seeding, and a repeat migration with unchanged schema/history and no migration body execution. A tenant-only sentinel installed in the current root tenant directory remains absent centrally.
- The upgrade case executes seven frozen pre-Core migrations from the historical-layout fixture path, then seeds representative user/reset/session, cache/lock, queue/batch/failure, tenant/domain/credential, permission/role, and assignment records. Two subsequent ordinary central migration runs through Core must execute no migration body and preserve complete row snapshots, column lists, and migration IDs/names/batches. The upgrade history is generated by real migration execution, not fabricated migration rows.
- Six dataset cases reject a tenant default selected after application boot, an explicit tenant connection using global paths, an explicit central directory with tenant history, the explicitly central credential migration with tenant history, a central credential rollback with tenant history, and central history with a migration explicitly targeting tenant schema. They exercise the real migrator and listener without faking events or invoking the listener directly, asserting unchanged central and tenant schema/history/data after rejection. The rollback case uses a synthetic history entry only in its disposable second database, separately from the upgrade fixture.
- The guard cases positively execute a distinguishable tenant-only migration on the second database through an explicit path and verify repeat execution is harmless and the caller's central connection is restored. The wrong-schema case temporarily places a uniquely named test migration under Core's central path; neither test-only migration belongs to the deployed schema.
- `CentralMigrationProbe` validates the existing isolated testing configuration and owns two unique restricted-role databases, temporary migration files, and private cache workspace for each case. Child processes use the unchanged safety bootstrap before changing their own in-memory connection targets. Parent `finally` cleanup removes owned resources after success, child failure, or timeout; the guide retains separate recovery instructions for a forcibly killed test container. The parent never switches away from the shared testing database. Historical permission migration cache invalidation uses the child's array store.
- Existing Core Feature discovery, production source/migrations, tenant configuration and provisioning paths, dependencies, Docker configuration, root tests, and playground remain unchanged. The second database uses the `tenant` connection name as a migration-scope fixture; it does not replace real Stancl provisioning or request/worker isolation coverage.

**Evidence and scope limits:** Completion and pair acceptance rely on the reviewed implementation plus the developer's confirmation that all checks passed. The guide requests the focused eight-case file, existing package-loading/platform/provisioning regressions, and complete serial suite. Without attached logs, this record does not claim independently measured results, skipped-test counts, or observed forced-kill cleanup. Subprocess assertions are not individually counted in the parent Pest assertion total. Existing infrastructure tests retain responsibility for real tenant provisioning, and Steps 17–18 still own the tenant-path move and its dedicated compatibility coverage. No new production migration behavior or broader maintenance authorization is established here.

### Step 17 — Establish the tenant migration path

**Type:** Implementation. **Prerequisite:** Step 16 verified.

**Status:** Completed on 2026-11-01 following diff review and developer-confirmed passing tests. See the [completion record](#step-17-completion-record). Steps 17–18 are now complete following Step 18 acceptance on 2026-11-04.

**Affected areas:** Core `database/migrations/tenant/`, a shared Core tenant migration-path resolver, `config/tenancy.php` and tenant-command integration, provisioning migration/health-check references, and affected fixtures.

**Work:** Move any existing tenant migration files into Core without changing identity. Introduce one shared resolver that returns a deterministic, deduplicated list of absolute tenant migration directories, initially containing only Core's tenant directory. Wire provisioning, tenant migration commands, and pending-migration health checks to consume the same resolved path set for the operation's tenant scope; configuration supplies the Core baseline rather than a separate competing source of paths. Keep resolution usable during initial provisioning before registry creation. Resolve paths for each operation instead of retaining one tenant's eligible set as process-global state. Keep tenant directories out of the global central migrator list. Update live test helpers that install or locate temporary tenant migrations to use the resolver, while retaining the frozen pre-Core migration snapshots and prior step documents as history. Keep this resolver specific to database operations; do not turn it into a universal resource scanner. Follow the [resource registration and availability contract](#resource-registration-and-availability-contract) for this and subsequent unstarted steps.

**Agreed path-set contract (2026-11-01):** One consistent migration path set does not mean one directory forever. Package migration discovery and a tenant's eligibility to execute those migrations are separate concerns. Keep a small extension point so roadmap Step 3 can supply Core plus the plugins active for the selected tenant, including dependencies, without replacing provisioning, maintenance, or pending-check consumers. Finding deployed plugin folders alone must never make every plugin eligible for every tenant. Normal migration execution and pending checks must use the same eligible set; plugin activation will have an explicit setup scope for the newly selected plugin and required dependencies. Dependency ordering, activation state, and activation orchestration remain roadmap Step 3 responsibilities. Do not implement optional activation tables, wildcard execution of all deployed plugins, or authentication schema in Step 17. Preserve historical filenames; reject ambiguous duplicate migration identities across different eligible directories instead of silently losing one through filename-keyed discovery.

**Acceptance:** Fresh and existing tenant operations use the same shared path-set resolver, initially returning Core only. Execution and pending checks inspect the same complete set; repeat runs are no-ops, central migrations are excluded, and the extension point can supply multiple directories without consumer changes. Core resolution requires no optional-module state, and neither deployment discovery nor a prior tenant operation broadens the current operation's eligible set.

**Immediate checks:** Run the existing focused checks for the affected areas and demonstrate the acceptance behavior. New coverage is delivered separately in Step 18.

### Step 17 completion record

**Completed:** 2026-11-01. **Pair status:** Steps 17–18 are now complete following Step 18 acceptance on 2026-11-04; see its [completion record](#step-18-completion-record). **Next at Step 17 completion (historical):** Step 18 — Test migration scope separation; not started at that time.

**Implementation instructions:** [Step 17 — Establish the tenant migration path](../../../implementations/step-2-core-foundation-and-access-management/step-17-establish-the-tenant-migration-path.md).

**Review and verification:** The developer supplied the Step 17 code diff, declared the step complete, and confirmed all tests passed. The added/context lines in all eleven non-deleted files match the current checkout; the root tenant `.gitkeep` deletion also matches. Core's empty tenant `.gitkeep` already exists as a tracked file, so no addition for it is required in the supplied diff. The resolver, command adapters, provisioning consumers, provider/configuration integration, and live fixture updates were reviewed against the guide and Step 17 contract; no blocking functional finding was identified. Formatting changes and the equivalent imported queue-bootstrapper class do not alter the scoped behavior.

**Implemented ownership and contracts:**

- Core owns `plugins/islamdev/core/database/migrations/tenant/`, exposed by `CoreServiceProvider::tenantMigrationPath()`. The root tenant directory previously contained only `.gitkeep`; no production tenant migration bodies or migration identities changed. Central migrations and their existing connection guard remain unchanged. Only the central directory is globally registered with the migrator.
- `TenantMigrationPaths::resolve()` produces absolute canonical directories on every call, deduplicates aliases, keeps mandatory Core first, preserves the order of further eligible directories, and rejects missing/unreadable directories, the root/Core central migration directories, and duplicate migration identities across eligible directories before Laravel's filename-keyed discovery can discard one. The default reads the configured Core-only baseline; protected `eligiblePaths()` is the replaceable tenant-specific extension point. Resolution accepts an unsaved tenant and performs no optional-state lookup or deployed-plugin scan.
- Core rebinds Stancl's existing migrate, rollback, and migrate-fresh command keys rather than registering duplicate command names. The adapters resolve paths inside each selected tenant operation, use the tenant connection, preserve lifecycle events and operation return codes, restore caller tenancy/default connection after success or failure, and restore command input options for reuse. Explicit command-line path/schema overrides and non-tenant database overrides are rejected. An omitted `--tenants` retains Stancl's all-tenants selection; this is not a new maintenance authorization boundary. Fresh validates the path set before its destructive wipe and targets the selected tenant database.
- `CreateLocalTenant` uses the same resolver for pre-registry tenant migration execution and existing/new-tenant pending checks. Its local/testing restriction, lock, role/database provisioning, credentials, registry writes and cleanup remain in place; shared-service extraction remains Step 25.
- `ProvisioningProbe`, `CentralMigrationProbe`, and `central-migration-boot.php` now install or locate live temporary tenant migrations through the resolver's Core baseline. Frozen pre-Core migration fixtures, existing permanent test cases, dependencies and infrastructure remain unchanged. The helper edits preserve existing coverage; they are not the new permanent path-set coverage assigned to Step 18.

**Evidence and scope limits:** Passing tests are developer-reported; no individual command logs, test/assertion totals, skip counts, playground output, formatting/build output, or backup-restoration/cleanup observations were attached. The assistant did not independently execute the application, test suite, or temporary probe during this documentation update. The guide specifies a temporary isolated check for multiple eligible directories, pending detection, unsaved provisioning, tenant scope switching, rollback/fresh, duplicate rejection, central exclusion, override rejection, and failure restoration, plus existing central compatibility and package/platform/provisioning regressions and the complete serial suite. Their detailed results are not independently measured here. Step 18 must establish permanent coverage for the new contracts, including migration-history compatibility and reused-operation isolation. Optional-plugin activation/dependencies, tenant authentication schema, multi-server placement and general production readiness remain outside Step 17.

### Step 18 — Test migration scope separation

**Type:** Tests for Step 17. **Prerequisite:** Its implementation diff and immediate checks accepted.

**Status:** Completed on 2026-11-04 following diff review and developer-confirmed passing checks. See the [completion record](#step-18-completion-record). Steps 17–18 and the first nine implementation/testing pairs are complete.

**New or extended coverage:** Add test-only distinguishable central and tenant migrations on disposable databases. Verify each runner creates only its scoped records, repeat execution is safe, existing histories survive the path change, and pending-tenant-migration health reporting is accurate. Exercise the shared resolver with Core plus an additional eligible test-package directory, while leaving a deployed but ineligible test directory out of its result. Prove both execution and pending checks inspect every eligible directory, an unapplied migration in the second directory is detected, and excluded/central directories never execute. Verify duplicate path normalization and controlled rejection of duplicate migration identities across distinct eligible directories. Switch operation scopes in a reused application to ensure no path-set leakage. Inject test eligibility through the extension point; do not introduce production optional-module activation or dependency orchestration in this feature.

**Completion evidence:** Test diff, focused execution results, and any specified process/browser evidence. Investigate failures in the preceding implementation before advancing; the pair is complete only after review and passing required checks.

### Step 18 completion record

**Completed:** 2026-11-04. **Pair status:** Steps 17–18 complete. Steps 01–18 and the first nine implementation/testing pairs are complete overall. **Next at Step 18 completion (historical):** Step 19 — Move tenant registry and request routing into Core.

**Implementation instructions:** [Step 18 — Test migration scope separation](../../../implementations/step-2-core-foundation-and-access-management/step-18-test-migration-scope-separation.md).

**Review and verification:** The developer supplied the cumulative Steps 17–18 diff, declared Step 18 successfully completed, and confirmed all checks passed. Added/context lines in all fourteen non-deleted files match the checkout, as does the root tenant placeholder deletion. The three new Step 18 files — `TenantMigrationScopeTest`, `TenantMigrationScopeProbe`, and `TenantMigrationTestPaths` — were reviewed against the guide, Step 17 source and acceptance contract; no blocking functional finding was identified. The other supplied changes belong to the already accepted Step 17 and its live-helper compatibility edits, rather than additional Step 18 production work.

**Implemented coverage and fixture ownership:**

- Thirteen Pest declarations expand to 24 cases. They use real migrations and provisioning operations, not fabricated migration history or mocked database queries. Core-only resolution accepts an unsaved tenant without optional-module state and keeps tenant paths outside global central migration registration.
- Distinguishable central, Core tenant, additional eligible and deployed-but-ineligible migration directories prove scoped execution. The central sentinel runs against a separately owned disposable database through an explicit test directory/connection; tenant provisioning executes Core plus the selected tenant's eligible directory, leaves central/ineligible sentinels out, and preserves data/history on repeated execution. Existing Step 16 remains responsible for ordinary Core central migration compatibility and connection-guard coverage.
- The upgrade case executes a legacy tenant migration, captures its real history rows and existing data, moves the exact same file into Core, and verifies repeated tenant migration and provisioning-health operations preserve the history and data. Frozen pre-Core fixtures remain unchanged.
- A newly pending migration in the second eligible directory makes existing-tenant health reporting fail without rebuilding data. Running the real tenant migration command applies it, after which health reporting succeeds. Directory aliases normalize without duplicate execution; duplicate identities across distinct directories are rejected before migrate, rollback or fresh changes schema/history, including before fresh's wipe.
- Dataset cases reject central/root, missing and relative paths; empty, missing, associative and Core-omitting baselines; and command-level database/path/schema overrides. Sequential A/B then B/A operations in one reused application exercise tenant-specific eligibility, no-op repeats and completion-event identities without path leakage.
- Controlled migration failure verifies central and tenant-B caller restoration, preserved tenant snapshots and successful later recovery. Rollback and fresh consume both eligible directories while preserving the other tenant and central data; fresh is explicitly limited to an owned disposable tenant.
- `TenantMigrationTestPaths` supplies an in-memory per-tenant eligibility map through the existing protected extension point. `TenantMigrationScopeProbe` validates the isolated environment, owns unique workspace/migration files and provisioned tenants, restores resolver/connection configuration, and performs cleanup in `finally`. Existing infrastructure helpers handle restricted tenant database/role/registry cleanup; the probe separately owns its temporary central database. There are no new production activation tables, dependency orchestration, source/configuration changes, dependencies or test-discovery changes in this testing step.

**Evidence and scope limits:** All-checks-passed confirmation is developer-reported. Individual command logs, measured test/assertion counts, skip counts, build/formatting output and cleanup observations were not attached. The 24-case count describes reviewed dataset expansion, not independently observed execution. The assistant did not rerun the tests, application or database operations for this documentation update. The guide requests the new focused file, existing central compatibility/package/platform/provisioning regressions, the complete serial suite, formatting/whitespace checks and cleanup; acceptance relies on the developer's confirmation. Forced-kill cleanup remains an operator recovery instruction, not an observed result. Optional-module lifecycle, authentication schema, multi-server support and broader production readiness remain outside this pair.

### Step 19 — Move tenant registry and request routing into Core

**Type:** Implementation. **Prerequisite:** Step 18 verified.

**Status:** Completed on 2026-11-09 following diff review and developer-reported passing checks. See the [completion record](#step-19-completion-record). Steps 19–20 are now complete following Step 20 acceptance on 2026-11-14.

**Affected areas:** `app/Models/Tenant.php`, `HandleTenantRequests`, `BootstrapTenancySafely`, tenancy provider wiring, route ownership, and associated application tests.

**Work:** Move registry/model and request initialization behavior with their namespaces and registrations. Keep central registry queries explicit and preserve host rejection and initialization-failure behavior. Relocate the directly affected routing tests/support and repair imports in the same change. Establish package-owned route declarations through the shared provider, with explicit platform/tenant middleware groups and collision-safe names. Register deployed routes consistently, including when building the route cache without a tenant. Keep tenant initialization before any tenant-dependent execution check. Define the route middleware integration point for roadmap Step 3 availability enforcement; Core requires no optional-state lookup. Do not condition route registration on the tenant present during provider boot or add a permissive optional-module availability implementation.

**Acceptance:** Platform, registered tenant, unknown-host, and initialization-failure requests preserve their established behavior after the move.

**Immediate checks:** Run the existing focused checks for the affected areas and demonstrate the acceptance behavior. New coverage is delivered separately in Step 20.

### Step 19 completion record

**Completed:** 2026-11-09. **Pair status:** Steps 19–20 complete following Step 20 acceptance on 2026-11-14. See the [Step 20 completion record](#step-20-completion-record).

**Implementation instructions:** [Step 19 — Move tenant registry and request routing into Core](../../../implementations/step-2-core-foundation-and-access-management/step-19-move-tenant-registry-and-request-routing-into-core.md). The record below reflects the implementation as applied.

**Reviewed implementation**

- The tenant model, global request middleware, and safe bootstrap listener moved into `IslamDev\Core\Tenancy`. The tenancy configuration and callers use the Core model. Stancl still resolves the tenant and domain registry on the configured central connection. The global middleware checks the host and route, initializes the tenant, opens its database connection before dispatch, and restores central context on exit. Core registers the central revert listener before the safe bootstrap reset listener so partial initialization can be unwound.
- Core declares its platform and tenant route files through `hasRoutes()`. It defines `core.platform` and `core.tenant` and preserves `platform.home` and `tenant.home`. The tenant home view now belongs to Core. Route registration depends on deployment configuration. Tenant initialization runs before route middleware, which is the integration point for future optional-module availability checks.
- The final implementation drops the guide's Stancl middleware-priority loop. `bootstrap/app.php` prepends `HandleTenantRequests` globally, and that middleware calls Stancl's subdomain initializer directly. Core still owns the route groups and tenancy listeners.
- `App\Providers\LivewireServiceProvider` replaces `AppServiceProvider` in the same bootstrap slot. It carries the shared script and update routes, tenant session scoping on updates, and snapshot replay protection. The root tenancy provider retains the queue hooks, tenant-created pipeline, and resource sync listener.
- The existing application routing tests and probes moved into Core. Nginx boundary coverage remains at the root. The first regression run caught a missing import in the guide for `StateProbe`. The final implementation imports the moved Core `RequestProbe` there.

**Verification:** The working-tree diff and new files were reviewed against the Step 19 contract. The developer reported all checks passed, including **264 tests, 5,546 assertions, and zero skips**. The cached-route checks passed and confirmed both shared Livewire endpoints were registered. These runtime results are developer-reported. The review did not rerun the suite.

**Next at Step 19 completion (historical):** Step 20 — Test Core routing boundaries. Its coverage is now recorded below. Optional-module availability enforcement remains part of roadmap milestone 3.

### Step 20 — Test Core routing boundaries

**Type:** Tests for Step 19. **Prerequisite:** Step 19 implementation diff and immediate checks accepted.

**Status:** Completed on 2026-11-14 following code review and developer-confirmed passing tests. See the [completion record](#step-20-completion-record). Steps 19–20 and the first ten implementation/testing pairs are complete.

**New or extended coverage:** Extend migrated request tests only where needed to prove Core registration is active. Exercise platform and two tenant hosts, unknown hosts, and a failed initialization followed by a healthy request; verify database and central-context restoration. Use a test-only package route contribution to prove the shared registration convention, route-name isolation, and equivalent cached/uncached routing. Build the cache without tenant context and exercise central/A/B requests against it. This proves registration extensibility and Core boundaries; active-versus-inactive optional-plugin enforcement is roadmap Step 3 coverage.

**Completion evidence:** Test diff, focused execution results, and any specified process/browser evidence. Investigate failures in the preceding implementation before advancing; the pair is complete only after review and passing required checks.

### Step 20 completion record

**Completed:** 2026-11-14. **Pair status:** Steps 19–20 complete. Steps 01–20 and the first ten implementation/testing pairs are complete overall. **Next at Step 20 completion (historical):** Step 21 — Move session, cache, and filesystem isolation into Core.

**Implementation instructions:** [Step 20 — Test Core routing boundaries](../../../implementations/step-2-core-foundation-and-access-management/step-20-test-core-routing-boundaries.md).

**Review:** Git diff showed no tracked source changes. The six new PHP files were untracked and were read directly, compared with the guide, and reviewed against the Step 20 contract. No blocking issue was identified. The fixture provider, controller, route declarations, and Pest test match the guide. `CoreRoutingProbe` adds diagnostic output when child-process JSON is invalid. The child helper resolves `Stancl\Tenancy\Tenancy` through its class binding when checking that cache construction has no initialized tenant. These adjustments preserve the intended test behavior.

**Implemented coverage and ownership**

- A test-only package extends the real shared provider and declares its routes through `hasRoutes()`. Platform and tenant routes share a URI and short name under distinct scope prefixes, consume the Core middleware groups, and execute through the real HTTP kernel. URL generation verifies the intended hosts and paths.
- The parent test provisions two real tenants using the existing owned fixtures. Separate child processes exercise uncached requests, build the route cache without an initialized tenant, and exercise cached requests. A test command subclass supplies the fixture provider to Laravel's fresh application during cache construction. Laravel retains responsibility for compiling, serializing, and loading routes.
- Both request modes check A → B → platform → A, actual database selection, central registry connections and visibility, Core home responses, and rejection of unknown hosts, nested hosts, and tenant access to platform login. Six named Core, contributed, and shared Livewire routes must each occur once. The parent compares the route manifests and request results across both modes.
- Missing and invalid tenant credentials must fail before controller execution. Each failure is followed by successful tenant-B and platform requests, with final recovery of tenant A after credential restoration. Each request checks central-context restoration and the bootstrap override reset.
- The probe validates the isolated testing environment, owns a unique private cache directory, bounds child execution to 90 seconds, and removes its cache directory in `finally`. Credentials are restored in the child helper's `finally`; the existing parent fixtures own tenant cleanup. Existing routing, partial-bootstrap recovery, Livewire execution, and Nginx tests supply the surrounding regression coverage.

**Verification and evidence limits:** The developer confirmed Step 20 was implemented and all tests passed. Review independently confirmed PHP syntax for all six files and a clean whitespace check. Runtime tests were not rerun during this documentation update. Individual test logs, measured suite/assertion totals, skip counts, and cleanup output were not supplied for Step 20. Child-process assertions are separate from the parent Pest assertion count. Acceptance uses the reviewed code and the developer's passing-test confirmation. Optional-module availability and lifecycle enforcement remain roadmap milestone 3 work.

### Step 21 — Move session, cache, and filesystem isolation into Core

**Type:** Implementation. **Prerequisite:** Step 20 verified.

**Status:** Completed on 2026-11-14 following diff review and developer-confirmed passing checks. See the [completion record](#step-21-completion-record). Steps 21–22 are now complete following Step 22 acceptance on 2026-11-14.

**Affected areas:** Core tenancy middleware/helpers, `ScopeTenantLivewireSessions`, `app/helpers.php` ownership, and related isolation tests/support.

**Work:** Move the remaining request/shared-state isolation code without changing key, cookie, storage, or Livewire boundary semantics. Keep any root helper loader minimal and avoid duplicate function loading. Update all callers and bootstrap references together.

**Acceptance:** Existing sessions, cache namespaces, private-file isolation, and Livewire context protections remain intact.

**Immediate checks:** Run the existing focused checks for the affected areas and demonstrate the acceptance behavior. New coverage is delivered separately in Step 22.

### Step 21 completion record

**Completed:** 2026-11-14. **Pair status:** Steps 21–22 complete following Step 22 acceptance on 2026-11-14. See the [Step 22 completion record](#step-22-completion-record).

**Implementation instructions:** [Step 21 — Move session, cache, and filesystem isolation into Core](../../../implementations/step-2-core-foundation-and-access-management/step-21-move-session-cache-and-filesystem-isolation-into-core.md).

**Review:** The working-tree diff, deleted source paths, and new Core files were reviewed against the guide and the Step 21 contract. All fourteen supplied PHP file contents were compared with the guide. Differences are import ordering and formatting, including formatting of the existing root diagnostics. No blocking functional issue was identified. A targeted search found no remaining live references to the old middleware, provider, or `StateProbe` namespaces.

**Implemented ownership and preserved contracts**

- Core owns `src/Tenancy/helpers.php` and the existing global `context_lock()` implementation. Its signature, positive lifetime validation, `context:central:` and `context:tenant:{id}:` key prefixes, and cache-store selection are preserved. The existing Composer-loaded `app/helpers.php` delegates with `require_once`, while retaining its diagnostic helpers. Core retains the function guard, and loading the file defines the helper before provider boot.
- `ScopeTenantLivewireSessions` and the dedicated `LivewireServiceProvider` moved under `IslamDev\Core\Tenancy`. Bootstrap references use the new classes and preserve the provider registration slot and middleware priority relationships. Shared script/update routes retain their paths and names. Tenant session ownership and the `tenancy_tenant_id` snapshot memo and replay checks retain their existing behavior.
- The four existing cache, filesystem, session, and state-recovery feature tests moved into Core's tenancy isolation suite with their assertions intact. `StateProbe` moved into Core's helpers beside `RequestProbe`. All three localization test consumers import the moved probe. The existing Core discovery and inherited test case continue to supply the same root environment bootstrap and owned tenant fixtures.
- The global request guard and safe bootstrap listener already belong to Core. Deployment configuration continues selecting Stancl's existing isolation bootstrappers. The queue hooks and remaining command/worker ownership retain their Step 23 allocation.

**Verification and evidence limits:** The developer confirmed Step 21 was completed and all checks passed. Review independently confirmed PHP syntax for the fourteen compared files and a clean whitespace check. Runtime tests were not rerun for this documentation update. Individual focused/full-suite logs, measured test/assertion totals, skip counts, and cleanup output were not supplied. Acceptance relies on the reviewed implementation and the developer's passing-check confirmation.

**Next at Step 21 completion (historical):** Step 22 — Test moved isolation behavior. Its coverage and acceptance are now recorded below.

### Step 22 — Test moved isolation behavior

**Type:** Tests for Step 21. **Prerequisite:** Step 21 implementation diff and immediate checks accepted.

**Status:** Completed on 2026-11-14 following code review and developer-confirmed passing checks. See the [completion record](#step-22-completion-record). Steps 21–22 and the first eleven implementation/testing pairs are complete.

**New or extended coverage:** Preserve and extend the existing session/cache/filesystem/Livewire tests. Prove tenant A → tenant B → central transitions restore state, matching logical keys stay isolated, and cross-context Livewire replay remains rejected.

**Completion evidence:** Test diff, focused execution results, and any specified process/browser evidence. Investigate failures in the preceding implementation before advancing; the pair is complete only after review and passing required checks.

### Step 22 completion record

**Completed:** 2026-11-14. **Pair status:** Steps 21–22 complete. Steps 01–22 and the first eleven implementation/testing pairs are complete overall. **Next at Step 22 completion (historical):** Step 23 — Move queue and command ownership into Core.

**Implementation instructions:** [Step 22 — Test moved isolation behavior](../../../implementations/step-2-core-foundation-and-access-management/step-22-test-moved-isolation-behavior.md).

**Review:** Git diff showed no tracked implementation changes. The two new PHP files were untracked and were read directly and compared against the guide and Step 22 contract. No blocking functional issue was identified. `LivewireStateProbe` matches the guide. The feature test preserves the planned assertions and sends the Livewire payload as an explicitly encoded JSON body with the JSON content type, retaining encrypted target cookies and the Livewire request header. This is an accepted adjustment to the guide's form-parameter request construction.

**Implemented coverage and ownership**

- `LivewireStateProbe` supplies test-only read and write actions using the cache key, session key, and relative private-file path already owned by `StateProbe`. Its test-environment and resource-name checks constrain execution. It reports the actual tenant, database, and stored values through real Livewire snapshots.
- Three new feature cases register test mount routes through the Core platform and tenant middleware groups, then send signed snapshots to the existing shared update endpoint. Valid updates persist separate cache, session, and private-file values for A, B, and platform. Later A → B → platform → A updates and direct HTTP reads verify the stored values and restoration between requests.
- A same-tenant signed snapshot paired with a foreign session owner receives 403 before its write action executes. Healthy B and platform updates then succeed. Repairing A's owner preserves its original stored values and allows a later legitimate write.
- All six directed snapshot replays among A, B, and platform use the target's valid cookie and receive 403. An action flag verifies that the write action did not run, while direct reads confirm all three contexts retain their original cache, session, and file values. Subsequent legitimate updates succeed.
- The tests reuse `StateProbe` for cookies, session ownership setup, resource cleanup, and database/session/authentication/cache/filesystem/Redis restoration assertions. Cleanup runs in `finally`, and the inherited test case owns tenant database and registry cleanup. Existing cache-lock, private-file, partial-bootstrap, Livewire routing, cached-route, and Nginx tests remain the surrounding regression coverage.

**Verification and evidence limits:** The developer confirmed Step 22 was completed and all checks passed. Review independently confirmed PHP syntax for both new files and a clean whitespace check. Runtime tests were not rerun during this documentation update. Individual focused/full-suite logs, measured test/assertion totals, skip counts, and cleanup output were not supplied. Acceptance uses the reviewed code and the developer's passing-check confirmation. Optional-module availability, queue ownership, and serialized-job compatibility retain their later-step allocations.

### Step 23 — Move queue and command ownership into Core

**Type:** Implementation. **Prerequisite:** Step 22 verified.

**Status:** Completed on 2026-11-14 following diff review and developer-confirmed passing checks. See the [completion record](#step-23-completion-record). Steps 23–24 are now complete following Step 24 acceptance on 2026-11-16.

**Affected areas:** `LocalQueueProbe`, `CreateLocalTenant`, tenancy queue listeners, application test support, and remaining infrastructure application tests.

**Work:** Move existing jobs, commands, and worker integration unchanged; keep the provisioning command implementation intact until step 25. Preserve serialized job compatibility for already queued jobs through an explicit compatibility strategy before removing old class names. Keep root environment scripts thin and repair their class references. Preserve the shared migration-path resolver and its command/provisioning/health-check integration from Step 17; the ownership move must not reintroduce hard-coded single-directory lists. Use package command declarations and ordinary provider hooks for existing queue listeners and bindings, with one registration per contribution. Record whether each existing command/job is central or tenant-scoped, how tenant identity is supplied, and how success/failure restores context. The ownership move preserves behavior; any missing behavior must be scoped as an explicit implementation/testing pair before generation rather than hidden in this move. Document the future scheduler contract: stable task registration, explicit central or tenant targeting, and restoration after each tenant. Do not create a scheduler engine or optional-plugin job enforcement here; roadmap Step 3 owns those lifecycle semantics.

**Acceptance:** Existing commands retain names/options; old pending jobs and newly dispatched jobs execute. Application behavior/tests belong to Core; Docker/Nginx tooling remains usable.

**Immediate checks:** Run the existing focused checks for the affected areas and demonstrate the acceptance behavior. New coverage is delivered separately in Step 24.

### Step 23 completion record

**Completed:** 2026-11-14. **Pair status:** Steps 23–24 complete following Step 24 acceptance on 2026-11-16. See the [Step 24 completion record](#step-24-completion-record).

**Implementation instructions:** [Step 23 — Move queue and command ownership into Core](../../../implementations/step-2-core-foundation-and-access-management/step-23-move-queue-and-command-ownership-into-core.md).

**Review:** The working-tree diff, deleted paths, and new Core files were reviewed against the guide and Step 23 contract. All twenty-six supplied PHP file contents were compared with the checkout. Differences are formatting, equivalent imports, and a comment on the retained tenant-created pipeline. No blocking functional issue was identified. A targeted search found no remaining references to the superseded command/provider namespaces or moved root helper implementations.

**Implemented ownership and compatibility**

- `CreateLocalTenant` moved to Core's `Tenancy\Console\Commands` namespace with its algorithm and command interface preserved. Core declares it through `hasCommands()`. Both tenant migration execution and pending-migration health checks retain `TenantMigrationPaths::resolve()`. Its local/testing restriction, central entry requirement, advisory lock, provisioning phases, and cleanup remain in the command until Step 25 service extraction.
- The tenancy provider moved to Core in its existing bootstrap slot. Payload/processing guards, `JobAttempted` context cleanup, the tenant-created pipeline, and resource-sync listener retain their registrations and behavior. Core's existing request initialization and bootstrap recovery listeners keep their separate ownership.
- `LocalQueueProbe` moved into Core, while `App\Jobs\LocalQueueProbe` remains as an inheritance-only compatibility class. The Core test queue job also retains an inheritance-only `Tests\Support\QueueProbeJob` compatibility class. Constructors, serialized state, traits, handler behavior, and environment restrictions are preserved. Keep these old names available for pending, delayed, reserved, and retryable failed payloads until a separately reviewed retirement decision.
- Provisioning, tenant-fixture, queue-probe, and worker-job helpers moved into Core. `QueueProbe` deliberately dispatches the legacy test-job name, while the moved commit/rollback tests use the Core job name directly. The worker implementation moved into Core, and the root worker path is a thin wrapper. Root test setup and infrastructure phase orchestration import the moved helpers.
- Eight existing application test files moved into Core's provisioning, queues, and platform folders with their assertions preserved. Root environment Unit tests, Nginx tooling, safety bootstrap, and Compose entry points retain their established paths. Core helper and migration-scope consumers now resolve the moved implementations.

**Execution contracts and scheduler handoff:** The guide records central-entry provisioning, per-tenant migration eligibility, caller-context restoration, explicit central/tenant queue selection, Stancl payload tenant identity, and named-queue cleanup after success/failure. Central jobs dispatched from tenant context remain central. The future scheduling contract requires stable registration, explicit scope/tenant identity, eligibility and execution-time availability checks, overlap/retry policy, and cleanup after each tenant. Optional-module job and scheduling enforcement remain roadmap milestone 3 responsibilities.

**Verification and evidence limits:** The developer confirmed Step 23 was completed and all checks passed. Review independently confirmed PHP syntax for the twenty-six compared files and a clean whitespace check. Runtime tests were not rerun during this documentation update. Individual Artisan/focused/full-suite logs, measured test/assertion totals, skip counts, infrastructure cleanup output, and worker recreation observations were not supplied. Acceptance relies on the reviewed code and the developer's passing-check confirmation. Existing real-worker regressions exercise legacy-name test jobs and newly namespaced commit/rollback jobs. Step 24 still owns archived pre-move payload and explicit duplicate-registration coverage.

**Next at Step 23 completion (historical):** Step 24 — Test ownership and queued-job compatibility. Its coverage and acceptance are now recorded below.

### Step 24 — Test ownership and queued-job compatibility

**Type:** Tests for Step 23. **Prerequisite:** Step 23 implementation diff and immediate checks accepted.

**Status:** Completed on 2026-11-16 following code review and developer-confirmed passing checks. See the [completion record](#step-24-completion-record). Steps 23–24 and the first twelve implementation/testing pairs are complete.

**New or extended coverage:** Exercise existing command behavior and a real reused worker. Add a fixture representing a pre-move queued payload, verify it still executes safely, and retain worker failure/recovery tests. Run the full existing infrastructure regression before service extraction. Verify command/listener registration is not duplicated and document evidence for the existing central/tenant command and job contracts, including failure restoration. Do not claim these tests establish optional-plugin deactivation or tenant schedule eligibility.

**Completion evidence:** Test diff, focused execution results, and any specified process/browser evidence. Investigate failures in the preceding implementation before advancing; the pair is complete only after review and passing required checks.

### Step 24 completion record

**Completed:** 2026-11-16. **Pair status:** Steps 23–24 complete. Steps 01–24 and the first twelve implementation/testing pairs are complete overall. **Next:** Step 25 — Extract the shared provisioning service.

**Implementation instructions:** [Step 24 — Test ownership and queued-job compatibility](../../../implementations/step-2-core-foundation-and-access-management/step-24-test-ownership-and-queued-job-compatibility.md).

**Review:** The tracked worker-helper diff and new test/fixture files were reviewed against the guide and Step 24 contract. All eight PHP files were compared with the supplied contents. The only difference is equivalent class imports in the compatibility feature test. No blocking functional issue was identified. The generated JSON archive contains both historical class names and serialized command bodies, identifies revision `30b82110d11b4b39142716e5828bd55a7e85f713`, and has source hashes matching the frozen class files.

**Implemented coverage and fixture ownership**

- Two frozen job definitions preserve the pre-move `App\Jobs\LocalQueueProbe` and `Tests\Support\QueueProbeJob` implementations. A standalone capture utility serializes those definitions before application boot or compatibility-class loading. Tests read the saved archive and adapt only owned scalar resource IDs and execution controls before inserting its command body into a current Laravel envelope. These fixtures are reconstructed from pinned historical definitions with the installed serializer. They are separate from a queue dump captured during an earlier deployment.
- Four dataset cases exercise both historical job classes alongside new Core jobs on central and tenant queues. Each case processes five attempts in one reused worker, including an archived once-failing retry, an archived terminal failure, and healthy new work. The terminal fixture uses `maxTries=1` so the journal verifies its UUID/failure followed by the next healthy UUID/success. Existing failure tests retain three-attempt terminal retry coverage.
- Payload assertions verify old/new command names and explicit tenant identity. Central jobs dispatched from tenant context omit `tenant_id` and write only centrally. Tenant jobs write only to A or B as intended. Assertions check stored records, attempt counts, diagnostic values or tenant/database markers, the historical class in the terminal failed-job record, and an empty processed queue.
- `QueueProbe::work()` accepts an optional environment argument with the existing `testing` default. The child worker validates the isolated process/workspace through the unchanged safety bootstrap before selecting `testing` or `local` in its booted application. The local mode permits the existing local-only diagnostic handler to run against the isolated testing infrastructure. The journal records the selected environment and checks the existing database, domain, bootstrap, cache, filesystem, Redis, session, and authentication restoration baseline after each attempt.
- Two ownership cases check a single Core provisioning command declaration, the expected command class and required subdomain argument, single Core/tenancy provider instances, and single project-owned payload, processing, cleanup, and resource-sync listener registrations. Reflection is limited to these explicit registration contracts, including callbacks that idempotent behavior could otherwise conceal.
- Tests reuse owned tenant fixtures, private queues, existing probe resources, and bounded worker processes. Local diagnostic tables are uniquely named and removed in `finally`; queue/probe resources and tenant databases retain their existing cleanup owners. Existing provisioning, migration eligibility, missing/unresolvable-tenant, broken-credential, worker restart, and locale coverage remain part of the surrounding regression suite.

**Verification and evidence limits:** The developer confirmed Step 24 was completed and all checks passed. Review independently confirmed PHP syntax for all eight files, matching archive/source hashes, and a clean whitespace check. Runtime tests and fixture capture were not rerun during this documentation update. Individual focused/full-suite logs, measured test/assertion totals, skip counts, and infrastructure cleanup output were not supplied. Acceptance relies on the reviewed implementation and the developer's passing-check confirmation. Optional-plugin deactivation and schedule eligibility remain roadmap milestone 3 responsibilities.

### Step 25 — Extract the shared provisioning service

**Type:** Implementation. **Prerequisite:** Step 24 verified.

**Status:** Completed on 2026-11-16 following code review and developer-confirmed passing checks. See the [completion record](#step-25-completion-record). Dedicated Step 26 testing is complete; Steps 25–26 are a completed pair.

**Affected areas:** Core Tenancy service and the moved development/testing provisioning command.

**Work:** Extract the current algorithm without adding server selection: configuration/invariant validation, central lock, existing-tenant health check, database/restricted-role creation, permissions, pgvector, migrations, registry/domain registration, cleanup, and context restoration. Preserve the Step 17 resolver for both migration execution and pending health checks, including the Core-only pre-registration provisioning baseline; do not extract a second independent path list. Keep console input/output and environment guard in the command. Use an explicit result/error contract with no console dependency.

**Acceptance:** The command delegates; the service is callable directly in production or development context. The service rejects invalid input and noncentral entry context itself, and never relies on command validation for correctness.

**Immediate checks:** Run the existing focused checks for the affected areas and demonstrate the acceptance behavior. New coverage is delivered separately in Step 26.

### Step 25 completion record

**Completed:** 2026-11-16. **Pair status:** Steps 25–26 complete following Step 26 acceptance on 2026-11-16. Steps 01–26 and the first thirteen implementation/testing pairs are complete overall. See the [Step 26 completion record](#step-26-completion-record).

**Implementation instructions:** [Step 25 — Extract the shared provisioning service](../../../implementations/step-2-core-foundation-and-access-management/step-25-extract-the-shared-provisioning-service.md).

**Review:** Reviewed the tracked `CreateLocalTenant` diff and all three untracked service files against the current repository, the guide and the approved extraction scope. All four final file contents match the guide exactly. No blocking functional issue was identified. The unrelated `AGENTS.md` navigation changes were preserved. The existing codebase map already indexed the four files; its stale pre-review notes were removed, affected method summaries shortened, and the result class's readonly declaration recorded.

**Implemented behavior and ownership**

- `Tenancy\Services\TenantProvisioner::provision(string $label): TenantProvisioningResult` owns the existing algorithm. Every caller receives subdomain validation and central-entry validation before an accepted attempt. Rejected entry preserves the caller's context. The service has no environment restriction or console input/output dependency; callers remain responsible for authorization and orchestration.
- The immutable result exposes only `tenantId`, `database` and `created`; a healthy existing tenant returns `created=false`. `TenantProvisioningFailed` exposes a safe message, phase and optional cleanup warning without attaching raw database exceptions or credentials.
- Configuration validation, the central PostgreSQL advisory lock (`73401`, subdomain hash), existing-tenant health checks, restricted role/database creation, privileges, pgvector, tenant/domain registration, attempt-owned cleanup flags and central restoration retain their existing responsibilities. Nested `finally` blocks attempt administrator connection closure and lock release even if restoration throws. This is the extraction baseline; Steps 27–28 still own further retry/failure-contract refinements and dedicated coverage.
- Migration execution now uses a fresh Laravel database `Migrator` and cloned migration repository rather than invoking a console command. It creates missing tenant migration history and runs eligible tenant migrations with normal migration events/transactions, without an output object or shared migrator connection state. The same injected `TenantMigrationPaths` resolves both execution and pending health checks, including unsaved/pre-registry tenants. No independent path list, schema dump import or server selection was added.
- `CreateLocalTenant` delegates through method injection and retains `tenants:create-local {subdomain}`, its description, local/testing restriction, messages and success/failure exit codes. Core's existing single command declaration remains unchanged. No provider binding, dependency, autoload, listener, migration identity or test-discovery change was needed.

**Verification and evidence limits:** The developer declared Step 25 complete and confirmed all checks passed. This is developer-reported evidence for the guide's focused regressions, isolated direct-service acceptance check, formatting, full serial infrastructure regression and cleanup/restoration requirements; detailed logs, test/assertion totals, skips and individual cleanup observations were not supplied. The assistant independently compared all four files with the guide, reviewed the tracked diff and untracked additions, confirmed installed Laravel 13.30.1 and Stancl Tenancy 3.10.1, ran PHP syntax checks on the four files, and checked whitespace. The assistant did not rerun runtime tests, the temporary playground check, Pint or the infrastructure script. `playground.php` has no tracked diff. Dedicated permanent direct-service and command-delegation coverage was subsequently completed in [Step 26](#step-26-completion-record); no production deployment-readiness claim is made.

### Step 26 — Test service extraction and command delegation

**Type:** Tests for Step 25. **Prerequisite:** Its implementation diff and immediate checks accepted.

**Status:** Completed on 2026-11-16 following code review, assistant-observed focused checks and developer-confirmed complete checks. See the [completion record](#step-26-completion-record). Steps 25–26 and the first thirteen implementation/testing pairs are complete.

**New or extended coverage:** Create direct-service success, existing-healthy-tenant, invalid-input, and central-context tests using the isolated stack. Check database ownership, pgvector, migration state, and registry/domain results. Retain the shared path-set contract across direct-service and command entry points, using an additional eligible test directory where needed to detect a single-directory regression. Verify command output/exit behavior and rejection outside local/testing; prove the service itself has no environment restriction without touching production infrastructure.

**Completion evidence:** Test diff, focused execution results, and any specified process/browser evidence. Investigate failures in the preceding implementation before advancing; the pair is complete only after review and passing required checks.

### Step 26 completion record

**Completed:** 2026-11-16. **Pair status:** Steps 25–26 complete. Steps 01–26 and the first thirteen implementation/testing pairs are complete overall. **Follow-up:** Step 27 — Make provisioning retry and failure contracts explicit is now complete; see its [completion record](#step-27-completion-record). Step 28 dedicated testing is now complete; see its [completion record](#step-28-completion-record).

**Implementation instructions:** [Step 26 — Test service extraction and command delegation](../../../implementations/step-2-core-foundation-and-access-management/step-26-test-service-extraction-and-command-delegation.md).

**Review:** Reviewed all three untracked test additions and the tracked `CODEBASE_MAP.json` diff against the guide, current service/command contracts and existing test helpers. All three test files match the guide exactly. No blocking functional issue was identified. Existing application code, tests/helpers, discovery and infrastructure were unchanged. The map already contains accurate responsibility entries for the three tests; validation found unique relative file-path keys, existing file references and metadata-object values, so no further map edit was needed during completion review.

**Implemented coverage and ownership**

- `TenantProvisionerTest.php` supplies 23 cases. Direct service creation is exercised in local, testing and production application contexts against the isolated testing infrastructure. Assertions verify the exact safe result fields, tenant/domain registration, actual database/login, restricted ownership and privileges, absence of inherited roles/public grants, pgvector, migration history/data, central isolation, central restoration and advisory-lock release. Healthy reuse preserves data/history/resources. Invalid labels, initialized tenant entry, noncentral default entry and invalid configuration are rejected directly; rejection preserves resources/caller context, and configuration failure exposes a safe phase/message without an underlying exception.
- `CreateLocalTenantDelegationTest.php` supplies eight cases. Container-bound service mocks prove exactly-once delegation with unchanged input, created/existing messages in local/testing, service rejection and cleanup-warning rendering, and failure exit codes. Production and staging are rejected before service execution. Database/registry snapshots verify that the command boundary adds no independent provisioning side effects. Real integration remains covered by the other new files and existing provisioning regressions.
- `ProvisioningMigrationPathsTest.php` supplies four cases across direct-service and local-command entry points. An owned unsaved tenant is eligible for both Core and an additional test directory before registry writes. Assertions verify both migration histories and distinguishable stored data, exclude central/ineligible directories, and keep central tables untouched. Adding a pending migration only in the extra eligible directory makes either caller refuse the existing tenant without repair, new tables, changed history/data or resource changes.
- Tests reuse `ProvisioningProbe`, `TenantFixtures`, `TenantMigrationScopeProbe` and `TenantMigrationTestPaths`. Database/role cleanup ownership is reserved before direct creation. UUID hooks and application environment are restored in `finally`; nested cleanup removes reserved tenant resources before attempting migration-file/workspace and resolver cleanup. Root teardown remains idempotent. Environment variants change only the booted application's environment after the unchanged safety bootstrap; actual `APP_ENV` and PostgreSQL/Redis targets remain testing. No temporary playground, new dependency or production entry point was introduced.

**Observed verification:** During the preceding implementation turn, the assistant ran the three new files together in a fresh disposable Docker project: **35 passed, 684 assertions**, exit status zero with `--fail-on-skipped`. The combined provisioning directory, tenant migration scope, central migration compatibility and queue ownership regression run returned **120 passed, 2,109 assertions**, also with no skips. Pint, PHP syntax, whitespace and map validation passed. Both frozen queue fixture hashes remained unchanged. The assistant removed that project's containers, network and all four named test volumes after the passing checks. At completion review, file equality, all three PHP syntax checks, map validation and whitespace were checked again; runtime checks were not repeated because the files were unchanged.

**Developer-reported verification and limits:** The developer declared Step 26 complete and confirmed all checks passed, including the remaining complete serial suite/infrastructure verification requested after implementation. Detailed full-suite logs, totals, assertion counts and individual cleanup observations were not supplied; the assistant did not run that complete infrastructure script or full suite. The measured counts above apply only to the independently observed focused/combined runs. The pair is accepted on those observed results plus the developer's completion confirmation; later retry/failure refinements and multi-server behavior remain pending in their own steps.

### Step 27 — Make provisioning retry and failure contracts explicit

**Type:** Implementation. **Prerequisite:** Step 26 verified.

**Status:** Completed on 2026-11-18 following diff review and developer-confirmed passing checks. See the [completion record](#step-27-completion-record). Dedicated Step 28 testing is complete; Steps 27–28 are the fourteenth completed pair.

**Affected areas:** Core provisioning result/error handling and the extracted lock/cleanup boundaries.

**Work:** Keep the established safe behavior; make resource ownership and failure phases explicit enough for callers to handle. Ensure each invocation clears attempt state, releases locks/connections, and restores central context. Define same-request retries versus conflicting existing registrations. Correct any extraction defects without inventing an orchestration system.

**Acceptance:** Retries are safe, concurrent calls cannot duplicate one tenant, and failures never delete resources predating the attempt. Returned errors identify phase without exposing credentials.

**Immediate checks:** Run the existing focused checks for the affected areas and demonstrate the acceptance behavior. New coverage is delivered separately in Step 28.

### Step 27 completion record

**Completed:** 2026-11-18. **Pair status:** Steps 27–28 complete following Step 28 acceptance on 2026-11-18. Steps 01–28 and the first fourteen implementation/testing pairs are complete overall. See the [Step 28 completion record](#step-28-completion-record).

**Implementation instructions:** [Step 27 — Make provisioning retry and failure contracts explicit](../../../implementations/step-2-core-foundation-and-access-management/step-27-make-provisioning-retry-and-failure-contracts-explicit.md).

**Review:** Reviewed the tracked `TenantProvisioner.php` and `CODEBASE_MAP.json` diffs, and checked the working tree for untracked additions; none were present. The service's executable tokens match the guide after excluding comments and whitespace. The applied file adds expanded method-contract documentation and formatting differences. No blocking functional issue was identified. The map accurately adds the three attempt-state properties and three teardown/warning methods; no further map edit was required. Command, result/error contracts, migration resolver, tests, dependencies, discovery and infrastructure remain unchanged by this step.

**Implemented behavior and boundaries**

- Every accepted invocation resets attempt state. Same-instance reentry and calls inside an existing central transaction are rejected before mutation; rejected input/noncentral entry continues to preserve caller context. Separate instances must not overlap within the same application's shared tenancy state.
- The validated label remains the entire request identity. Healthy same-label retries return the existing identity with `created=false` without repair. Conflicting resource names and unhealthy registrations are refused unchanged. The existing PostgreSQL advisory-lock namespace `73401` continues to serialize competing processes for one label.
- Explicit lock, administrator-connection and resource-preparation phases supplement the existing creation/migration/registration phases. Independent final teardown attempts central restoration, tenant-administrator closure, failed-attempt resource cleanup, administrator closure and label unlock. A teardown failure does not skip subsequent boundaries or overwrite the original operation phase; a teardown-only failure is reported using its own phase.
- Ownership flags are set only after successful CREATE statements. Cleanup removes only attempt-created unregistered resources, database before login, and retains the login if dropping its database fails. Warnings identify only remaining attempt-owned names, without raw errors or credentials.
- Once registration has been attempted, cleanup checks the retained central PDO outside a transaction for any registry reference to the attempt's tenant ID, database or login. Committed references preserve resources, including when a callback throws after commit. An unavailable or uncertain registry outcome also preserves resources and emits an inspection warning; a confirmed ordinary rollback permits cleanup.
- Tenant migration and health-check failures retain their original error when inner restoration also fails; final teardown retries restoration. Nested cleanup attempts connection purges, restores the central default, clears administrator references and attempts unlock even after other errors. Unlock failure attempts central disconnection and clears the retained lock reference.

**Observed verification at completion review:** PHP syntax, whitespace and map validation passed. Map checks verified unique repository-relative existing-file keys, metadata-object values, and provisioner property/method coverage against source. Executable-code comparison against the guide passed. Frozen historical queue fixture hashes remain `a51f9d47431bf32007557d7e5e21919845714f3bb3a450dc431ccee5c611173f` and `fd189756199b60f8f7859e982935ee09a8f822da96c0f33635a8df8a53b7a7e7`. Application code was not edited and runtime checks were not repeated during this review.

**Developer-reported verification and limits:** The developer declared Step 27 complete and confirmed all checks passed. This confirmation is accepted for the guide's focused/combined regressions, temporary isolated acceptance checks, formatting, complete serial infrastructure/full-suite verification and cleanup. Detailed logs, test/assertion totals, skips, playground output and individual cleanup results were not supplied or independently observed during completion review. No new measured runtime totals are claimed. Permanent expanded retry/concurrency/failure-cleanup coverage is now accepted in Step 28; see its [completion record](#step-28-completion-record).

**Recovery limits:** This service provides best-effort recovery, not orchestration or recovery after process death. Lost CREATE acknowledgements can leave resources that are not adopted or swept on a later call. Persistent restoration/network failures and externally retained PDO references can prevent immediate full recovery; warnings require inspection before retrying. Existing-registration reuse does not authorize the caller. Server selection and production entry-point authorization remain in their scheduled later work.

### Step 28 — Test provisioning retries, concurrency, and cleanup

**Type:** Tests for Step 27. **Prerequisite:** Its implementation diff and immediate checks accepted.

**Status:** Completed on 2026-11-18 following diff review and developer-confirmed passing checks. See the [completion record](#step-28-completion-record). Steps 27–28 and the first fourteen implementation/testing pairs are complete.

**New or extended coverage:** Extend failure injection at role/database creation, extension/migration execution, and registration. Run coordinated concurrent real processes against the same tenant identity. Assert one valid outcome, safe retry, preservation of existing resources, absence of attempt-owned leftovers, lock release, and central restoration after every path.

**Completion evidence:** Test diff, focused execution results, and any specified process/browser evidence. Investigate failures in the preceding implementation before advancing; the pair is complete only after review and passing required checks.

### Step 28 completion record

**Completed:** 2026-11-18. **Pair status:** Steps 27–28 complete. Steps 01–28 and the first fourteen implementation/testing pairs are complete overall. **Follow-up:** Step 29 — Define configured database servers is now complete; see its [completion record](#step-29-completion-record). Step 30 dedicated testing is now complete; see its [completion record](#step-30-completion-record).

**Implementation instructions:** [Step 28 — Test provisioning retries, concurrency, and cleanup](../../../implementations/step-2-core-foundation-and-access-management/step-28-test-provisioning-retries-concurrency-and-cleanup.md).

**Review:** Reviewed all four untracked additions and the tracked `CODEBASE_MAP.json` diff. The three Pest files match the guide exactly. The subprocess fixture differs only by bootstrapping `Illuminate\Contracts\Console\Kernel` instead of the HTTP kernel; this is appropriate for its CLI entry point and retains direct service invocation without calling the provisioning command. No blocking issue was identified. Application code, existing tests/helpers, discovery, dependencies and infrastructure are unchanged. The map correctly adds the four new responsibilities and the previously missing existing `ProvisioningProbe` responsibility/public API; no further map edit was needed during completion review.

**Implemented coverage and isolation**

- `ProvisioningRetryTest.php` supplies seven dataset-expanded cases. A five-phase matrix covers predating role/database conflicts, extension failure after SQL executes, a real throwing migration and rolled-back domain registration. The same service instance then creates and reuses a healthy tenant with the same reserved UUID, preserving existing tenant data, migration history and resources. Additional cases reject outer central transactions without changing their PDO/transaction state, and reject same-instance reentry without resetting or disturbing the active attempt.
- `ProvisioningRecoveryTest.php` supplies seven cases. Post-commit callback failure and loss of the attempt's own central backend preserve committed resources and reconcile on the next same-label call. Combined migration/restoration failure retains the original phase while final teardown retries restoration. Final restoration and unlock failures report their teardown phases without deleting registered resources. An active database session blocks database cleanup and preserves its login; a later attempt does not sweep leftovers, and a subsequent configuration failure proves warning state reset. A role dependency in a surviving tenant database blocks only login cleanup after successful database removal; warnings identify only the remaining owned login and surviving data is preserved.
- `ProvisioningServiceConcurrencyTest.php` coordinates two real direct-service subprocesses behind a parent-held label lock. PostgreSQL must report both waiting backends before release. Assertions require one created and one reused result with one identity, one central tenant/domain registration, one database/login pair, eligible migration data/history, restored child context and closed provisioning connections. A later direct retry is read-only, and cleanup returns the resource/registry snapshot to its baseline.
- `Fixtures/Tenancy/provision-service.php` runs the unchanged test safety bootstrap before application boot, validates the isolated context and reserved UUID, calls the actual service and emits only safe JSON result/context information. It restores its UUID hook. The parent reserves both child identities before process launch and owns cleanup even for partial failures; it stops children before cleaning resources and removes the owned migration fixture in nested teardown.
- The 15 new cases retain serial isolated PostgreSQL/Redis execution. Failure listeners use test-local flags disabled before teardown. UUID hooks, configuration, held connections, resource dependencies and temporary migration files are restored or removed through cleanup paths. The backend-loss case identifies its own connection PID and checks `crownfalcon_test` before termination; it does not stop the database service. Existing command concurrency/failure and shared migration-path checks remain in place.

**Observed verification at completion review:** All four new PHP files passed syntax checks, as did the existing provisioning failure and migration-path test files checked alongside them. Whitespace and map validation passed. Map validation checked unique repository-relative existing-file keys, metadata-object values and the existing Probe's indexed method coverage against source. Guide comparisons confirmed the three exact test-file matches and the single fixture import adaptation. Both frozen queue fixture SHA-256 values remain unchanged: `a51f9d47431bf32007557d7e5e21919845714f3bb3a450dc431ccee5c611173f` and `fd189756199b60f8f7859e982935ee09a8f822da96c0f33635a8df8a53b7a7e7`. No application/test files were edited during review, and runtime checks were not repeated.

**Developer-reported verification and limits:** The developer declared Step 28 complete and confirmed all checks passed. Acceptance uses that confirmation for the guide's per-file/combined regressions, formatter, full serial infrastructure/full-suite verification and cleanup. Detailed logs, measured test/assertion totals, skips, child-process output and individual cleanup results were not supplied or independently observed during this review. The 15-case count describes the source's dataset-expanded coverage, not an independently measured passing run. Process death, every network acknowledgement loss and overlapping tenancy within one application process remain outside these representative tests; the Step 27 recovery limits still apply. Server configuration and multi-server behavior remain future work.

### Step 29 — Define configured database servers

**Type:** Implementation. **Prerequisite:** Step 28 verified.

**Status:** Completed on 2026-11-18 following diff review and developer-confirmed passing checks. See the [completion record](#step-29-completion-record). Dedicated Step 30 testing is complete; Steps 29–30 are the fifteenth completed pair.

**Affected areas:** Database/tenancy configuration and a Core server resolver; environment examples when later implementing this step.

**Work:** Define stable server IDs with explicit connection parameters and separately supplied administrator credentials. Designate the current server as the compatibility default. Resolve only configured IDs, validate required fields, and prevent connection URL overrides from silently defeating placement. Keep secrets outside public tenant attributes, logs, and errors.

**Acceptance:** The resolver returns one unambiguous configured server or a controlled configuration error. Restricted tenant runtime credentials remain separate from provisioning credentials.

**Immediate checks:** Run the existing focused checks for the affected areas and demonstrate the acceptance behavior. New coverage is delivered separately in Step 30.

### Step 29 completion record

**Completed:** 2026-11-18. **Pair status:** Steps 29–30 complete following Step 30 acceptance on 2026-11-18. Steps 01–30 and the first fifteen implementation/testing pairs are complete overall. See the [Step 30 completion record](#step-30-completion-record).

**Implementation instructions:** [Step 29 — Define configured database servers](../../../implementations/step-2-core-foundation-and-access-management/step-29-define-configured-database-servers.md).

**Review:** Reviewed the tracked `.env.example` and `CODEBASE_MAP.json` diffs plus both untracked implementation additions. The configuration and resolver executable tokens match the guide; the resolver adds explanatory inline comments. `.env.example` matches the guide exactly. No blocking functional issue was identified. The map correctly indexes both new files and the environment example, including the resolver's six methods; no additional map edit was required. Existing application/provider wiring, database/tenancy connections, provisioning code, tenant models, tests, dependencies and infrastructure remain unchanged.

**Implemented configuration and resolution**

- `config/tenant_servers.php` defines stable server IDs and an environment-configured default, initially `primary`. The compatibility server uses existing `DB_HOST`, `DB_PORT`, `DB_SSLMODE` and `POSTGRES_PASSWORD` inputs. Optional primary administrator database/login/password overrides are separate from tenant runtime credentials. `.env.example` documents their precedence and leaves those overrides commented so an unset password override uses the existing administrator input; an explicitly empty override fails validation.
- Core's stateless `TenantDatabaseServerResolver::resolve(?string $serverId = null): array` reads loaded configuration on each invocation. Null selects the configured default; explicit unknown, empty or malformed IDs do not fall back. Every resolution validates the nonempty registry, default membership, stable identifiers and all configured definitions, including inactive ones.
- Definitions accept exactly one PostgreSQL endpoint with a valid hostname/IP and port, UTF-8, public schema, a supported SSL mode and separate administrator database/login/password. Missing/unknown keys, invalid values and URL overrides on registry or legacy central/provisioning connections are rejected. Unsupported routing/options cannot silently override placement.
- The internal result contains `id`, a credential-free tenant `connection` template, and a separate full `administrator` connection array. The template omits database, username and password; later consumers must supply the tenant's restricted credentials. Administrator-containing configuration is never public output or tenant metadata. Controlled errors use fixed messages, no raw previous exception and sensitive-argument redaction.
- The resolver does not open connections, mutate configuration/context, assign tenants or cache resolution results. It is not yet wired into provisioning or runtime tenancy, and resolution is not an automatic boot requirement. This step therefore establishes configuration intent without claiming multi-server operation, backfill, failover or relocation. Permanent resolver/cache tests are now accepted in Step 30; persisted assignments and later integration remain in their approved steps.

**Observed verification at completion review:** Both new PHP files passed syntax checks. Executable-token comparison against the guide and exact environment-example comparison passed. Whitespace and map validation passed; map checks verified unique repository-relative existing-file keys, metadata-object values and resolver method coverage against source. Frozen queue fixture SHA-256 values remain unchanged: `a51f9d47431bf32007557d7e5e21919845714f3bb3a450dc431ccee5c611173f` and `fd189756199b60f8f7859e982935ee09a8f822da96c0f33635a8df8a53b7a7e7`. No application files were edited and runtime checks were not repeated during review.

**Developer-reported verification and limits:** The developer declared Step 29 complete and confirmed all checks passed. Acceptance uses that confirmation for the guide's uncached/cached isolated playground acceptance checks, formatter, focused/combined regressions, complete serial infrastructure/full-suite verification and cleanup/playground restoration. Detailed logs, test/assertion totals, skips, cache-mode output and individual cleanup results were not supplied or independently observed during this review. No new measured runtime totals are claimed. Configuration-cache files and resolver results contain administrator credentials and must not be logged/shared. Connectivity to a second server and tenant placement are not outcomes of this step.

### Step 30 — Test server configuration resolution

**Type:** Tests for Step 29. **Prerequisite:** Its implementation diff and immediate checks accepted.

**Status:** Completed on 2026-11-18 following implementation, review and assistant-observed passing checks. See the [completion record](#step-30-completion-record). Steps 29–30 and the first fifteen implementation/testing pairs are complete.

**New or extended coverage:** Create tests for known/default IDs, unknown IDs, missing required configuration, and conflicting connection settings. Assert no attempted fallback and no secret disclosure. Exercise cached configuration behavior using the established configuration contract tests.

**Completion evidence:** Test diff, focused execution results, and any specified process/browser evidence. Investigate failures in the preceding implementation before advancing; the pair is complete only after review and passing required checks.

### Step 30 completion record

**Completed:** 2026-11-18. **Pair status:** Steps 29–30 complete. Steps 01–30 and the first fifteen implementation/testing pairs are complete overall. **Follow-on:** Step 31 — Persist tenant server assignments was completed on 2026-11-22; see its [completion record](#step-31-completion-record). Step 32 — Test placement migration and invariants was completed on 2026-11-22; see its [completion record](#step-32-completion-record). Step 33 was completed on 2026-11-23. See its [completion record](#step-33-completion-record).

**Implementation instructions:** [Step 30 — Test server configuration resolution](../../../implementations/step-2-core-foundation-and-access-management/step-30-test-server-configuration-resolution.md).

**Applied files and review:** At the developer's explicit request, the assistant applied `TenantDatabaseServerResolverTest.php`, `TenantDatabaseServerConfigurationCacheTest.php` and `Fixtures/Tenancy/resolve-server.php`, and added their three responsibility entries to `CODEBASE_MAP.json`. Test skeletons were generated with Artisan and moved into Core. All three files match the guide's executable code; Pint added one blank line in the cache test. No blocking issue was identified. Existing application/configuration code, tests/helpers, providers, dependencies, discovery and infrastructure were unchanged. Completion review rechecked executable equivalence, map validity and frozen fixture hashes; no further map edit was required.

**Implemented coverage and isolation**

- `TenantDatabaseServerResolverTest.php` supplies 93 dataset-expanded cases. Tests assert exact default/explicit resolution, the complete separated tenant-template/administrator result, strict unknown/malformed-ID rejection without fallback, and current loaded configuration across successful and rejected calls on one instance. The invalid-definition matrix covers registry/default shape and membership, identifiers, required/unknown keys, endpoints, PostgreSQL driver, ports, schema/charset/SSL, administrator values, inactive definitions and routing conflicts. Positive endpoint cases include IPv4, IPv6, hostnames, supported SSL modes and preserved meaningful password spaces.
- Resolver checks preserve loaded configuration, central context and the connection-manager registry, and require no SQL through Laravel during successful resolution. Legacy central/provisioning URL overrides are rejected. Secret-safety cases enable argument-bearing exception traces, exercise password/definition/key/request failures, assert fixed safe messages and no previous exception, and check serialized trace arguments for synthetic secret disclosure. The original PHP INI setting is restored in `finally`.
- `TenantDatabaseServerConfigurationCacheTest.php` supplies one fresh-process lifecycle case. It checks uncached resolution, builds Laravel's actual configuration cache in an owned private `/work/step30-.../config.php`, then verifies cached values remain authoritative despite changed environment values. Cached unknown-ID and invalid-definition errors remain safe and do not fall back. Removing the cache restores environment-driven behavior. An empty password override is rejected; unset overrides use the legacy administrator input. The parent's environment, configuration and connections remain unchanged.
- The permanent `resolve-server.php` fixture runs the unchanged safety bootstrap, confines its custom cache path, checks the loaded isolated database targets after boot and emits only safe identity/endpoint/error fields and credential-comparison booleans. It does not expose connection arrays, passwords or cached PHP. Processes use bounded timeouts and are stopped on exceptional exit; owned cache files/directories are removed in `finally`. No temporary playground, actual tenant creation or second-server connectivity is introduced by these new tests.

**Assistant-observed verification:** Installed versions were confirmed as Laravel **13.30.1**, Pest **5.1.3**, Symfony Process **8.1.6** and Pint **1.30.5**. The asset build, Pint, PHP syntax, whitespace and map validation passed. Map checks verified unique repository-relative existing-file keys and metadata-object values. Frozen queue fixture SHA-256 values remained unchanged: `a51f9d47431bf32007557d7e5e21919845714f3bb3a450dc431ccee5c611173f` and `fd189756199b60f8f7859e982935ee09a8f822da96c0f33635a8df8a53b7a7e7`.

- Focused resolver file: **93 passed, 1,621 assertions**. Focused cache file: **1 passed, 39 assertions**. Combined new coverage: **94 passed, 1,660 assertions**.
- Combined configuration contract/new resolver-cache files, provisioning directory, tenant migration scope, central migration compatibility and queue ownership: **230 passed, 4,250 assertions**.
- Complete serial infrastructure/regression command, `bash tests/Support/check-infrastructure.sh --skip-build`: **418 passed, 9,660 assertions**. All test runs exited zero with `--fail-on-skipped`; no skips were reported.
- Infrastructure checks independently passed automatic central migration/manual seeding, tenant/database/Redis/private-file and pending-job setup, worker container replacement, persistence across recreation, resumed job execution in owning contexts, and initialization-failure prevention of PHP-FPM readiness.
- Both disposable test projects were cleaned. A final Docker label check confirmed no remaining containers, volumes or networks for either project; the cache test also verified removal of its owned directory. The original playground remained untouched.

**Acceptance and limits:** The developer requested completion after these observed checks. Runtime tests were not repeated during the documentation-only completion turn because the applied executable files remain unchanged. This pair proves configuration resolution/cache/error contracts, not tenant server assignment, runtime routing, multi-server connectivity, relocation or failover. Those capabilities remain in their scheduled later steps.

### Step 31 — Persist tenant server assignments

**Type:** Implementation. **Prerequisite:** Step 30 verified.

**Status:** Completed on 2026-11-22 following review of the applied tracked and untracked files and assistant-observed passing checks. See the [completion record](#step-31-completion-record). Dedicated Step 32 testing remains unstarted; Steps 31–32 are not yet a completed pair.

**Affected areas:** Core central tenant-registry migration, Tenant model, and placement validation.

**Work:** Add explicit server assignment centrally. Backfill existing tenants to their current server without recreating databases or changing credentials. Make new placement required through the provisioning contract; prevent ordinary updates from pretending to relocate a provisioned tenant. Define controlled errors for removed/unconfigured assignments.

**Acceptance:** Existing tenant IDs, databases, and contents remain unchanged; every provisioned tenant has a resolvable stable server assignment.

**Immediate checks:** Run the existing focused checks for the affected areas and demonstrate the acceptance behavior. New coverage is delivered separately in Step 32.

### Step 31 completion record

**Completed:** 2026-11-22. **Pair status:** Steps 31–32 complete following Step 32 acceptance on 2026-11-22. Steps 01–32 and the first sixteen implementation/testing pairs are complete.

**Implementation instructions:** [Step 31 — Persist tenant server assignments](../../../implementations/step-2-core-foundation-and-access-management/step-31-persist-tenant-server-assignments.md). The developer explicitly authorized direct implementation and checks. The applied six PHP files match the guide apart from Pint formatting; this completion records applied behavior, not merely generated instructions.

**Applied behavior and review:**

- Added the Core central migration `2026_11_22_000031_add_server_assignment_to_tenants_table.php`. It validates the historical `primary` endpoint, backfills only the new `tenants.server_id` column, then requires a non-null valid ID with no default. A PostgreSQL trigger rejects reassignment, including bulk/quiet updates. Existing historical migrations remain unchanged; rollback removes placement metadata and is destructive to that metadata.
- Added `TenantServerAssignment` for explicit assignment validation without fallback and compatibility checks against the legacy central/provisioning endpoints. Backfill deliberately uses the stable historical ID `primary`, independently of the mutable configured default; configuration agreement does not verify DNS identity or relocate databases.
- Updated the Core Tenant model to keep `server_id` as a real central column outside Stancl's `tenancy_db_*` connection-option prefix, require configured assignments on ordinary saves, reject reassignment and validate stored placement before returning runtime database configuration. Configured non-primary placements are refused until later routing work can honor them; restricted tenant credentials remain separate from administrator credentials.
- Updated `TenantProvisioner` to validate and stamp explicit historical placement before creating resources, while preserving `provision(string $label)`, the command contract, label lock, retry/cleanup ownership and shared migration-path behavior. No server-selection parameter or new routing is introduced.
- Updated `ProvisioningProbe` candidates to carry explicit primary placement and the existing central migration subprocess fixture to distinguish historical migrations from the intentional new migration/column. Historical preservation and repeat-run comparisons remain enforced. These compatibility adjustments keep existing regressions runnable; they do not replace Step 32's dedicated coverage.
- Updated affected map responsibilities and declarations and added the new migration/assignment entries plus the previously missing central migration helper entries. Review found no blocking scope or map discrepancy for this step. Dependencies, configuration, infrastructure and frozen fixtures remain unchanged.

**Assistant-observed verification:**

- The temporary isolated root-playground acceptance check passed explicit placement, deterministic primary backfill despite a changed configured default, repeat migration, missing assignment rejection, model/bulk reassignment rejection, ordinary same-placement updates, removed-definition failure without fallback and healthy same-label retry. The real tenant retained its ID, stored credentials, timestamps/domain records, database/login identities, migration history and marker contents through the metadata upgrade.
- Central migration compatibility plus provisioning regressions: **109 passed, 2,076 assertions**. Remaining focused configuration, resolver/cache, tenant migration-scope and queue-ownership regressions: **121 passed, 2,176 assertions**. Total: **230 passed, 4,252 assertions**, without skips; both runs exited zero with `--fail-on-skipped`.
- Complete serial regression/infrastructure command, `bash tests/Support/check-infrastructure.sh --skip-build`: **418 passed, 9,660 assertions**, without skips, exit zero. Infrastructure checks passed fresh setup, persistence, container/worker replacement, resumed owning contexts and initialization-failure prevention of PHP-FPM readiness.
- Asset build, Pint, six-file PHP syntax, whitespace and map JSON/unique relative paths/existing references/metadata validation passed. Frozen queue fixture hashes remained unchanged. The first asset build could not reach Bunny fonts under restricted network access; the approved retry succeeded without dependency changes. Docker Desktop was started for the isolated checks; no approval rejection occurred.
- The original playground was restored byte-for-byte. Both unique disposable test projects were cleaned; final Docker label checks found no remaining containers, volumes or networks. Development data was untouched. Temporary check scripts/backups were removed; local `/tmp/crownfalcon-step31-focused.log` and `/tmp/crownfalcon-step31-full-check.log` are supporting output, not durable repository artifacts.

**Acceptance and limits:** This documentation sync rechecked the current applied files, diff and retained verification output; executable files are unchanged, so runtime tests were not repeated. Step 31 is accepted; its dedicated Step 32 tests are now accepted as recorded below, closing the sixteenth pair. Step 33 later established the [two-server test environment](#step-33-completion-record). Selected-server provisioning, runtime and maintenance routing, relocation and failover remain outside the placement persistence step. No production/development migration was run as part of these isolated checks.

### Step 32 — Test placement migration and invariants

**Type:** Tests for Step 31. **Prerequisite:** Its implementation diff and immediate checks accepted.

**Status:** Completed on 2026-11-22 following review of both applied test files and map entries, with assistant-observed passing focused, combined and complete serial checks. See the [completion record](#step-32-completion-record). Steps 31–32 form the sixteenth completed pair.

**New or extended coverage:** Create an upgrade fixture with existing tenant records/data. Assert deterministic backfill and repeat migration safety. Test new assignment validation, rejected reassignment without a relocation workflow, and controlled behavior for an unconfigured stored ID.

**Completion evidence:** Test diff, focused execution results, and any specified process/browser evidence. Investigate failures in the preceding implementation before advancing; the pair is complete only after review and passing required checks.

### Step 32 completion record

**Completed:** 2026-11-22. **Pair status:** Steps 31–32 complete. Steps 01–32 and the first sixteen implementation/testing pairs are complete. **Follow-on:** Step 33 was completed on 2026-11-23. See its [completion record](#step-33-completion-record).

**Implementation instructions:** [Step 32 — Test placement migration and invariants](../../../implementations/step-2-core-foundation-and-access-management/step-32-test-placement-migration-and-invariants.md). The developer explicitly requested direct implementation and checks. Both new test files exactly match the guide. Review of tracked and untracked changes found no blocking scope or relevant map discrepancy.

**Applied coverage:**

- `plugins/islamdev/core/tests/Feature/Tenancy/Platform/TenantServerAssignmentTest.php`: explicit assignment validation without default substitution or side effects; legacy endpoint/template compatibility and port normalization; same-instance configuration repair; sensitive endpoint arguments redacted from traces; required new assignments and physical central-column persistence; explicit primary provisioning despite a changed default; healthy retry; rejected model, quiet, Eloquent-bulk and query-builder reassignment; unchanged-placement updates; removed-definition recovery and unsupported-routing rejection without tenant SQL; safe provisioning configuration failure before resource creation.
- `plugins/islamdev/core/tests/Feature/Tenancy/Platform/TenantServerAssignmentMigrationTest.php`: real two-tenant upgrade fixture with deterministic primary backfill; preservation of central tenant/domain fields including credentials, independent database/login identities, migration history and tenant marker contents; fresh restricted-login access; repeat migration safety; rejected configuration preserving historical metadata; injected late-statement failure rolling back partial schema/backfill and permitting retry; required, well-formed raw insert assignments without an implicit default.
- Upgrade checks reconstruct only pre-Step-31 central metadata inside an owned outer PostgreSQL transaction and run the real migrator. `finally` restores the original schema/history before inherited fixture cleanup. Failed SQL checks use transaction-owned rollback; configuration and trace INI settings are restored. Registry fingerprints avoid credential dumps. No playground or new subprocess fixture was needed.
- Added two responsibility entries to `CODEBASE_MAP.json`, preserving all existing entries. No application code, existing tests/helpers, migrations, configuration, dependencies, infrastructure, discovery or frozen fixture bytes changed. The synthetic `secondary` alias is configuration-only and uses the same isolated endpoint; it does not establish two-server integration.

**Assistant-observed verification:**

- Assignment file: **42 passed, 635 assertions**. Migration file: **12 passed, 265 assertions**. New coverage total: **54 passed, 900 assertions**.
- Combined configuration, resolver/cache, new placement, provisioning, central migration compatibility, tenant migration-scope and queue-ownership regressions: **284 passed, 5,150 assertions**.
- Complete serial regression/infrastructure command, `bash tests/Support/check-infrastructure.sh --skip-build`: **472 passed, 10,560 assertions**. All test runs exited zero with `--fail-on-skipped`, without skips. Fresh setup, persistence, worker/container replacement, resumed owning contexts and initialization-failure prevention of PHP-FPM readiness passed.
- Asset build, Pint, both PHP syntax checks, whitespace and map validation passed. All pre-existing map metadata was preserved. Frozen queue fixture hashes remained unchanged. The initial asset build could not fetch configured Bunny fonts under restricted network access; the approved retry succeeded without dependency changes.
- Both disposable projects were fully removed; final Docker label checks found no remaining containers, volumes or networks. The playground remained byte-for-byte unchanged, development data was untouched and temporary runner files were removed. Supporting local output remains in `/tmp/crownfalcon-step32-focused.log` and `/tmp/crownfalcon-step32-full-check.log`; these are not durable repository artifacts.

**Acceptance and limits:** This documentation sync rechecked current files against the guide, map changes and retained output. Executable files are unchanged, so runtime tests were not repeated. The implementation/testing pair is accepted complete. The [Step 33 completion record](#step-33-completion-record) documents the subsequent two-server work. Step 32 verified placement metadata and invariants against a single PostgreSQL instance.

### Step 33 — Prepare the two-server integration environment

**Type:** Implementation. **Prerequisite:** Step 32 verified.

**Status:** Completed on 2026-11-23 following applied diff review and assistant-observed passing checks. See the [completion record](#step-33-completion-record).

**Affected areas:** Existing testing Compose configuration, isolated storage, health checks, and Core test fixtures.

**Work:** Add a second independent PostgreSQL instance with its own data storage and administrator configuration. Keep the central database on its existing server. Make both instances reachable by testing application and workers; extend fixture cleanup to identify its exact server. Do not add a second competing testing stack.

**Acceptance:** Both instances are independently identifiable and ready; testing data is isolated from development, and stopping one instance leaves the other available.

**Immediate checks:** Run the existing focused checks for the affected areas and demonstrate the acceptance behavior. New coverage is delivered separately in Step 34.

### Step 33 completion record

**Completed:** 2026-11-23. **Pair status:** Steps 33–34 are complete. The [Step 34 completion record](#step-34-completion-record) records the seventeenth completed pair.

**Implementation instructions:** [Step 33 — Prepare the two-server integration environment](../../../implementations/step-2-core-foundation-and-access-management/step-33-prepare-the-two-server-integration-environment.md). The developer authorized direct implementation and verification. The Compose file, test bootstrap, and tenant fixture helper match the guide. The existing Compose parity test also needed its expected service list updated. Review covered the tracked changes, untracked guide, and affected map entries.

**Applied changes:**

- The existing test Compose stack gained a secondary PostgreSQL cluster with a separate named volume, administrator account and TCP SQL health check. The central database stays on the primary cluster. The app waits for both clusters to be healthy. The test bootstrap checks the secondary connection settings shared by the app, workers and test runner.
- Tenant fixtures record the assigned server and PostgreSQL system identifier. Cleanup verifies the cluster identity before dropping fixture resources, then deletes the central tenant row only for the recorded server assignment.
- The Compose parity test includes the secondary service in its inventory. The checks for shared runtime settings and unpublished ports still apply. The codebase map records the three infrastructure and fixture changes.

**Assistant-observed verification:**

- The app and both workers reached two distinct PostgreSQL clusters on separate project volumes. The central database existed only on the primary. The internal network and unpublished database ports were verified. Each cluster stayed available while the other was stopped, and both retained their system identifiers after restart.
- Focused provisioning and platform checks passed **258 tests with 4,695 assertions**. The first full run found one failure in the existing Compose parity test's service inventory. After the assertion update, `bash tests/Support/check-infrastructure.sh --skip-build` passed **472 tests with 10,560 assertions**, including fresh setup, persistence, worker and container replacement, resumed tenant and platform contexts, and prevention of PHP-FPM readiness after failed initialization. Both passing runs used `--fail-on-skipped` and reported zero skips.
- Compose configuration validation, PHP syntax, Pint, whitespace, and codebase map validation passed. The original playground was restored byte-for-byte, frozen queue fixtures retained their hashes, and Docker label checks confirmed that all three disposable projects had no remaining containers, volumes, or networks. Development data was untouched.

Step 34 verified cross-server fixture ownership and missing-server readiness. Selected-server provisioning and runtime routing remain scheduled for later steps. This documentation sync reviewed the applied files and existing check output.

### Step 34 — Test two-server fixture safety

**Type:** Tests for Step 33. **Prerequisite:** Its implementation diff and immediate checks accepted.

**Status:** Completed on 2026-11-23. See the [completion record](#step-34-completion-record).

**New or extended coverage:** Create fixture-level integration checks that connect to both real instances, establish distinct server identities/storage, and verify cleanup affects only owned databases/roles on the selected instance. Confirm missing-server readiness fails clearly rather than silently skipping coverage.

**Completion evidence:** Test diff, focused execution results, and any specified process/browser evidence. Investigate failures in the preceding implementation before advancing; the pair is complete only after review and passing required checks.

### Step 34 completion record

**Completed:** 2026-11-23. **Pair status:** Steps 33–34 complete. Steps 01–34 and the first seventeen implementation/testing pairs are complete. **Next:** [Step 35 — Provision on the assigned database server](#step-35--provision-on-the-assigned-database-server) is unstarted.

**Implementation instructions:** [Step 34 — Test two-server fixture safety](../../../implementations/step-2-core-foundation-and-access-management/step-34-test-two-server-fixture-safety.md). The developer authorized direct implementation and verification. The applied test file matches the guide. The map adds its responsibility and helper signatures, preserving existing entries.

**Applied coverage:**

- `plugins/islamdev/core/tests/Feature/Tenancy/Platform/TwoServerFixtureSafetyTest.php` verifies distinct PostgreSQL system identifiers and administrator identities, with the central database and restricted app role present only on the primary cluster.
- Both assignment cases exercise the real fixture helper. Cleanup removes the registered database, role, central tenant row and domain. The same names on the other server and a separate resource pair on the assigned server survive. The tests track resources they create and remove them in teardown.

**Assistant-observed verification:**

- Focused file: **3 passed, 56 assertions**. Docker mount inspection confirmed separate project volumes for the two clusters.
- Stopping the secondary produced exactly one expected failing readiness case with the message `Required PostgreSQL fixture server is unavailable: secondary.` The first verification attempt stopped early because the outage command inherited the surrounding shell's standard input. The guide now redirects that input, and the corrected run completed the outage, restart and combined checks. After restart, provisioning and platform regressions passed **261 tests with 4,749 assertions**.
- Full serial regression and lifecycle check, `bash tests/Support/check-infrastructure.sh --skip-build`: **475 passed, 10,616 assertions**. The passing runs exited zero with `--fail-on-skipped`. Fresh setup, persistence, worker and container replacement, and failed-startup prevention of PHP-FPM readiness passed.
- PHP syntax, Pint, whitespace and codebase map checks passed. Docker label checks found no remaining containers, volumes or networks across the three disposable projects. Development data, playground contents and frozen queue fixtures were preserved.

This documentation sync reviewed the applied diff and retained verification output. Step 35 owns selected-server provisioning.

### Step 35 — Provision on the assigned database server

**Type:** Implementation. **Prerequisite:** Step 34 verified.

**Status:** Completed on 2026-11-23. See the [completion record](#step-35-completion-record).

**Affected areas:** Core provisioning service, operation-scoped database connections, testing server registry, and thin command server-selection input.

**Work:** Keep the central identity lock authoritative across servers. Under that lock, look up the registration before opening any tenant-server connection. For a new tenant, use explicit selection or the configured default, which ships as primary. For an existing tenant, use stored placement when selection is omitted, including after a default change. Reject conflicting explicit selection before connecting to either tenant server. The local/testing command delegates selection to the shared service. Use the selected administrator connection for role/database creation, pgvector, grants, privileged checks, and attempt-owned cleanup. Use an operation-scoped connection with the restricted tenant login for tenant migrations and restricted health checks. General Stancl runtime routing remains primary-only until Step 37. Reuse the shared eligible migration-path resolver for execution and pending checks. Persist placement with the atomic central tenant/domain write and preserve uncertain-commit safeguards. Register the real secondary for the disposable application, test runner, and both workers using the existing testing endpoint and administrator settings.

**Acceptance:** A tenant is fully provisioned only on its chosen server. Existing-tenant checks use stored placement. A conflicting explicit retry fails before opening a tenant-server connection or creating resources. Provisioning closes operation-scoped connections and restores the central caller context.

**Immediate checks:** Run the existing focused checks for the affected areas and demonstrate the acceptance behavior. New coverage is delivered separately in Step 36.

### Step 35 completion record

**Completed:** 2026-11-23. **Pair status:** Step 35 accepted. Steps 35–36 remain open pending their dedicated testing step. **Next:** [Step 36 — Test server-aware provisioning](#step-36--test-server-aware-provisioning) is unstarted.

**Implementation instructions:** [Step 35 — Provision on the assigned database server](../../../implementations/step-2-core-foundation-and-access-management/step-35-provision-on-the-assigned-database-server.md). The developer authorized direct implementation and verification. Review confirmed the applied source, existing regression adjustments, and affected map entries match the guide.

**Applied behavior:**

- Under the central advisory lock, provisioning reads the label registration before opening a tenant-server connection. New tenants use the explicit selection or configured default. Retries use stored placement and reject a conflicting selection before connecting. The local/testing command delegates its optional `--server` value to the service.
- The selected administrator handles database and role creation, vector setup, permissions, and attempt-owned cleanup. The restricted tenant login runs eligible migrations and health checks through a scoped connection. Teardown closes the operation connections and restores central context. The central tenant/domain transaction persists placement together, and uncertain registration outcomes preserve the resources.
- The disposable app, runner, and both workers resolve the real secondary. General Stancl runtime routing remains primary-only until Step 37.

**Assistant-observed verification:**

- Two-server acceptance passed. All four process registry checks passed. Catalog checks verified that databases and roles existed only on their selected clusters. Changed-default retries reused stored placement. A conflicting explicit retry opened no provisioning connection. Operation connections closed, the label locks released, and central context was restored.
- Focused platform, provisioning, and tenant migration-scope regression passed **285 tests with 5,208 assertions**. Full serial regression and lifecycle checks passed **475 tests with 10,618 assertions**. Both runs had zero skips. Lifecycle checks covered fresh setup, persistence, worker and container replacement, and prevention of PHP-FPM readiness after failed initialization.
- The asset build, PHP syntax, Pint, Compose configuration, codebase-map validation, and whitespace checks passed. Both disposable projects were removed and the playground was restored.

### Step 36 — Test server-aware provisioning

**Type:** Tests for Step 35. **Prerequisite:** Its implementation diff and immediate checks accepted.

**Status:** Completed on 2026-11-23. See the [completion record](#step-36-completion-record).

**New or extended coverage:** Provision on each real instance and inspect both for presence/absence of resources. Verify both administrator and restricted operation connections close and central context returns. Preserve the multi-directory test extension from Step 18 so selecting a server cannot reduce migration execution or pending checks to a separately hard-coded Core path. Verify a new tenant with omitted selection uses the configured default, a retry with omitted selection uses stored placement after the default changes, and an explicit same-server retry reuses the tenant. Race two requests for the same label on different servers and verify the losing request creates nothing on its requested cluster. Force a migration failure and verify attempt-owned cleanup preserves same-named resources on the other cluster and unrelated resources on the selected cluster.

**Completion evidence:** Test diff, focused execution results, and any specified process/browser evidence. Investigate failures in the preceding implementation before advancing; the pair is complete only after review and passing required checks.

### Step 36 completion record

**Completed:** 2026-11-23. **Pair status:** Steps 35–36 complete. Steps 01–36 and the first eighteen implementation/testing pairs are complete. **Next:** [Step 37 — Route tenant request connections by placement](#step-37--route-tenant-request-connections-by-placement) is unstarted.

**Implementation instructions:** [Step 36 — Test server-aware provisioning](../../../implementations/step-2-core-foundation-and-access-management/step-36-test-server-aware-provisioning.md). The developer authorized direct implementation and verification. The test file, subprocess fixture, and affected codebase map entries match the guide. The existing, unchanged `TenantMigrationScopeProbe.php` helper remains unindexed.

**Applied coverage:**

- Five Pest cases use two independent PostgreSQL clusters. Explicit placement through the local command exercises Core and an additional eligible directory on each cluster, checks pending migration refusal, and verifies restricted connections close and central context returns. Retry checks cover omitted creation selection, a changed default, an explicit same-server retry, and conflict rejection before connection.
- The two-process case waits for both callers on one central advisory lock. One registration commits on the winning server and the losing selection fails before opening a provisioning connection. Catalog checks verify the losing cluster remains unchanged.
- The controlled migration failure removes the attempt-owned database and role on the selected server. Same-named resources on the other cluster and unrelated resources on the selected cluster survive.

**Assistant-observed verification:**

- Focused run passed **5 tests with 277 assertions**. Combined provisioning, platform, and tenant migration-scope regression passed **290 tests with 5,483 assertions**. Full serial regression passed **480 tests with 10,895 assertions**. All runs had zero skips.
- Fresh setup, persistence, worker and container recreation, and PHP-FPM readiness prevention after failed initialization passed. Both disposable projects were removed. The asset build, PHP lint, Pint, Compose configuration, codebase-map validation, and whitespace checks passed.

### Step 37 — Route tenant request connections by placement

**Type:** Implementation. **Prerequisite:** Step 36 verified.

**Status:** Completed on 2026-11-26. See the [completion record](#step-37-completion-record).

**Affected areas:** Core Stancl integration, runtime tenant connection construction and request connection lifecycle.

**Work:** Combine stored placement with restricted tenant credentials for runtime connections. Purge stale connections when switching host/port/database/user. Expose the same resolver for the following maintenance increment. Reject unknown/unavailable assignments before any alternate connection can be used. Preserve historical primary endpoint validation. Replace the Step 32 assertion that rejects configured secondary runtime placement while retaining coverage for missing or unknown assignments and historical primary compatibility.

**Acceptance:** Requests consistently reach the assigned database; administrator credentials never become runtime credentials.

**Immediate checks:** Run the existing focused checks for the affected areas and demonstrate the acceptance behavior. New coverage is delivered separately in Step 38.

### Step 37 completion record

**Completed:** 2026-11-26. **Pair status:** Step 37 accepted. Steps 37–38 remain open pending dedicated cross-server request tests. **Next:** [Step 38 — Test cross-server request routing](#step-38--test-cross-server-request-routing) is unstarted.

**Implementation instructions:** [Step 37 — Route tenant request connections by placement](../../../implementations/step-2-core-foundation-and-access-management/step-37-route-tenant-request-connections-by-placement.md).

**Applied behavior:**

- Stancl builds the tenant connection from stored placement and restricted tenant credentials. Historical primary endpoint validation remains in effect. Missing or unknown assignments fail without fallback, and the request middleware opens the selected connection before dispatch.
- The database bootstrapper purges the tenant connection and its read/write variants on context switches and restores the central default at teardown. The runtime resolver is available for maintenance integration in Step 39.
- The Step 32 regression now checks configured secondary runtime settings alongside missing and unknown assignments and historical primary compatibility. The codebase map indexes the affected declarations.

**Assistant-observed verification:**

- The focused assignment, routing, recovery, queue, and server-aware provisioning run passed **83 tests with 2,235 assertions**. The full serial run passed **480 tests with 10,903 assertions**. Both runs had zero skips.
- Nginx reached the assigned database for one primary and one secondary tenant while the default remained primary. The subsequent central health request passed.
- Fresh setup, persistence, worker and container recreation, startup failure handling, and disposable Compose cleanup passed. Pint, PHP lint, asset build, Compose configuration, codebase-map validation, and whitespace checks passed.

### Step 38 — Test cross-server request routing

**Type:** Tests for Step 37. **Prerequisite:** Its implementation diff and immediate checks accepted.

**Status:** Completed on 2026-11-26. See the [completion record](#step-38-completion-record).

**New or extended coverage:** Create tenants on both instances, using matching database names where safe to expose host-routing mistakes. Exercise A → B → central requests with real database reads and writes. Assert writes land only on the target and restricted logins cannot access another tenant database. Include a historical primary tenant. Verify invalid or unknown placement fails before an alternate tenant connection is opened.

**Completion evidence:** Test diff, focused execution results, and any specified process/browser evidence. Investigate failures in the preceding implementation before advancing; the pair is complete only after review and passing required checks.

### Step 38 completion record

**Completed:** 2026-11-26. **Pair status:** Steps 37–38 complete. Steps 01–38 and the first nineteen implementation/testing pairs are complete. **Next:** [Step 39 — Route tenant maintenance through the assigned server](#step-39--route-tenant-maintenance-through-the-assigned-server) is unstarted.

**Implementation instructions:** [Step 38 — Test cross-server request routing](../../../implementations/step-2-core-foundation-and-access-management/step-38-test-cross-server-request-routing.md). The applied test matches the guide and the codebase map indexes the new test. The existing RequestProbe helper remains unindexed.

**Applied coverage:**

- One Laravel application handles consecutive primary, secondary, and central requests. Independent database reads confirm the writes landed in the intended databases. A matching database and login on primary preserve a distinct marker and make a wrong-host connection observable even when authentication succeeds.
- PostgreSQL refuses cross-tenant database access by the restricted fixture logins. The request checks verify the effective login, central context restoration, and disconnected tenant connection handles.
- A historical primary tenant remains reachable after the placement migration backfill with secondary configured as the default. Unknown placement, invalid configuration, and an unavailable endpoint stop before route dispatch without opening an alternate connection. Requests recover after configuration is restored.

**Assistant-observed verification:**

- Focused coverage passed **5 tests with 211 assertions**, related regressions passed **202 tests with 5,559 assertions**, and the full serial suite passed **485 tests with 11,114 assertions**. All runs had zero skips.
- Infrastructure lifecycle checks and disposable Compose cleanup passed. Pint, PHP lint, the asset build, Compose configuration, codebase-map validation, and whitespace checks passed.

### Step 39 — Route tenant maintenance through the assigned server

**Type:** Implementation. **Prerequisite:** Step 38 verified.

**Status:** Completed on 2026-11-26. See the [completion record](#step-39-completion-record).

**Affected areas:** Core tenant migration commands, provisioning health checks, and maintenance connection cleanup.

**Work:** Finish maintenance integration using the runtime resolver from step 37. Require explicit tenant IDs and document the change from an empty selection previously targeting every registered tenant. Resolve each selected tenant’s stored placement and use the matching restricted or administrator connection only for the operation that needs it. Reuse the Step 35 pending check and the Step 17 path-set resolver for the selected tenant on every maintenance invocation; execution and pending checks must inspect the same complete eligible set. Do not cache a tenant's path set globally, replace it with a single directory, or scan every deployed plugin indiscriminately. During this feature production eligibility remains Core only, with test-package extensions used for coverage. Keep central migrations separate and restore the caller’s original tenant and database context after command success or failure, including when tenancy was already initialized.

**Acceptance:** Existing and newly provisioned tenants can be checked and migrated on either server without changing placement or executing against another database.

**Immediate checks:** Run the existing focused checks for the affected areas and demonstrate the acceptance behavior. New coverage is delivered separately in Step 40.

### Step 39 completion record

**Completed:** 2026-11-26. **Pair status:** Step 39 accepted. Steps 39–40 remain open pending dedicated maintenance tests. **Next:** [Step 40 — Test server-aware maintenance operations](#step-40--test-server-aware-maintenance-operations) is unstarted.

**Implementation instructions:** [Step 39 — Route tenant maintenance through the assigned server](../../../implementations/step-2-core-foundation-and-access-management/step-39-route-tenant-maintenance-through-the-assigned-server.md). The applied code matches the guide after Pint formatting. The codebase map indexes the changed declarations. The existing TenantMigrationScopeProbe helper remains unindexed.

**Applied behavior:**

- The Core migrate, rollback, and migrate-fresh commands require explicit tenant IDs. The shared runner opens the restricted connection on stored placement, resolves eligible migration directories per tenant, and restores the caller's context after each operation.
- Existing-tenant health checks resolve restricted settings through the shared runtime resolver and check catalog permissions through the assigned administrator connection. Pending migration checks and migration execution use the same eligible directory resolver.

**Assistant-observed verification:**

- Focused migration-scope, provisioning, and cross-server request regressions passed **135 tests with 2,925 assertions**. The full serial suite passed **485 tests with 11,114 assertions**. Both runs had zero skips.
- The disposable two-server smoke check confirmed that all three commands rejected empty selection. Each tenant reported a pending migration before execution and passed its health check afterward. PostgreSQL catalog queries confirmed that each migration wrote only to the selected database under the restricted login and left central untouched.
- Infrastructure lifecycle checks, disposable Compose cleanup, Pint, PHP lint, the asset build, Compose configuration, codebase-map validation, and whitespace checks passed.

### Step 40 — Test server-aware maintenance operations

**Type:** Tests for Step 39. **Prerequisite:** Its implementation diff and immediate checks accepted.

**Status:** Completed on 2026-11-26. See the [completion record](#step-40-completion-record).

**New or extended coverage:** Run pending tenant migrations and health checks against A/B on separate servers. Prove changes reach only the selected database, central-only migrations stay central, and failed maintenance restores context. Exercise unknown placement and insufficient privileges without fallback. Give the selected tenant Core plus an additional eligible test-package path; detect a pending migration in that second path, apply it only to the selected database, and verify it is no longer pending afterward. Leave an ineligible deployed path unexecuted and switch tenant operations to prove no retained eligible-path state leaks. No production activation store is needed for these fixtures. Verify empty selection fails before running migrations, and cover restoration for central callers and callers with tenancy already initialized.

**Completion evidence:** Test diff, focused execution results, and any specified process/browser evidence. Investigate failures in the preceding implementation before advancing; the pair is complete only after review and passing required checks.

### Step 40 completion record

**Completed:** 2026-11-26. **Pair status:** Steps 39–40 complete. Steps 01–40 and the first twenty implementation/testing pairs are complete. **Next:** [Step 41 — Switch server context safely in reused workers](#step-41--switch-server-context-safely-in-reused-workers) is unstarted.

**Implementation instructions:** [Step 40 — Test server-aware maintenance operations](../../../implementations/step-2-core-foundation-and-access-management/step-40-test-server-aware-maintenance-operations.md). The applied test matches the guide and is indexed in the codebase map. The existing TenantMigrationScopeProbe helper remains unindexed.

**Applied coverage:**

- Runs migration and health checks on both assigned servers. Independent PostgreSQL queries verify table ownership, migration history, and isolation. The secondary tenant's additional eligible path is detected as pending and then applied only on secondary. The ineligible migration stays unapplied, the primary tenant receives only its own eligible paths, and the central-only migration stays central.
- All three maintenance commands reject empty selection before starting a migration or rollback.
- Unknown placement and revoked PostgreSQL CONNECT privileges stop maintenance without fallback. The cases verify caller restoration from central and initialized primary contexts, connection teardown, and successful maintenance after restoring configuration or privileges.

**Assistant-observed verification:**

- Focused coverage passed **8 tests with 392 assertions**, related regressions passed **143 tests with 3,315 assertions**, and the full serial suite passed **493 tests with 11,506 assertions**. All runs had zero skips.
- Infrastructure lifecycle checks and disposable Compose cleanup passed. Pint, PHP lint, the asset build, Compose configuration, codebase-map validation, and whitespace checks passed.

### Step 41 — Switch server context safely in reused workers

**Type:** Implementation. **Prerequisite:** Step 40 verified.

**Status:** Completed on 2026-11-29 after diff review and assistant-observed verification.

**Affected areas:** Core queue tenancy initialization/teardown and worker connection lifecycle.

**Work:** Resolve placement for each tenant job using central registry data. Clear previous database and tenant state on success and exception; central jobs must remain central. Ensure worker behavior does not depend on the first processed server. Keep stored job identity compatible with existing payloads. Extend the existing job lifecycle, including cleanup when tenant initialization fails. Preserve session, authentication, and locale restoration and central failed-job and batch bookkeeping.

**Acceptance:** One real worker can process tenant A, tenant B, and central jobs repeatedly without retaining a previous server connection.

**Immediate checks:** Run the existing focused checks for the affected areas and demonstrate the acceptance behavior. New coverage is delivered separately in Step 42.

### Step 41 completion record

**Completed:** 2026-11-29. **Pair status:** Step 41 accepted. The [Step 42 completion record](#step-42-completion-record) closes the pair.

**Implementation instructions:** [Step 41 — Switch server context safely in reused workers](../../../implementations/step-2-core-foundation-and-access-management/step-41-switch-server-context-safely-in-reused-workers.md).

**Applied changes:**

- Core's queue bootstrapper resets tenancy and purges tenant connection variants before Stancl reads the central registry. Tenant jobs use the existing runtime resolver and restricted credentials. Central jobs reject conflicting tenant identifiers. Stancl retains the serialized tenant identity and retry handling.
- Initialization exceptions clear partial tenancy before Laravel handles the failure. The final attempt hook restores central database context and clears session, authentication, and locale state. Failed-job and batch storage remain central.
- The existing locale regression helper now uses each job's named connection in the same PHP worker process. The codebase map reflects the bootstrapper, registration, and helper changes.

**Assistant-observed verification:**

- One real Redis worker processed primary → secondary → central twice. All six attempts used the expected database and login, wrote only to the intended database, and restored central state without cached tenant connections.
- The focused queue suite passed **15 tests with 590 assertions** and the locale lifecycle suite passed **8 tests with 362 assertions**. The full serial suite passed **493 tests with 11,512 assertions**. All runs had zero skips.
- Pint, PHP lint, the asset build, codebase map validation, and whitespace checks passed. Infrastructure lifecycle checks passed after correcting the old seven-migration assertion to eight in the disposable container copy. The playground was restored and all disposable Compose resources were removed.

### Step 42 — Test cross-server worker reuse

**Type:** Tests for Step 41. **Prerequisite:** Its implementation diff and immediate checks accepted.

**Status:** Completed on 2026-11-29 after diff review and assistant-observed verification.

**New or extended coverage:** Run A → B → central → A through one long-lived worker, including a tenant exception between healthy jobs. Assert exact destination writes, correct restricted credentials, restored context, and central failed-job/batch bookkeeping. Avoid synchronous queue execution as proof of this behavior. Repeat locale restoration checks across both database servers, including user-directed localized output, central jobs, and failure recovery. Retain compatibility evidence from the frozen historical payload fixtures.

**Completion evidence:** Test diff, focused execution results, and any specified process/browser evidence. Investigate failures in the preceding implementation before advancing; the pair is complete only after review and passing required checks.

### Step 42 completion record

**Completed:** 2026-11-29. **Pair status:** Steps 41–42 complete. Steps 01–42 and the first twenty-one implementation/testing pairs are complete. **Next:** [Step 43 — Handle unavailable database servers predictably](#step-43--handle-unavailable-database-servers-predictably) is unstarted.

**Implementation instructions:** [Step 42 — Test cross-server worker reuse](../../../implementations/step-2-core-foundation-and-access-management/step-42-test-cross-server-worker-reuse.md). The applied test and helper changes match the guide and their map entries. The existing `LocaleLifecycleProbeJob.php` helper remains unindexed.

**Applied coverage:**

- One Redis worker process runs primary, secondary success, secondary failure, central, and primary again. Independent database reads verify exact destinations and restricted logins. After every attempt, tenancy and locale return to their central defaults and the regular, read, and write tenant connections are cleared.
- Arabic and Brazilian Portuguese recipient output is verified across both servers. The failing tenant job emits localized output, writes no destination row, and has the same UUID in the central failed-job record and batch failure list.
- The four frozen-payload cases reran alongside the new regression and verified historical serialized identities, retries, and terminal failure handling.

**Assistant-observed verification:**

- The focused run passed **5 tests with 393 assertions**, the related queue and locale run passed **24 tests with 1,033 assertions**, and the full serial suite passed **494 tests with 11,587 assertions**. All runs had zero skips.
- Pint, PHP lint, the asset build, codebase map validation, and whitespace checks passed. Infrastructure lifecycle checks passed with the eight-migration expectation applied only to the disposable container copy. All disposable projects were removed.

### Step 43 — Handle unavailable database servers predictably

**Type:** Implementation. **Prerequisite:** Step 42 verified.

**Status:** Completed on 2026-11-29 after diff review and assistant-observed verification.

**Affected areas:** Core connection/provisioning error translation, connection cleanup, and caller-visible failure results.

**Work:** Provide bounded controlled failures for unavailable or invalid assigned servers. Clear broken connections so later healthy tenants work. Never use another server as a fallback, and never report an unverified provisioning result as ready. Preserve original placement for an explicit retry. Include bounded, caller-safe failures during tenant initialization for requests and worker jobs.

**Acceptance:** A failing server affects its operation without redirecting work; subsequent operations on a healthy instance succeed in the same request/worker lifecycle where applicable.

**Immediate checks:** Run the existing focused checks for the affected areas and demonstrate the acceptance behavior. New coverage is delivered separately in Step 44.

### Step 43 completion record

**Completed:** 2026-11-29. **Pair status:** Step 43 accepted. The [Step 44 completion record](#step-44-completion-record) closes the pair.

**Implementation instructions:** [Step 43 — Handle unavailable database servers predictably](../../../implementations/step-2-core-foundation-and-access-management/step-43-handle-unavailable-database-servers-predictably.md). The applied source, regression adjustments, and map entries match the guide.

**Applied changes:**

- Assigned runtime and provisioning connections use a five-second PostgreSQL timeout per connection attempt. The legacy primary placement check compares routing settings and excludes the generated timeout option.
- The database bootstrapper opens the restricted connection during initialization and purges tenant connections on configuration or connection failure. Requests retain HTTP 500 with a fixed response, and worker attempts report a safe failure before the job handler runs.
- The provisioning service retains its existing failure phases, cleanup, and verification before registration. Existing tenants keep their stored placement for an explicit retry.

**Assistant-observed verification:**

- A real secondary outage in an already running disposable Compose stack produced safe failures for its request, provisioning attempt, and queued job. The primary request succeeded, and the same worker completed the next primary job. No failed provisioning registration was created. After secondary restarted, the original tenant responded again and explicit provisioning retry succeeded on secondary.
- The focused suite passed **335 tests with 8,973 assertions** and the full serial suite passed **494 tests with 11,594 assertions**. Both runs had zero skips.
- Pint, PHP lint, the asset build, codebase map validation, and whitespace checks passed. The playground was restored and all disposable projects were removed.

### Step 44 — Test outages and recovery without fallback

**Type:** Tests for Step 43. **Prerequisite:** Its implementation diff and immediate checks accepted.

**Status:** Completed on 2026-11-29 after diff review and assistant-observed verification.

**New or extended coverage:** Start a healthy disposable two-server stack, then stop the secondary while the primary, app, and worker stay running. Use the running stack to distinguish runtime behavior from the Step 34 fixture readiness check. Exercise provisioning, requests, maintenance, and worker jobs; inspect the healthy server for absence of unintended writes. Restore availability, retry safely, and verify both healthy-context continuation and recovery of the original tenant. Verify a job that fails during tenant initialization is followed by a healthy job in the same worker.

**Completion evidence:** Test diff, focused execution results, and any specified process/browser evidence. Investigate failures in the preceding implementation before advancing; the pair is complete only after review and passing required checks.

### Step 44 completion record

**Completed:** 2026-11-29. **Pair status:** Steps 43–44 complete. Steps 01–44 and the first twenty-two implementation/testing pairs are complete. **Next at acceptance:** [Step 45 — Move the shared User model into Core](#step-45--move-the-shared-user-model-into-core).

**Implementation instructions:** [Step 44 — Test outages and recovery without fallback](../../../implementations/step-2-core-foundation-and-access-management/step-44-test-outages-and-recovery-without-fallback.md). Both new test files match the guide and are indexed. The existing `QueueProbe.php` and `LocaleLifecycleProbeJob.php` helpers remain unindexed.

**Applied coverage:**

- The dedicated Compose check stops only secondary after a healthy baseline. It verifies bounded failure for secondary requests, provisioning, maintenance, and job initialization while primary requests and maintenance continue. Primary catalog and registry snapshots, migration records, and direct database reads check for unintended writes.
- One Redis worker handles all four attempts. It runs a secondary job before shutdown, records the secondary initialization failure centrally, processes primary during the outage, and returns to secondary after restart. The original tenant retains its identity and placement. Maintenance and explicit provisioning retry succeed on secondary after recovery.

**Assistant-observed verification:**

- All five observations from the standalone Compose outage check passed. The focused suite passed **156 tests with 4,050 assertions**, and the full serial suite passed **494 tests with 11,592 assertions**. Both Pest runs had zero skips.
- Pint, PHP and shell syntax checks, the asset build, codebase map validation, and whitespace checks passed. All disposable Compose resources were removed.

### Step 45 — Move the shared User model into Core

**Type:** Implementation. **Prerequisite:** Step 44 verified.

**Status:** Completed on 2026-12-01. See the [completion record](#step-45-completion-record).

**Affected areas:** Existing User model, factory/seeder references, authentication provider configuration, and relationships/imports.

**Work:** Move User into Core Security while retaining active-connection semantics and existing attributes/traits. Update factory discovery, auth configuration, seeders, and callers. Do not introduce separate platform/tenant User classes or Aureus business relationships. Preserve compatibility for any serialized references discovered during inspection. Preserve the historical User morph identity for both central authorization pivots or explicitly migrate their stored discriminators as part of the move. Keep compatibility for relevant frozen serialized references.

**Acceptance:** Existing central login behavior and factories still work; historical central role assignments and direct permissions remain effective. Verify tenant record resolution in Step 48 once its schema exists.

**Immediate checks:** Run the existing focused checks for the affected areas and demonstrate the acceptance behavior. New coverage is delivered separately in Step 46.

### Step 45 completion record

**Completed:** 2026-12-01. **Pair status:** Step 45 accepted. The [Step 46 completion record](#step-46-completion-record) closes the pair.

**Implementation instructions:** [Step 45 — Move the shared User model into Core](../../../implementations/step-2-core-foundation-and-access-management/step-45-move-the-shared-user-model-into-core.md).

- Core Security owns the shared authenticatable model. It retains active-connection behavior, the existing model traits and attributes, and explicit factory bindings in both directions. Authentication defaults to the Core model and normalizes the historical built-in override.
- Both central authorization pivots retain the historical `App\Models\User` discriminator. The alias at the old path resolves historical PHP objects and Laravel queue model identifiers to the Core class. Frozen queue fixtures were preserved.
- The assistant observed the compatibility probe pass for both factory entry points, independent role-derived and direct permissions, and legacy model restoration. Existing focused checks for central authentication, localization, session isolation, migrations, and archived jobs passed **52 tests with 2,264 assertions**. The full serial suite passed **494 tests with 11,594 assertions**. Both runs had zero skips.
- Pint, PHP lint, map validation, and whitespace checks passed. The infrastructure lifecycle checks passed for fresh setup, persistence, worker recreation, and failed startup. The disposable resources were removed and the original playground was restored.
- Step 46 adds permanent compatibility coverage. Tenant user record resolution remains scheduled for Step 48 after the tenant authentication schema is available.

### Step 46 — Test shared User model compatibility

**Type:** Tests for Step 45. **Prerequisite:** Its implementation diff and immediate checks accepted.

**Status:** Completed on 2026-12-01. See the [completion record](#step-46-completion-record).

**New or extended coverage:** Verify that the pre-Core role assignment and direct permission still grant effective access after the move. Cover the tenant model and factory in Step 48. Verify existing central authentication/factories now use Core and no hard-coded central connection was introduced. Retain serialization compatibility checks when applicable.

**Completion evidence:** Test diff, focused execution results, and any specified process/browser evidence. Investigate failures in the preceding implementation before advancing; the pair is complete only after review and passing required checks.

### Step 46 completion record

**Completed:** 2026-12-01. **Pair status:** Steps 45–46 complete. This closes the twenty-third implementation and testing pair.

**Implementation instructions:** [Step 46 — Test shared User model compatibility](../../../implementations/step-2-core-foundation-and-access-management/step-46-test-shared-user-model-compatibility.md).

- The new Core Pest suite verifies that the platform guard authenticates a factory-created central account as the Core class. It also covers direct factory binding and the unverified state, and resolves the active default connection without querying a tenant schema.
- Separate grants exercise role-derived and direct permissions from raw historical pivot rows. An unassigned account receives neither grant. The suite restores both a historical PHP object and a Laravel queue model identifier carrying the old class name.
- The assistant observed **6 focused tests with 83 assertions**, **1 historical auth override test with 15 assertions**, **15 related tests with 752 assertions**, and **500 full serial tests with 11,675 assertions**. All runs had zero skips.
- Pint, PHP lint, map validation, and whitespace checks passed. Infrastructure checks passed for fresh setup, persistence, worker recreation, and failed startup. Disposable Compose projects were removed.
- [Step 47 — Add tenant authentication schema](#step-47--add-tenant-authentication-schema) followed this pair. Step 48 covers tenant user records and factories once the schema is available.

### Step 47 — Add tenant authentication schema

**Type:** Implementation. **Prerequisite:** Step 46 verified.

**Status:** Completed on 2026-12-01. See the [completion record](#step-47-completion-record).

**Affected areas:** Core tenant user/authentication migrations and explicit maintenance commands for existing tenants.

**Work:** Create only the authentication tables required for the approved login scope. Include recovery tables only if recovery is approved. Reuse the central user shape deliberately, without copying central-only jobs/cache/session tables. Place these migrations in Core's tenant directory and execute them through the shared eligible path set. Define an upgrade command sequence using the explicit tenant IDs required by Step 39 so existing tenants migrate on their assigned servers; do not bypass the resolver with a separate single-directory runner, rerun provisioning, or migrate inside HTTP requests. Add a nullable preferred locale to both central and tenant users using separate scoped migrations; null means use the scope default. Preserve existing users with null and validate preferences against the supported language list.

**Acceptance:** Fresh and existing tenants have usable independent user records; current central users and existing tenant data are preserved.

**Immediate checks:** Run the existing focused checks for the affected areas and demonstrate the acceptance behavior. New coverage is delivered separately in Step 48.

### Step 47 completion record

**Completed:** 2026-12-01. **Pair status:** Step 47 accepted. The [Step 48 completion record](#step-48-completion-record) closes the pair.

**Implementation instructions:** [Step 47 — Add tenant authentication schema](../../../implementations/step-2-core-foundation-and-access-management/step-47-add-tenant-authentication-schema.md).

- Core tenant migrations create `users` and add a nullable `language` column. A separate guarded central migration adds the same preference while preserving existing central users. The shared model validates explicit writes against the enabled locale registry. Null leaves locale selection to the scope default.
- Fresh provisioning and the existing explicit tenant maintenance command use the shared eligible migration paths and each tenant's assigned server. The provisioner regression now asserts that tenant users exist while recovery, session, queue, cache, and other out-of-scope tables stay absent.
- The assistant observed a disposable two-server probe pass for fresh primary provisioning, explicit secondary upgrade and repeat migration, preserved secondary data, independent records with matching email addresses, and supported and rejected locale writes. The central migration compatibility test verified historical user preservation.
- The corrected focused run passed **85 tests with 1,858 assertions**, and the full serial suite passed **500 tests with 11,679 assertions**. Both runs had zero skips. Pint, PHP lint, map validation, whitespace checks, and the infrastructure lifecycle checks passed. Disposable resources were removed and the playground was restored.
- Step 48 adds permanent coverage for tenant authentication migrations on both assigned servers. The deployment upgrade sequence remains documented in the implementation guide.

### Step 48 — Test tenant authentication migrations

**Type:** Tests for Step 47. **Prerequisite:** Its implementation diff and immediate checks accepted.

**Status:** Completed on 2026-12-01. See the [completion record](#step-48-completion-record).

**New or extended coverage:** Run fresh provisioning and existing-tenant upgrades on both instances. Verify matching user IDs/emails can exist independently across central/A/B, migrations are repeatable, central-only tables are absent, and prior tenant data survives. Verify central and tenant preference migrations preserve existing users, accept independent configured-locale preferences, including a third test locale, and retain null as the default. Verify the shared Core User model and factory use each initialized tenant database.

**Completion evidence:** Test diff, focused execution results, and any specified process/browser evidence. Investigate failures in the preceding implementation before advancing; the pair is complete only after review and passing required checks.

### Step 48 completion record

**Completed:** 2026-12-01. **Pair status:** Steps 47–48 complete. This closes the twenty-fourth implementation and testing pair.

**Implementation instructions:** [Step 48 — Test tenant authentication migrations](../../../implementations/step-2-core-foundation-and-access-management/step-48-test-tenant-authentication-migrations.md).

- Fresh primary and secondary provisioning creates only the tenant migration history and user table. The shared Core model and factory use each initialized tenant connection. Matching central and tenant IDs and emails retain independent records and preferences, including the third configured locale `pt_BR`. Null values and rejection of unsupported preferences are covered.
- Explicit upgrades on both assigned servers preserve existing tenant data and pre-preference user records. A repeat migration leaves the data and history intact. The related central regression verifies preservation of historical central users and a null initial preference.
- The assistant observed **3 dedicated tests with 104 assertions**, **51 related tests with 1,307 assertions**, and **503 full serial tests with 11,783 assertions**. All runs had zero skips.
- Pint, PHP lint, map validation, whitespace checks, infrastructure lifecycle checks, and disposable Compose cleanup passed.
- [Step 49 — Separate platform and tenant authentication contexts](#step-49--separate-platform-and-tenant-authentication-contexts) is next.

### Step 49 — Separate platform and tenant authentication contexts

**Type:** Implementation. **Prerequisite:** Step 48 verified.

**Status:** Completed — 2026-12-05. See the [completion record](#step-49-completion-record).

**Affected areas:** Core authentication configuration, providers/guards, middleware ordering, session identity, and tenancy teardown.

**Work:**

1. Reuse existing host routing, tenant initialization, and session scoping, including the shared tenant-aware Livewire update route. Establish the database context and validate the scoped session before resolving the request user. Keep the platform `web` guard and historical central authorization data.
2. Define a distinct tenant session guard and provider using the same connection-neutral Core Security `User`. Enforce context at the provider boundary for credential lookup, session identifier lookup, and any existing remember-token path. Reject mismatched context without falling back to another database. Select the intended guard for scoped authentication and request-user resolution. Record the tenant guard name for Steps 51 and 53.
3. Clear resolved guard/user state on entry, exit, and context switches, including sequential A → B in a reused application. Restore any request-scoped guard selection and locale state on teardown, including on exceptions. Preserve existing cookie/session isolation and logout invalidation.
4. Supply the language from the current scoped identity to the existing resolver. Use supported query → supported session → supported current-user preference → application default. Preserve a valid scoped guest session choice through login when the session survives regeneration. Resolve locale again when the identity changes within the request if a response is rendered there.

Keep the existing platform login compatible. Demonstrate tenant authentication through scoped requests using the new guard/provider. Step 50 can use test-only endpoints for login and logout where production entry points do not exist yet. Step 51 owns the tenant panel and its production login/logout UI. Password recovery and invitations require separate scope.

**Acceptance:** Credentials, session identities, and persisted preferences resolve only in the intended platform or tenant context. Matching IDs and emails across central/A/B do not cross that boundary. Existing platform authentication continues through `web`.

**Immediate checks:** Run the existing focused checks for the affected areas and demonstrate the acceptance behavior. New coverage is delivered separately in Step 50.

### Step 49 completion record

**Completed:** 2026-12-05. **Pair status at acceptance:** Step 49 complete and Step 50 ready for dedicated verification.

**Implementation instructions:** [Step 49 — Separate platform and tenant authentication contexts](../../../implementations/step-2-core-foundation-and-access-management/step-49-separate-platform-and-tenant-authentication-contexts.md). Implementation commit: `8bc12bd`.

The assistant verified the applied implementation with a disposable HTTP probe against the platform and tenants on both PostgreSQL servers. The probe passed scoped login with matching user IDs and emails, cross-context session replay rejection, logout, and locale precedence. The focused run passed 88 tests with 3,206 assertions and zero skips. PHP lint, Pint, codebase map validation, and infrastructure lifecycle probes passed. Both disposable projects were removed.

The initial full serial regression passed 502 tests and failed `ComposeParityTest` because the testing workers still used `--max-time=3600` after development stopped using it. Both testing workers were aligned with development. The assistant observed **503 passing baseline tests with 11,785 assertions**, zero skips, and passing infrastructure lifecycle checks on the rerun before adding the Step 50 tests.

### Step 50 — Test authentication boundary isolation

**Type:** Tests for Step 49. **Prerequisite:** Its implementation diff and immediate checks accepted.

**Status:** Completed — 2026-12-05. See the [completion record](#step-50-completion-record).

**New or extended coverage:** Use central/A/B records with matching IDs and emails and distinct credentials and language preferences. Exercise the actual guards, providers, and scoped middleware through HTTP requests, using test-only routes for tenant login/logout if needed. Test successful local login, wrong-boundary credentials, session replay, logout, rejected unknown hosts, and context changes in a reused application process. Cover any preserved remember-token path. Step 54 owns the matching-identity role and permission fixtures after tenant permission tables exist. Verify no cached authenticated user survives a boundary change. Assert database-backed query → session → user → default precedence, including retention of a scoped guest session choice after login when that session survives regeneration, logout behavior under the existing session-invalidation contract, and locale restoration after authentication failure. Verify central authentication still uses the web guard.

**Completion evidence:** Test diff, focused execution results, and any specified process/browser evidence. Investigate failures in the preceding implementation before advancing; the pair is complete only after review and passing required checks.

### Step 50 completion record

**Completed:** 2026-12-05. **Pair status:** Steps 49–50 complete. This closes the twenty-fifth implementation and testing pair.

- `plugins/islamdev/core/tests/Feature/Security/AuthenticationBoundaryTest.php` uses real scoped HTTP requests and disposable primary and secondary tenants. Platform and tenant records with matching IDs and emails authenticate only with their own credentials. Authenticated sessions and remember-me cookies stay within scope, logout revokes access, and unknown hosts are rejected.
- Requests in a reused application verify restored guard state and supported query → session → persisted user preference → application default precedence. A scoped guest language survives login, logout clears the session choice, and a failed login does not leak locale to the next request. Platform administration retains the `web` guard.
- The assistant observed **3 dedicated tests with 708 assertions** and **506 full serial tests with 12,491 assertions**, with zero skips. Formatting, PHP lint, index validation, whitespace checks, and disposable Compose cleanup passed.
- [Step 51 — Establish platform and tenant panel entry points](#step-51--establish-platform-and-tenant-panel-entry-points) is next.

### Step 51 — Establish platform and tenant panel entry points

**Type:** Implementation. **Prerequisite:** Step 50 verified.

**Status:** Completed — 2026-12-05. See the [completion record](#step-51-completion-record).

**Affected areas:** Existing AdminPanelProvider, Core Security panel integration, and host/authentication middleware.

**Work:** Keep package provider registration distinct from the Filament plugin. Define platform and tenant panels using explicit domain, auth context, and database boundaries; preserve the existing platform /admin entry point. Gate the minimal foundation landing page and self-service profile by host, tenancy, guard, and authenticated identity. Carry the same boundary through Livewire updates and direct actions. Step 57 enables permission-based admission before administration resources are added. This intermediate panel is for foundation verification. Limit entry-point UI to login/logout, a minimal landing page, and the self-service language preference operation described below; user/access-management resources follow later. Localize login/logout and landing screens immediately. Reuse the registry-driven query selector for guests and authenticated users; query switching writes only the current boundary’s session. Provide a separate self-service profile language field/action using registry options to save a supported preference on the current user record; when that preference changes, synchronize the session and current locale and redirect to the profile URL without a stale lang query, following Aureus’s profile-save flow. Do not import unrelated ERP profile fields or relationships. Reuse the established RTL/LTR layout and resolver. Implement Core contributions through a separate Filament plugin with explicit panel-specific resource/page/widget registration. Keep the contribution convention reusable by future packages without consulting tenant activation during provider boot; optional-module runtime access enforcement belongs to roadmap Step 3. Navigation visibility is presentation and never substitutes for endpoint/action authorization.

**Acceptance:** Each authenticated identity reaches its own minimal panel and profile; tenant hosts cannot expose platform administration, including direct action/update endpoints.

**Immediate checks:** Run the existing focused checks for the affected areas and demonstrate the acceptance behavior. New coverage is delivered separately in Step 52.

### Step 51 completion record

**Completed:** 2026-12-05. **Pair status:** Step 51 complete. Step 52 owns permanent panel boundary tests.

**Implementation instructions:** [Step 51 — Establish platform and tenant panel entry points](../../../implementations/step-2-core-foundation-and-access-management/step-51-establish-platform-and-tenant-panel-entry-points.md).

- The platform panel keeps `/admin` and the `web` guard. Registered tenant hosts use `/workspace` with the `tenant` guard. The separate path preserves the existing 404 responses for platform admin routes on tenant hosts. Core registers its dashboard, account widget, language selector, and self-service language page explicitly in the two panels.
- Initial requests and signed Livewire actions use the active host, session, and database context. The language preference action reauthorizes the signed-in account before saving, synchronizes the scoped session and locale, and redirects to the scoped preference page without the old query override.
- The assistant observed a passing cached-route probe on both PostgreSQL servers covering login, logout, scoped preference updates, cross-tenant snapshot rejection, and fresh login with the saved preference. The corrected path passed **88 focused tests with 3,819 assertions** and **506 full serial tests with 12,500 assertions**, with zero skips.
- Infrastructure lifecycle checks, Pint, PHP lint, codebase map validation, whitespace checks, and disposable project cleanup passed. [Step 52 — Test panel entry boundaries](#step-52--test-panel-entry-boundaries) is next.

### Step 52 — Test panel entry boundaries

**Type:** Tests for Step 51. **Prerequisite:** Its implementation diff and immediate checks accepted.

**Status:** Completed — 2026-12-05. See the [completion record](#step-52-completion-record).

**New or extended coverage:** Create HTTP/component access tests for guest/authenticated central/A/B users, wrong hosts, and direct panel/action endpoints. Verify host, tenancy, guard, identity, and locale on initial panel requests and shared Livewire updates. Cover permission-based panel admission in Step 58. Include manual browser login/logout and asset verification instructions without introducing a browser dependency. Test login validation and language switching using configured locales, including a third test locale, session-only query switching, ignored unsupported query input, self-only validated profile preference updates, and saved preference after a new login without a query/session override. Verify a changed profile language synchronizes the session and is not overridden by a stale lang query on the redirect. Browser checks cover both directions. Verify the separate Core Filament plugin contributes only to its intended panels without duplicate registration, including after cache building and context changes.

**Completion evidence:** Test diff, focused execution results, and any specified process/browser evidence. Investigate failures in the preceding implementation before advancing; the pair is complete only after review and passing required checks.

### Step 52 completion record

**Completed:** 2026-12-05. **Pair status:** Steps 51–52 complete. This closes the twenty-sixth implementation and testing pair.

**Implementation instructions:** [Step 52 — Test panel entry boundaries](../../../implementations/step-2-core-foundation-and-access-management/step-52-test-panel-entry-boundaries.md).

- The dedicated suite verifies the real platform and two-server tenant panels, localized login validation, scoped logout, wrong-host rejection, and signed Livewire authorization. It rejects cross-tenant and stale-account actions, validates a third configured locale, checks persistence and query-free redirects, and verifies distinct cached routes and explicit plugin contributions.
- Browser verification exposed a missing Livewire script. Moving the request-state reset to entry preserves the render state Laravel needs for asset injection after middleware returns. The suite now asserts the host-specific Livewire update URL on each login page.
- The assistant observed Arabic and English layouts, Arabic invalid-login feedback, successful sign-in on all three hosts, a saved tenant preference that survived logout and fresh sign-in, and a 404 for the platform login path on a tenant host. Disposable Nginx logs confirmed HTTP 200 responses for Filament CSS, the Livewire script, and update requests.
- The assistant observed **4 dedicated tests with 567 assertions**, **92 related tests with 4,386 assertions**, and **510 full serial tests with 13,069 assertions**, all with zero skips. Infrastructure lifecycle checks, Pint, PHP lint, map validation, whitespace checks, and disposable project cleanup passed.
- [Step 53 — Establish scoped roles and permission storage](#step-53--establish-scoped-roles-and-permission-storage) is next.

### Shared Filament UI defaults follow-up

**Verified on 2026-12-06.** The application registers `app/Providers/Filament/FilamentUiServiceProvider.php` for both panels. Create and edit actions use slide-overs. Action dialogs stay open on outside clicks, and the filter slide-over allows outside dismissal. Tables support column toggling and reordering, with page sizes of 10, 25, and 50. The default is 25 when available. Notifications last 10 seconds, and rich editors use a compact, full-width toolbar.

Resources can override the defaults. Translated labels and locale-aware date presentation continue to use the existing conventions. Select preloading, search, sorting, and phone validation are configured where the resource needs them.

The assistant observed **60 focused tests with 2,637 assertions** and **513 full serial tests with 13,127 assertions**, with zero skips. Formatting, PHP lint, codebase map validation, and disposable test cleanup passed. Step 53 was still unstarted when this follow-up was verified.

### Step 53 — Establish scoped roles and permission storage

**Type:** Implementation. **Prerequisite:** Step 52 verified.

**Status:** Completed — 2026-12-10. See the [completion record](#step-53-completion-record).

**Affected areas:** Core Security permission configuration, existing central permission migration, new tenant permission migrations, and factories.

**Work:** Use the installed Spatie Permission version. Preserve existing central role data and create tenant permission tables in Core's tenant directory through the shared tenant migration-path resolver. Define a small stable Core permission catalogue for panel access, users, roles, and settings; scope role/permission relationships to the current database and matching guards. Preserve the historical central morph discriminator and use Spatie’s polymorphic assignment schema. The direct business-record foreign-key rule does not require changing these polymorphic pivots. Full cross-context permission cache verification follows in Steps 55–56 before role-backed panel admission. Document package ownership and collision-safe names for future permission contributions. Define catalogue setup for an explicitly selected scope. Step 57 owns the operator procedure that initializes the catalogue and grants initial administrator access. Optional permission discovery and activation setup remain roadmap Step 3. Retain web for existing central authorization data and use the tenant permission guard name documented in Step 49.

**Acceptance:** Central and each tenant maintain independent roles/permissions. Same-named roles do not imply shared authority.

**Immediate checks:** Run the existing focused checks for the affected areas and demonstrate the acceptance behavior. New coverage is delivered separately in Step 54.

### Step 53 completion record

**Completed:** 2026-12-10. **Pair status:** Step 53 accepted. The [Step 54 completion record](#step-54-completion-record) closes the pair.

**Implementation instructions:** [Step 53 — Establish scoped roles and permission storage](../../../implementations/step-2-core-foundation-and-access-management/step-53-establish-scoped-roles-and-permission-storage.md).

- Core provisions the five Spatie Permission 8.3.0 tables through the existing eligible tenant migration path. Central assignments retain guard `web`, tenant assignments use `tenant`, and user pivots preserve the `App\Models\User` discriminator.
- The catalogue defines seven `core.*` permissions and initializes them repeatedly in an explicitly selected active scope without duplicate rows or role grants. Future packages use a unique vendor and package prefix. Permission cache isolation is tracked in Steps 55–56, and administrator bootstrap and admission are tracked in Step 57.
- The assistant observed the disposable Compose probe pass against central and tenants on both assigned servers. It verified independent grants for matching users and roles, wrong-guard rejection, and a secondary tenant rollback and upgrade that preserved its existing user.
- The assistant observed **83 focused tests with 1,688 assertions** and **513 full serial tests with 13,130 assertions**, both with zero skips. Pint, PHP lint, codebase map validation, whitespace checks, and disposable Compose cleanup passed.
- [Step 54 — Test permission schema and relationships](#step-54--test-permission-schema-and-relationships) is next.

### Step 54 — Test permission schema and relationships

**Type:** Tests for Step 53. **Prerequisite:** Its implementation diff and immediate checks accepted.

**Status:** Completed — 2026-12-10. See the [completion record](#step-54-completion-record).

**New or extended coverage:** Create central/A/B fixtures with matching role IDs/names and deliberately different permissions. Verify local role assignment and effective permissions in isolated contexts, guard mismatch rejection, existing central compatibility, and upgrades on both servers. Step 56 exercises warmed state across context switches. Verify historical central web assignments remain effective.

**Completion evidence:** Test diff, focused execution results, and any specified process/browser evidence. Investigate failures in the preceding implementation before advancing; the pair is complete only after review and passing required checks.

### Step 54 completion record

**Completed:** 2026-12-10. **Pair status:** Steps 53–54 complete. This closes the twenty-seventh implementation and testing pair.

**Implementation instructions:** [Step 54 — Test permission schema and relationships](../../../implementations/step-2-core-foundation-and-access-management/step-54-test-permission-schema-and-relationships.md).

- The permanent Core tests use matching users and roles in central and two tenants with different effective grants. They verify repeatable catalogue setup, scope and guard mismatch rejection, and historical central `web` role and direct-permission assignments.
- Both database servers pass tenant rollback and upgrade checks. Existing users and newly assigned grants survive repeated maintenance, and deleting a role or permission cascades through its tenant assignment pivots.
- The assistant observed **4 dedicated tests with 148 assertions**, **87 related tests with 1,836 assertions**, and **517 full serial tests with 13,278 assertions**, all with zero skips. Pint, PHP lint, codebase map validation, whitespace checks, and disposable Compose cleanup passed.
- [Step 55 — Isolate permission caches and in-memory state](#step-55--isolate-permission-caches-and-in-memory-state) is next.

### Step 55 — Isolate permission caches and in-memory state

**Type:** Implementation. **Prerequisite:** Step 54 verified.

**Status:** Completed — 2026-12-10. See the [completion record](#step-55-completion-record).

**Affected areas:** Core tenancy lifecycle hooks and permission registrar/model cache handling.

**Work:** Namespace permission cache state by central/tenant identity and reset resolved permission state when entering/leaving tenancy. Address long-lived application and worker memory as well as Redis keys. Invalidate current-scope state after role changes without flushing unrelated tenant caches.

**Acceptance:** Authorization reflects only the current database and immediately reflects local role changes; context switching cannot reuse another scope’s permission set.

**Immediate checks:** Run the existing focused checks for the affected areas and demonstrate the acceptance behavior. New coverage is delivered separately in Step 56.

### Step 55 completion record

**Completed:** 2026-12-10. **Pair status:** Step 55 accepted. The [Step 56 completion record](#step-56-completion-record) closes the pair.

**Implementation instructions:** [Step 55 — Isolate permission caches and in-memory state](../../../implementations/step-2-core-foundation-and-access-management/step-55-isolate-permission-caches-and-in-memory-state.md).

- Core's registrar separates central and tenant cache keys. Tenancy transitions and HTTP and queue boundaries clear resolved permission state. Role and permission edits invalidate the affected scope, and local assignment changes refresh retained authorization relations.
- The assistant observed the Redis probe pass across central and tenants on both database servers. A retained user could not authorize in another tenant. Local revocation took effect on loaded user and role models, and the central and other tenant cache entries remained present.
- The assistant observed **42 focused tests with 1,392 assertions** and **517 full serial tests with 13,278 assertions**, both with zero skips. Pint, PHP lint, codebase map validation, whitespace checks, and disposable Compose cleanup passed.
- [Step 56 — Test permission state across context changes](#step-56--test-permission-state-across-context-changes) is next.

### Step 56 — Test permission state across context changes

**Type:** Tests for Step 55. **Prerequisite:** Its implementation diff and immediate checks accepted.

**Status:** Completed — 2026-12-10. See the [completion record](#step-56-completion-record).

**New or extended coverage:** Warm conflicting permission registrar and resolved user/model state in central/A/B, then switch repeatedly in one process and one real reused worker. Update/revoke a role and assert effective authorization changes in its scope while unrelated tenants retain their permissions.

**Completion evidence:** Test diff, focused execution results, and any specified process/browser evidence. Investigate failures in the preceding implementation before advancing; the pair is complete only after review and passing required checks.

### Step 56 completion record

**Completed:** 2026-12-10. **Pair status:** Steps 55–56 complete. This closes the twenty-eighth implementation and testing pair.

**Implementation instructions:** [Step 56 — Test permission state across context changes](../../../implementations/step-2-core-foundation-and-access-management/step-56-test-permission-state-across-context-changes.md).

- The permanent tests warm distinct grants and Redis keys in central and tenants on both database servers. They retain user and role models through context switches and verify that local revocation takes effect immediately while the other scopes keep their grants and cache entries.
- One real Redis worker handles seven jobs across central and both tenants. The test verifies one process ID, each job's tenant and database, effective grants before and after revocation, and restoration of central context after each attempt.
- The assistant observed **2 dedicated tests with 85 assertions**, **35 related tests with 2,262 assertions**, and **519 full serial tests with 13,363 assertions**, all with zero skips. Pint, PHP lint, codebase map validation, whitespace checks, and disposable Compose cleanup passed.
- [Step 57 — Implement Core authorization policies and administrator bootstrap](#step-57--implement-core-authorization-policies-and-administrator-bootstrap) is next.

### Step 57 — Implement Core authorization policies and administrator bootstrap

**Type:** Implementation. **Prerequisite:** Step 56 verified.

**Status:** Completed — 2026-12-14. See the [completion record](#step-57-completion-record).

**Affected areas:** Core policies, role/permission initialization, and a controlled operator bootstrap entry point.

**Work:** Authorize user, role, and settings operations on the server. Define least-privilege defaults, explicit administrator grants, and protection against self-escalation and removing the last usable administrator. Implement a reusable Core administrator setup operation and call it from the operator procedure. Require an explicit platform or tenant target and an existing local user identifier. Establish the target context, resolve the user within it, initialize the local permission catalogue, and grant the local administrator role. Repeating the operation after partial setup must converge without duplicate catalogue entries or grants. Preserve the operator procedure’s access controls and restore the caller’s context on success or failure. Step 63 creates or explicitly adopts the tenant-local owner account and calls this operation with that account’s local identifier. Enforce the owning scope’s panel-access permission at admission and applicable direct action/update boundaries. Apply last-administrator protection consistently to user changes, role edits, and permission revocation.

**Acceptance:** Fresh installations can be administered, ordinary users cannot elevate themselves, and platform administrators gain no implicit tenant session merely by sharing a user ID.

**Immediate checks:** Run the existing focused checks for the affected areas and demonstrate the acceptance behavior. New coverage is delivered separately in Step 58.

### Step 57 completion record

**Completed:** 2026-12-14. **Pair status:** Step 57 accepted. The [Step 58 completion record](#step-58-completion-record) closes the pair.

**Implementation instructions:** [Step 57 — Implement Core authorization policies and administrator bootstrap](../../../implementations/step-2-core-foundation-and-access-management/step-57-implement-core-authorization-policies-and-administrator-bootstrap.md).

- Core checks local user, role and settings permissions. Both panels require `core.panel.access` through the existing persistent middleware. The language preference action checks admission again before saving.
- The reusable bootstrap and `core:bootstrap-administrator` command require an explicit platform or tenant target and an existing local user ID. The command also requires `--confirm-grant`. Bootstrap initializes the local catalogue and grants the reserved `core-administrator` role without creating an account or signing anyone in.
- The assistant verified matching IDs across scopes, retry after partial setup, missing-account rejection, context restoration, denied self-escalation, a legacy permission name collision, revocation and removal of a second administrator's grant. A forced removal of the last usable administrator rolled back under the serialized write boundary.
- The first full run exposed an older session fixture that expected panel access without a grant. The corrected fixture uses the real login cookie and an explicit panel grant. The assistant observed **75 focused tests with 3,947 assertions** and **519 full serial tests with 13,363 assertions** on rerun, both with zero skips. Pint, PHP lint, codebase map validation, whitespace checks and disposable Compose cleanup passed.
- [Step 58](#step-58--test-policies-and-bootstrap-safety) provides permanent coverage.

### Step 58 — Test policies and bootstrap safety

**Type:** Tests for Step 57. **Prerequisite:** Its implementation diff and immediate checks accepted.

**Status:** Completed — 2026-12-14. See the [completion record](#step-58-completion-record).

**New or extended coverage:** Exercise authorized/denied operations directly and through available endpoints. Exercise both the reusable setup operation and its operator entry point. Verify explicit scope selection, retry after interrupted setup without duplicate grants or catalogue entries, missing local user rejection, and context restoration on success and failure. Use matching user IDs across platform and tenant databases and assert that only the account in the explicitly selected scope gains access. Verify last-administrator protection and recovery guidance without hidden bypasses. Test permission-based panel admission and denial, including direct actions and updates. Exercise last-administrator protection through user changes, role edits, and permission revocation.

**Completion evidence:** Test diff, focused execution results, and any specified process/browser evidence. Investigate failures in the preceding implementation before advancing; the pair is complete only after review and passing required checks.

### Step 58 completion record

**Completed:** 2026-12-14. **Pair status:** Steps 57–58 complete. This closes the twenty-ninth implementation and testing pair.

**Implementation instructions:** [Step 58 — Test policies and bootstrap safety](../../../implementations/step-2-core-foundation-and-access-management/step-58-test-policies-and-bootstrap-safety.md).

- The 14 new cases cover the bootstrap operation and Artisan command, policy decisions, protected writes and both panels. Matching user IDs across the platform and two tenants verify that only the selected account receives the administrator grant. The tests check missing accounts, retry after partial setup without duplicates, refusal to elevate another holder and restoration of the caller's context on success and failure.
- Policy tests cover legacy permission name collisions, self-escalation and administrator succession. Separate rollback cases verify that deleting the last administrator, invalidating credentials, removing the assignment, renaming the role or revoking panel access cannot leave the scope without a usable administrator.
- Both panels reject login without a grant. After revocation, signed Livewire updates and saves return 403 and leave the stored language unchanged.
- The assistant observed **18 dedicated tests with 1,136 assertions**, **89 related tests with 4,516 assertions**, and **533 full serial tests with 13,932 assertions**, all with zero skips. Pint, PHP lint, codebase map and signature validation, whitespace checks and cleanup of both disposable Compose projects passed.
- [Step 59 — Record scoped Core audit history](#step-59--record-scoped-core-audit-history) was the planned successor. The original sequence stopped here.

### Step 59 — Record scoped Core audit history

**Type:** Implementation. **Prerequisite:** Step 58 verified.

**Status:** Archived proposal. Audit work continues in Phase 3, section 3.15.

**Affected areas:** Core audit writer and separately scoped central and tenant audit migrations.

**Work:** Add an append-only Core audit writer with explicit scope. Store platform changes centrally and tenant changes in their owning tenant database, using the existing migration paths. Record an action, actor identity and its scope, target identity, timestamp, and a safe description of the change. Where a platform operator initiates a tenant change, record platform actor provenance explicitly without a cross-database foreign key or a matching-ID lookup. Use a stable operation identifier to correlate related records across databases and prevent duplicate success records on retry. Record local state changes and their audit records together where they share a database. Each cross-database workflow must report completion only after its required events can be reconciled safely. Keep passwords, hashes, tokens, and secret values out of event payloads. Supply the testable writer for the succeeding Core operations. Optional modules can use the writer when their lifecycle is implemented.

**Acceptance:** Audit records identify the actor, target, and change in the correct scope and survive retries without duplicate entries.

**Immediate checks:** Verify the writer in the three disposable scopes and verify the existing migration boundaries. Step 60 owns permanent coverage.

### Step 60 — Test scoped Core audit history

**Type:** Tests for Step 59. **Prerequisite:** Its implementation diff and immediate checks accepted.

**New or extended coverage:** Verify fresh setup and upgrades in central and on both tenant servers. Use matching actor and target IDs across scopes, and verify local entries and explicit platform actor provenance for a tenant event. Verify safe event fields, stable operation correlation, duplicate retry handling, and atomic local mutation and audit failure behavior. Verify unrelated scopes have no new records and the caller’s context is restored.

**Completion evidence:** Test diff, focused results, and scoped migration and cleanup evidence.

### Step 61 — Enforce and manage tenant-wide access

**Type:** Implementation. **Prerequisite:** Step 60 verified.

**Affected areas:** Central tenant access state, Core request routing and Livewire admission, and an operator Artisan command.

**Work:** Persist independent onboarding and operator holds centrally. Existing tenants retain access on upgrade. Step 63 creates new operator-onboarded tenants with their onboarding hold in place before the registration becomes accessible to tenant requests. Implement a reusable access decision and enforce it after central host resolution and before tenant database work on tenant application requests, including login, protected pages, direct endpoints and shared Livewire updates. Check each request, including requests using existing sessions. Preserve platform operator access so an authorized operator can recover credentials and manage tenant holds. Keep existing internal maintenance entry points available in their explicit scopes.

Expose authorized block and restore operations through a thin Artisan command. Require a specific tenant, actor and reason. The operator command changes only the operator hold. Only the owning onboarding flow may clear the onboarding hold when its readiness conditions are met. Restore effective access only when no hold remains. Serialize changes for the tenant and use the audit writer to record the affected hold, before/after state, actor and reason in the central database. Make replay of a completed operation safe without reverting a newer hold or duplicating its audit event. Future billing rules can use their own hold source.

**Acceptance:** Tenant access changes take effect on the next tenant request, including existing authentication sessions. Clearing one hold leaves the other effective. Platform operator access and other tenants remain available.

**Immediate checks:** Exercise block and restore through Artisan and demonstrate denial before tenant database work. Step 62 owns permanent coverage.

### Step 62 — Test tenant-wide access holds

**Type:** Tests for Step 61. **Prerequisite:** Its implementation diff and immediate checks accepted.

**New or extended coverage:** Verify existing-tenant upgrade behavior, effective access with either hold and with both holds, and permitted restoration after the final hold is cleared. Exercise guest, login, signed-in, direct route, and shared Livewire requests, including stale sessions and cached routes. Verify a held tenant can receive the access denial even when its assigned server is unavailable. Exercise authorized and denied Artisan changes, missing reason, concurrent changes and stale retries, exact audit entries, and unchanged access for the platform and the other tenant.

**Completion evidence:** Test diff, focused results, and scope, audit and cleanup evidence.

### Step 63 — Establish tenant ownership and operator onboarding

**Type:** Implementation. **Prerequisite:** Step 62 verified.

**Affected areas:** Platform tenant registry and central migrations, tenant-local users, the existing Core provisioner and administrator setup operation, and a thin Artisan command.

**Work:**

1. Record the designated platform owner and initiating platform user on the central tenant registration using local foreign keys. The initiating user is the owner in self-service. Require an explicit owner when an operator acts on someone’s behalf. Preserve existing tenants on upgrade and require explicit owner assignment for legacy registrations. Protect linked platform records from deletion that would orphan the ownership or attribution. Steps 67–70 supply separate recovery and ownership-transfer operations.
2. Add a callable Core onboarding operation and expose it through a thin operator Artisan command. Validate the explicit platform actor and owner in central context and enforce authorization for acting on behalf of another user. For fresh onboarding, reuse the existing provisioner and selected-server rules. Persist the onboarding hold with the new central registration before the tenant domain can serve application requests. Create the designated owner’s independent local account before any other account is provisioned in a new tenant and grant it administrator access through Step 57. Record the local account identifier together with the tenant identity so retries can find the designated account without a cross-database foreign key. Provide a secure interactive initial credential path for the operator. Keep credentials out of CLI arguments, logs, and results. Reuse or attach an existing tenant-local account only through an explicit legacy adoption operation with both the tenant and local account selected. Preserve its existing access and data. Never infer ownership or adopt an account or tenant solely from matching IDs, emails, or subdomains.
3. Bind retries to the same tenant and designated owner. Define how ownership and local account progress are recorded or reconciled across the two databases. Serialize conflicting attempts so a concurrent request cannot take over the registration or create a second owner. Resume after provisioning, owner creation, or the administrator grant. Preserve the assigned server, recorded initiator, credentials, and existing resources on retry. Reject conflicts without mutating either scope. Restore the caller’s context on success and failure.
4. Return a safe outcome that distinguishes completed Core setup from incomplete setup. Report Core setup complete only after the owner relationship, local administrator grant and required correlated audit records are confirmed. The operator onboarding flow may open access by clearing only the onboarding hold after those checks. Milestone 4 reuses Core setup outcomes and controls when its automated flow clears the onboarding hold after production readiness checks. It supplies authorized Filament actions, background orchestration, automatic credential setup and invitations, and uses milestone 3 for module initialization.

**Acceptance:** An operator can take a new tenant from provisioning to a sign-in-ready owner through Artisan on either server. Platform ownership and local administrator access are independently explicit. Retries converge without duplicate records or grants.

**Immediate checks:** Exercise the command on disposable fixtures and run the existing provisioning and administrator-bootstrap regressions. Step 64 owns permanent coverage.

### Step 64 — Test tenant ownership and operator onboarding

**Type:** Tests for Step 63. **Prerequisite:** Its implementation diff and immediate checks accepted.

**New or extended coverage:** Exercise both the service and Artisan entry point with disposable tenants on both PostgreSQL servers. Cover self-service attribution, an operator acting on behalf of another platform user, and a legacy tenant with existing users and no owner. Verify explicit adoption, preserved legacy data, and rejection of implicit matches and conflicting owner or target requests. Verify initial access denial, correlated ownership and local administrator audit history, and that the first local account can sign in to `/workspace` after the onboarding hold is cleared. Verify clearing it preserves an operator hold. Exercise failures after provisioning, after owner creation, and after the grant, including a conflict between concurrent attempts. Assert safe resume, stable owner and creator attribution, unchanged assigned server, context restoration, no duplicate records or grants, no leaked credentials, and no false completion. Confirm unrelated tenants and their accounts stay isolated.

**Completion evidence:** Test diff, focused execution results, and disposable environment evidence. Resolve findings before advancing.

### Step 65 — Suspend and restore local user access

**Type:** Implementation. **Prerequisite:** Step 64 verified.

**Affected areas:** Separate central and tenant user migrations, Core Security authentication and authorization, and the existing guard and session boundaries.

**Work:** Add a persisted suspension state to both user schemas using their existing migration scopes and keep existing accounts active on upgrade. Provide authorized Core operations that resolve the actor and target in the owning database. Preserve the user row, credentials, role assignments, and local references. Use Step 57’s last-usable-administrator rule for suspension, including concurrent changes to accounts, roles, and permissions that could otherwise leave a scope without an administrator. Treat suspended administrators as unusable when evaluating those changes.

Audit suspension and restoration in the owning database. Enforce suspension through the owning guard and provider for sign-in and existing authenticated requests. Revoke previously issued sessions and any remember-me credentials for the target account within its scope. Apply the boundary on protected HTTP requests and direct Livewire actions. A session issued before suspension must remain invalid after restoration, even if it made no request while the account was suspended. Restoration permits a fresh login. Expose the revocation operation to credential recovery in Step 67. Retain the other scopes’ sessions and identities, including matching IDs and emails. Steps 71 and 73 expose the operations in their respective panels.

**Acceptance:** An authorized administrator can suspend and restore only accounts within the selected scope. A suspended account retains its records and loses access by the next protected request. Restoration requires fresh authentication. The last usable administrator remains available.

**Immediate checks:** Run existing authentication and authorization checks and demonstrate the acceptance behavior. Step 66 owns permanent coverage.

### Step 66 — Test account suspension and restoration

**Type:** Tests for Step 65. **Prerequisite:** Its implementation diff and immediate checks accepted.

**New or extended coverage:** Use platform and two-tenant accounts with matching IDs and emails. Verify fresh and upgrade schema behavior, denied wrong-scope and unauthorized operations, rejected login and remembered authentication, and denial on the next protected request and direct Livewire action for a previously signed-in account. Preserve a second pre-suspension session without making a request during suspension, then verify restoration does not revive it. Verify a fresh login succeeds after restoration and unrelated accounts and sessions retain access. Verify the user row and existing access assignments survive suspension, and exercise last-administrator protection when suspension competes with another change that could remove access.

**Completion evidence:** Test diff and focused results, including the cross-context and session cases. Resolve findings before advancing.

### Step 67 — Recover scoped account credentials through Artisan

**Type:** Implementation. **Prerequisite:** Step 66 verified.

**Affected areas:** Core Security credential updates, scoped session revocation, audit history, and a thin operator Artisan command.

**Work:** Provide a reusable, authorized operator recovery operation for one explicitly selected platform or tenant-local account. Resolve the actor and target in their declared scopes. Accept a validated replacement credential through a hidden interactive prompt or the trusted service interface. Use the existing hashing behavior and keep credentials out of arguments, logs, audit payloads and results. Reuse Step 65’s scoped revocation so existing sessions and remember-me tokens cannot resume access. Audit the recovery and record the operator and reason without secret values. Keep a retry from overwriting a newer credential or adding a duplicate success event. Preserve account suspension, roles, tenant ownership and all tenant holds. Operator recovery must remain available for the target account through the explicitly authorized maintenance path while a tenant hold is active. Milestone 4 owns invitations and automated credential delivery.

**Acceptance:** Only the selected account’s credential and authentication sessions change. A fresh sign-in with the replacement credential works when the account and tenant are eligible.

**Immediate checks:** Exercise recovery on disposable platform and tenant accounts. Step 68 owns permanent coverage.

### Step 68 — Test operator credential recovery

**Type:** Tests for Step 67. **Prerequisite:** Its implementation diff and immediate checks accepted.

**New or extended coverage:** Exercise the service and command with matching account IDs and emails across platform and two tenants. Verify denied actors and wrong targets, prior password rejection, replacement password acceptance, and invalidation of existing and idle sessions and remember-me tokens. Verify that a recovery while the tenant is held leaves the hold effective, an independently suspended account remains suspended, roles and ownership stay intact, and another scope’s credentials and sessions still work. Verify audit fields, safe retry, and failure behavior without leaking secrets.

**Completion evidence:** Test diff, focused results, and scope, revocation and audit evidence.

### Step 69 — Transfer tenant ownership through Artisan

**Type:** Implementation. **Prerequisite:** Step 68 verified.

**Affected areas:** Central tenant ownership, tenant-local administrator verification, Core audit history, and an operator Artisan command.

**Work:** Provide an authorized reusable operation and thin Artisan command requiring the tenant, expected current owner, new platform owner, corresponding local account, actor, and reason. Verify the new platform owner and the selected account explicitly. Verify in the assigned tenant database that the local account is active and has usable administrator access. Determine account eligibility independently of tenant-wide holds, which remain unchanged. Reject conflicting or stale ownership requests and preserve the original creator. Serialize ownership transitions and coordinate the eligibility check with operations that could remove the new owner’s administrator access. Commit central ownership and its audit record together. A failure before commit leaves the prior owner in place. A retry after commit reports the existing result without transferring again or duplicating its audit event. The former owner loses ownership-based authority. Transfer preserves existing tenant-local role grants, including any administrator grant. Revoking a grant requires the usual authorized tenant-local access change.

**Acceptance:** An authorized operator can transfer ownership to an eligible, explicitly selected successor. Ownership and actor history are correct, the tenant retains usable administration, and effective tenant access remains governed by its holds.

**Immediate checks:** Exercise one successful transfer and one failed or stale attempt. Step 70 owns permanent coverage.

### Step 70 — Test tenant ownership transfer

**Type:** Tests for Step 69. **Prerequisite:** Its implementation diff and immediate checks accepted.

**New or extended coverage:** Verify authorized transfer on both tenant servers, refusal of unrelated or matching-only accounts and ineligible successors, and denial for unauthorized actors. Exercise stale and concurrent transfer requests, interrupted verification before commit and retry after success. Verify correct central ownership/local-account linkage, preserved creator attribution and existing tenant-local grants, no unplanned session or credential changes, unchanged holds, and one audit transition with previous/current owner and actor provenance.

**Completion evidence:** Test diff and focused results, including failure, concurrency, and audit evidence.

### Step 71 — Add platform user administration

**Type:** Implementation. **Prerequisite:** Step 70 verified.

**Affected areas:** Core Security platform-facing user resources, forms, policies, and navigation registration.

**Work:** Provide listing, creation, and editing of central accounts plus authorized role assignment. Validate input and password handling; avoid unrelated profile/invitation workflows. Resolve the acting user, target account, and assignable roles in central context before authorization and mutation. Expose only permitted actions, including suspension and restoration through Step 65. Keep navigation and action authorization consistent. Ship labels, messages, and validation in the initially supplied Arabic/English catalogues while keeping resource behavior independent of the configured language set; apply existing direction and formatting conventions. Apply Step 57 policies to every direct action in the current panel context.

**Acceptance:** Platform administrators manage central accounts through the platform panel; denied actions cannot execute through crafted requests.

**Immediate checks:** Run the existing focused checks for the affected areas and demonstrate the acceptance behavior. New coverage is delivered separately in Step 72.

### Step 72 — Test platform user administration

**Type:** Tests for Step 71. **Prerequisite:** Its implementation diff and immediate checks accepted.

**New or extended coverage:** Create component/HTTP tests for permitted create/edit/role assignment, validation failures, self-escalation attempts, and direct forbidden actions. Verify central writes only and tenant users cannot invoke these resources. Exercise the suspension and restoration actions and their denied paths. Exercise translated validation and representative permitted/denied actions across configured test locales, with manual RTL/LTR layout checks where relevant.

**Completion evidence:** Test diff, focused execution results, and any specified process/browser evidence. Investigate failures in the preceding implementation before advancing; the pair is complete only after review and passing required checks.

### Step 73 — Add tenant user administration

**Type:** Implementation. **Prerequisite:** Step 72 verified.

**Affected areas:** Core Security tenant-facing user resource registration and shared reusable form/action behavior.

**Work:** Reuse appropriate user-management components while keeping context enforcement explicit. Tenant administrators list/create/edit users and assign allowed roles only within their tenant. Expose authorized suspension and restoration through Step 65. Resolve the acting user, target account, and assignable roles inside that tenant before authorization and mutation. Do not accept caller-supplied database/server/tenant identifiers to retarget a mutation. Ship labels, messages, and validation in the initially supplied Arabic/English catalogues while keeping resource behavior independent of the configured language set; apply existing direction and formatting conventions. Apply Step 57 policies to every direct action in the current panel context.

**Acceptance:** Tenants on different servers can manage their own users independently, including matching record IDs and email addresses.

**Immediate checks:** Run the existing focused checks for the affected areas and demonstrate the acceptance behavior. New coverage is delivered separately in Step 74.

### Step 74 — Test tenant user administration

**Type:** Tests for Step 73. **Prerequisite:** Its implementation diff and immediate checks accepted.

**New or extended coverage:** Create A/B component/request tests covering allowed writes, validation, role assignment, unauthorized actors, and cross-host/record attempts. Assert both the intended result and absence of changes in central/the other tenant, including for suspension and restoration. Exercise translated validation and representative permitted/denied actions across configured test locales, with manual RTL/LTR layout checks where relevant.

**Completion evidence:** Test diff, focused execution results, and any specified process/browser evidence. Investigate failures in the preceding implementation before advancing; the pair is complete only after review and passing required checks.

### Step 75 — Add role and permission administration

**Type:** Implementation. **Prerequisite:** Step 74 verified.

**Affected areas:** Core Security role resources, permission selection, policies, and panel plugin registration.

**Work:** Expose local role management and assignment of the fixed Core permission catalogue. Reuse resources where safe while enforcing each panel boundary. Keep permission creation tied to deployed capabilities; do not build optional-module permission discovery or tenant activation UI yet. Apply last-administrator protections and local cache invalidation. Ship labels, messages, and validation in the initially supplied Arabic/English catalogues while keeping resource behavior independent of the configured language set; apply existing direction and formatting conventions. Apply Step 57 policies to every direct action in the current panel context.

**Acceptance:** Authorized administrators change access only in their current scope; newly granted/revoked permissions take effect without a worker restart.

**Immediate checks:** Run the existing focused checks for the affected areas and demonstrate the acceptance behavior. New coverage is delivered separately in Step 76.

### Step 76 — Test access-management UI

**Type:** Tests for Step 75. **Prerequisite:** Its implementation diff and immediate checks accepted.

**New or extended coverage:** Cover role create/edit/delete or protected rejection, forbidden permission assignment, unauthorized direct actions, and effective revocation on the next authorization check in a reused process, including for an already signed-in user. Exercise both panels and matching IDs across servers; verify navigation visibility complements rather than replaces policy enforcement. Exercise translated validation and representative permitted/denied actions across configured test locales, with manual RTL/LTR layout checks where relevant.

**Completion evidence:** Test diff, focused execution results, and any specified process/browser evidence. Investigate failures in the preceding implementation before advancing; the pair is complete only after review and passing required checks.

### Step 77 — Implement the minimum scoped settings store

**Type:** Implementation. **Prerequisite:** Step 76 verified.

**Affected areas:** Core Settings classes, central/tenant storage migrations, configuration defaults, and cache lifecycle.

**Work:** Use Aureus settings organization as the starting point. For this plan, limit the initial concrete settings to administration display name, default locale, and display timezone, independently owned by platform and each tenant. Store values in the owning database; use explicit defaults and validation. Place tenant settings migrations in Core's tenant directory and run fresh/existing-tenant upgrades through the shared eligible path set; keep central settings migrations separate. Inspect upstream before choosing storage integration; additional settings packages require a justified dependency decision rather than an automatic import. Supply the owning scope’s persisted default to the existing locale resolver below the current-user preference added in Step 49; do not create a second resolution mechanism. Keep Aureus query/session-first precedence intact: supported query → supported session → supported current-user preference → supported owning-scope default → application default. This scope-default insertion is a CrownFalcon extension, not upstream behavior. Document package ownership and namespacing of setting definitions and their separate panel contributions. Implement only the three Core settings here; optional-plugin setting availability and lifecycle integration remain roadmap Step 3, without a universal settings scanner. Before the owning settings table exists during an upgrade, use application defaults for presentation and require the migration before settings writes.

**Acceptance:** Settings have typed, validated values and isolated storage/cache. The persisted setting supplies the owning-scope default ahead of the application default. Supported query, session, and current-user preferences retain their higher locale precedence. Tenant settings never inherit platform custom values implicitly. Locale choices are limited to supported translations; database timestamps remain unchanged.

**Immediate checks:** Run the existing focused checks for the affected areas and demonstrate the acceptance behavior. New coverage is delivered separately in Step 78.

### Step 78 — Test settings defaults, persistence, and isolation

**Type:** Tests for Step 77. **Prerequisite:** Its implementation diff and immediate checks accepted.

**New or extended coverage:** Create tests for missing values/defaults, valid persistence, unsupported locale/timezone and invalid display-name input. Warm matching setting keys in central/A/B and switch requests/workers; prove values never cross contexts. Verify existing-tenant migrations and per-scope invalidation. Verify actual query → session → user preference → owning-scope default → application default resolution, including disabled-locale preferences, null/stale preferences, and immediate default changes without overriding explicit user choices. Verify presentation uses application defaults before the owning settings table exists.

**Completion evidence:** Test diff, focused execution results, and any specified process/browser evidence. Investigate failures in the preceding implementation before advancing; the pair is complete only after review and passing required checks.

### Step 79 — Expose and apply basic settings

**Type:** Implementation. **Prerequisite:** Step 78 verified.

**Affected areas:** Core Settings pages, authorization, and panel request presentation context.

**Work:** Provide a settings page in each panel guarded by its local settings permission. Apply display name to administration branding, locale to supported UI translation, and timezone to display formatting. Reset presentation state on context teardown. Do not add email delivery, company accounting settings, public registration, invitations, or password-reset switches without implementing their full behavior separately. Administer existing localization defaults rather than introducing localization here. Pass the owning scope’s timezone to the existing display formatter. Preserve Gregorian formatting, stored timestamps, and the application-wide timezone.

**Acceptance:** Authorized changes persist and visibly affect only the owning administration area. Unauthorized users cannot save through direct actions; a reused process does not retain a previous tenant’s locale/timezone.

**Immediate checks:** Run the existing focused checks for the affected areas and demonstrate the acceptance behavior. New coverage is delivered separately in Step 80.

### Step 80 — Test settings administration and visible behavior

**Type:** Tests for Step 79. **Prerequisite:** Its implementation diff and immediate checks accepted.

**New or extended coverage:** Create component/request tests for permitted and denied updates, validation, effective branding/locale/timezone, and post-switch restoration. Cover central and two-server tenants with identical setting keys. Include a brief manual browser check of each panel’s updated presentation. Confirm changes to default locale affect requests without supported query/session/user preferences, preserve explicit choices, and update RTL/LTR presentation without leaking to other scopes. Verify a display timezone change affects formatting while preserving stored timestamps and the application-wide timezone.

**Completion evidence:** Test diff, focused execution results, and any specified process/browser evidence. Investigate failures in the preceding implementation before advancing; the pair is complete only after review and passing required checks.

### Step 81 — Complete fresh-setup and upgrade integration

**Type:** Implementation. **Prerequisite:** Step 80 verified.

**Affected areas:** Core installation/upgrade wiring, existing setup scripts, and any narrowly required integration fixes.

**Work:** Document separate fresh and upgrade sequences. For fresh setup, run central setup, bootstrap the platform administrator through Step 57, and run the Step 63 Artisan command to provision and onboard one tenant on each server. Document how to resume after provisioning when Core owner setup is incomplete. For upgrade, start with an existing pre-Core tenant on the historical primary. Apply central migrations and placement backfill, then upgrade the tenant by explicit ID on its stored server. Preserve effective permissions, data, migration history, and queued work. Bootstrap required administrators and provision a new secondary tenant after the upgrade. Verify setup, provisioning, maintenance, and pending checks all retain the shared tenant path-set contract and keep production eligibility Core only until roadmap Step 3. Fix only integration gaps exposed by this walkthrough. Preserve queued work and existing data; never use a destructive reset as an upgrade strategy. Verify shared provider declarations, ordinary Laravel hooks, and separate Filament registration still compose without duplicate registration or a tenant-dependent route cache. Retain the explicit command/job and scheduler handoff contracts; do not introduce new optional-module infrastructure during integration.

**Acceptance:** Both paths reach a usable Core with platform access and independent tenant administration. Setup is repeatable and does not require Website/Blog or optional-state tables.

**Immediate checks:** Run the existing focused checks for the affected areas and demonstrate the acceptance behavior. New coverage is delivered separately in Step 82.

### Step 82 — Test fresh setup and existing-install upgrade

**Type:** Tests for Step 81. **Prerequisite:** Its implementation diff and immediate checks accepted.

**New or extended coverage:** Reuse the disposable infrastructure checks and historical data and queue fixtures. For fresh setup, use the real central setup and provisioning entry points, provision on both servers, bootstrap access, and verify one authorized operation in central/A/B. Interrupt the Step 63 command after provisioning commits and retry via the same command. Verify the tenant registration, database, and assigned server are reused, the owner can sign in, and there are no duplicate accounts or grants. Include explicit owner adoption on a legacy tenant while preserving its existing users. For upgrade, start with a pre-Core tenant on the historical primary. Verify preservation of its data, placement, migration history, effective central permissions, and queued work. Provision a new secondary tenant and verify both tenants can independently authenticate and administer their own data. Retain evidence that migration execution and pending checks share the resolver, include every eligible test-package directory, and exclude deployed-but-ineligible and central-only paths; optional-module activation remains outside this feature. Retain cached-route and panel-contribution evidence from Steps 20 and 52 alongside command/job registration and restoration evidence from Step 24. Use one test-only package to verify that Core’s conventions compose. Give it a declared route, an explicit Filament panel contribution, a namespaced translation, and a tenant migration. Check that the route and panel contribution are registered once after cache building and across tenant contexts, and that the translation resolves through normal package loading. Make its migration path explicitly eligible for one tenant and ineligible for another. Verify that migration execution and pending checks agree in both contexts. Milestone 3 supplies production eligibility through optional-module activation.

**Completion evidence:** Test diff, focused execution results, and any specified process/browser evidence. Investigate failures in the preceding implementation before advancing; the pair is complete only after review and passing required checks.

### Step 83 — Close remaining Core integration gaps

**Type:** Integration review and implementation fixes if needed. **Prerequisite:** Step 82 verified.

**Affected areas:** Only Core integration seams identified by the completed coverage matrix; operator verification instructions in the eventual step output.

**Work:** Reconcile all accepted task criteria against observed results. Finish any necessary boundary and context cleanup so provisioning, audit, access holds, owner transfer, credential recovery, roles, and settings compose correctly. Verify that an assigned-server outage remains isolated. Keep optional lifecycle APIs minimal and document the Step 3 handoff: deployed code loading and a shared per-operation tenant migration-path resolver exist; tenant activation does not. Roadmap Step 3 must extend that resolver with tenant-specific active-plugin eligibility and dependency ordering, and use explicit activation setup for newly selected plugins and dependencies. It must reuse the same eligible-path policy for normal migration execution and pending checks instead of adding a second runner or treating all discovered package paths as eligible. If no code gap remains, this step is a verification/integration handoff rather than an artificial refactor. Audit the resource contract below against the earlier owning pairs and hand off explicit gaps to their owning milestone. This step must not introduce a new loader, resource framework, or optional lifecycle implementation. Substantial new requirements require a separately approved implementation/testing pair in the unstarted sequence.

**Acceptance:** All twelve roadmap tasks have implementation and test evidence. Scope exclusions remain explicit; no claim of production deployment readiness or optional module activation is made.

**Immediate checks:** Run the existing focused checks for the affected areas and demonstrate the acceptance behavior. New coverage is delivered separately in Step 84.

### Step 84 — Test the complete Core journey and close the feature

**Type:** Final integration tests. **Prerequisite:** Accepted Step 83 verification and handoff, including the implementation diff and immediate checks if Step 83 required a fix.

**New or extended coverage:** Add the final cross-capability scenario: provision A/B on different servers, authenticate matching identities, administer isolated users/roles/settings, suspend and restore an account, revoke access, switch a reused worker, encounter one server outage, and recover. Reuse dedicated worker, outage, authorization, and locale tests for detailed branches. Run the full serial regression and infrastructure lifecycle checks, formatting/build checks as applicable, and documented browser checks; resolve all findings before completion. Include users with matching IDs and different configured locales (Arabic, English, and a third test locale), distinct tenant defaults, guest language selection, translated validation, RTL/LTR browser checks, and locale restoration after an outage.

**Operator onboarding and recovery scenario:** Provision tenant A under its onboarding hold through Step 63 while tenant B remains available. Verify A’s tenant routes and Livewire actions are denied until the explicitly assigned owner is established and the onboarding workflow opens access. Sign in as the owner, retain an active and an idle session, then apply an operator hold with a reason through Step 61. Recover the owner’s credential through Step 67 while the hold is active. Verify that recovery preserves the hold and owner, and that A remains blocked while B and platform operator access continue to work. Restore access by clearing the operator hold through a separately authorized action. Verify that the old sessions and remember-me credentials still fail, the old password fails, and the replacement credential signs in. Verify correctly scoped, correlated audit records for onboarding, access changes and recovery, with actor and reasons present where applicable and no credentials or duplicate success events.

**Completion evidence:** Final test diff, full regression and infrastructure results, and any required build, formatting, and browser evidence. Close the feature after all required checks pass and review findings are resolved.

## Resource registration and availability contract

**Approved planning decision — 2026-11-01.** Originally adopted for then-unstarted Steps 17–72; completed Steps 01–16 remain historical and unchanged. Steps 17–18 have since implemented and tested the migration-path foundation; see the [Step 18 completion record](#step-18-completion-record). Steps 19–20 established and tested Core route registration and request wiring. Steps 21–22 moved the remaining custom isolation behavior and established additional isolation coverage. Steps 23–24 moved queue/command ownership and verified historical job compatibility and registration. Steps 25–34 completed the shared provisioning, retry and recovery, server configuration, placement, and two-server fixture pairs. Steps 35–36 completed the server-aware provisioning pair. Step 37 implemented placement-aware tenant request connections. Steps 37–38 completed the cross-server request routing pair. Step 39 implemented placement-aware tenant maintenance. Steps 39–40 completed the server-aware maintenance pair. Step 41 implemented safe queue worker context switching. Steps 41–42 completed the worker context switching pair. Step 43 implemented controlled assigned-server failures. Steps 43–44 completed the assigned-server outage and recovery pair. Steps 45–56 are complete. Steps 57–84 remain unstarted. This contract describes requirements, not completion evidence for future work. The shared provider remains a thin Spatie extension; Core registration and migration integration do not implement a tenant-aware optional-module lifecycle.

Follow Aureus's shared package provider, package declarations, and separate Filament plugin structure. Use ordinary Laravel provider hooks for bindings, listeners, observers, components, and assets; introduce a named contribution registry only when a concrete consumer needs it. Do not build a universal directory scanner or a second package loader. Namespaces and registration ownership must prevent collisions and duplicates.

Registration describes deployed capabilities and remains stable across tenants and cached routes. Roadmap milestone 3 checks optional-module availability at execution boundaries using the current tenant, independently of user authorization. That includes direct routes/actions, command execution, listener/observer side effects, queued work, and panel access; hiding navigation alone is insufficient. Core remains usable without optional-state tables. Milestone 2 must not provide an allow-all placeholder for optional packages.

| Resource                                                   | Milestone 2 owning steps and bounded output                                                   | Milestone 3 extension                                                                                        |
| ---------------------------------------------------------- | --------------------------------------------------------------------------------------------- | ------------------------------------------------------------------------------------------------------------ |
| Tenant migrations                                          | 17–18: shared eligible path resolver; 25–44 preserve it across provisioning/server operations | Tenant state, dependency order, explicit activation setup, same eligibility for execution and pending checks |
| Routes and middleware                                      | 19–20: package declarations, stable cached registration, Core request boundaries              | Current-tenant availability at request execution                                                             |
| Commands, jobs, listeners, observers, bindings             | 23–24: existing ownership and registration, explicit central/tenant targeting and restoration | Optional-module execution guards, scoped state, deactivation behavior for queued/in-flight work              |
| Scheduled tasks                                            | 23–24: document central/tenant execution contract; no new scheduler engine                    | Eligible tenant selection, availability recheck, overlap/retry policy and per-tenant cleanup                 |
| Filament resources, pages, widgets, navigation and actions | 51–52: separate Core plugin and explicit panel contributions; 71–76 authorized Core screens   | Optional contributions with runtime admission and direct-action protection                                   |
| Permissions, policies and setup seeders                    | 53–58, 65–76: fixed Core catalogue, scoped bootstrap and authorization                               | Package permission contributions and explicit activation/setup hooks; activation does not grant users access |
| Audit and tenant access | 59–62: scoped audit writer and tenant-wide access holds | Reuse audit for module lifecycle changes and enforce module availability independently of tenant-wide admission |
| Settings                                                   | 77–80: three scoped Core settings and separate UI contributions                               | Optional-package definitions and availability integrated with lifecycle                                      |
| Views, translations, components and assets                 | Reuse existing conventions through ordinary provider/package hooks; preserve Steps 07–14      | Keep registration stable; enforce access on the capabilities consuming them                                  |

Each owning pair must specify its Core behavior, future package contribution convention, tenant boundary, milestone exclusions, and observable verification. Test-only package contributions prove extensibility without adding production activation state. Integration Steps 81–84 verify composition and the handoff, rather than postponing architecture until Step 83. Keep the current 84-step sequence for these bounded refinements; if generation exposes substantial additional behavior, revise only the unstarted sequence with an explicit implementation/testing pair before generating it.

**Research basis:** Aureus revision `438ceae32b6cd381cfca3d4731c48a7318bb2fb1`: [shared provider](https://github.com/aureuserp/aureuserp/blob/438ceae32b6cd381cfca3d4731c48a7318bb2fb1/plugins/webkul/plugin-manager/src/PackageServiceProvider.php), [package declarations and global installed state](https://github.com/aureuserp/aureuserp/blob/438ceae32b6cd381cfca3d4731c48a7318bb2fb1/plugins/webkul/plugin-manager/src/Package.php), and [separate Blog Filament plugin](https://github.com/aureuserp/aureuserp/blob/438ceae32b6cd381cfca3d4731c48a7318bb2fb1/plugins/webkul/blogs/src/BlogPlugin.php). Adopt the structure, replacing global installed-state decisions with CrownFalcon's tenant-aware execution policy in milestone 3. The inspected loader did not establish a unified tenant-aware jobs/scheduling mechanism; those semantics require explicit design and tests.

## Minimum settings decision

The three settings in steps 77–80 are the bounded starting scope, not previously implemented capabilities. Localization itself is established in steps 07–14; these later steps add database-backed scope defaults and their administration UI. Each has platform and tenant instances:

| Setting                     | Owner and storage                | Default                       | Validation                                       | Observable use                                                                     |
| --------------------------- | -------------------------------- | ----------------------------- | ------------------------------------------------ | ---------------------------------------------------------------------------------- |
| Administration display name | Current platform/tenant database | Application name              | Required nonblank bounded string                 | Current panel branding                                                             |
| Default locale              | Current platform/tenant database | Configured application locale | Member of the configured enabled-locale registry | Default when no supported query, session choice, or current-user preference exists |
| Display timezone            | Current platform/tenant database | Application timezone          | Valid timezone identifier                        | Display formatting only                                                            |

User language preference is separate from these administrator settings: it belongs to the current user record and can be changed by that user. Query-based choices for guests and authenticated users belong to the current boundary’s session and override saved user preferences. Saving a changed profile language updates that user record and synchronizes the session/current locale; changing a scope default never overwrites explicit choices. Use the current scope’s settings permission for default-setting writes. Keep storage timestamps and scheduled execution semantics unchanged. If upstream inspection suggests a better minimum, resolve the concrete list before generating step 77 and update this plan only when requested; do not silently expand it. Aureus’s organization is a starting point, not a requirement to import all its settings or dependencies.

## Required integration evidence matrix

| Requirement                                                                                      | Primary test steps     | Final confirmation |
| ------------------------------------------------------------------------------------------------ | ---------------------- | ------------------ |
| Translation loading, fallback, locale precedence and guest persistence                           | 08, 10                 | 84                 |
| Locale restoration in requests and reused workers                                                | 12, 42, 50             | 84                 |
| Configurable multilingual presentation, validation and RTL/LTR                                   | 14, 52, 72, 74, 76, 80 | 84                 |
| Loader transition and mandatory Core without optional state                                      | 02, 04, 06             | 82, 84             |
| Central/tenant migration separation and old migration identities                                 | 16, 18                 | 82                 |
| Shared eligible tenant migration path sets across execution, health checks, and server selection | 18, 26, 36, 40         | 82                 |
| Stable package route registration and cached Core boundaries                                     | 20                     | 82, 84             |
| Separate Filament contributions and direct endpoint authorization                                | 52, 58, 72, 74, 76         | 84                 |
| Command/listener registration and explicit existing job scope/restoration                        | 24, 42                 | 82, 84             |
| Existing infrastructure behavior and queued payload compatibility                                | 20, 22, 24             | 82                 |
| Shared production/development service and command-only environment guard                         | 26                     | 84                 |
| Provisioning retries, concurrency, cleanup, central restoration                                  | 28, 36                 | 84                 |
| Existing tenant placement without relocation                                                     | 32                     | 82                 |
| Two independent database servers and isolated test storage                                       | 34                     | 82                 |
| Selected-server provisioning, migrations, requests, commands                                     | 36, 38, 40             | 84                 |
| Reused worker server switching and central jobs                                                  | 42                     | 84                 |
| Unavailable server, no fallback, subsequent healthy work                                         | 44                     | 84                 |
| Shared User with separate records/authentication                                                 | 46, 48, 50             | 84                 |
| Platform/tenant administration boundary enforcement                                              | 52, 72, 74, 76         | 84                 |
| Permission cache and memory isolation with matching IDs                                          | 54, 56, 58             | 84                 |
| Scoped audit history and replay-safe event recording | 60, 62, 64, 66, 68, 70 | 84 |
| Tenant-wide access holds and operator changes | 62, 64, 68 | 84 |
| Operator credential recovery and scoped session revocation | 68 | 84 |
| Tenant ownership transfer and preserved creator attribution | 70 | 84 |
| Tenant ownership, first administrator, and onboarding retry | 64, 82 | 84 |
| Account suspension, session revocation, and restoration across scopes | 66, 72, 74 | 84 |
| Settings isolation with matching keys and context reuse                                          | 78, 80                 | 84                 |

## Definition of done and handoff

- All 42 pairs have accepted diffs and required verification evidence; generated instructions alone do not count as progress.
- Resource registration follows the [approved contract](#resource-registration-and-availability-contract), with cache-safe route declarations, ordinary provider hooks, separate Filament contributions, and documented command/job/schedule boundaries. Optional lifecycle enforcement remains milestone 3.
- Core loads exactly once through the agreed package mechanism. Nwidart no longer supplies active loading. Core has no dependency on optional module-state tables.
- Fresh setup and a nondestructive upgrade from existing tenants both work. Migration identities, user data, tenant placement, and queued work remain compatible.
- Provisioning, tenant maintenance, and pending-migration health checks use one shared per-operation eligible path set. Production eligibility is Core only in this feature; multi-directory test extensions prove the future plugin integration point without introducing activation state or globally executing every deployed plugin.
- The shared provisioning service supports development and production callers; the thin local/testing command retains its restriction. Its retry/concurrency/cleanup behavior is proven on the selected server.
- The operator onboarding command assigns a platform owner and prepares the first tenant-local administrator through reusable Core services. Owner setup can resume after partial failure and supports explicit adoption for existing tenants.
- Core audit history captures scoped access changes, onboarding, suspension, credential recovery, and ownership transfer. Tenant-wide access stays blocked while any hold is active. Recovery revokes old authentication without clearing holds.
- Two tenants on independent PostgreSQL instances can authenticate and manage users, roles, and basic settings independently. Requests, commands, and reused workers use the assigned server and restore context.
- Controlled server failure does not connect elsewhere. Authentication, permission, settings, session, cache, and filesystem boundaries remain isolated.
- Configurable multilingual support works throughout Core, including validation and administration. Arabic and English are initial catalogues; a third locale is proven through configuration and resources alone. Defaults, fallback, selectors, validation, and direction use configuration rather than a fixed language list. Locale precedence, persisted user preferences, scoped defaults, guest choices, and worker restoration are verified. RTL/LTR presentation and localized date/number display preserve stored values. Tenant-authored content translation remains deferred.
- Complete suite results and applicable formatting/build/manual checks are recorded by the developer and reviewed. No unexplained skipped boundary test substitutes for evidence.
- Completion/progress documents and the current-feature pointer change only on an authorized documentation update supported by review evidence.

Step 3 can build tenant-specific optional module management on this foundation. It still owns dependency resolution, activation/deactivation, optional module migrations and availability enforcement. Extend Step 17's resolver so normal operations inspect Core plus the selected tenant's active plugins; activation explicitly supplies the new plugin and its required dependencies in the correct order. Share that eligibility policy between execution and pending checks, and never equate deployment discovery with permission to execute a plugin's migrations. Step 4 owns authorized production Filament actions, background orchestration, automated credential setup and invitations, module initialization, and readiness/status reporting. Reuse Step 63’s Core onboarding operation, which composes the existing provisioner and Step 57 administrator setup. Use Step 61’s access operation when production readiness allows clearing the onboarding hold and preserve the operator hold. Reuse the Core recovery and transfer operations for any authorized production workflows. Plans and payments may introduce separate holds through the same access contract. The operator retry path is verified in Steps 64 and 82, and Step 84 verifies the access and recovery flow. When a later business module introduces its first direct user reference, verify that the actor is resolved in the record’s owning database before assignment and that an ordinary foreign key enforces the reference to local `users.id`. Include a matching-ID case so a user from a different context cannot be attributed to the record. Plans, billing, domain modules, automatic placement/balancing, relocation, failover, central replicas, and general production operational readiness remain outside this feature.
