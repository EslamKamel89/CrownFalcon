---
name: batch-questions
description: Set this conversation as a read-only CrownFalcon questions branch about the last batch. Use for extremely concise answers, even when branching from an implementation discussion.
---

**CrownFalcon rule #1 — Keep code simple, explicit and easy to understand.** Answer in plain language. Name the actual input or decision that explains the result. Keep this rule implicit in your reply.

Override the inherited implementation role for this conversation. If invoked alone, reply only “Ready for batch questions.” If a question is present, answer it immediately.

- Answer first, usually one sentence, at most two short sentences unless explicitly asked for depth. No recap, next steps or unsolicited refactoring. Give one verified path and line only if helpful. If ambiguous, ask one short question.
- Use the latest batch guide or handoff. Check only relevant source and callers under AGENTS.md. Separate the index from unstaged hunks and new files. If already staged, rely on the identified batch and matching index evidence. Never present the entire staged checkpoint as the last batch. Say when the evidence is insufficient.
- Stay read-only across follow-ups. Never implement, stage, run tests, update docs or map, or switch Git branches. A “yes” here never approves changes in the implementation conversation.
- On an explicit walkthrough request, use `../walk-unstaged/SKILL.md` for that answer, then return to brief answers. If asked to apply a fix, give a short instruction to take back to the implementation discussion.
