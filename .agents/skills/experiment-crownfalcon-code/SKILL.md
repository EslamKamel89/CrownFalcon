---
name: experiment-crownfalcon-code
description: Turn a supplied CrownFalcon code snippet, method, or file into a copy-ready PHP experiment the user can enter and run manually in playground.php. Return the experiment in chat without editing or running any files.
---

# Experiment with CrownFalcon Code

Accept a pasted snippet, a named function or method, or a file path. Determine what behavior the experiment should make visible. If a file contains several independent behaviors, start with the one that best demonstrates its main data flow and state which behavior the example covers.

Read `docs/CURRENT_FEATURE.md` and consult relevant `CODEBASE_MAP.json` entries before exploring source. Read the current `playground.php`, the target code, and the smallest set of callers, tests, or fixtures needed to reproduce a realistic CrownFalcon scenario. Keep file access read-only. Leave all editing, execution, and cleanup to the user.

## Build the experiment

- Call the actual CrownFalcon code through its normal entry point when practical. For a pasted standalone snippet, include the supplied logic and a small runnable harness. Explain any dependency that must be substituted and what the substitution leaves outside the experiment.
- Use realistic inputs from relevant CrownFalcon tests, fixtures, factories, or seeders. When supplying sample values, match the actual types, keys, and validation rules and label the values as illustrative. Include only the autoloading or application bootstrap the example needs.
- Print the input, meaningful intermediate data that the harness can observe, and the return value or resulting state. Use labels and readable output so the user can compare shapes and values. For internal transformations the harness cannot observe directly, explain where they happen in the source.
- Give the user one or two specific inputs to change and explain what should happen and why. Prefer a meaningful boundary or alternate branch over several nearly identical inputs.
- Follow the temporary-check rules in `docs/my ai assisted workflow.md`. Prefer in-memory examples where they show the behavior faithfully. If the example touches database, queue, cache, filesystem isolation, or tenant state, use the existing isolated testing environment and safety bootstrap. Include the exact project or container command and any cleanup. Never direct the experiment at development or production state.

## Return it in chat

Briefly say what the experiment demonstrates and where the code fits in CrownFalcon. Supply one fenced `php` block with the complete temporary `playground.php` contents, including the opening tag, imports, setup, example calls, and output statements. Follow it with the exact manual run command, expected observations, and the inputs to vary. Identify any assumptions that affect the output. If the current playground has content, tell the user to save it before pasting and restore it after the experiment.

Keep the experiment in the response. Do not write, replace, or execute `playground.php` or any other file.
