---
name: explain-crownfalcon-file
description: Explain a supplied CrownFalcon source file in plain language. List its declarations and explain each one using diagrams, before-and-after data examples, and real flows traced through the repository.
---

# Explain a CrownFalcon File

Accept one repository-relative path, absolute path, or file attachment. Resolve it to the source file and use that file as the walkthrough's scope. Ask for the path if the file is missing or ambiguous.

## Trace the source

Read `docs/CURRENT_FEATURE.md` first for project context. Look up the requested path and relevant collaborators in `CODEBASE_MAP.json` before exploring source. Read the target file and only the callers, tests, configuration, and feature documentation needed to establish its actual behavior. Use the source when it differs from the map or docs and flag discrepancies that affect the explanation. Keep this walkthrough read-only.

## Explain the file

1. **Purpose.** In plain language, explain when CrownFalcon uses this file, what it receives, and what it produces or changes. Link to the source.
2. **Inventory.** List the meaningful declarations in source order, with their kind and one-line role. Include classes, traits, interfaces, enums and cases, properties (including promoted properties), constants, constructors, methods, and standalone functions as applicable. For other file types, list the equivalent components, such as route registrations, configuration keys, template sections, or test cases. Include types, defaults, or visibility when they help explain behavior.
3. **Walkthrough.** Explain every listed item, grouping repetitive declarations when useful. For each method or executable section, follow its input through each meaningful transformation to the output. Show relevant intermediate variables and data shapes, branches, defaults, errors, mutations, and side effects. Say where data is read or written and who consumes the result. For properties and constants, explain where their values come from and what behavior they control. Define framework terms as they appear and link to relevant source lines.
4. **Real CrownFalcon example.** Trace at least one concrete scenario from a verified caller, framework entry point, or test through the target file to the return value, stored state, or downstream consumer. Use actual field names, symbols, and ordering. Prefer fixture values from the repository when appropriate. Label illustrative values and inferred behavior, and keep credentials and tenant data out of examples. If only part of a flow is supported by the available source, show the part that can be traced and identify the gap.
5. **Make it visual.** Use a small Mermaid flowchart or sequence diagram to show the path across components. Use a before-and-after table or short code blocks to show what changes in the data at important steps, including a failure branch when it clarifies the behavior. Use a plain-text flow if Mermaid rendering is unavailable.

Keep the selected file central. Explain related files only where they establish what enters the target, how it changes, or where it goes next.
