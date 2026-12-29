# Simplified Architecture Rules

These rules govern Phase 3 and every later phase. Apply them to designs, handwritten and AI-generated changes, fixes, refactors, tests and reviews. Earlier phases are historical references. Use the business specification for required outcomes and this document for implementation and review standards.

**Reject unnecessary complexity even when the code is technically correct and all tests pass.** Apply the same standard to AI and human contributions. A beginner with basic PHP knowledge must be able to follow the business operation. The developer must be able to debug and change it independently.

## 1. Decision order

Preserve correctness, security, tenant isolation and data integrity in every design. Among safe solutions prioritize readability and maintenance, visible execution order, ease of debugging and modification, simplicity, measured performance, demonstrated reuse, delivery speed and finally elegance. Never remove a safety check to shorten code.

## 2. Write the operation in reading order

- Use plain PHP, descriptive names, typed parameters and return values, braces, early returns, named intermediate values and ordinary loops. Prefer positive conditions. Explain the reason for surprising constraints.
- Give each operation one obvious entry point. Show inputs, validation, trusted scope, connection selection, actor lookup, authorization, transaction and locks, reads, decisions, writes, audit, result and cleanup in actual execution order. Recheck mutable decisions inside the transaction under the appropriate lock. Omit inapplicable stages.
- Keep the sequence visible in one place. Extract a named method when it removes real detail or repetition. Reject forwarding chains, deep nesting, nested ternaries, dense collection pipelines, boolean flag combinations and clever one-liners that obscure decisions.
- Require a current use case for each layer. Do not create generic repositories, base services, traits, interfaces, factories, pipelines, wrappers or extension points for hypothetical reuse. A little repetition is acceptable when two rules change independently.

## 3. Keep dependencies visible

Pass stable collaborators through constructors and operation-specific inputs through method arguments. Use plain PHP classes. Keep request parsing, authentication integration, UI rendering and framework registration at the edges. HTTP, Livewire, Artisan, queue and scheduled entry points call the same applicable business operation.

Business logic must never fetch dependencies with `app()`, `resolve()`, facades, global helpers or service locators. Never derive the active user, tenant, connection or guard from ambient state. Prohibit mutable static properties, global variables, tenant singletons and process-wide switches. Keep configuration and container wiring at explicit integration points.

## 4. Limit framework and package behavior

Use documented public APIs for the installed versions. Confirm versions and check relevant documentation before relying on them. Keep Laravel validation, authentication, password hashing and encryption. Never build custom cryptography.

- No framework internals, vendor patches, package method overrides for business behavior, reflection, magic methods, macros, dynamic dispatch or runtime discovery to choose business actions.
- No events, listeners, observers, model hooks, global scopes, middleware side effects or automatic registration to perform business steps. Call required work directly. Dispatch necessary background jobs explicitly and document the handoff.
- A required framework callback or contract implementation may translate inputs, call the operation and translate its result. Show registration and invocation. Keep authorization and writes inside the operation. Never depend on undocumented hook order.
- Keep one explicitly registered Core. Remove the inherited Stancl Tenancy, Spatie Laravel Permission and Nwidart integrations at the planned removal step. Do not build new behavior on them or recreate their implicit machinery. Obtain approval before changing dependencies. Explain the benefit, maintenance burden, upgrade risk and removal path.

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

Prefer Query Builder on that connection. Make it obvious where a query is built and where it executes. Name selected columns and bound result sizes where relevant. Use Eloquent only for a demonstrated benefit with explicit connection ownership, explicit loading and visible writes. No lazy loading, hidden queries in accessors, implicit tenant filters or automatic business mutations. Check query counts for repeated work and avoid N+1 reads.

Scope sessions, files, cache keys, locks and jobs to the verified owner. Revalidate queued and scheduled work when it runs. Release owned resources in `finally` on success, early exit and failure. Restore temporary framework state at the boundary. A reused worker must start the next operation clean.

## 6. Authorize the actual action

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
- Identify the real builder, collection class, key and value types. Query Builder rows are typically `stdClass` objects. Distinguish loaded Eloquent models from plain rows and lazy iteration from materialized results. Document missing rows and conversions. Avoid unqualified `array`, `object`, `Collection` and unexplained `mixed` when a precise type is known.
- Update annotations with every behavior or type change. Missing, misleading or stale contracts block acceptance. See [method documentation](Contract-Based%20Method%20Documentation.md) for explanatory examples.

Illustrative annotations for different values, each belonging above its own declaration or assignment

```php
/** @var list<int> $validatedRoleIds */
/** @var \Illuminate\Support\Collection<int, \stdClass> $roleRows */
/** @var \Illuminate\Database\Eloquent\Collection<int, User> $users */
/** @var \Illuminate\Support\LazyCollection<int, \stdClass> $streamedRows */
```

## 9. Keep code small enough to review

| Review trigger | Limit |
| --- | ---: |
| Declaration and executable lines per PHP file | 200 |
| Declaration and executable lines per method or function | 40 |
| Nested control structures | 3 levels |
| Parameters per method or function | 5 |
| Injected dependencies per constructor | 5 |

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

1. Trace one realistic success and one denial or failure. Identify values, call sites, connection, executed queries, authorization, effects, rollback and cleanup. For example, tenant A and B both have user 42. A role change in A must resolve the actor and user in A, leave B unchanged and roll back if the required audit write fails.
2. Check contracts against real values, inspect complexity limits and explain each necessary layer. Confirm the developer can independently locate a failure, identify the change point and explain how to verify a safe modification without AI. Require developer confirmation of this walkthrough before closing the step. The assistant reviews the tests.
3. Use focused behavior tests. Cover invalid inputs, denial, cross-scope collisions, retries, real concurrency and worker reuse where applicable. Verify unchanged data after failure. Follow the [workflow](my%20ai%20assisted%20workflow.md) for focused batch tests, checkpoint integration tests, a complete step coverage audit, guarded disposable resources, regression checks and cleanup.
4. Report each blocker with path and lines where available, violated rule, impact, simpler safe alternative and tradeoffs. Distinguish missing evidence from verified defects. Reject unresolved complexity, hidden effects, unexplained dependencies, inaccurate PHPDoc and unapproved exceptions. Require correction and another review before advancing.
