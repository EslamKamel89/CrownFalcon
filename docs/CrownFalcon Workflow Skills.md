# CrownFalcon workflow skills

**CrownFalcon rule #1 — Keep code simple, explicit and easy to understand.** This applies to all nine skills and to tasks without a skill. You never need to repeat it in a prompt.

The skill picker shows the workflow order. Type the short command in the relevant discussion. The numbers belong to the display names, so existing `$simplify-batch` and `$walk-unstaged` commands still work. Each command corresponds to a directory under `.agents/skills/`.

## Quick start

1. In the main discussion for a step, send `$prepare-checkpoint` when ready to start. Branch the **conversation** with the resulting assignment. All discussions share the same checkout and Git branch.
2. In that branch, send `$implement-batches` with the assignment. It implements one batch, runs `$simplify-batch`, prepares tests and documentation, then pauses. Review the application changes and reading guide.
3. For questions, branch the conversation **before staging**. Send `$batch-questions` and your question, or ask for `$walk-unstaged`. Return to the implementation discussion for corrections or approval.
4. In the implementation discussion, send **`$finish-batch`** to confirm the reviewed batch, verify it and stage only its changes. This never commits. Send “Next batch” when ready. Repeat until the checkpoint handoff.
5. In the main step discussion, send `$review-checkpoint` with the handoff. Return any corrections to the implementation discussion. The main discussion accepts checkpoints. The section discussion accepts the complete step.

## Command reference

| Picker name | Command | Where and when |
| --- | --- | --- |
| 01 · Prepare Checkpoint | `$prepare-checkpoint` | Main step discussion. Scope one checkpoint and capture its original index tree when starting. |
| 02 · Implement Batches | `$implement-batches` | Temporary implementation branch. Set the role once and work through one batch at a time. |
| 03 · Simplify Batch | `$simplify-batch` | Automatic in 02. Invoke again after manual edits to simplify the same unstaged batch without staging. |
| 04 · Batch Questions | `$batch-questions` | Optional questions branch. Answer in one or two sentences. No edits, staging or approvals. |
| 05 · Walk Unstaged | `$walk-unstaged` | Optional spoken walkthrough of one production path, including relevant new files. Excludes tests and documentation. |
| 06 · Finish Batch | `$finish-batch` | Implementation branch. Confirm the reviewed batch, check its scope, update docs and map, verify tests and stage once. |
| 07 · Review Checkpoint | `$review-checkpoint` | Main step discussion. Review the complete checkpoint against the original tree without editing. |
| 08 · Hand Off Discussion | `$handoff-discussion` | Any long discussion. Produce a compact handoff to paste into a fresh discussion. |
| 09 · Resume Discussion | `$resume-discussion` | Fresh discussion. Reconstruct the project and progress index before continuing the same role. |

## Example prompts

**Implementation branch** after receiving the assignment

```text
$implement-batches Use the checkpoint assignment above. Start the first batch.
```

**Questions branch** while the batch is still unstaged

```text
$batch-questions Why do we verify the actor again inside the transaction?
```

Follow-up questions stay concise. For an execution trace, ask for one concrete path.

```text
$walk-unstaged Follow the denial path when two tenants have the same local user ID.
```

**Back in implementation**

```text
$finish-batch
```

Finish checks tracked edits against the index and inspects relevant untracked files. It updates only affected documentation and `CODEBASE_MAP.json` entries, then verifies the staged result. Earlier staged batches and unrelated edits stay intact. If a required check fails or the batch cannot be isolated, staging stops. A changed non-test diff needs fresh confirmation. Repeating the command cannot approve unrelated work.

## Who reviews what

You review the behavior and implementation. The assistant writes, runs and reviews tests without asking you to inspect them. Results and gaps appear in the handoff.

- **Batch.** Add focused tests for changed behavior and failure paths.
- **Checkpoint.** Exercise the batches together, including interactions, isolation, denial and recovery.
- **Step.** Trace every required outcome to passing evidence, fill coverage gaps and run the full applicable serial suite. Missing required evidence blocks acceptance.

Tests travel with the implementation in the same step commit. Commits and annotated tags require separate explicit authorization. No skill here commits, tags or pushes.

## Moving to a fresh discussion

Send `$handoff-discussion` at any point. Paste its entire reply, including `$resume-discussion`, into the fresh discussion in the same project. The first response checks the checkout, map, plan, progress, staged work, remaining edits and original checkpoint baseline. It reports discrepancies and the next action. This working index lives in the conversation. It does not change the Git index or overwrite the repository map.

The handoff preserves the role and pending decisions. It grants no new approval. Resume implementation only after reconciling stale or missing evidence. Use `$review-checkpoint` for acceptance, even if a discussion was restarted.

## Rewrite checkout

Follow the [Phase 3 handoff](features/step-3-simplified-architecture-and-core-reconstruction/README.md#before-step-01) before implementing. The developer also transfers the nine skill directories listed above by command name without the dollar sign, from `.agents/skills/` to the same location in the prepared checkout. Include each `SKILL.md` and `agents/openai.yaml`, including untracked files. Compare contents, resolve collisions deliberately and retain the target’s other installed skills. Verify the target’s testing-best-practices skill is available. Do not import the old codebase map.

Consult the [binding decisions](features/step-3-simplified-architecture-and-core-reconstruction/decisions.md) for roles, Git ownership and Aureus research, and the [shared workflow](my%20ai%20assisted%20workflow.md#7-verification-and-completion) for verification and environment safety.
