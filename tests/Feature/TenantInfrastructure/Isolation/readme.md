# Cache, session, and private-file isolation

Planned coverage for Step 10 of the [tenant infrastructure plan](../../../../docs/features/step-1-tenant-infrastructure/implementation.md).

- Identical cache keys and locks across central and tenant contexts; tenant-scoped clearing.
- Session identifiers, cookie replay, host-only cookies, session scoping, and platform login/logout.
- Private file roots, read/write isolation, blocked public access, and shared public assets.
- Session/auth cleanup and central restoration after exceptions and partial bootstrap failures.
- Use real Redis and isolated test file storage; clean up only test-owned resources.

This folder reserves the scope; tests have not been implemented here yet.
