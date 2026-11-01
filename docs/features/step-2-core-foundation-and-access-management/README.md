# Core Foundation and Access Management

Roadmap milestone 2 establishes mandatory Core package loading, moves the existing foundation incrementally, and adds localization, multi-server tenancy, and platform/tenant access management.

- **Status:** In progress.
- **Completed:** Step 01 — Establish the package loader, on 2026-10-09. The implementation diff was reviewed; the developer confirmed all Step 01 tests passed.
- **Completed:** Step 02 — Test package loading, on 2026-10-13. The diff was reviewed and the developer confirmed all tests passed; Steps 01–02 are complete.
- **Completed:** Step 03 — Establish mandatory Core responsibilities, on 2026-10-13. The diff was reviewed and the developer confirmed all tests passed.
- **Completed:** Step 04 — Test mandatory Core availability, on 2026-10-13. Diff review found no blocking issues; supplied full-suite output confirms 118 tests passed with 2,877 assertions. Steps 01–04 and both pairs are complete.
- **Completed:** Step 05 — Enable package test discovery, on 2026-10-18. The diff was reviewed and the developer confirmed all checks passed.
- **Completed:** Step 06 — Test package discovery and bootstrap, on 2026-10-18. The diff was reviewed and the developer confirmed all checks passed; Steps 01–06 and the first three pairs are complete.
- **Completed:** Step 07 — Establish Core translations and language conventions, on 2026-10-19. The diff was reviewed and the developer confirmed all checks passed; its dedicated Step 08 testing is now complete.
- **Completed:** Step 08 — Test translation loading and fallback, on 2026-10-20. The six-file diff was reviewed and the developer confirmed all tests passed; Steps 01–08 and the first four pairs are complete.
- **Completed:** Step 09 — Establish locale resolution and guest preference persistence, on 2026-10-20. The implementation diff was reviewed and the developer confirmed all checks passed; its dedicated Step 10 testing is now complete.
- **Completed:** Step 10 — Test locale precedence and guest persistence, on 2026-10-22. The four-file diff was reviewed and the developer confirmed all tests passed; Steps 01–10 and the first five pairs are complete.
- **Completed:** Step 11 — Isolate locale across requests and background work, on 2026-10-22. The implementation diff was reviewed and the developer confirmed all tests passed; its dedicated Step 12 testing is now complete.
- **Completed:** Step 12 — Test request and worker locale restoration, on 2026-10-25. The three-file diff was reviewed and the developer confirmed all checks passed; Steps 01–12 and the first six pairs are complete.
- **Completed:** Step 13 — Establish RTL/LTR and localized presentation conventions, on 2026-10-25. The implementation diff was reviewed and the developer confirmed all checks passed; its dedicated Step 14 testing is now complete.
- **Completed:** Step 14 — Test localized presentation and direction, on 2026-10-27. The five-file diff was reviewed and the developer confirmed all tests passed; Steps 01–14 and the first seven pairs are complete.
- **Completed:** Step 15 — Move central migrations into Core, on 2026-10-27. The implementation diff was reviewed and the developer confirmed all checks passed; its dedicated Step 16 testing is now complete.
- **Completed:** Step 16 — Test central migration compatibility, on 2026-11-01. The twelve-file testing diff was reviewed and the developer confirmed all checks passed; Steps 01–16 and the first eight implementation/testing pairs are complete.
- **Next step:** Step 17 — Establish the tenant migration path; not started.
- **Plan and progress:** [Detailed implementation plan](implementation.md).
- **Step 17 planning decision (2026-11-01):** Use one shared set of eligible tenant migration directories for provisioning, maintenance, and pending checks, initially containing Core only. Later roadmap Step 3 extends it with tenant-specific active plugins and explicit dependency-aware activation setup; discovering deployed plugins alone does not make their migrations eligible. See the [Step 17 contract](implementation.md#step-17--establish-the-tenant-migration-path).
- **Resource registration decision (2026-11-01):** Apply shared provider/package declarations, ordinary Laravel hooks, and separate Filament plugin contributions in their owning future pairs. Keep registration and cached routes stable; roadmap milestone 3 owns tenant-specific optional availability and explicit job/scheduler lifecycle behavior. See the [resource contract and step allocation](implementation.md#resource-registration-and-availability-contract). Completed Steps 01–16 and current progress remain unchanged.
- **Localization baseline:** Adopt Aureus ERP's `app.supported_locales` metadata, package-owned `resources/lang/{locale}/` PHP catalogues, namespaced functional keys, and provider `->hasTranslations()` registration. The [pinned research and adoption record](implementation.md#aureus-localization-research-and-adoption) documents actual upstream behavior and the adopted Aureus query `lang` → session `locale` → user `language` → default flow and CrownFalcon's configuration validation, Core ownership, and tenant/worker isolation. Steps 07–08 implement and test the registry, initial catalogues, validation, translation registration, and fallback; Step 09 adds Core locale resolution, registry-driven query selection, scoped session persistence, and existing-panel integration. Step 10 adds permanent resolver/HTTP coverage and a stable test-only view including the real selector, using the existing testing stack; Step 11 adds captured-default and request/named-queue locale restoration plus explicit localized callbacks; Step 12 adds permanent request/exception and real reused-worker coverage, including English/Arabic defaults and third/disabled recipient locales. Step 13 adds Core presentation helpers, metadata-driven document attributes, Filament direction synchronization, and locale-aware number/Gregorian date display. Step 14 adds permanent HTTP/presentation checks using the stable fixture, real selector, and existing testing stack. Database-backed preference/default integration remains in its scheduled later steps.
- **Step 01 changes, decisions, and verification:** [Completion record](implementation.md#step-01-completion-record).
- **Step 02 changes, decisions, and verification:** [Completion record](implementation.md#step-02-completion-record).
- **Step 03 changes, decisions, and verification:** [Completion record](implementation.md#step-03-completion-record).
- **Step 04 changes and verification:** [Completion record](implementation.md#step-04-completion-record).
- **Step 05 changes, decisions, and verification:** [Completion record](implementation.md#step-05-completion-record).
- **Step 06 changes and verification:** [Completion record](implementation.md#step-06-completion-record).
- **Step 07 changes, decisions, and verification:** [Completion record](implementation.md#step-07-completion-record).
- **Step 08 coverage and verification:** [Completion record](implementation.md#step-08-completion-record).
- **Step 09 changes, verification, and diagnostic cleanup:** [Completion record](implementation.md#step-09-completion-record).
- **Step 10 coverage and verification:** [Completion record](implementation.md#step-10-completion-record).
- **Step 11 changes and verification:** [Completion record](implementation.md#step-11-completion-record).
- **Step 12 coverage and verification:** [Completion record](implementation.md#step-12-completion-record).
- **Step 13 changes, decisions, verification, and implementation limits:** [Completion record](implementation.md#step-13-completion-record).
- **Step 14 coverage, verification, and limits:** [Completion record](implementation.md#step-14-completion-record).
- **Step 15 migration ownership, verification, and limits:** [Completion record](implementation.md#step-15-completion-record).
- **Step 16 migration compatibility coverage and verification:** [Completion record](implementation.md#step-16-completion-record).
- **Central migration testing instructions:** [Step 16](../../../implementations/step-2-core-foundation-and-access-management/step-16-test-central-migration-compatibility.md).
- **Central migration implementation instructions:** [Step 15](../../../implementations/step-2-core-foundation-and-access-management/step-15-move-central-migrations-into-core.md).
- **Localized presentation testing instructions:** [Step 14](../../../implementations/step-2-core-foundation-and-access-management/step-14-test-localized-presentation-and-direction.md).
- **Localized presentation instructions:** [Step 13](../../../implementations/step-2-core-foundation-and-access-management/step-13-establish-rtl-ltr-and-localized-presentation-conventions.md).
- **Locale lifecycle testing instructions:** [Step 12](../../../implementations/step-2-core-foundation-and-access-management/step-12-test-request-and-worker-locale-restoration.md).
- **Locale lifecycle instructions:** [Step 11](../../../implementations/step-2-core-foundation-and-access-management/step-11-isolate-locale-across-requests-and-background-work.md).
- **Locale precedence/persistence testing instructions:** [Step 10](../../../implementations/step-2-core-foundation-and-access-management/step-10-test-locale-precedence-and-guest-persistence.md).
- **Locale resolution instructions:** [Step 09](../../../implementations/step-2-core-foundation-and-access-management/step-09-establish-locale-resolution-and-guest-preference-persistence.md).
- **Localization testing instructions:** [Step 08](../../../implementations/step-2-core-foundation-and-access-management/step-08-test-translation-loading-and-fallback.md).
- **Localization implementation instructions:** [Step 07](../../../implementations/step-2-core-foundation-and-access-management/step-07-establish-core-translations-and-language-conventions.md).
- **Discovery/bootstrap testing instructions:** [Step 06](../../../implementations/step-2-core-foundation-and-access-management/step-06-test-package-discovery-and-bootstrap.md).
- **Package discovery instructions:** [Step 05](../../../implementations/step-2-core-foundation-and-access-management/step-05-enable-package-test-discovery.md).
- **Mandatory Core testing instructions:** [Step 04](../../../implementations/step-2-core-foundation-and-access-management/step-04-test-mandatory-core-availability.md).
- **Core responsibilities lesson:** [Step 03](../../../implementations/step-2-core-foundation-and-access-management/step-03-establish-mandatory-core-responsibilities.md).
- **Testing study lesson:** [Step 02](../../../implementations/step-2-core-foundation-and-access-management/step-02-test-package-loading.md).
- **Implementation walkthrough:** [Step 01](../../../implementations/step-2-core-foundation-and-access-management/step-01-establish-the-package-loader.md).

Use the completion record to distinguish implemented package loading and organizational scaffolds from later planned Core capabilities. Follow the [development workflow](../../my%20ai%20assisted%20workflow.md) and generate one requested implementation or testing guide at a time.
