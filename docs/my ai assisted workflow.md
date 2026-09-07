# AI-Assisted Development Workflow

## 1. Purpose

This workflow defines how **ChatGPT Workspace, Codex CLI, GitHub Copilot, and the developer** collaborate during software development.

The primary goals are:

- Keep AI context synchronized with the **current repository state**.
- Preserve the developer's understanding and ownership of the codebase.
- Use AI for reasoning, repository analysis, implementation guidance, and typing acceleration.
- Prevent autonomous agents from becoming the primary implementer.
- Break features into small, independently verifiable implementation steps.
- Minimize unnecessary AI context and iterative agent usage.

The **developer remains the final decision-maker and owner of all source-code changes**.

---

## 2. Sources of Truth

The workflow has three distinct sources of truth:

### Repository — Implementation Truth

The Git repository is authoritative for:

- Current source code.
- Current tests.
- Current configuration.
- Actual runtime structure.
- What is currently implemented.

AI must never assume that a previous conversation, plan, or generated document accurately reflects the repository if the repository can be inspected directly.

### ChatGPT Workspace — Reasoning and Planning Context

ChatGPT Workspace operates against the project's current workspace directory and is used for:

- Requirements analysis.
- Architecture discussions.
- Design exploration.
- Trade-off analysis.
- Learning and conceptual reasoning.
- Reviewing implementation strategies.
- Creating and refining feature plans.
- Recording project-level reasoning and decisions.

ChatGPT Workspace should reason against the **current workspace**, not an assumed or previously uploaded snapshot.

### Implementation Documentation — Intent

Markdown implementation documents describe:

- Why a change is being made.
- What a specific implementation step should accomplish.
- The proposed implementation.
- Expected behavior.
- Verification requirements.

Implementation documents are **proposals/instructions, not the source of truth**. If they conflict with the current repository, the repository takes precedence and the discrepancy must be resolved before implementation continues.

---

# 3. Tool Responsibilities

## 3.1 ChatGPT Workspace — THINK / PLAN

ChatGPT Workspace is the primary environment for reasoning about the project.

Use it for:

- Understanding requirements.
- Exploring architecture.
- Investigating design alternatives.
- Identifying trade-offs.
- Creating feature plans.
- Breaking features into implementation steps.
- Reviewing completed work conceptually.
- Maintaining high-level project context.

ChatGPT Workspace should generally **not autonomously implement source-code changes**.

Its output should primarily be:

```text
requirements
→ understanding
→ decisions
→ architecture
→ implementation plan
```

Important architectural decisions should be recorded in repository documentation when they need to persist beyond the conversation.

---

## 3.2 Codex CLI — REPOSITORY ANALYSIS / IMPLEMENTATION GENERATION

Codex CLI is the repository-aware implementation assistant.

Use it to:

- Inspect the current repository.
- Trace execution paths.
- Locate relevant files, functions, classes, and dependencies.
- Verify assumptions against actual code.
- Explain existing implementation.
- Identify affected code.
- Generate implementation instructions and code.
- Review proposed implementations.
- Help diagnose implementation or test failures.

### Default operating mode

Codex should **not directly modify source files** unless explicitly instructed otherwise.

For normal feature development, Codex generates a Markdown implementation document instead of applying the changes.

Example:

```text
Codex
→ inspect current repository
→ analyze requested step
→ generate implementation document
→ stop
```

The developer then manually applies, adapts, or rejects the proposed changes.

### Repository context rule

Before preparing every implementation step, Codex must reason from the **current repository state**.

It must not blindly continue from a previous implementation document because the developer may have implemented the previous step differently.

### Scope rule

Codex should inspect only the repository context necessary for the current step whenever practical.

Avoid unnecessary analysis of unrelated modules, files, or subsystems.

---

## 3.3 GitHub Copilot — INLINE IMPLEMENTATION ASSISTANCE

GitHub Copilot is the developer's inline coding assistant.

Use it primarily for:

- Inline code completion.
- Function/body completion.
- Boilerplate generation.
- Local code continuation.
- Next-edit suggestions.
- Small repetitive transformations.

Copilot should accelerate the developer's manual implementation rather than become the primary feature implementer.

The developer decides which suggestions enter the codebase.

---

# 4. Feature Development Lifecycle

Every non-trivial feature follows this lifecycle:

```text
Feature
  ↓
Planning
  ↓
Step 1
  ↓
Implement
  ↓
Verify
  ↓
Step 2
  ↓
Implement
  ↓
Verify
  ↓
...
  ↓
Feature complete
```

A feature must first have a plan containing multiple implementation steps.

Each step must have a clear objective, output, and completion condition.

---

# 5. Planning Phase

Before implementation, use ChatGPT Workspace to determine:

- Feature objective.
- Requirements.
- Constraints.
- Architectural impact.
- Relevant subsystems.
- Dependencies.
- Risks.
- Implementation sequence.
- Verification strategy.

The resulting plan should divide the feature into **small, coherent, independently implementable steps**.

