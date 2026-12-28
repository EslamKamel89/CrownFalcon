# AI-Assisted Development Workflow

## 1. Authority and scope

See [CrownFalcon Workflow Skills](CrownFalcon%20Workflow%20Skills.md) for the numbered commands, discussion roles and examples.

Read [Current feature](CURRENT_FEATURE.md) first. The [approved decisions](features/step-3-simplified-architecture-and-core-reconstruction/decisions.md) govern development from Phase 3 onward. They supersede conflicting older project instructions, plans, guides and generic examples. Use Decision 01 for discussion ownership, Git operations and templates. Use Decision 02 for mandatory Aureus ERP research and review.

**CrownFalcon rule #1 — Keep code simple, explicit and easy to understand.** Apply it to every task, including planning, tests, review and handoffs. Choose a small, direct operation the developer can trace, debug and change independently. Make dependencies, conditions, data access, authorization, side effects and failure cleanup visible. Business logic must work from supplied inputs and dependencies without reading global state. Preserve security and verification guarantees.

| Request | Authorized work |
| --- | --- |
| Planning | Inspect and discuss the assigned level. Record plans only when authorized. |
| Developer-assigned checkpoint | Implement directly in the temporary discussion, one reviewed batch at a time. |
| Review | Inspect actual changes and evidence read-only. Send findings back to the owning discussion. |
| Standalone guide | Generate only the explicitly requested current guide under section 6. |
| Documentation or progress | Edit only the requested records. Advance status only with accepted evidence. |

A planning or documentation request alone grants no permission to implement or change Git state. Capture the tree only when starting an assigned checkpoint. The developer makes the final decisions. No separate CLI handoff or pasted diff is required when the checkout is available.

## 2. Sources of truth and checkout

After the current pointer, consult the target's `CODEBASE_MAP.json` before exploring source. Search paths and summaries first, then inspect only relevant entries, actual files and callers. Read the target's project instructions and applicable `.ai/rules`. Discover shared `docs/*.md` and read the relevant sections, the selected feature's README, implementation plan, decisions and any relevant step material. Do not rely on a conversation summary.

Use the [business specification](Business%20Operating%20System%20Spec.md) for requirements and the [roadmap](CrownFalcon%20Development%20Roadmap.md) for order. Inspect the actual checkout to establish implemented behavior, dependencies and versions. Resolve material discrepancies before relying on them. Report inaccessible files or checks and request only missing evidence. A plan, guide or previous test result never proves current behavior.

### Phase 3 handoff

