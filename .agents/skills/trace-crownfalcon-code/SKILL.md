---
name: trace-crownfalcon-code
description: Explain a CrownFalcon function, pasted code snippet, or source file by reproducing it in full with plain-language explanations directly above each source line. Start with the actual call site and feature, then follow the shape and transformation of the data.
---

# Trace CrownFalcon Code Line by Line

Accept a qualified function or method name, a pasted snippet, an attachment, or a source path with an optional line range. Use pasted code as the source for the walkthrough. Resolve named symbols and paths against the checkout. Ask for a qualifier or path only when multiple matches would materially change the walkthrough.

Read `docs/CURRENT_FEATURE.md` first and consult the relevant entries in `CODEBASE_MAP.json` before exploring the source. Read only the target and enough actual callers, registrations, tests, models, or feature docs to explain the flow. Use the feature the code serves even when another feature is active. Keep the walkthrough read-only.

## Open with where it runs

Start with the verified CrownFalcon feature or workflow, who calls the target, and what triggers the call. Name the concrete caller or framework hook and link to its source. For a whole file, start with how the file is reached and identify the caller for each relevant method before annotating it. If a caller is inferred or only found in tests, say so. If the snippet cannot be matched to the checkout, state that its call site and feature are unknown, then explain the supplied code.

Inline the context needed to follow the example. Explain the incoming values and their types, the relevant fields on objects or arrays, how dependencies supply data, and who receives the result. Source links are optional reading for the user.

## Reproduce and annotate the code

- Show the entire requested scope in source order. A named method means its full definition, a snippet means every supplied line, and a file means the complete file. In the displayed walkthrough, remove original comments, including inline comments, comment-only lines, and docblocks. Preserve the remaining code, indentation, and blank lines. Distinguish comments from comment-like text inside strings and preserve any whitespace needed to keep code tokens separate. Read original comments for context when useful and explain relevant details in your own words. Add your explanation comments immediately above each remaining nonblank source line, including short structural lines. Leave the repository files untouched. Use clearly marked annotation comments in fenced code blocks. Where comments are ambiguous or unsupported, use a plain-text block with distinct explanation lines. For long input, use consecutive labeled blocks with source line ranges and keep every line in order.
- Explain what the line does to the data in plain language. Track values by their real names and show their shape before and after meaningful transformations. Include types, keys, nullable values, defaults, filtering, conversions, branching, mutations, persistence, return values, and exceptions when present. For a line that performs no transformation, briefly explain its structural role or which behavior it enables.
- Carry one concrete CrownFalcon example from the caller through the annotations to the result or side effect. Use realistic data from CrownFalcon. Start with inputs and expected results from a relevant CrownFalcon test, fixture, factory, or seeder, and use repository-defined values where the flow depends on them. Cite the source of the example. Carry the same values through each step so the reader can see exactly what changes. If the repository provides the shape but no concrete value, derive a realistic value from the actual schema and validation rules and label it as illustrative. Use repository examples without exposing credentials or private tenant data. Include a relevant alternate branch if it clarifies where the data goes. Use a small before-and-after table when it helps summarize the transformation.

## Show concrete data shapes

Whenever a line receives, builds, transforms, or returns a meaningful array, object, or record, show a concrete example of its shape. This includes assignments from function calls. Put a compact literal immediately above the source line, or place a labeled example beside the annotated block for larger values. Show nesting, keys or properties, and realistic values with their actual types. For transformations, show the before and after values using the same example. Naming a type or a single key is insufficient.

For example, at `$server = $this->servers->resolve(self::LEGACY_SERVER_ID);`, show the input `'primary'` and the result with `id => 'primary'`, nested `connection` settings such as `host => 'first.example.invalid'`, `port => 5432`, and `options => [PDO::ATTR_TIMEOUT => 5]`, plus nested `administrator` settings with the same endpoint and database and login fields. Use the verified return shape. Label partial examples as subsets. Use synthetic or redacted credentials while preserving field names and types.

Before replying, check that every meaningful structured value has a concrete example where it enters or changes. Verify that removing the added explanations leaves the original code with only its comments stripped and that the walkthrough makes sense without opening another file. Use this skill for complete inline annotations. Use `explain-crownfalcon-file` for a declaration inventory and a visual overview.
