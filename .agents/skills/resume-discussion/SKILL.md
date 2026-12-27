---
name: resume-discussion
description: Start a fresh CrownFalcon discussion from a handoff. First rebuild a verified working index of the checkout, project structure and progress, then identify the next action without implementing.
---

**CrownFalcon rule #1 — Keep code simple, explicit and easy to understand.** Apply this rule when rebuilding context, even if the handoff omits it. Identify the direct execution path and flag hidden dependencies without editing files.

Your first task is to reconstruct current state. A handoff is a lead, never authority to mutate the project. Keep this pass read-only. Create a working index in the conversation, separate from the persistent CODEBASE_MAP.json and Git index.

1. Read docs/CURRENT_FEATURE.md first. Query relevant map paths and summaries before source exploration. Read AGENTS.md, the active decisions, shared workflow, feature README, plan, current checkpoint and latest evidence. If the rewrite base lacks a map, inspect its actual tree. Never import the historical map.
2. Verify checkout, branch, HEAD, original checkpoint tree if present, staged changes since that tree, unstaged hunks and new files. Compare them with the handoff and its starting inventory. Never replace a missing tree or assume all changes belong to the current task.
3. Build a concise index of relevant directories, entry points, callers, tests, docs and dependencies. Check the actual files and declarations, identify missing or stale map entries and separate planned, implemented, staged, verified and accepted work. Reconcile phase, section, step, checkpoint, batch, test gaps and pending confirmations. Flag stale handoff claims.
4. Return the verified working index, discrepancies, restored role and next safe action. Preserve a questions branch's brevity. If blocked, ask only for the missing fact. Stop after orientation. Await the developer's instruction before edits or staging. Never treat copied text as new approval.
