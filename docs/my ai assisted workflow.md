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

Read `docs/CURRENT_FEATURE.md` first. Discover shared `docs/*.md` files and read the relevant documents, then the selected feature's `README.md` and `implementation.md` under `docs/features/{feature-name}/`.

Use the business specification for requirements and architectural intent, and the development roadmap for feature order. Reading either does not authorize work beyond the current task.

Feature documentation stores the approved plan, scope, decisions, progress, and verification evidence. It is not proof that planned behavior is implemented.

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

Keep the overall feature plan in `docs/features/{feature-name}/implementation.md`. Put the detailed code and manual instructions for each individual step in `implementations/{feature-name}/`. Do not duplicate the full feature plan into every step file.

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

Testing belongs within each step. Avoid sequences that defer the first useful check until most implementation work is complete.

Once the plan is approved, prepare only its first step. Subsequent steps depend on review and verification of the developer's actual implementation.

## 5. Generate, Implement, Review, and Advance

### A. Analyze the Current Step

ChatGPT Work reads the current repository, applicable project rules, the approved plan, and any earlier implementation files relevant to the current step.

Identify existing behavior, affected files, installed package versions, dependencies, constraints, and any discrepancy between the plan and the code. Resolve material discrepancies before proposing dependent work. Inspect only what is relevant to the current step.

### B. Generate One Implementation File

Write the current step's file in `implementations/{feature-name}/`. Include complete, copy-ready working code and every command needed to finish and verify that step. Specify exactly where each code block belongs. Keep explanations minimal and include only what is necessary to apply the changes correctly.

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

Once the reviewed implementation meets the acceptance criteria and its checks have passed, report that the step is complete. Reinspect the current repository before generating the next numbered implementation file.

Continue the same cycle, one file at a time. The final step ends with feature completion rather than generating additional work. Do not advance because a document was generated, code was pasted, or a previous plan predicted success.

## 6. Contents of Each Implementation File

Each file must stand alone and contain:

1. **Step and objective:** its number, purpose, and link to the approved feature milestone.
2. **Prerequisites and current behavior:** what already exists and which previous results it depends on.
3. **Affected files:** exact paths and whether to create the file, replace its entire contents, or replace a precisely identified block.
4. **Manual implementation:** complete, copy-ready code and all required commands in execution order, following existing conventions.
5. **Expected output:** observable behavior when the step works.
6. **Immediate verification:** focused tests, manual checks, and expected results.
7. **Failure handling:** relevant pitfalls, cleanup, and any destructive commands clearly identified.
8. **Completion criteria and review handoff:** what diff and verification evidence the developer should provide before advancing.

### Complete Code, Minimal Explanation

- Include all working code added or changed in this step: imports, namespaces, registration, configuration, supporting files, and tests where required. Do not use pseudocode, TODOs, omitted sections, or instructions such as "implement the remaining logic" or "repeat for the other files".
- Give the complete contents of every new file. For existing files, prefer the complete final file when practical; otherwise provide an exact existing block to locate and its complete replacement, or a unique insertion anchor with an explicit before/after instruction. Never make the developer guess where to paste code or merge disconnected fragments. Do not use a diff as the only copy-ready implementation.
- Include every setup, generation, migration, build, formatting, and verification command needed for the step, with the working directory or container and expected result. Clearly distinguish commands from file contents and explain how generated files relate to the supplied code.
- The developer must be able to complete the step by following the document in order, without inventing missing code, discovering undocumented setup, or depending on a future step. Previously verified steps may be listed as prerequisites rather than repeated.
- Resolve missing information that affects correctness before generating the file. For secrets or environment-specific inputs, provide a concrete generation or configuration instruction; never invent credentials or present unresolved placeholders as working code.
- Keep prose short and limited to necessary prerequisites, paste locations, execution order, non-obvious decisions, and relevant failure handling. Omit tutorials, repeated summaries, and explanations of obvious code. Brevity must not remove required code or verification instructions.

Provide code only for the current step. Avoid unrelated refactoring, speculative abstractions, dependency changes outside the approved scope, and instructions that assume future steps already exist. Complete code is a requirement for the proposed implementation, not a claim that it has already been executed or verified.

The repository takes precedence if it differs from the generated file. Adapt the next proposal to the implementation the developer actually chose, provided it satisfies the agreed requirements.

## 7. Verification and Completion

The developer runs the applicable tests, formatting, build, and manual checks. Follow the project's verification rules and use the narrowest meaningful checks first.

For this Laravel project, include focused tests and Pint when PHP changes require it, and request the complete test suite as the final regression check. Other steps may need container, database, routing, or browser verification instead.

Keep test results specific: identify the check, its outcome, and any limitation. Never invent passing evidence. Record durable progress in the feature documents when the developer authorizes that documentation update; keep `docs/CURRENT_FEATURE.md` a short pointer.

A step is complete only when its implementation has been reviewed and its required checks have passed. A feature is complete only when all steps and its definition of done are satisfied.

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
Step verified: inspect the updated repository and generate the next file
```

ChatGPT Work proposes and reviews. The developer decides, implements, and verifies.
