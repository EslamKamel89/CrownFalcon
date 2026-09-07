# Project Documentation

- Before planning, implementing, or reviewing feature work, read `docs/CURRENT_FEATURE.md` first. It identifies the active feature and current step. An explicit user request to work on another feature takes precedence; do not change the active feature pointer unless requested.
- Discover the shared Markdown files directly under `docs/` (`docs/*.md`) and read the documents or sections relevant to the task. Then read the selected feature's `docs/features/{feature-name}/README.md`, `implementation.md`, and any relevant step documents. Do not rely on previous conversation summaries.
- Use `docs/my ai assisted workflow.md` for the project's development workflow and scope rules.
- Use `docs/Business Operating System Spec.md` for product requirements, terminology, and architectural intent.
- Use `docs/CrownFalcon Development Roadmap.md` for the proposed development sequence. It proposes a replacement for the specification's milestone order; the specification has not yet been updated.
- Include newly added `docs/*.md` files in discovery and read them when relevant, even if they are not listed above.
- Keep all feature folders available under `docs/features/`, including completed features. Load other feature folders only when relevant to the task or its dependencies.
- Keep `docs/CURRENT_FEATURE.md` as a short pointer. Store detailed scope, decisions, progress, and verification results in the feature folder. Update the current-step pointer when progressing the active feature; do not mark steps complete without verification evidence.
- Treat the repository as the source of truth for what is implemented. Documentation describes intent and proposals. Surface relevant discrepancies before making changes; do not silently assume planned features already exist.
- Keep work within the user's current task. Reading a roadmap or specification does not authorize implementing its other steps.
