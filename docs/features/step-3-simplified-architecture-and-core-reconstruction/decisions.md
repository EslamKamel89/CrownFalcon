# Phase 3 decisions

These decisions govern CrownFalcon from the Phase 3 rewrite onward. The [Simplified Architecture Rules](../../Simplified%20Architecture%20Rules.md) are mandatory for design, code, documentation, tests and reviews. The decisions govern workflow and research. Never use them to relax architecture limits or PHPDoc requirements. They take precedence over conflicting older plans, guides, project instructions and generic framework examples. Preserve product requirements, security, isolation and verification guarantees. The selected checkout determines what actually exists.

**CrownFalcon rule #1 — Keep code simple, explicit and easy to understand.** Apply this to every task and carry it into every assignment and handoff. Choose the smallest clear implementation that satisfies the requirement. A developer should be able to follow one operation from its caller to its result, see what can change and identify who releases each resource. Prefer direct calls and descriptive names. Add a helper or layer only when it makes a real responsibility easier to understand, test or reuse.

**Business logic must not depend on global state.** Resolve trusted inputs at the HTTP, CLI, job or framework boundary. Pass only what the operation needs, such as the verified actor identity, scope and connection. Inject stable collaborators explicitly. Never discover the current user, tenant, permissions or database through a global helper, mutable singleton, static property, container lookup or process default. Keep unavoidable framework state at the boundary, restore it on every exit and test reuse after success and failure.

## 01 — Development hierarchy and discussion ownership

**Decision.** Use the roles below as guidance across all nine skills. Separate conversations are optional. Switch roles, combine requested activities or group related work into a single reviewable batch here. Apply the responsibilities of each role to its task, including independent review. Keep original baselines, isolation, verification and explicit authorization boundaries. Require one developer confirmation per batch, including the final batch and corrections.

**Why.** The developer should be able to trace a real operation, explain its effects, diagnose failures and change a business rule without AI. Small batches give the developer time to read and edit the code. Independent review keeps each checkpoint aligned with the approved plan.

**Scope and authorization.** A developer-assigned checkpoint authorizes direct implementation and verification in its temporary discussion. Keep planning, independent review and guide generation separate. Planning authorizes no application edits. Reviews are read-only. Generate a standalone implementation guide only on explicit request. The [shared workflow](../../my%20ai%20assisted%20workflow.md) covers task boundaries, verification and optional guides.

### 1. Start from the correct checkout

