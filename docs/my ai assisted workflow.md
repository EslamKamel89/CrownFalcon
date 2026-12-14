# AI-Assisted Development Workflow

## 1. Purpose and Responsibilities

This workflow defines how **ChatGPT Work, the developer, and optionally GitHub Copilot** collaborate on this project.

ChatGPT Work handles planning, repository analysis, implementation-file generation, and review of the developer's changes. The developer reads each implementation file, manually applies or adapts the code, and runs the verification checks. GitHub Copilot may assist with inline coding.

Codex CLI is not part of the implementation-file generation or review workflow. There is no required handoff to a separate CLI task.

The developer remains the final decision-maker and owner of all source-code changes. This workflow governs project tasks regardless of which assistant opens the repository.

## 2. Sources of Truth

### Repository — What Is Implemented

The selected implementation checkout is authoritative for source code, tests, configuration, dependencies, and runtime structure. Inspect the relevant files before generating or reviewing a step. Do not assume that previously generated instructions were applied exactly as written.

If the current repository is unavailable in ChatGPT Work, ask for the relevant current files and diff. State any review limits; never claim to have inspected inaccessible files or run checks that were not run.

### Feature Documentation — Approved Intent and Progress

Read `docs/CURRENT_FEATURE.md` first. Discover shared `docs/*.md` files and read the relevant documents, then the selected feature's `README.md` and `implementation.md` under `docs/features/step-{roadmap-number}-{feature-name}/`.

Use the business specification for requirements and architectural intent, and the development roadmap for feature order. Reading either does not authorize work beyond the current task.

Feature documentation stores the approved plan, scope, decisions, progress, and verification evidence. It is not proof that planned behavior is implemented.

