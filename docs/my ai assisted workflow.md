# AI-Assisted Development Workflow

## 1. Purpose and Responsibilities

This workflow defines how **ChatGPT Work, the developer, and optionally GitHub Copilot** collaborate on this project.

ChatGPT Work handles planning, repository analysis, implementation-file generation, and review of the developer's changes. The developer reads each implementation file, manually applies or adapts the code, and runs the verification checks. GitHub Copilot may assist with inline coding.

Codex CLI is not part of the implementation-file generation or review workflow. There is no required handoff to a separate CLI task.

The developer remains the final decision-maker and owner of all source-code changes. This workflow governs project tasks regardless of which assistant opens the repository.

## 2. Sources of Truth

### Repository — What Is Implemented

The current repository is authoritative for source code, tests, configuration, dependencies, and runtime structure. Inspect the relevant files before generating or reviewing a step. Do not assume that previously generated instructions were applied exactly as written.

If the current repository is unavailable in ChatGPT Work, ask for the relevant current files and diff. State any review limits; never claim to have inspected inaccessible files or run checks that were not run.

### Feature Documentation — Approved Intent and Progress

Read `docs/CURRENT_FEATURE.md` first. Discover shared `docs/*.md` files and read the relevant documents, then the selected feature's `README.md` and `implementation.md` under `docs/features/step-{roadmap-number}-{feature-name}/`.

Use the business specification for requirements and architectural intent, and the development roadmap for feature order. Reading either does not authorize work beyond the current task.

Feature documentation stores the approved plan, scope, decisions, progress, and verification evidence. It is not proof that planned behavior is implemented.

The shared documents incorporate the subsequent decisions from tenant infrastructure's thoughts document. Preserve `docs/features/step-1-tenant-infrastructure/` as completed history; its earlier workflow and statements that shared-document updates are pending do not govern new feature plans.