Follow the [handoff checklist](README.md#before-step-01). All discussions use the simplified `main` checkout based on `7be1278`. Preserve the reference transfer at `6d57aaa`. Do not repeat it. Keep the historical application on `archive/phase-2-main` and keep credentials, databases and volumes separate.

Read [Current feature](../../CURRENT_FEATURE.md) first. Consult the target checkout’s `CODEBASE_MAP.json` before source exploration. If the base has no valid map, inspect the Git tree and relevant paths directly and establish the target map in Step 01. Never import the historical checkout’s index.

Read the target’s `AGENTS.md`, applicable `.ai/rules/`, relevant shared documents, [feature README](README.md), [implementation plan](implementation.md) and relevant step guides. Use the [business specification](../../Business%20Operating%20System%20Spec.md) for requirements and the [roadmap](../../CrownFalcon%20Development%20Roadmap.md) for sequence. Verify installed versions, actual source and callers before relying on a planned behavior. Surface material discrepancies before dependent work.

### 2. Preserve the approved sequence

Plan each level just in time. Follow the approved [Phase 3 sequence](README.md#plan) of 21 sections and 48 steps with integrated coverage. Establish authorization before protected panel access in Step 22, accept reconstruction at Step 30 before new capabilities and deliver user and role administration before ownership transfer in Step 43. Avoid detailing future checkpoints and batches.

For Phase 3 and future plans, follow the [shared planning rules](../../my%20ai%20assisted%20workflow.md#planning-around-working-capabilities). Order steps by actual prerequisites and deliver usable outcomes regularly. Include one developer trial per section that works at that point in the sequence. Keep security, isolation, automated coverage and the developer’s independent walkthrough mandatory.

```text
Phase discussion
└── Section discussion
    └── Main discussion for Step 01
        ├── Temporary conversation branch for Checkpoint 01.1
        │   ├── Batch 1
        │   └── Batch 2
        └── Temporary conversation branch for Checkpoint 01.2
            └── Batch 1
```

| Level and purpose | Responsible discussion | When planned | Where recorded |
| --- | --- | --- | --- |
| Phase — major milestone | Dedicated phase discussion | Project planning | [Development roadmap](../../CrownFalcon%20Development%20Roadmap.md) |
| Section — related steps | Dedicated section discussion | Phase planning | Feature [README.md](README.md) |
| Step — implementation with verified coverage | Main discussion for that step | Section planning | Feature [implementation.md](implementation.md) |
| Checkpoint — independently reviewable functionality | Temporary branch for that checkpoint | Immediately before the step starts | Feature [implementation.md](implementation.md) |
| Batch — small, understandable increment | Same temporary branch | Immediately before checkpoint implementation | Temporary branch discussion |

Each parent plans, coordinates, reviews and accepts its immediate children. Keep implementation details local. Pass the outcome, evidence, unresolved issues and decisions that affect the parent up one level.

- **Phase discussion.** Define and manage sections, maintain architectural consistency, review and accept each section and present the completed phase for developer acceptance.
- **Section discussion.** Define and manage numbered steps, maintain consistency across related steps, review and accept each step and submit the section to the phase discussion.
- **Main discussion.** Plan checkpoints for one step, assign and independently accept each checkpoint, verify the complete step and submit it to the section discussion.
- **Temporary branch discussion.** Plan and implement batches for one checkpoint, obtain developer confirmation after each batch, verify the checkpoint and return its handoff to the main discussion.

Keep the existing numbering. For example, Step 03 can contain checkpoints 03.1 and 03.2, each with its own batches. Both checkpoints include their own tests. A small step may need only one checkpoint.

Accept each checkpoint before advancing. Require the complete step coverage audit before step acceptance. Obtain approval for substantial new scope as a separate step.

### 3. Main discussion — plan the current step

Immediately before starting the step, inspect the implementation, callers, tests and Git state. Apply [Decision 02](#02--aureus-erp--mandatory-architectural-reference) before design. Summarize the relevant Aureus behavior and intended alignment in the discussion. Define the step’s checkpoints and acceptance criteria in the feature plan when authorized. Prepare one assignment at a time. Leave batch planning to the temporary discussion.

Use this assignment in the branched discussion.

```markdown
## Checkpoint assignment

- Rule #1 — Keep code simple, explicit and easy to understand. Avoid global state.
- Position — phase, section, numbered step and checkpoint
- Objective — one observable outcome
- References — relevant CrownFalcon documents and source paths
- Aureus ERP — direct source and documentation links, revision where useful, decisions, deviations and portability impact
- Starting behavior — what exists and which prerequisites passed
- Entry point — caller, realistic input and expected execution path
- Scope — included changes and explicit exclusions
- Constraints — applicable architecture, ownership and failure rules
- Acceptance — observable success, denial and failure outcomes
- Verification — required checks, environment and cleanup
- Git baseline — branch, commit, checkpoint tree ID and existing local edits

Implement this checkpoint directly in the shared checkout.
Explain each batch and wait for my confirmation before continuing.
Stage only the confirmed batch after each approval.
Verify the checkpoint and provide a final handoff.
```

### 4. Single-branch development and Git ownership

After the approved Phase 3 handoff, keep all subsequent CrownFalcon development on one shared Git branch and checkout with linear history. Temporary branches are conversations only. Never create or switch Git branches for any development level unless the developer explicitly requests it.

| Level | Git operation | Timing |
| --- | --- | --- |
| Phase | One annotated tag | After phase acceptance |
| Section | One annotated tag | After section acceptance |
| Step | One commit | After step acceptance |
| Checkpoint | One Git tree snapshot | Immediately before the checkpoint starts |
| Batch | One staging operation | After developer review and confirmation |

**Checkpoint baseline.** When the developer starts a checkpoint, the main discussion inspects the working tree and records the branch, HEAD, existing staged changes, unstaged edits and untracked files. Preserve unrelated work. Resolve any unmerged index or ambiguous overlap with the developer before starting. For Step 01 distinguish the historical transfer at `6d57aaa` from subsequent documentation and skills updates.

```bash
git status --short --branch
git rev-parse HEAD
git diff --cached
git diff
git ls-files --others --exclude-standard
git write-tree
```

Record the tree ID printed by `git write-tree` in the assignment. Set `baseline_tree` to that ID when reviewing the checkpoint. It captures the index, including previously accepted checkpoints. It excludes unstaged and untracked work, so retain separate evidence of those edits. Before editing, the temporary discussion verifies the branch, HEAD, working tree inventory and index against the assignment. A clean `git diff --cached "$baseline_tree" --` confirms an unchanged index at the start. Keep the same tree ID through corrections.

**Batch staging.** Show the exact non-test changes for developer review. A confirmation or explicit `$finish-batch` for the reviewed batch authorizes staging that batch with its assistant-reviewed tests and associated test map entries. Recheck the files against the reviewed diff, then stage only the approved paths or hunks, including new files. If non-test changes differ, present the new delta for confirmation. The assistant verifies test-only changes without asking for test review. Check the staged paths and hunks against the prior index and inspect the remaining working tree. If staging fails or includes unexpected changes, stop and resolve the discrepancy before continuing. Preserve prior staged work and unrelated edits. Never stage the entire checkout indiscriminately.

The temporary discussion must never commit, tag, reset, restore, stash or discard work. Staging records batch approval. The main discussion still independently reviews the whole checkpoint.

**Planning and tracking edits.** Keep independent review read-only. When separately authorized, show any step-owned planning, map or progress edits for review and stage only the confirmed changes before the step commit. Keep them distinguishable from implementation batches. Recheck the final step diff and relevant evidence if it changed after review. A documentation-only request outside an assigned step carries no staging permission.

**Step and milestone history.** After section-level acceptance of a step, the main discussion verifies the complete staged step against HEAD, excluding unrelated work. Resolve any unrelated staged content with the developer before committing. Commit only on explicit developer request. Include the step’s implementation and tests in the same commit. Finish the step commit before starting the next step.

After acceptance, use one annotated tag on the final accepted commit of each section and each phase. A phase and its final section can share a commit with distinct tags. Verify the target and obtain explicit authorization before tagging. Never move an existing tag or rewrite history to mark a milestone.

### 5. Temporary discussion — implement one batch at a time

Read the assignment, verify the checkout and baseline, review the Aureus references and research any uncovered responsibility before implementing it. Divide this checkpoint into batches in the temporary discussion. Aim for **5–15 minutes of reading, 50–120 changed lines and 1–3 related files** per batch. Treat these as guidelines. Keep related helpers together and split complex decisions where it helps understanding. Avoid unrelated refactoring.

For every batch, including corrections:

1. Re-read relevant files and callers. Preserve developer edits made since the previous batch.
2. Briefly explain the intended behavior and any new Aureus differences before editing.
3. Apply only the assigned increment.
4. Apply `$simplify-batch`, then create, run and review the required tests in section 10. Run applicable formatting and inspect the result for unintended edits.
5. Update relevant behavior documentation and affected codebase map entries. Use the preparation portion of `$finish-batch` without staging.
6. Show the exact non-test changes, including new files, and provide the reading guide below with a short verification result.
7. **Stop and wait for developer confirmation.** This applies even to the last batch.
8. After confirmation, stage and verify the approved batch as described in section 4. Only then start the next batch or complete checkpoint verification.

Use the [workflow skills](../../CrownFalcon%20Workflow%20Skills.md) for the implementation branch, optional questions branch and fresh-discussion handoff. Handle explicit requests for corrections, verification or approval in the same conversation. Recheck the exact batch before acting. Questions and requests for explanation do not authorize the next batch. Incorporate feedback and re-read the current files before continuing. Leave progress tracking to the main discussion.

### 6. Implement in execution order

Start at the real entry point, such as a Filament action, Livewire method, command, job or Core operation. Explain what invokes it with one fictional input. Outline the flow in numbered order. Use temporary numbered TODOs only when safe, otherwise keep the outline in the discussion.

Implement the first operation, follow each new helper down to its smallest meaningful operations, then return to the caller. Introduce imports, configuration, migrations and dependencies when first needed. Keep intermediate changes safe and remove all temporary placeholders before acceptance.

For example, trace a tenant administrator creating a user through a Filament action. The following is an illustrative reading order. Verify the actual method names and resource owners in source.

```text
Filament action
└── Core user creation operation
    ├── Validate input and verify tenant scope
    ├── Resolve the local actor
    ├── Require core.panel.access and core.users.manage
    ├── Within the owning transaction
    │   ├── Check local email uniqueness
    │   ├── Hash the password and insert the user
    │   └── Record required audit information
    ├── Return the result or handle failure
    └── Release resources at the owning boundary
```

### 7. Keep Phase 3 architecture visible

Apply the simplicity and explicit state requirements above and the [design rules](README.md#design-rules) throughout each batch.

- Prefer ordinary PHP methods, explicit inputs, constructor dependencies and composition. Add a layer only for a concrete need. Avoid hidden queries, speculative abstractions and container lookups in business logic.
- Keep one mandatory Core under `plugins/islamdev/core/` with explicit autoloading, registration and separate panel contributions. Keep Security, Tenancy, Localization and Settings inside Core. Reserve optional module coordination for Phase 4.
- Keep the default database central. Resolve identity from a trusted input and placement centrally. Pass verified scope and a restricted connection explicitly. Never use fallback servers, global tenant switches or mutable tenant singletons.
- Recheck actor scope before using local IDs. Enforce authorization on every protected operation, including direct Livewire calls. Preserve administrator invariants and show what remains unchanged on denial.
- Make queries, transaction ownership, rollback, audit effects and cleanup visible. Release owned resources on success and failure.
- Keep framework adapters small. Prefer visible Query Builder operations and use Eloquent selectively with explicit ownership. Follow installed framework versions and applicable Boost guidance. Obtain approval before changing dependencies.

### 8. Teach through the reading guide

Document significant classes and every application method under the architecture rules, including typed PHPDoc for parameters, results, exceptions, properties and non-obvious locals as applicable. Follow [Contract-Based Method Documentation](../../Contract-Based%20Method%20Documentation.md). Explain inputs, external conditions, outputs, side effects and failures in proportion to complexity. Reserve inline comments for unusually difficult decisions. Put educational examples in the discussion, using consistent fictional values and actual variable names. Never include credentials or personal data.

After every batch, provide a concise guide in this format. Replace all placeholders with verified details from the current checkout.

```markdown
## Batch 2 — Authorize tenant user management

### What changed
Describe the new behavior and its boundary.

### Reading order
1. [Caller path and line range] — where the operation starts.
2. [Operation path and line range] — where scope and grants are checked.
3. [Query path and line range] — which database supplies the records.

### Example
Actor 7 in tenant 12 has core.panel.access and core.users.manage.
Removing the second grant denies creation before any user is inserted.

### Key decisions
Explain why tenant identity must be verified before using a local ID.

### Verification
List commands, observed results and remaining gaps.

### Next batch
Describe the next increment.

Waiting for your confirmation before staging this batch.
```

Use clickable paths where supported. Verify line numbers after formatting and present files in execution order. Explain where values change, where data is read or written and what happens on failure.

### 9. Maintain the codebase map

Assess `CODEBASE_MAP.json` after every applied change, including tests, routes, configuration, dependencies, packages and infrastructure. Update affected paths, responsibilities, declarations, signatures and boundaries. Remove obsolete entries and preserve unaffected content. Leave the map untouched when indexed information is unchanged.

Validate JSON, unique repository-relative file keys, existing paths, metadata objects and agreement with actual declarations. The main discussion independently checks map accuracy during review. Keep progress records in feature documentation.

### 10. Verify at the appropriate level

The assistant owns test design, creation, execution, review and gap closure. Testing is part of every implementation step. Never request developer review of tests. Keep the developer’s focus on observable behavior, implementation choices and the reading guide. Summarize the results and any gaps.

| Point | Assistant responsibility |
| --- | --- |
| After each batch or correction | Add focused tests for changed behavior, decisions, boundary inputs and failure paths. Reuse adequate existing coverage. Run affected tests and relevant checks, including PHP lint and `vendor/bin/pint --dirty --format agent` for PHP changes. Verify whitespace and map impact. |
| At checkpoint completion | Add broader integration tests across the combined batches. Run acceptance checks and relevant regressions. Exercise denial, rollback, cleanup and isolation where applicable. The main discussion independently reviews tests and evidence. |
| At step completion | Match every in-scope requirement, decision, risk and specified check to a passing test or required non-automated observation. Fill uncovered paths and test the complete operation. Run focused checks, UI builds where applicable and the full applicable serial suite. Require zero missing, skipped or failing required cases. |

Prepare the broader coverage with the last batch of the checkpoint or step so it is staged with that batch. Verify the final combined change. Resolve test gaps found in review in the implementation conversation. Report any required case that cannot be verified and keep acceptance pending. Test counts or a coverage percentage alone cannot establish completeness.

Follow the testing skill and [shared verification rules](../../my%20ai%20assisted%20workflow.md#7-verification-and-completion). Use browser tests when browser interaction is the behavior under test and the project supports them. Verify the owning scope’s result and unchanged state in other scopes.

Database, queue, cache, storage isolation and tenant checks require a uniquely named, guarded disposable project. Until it exists, use database-free checks only. Report blocked checks as pending. Distinguish observed results from developer-reported evidence and historical results.

### 11. Hand off the checkpoint

After the final batch and checkpoint checks, return this handoff to the main discussion.

```markdown
## Checkpoint handoff

- Position — phase, section, step and checkpoint
- Implemented — completed behaviors
- Files changed — paths and responsibilities
- Execution flow — caller, decisions, effects, failure and cleanup
- Architecture — database ownership, authorization and transactions
- Decisions — rationale, Aureus evidence, deviations and plugin portability impact
- Verification — commands, results, counts, skips, gaps and cleanup
- Codebase map — affected entries and validation
- Open issues — unresolved concerns
- Git status — baseline tree ID, approved staged batches, remaining unstaged edits and untracked files
```

Report the actual state. The temporary discussion cannot accept its own checkpoint.

### 12. Main discussion — independently review and accept

Review in read-only mode using the [Agent Code Review Framework](../../Agent%20Code%20Review%20Framework%20%28ACRF%29.md) where useful. Treat the handoff as supporting context.

1. Inspect `git diff --cached "$baseline_tree" --` for the entire staged checkpoint. Inspect `git diff` and relevant untracked files separately. Compare with the recorded starting state, verify earlier work was preserved and inspect affected callers, tests and map entries.
2. Check the contract against the assignment. Identify inputs, external conditions, results, side effects and failures.
3. Trace one realistic success and one denial or failure through the actual code. Follow actor resolution, scope, authorization, queries, writes, transaction boundaries, rollback and cleanup where applicable.
4. Verify the evidence against the acceptance criteria. Check every method contract, complexity limits and any prior approvals. Require developer confirmation of independent debugging and modification before step acceptance. Have the developer identify where to debug a failure and change a business rule. Flag reliance on global state and unnecessary complexity even when tests pass. Apply the [Aureus review criteria](#11-mandatory-review-criteria) to check source and documentation evidence, unexplained divergence and speculative layers.
5. Report findings with file paths, line numbers, violated rules, impact, simpler safe alternatives and tradeoffs.

Conclude with **Accepted**, **Corrections required**, **Verification pending** or **Decision required**. Route corrections back to the temporary discussion using the same batch and confirmation process. Recheck fixes and affected verification before acceptance. Discard the temporary discussion only after acceptance.

### 13. Record progress and advance

When authorized, the main discussion updates the numbered tracker row and dated evidence in [the plan](implementation.md), records lasting decisions and keeps the README aligned. Update the short current-feature pointer only after review and verification support advancement. Preserve historical records and keep open issues visible until fixes are verified.

Generate a standalone guide only when explicitly requested. Create only the requested `implementations/{feature-name}/step-NN-short-description.md` with complete copy-ready contents, exact paths, create or replace instructions, setup, formatting, map maintenance, verification, expected results and cleanup. Stop after generation without applying code, editing tracking files or generating later steps.

A plan, generated guide, handoff or historical test result cannot close a checkpoint. After all checkpoints pass, submit the verified step to its section discussion for acceptance. Follow the commit and tag sequence in section 4. Advance only after all required coverage passes and the accepted step is committed.

## 02 — Aureus ERP — Mandatory Architectural Reference

Aureus ERP is the primary architectural and business-domain reference for CrownFalcon.

The long-term objective is to make Aureus ERP plugins as easy as possible to understand, adapt, and integrate into CrownFalcon while preserving CrownFalcon's architectural principles.

### 1. Official reference repositories

Always consult both repositories when researching relevant functionality:

- Source code: https://github.com/aureuserp/aureuserp
- Developer documentation: https://github.com/aureuserp/dev-docs

Inspect actual source code alongside documentation. Treat the source code as authoritative for implemented behavior.

### 2. Mandatory research before implementation

Before designing or implementing any application code, infrastructure, configuration, plugin, integration, or testing functionality:

1. Search Aureus ERP's source code for the corresponding or closest implementation.
2. Search Aureus ERP's developer documentation for relevant architectural guidance.
3. Inspect relevant files, classes, methods, dependencies, and execution paths.
4. Understand the purpose and rationale behind the implementation.
5. Evaluate its compatibility with CrownFalcon.
6. Align CrownFalcon's implementation with Aureus ERP wherever practical.
7. Identify and explain significant deviations before implementing them.

Apply this requirement to new development, refactoring, architectural decisions, and corrections.

Reuse previously verified research when it remains applicable and sufficiently current. Avoid repeating identical research unnecessarily within related batches.

If no corresponding implementation exists, explicitly identify that finding and proceed using CrownFalcon's approved architectural principles.

If the reference repositories are inaccessible, report the limitation. Never claim to have inspected source code or documentation that was not actually available.

### 3. Compatibility-first development

Prefer alignment with Aureus ERP in the following areas whenever compatible with CrownFalcon's requirements:

- Plugin directory structure.
- Package organization.
- Namespaces and naming conventions.
- Composer package structure.
- Service provider responsibilities.
- Plugin registration conventions.
- Filament integration.
- Plugin dependency declarations.
- Plugin installation and initialization.
- Plugin lifecycle operations.
- Database migrations.
- Models and relationships.
- Configuration organization.
- Translation files.
- Route organization.
- Views and assets.
- Permissions and authorization concepts.
- Business terminology.
- Business entities and workflows.
- Testing organization.

Avoid introducing alternative conventions without a concrete architectural or maintainability benefit.

When two approaches satisfy CrownFalcon's requirements equally well, prefer the approach that makes future Aureus plugin adaptation easier.

### 4. Plugin portability as a design objective

Design CrownFalcon's plugin infrastructure with future Aureus ERP plugin adaptation in mind.

Before introducing a plugin-system convention or architectural mechanism, consider:

- How does Aureus ERP handle this responsibility?
- Can CrownFalcon follow the same convention?
- Would this decision simplify or complicate adapting an Aureus plugin?
- Which parts of an Aureus plugin could remain structurally unchanged?
- Which parts would require adaptation?
- Can necessary differences be isolated within a small, explicit integration boundary?
- Would this decision require repetitive modifications across every future plugin?

Prefer solutions that minimize repetitive adaptation work across future plugins.

Avoid unnecessarily changing familiar package structures, naming conventions, and integration patterns.

Do not introduce compatibility layers, adapters, abstractions, or replacement engines speculatively. Introduce them only when demonstrated adaptation requirements justify their existence.

### 5. Architectural compatibility assessment

Classify significant Aureus ERP implementation decisions using the following categories:

| Classification | Meaning |
|---|---|
| Adopt | Suitable for CrownFalcon without significant architectural changes |
| Adapt | Useful implementation requiring CrownFalcon-specific changes |
| Simplify | Equivalent behavior can be achieved with less complexity |
| Replace | Conflicts with CrownFalcon's architectural requirements |
| Defer | Relevant to a future development phase |
| Exclude | Unnecessary for CrownFalcon |

Prefer adoption and minimal adaptation whenever practical.

### 6. CrownFalcon architectural priorities

Aureus ERP compatibility must preserve CrownFalcon's approved architectural principles.

The following requirements take precedence when a conflict exists:

- One mandatory Core.
- Explicit dependencies.
- Business operations independent of global state, with framework state confined to its owning boundary.
- Explicit database ownership.
- Strict tenant isolation.
- Explicit authentication and authorization boundaries.
- Controlled resource lifetimes.
- Predictable execution flow.
- Visible business rules and side effects.
- Simplicity and maintainability.
- Developer understanding.
- Approved security and verification requirements.

Do not reproduce an upstream architectural decision that violates these principles merely to maintain compatibility.

Preserve compatible external conventions wherever possible while adapting internal execution behavior.

### 7. Framework and version compatibility

Before adopting an Aureus implementation:

- Verify the Laravel version used by both projects.
- Verify the Filament version.
- Verify the Livewire version.
- Verify relevant PHP and package versions.
- Identify deprecated or incompatible APIs.
- Confirm compatibility with CrownFalcon's database architecture.
- Consult applicable official framework documentation.
- Review applicable licensing requirements before incorporating upstream code.

Never assume CrownFalcon and Aureus ERP use identical dependency versions or execution environments.

Do not add or change dependencies without developer approval.

### 8. Required research summary

Before implementing a significant feature, checkpoint, or architectural decision, provide a concise research summary in the discussion.

#### Aureus ERP reference

- Relevant source files with direct links.
- Relevant documentation with direct links.
- Source revision when relevant.
- Brief explanation of the existing implementation.

#### CrownFalcon alignment

- What we will adopt.
- What we will adapt.
- What we will simplify or replace.
- Reasons for significant deviations.
- Impact on future plugin compatibility.

Keep the summary proportional to the complexity of the task.

For small batches, reference the relevant checkpoint research and explain only newly discovered differences.

Avoid creating separate research documentation files unless explicitly requested.

### 9. Application across the development hierarchy

Apply Aureus ERP research throughout the approved development hierarchy.

#### Phase discussion

- Study relevant high-level Aureus architecture.
- Identify major compatibility objectives.
- Identify architectural differences that require deliberate decisions.

#### Section discussion

- Study the relevant Aureus subsystems.
- Identify relationships between packages and responsibilities.
- Plan steps that preserve plugin adaptability.

#### Main discussion — Step

- Inspect corresponding Aureus implementations.
- Establish the intended alignment.
- Identify required adaptations.
- Include relevant source and documentation references in checkpoint assignments.

#### Temporary branch discussion — Checkpoint

- Review the supplied Aureus references.
- Inspect additional relevant source before implementation.
- Follow compatible upstream conventions.
- Explain necessary deviations.
- Verify that implementation decisions preserve future plugin adaptability.

#### Batch

- Use the verified checkpoint research.
- Inspect additional Aureus code whenever introducing a responsibility that has not yet been researched.
- Avoid introducing unnecessary architectural differences.

### 10. Future business plugin development

Before implementing any business plugin inspired by Aureus ERP:

1. Study the original plugin's business purpose.
2. Inspect its package structure and dependencies.
3. Understand its database schema and relationships.
4. Trace its registration and initialization.
5. Study its Filament integration.
6. Identify its business rules and execution paths.
7. Inspect its permissions and authorization behavior.
8. Study its tests and failure handling.
9. Identify dependencies on other Aureus plugins.
10. Determine the minimum adaptations required for CrownFalcon.

Preserve useful business terminology, workflows, relationships, and structural conventions wherever practical.

Adapt database ownership, tenant isolation, authorization and resource management to CrownFalcon. Replace upstream reliance on global state with explicit inputs and dependencies.

### 11. Mandatory review criteria

During architectural and implementation reviews, verify:

- Was the relevant Aureus source code inspected?
- Was the relevant Aureus documentation inspected?
- Does the implementation follow compatible upstream conventions?
- Are significant deviations justified?
- Does the implementation unnecessarily complicate future plugin adaptation?
- Could closer alignment reduce future development effort?
- Are CrownFalcon's architectural and security requirements preserved?
- Has unnecessary abstraction been introduced in the name of compatibility?

Treat unexplained architectural divergence and unnecessary incompatibility as review findings.

### 12. Long-term objective

CrownFalcon should remain structurally familiar to developers who understand Aureus ERP.

The goal is to make adapting an Aureus plugin primarily a matter of adjusting its integration with CrownFalcon Core, tenant ownership, authorization, and explicit execution model.

Minimize unnecessary changes to plugin structure, business terminology, workflows, and framework integration.

Use Aureus ERP as a continuously consulted architectural reference throughout the project's lifetime.

### Core principle

Always study Aureus ERP before implementing corresponding functionality.

Adopt where possible.
Adapt where necessary.
Simplify where beneficial.
Deviate only for a clear reason.

Every significant architectural decision should consider its impact on the future portability of Aureus ERP plugins into CrownFalcon.
