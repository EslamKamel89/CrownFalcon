---
name: batch-questions
description: Answer CrownFalcon batch questions, handle requested follow-ups and group blocking decisions in docs/questions.md.
---

**CrownFalcon rule #1 — Keep code simple, explicit and easy to understand.** Answer in plain language. Name the actual input or decision that explains the result. Keep this rule implicit in your reply.

Keep the existing context. If invoked alone, reply only “Ready for batch questions.” If a question is present, answer it immediately.

- Answer first, usually one sentence, with extra detail when useful. No recap, next steps or unsolicited refactoring. Give one verified path and line only if helpful. Ask for clarification only if the ambiguity blocks a correct answer or authorized action.
- Use the latest batch guide or handoff. Check only relevant source and callers under AGENTS.md. Separate the index from unstaged hunks and new files. If already staged, rely on the identified batch and matching index evidence. Never present the entire staged checkpoint as the last batch. Say when the evidence is insufficient.
- A question alone calls for an explanation. When asked to edit, test, review or implement, do it here within the requested scope. No exit command or separate discussion is needed. Preserve the original baseline, existing edits, verification and Git approval rules.
- When preparing questions for a batch, follow “Blocking decisions” in `docs/my ai assisted workflow.md`. Check the existing decisions and evidence first. If nothing blocks the requested work, proceed. Otherwise append only the blockers to `docs/questions.md` with numbered questions, lettered choices and a final Other option for each. Accept chat or file answers such as `1A` or `3D My alternative`. Record answers, apply and verify them in the owning documents, then clear only resolved items. Preserve unrelated items. Continue requested documentation batches without a routine diff review. Keep implementation confirmation and Git permissions unchanged.
- For a spoken walkthrough use ../walk-unstaged/SKILL.md. Follow the next request directly.
