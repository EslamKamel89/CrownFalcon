---
name: review-changed-files
description: Identify high-ROI files from the latest implementation step and order them for efficient, dependency-aware human code review. Use when asked to review recent changes or determine which implementation files are worth reviewing.
---

# Review Changed Files

## Objective

Identify the smallest set of high-value files that a developer should review to understand and validate the latest implementation.

Maximize understanding and defect-detection potential while minimizing review time.

## Instructions

### 1. Determine Scope

- Identify the latest completed implementation step from the conversation.
- Inspect Git changes and relevant commits when necessary.
- Distinguish changes belonging to that step from unrelated modifications.
- Consider added, modified, renamed, and deleted files.
- Never modify repository files.

### 2. Select High-ROI Files

Include files that contain significant:

- Business logic, algorithms, or domain rules.
- Architectural decisions or important abstractions.
- State management, lifecycle, or data flow.
- API contracts, validation, or data transformations.
- Database queries, transactions, or persistence behavior.
- Authentication, authorization, or security logic.
- Error handling, concurrency, or performance-sensitive behavior.
- Complex integration logic or potentially breaking changes.

Prioritize files where human review is most likely to uncover defects or improve understanding.

Exclude all test-related files from the final list, including test cases, fixtures, mocks, test helpers, test runner configuration, and test-only infrastructure such as Docker Compose files. Identify them by purpose even when they live outside a test directory. Application files remain eligible when tests also use them.

Exclude files containing only:

- Formatting, imports, or trivial refactoring.
- Boilerplate or repetitive generated code.
- Simple configuration changes without behavioral impact.
- Documentation-only changes.
- Straightforward UI styling or static content.

Small files and application configuration files are eligible when their changes introduce meaningful risk or important behavior.

### 3. Optimize Review Order

Use actual dependencies as the starting point.

Generally review:

1. Domain models, contracts, and core abstractions.
2. Business logic, services, and repositories.
3. State management and orchestration.
4. API endpoints, controllers, and integration boundaries.
5. UI components with meaningful behavior.

Adjust this order when execution flow or dependency relationships provide a clearer learning path.

### 4. Minimize Review Effort

- Prefer files that explain multiple downstream changes.
- Avoid reviewing repetitive implementations of the same pattern.
- Select representative files when several files contain equivalent logic.
- Include dependent files only when they introduce meaningful additional behavior.
- Do not impose an arbitrary file count.
- Favor understanding the implementation over exhaustive coverage.

### 5. Output Format

Return ONLY a numbered list of repository-relative file paths, ordered for review.

Do not include:

- Explanations or justifications.
- Headings or summaries.
- Low-value files.
- Code snippets.
- Files unrelated to the latest implementation.

If no files justify manual review, output:
`No high-ROI files require manual review.`
