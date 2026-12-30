---
name: prepare-checkpoint
description: Prepare one CrownFalcon checkpoint assignment in the main step discussion. Use when starting a checkpoint or planning its scope and acceptance checks before branching the conversation.
---

**CrownFalcon rule #1 — Keep code simple, explicit and easy to understand.** Put this rule in every assignment. Choose a scope the developer can trace from the entry point to the result, including failures and cleanup. Apply `docs/Simplified Architecture Rules.md` sections 8–11 for PHPDoc, complexity limits, prior approvals and success and failure traces.

Prepare the current step here or in a dedicated discussion. Follow AGENTS.md, starting with docs/CURRENT_FEATURE.md, the target map and the active decisions. Read the actual step, prerequisites, source, tests and callers. Respect the Phase 3 handoff. Preparation alone authorizes no application edits or branch changes.

- Plan checkpoints only for the current step. Record the plan only when authorized. If asked only to plan, do not capture a tree or start work.
- Before design, apply Decision 02 to the relevant Aureus source and developer docs. Include verified links, classification, applicable business rules, schema choices, plugin dependencies, adaptations or concrete research gaps. Apply Decision 03 to the feature boundary and its data path. Prefer the simplest operation with explicit inputs and resource ownership.
- When starting the assigned checkpoint, run Decision 01 section 4's baseline commands. Record checkout, branch, HEAD, staged paths, separate unstaged hunks and non-ignored untracked work. Resolve conflicts or ambiguous overlap before proceeding. Capture one `git write-tree` ID for the index. Reuse that original ID on continuation, retries and corrections. Never reconstruct it from a later index.
- For schema work, identify each affected database and include its docs/erd diagram and disposable PostgreSQL comparison in the assignment.
- Deliver the copy-ready assignment from Decision 01 section 3 for this checkpoint only. Include scope, exclusions, entry point, success and failure paths, required batch tests, checkpoint integration scenarios, step coverage obligations, research, baseline and existing edits. Begin the assignment with `$implement-batches`. Leave batch planning to that discussion. Stop for preparation alone. When implementation is also requested, continue here with the verified assignment and original baseline.
