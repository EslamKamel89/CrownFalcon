---
name: sync-docs-progress
description: Review the diff for a completed CrownFalcon implementation or testing step and update the feature progress under docs/. Use when the developer reports passing checks and asks to record progress or advance the current step.
---

# Sync CrownFalcon Documentation Progress

1. Read `docs/CURRENT_FEATURE.md` first. Use the feature explicitly named by the developer when it differs from the active feature. Consult the relevant path entries in `CODEBASE_MAP.json` before exploring source. Discover shared `docs/*.md` files and read the applicable sections, including `docs/my ai assisted workflow.md`. Read the selected feature's `README.md`, `implementation.md`, and the relevant single-step guide under `implementations/` when present.
2. Identify the completed step and review its diff against the approved scope, acceptance criteria, and surrounding source. Use the developer's supplied diff or inspect Git status and the relevant staged, unstaged, untracked, and committed changes. Exclude unrelated work. If the supplied diff and checkout differ materially, resolve which version is under review. Report missing or stale map entries relevant to the step.
3. Advance only when review supports acceptance and the required checks have passed. Attribute developer-reported results and assistant-observed results accurately. Record specific checks and outcomes when supplied. If a finding or missing check blocks acceptance, report it and keep the current step in place.
4. Record the accepted step and its verification in the feature's `implementation.md`. Align the feature `README.md` and the short `docs/CURRENT_FEATURE.md` pointer when their status changes. An accepted implementation step advances to its paired testing step. Close the pair only after both diffs are accepted and all required checks pass. Apply the feature's definition of done before marking the feature complete. Preserve the active feature selection unless the developer requests a switch.
5. Limit edits to relevant files under `docs/` and preserve unrelated edits. Update shared docs only when the verified change affects their content. Review the resulting diff and check that status, verification, and next-step links agree. Summarize the recorded progress and any remaining blockers, or report that the docs were already current.
