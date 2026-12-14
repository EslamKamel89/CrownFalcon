---
name: explain-crownfalcon-file
description: Explain a supplied CrownFalcon source file in plain language. Trace realistic data through each method with annotated pseudocode, verified callers, and self-contained explanations of external calls.
---

# Explain a CrownFalcon File

Accept one repository-relative path, absolute path, or file attachment. Resolve it to the source file and use that file as the walkthrough's scope. Ask for the path if the file is missing or ambiguous.

## Trace the source

Read `docs/CURRENT_FEATURE.md` first for project context. Look up the requested path and relevant collaborators in `CODEBASE_MAP.json` before exploring source. Read the target file and only the callers, tests, configuration, and feature documentation needed to establish its actual behavior. Use the source when it differs from the map or docs and flag discrepancies that affect the explanation. Keep this walkthrough read-only.

Follow calls into other files far enough to verify what each method does, including inherited methods, trait aliases and framework callbacks. Flag any behavior you cannot verify. Make the walkthrough understandable without opening other files.

## Output

Open with one sentence linking to the file and explaining its purpose. Then use these sections.

### Annotated pseudocode

Rewrite the file in one compact pseudocode block. Keep the actual symbol names and declaration order. Place short comments immediately above the pseudocode they describe. Explain the declarations, defaults, decisions, state changes, errors, and return values that matter. Group related methods. For configuration and other non-code files, show the equivalent declarations and effects.

Immediately above each method, add a short comment naming the verified caller and its trigger. For example, `// Called by Filament Authenticate when a signed-in user opens the panel.` Include internal calls and distinguish direct calls from framework dispatch. If only tests call a method or no application caller is verified, say so in that comment. For config, name the consumer above the relevant key. Put source links immediately below the code block so the pseudocode stays readable.

Introduce realistic illustrative data in comments at the top of the block. Follow those values through every method. Above each meaningful operation, show the concrete input, intermediate result, branch taken, changed state or return value. Mark skipped calls when a condition short-circuits.

Above each external call, briefly explain what the called method does with these arguments, what it returns or changes, and how the current method uses the result. Explain repeated behavior once and show new values on later calls.

Explain each Laravel API in plain language in comments immediately above the pseudocode that uses it. Cover helpers, facades, Eloquent methods, collections, attributes and implicit framework behavior where present. Describe what Laravel does with the example inputs, what it returns or changes, and why the code uses it. For chains, trace each call in order and identify when a database query actually runs. Distinguish Laravel behavior from package and CrownFalcon logic. Verify version-sensitive details against the installed framework.

For example, when tracing User::canAccessPanel():

```text
// Acme's request and panel match, so $matchesPanel is true.
// Laravel’s app(CoreAccess::class) asks the service container for a CoreAccess instance.
// The container supplies its CorePermissionCatalogue constructor dependency.
// CrownFalcon’s CoreAccess::allows reloads Ahmed (ID 15) from Acme's database.
// His tenant role grants core.panel.access, so allows returns true.
// Both checks pass and Filament admits Ahmed.
return $matchesPanel && app(CoreAccess::class)->allows($this, CorePermissionCatalogue::AccessPanel)
```

### Realistic CrownFalcon example

Trace an implemented application path from a verified trigger through the file to an observable outcome. Use actual CrownFalcon names for fields, guards, permissions, routes, and operations. Use realistic fictional values for tenant names, IDs, and records, and label them as illustrative. Keep test fixture data, credentials, and private records out of examples. Tests can corroborate the behavior.

Summarize the same data in actual execution order, showing how one method’s result becomes the next input or decision. Use separate mini-scenarios for methods reached by different triggers. Never invent a call chain. Show a contrasting input when it clarifies a denial, early return or error. If a part of the flow has yet to be implemented or verified, identify the gap.

Keep the selected file central and the explanation concise.