The simplified `main` descends from `7be1278`. The reference trees were transferred in `6d57aaa`. Follow the [handoff checklist](features/step-3-simplified-architecture-and-core-reconstruction/README.md#before-step-01). Preserve the archive at `archive/phase-2-main`, keep environments separate and use this checkout's own map. Never repeat the transfer or import the old runtime.

Use the [historical coverage mapping](features/step-3-simplified-architecture-and-core-reconstruction/implementation.md#historical-coverage-and-evidence) to recover required behaviors, security boundaries and failure cases. Preserve earlier records and guides without importing their runtime assumptions or pass counts.

### Codebase map

Keep `CODEBASE_MAP.json` a flat JSON object keyed by unique, case-correct repository-relative file paths with forward slashes. Each value is a metadata object with a concise responsibility summary. Where applicable include namespace, classes, traits, inheritance, properties, constants and method or function signatures with visibility, modifiers, parameters and declared returns. Omit empty fields, bodies, secrets, installed dependencies, caches and build artifacts. No directory entries, wrappers or progress records. Prefer syntax-aware extraction without executing application files.

Assess every applied change, including tests, routes, configuration, infrastructure, dependencies and package structure. Update only affected paths, responsibilities, declarations and architectural boundaries. Remove stale entries in scope and preserve other content. Validate JSON, key uniqueness, path existence, metadata types and changed declarations against source. Leave the file untouched if indexed information is unchanged. Report missing or stale entries in review. A guide includes map instructions only.

## 3. Architecture and Aureus ERP

Read the [Simplified Architecture Rules](Simplified%20Architecture%20Rules.md) before planning, writing, testing or reviewing any Phase 3 or later change or guide. Check every application method contract and relevant variable annotation against real values. Apply complexity limits and get prior approval for justified exceptions. These rules take priority over Aureus conventions. Report blockers with the violated rule, location, impact, simpler safe alternative and tradeoffs.

Follow the [design rules](features/step-3-simplified-architecture-and-core-reconstruction/README.md#design-rules) and [resource ownership contract](CrownFalcon%20Development%20Roadmap.md#resource-registration-and-lifecycle-ownership). Phase 3 reconstructs one mandatory Core. Optional module coordination belongs to Phase 4 and automated production provisioning to Phase 5. Preserve Website followed by Blog with Blog depending on Website.

Resolve trusted inputs at the entry point. Pass the verified scope, actor and restricted connection explicitly. Keep the default connection central. Inject stable dependencies. Keep framework state at its boundary and restore it on all exits. Avoid hidden queries, service location, mutable singletons, static current-user or tenant lookups, global switches and speculative compatibility layers. A reused worker must be safe after a failed operation.

Before designing or implementing any responsibility, inspect the relevant [Aureus ERP source](https://github.com/aureuserp/aureuserp) and [developer documentation](https://github.com/aureuserp/dev-docs). This includes infrastructure, configuration, tests, corrections and refactoring. Reuse sufficiently current verified research. Investigate newly introduced responsibilities. Distinguish a verified absence from inaccessible evidence.

Follow [Decision 02](features/step-3-simplified-architecture-and-core-reconstruction/decisions.md#02--aureus-erp--mandatory-architectural-reference). Summarize direct links, relevant revisions, upstream behavior, classification (Adopt, Adapt, Simplify, Replace, Defer or Exclude), reasons and plugin portability impact in the discussion before significant implementation. Include the evidence in assignments. Check both projects' versions, relevant official documentation, licensing and database compatibility before reuse. Obtain developer approval for dependency changes. Prefer familiar conventions when equally simple and safe.

## 4. Plan just in time

Treat the nine skills and conversation roles as flexible guidance. Combine tasks, change roles or continue in the same conversation as requested. Keep independent review separate from corrections and preserve scope, testing, safety and Git approvals. Keep approved numbering. Each parent discussion plans, coordinates, reviews and accepts its immediate children. Pass concise outcomes, evidence, unresolved issues and lasting decisions upward.

| Discussion | Planning responsibility | Record |
| --- | --- | --- |
| Project planning | Establish phases | Roadmap |
| One per phase | Define sections and architectural goals | Feature README |
| One per section | Define related numbered steps | Feature `implementation.md` |
| Main discussion for one step | Define checkpoints immediately before the step | Feature `implementation.md` when authorized |
| Temporary conversation branch for one checkpoint | Divide it into batches immediately before implementation | Conversation only |

### Planning around working capabilities

Organize every new or revised phase plan around what the developer can try at regular intervals. Follow the [Phase 3 section index](features/step-3-simplified-architecture-and-core-reconstruction/README.md#plan) as an example. Choose the number of sections and steps to fit the work.

1. Group related sections into milestones with a visible outcome. Start with the smallest safe working path, then add capabilities in the order their callers need them. Put prerequisites such as isolation and authorization before exposing the action. Delay unrelated infrastructure until it has a concrete use.
2. Give each numbered step an outcome, immediate verification and required coverage. Check that the inputs, fixtures and entry points exist by that step. If a later integration needs a new consumer, name the later step and put the check in its required coverage. Preserve all acceptance gates.
3. End each section in the implementation plan with a **Developer trial**. Link it from the section index alongside the step range. Specify the starting state, browser or terminal actions, expected result, one reproducible denial or failure, what should remain unchanged and what is still unavailable. Use a focused runnable example for internal work. Avoid temporary access bypasses, public diagnostics and speculative tools.
4. At section handoff, supply verified commands or browser paths, safe fixtures and cleanup instructions. Distinguish observed results from proposed actions. The assistant owns test execution and review. The trial complements the independent debugging walkthrough required for every step.
5. Before approving a plan or revision, trace the trials in order. Reconcile the roadmap, section index, tracker, detailed steps, coverage mapping and incoming references. Preserve historical numbering and evidence when updating forward references.

### Shared checkout

Use one shared development checkout and Git branch with linear history after handoff. Branch conversations only. Never create or switch Git branches without explicit instruction. Follow the [Git rules](features/step-3-simplified-architecture-and-core-reconstruction/decisions.md#4-single-branch-development-and-git-ownership).

## 5. Implement, review and advance

1. **Assign one checkpoint.** The main discussion inspects current source, callers, tests and Git state. Record branch, HEAD, staged, unstaged and untracked work. Capture one `git write-tree` baseline immediately before starting and supply its ID in the [assignment](features/step-3-simplified-architecture-and-core-reconstruction/decisions.md#3-main-discussion--plan-the-current-step). The tree covers the index only. Preserve separate evidence of existing local edits.
2. **Implement one batch.** Verify the baseline, re-read the files, explain the increment and follow the real execution path from the caller through nested operations. Apply the smallest coherent change and run `$simplify-batch`. Prepare tests, documentation and map updates under `$finish-batch` without staging. Show exact non-test changes including new files and a [reading guide](features/step-3-simplified-architecture-and-core-reconstruction/decisions.md#8-teach-through-the-reading-guide) with verified line references, a realistic example, decisions, results and remaining gaps.
3. **Stop for confirmation.** Apply this rule to every batch, including corrections and the final batch. An explicit `$finish-batch` for the reviewed batch counts as confirmation. Questions carry no approval. Recheck before staging. Present changed non-test hunks for confirmation. Include verified tests and their map entries without asking for test review. Stage only the confirmed paths or hunks once per batch and verify the index and remaining work. Preserve unrelated edits. The temporary discussion never commits, tags, resets, restores, stashes or discards work.
4. **Verify and hand off.** After the last confirmed batch, run checkpoint checks and provide the [handoff](features/step-3-simplified-architecture-and-core-reconstruction/decisions.md#11-hand-off-the-checkpoint). Include the original tree ID, staged batches, remaining changes, observed results, research and deviations.
5. **Review independently.** In the main discussion use the recorded tree ID as `baseline_tree` and inspect `git diff --cached "$baseline_tree" --`, unstaged changes and relevant untracked files. Verify the baseline, callers, tests, map, Aureus evidence and acceptance criteria. Trace one success and one denial or failure through storage, decisions, effects and cleanup. Require developer confirmation of independent diagnosis and modification before step acceptance. Report actionable findings with paths, lines and impact. Return corrections to the same temporary discussion against the same baseline. Accept only after resolving findings and verification gaps.
6. **Close the step.** After all checkpoints pass, submit the whole step to the section discussion. When authorized, record progress and dated evidence in the feature plan, keep its README aligned and update the short current pointer only after acceptance. Check the final staged step against HEAD, including approved documentation. Resolve unrelated staged work before committing. On explicit developer request make one commit for the accepted step before starting the next step.
7. **Close milestones.** The phase discussion accepts completed sections. The developer accepts the phase. With explicit authorization place one annotated tag on each accepted section's final commit and one on the accepted phase's final commit. Never rewrite history or move existing tags.

## 6. Optional implementation guides

Only an explicit guide request authorizes creating or revising `implementations/{feature-name}/step-NN-short-description.md`. Use the feature directory name including its roadmap prefix. Keep historical guides. Create only the requested current file and its parent if needed. Do not apply instructions, edit the map or tracking files, run the proposed setup or generate future guides. A guide does not bypass batch confirmation or review.

Each guide must stand alone. Include all nine items below.

1. **Step and objective:** its number, purpose, and link to the approved feature milestone.
2. **Prerequisites and current behavior:** what already exists and which previous results it depends on.
3. **Affected files:** exact paths and explicit instructions to create, replace the entire file, or delete it.
4. **Implementation:** complete final file contents in code blocks, ordered as a developer would naturally create and connect them, with all required commands and necessary explanations only.
5. **Expected output:** observable behavior when the step works.
6. **Verification.** Include the integrated tests, setup, commands and expected results for the step and any required manual checks.
7. **Failure handling:** relevant pitfalls, cleanup, and any destructive commands clearly identified.
8. **Map and review handoff.** Specify affected map entries, validation, completion criteria, diff and verification evidence for independent review.
9. **Maintainability evidence.** Include accurate PHPDoc, a concise success and failure trace, breakpoints, a change location, approved exceptions and the assertions that demonstrate each outcome.

### Natural Implementation Order

- Explain the entry point first and follow calls in execution order. Place prerequisites before dependent commands, then verify and clean up.
- Introduce each file with its exact path and an unambiguous create or replace instruction. Put its complete final contents immediately afterward in a correctly labeled code block.
- Keep explanations limited to necessary prerequisites, non-obvious decisions, execution order, failure handling, and expected results. Do not add teaching sections, basic syntax explanations, or line-by-line commentary.
- Identify any temporary broken state and when it is safe to run the application again. Include meaningful checks where needed without interrupting the implementation with repeated summaries.
- The required contents above are a coverage checklist, not a mandatory section order. Keep supporting inventories and references from interrupting the implementation sequence.

### Complete Code and Necessary Explanations

- Supply complete working code for every file created or modified in the current step, including configuration, registration, supporting files, and test code and setup. Give the full final contents of existing files as well as new files; do not substitute partial snippets, insertion instructions, or a diff for the complete file.
- Keep each file's final contents together in a code block that can be copied directly. Do not split a file into teaching excerpts or require the developer to assemble fragments.
- Do not use pseudocode, TODOs, omitted sections, or instructions such as "implement the remaining logic" or "repeat for the other files". Identify file deletions explicitly. For generated artifacts such as lock files, provide the exact regeneration command rather than fabricated file contents.
- Include every setup, generation, migration, build, formatting, verification, and cleanup command needed for the step, with the working directory or container and expected result. Clearly separate commands from file contents and state how generated files relate to the supplied final code.
- The developer must be able to complete the step by following the document in order, without inventing missing code, discovering undocumented setup, or depending on a future step. Previously verified steps may be listed as prerequisites rather than repeated.
- Resolve missing information that affects correctness before generating the file. For secrets or environment-specific inputs, provide a concrete generation or configuration instruction; never invent credentials or present unresolved placeholders as working code.
- Keep prose concise. Brevity must not remove complete code, required commands, necessary failure handling, or verification evidence requirements.

Provide code only for the current step. Avoid unrelated refactoring, speculative abstractions, dependency changes outside the approved scope, and instructions that assume future steps already exist. Complete code is a requirement for the proposed implementation, not a claim that it has already been executed or verified.

The repository takes precedence if it differs from the generated file. Adapt the next proposal to the implementation the developer actually chose, provided it satisfies the agreed requirements.

## 7. Verification and Completion

The temporary discussion runs the applicable checks and reports the actual commands, outcomes, test and assertion counts, skips, cleanup, limitations and unverified behavior. Distinguish observed evidence from developer-reported results. The main discussion independently checks the evidence. Blocked required checks remain pending.

The assistant creates, runs and reviews tests as part of implementation. The developer reviews the implementation and its observable behavior. Never ask for test review. Report concise outcomes and remaining gaps, then supply detailed evidence in the checkpoint handoff.

- **After each batch.** Identify the decisions and failure paths that changed. Add focused Pest tests where existing coverage is insufficient. Test behavior through the appropriate entry point. Run affected tests, PHP lint and `vendor/bin/pint --dirty --format agent` for PHP changes. Inspect whitespace, the map and any formatter changes. Use appropriate checks for configuration and documentation.
- **At each checkpoint.** Exercise the combined batches. Add and run broader integration and regression cases covering success, denial, boundaries, transactions, rollback, cleanup, retries and cross-scope isolation as applicable. Include a browser test when interaction is the behavior and the environment supports it. Recheck affected behavior after corrections.
- **At each step.** Build a concise record mapping each requirement, changed decision, boundary, failure path and required coverage item to the test and result that proves it. Include any required manual evidence separately. Inspect uncovered branches directly, add missing tests and verify the complete operation. Run the narrow suite then the full applicable serial suite with zero skipped required cases. Include asset builds for UI changes. Any untested required behavior, failed check or unavailable evidence keeps the step open.

Include checkpoint and step coverage with the final batch at that level. The main discussion independently reviews the complete diff including tests. If review reveals gaps, return them to the implementation discussion for correction and rerun. Keep the tests in the same step commit.

**One command for every test.** From Phase 3 Step 03 onward, maintain one documented repository-root command for the complete serial suite. Each new test must run automatically with that command. Put setup, fixtures, environment variables, services and cleanup in the runner or tests. Never require per-test instructions, manual preparation, a particular test order or a separate suite invocation. Focused runs remain optional for debugging. Verify new coverage through the full command before step acceptance.

Use only database-free checks until the guarded disposable environment is available. Database, queue, cache, storage isolation and tenant checks require the uniquely named disposable project with its safety bootstrap. Never weaken guards or use development data.

### Temporary Checks Use `playground.php`

**Decision recorded 2026-10-19.** Put temporary executable PHP checks, experiments, and diagnostic code in the repository-root `playground.php`. Keep this file for temporary checks only. Do not introduce application behavior, permanent regression coverage, or a required production/deployment dependency there. Permanent tests belong in the appropriate Pest test suite.

Do not supply temporary PHP through shell heredocs, `php -r`, Tinker snippets, or separate throwaway script files. Run the saved file directly with `php playground.php`, using explicit arguments when several temporary check modes are needed. Ordinary Artisan, test-runner, formatting, build, and infrastructure commands remain appropriate; this decision governs temporary PHP check code, not every verification command. Existing permanent test helpers and subprocess fixtures remain part of their test suites.

Before running or proposing a temporary check, inspect the current playground if present. If the base has no playground, record that fact and remove only the temporary file created for the check on success or failure. Every implementation guide that needs a temporary check must provide its complete temporary `playground.php` contents, the exact execution command and container/project, expected output and exit status, and cleanup instructions. Do not add a playground check when existing tests already prove the behavior.

Preserve the developer's existing playground contents and uncommitted edits with a backup before replacement. On success or failure, put back the exact backup without using Git to discard edits. Temporary probes and generated resources must also be cleaned up. Playground changes are diagnostic work, not feature completion evidence by themselves, and must not become part of the production implementation.

The same isolation rules apply to the playground. State the testing project explicitly and guard against an unset project variable. When containers use copied source, refresh that copy after saving the playground and after restoring it. Do not weaken environment guards or run these checks against development data. Permanent regression coverage and the required suite still apply after a successful playground check.