Avoid plans where a single step encompasses an entire feature or requires a large autonomous implementation.

Example:

```text
Feature: User Search

Step 1 — Database/schema changes
Step 2 — Repository search operation
Step 3 — Service integration
Step 4 — API endpoint
Step 5 — Tests
```

---

# 6. Implementation Step Lifecycle

Each implementation step follows:

```text
Current repository
      ↓
Codex analysis
      ↓
Implementation Markdown
      ↓
Developer implementation
      ↓
Verification
      ↓
Step completion
```

## Step 1 — Analyze

Give Codex the current step and require it to inspect the current repository.

Codex should determine:

- Current behavior.
- Relevant files.
- Relevant functions/classes.
- Existing architecture.
- Dependencies.
- Exact location of the change.
- Constraints.
- Potential side effects.

## Step 2 — Generate

Codex produces a Markdown implementation document containing, as applicable:

```text
Objective
Current behavior
Relevant files/functions
Proposed change
Reasoning
Implementation/code
Expected behavior
Tests
Verification
Potential side effects
Completion criteria
```

Codex should:

- Keep the implementation limited to the current step.
- Avoid unrelated refactoring.
- Avoid speculative improvements.
- Prefer existing project patterns.
- Not modify source files unless explicitly authorized.

## Step 3 — Developer Implementation

The developer reads and understands the generated implementation.

The developer may:

- Copy code.
- Rewrite code.
- Adapt the proposal.
- Reject the proposal.
- Ask Codex for clarification.
- Make architectural changes when necessary.

The developer remains responsible for the resulting implementation.

GitHub Copilot may be used during this phase for inline completion and local coding assistance.

## Step 4 — Verification

The developer verifies the implementation using appropriate:

- Tests.
- Type checking.
- Linters.
- Application execution.
- Manual verification.
- Existing project validation mechanisms.

A step is not complete merely because its code has been written.

The developer should understand the implementation and verify its behavior.

## Step 5 — Advance

Only after the current step is implemented and verified should Codex be asked to prepare the next step.

When advancing, Codex must re-evaluate the **current repository state**.

Previous Markdown output is contextual guidance only.

---

# 7. Implementation Document Rules

Implementation Markdown is an intermediate artifact.

It must:

- Represent one implementation step.
- Be understandable without requiring the entire previous conversation.
- Identify affected files and symbols.
- Explain why the change is required.
- Provide enough code/detail for manual implementation.
- Define verification criteria.
- Avoid unrelated changes.

It must not be treated as a patch that is guaranteed to apply unchanged.

The actual repository always has higher authority.

---

# 8. Context Management

AI context must be kept synchronized through the repository.

Prefer:

```text
Current repository
+ AGENTS.md
+ architecture documentation
+ decision records
+ implementation plan
```

over repeatedly supplying large historical conversations or stale code snapshots.

Documentation should preserve information that cannot reliably be inferred from source code, especially:

- Architectural intent.
- Constraints.
- Design decisions.
- Important trade-offs.
- Non-obvious invariants.
- Reasons for unusual implementation choices.

Do not document obvious implementation details that are already clear from the source.

---

# 9. Change Granularity

Prefer small changes with explicit boundaries.

Good:

```text
Step 1 → add schema
Step 2 → add repository operation
Step 3 → integrate service
Step 4 → expose API
Step 5 → add tests
```

Avoid:

```text
"Implement the entire feature."
```

Small steps reduce:

- Context requirements.
- Unnecessary repository exploration.
- Agent iteration.
- Implementation risk.
- Review complexity.

They also increase developer understanding and make failures easier to localize.

---

# 10. Agent Autonomy Policy

The default policy is:

```text
AI proposes.
Developer decides.
Developer implements.
Developer verifies.
```

Autonomous multi-file implementation is **not the default workflow**.

Codex may be explicitly authorized to modify files when there is a deliberate reason to do so, but such behavior is an exception rather than the normal development model.

The workflow prioritizes:

1. Developer understanding.
2. Correct architecture.
3. Current repository context.
4. Small, verifiable changes.
5. AI acceleration.
6. Reduced unnecessary AI iteration.

---

# 11. Final Operating Model

```text
                    DEVELOPER
                       │
             owns decisions + code
                       │
        ┌──────────────┼──────────────┐
        │              │              │
        ▼              ▼              ▼
 ChatGPT Workspace  Codex CLI     GitHub Copilot
      THINK           ANALYZE          TYPE
      PLAN            GENERATE         COMPLETE
      DESIGN          EXPLAIN          SUGGEST
      LEARN           REVIEW
        │              │              │
        └──────────────┼──────────────┘
                       ▼
                 Git Repository
                 SOURCE OF TRUTH
```

The intended development loop is:

```text
THINK
→ PLAN
→ ANALYZE
→ GENERATE
→ UNDERSTAND
→ IMPLEMENT
→ VERIFY
→ UPDATE CONTEXT
→ NEXT STEP
```

The system is designed so that AI **accelerates development without replacing the developer's understanding, architectural judgment, or ownership of the codebase**.
