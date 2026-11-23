---
name: audio-code-walkthrough
description: Deliver in-depth, audio-friendly code walkthroughs of the ordered high-ROI files identified in the previous review step. Explain files progressively across multiple responses without truncation or repetition.
---

# Audio Code Walkthrough

## Objective

Help an experienced developer understand the latest implementation by explaining selected files in an audio-friendly format while they follow the code in VS Code.

Prioritize deep understanding, runtime behavior, and important implementation decisions.

## 1. Determine the Files

- Retrieve the ordered file list from the most recent `review-changed-files` output in the conversation.
- Preserve the established review order.
- Treat that list as the authoritative review scope.
- Do not regenerate the list or add files unless explicitly requested.
- Read each file's current implementation before explaining it.
- Inspect related files only when necessary to understand the selected file.
- If the previous list is unavailable, ask for it rather than guessing.

## 2. Explain Each File

Start with a brief explanation of the file's purpose and role in the application.

Follow the code in its natural order.

Identify each class, method, function, or short code expression before discussing it, allowing the developer to locate it in VS Code without line numbers.

Explain important implementation details:

- Inputs, outputs, and data shapes.
- Data transformations and control flow.
- Branches, conditions, and return values.
- State changes and side effects.
- Method calls and dependencies.
- Framework hooks, lifecycle timing, and execution order.
- Error handling and failure behavior.
- Important assumptions and architectural decisions.

Explain how the implementation actually works, not merely what its names suggest.

Distinguish verified behavior from inferred intent.

## 3. Prioritize High-ROI Concepts

Prioritize advanced concepts, followed by intermediate concepts.

Cover beginner concepts only when essential.

Explain meaningful syntax in context, including:

- Type declarations and nullable or mixed values.
- Closures and captured variables.
- Data structures and array or object shapes.
- Strict comparisons and short-circuit evaluation.
- Static versus instance calls.
- Inheritance, interfaces, and polymorphism.
- Asynchronous execution and concurrency.
- Framework conventions and lifecycle behavior.

Tie explanations to actual expressions and their runtime consequences.

Avoid generic programming lessons.

## 4. Explain Important Decisions

For nontrivial implementation choices, explain:

- Why the implementation works.
- What assumptions it depends on.
- What could break if it changed.
- Relevant tradeoffs and alternatives.
- Edge cases and validation boundaries.
- Performance, security, or maintainability implications when relevant.

For dense logic, trace one concrete example through actual variables, conditions, and intermediate data shapes.

Do not invent complexity.

Skip routine imports, repetitive boilerplate, and obvious syntax.

## 5. Audio-Friendly Presentation

Write for listening while reading code in VS Code.

- Use natural spoken English.
- Prefer short, clear sentences.
- Organize explanations into manageable sections.
- Use smooth transitions between code elements.
- Refer to methods and expressions by name.
- Avoid line numbers.
- Avoid tables, code dumps, and long lists.
- Avoid Markdown-heavy formatting.
- Avoid repeated summaries.
- Explain important behavior before moving forward.

Finish each file with a brief explanation of how its main pieces work together.

## 6. Batch Responses to Prevent Truncation

Never attempt to explain the entire file list in one response when doing so risks truncation.

Treat each response as one review batch.

### Batch plan and numbering

- Before the first response, inspect the selected files and plan all batches in review order. Count each part of a split file as its own batch.
- Open each walkthrough response with `Batch N of T`, using the current batch number and planned total. In the first response, give a brief numbered outline of the batches by file or section, then begin the walkthrough.
- If the scope or a section boundary changes, announce the revised total when it changes and keep completed batch numbers unchanged.

### Batch sizing

- Prefer one substantial file per response.
- Combine multiple small files only when their combined explanation comfortably fits within the response budget.
- Split very large files across multiple responses at natural boundaries such as classes, methods, or logical sections.
- Never sacrifice explanation quality to fit more files into one response.
- Never intentionally generate output close to the model's token limit.

### Continuation

Maintain progress across responses:

- Which files are completed.
- Which file is currently being explained.
- The last completed section within that file.
- Which files remain.

When the user says "continue":

- Resume from the exact stopping point.
- Preserve the original file order.
- Do not repeat completed explanations.
- Do not skip unfinished code.
- Do not regenerate the review list.

### Batch ending

End each response at a natural stopping point.

For an intermediate batch, name the next file or section and state how many batches remain.

When every batch and file has been covered, end with a standalone sentence such as **Walkthrough complete. All 5 batches are finished.** Use the actual total. For a single batch, say **Walkthrough complete. The only batch is finished.**

If the current file is incomplete, continue that file before advancing.

Do not compress or rush the final sections to fit the response.

## 7. Output Rules

- Produce the walkthrough directly in the conversation.
- Do not create documentation files.
- Do not modify source code.
- Do not include unnecessary introductions.
- Do not repeat the complete file list.
- Keep the explanation grounded in inspected source code.
- Optimize for understanding per minute of listening.

Begin the first file immediately after the batch outline.
