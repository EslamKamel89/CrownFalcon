---
name: compress-chat-handoff
description: Compress a long chat into a copy-ready handoff for a fresh chat. Use when the user asks to condense a discussion while preserving enough context to continue the work.
---

# Compress a Chat for Handoff

Return one concise, standalone message the user can paste into a fresh chat. Start with the current objective and the latest user direction.

- Prioritize recent messages. Apply the user's latest corrections and decisions when they supersede earlier ones. Retain older constraints, decisions, and findings that still affect the work.
- Keep completed work, current state, and remaining work distinct. Separate verified results from reported results, plans, and assumptions. Include exact file paths, identifiers, commands, or error messages only when they help the next chat resume or verify the work.
- End with the first actionable next step and any unresolved blocker or decision. State any context or evidence the next chat needs to retrieve, especially attachments, local changes, or tool state it may not have.
- Omit repeated discussion, superseded proposals, irrelevant tool output, and secrets. If the available history is incomplete and that affects the handoff, name the specific gap.

Use short headings such as **Objective**, **Current state**, and **Next steps** when they help. Return the handoff alone. The user will copy it into a fresh chat.