Aureus ERP is the primary architectural reference. Before designing a feature, inspect relevant implementations in its [source repository](https://github.com/aureuserp/aureuserp) and [documentation repository](https://github.com/aureuserp/dev-docs). Record useful sources and explain adaptations for CrownFalcon's mandatory Core and tenant isolation. The product focus is the BOS. Website and Blog are the selected small domain modules used to validate it after the platform foundation, preserving `Blog → Website`. Broader domain products are later work and must not become prerequisites for BOS MVP completion.

### Agreed Package Architecture

Future plans use the `islamdev` Composer vendor and `IslamDev` PHP namespace root, with Aureus-style packages under `plugins/islamdev/<plugin>/`, with package Composer manifests merged by the root Composer configuration and a shared provider extending Spatie Laravel Package Tools. Step 2 transitions from the currently installed Nwidart loader; inspect the repository to distinguish planned structure from implemented structure. Specify compatible dependency changes, provider registration, autoloading, migration paths, and test discovery as explicit implementation work, followed by verification.

Keep one mandatory Core with internal Security, Tenancy, Module Management, and Settings responsibilities. Preserve the shared User model with separate central/tenant records. Separate central/tenant migrations and platform/tenant panel registration. Tenant-specific optional activation and state belong to Step 3, independent of package loading. These approved decisions supersede the historical thoughts document’s preference for the installed module package.

Feature directory prefixes identify roadmap milestones: `docs/features/step-1-tenant-infrastructure/` and `docs/features/step-2-core-foundation-and-access-management/`. They are separate from the small implementation/test step numbers inside each feature. This documentation-directory naming does not rename the existing `implementations/{feature-name}/` output directories.

### Implementation Files — Instructions for One Step

Generated implementation Markdown belongs in:

```text
implementations/{feature-name}/step-NN-short-description.md
```

Use a zero-padded step number and a descriptive lowercase filename. For tenant infrastructure, use:

```text
implementations/tenant-infrastructure/step-01-run-laravel-with-postgresql-in-docker.md
```

This is a naming example, not a claim that the file already exists.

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

Once the plan is approved, prepare only its first step. Subsequent steps depend on review and verification of the developer's actual implementation.

## 5. Generate, Implement, Review, and Advance

### A. Analyze the Current Step

ChatGPT Work reads the current repository, applicable project rules, the approved plan, and any earlier implementation files relevant to the current step.

Identify existing behavior, affected files, installed package versions, dependencies, constraints, and any discrepancy between the plan and the code. Resolve material discrepancies before proposing dependent work. Inspect only what is relevant to the current step.

### B. Generate One Implementation File

Write the current step's file in `implementations/{feature-name}/` as a study lesson that guides the developer through implementing and understanding the code. Follow the natural order a developer would write and connect the implementation. Introduce concepts when they become relevant, explain the supplied code and its purpose, and give advanced concepts more depth. Include complete, copy-ready code, exact paste locations, every required command, and expected results so the same lesson supports both studying and direct implementation. This applies to implementation and dedicated testing steps.

Then stop and wait for the developer's implementation. Do not execute the instructions, modify other files, or generate the next step.

### C. Developer Implements and Verifies

The developer reads the file, manually applies or adapts the code, and runs its immediate checks. GitHub Copilot may assist with typing and inline suggestions.

The developer then pastes the code diff into the ChatGPT Work discussion together with test output and any required manual verification results. Commands listed in a document are instructions, not evidence that they succeeded.

### D. ChatGPT Work Reviews the Diff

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
3. **Affected files:** exact paths and whether to create the file, replace its entire contents, or replace a precisely identified block.
4. **Implementation lesson:** a guided study lesson in natural developer coding order, explaining all supplied code and relevant concepts, with greater depth for advanced topics, complete copy-ready code, all required commands, and useful checkpoints, following existing conventions.
5. **Expected output:** observable behavior when the step works.
6. **Immediate verification:** existing focused regression tests and manual checks for implementation steps; new or updated focused tests, execution commands, and expected results for testing steps.
7. **Failure handling:** relevant pitfalls, cleanup, and any destructive commands clearly identified.
8. **Completion criteria and review handoff:** what diff and verification evidence the developer should provide before advancing.

### Study Lesson and Natural Implementation Order

- Organize the document around the sequence of actions a developer would naturally take, rather than grouping all file contents or commands together. Respect dependencies: prepare prerequisites before using them, introduce files before referencing them, and run checks when the required changes are ready.
- Use numbered sections that guide both learning and implementation. Before each meaningful action, explain what the developer is about to build, the concepts needed to understand it, and why it belongs at that point. Place the relevant complete code or command beside its explanation.
- Explain all code supplied in the lesson: imports and namespaces, classes and methods, arguments and return values, configuration, registration, control flow, setup commands, and test assertions. Explain straightforward parts concisely or together; give advanced mechanisms, lifecycle interactions, isolation boundaries, and non-obvious failure handling enough detail to understand how and why they work. Do not leave a code block unexplained or substitute a source link for its explanation.
- Connect explanations to the actual implementation. Show how files and components interact, how execution or data flows through them, and what breaks if an important dependency or ordering rule is missed. Keep the teaching within the current step's scope.
- Add checkpoints at meaningful transitions so the developer knows what should now exist or work before continuing. Explain any temporary broken state and exactly when the application can safely be run again.
- Keep setup, edits, dependency updates, registration, verification, and cleanup in the order required by the actual step. Do not impose a fixed template when a different sequence is more natural for that task.
- The required contents above are a coverage checklist, not a mandatory section order. Introduce paths and create/replace/insert instructions where the developer uses them; place supporting inventories and references where they do not interrupt the walkthrough.

### Complete Code for Study and Copying

- Include all working code added or changed in this step: imports, namespaces, registration, configuration, supporting files, and, for the dedicated testing step, complete test code and test setup. Do not use pseudocode, TODOs, omitted sections, or instructions such as "implement the remaining logic" or "repeat for the other files".
- Give the complete contents of every new file. For existing files, prefer the complete final file when practical; otherwise provide an exact existing block to locate and its complete replacement, or a unique insertion anchor with an explicit before/after instruction. Never make the developer guess where to paste code or merge disconnected fragments. Do not use a diff as the only copy-ready implementation.
- Include every setup, generation, migration, build, formatting, and verification command needed for the step, with the working directory or container and expected result. Clearly distinguish commands from file contents and explain how generated files relate to the supplied code.
- The developer must be able to complete the step by following the document in order, without inventing missing code, discovering undocumented setup, or depending on a future step. Previously verified steps may be listed as prerequisites rather than repeated.
- Resolve missing information that affects correctness before generating the file. For secrets or environment-specific inputs, provide a concrete generation or configuration instruction; never invent credentials or present unresolved placeholders as working code.
- Keep complete code blocks easy to find and copy without extracting code from prose or assembling unexplained fragments. If an explanation breaks a file into smaller teaching excerpts, also provide its complete final contents or the exact complete replacement blocks and insertion anchors required above. Clearly distinguish explanatory excerpts from code to apply.
- Use as much explanation as understanding the current step requires, especially for advanced concepts. Avoid repeated summaries and unrelated tutorials, but do not prioritize brevity over teaching the supplied code. The lesson must leave no required implementation detail unfinished: explanations, complete working code, setup, verification, and cleanup must all be present.

Provide code only for the current step. Avoid unrelated refactoring, speculative abstractions, dependency changes outside the approved scope, and instructions that assume future steps already exist. Complete code is a requirement for the proposed implementation, not a claim that it has already been executed or verified.

The repository takes precedence if it differs from the generated file. Adapt the next proposal to the implementation the developer actually chose, provided it satisfies the agreed requirements.

## 7. Verification and Completion

The developer runs the applicable tests, formatting, build, and manual checks. Follow the project's verification rules and use the narrowest meaningful checks first.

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
