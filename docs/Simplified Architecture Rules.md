# Simplified Architecture Rules

These rules govern Phase 3 and every later phase. Apply them to designs, handwritten and AI-generated changes, fixes, refactors, tests and reviews. Earlier phases are historical references. Use the business specification for required outcomes and this document for implementation and review standards.

**Reject unnecessary complexity even when the code is technically correct and all tests pass.** Apply the same standard to AI and human contributions. A beginner with basic PHP knowledge must be able to follow the business operation. The developer must be able to debug and change it independently.

## 1. Decision order

Preserve correctness, security, tenant isolation and data integrity in every design. Among safe solutions prioritize readability and maintenance, visible execution order, ease of debugging and modification, simplicity, measured performance, demonstrated reuse, delivery speed and finally elegance. Never remove a safety check to shorten code.

## 2. Write the operation in reading order

Use a **functional core and imperative shell** under [Decision 04](features/step-3-simplified-architecture-and-core-reconstruction/decisions.md#04--functional-core-imperative-shell-and-call-depth). Keep calculations, naming, validation and authorization decisions deterministic from supplied values. A rule can return a result or reject invalid facts. It must work without framework boot, I/O, a clock, randomness or global state.

Let a single coordinator obtain current facts, call the rules and apply their results. Keep the transaction, lock order, writes, failure handling and release visible. Read mutable facts at the point they are required. Keep a simple rule beside its caller when another class would only add indirection.

- Use plain PHP, descriptive names, typed parameters and return values, braces, early returns, named intermediate values and ordinary loops. Prefer positive conditions. Explain the reason for surprising constraints.
- Give each operation one obvious entry point. Show inputs, validation, trusted scope, connection selection, actor lookup, authorization, transaction and locks, reads, decisions, writes, audit, result and cleanup in actual execution order. Recheck mutable decisions inside the transaction under the appropriate lock. Omit inapplicable stages.
- Keep the sequence visible in one place. Extract a named method when it removes real detail or repetition. Reject forwarding chains, deep nesting, nested ternaries, dense collection pipelines, boolean flag combinations and clever one-liners that obscure decisions.
- Require a current use case for each layer. Do not create generic repositories, base services, traits, interfaces, factories, pipelines, wrappers or extension points for hypothetical reuse. A little repetition is acceptable when two rules change independently.

## 3. Keep dependencies visible

Pass stable collaborators through constructors and operation-specific inputs through method arguments. Use plain PHP classes. Keep request parsing, authentication integration, UI rendering and framework registration at the edges. HTTP, Livewire, Artisan, queue and scheduled entry points call the same applicable business operation.

Business logic must never fetch dependencies with `app()`, `resolve()`, facades, global helpers or service locators. Never derive the active user, tenant, connection or guard from ambient state. Prohibit mutable static properties, global variables, tenant singletons and process-wide switches. Keep configuration and container wiring at explicit integration points.

### Explicit service bindings

Register each container-managed application service explicitly in its owning plugin’s service provider, even when Laravel can resolve it automatically. Keep the bindings together in `src/Providers/<Plugin>Bindings.php` and call its `register($this->app)` method from `packageRegistered()`. Use a lazy `bind()` closure that constructs the service and shows every constructor dependency. Resolve collaborators with `$app->make()` and select named connections explicitly. Update the binding whenever the constructor changes.

For example, [CoreServiceProvider](../plugins/islamdev/core/src/CoreServiceProvider.php) calls [CoreBindings](../plugins/islamdev/core/src/Providers/CoreBindings.php), which constructs `TenantProvisioner` with `TenantServers`. The caller passes the target and operator credentials to `provision()` for each attempt. Keep these inputs out of provider state and open no database connections during registration.

## 4. Limit framework and package behavior

Use documented public APIs for the installed versions. Confirm versions and check relevant documentation before relying on them. Keep Laravel validation, authentication, password hashing and encryption. Never build custom cryptography.

- No framework internals, vendor patches, package method overrides for business behavior, reflection, magic methods, macros, dynamic dispatch or runtime discovery to choose business actions.
- No events, listeners, observers, model hooks, global scopes, middleware side effects or automatic registration to perform business steps. Call required work directly. Dispatch necessary background jobs explicitly and document the handoff.
- A required framework callback or contract implementation may translate inputs, call the operation and translate its result. Show registration and invocation. Keep authorization and writes inside the operation. Never depend on undocumented hook order.
- Keep one explicitly registered Core. Remove the inherited Stancl Tenancy, Spatie Laravel Permission and Nwidart integrations at the planned removal step. Do not build new behavior on them or recreate their implicit machinery. Obtain approval before changing dependencies. Explain the benefit, maintenance burden, upgrade risk and removal path.

### Feature ownership

Organize each plugin around the operations people perform. For example, confirming a quotation and cancelling an order have different inputs, permissions and failure paths. Give each a clear entry point and keep its specific validation, data types and UI together within the plugin. Preserve the existing Core domain directories. Use a feature directory when it helps a reader find the operation. Create files only for real responsibilities.

- The feature operation owns authorization, business rules, locks, the transaction, local audit and explicit calls to other operations. A repository cannot decide whether an actor may confirm a quotation. A button's visibility cannot authorize it.
- Keep a rule with one owner. If both quotation creation and confirmation calculate totals, call the same calculation directly. Avoid coupling one screen to another screen or duplicating shared rules for the sake of feature separation.
- Declare cross-plugin dependencies. Call the owning plugin's operation for a change to its data. Use its published query for a lookup. Never reach into another plugin's internal repository or tables. Where a change must be atomic, use one verified connection and one visible transaction owner. Treat external effects and work on another connection separately with explicit failure and retry behavior.

### Feature views

Group each plugin’s Blade files under `resources/views/<feature>/`. Keep the views root free of individual templates. Create each directory when it has a file to own.

- `screens/` holds full-page Blade views. For example, `platform.home` renders `core::landing.screens.index`.
- `components/` holds the feature’s presentational Blade components.
- `livewire/` holds the feature’s Livewire component views. Prefer Livewire 4 single-file components. Keep the anonymous PHP component, template and any local script together in `⚡<name>.blade.php`.

Register each plugin’s `resources/views` directory once in its service provider using `Blade::anonymousComponentPath` with the plugin’s unique prefix. Core uses `Blade::anonymousComponentPath(__DIR__.'/../resources/views', 'core')`. Adding a feature requires no new registration or directory scanning.

Use the dotted path from the views root in component tags. For example, `<x-core::landing.components.brand />` renders `landing/components/brand.blade.php`. The registration covers every view, so use Blade component tags only for files inside `components/` directories.

Register one Livewire namespace per plugin in its service provider. Use the same unique prefix and views root as Blade and the plugin’s root PHP namespace. Core’s provider is in `IslamDev\Core` and uses the following registration.

```php
$views = __DIR__.'/../resources/views';

Blade::anonymousComponentPath($views, 'core');
Livewire::addNamespace(namespace: 'core', viewPath: $views, classNamespace: __NAMESPACE__);
```

Use `<livewire:core::landing.livewire.faq />` for `resources/views/landing/livewire/⚡faq.blade.php`. Omit the lightning symbol from the tag. For a separate class, keep it in `src/<Feature>/Livewire/` and return the corresponding plugin view explicitly from `render()`. Choose one format per component name. New features need no additional registration.

Keep components local until more than one feature uses them. Move shared components and layouts to `resources/views/shared/components/` and `resources/views/shared/layouts/` within the plugin. Reuse within one screen still belongs to that feature.

### Livewire and Flux UI

Use Livewire, Blade and free Flux components for administration and tenant workspaces. The initial product must work without paid UI components. Fill gaps with Blade, Tailwind or Livewire. Core shares the administrative layout across both areas. Each area supplies separate navigation and actions under its own host, session, guard and database. Use Blade and Tailwind for public Website and Blog pages with optional interaction. See [the UI contract](Business%20Operating%20System%20Spec.md#44-user-interface-and-module-integration). Keep business decisions out of components. A list owns its filter and pagination controls. Its query owns the allowed columns, ordering, filters and bounded results. Reuse small UI pieces where repetition is demonstrated. Avoid generic resource generators, automatic form builders and custom ORM layers.

Treat public component state, route parameters and action arguments as untrusted. Re-establish the verified host, session, guard, actor and database at the boundary on every protected request, including updates. Reject a scope mismatch before loading protected records. Validate input, call the authorized operation and expose only the values the screen needs. Never put database connections, credentials or private DTO fields into browser state.

### General ERP and industry plugins

General ERP plugins own reusable business capabilities and must work without industry plugins. Industry plugins may depend on general plugins and own their specialized data, rules, screens and workflows. Keep dependencies one-way. Never fork a general plugin per industry or make it check which industry is active.

Start with direct calls to existing operations. Improve the general plugin when the missing capability belongs to its domain. If the industry needs a different workflow, let its plugin coordinate the operations it needs.

**Introduce an extension point only for a current requirement.** Before adding one, name the consuming plugin, the operation it must change and why direct calls cannot meet the requirement. Add the smallest explicit extension point together with its first real use. A possible future industry does not justify a hook, interface or registry.

Verify the general operation without the industry plugin and the specialized behavior for a tenant with it enabled. If an enabled industry requires a check and that check is unavailable, reject the operation without changing business data.

### Core package layout

Keep one mandatory package at `plugins/islamdev/core/`. Map `IslamDev\Core\` to `src/` in the root Composer manifest. Register `src/CoreServiceProvider.php` once in `bootstrap/providers.php`. It extends Spatie's `PackageServiceProvider` and names the package `core`.

| Package path | Responsibility |
| --- | --- |
| `src/{Localization,Security,Settings,Tenancy}/` | Give each feature its own directory. Add subdirectories such as `Actions/` or `Policies/` as the feature needs them. |
| `database/migrations/central/` and `database/migrations/tenant/` | Separate migrations by database owner. Central discovery must exclude tenant migrations. |
| `resources/lang/` and `resources/views/` | Keep translations and views with Core. |
| `routes/` | Keep platform and tenant routes in separate files named `platform.php` and `tenant.php` when introduced. |
| `tests/Feature/` | Mirror the feature directories under `src/`. Use the shared Laravel test case. |
| `tests/Unit/` | Run isolated tests without booting Laravel. |

Each plugin owns its tests under its own `tests/` directory. Register each plugin suite explicitly in PHPUnit. Core owns the host and infrastructure checks. Its PHPUnit suite discovers both feature and unit tests. Reserve the repository's root test directory for shared tooling, bootstrap, base classes and instructions. Keep a single empty `.gitkeep` in each otherwise empty directory and remove it when adding the first file. Register resources explicitly as they become available.

## 5. Select storage explicitly

Require an explicit platform or verified tenant target for every operation. Resolve tenant identity and placement through the trusted central registry. Treat hosts, route values, form fields, command arguments and job payloads as untrusted inputs. Reject missing, ambiguous, unavailable or inconsistent targets before accessing protected data.

Keep the default connection central. Pass the selected connection explicitly even for central work. Never change the default, infer placement from an ID, accept arbitrary database names or fall back to another database or server. Use the same owning connection for reads, locks, writes and local audit.

### Repositories and typed data

Follow [Decision 03](features/step-3-simplified-architecture-and-core-reconstruction/decisions.md#03--feature-ownership-data-access-and-ui). Give a repository a specific business responsibility, such as reading and updating sales orders. A feature-specific listing or report may use a dedicated query. Avoid a generic base repository, an interface per class or a wrapper around every query. Simple infrastructure operations may use the supplied connection directly.

1. Pass the verified owning Laravel connection into each repository or query operation. Use Laravel Query Builder on that object. Do not select storage by looking up a name, resolving a current tenant, switching a default or trusting a browser value. Use Laravel migrations for schema and bound SQL where PostgreSQL capabilities require it.
2. Select the needed columns. Validate filter and sort choices against an allowlist, bind values, limit result sizes and avoid repeated per-row queries. Make locks visible to the caller through explicit operations such as `findForUpdate`. Use the caller's transaction for all participating repositories.
3. Convert rows explicitly to native typed, usually readonly, data transfer objects (DTOs) before returning structured business data. Handle missing rows, nulls, dates, booleans, enums and exact monetary precision deliberately. Use simple scalar results where enough. DTOs carry values and do not query, authorize or validate untrusted input. Keep private input separate from display values.
4. Keep connections, builders, lazy results and any framework models inside their verified lifetime. Use stable identifiers for subsequent requests and jobs. Recheck ownership and authority before reloading. Limit Eloquent to justified framework integration with explicit ownership and tested isolation.

**Example.** A user in workspace A edits local record 42. The Livewire action receives the requested fields and supplies validated input to the feature. The operation verifies local permission, locks the row through the repository, checks the change, writes and audits on A's connection. It returns a safe result after commit. If permission was revoked, deny the update. If the audit insert fails, roll back the change. Workspace B's record 42 remains untouched in all cases.

Scope sessions, files, cache keys, locks and jobs to the verified owner. Revalidate queued and scheduled work when it runs. Release owned resources in `finally` on success, early exit and failure. Restore temporary framework state at the boundary. A reused worker must start the next operation clean.

### Migration lifecycle

Before the first production deployment, consolidate CrownFalcon migrations only for a fresh schema when no existing data needs conversion. Create the intended tables directly with Laravel migrations on the owning connection. Keep PostgreSQL-specific constraints and triggers beside their tables. Reverse dependent objects in a safe order. Avoid historical conversion code without a supported installation that needs it.

Use distinct migration names when an old ledger could silently skip a replacement. If existing tables conflict, stop and preserve them. Never reset databases, delete volumes or rewrite migration history as part of setup. Require explicit authorization for destructive development operations.

Once deployed to production, preserve applied migrations and ship data-preserving forward migrations. Use the same approach earlier for any shared installation with data to retain. Verify fresh installation and supported upgrades against disposable PostgreSQL.

### Database diagrams

The owning migrations define the schema. Keep [central.dbml](erd/central.dbml) for the platform and [tenant.dbml](erd/tenant.dbml) for one tenant, independent of server placement. Update the affected diagram in the same batch whenever the resulting schema changes, including through raw SQL or framework migrations. Include framework tables. Group tables by owning plugin and identify optional groups. Until an owner has tables, explain the empty schema in its project note.

Match PostgreSQL types, lengths, precision, nullability, defaults, generated keys, checks, unique constraints and ordered indexes. Declare each single-column foreign key inline on its referencing column. Include the update and delete actions in its note. If a composite key cannot be expressed inline, describe the complete ordered mapping inside the child table. Never split one composite relationship into independent references. Explain logical, polymorphic and cross-database links in notes only.

Give every table a note explaining its owner, purpose and a realistic scenario. Give each column a note explaining its meaning, relevant lifecycle or null behavior and a consistent fictional example. Redact sensitive examples. Explain triggers and rules that DBML cannot encode, distinguishing database guarantees from application checks. Never apply generated diagram SQL as a migration.

## 6. Authorize the actual action

Core owns role and permission storage in each database. Introduce the tables with the access feature in Step 17. Use explicit local user relationships for assignments. Keep Spatie Permission compatibility tables and polymorphic model identifiers out of the fresh schema.

Use ordinary server-side method calls with explicit actor, target and capability. Resolve users, roles and grants in the owning database. Matching emails or IDs across databases confer no rights. Deny missing or conflicting identities. Require local panel admission and the operation’s specific permission where applicable. Check direct requests and Livewire actions even when the UI hides controls.

Prevent self-escalation and removal of the last usable administrator. Serialize competing changes and verify the resulting state before commit. Keep operator bootstrap separately controlled with an explicit target and existing local account. Query current grants directly. Permission caching requires measured need, an approved invalidation design and isolation tests.

## 7. Make failures predictable

Validate before effects. Show transaction ownership, locking order, commit and rollback. Never imply that separate database commits are atomic. Define recovery for partial completion, duplicate delivery, timeouts and retries. Keep required local audit writes in the same transaction. Identify when external effects can run safely.

Use clear failure results or specific exceptions. Never swallow failures, retry indefinitely or report success after a failed write. Preserve the original failure during cleanup. Log enough scope and operation information to diagnose it without exposing secrets, credentials or private payloads. Optimize only against measured evidence.

## 8. Document types and behavior in PHPDoc

Use native PHP types and `declare(strict_types=1)` where compatible with the integration contract. PHPDoc must agree with executable code. A type annotation cannot validate external data.

- Document every significant class and **every application method**, including constructors and private, protected and public helpers. Place PHPDoc immediately above the declaration. State purpose, caller or use, input meaning and result. Explain relevant assumptions, database ownership, authorization, transaction boundaries, side effects, failures, retries and cleanup. Keep simple contracts brief.
- Provide typed `@param` for every parameter, `@return` for every method with a return contract including `void`, and `@throws` for each exception callers must handle with its trigger. Omit return tags on constructors and destructors. Describe units, valid ranges and null meaning when relevant.
- Use `@var` on properties and immediately above non-obvious local assignments, especially query results, external values after validation, transformed data and collections. Include the local variable name. Do not invent a narrower type or repeat obvious scalar assignments mechanically.
- Specify array keys and values. Use shapes for structured records, `list<T>` for sequential lists and `array<TKey, TValue>` for maps. In `array{id: int, email: string, phone?: string|null}`, phone may be absent or explicitly null. Document nested shapes too.
- Identify the real builder, collection class, key and value types. Query Builder rows are typically `stdClass` objects. Document the conversion from plain rows to DTOs and distinguish lazy iteration from materialized results. Document missing rows and conversions. Avoid unqualified `array`, `object`, `Collection` and unexplained `mixed` when a precise type is known.
- Update annotations with every behavior or type change. Missing, misleading or stale contracts block acceptance.

Illustrative annotations for different values, each belonging above its own declaration or assignment

```php
/** @var list<int> $validatedRoleIds */
/** @var \Illuminate\Support\Collection<int, \stdClass> $roleRows */
/** @var list<UserListItem> $users */
/** @var \Illuminate\Support\LazyCollection<int, \stdClass> $streamedRows */
```

## 9. Keep code small enough to review

| Review trigger | Limit |
| --- | ---: |
| Declaration and executable lines per PHP file | 200 |
| Declaration and executable lines per method or function | 40 |
| Application call depth per coordinator branch | 3 by default, 4 when useful, 5 by approved exception |
| Nested control structures | 3 levels |
| Parameters per method or function | 5 |
| Injected dependencies per constructor | 5 |

Count the coordinator as level 1. Each active application method, nontrivial constructor, function or callback adds a level, including private helpers and transaction bodies. Sibling steps have the same depth. Continue counting through nested coordinators. Exclude framework and PHP internals, passive DTO construction and thin entry-point translation. Count an adapter as level 1 if it coordinates the business work.

Explain the usefulness of level 4 in review. Level 5 requires the advance approval in section 10. Redesign anything deeper. Never move decisions into hidden callbacks or join unrelated statements to meet a limit.

Exclude blank lines and comments, including PHPDoc. Count nested callbacks when assessing their enclosing flow. Exceeding any limit requires simplification or a documented, preapproved exception. Staying below all limits never guarantees acceptance. Do not compress statements, hide dependencies in arrays, remove useful documentation or scatter a coherent operation across tiny files to meet a number.

## 10. Justify complexity before implementation

For each proposed abstraction, dependency, indirect call or exception, answer these questions briefly in the design or review discussion.

1. Which current requirement needs it?
2. What is the simplest plain PHP solution?
3. Would a documented Laravel API solve it directly?
4. Which behavior would become hidden?
5. How many files must someone open to trace a change, and why?
6. Where would a developer place the first breakpoint?
7. What will a package upgrade affect?
8. How could this choice be removed?
9. Does it rely on undocumented internals or shared mutable state?
10. What evidence justifies the extra complexity today?

Choose the simpler safe option when the answers do not justify the cost. Before implementing an exception, obtain explicit developer approval for its scope, rationale, simpler alternative, risks, maintenance costs, safeguards and removal conditions. Record the decision in the authorized plan or discussion. No exception can waive correctness, security, isolation or integrity.

## 11. Require evidence before acceptance

Apply this gate before accepting a checkpoint and closing its implementation step. Assess proposed code during generation. Verify actual code and evidence during review. Never claim that proposed checks ran.

1. Trace one realistic success and one denial or failure. Record the deepest application paths, including cleanup, and distinguish pure decisions from effects. Identify values, call sites, connection, executed queries, authorization, effects, rollback and cleanup. For example, tenant A and B both have user 42. A role change in A must resolve the actor and user in A, leave B unchanged and roll back if the required audit write fails.
2. Check contracts against real values, inspect complexity limits and explain each necessary layer. Confirm the developer can independently locate a failure, identify the change point and explain how to verify a safe modification without AI. Require developer confirmation of this walkthrough before closing the step. The assistant reviews the tests.
3. Use focused behavior tests. Cover invalid inputs, denial, cross-scope collisions, retries, real concurrency and worker reuse where applicable. Verify unchanged data after failure. Follow the [workflow](my%20ai%20assisted%20workflow.md) for focused batch tests, checkpoint integration tests, a complete step coverage audit, guarded disposable resources, regression checks and cleanup.
4. Report each blocker with path and lines where available, violated rule, impact, simpler safe alternative and tradeoffs. Distinguish missing evidence from verified defects. Reject unresolved complexity, hidden effects, unexplained dependencies, inaccurate PHPDoc and unapproved exceptions. Require correction and another review before advancing.