**Phase 3 handoff.** Use the [rewrite checkout](features/step-3-simplified-architecture-and-core-reconstruction/README.md#before-step-01) based on `7be1278`. Preserve the transferred references. Do not repeat the transfer, recreate the branch or assume later application files are present.

Phase 1 is completed history. Phase 2 is archived through Step 58. Earlier instructions, diagrams, package choices and phase numbers are historical. Use the current shared documents and Phase 3 plan for new work. Start from the [coverage mapping](features/step-3-simplified-architecture-and-core-reconstruction/implementation.md#historical-coverage-and-evidence), then inspect only the relevant historical material and actual target files. Carry forward business requirements, failure cases and security boundaries. Reuse suitable behavioral tests and replace obsolete package-specific expectations. Never transfer pass counts or mark a reconstruction step complete from an earlier result.

The base predates `CODEBASE_MAP.json`. At initial handoff, verify the Git tree and targeted paths directly if no valid index exists. Establish the map from that checkout in Step 01. Do not copy a later checkout’s index or use it as proof of target declarations. Thereafter consult it before source exploration, assess it after each applied change and maintain it with the affected implementation or testing diff.

Aureus ERP is the primary architectural reference. Before designing a feature, inspect relevant implementations in its [source repository](https://github.com/aureuserp/aureuserp) and [documentation repository](https://github.com/aureuserp/dev-docs). Record useful sources and explain adaptations for CrownFalcon's mandatory Core and tenant isolation. The product focus is the BOS. Website and Blog are the selected small domain modules used to validate it after the platform foundation, preserving `Blog → Website`. Broader domain products are later work and must not become prerequisites for BOS MVP completion.

### Phase 3 architecture and review

Read the [Simplified Architecture Rules](Simplified%20Architecture%20Rules.md) before planning or generating any Phase 3 or later step. Apply the complexity questions and limits to the proposed solution. Simplify it or resolve exceptions before implementation. Examples from Aureus and earlier phases cannot override these rules.

Use the [Phase 3 design rules](features/step-3-simplified-architecture-and-core-reconstruction/README.md#design-rules). Keep one mandatory Core under `plugins/islamdev/core/` with explicit Composer autoloading, Laravel registration and separate panel contributions. Keep the central default stable. Pass verified scope and connection explicitly, check local authorization through ordinary methods, and expose queries, transactions and cleanup. Do not reintroduce Stancl Tenancy, Spatie Laravel Permission, Nwidart or historical provider inheritance and manifest merging as prerequisites. Confirm the target’s installed versions before relying on APIs.

Follow the [resource ownership contract](CrownFalcon%20Development%20Roadmap.md#resource-registration-and-lifecycle-ownership). Phase 3 reconstructs and completes Core. Phase 4 adds optional tenant activation and execution checks. Phase 5 adds automated production provisioning. Historical phases retain their own original numbering within their records.

Review each pair with a concrete input. Trace the caller, verified actor, selected database, authorization, executed queries, state changes and failure cleanup. The developer must be able to explain where to debug and modify the operation independently. Reject unnecessary complexity, hidden side effects and unexplained global dependencies even when all tests pass. Require independent developer confirmation before closing the pair. Reuse verified source references where adequate. Add substantial new scope only in a separately approved pair.

### Implementation Files — Instructions for One Step

Generated implementation Markdown belongs in:

```text
implementations/{feature-name}/step-NN-short-description.md
```

Use the feature directory name including its roadmap prefix. Phase 3 starts a new sequence under `implementations/step-3-simplified-architecture-and-core-reconstruction/`. For example, the first requested guide would be `step-01-establish-the-rewrite-baseline.md`. Keep the existing historical directories intact. The phase number, section number and local step number are distinct.

Keep the overall feature plan in `docs/features/step-{roadmap-number}-{feature-name}/implementation.md`. Put the detailed code and manual instructions for each individual step in `implementations/{feature-name}/`. Do not duplicate the full feature plan into every step file.

## 3. Default File-Change Boundary

During normal step generation, ChatGPT Work may create **only the requested implementation Markdown file**, including its parent directory if needed. It must not apply the proposed implementation or modify application code, tests, configuration, dependencies, infrastructure, or other documentation.

During diff review, ChatGPT Work analyzes and responds without editing files. Describe required corrections for the developer to implement manually. Revise the current implementation file only when the developer requests a revision; keep the same filename and step number.

Generate one step file at a time, in order. Do not generate future files, placeholders, or batches of steps. Retain completed step files as history.

A separate explicit request to edit documentation, record progress, or change source code authorizes only that requested scope. Approval of a feature plan or a request to generate an implementation file is not permission to implement its code.

Progress and pointer edits follow the same boundary: update them when requested and only with supporting evidence. Otherwise, report the reviewed status in the conversation and identify any documentation update still needed.

## 4. Plan the Feature

ChatGPT Work and the developer agree on:

- The objective and scope.
- Constraints and architectural decisions.
- Small steps in dependency order.
- A clear, testable output for every step.
- Immediate verification checks for each output.

Keep each implementation small enough for manual review and independent verification. Plan an implementation step followed immediately by a dedicated testing step, with separate outputs and consecutive step numbers. Both use the existing `step-NN-short-description.md` convention; testing filenames should describe the behavior being tested.

Implementation outputs contain working application changes and commands for existing regression tests and immediate checks. Testing outputs contain new or updated test code and any test setup. Do not combine those outputs or batch-generate them. Changes to test namespaces or discovery required to keep existing regression tests runnable during a code move belong with that move; new behavior coverage follows in the testing output.

Keep tests focused on a single behavior. Use Pest browser testing when browser interaction is the behavior under test and the project supports it. An implementation/testing pair must pass review and required checks before another implementation begins. This sequence applies to future work and does not rewrite completed infrastructure steps.

Once the plan is approved and the prerequisites are met, prepare only the explicitly requested current step. Subsequent steps depend on review and verification of the developer's actual implementation.

## 5. Generate, Implement, Review, and Advance

### A. Analyze the Current Step

ChatGPT Work reads the current repository, applicable project rules, the approved plan, and any earlier implementation files relevant to the current step.

Identify existing behavior, affected files, installed package versions, dependencies, constraints, and any discrepancy between the plan and the code. Resolve material discrepancies before proposing dependent work. Inspect only what is relevant to the current step.

### B. Generate One Implementation File

Write the current step's file in `implementations/{feature-name}/` with complete, copy-ready final contents for every file created or modified, each in a code block labeled with its exact path and create/replace instruction. Present files and commands in the logical, natural order a developer would implement them. Include only explanations needed to apply and verify the changes correctly; do not write a study lesson or explain basic syntax. Include every required setup, formatting, verification, and cleanup command and its expected result. This applies to implementation and dedicated testing steps.

Then stop and wait for the developer's implementation. Do not execute the instructions, modify other files, or generate the next step.

### C. Developer Implements and Verifies

The developer reads the file, manually applies or adapts the code, and runs its immediate checks. GitHub Copilot may assist with typing and inline suggestions.

The developer then pastes the code diff into the ChatGPT Work discussion together with test output and any required manual verification results. Commands listed in a document are instructions, not evidence that they succeeded.

### D. ChatGPT Work Reviews the Diff

Apply the [review framework](Agent%20Code%20Review%20Framework%20%28ACRF%29.md) in the discussion. Check every changed method contract and relevant variable annotation. Report blockers with the rule, location, impact, simpler option and tradeoffs.

Review the pasted diff against the step's objective and acceptance criteria. Inspect relevant current files for surrounding context when available.

Check correctness, missing work, regressions, relevant isolation or security boundaries, and whether the verification evidence proves the expected behavior. If the pasted diff differs from the checkout, clarify which version is under review before drawing conclusions or preparing the next step.

Report actionable findings with file and line references where possible. Distinguish verified results from assumptions and missing evidence. A diff alone cannot prove runtime behavior.

If corrections are needed, stay on the current step. The developer applies the corrections and provides the updated diff and verification results. Do not fix the application files automatically.

If evidence is missing, request the specific check or output needed. Do not mark the step complete or generate dependent instructions yet.

### E. Advance Only After Review and Verification

Once the implementation diff and immediate checks are accepted, report it as ready for its testing step, with the pair still incomplete. Reinspect the repository and generate only the requested testing file next. After its test diff is reviewed and required checks pass, report the pair complete; only then may the next implementation begin.

Continue the same cycle, one file at a time. The final step ends with feature completion rather than generating additional work. Do not advance because a document was generated, code was pasted, or a previous plan predicted success.

## 6. Contents of Each Implementation File

Each file must stand alone and contain:

1. **Step and objective:** its number, purpose, and link to the approved feature milestone.
2. **Prerequisites and current behavior:** what already exists and which previous results it depends on.
3. **Affected files:** exact paths and explicit instructions to create, replace the entire file, or delete it.
4. **Implementation:** complete final file contents in code blocks, ordered as a developer would naturally create and connect them, with all required commands and necessary explanations only.
5. **Expected output:** observable behavior when the step works.
6. **Immediate verification:** existing focused regression tests and manual checks for implementation steps; new or updated focused tests, execution commands, and expected results for testing steps.
7. **Failure handling:** relevant pitfalls, cleanup, and any destructive commands clearly identified.
8. **Completion criteria and review handoff:** what diff and verification evidence the developer should provide before advancing.
9. **Maintainability evidence.** Include accurate PHPDoc in the supplied code, a concise success and failure trace, where to debug or change the behavior, and any approved exceptions. For test steps identify the assertions that prove each outcome.

### Natural Implementation Order

- Order files and commands by their dependencies and the actual developer workflow: prerequisites and setup, files that other code depends on, integration and registration, verification, then cleanup. Adapt this order to the current step.
- Introduce each file with its exact path and an unambiguous create or replace instruction. Put its complete final contents immediately afterward in a correctly labeled code block.
- Keep explanations limited to necessary prerequisites, non-obvious decisions, execution order, failure handling, and expected results. Do not add teaching sections, basic syntax explanations, or line-by-line commentary.
- Identify any temporary broken state and when it is safe to run the application again. Include meaningful checks where needed without interrupting the implementation with repeated summaries.
- The required contents above are a coverage checklist, not a mandatory section order. Keep supporting inventories and references from interrupting the implementation sequence.

### Complete Code and Necessary Explanations

- Supply complete working code for every file created or modified in the current step, including configuration, registration, supporting files, and dedicated test code/setup. Give the full final contents of existing files as well as new files; do not substitute partial snippets, insertion instructions, or a diff for the complete file.
- Keep each file's final contents together in a code block that can be copied directly. Do not split a file into teaching excerpts or require the developer to assemble fragments.
- Do not use pseudocode, TODOs, omitted sections, or instructions such as "implement the remaining logic" or "repeat for the other files". Identify file deletions explicitly. For generated artifacts such as lock files, provide the exact regeneration command rather than fabricated file contents.
- Include every setup, generation, migration, build, formatting, verification, and cleanup command needed for the step, with the working directory or container and expected result. Clearly separate commands from file contents and state how generated files relate to the supplied final code.
- The developer must be able to complete the step by following the document in order, without inventing missing code, discovering undocumented setup, or depending on a future step. Previously verified steps may be listed as prerequisites rather than repeated.
- Resolve missing information that affects correctness before generating the file. For secrets or environment-specific inputs, provide a concrete generation or configuration instruction; never invent credentials or present unresolved placeholders as working code.
- Keep prose concise. Brevity must not remove complete code, required commands, necessary failure handling, or verification evidence requirements.

Provide code only for the current step. Avoid unrelated refactoring, speculative abstractions, dependency changes outside the approved scope, and instructions that assume future steps already exist. Complete code is a requirement for the proposed implementation, not a claim that it has already been executed or verified.

The repository takes precedence if it differs from the generated file. Adapt the next proposal to the implementation the developer actually chose, provided it satisfies the agreed requirements.

## 7. Verification and Completion

The developer runs the applicable tests, formatting, build, and manual checks. Follow the project's verification rules and use the narrowest meaningful checks first.

### Temporary Checks Use `playground.php`

**Decision recorded: 2026-10-19.** Always put temporary executable PHP checks, experiments, and diagnostic code in the repository-root `playground.php`. Keep this file for temporary checks only. Do not introduce application behavior, permanent regression coverage, or a required production/deployment dependency there. Permanent tests belong in the appropriate Pest test suite.

Do not supply temporary PHP through shell heredocs, `php -r`, Tinker snippets, or separate throwaway script files. Run the saved file directly with `php playground.php`, using explicit arguments when several temporary check modes are needed. Ordinary Artisan, test-runner, formatting, build, and infrastructure commands remain appropriate; this decision governs temporary PHP check code, not every verification command. Existing permanent test helpers and subprocess fixtures remain part of their test suites.

Before proposing a temporary check, inspect the current playground if present. If the base has no playground, record that fact and remove only the temporary file created for the check on success or failure. Every implementation guide that needs a temporary check must provide its complete temporary `playground.php` contents, the exact execution command and container/project, expected output and exit status, and cleanup instructions. Do not add a playground check when existing tests already prove the behavior.

Preserve the developer's existing playground contents and uncommitted edits with a backup before replacement. Include restoration on both success and failure; restore the exact backup rather than resetting the file to Git. Temporary probes and generated resources must also be cleaned up. Playground changes are diagnostic work, not feature completion evidence by themselves, and must not become part of the production implementation.

Until the guarded test environment is available in Phase 3, use only database-free baseline checks. Run checks that touch database, queue, cache, filesystem isolation, or tenant state only in the project's isolated testing environment, using its existing safety bootstrap. State the testing project explicitly and guard against an unset project variable. When containers use copied source, refresh that copy after saving the playground and after restoring it. Do not weaken environment guards or run these checks against development data. A successful playground check does not replace the dedicated testing step or required regression suite.

This decision applies to future guides and revisions of the current guide. Keep completed feature records and historical implementation instructions as history; do not rewrite unrelated steps.

For this Laravel project, include focused tests and Pint when PHP changes require it, and request the complete test suite as the final regression check. Other steps may need container, database, routing, or browser verification instead.

Keep test results specific: identify the check, its outcome, and any limitation. Never invent passing evidence. Record durable progress in the feature documents when the developer authorizes that documentation update; keep `docs/CURRENT_FEATURE.md` a short pointer.

An implementation/testing pair is complete only when both diffs have been reviewed and all required checks pass. Acceptance of the implementation output alone is not feature completion. A feature is complete only when all pairs and its definition of done are satisfied.

## 8. Operating Loop

```text
ChatGPT Work: plan and inspect the current repository
  ↓
ChatGPT Work: generate ONE implementation Markdown file
  ↓
Developer: read, manually implement, and verify
  ↓
Developer: paste the diff and verification results
  ↓
ChatGPT Work: review against the acceptance criteria
  ↓
Corrections or missing evidence? Stay on this step and review again
  ↓
Implementation accepted: inspect the repository and generate ONE testing file
  ↓
Developer: implement tests, run checks, and provide diff/results
  ↓
ChatGPT Work: review tests and evidence; resolve findings
  ↓
Pair verified: inspect the repository before the next implementation
```

ChatGPT Work proposes and reviews. The developer decides, implements, and verifies.
