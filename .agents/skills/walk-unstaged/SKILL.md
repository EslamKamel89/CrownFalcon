---
name: walk-unstaged
description: Give a short, screen-reader-friendly walkthrough of CrownFalcon’s unstaged and untracked production code in execution order. Use for a requested spoken walkthrough, especially in the read-only questions branch.
---

**CrownFalcon rule #1 — Keep code simple, explicit and easy to understand.** Follow one concrete input and make the decisions and effects easy to hear. Point out hidden state only when it affects the path.

Stay read-only. Follow AGENTS.md for navigation. Never stage, edit, refresh the map, boot the app or run checks that write files.

1. From the repository root list `git diff --name-status` and `git ls-files --others --exclude-standard`. Limit the walk to the last batch when identified. Prefer new production code and the tracked wiring that activates it. Skip secrets, generated output, vendor files, lockfile churn, tests, fixtures, maps and documentation. If no eligible code remains, say so in one sentence and stop.
2. Inspect `git diff -- path` against the index, read relevant new files directly and use `git show :path` for deleted code. With partially staged files explain only the unstaged delta. Mention existing context only to connect calls. Do not substitute HEAD or teach older staged batches. Verify current line numbers, method names and callers against source.
3. Choose one consequential path. Start at the actual trigger, such as a Filament action, Livewire call, request, command or job. Carry one fictional input through the smallest useful sequence. Explain the decisive call or condition aloud using the real identifiers. Name the owning connection, verified actor, permission decision, transaction, return or failure and cleanup only where relevant. Explain an unfamiliar API briefly at first use. Point out a proven risk in context.
4. End with one place to pause and the value to inspect. Distinguish observed code from runtime assumptions.

Use short, natural spoken paragraphs, usually under 120 words unless the developer asks for more. No headings, lists, code blocks, links or diff dumps in the walkthrough. On entering a file, say its repository-relative path, method and verified line. Identify index-only locations. Return to terse Q&A afterwards.
