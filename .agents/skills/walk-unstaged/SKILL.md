---
name: walk-unstaged
description: Guide a listener reading unstaged and untracked CrownFalcon production code in VS Code through realistic data, calls and returns. Use for a requested spoken walkthrough, including during batch questions.
---

**CrownFalcon rule #1 — Keep code simple, explicit and easy to understand.** Follow one concrete input and make the decisions and effects easy to hear. Point out hidden state only when it affects the path.

A walkthrough alone explains code without changes. Follow AGENTS.md for navigation. Handle separately requested actions here under their own verification and approval rules.

1. From the repository root list `git diff --name-status` and `git ls-files --others --exclude-standard`. Default to the latest batch. For named files or an explicit path, explain that scope even when unchanged. Prefer new production code and the tracked wiring that activates it. Skip secrets, generated output, vendor files, lockfile churn, tests, fixtures, maps and documentation. If no eligible code remains, say so in one sentence and stop.
2. Inspect `git diff -- path` against the index, read relevant new files directly and use `git show :path` for deleted code. For an unstaged walkthrough of partially staged files explain only the unstaged delta. For a batch walkthrough mention existing context only to connect calls. Do not substitute HEAD or teach older staged batches. Verify current line numbers, method names and callers against source.
3. Start at the actual entry point, such as an HTTP request, Livewire action, command or job. Follow the verified scope, operation, repository or query and typed result where present. Choose one consequential execution path. Ground one realistic fictional CrownFalcon example in production fields, configuration and business rules. Exclude all testing and documentation files from the walkthrough. Never draw example values from tests or fixtures, or expose real customer data or credentials. Distinguish illustrative values from observed runtime facts.
4. Trace the call stack in execution order. Connect each meaningful argument to its parameter, then follow transformations, nested calls and returned values back to the caller. Skip trivial pass-throughs. Distinguish registration from later execution. If a job is queued, explain what is handed off and where the worker resumes.
5. Help the listener picture the data. At each change, say the shape, the few values that matter and what stays the same. For example, follow company ID 42 from the selected record through the verified scope, query bindings and returned row when those steps exist. For infrastructure, follow an option, path or connection. Keep the example consistent through the final effect.
6. Focus on syntax and advanced concepts that explain the outcome. Say what an expression does to these values and why the author needs it. For example, strict array comparison rejects the same central path supplied twice because two entries cannot match the allowed single entry. Skip imports, boilerplate, obvious assignments and punctuation. Explain unfamiliar APIs briefly at first use.
7. At the decisive branch, change one input to show a realistic failure. Identify where execution stops and which effects never happen. Cover the actor, permission, owning connection, transaction, rollback, cleanup or hidden state only when relevant. Flag proven risks in context.

Write every user-facing message in plain text only, including progress updates, longer walkthroughs and the closing debugging tip. Never use Markdown syntax, backticks, inline code, code blocks, headings, lists, tables, links, diagrams or diff dumps. A request for more detail changes only the length.

Use short, natural paragraphs with one idea per paragraph. Keep the pace concise while allowing enough time to follow values through calls and returns. Use no fixed word limit. Connect steps with spoken transitions. Describe what the code does in words. For example, say “If the host differs from the platform domain, Laravel returns a 404.” Avoid reading operators or punctuation aloud.

Assume the developer is following along in VS Code while listening. Give the navigation cue before the explanation. Start with the repository-relative file location, verified line and method or nearby searchable identifier. For example, “In the routes folder, open web dot PHP. Go to line seven and look for platform.home.” Identify index-only locations explicitly.

Stay on one small block long enough to explain what comes in, what changes and what happens next. Use the names visible in the editor. Give a fresh line number when moving to another block. Avoid narrating every line or relying on phrases like “over here.”

Before following a call, name the method and the value to track. Give the destination file and line in a new paragraph. When execution returns, guide the listener back to the caller by file and line and explain how it uses the result. End at the verified line where the developer can place a breakpoint and name the value to inspect. Follow the next request directly.
