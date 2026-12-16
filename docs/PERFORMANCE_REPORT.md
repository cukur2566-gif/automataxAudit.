# Performance Audit Report

## Scope and method

Phase 1 was a source-level, read-only review of the Laravel 12.34.0 / PHP 8.2.12 application, Vue 3 and Inertia pages, routes, middleware, providers, Eloquent models, relationships, migrations, and relevant installed skill rules. The working branch is `audit-improvements`; audited commit: `e0b479a234c2088c04d8c99deadd18b4b13dd696`.

External skill: `jpcaparas/superpowers-laravel`, installed as `.agents/skills/laravel-performance-eager-loading/SKILL.md`. Applied its rules to explicitly eager load relationships accessed per row, use constrained column selections, and consider non-production lazy-loading protection. Supporting rules reviewed from `.agents/skills/laravel-database-optimization` were `query-eager-loading`, `query-prevent-lazy-loading`, `query-select-columns`, `data-avoid-unbounded`, `data-cursor-pagination`, `eloquent-with-count-aggregates`, `cache-remember`, and `debug-explain-analyze`.

The database skill declares Laravel 13 and PHP 8.3+ as its tested target. No newer APIs or Laravel 13-only recommendations were treated as implementation instructions. Its general principles were used as review criteria only; runtime compatibility and behavior require later validation.

Source evidence below is not runtime measurement. Database contents, query counts, execution times, memory use, response sizes, and query plans were not measured. No application source, tests, migrations, dependencies, or configuration were changed. Database tests and benchmarks were not run because database isolation was not verified.

## Findings

### PERF-001 — Unbounded application listing serializes unused eager-loaded profile data

- **Skill/rule:** Eager Loading and N+1 Prevention — load only needed relations/columns; database rules `data-avoid-unbounded`, `query-select-columns`.
- **Location:** `app/Http/Controllers/Taxpayer/TinApplicationController.php:20-29`; consuming page `resources/js/Pages/Dashboard/Taxpayer/TinApplications/Index.vue:6-9,102-194`; relation definition `app/Models/TinApplication.php:50-53`.
- **Evidence:** The query scopes applications to the current user and sorts them, then calls `with('taxpayerProfile')->get()` without a result limit. The Vue listing reads application fields directly and does not reference `application.taxpayer_profile`. It renders every returned application. Thus the eager-loaded relation is not consumed on this page, and result size and serialized payload grow with the user's application history. The eager load appears to issue a batched relationship query, not an N+1; this finding is not an N+1 claim.
- **Classification/severity:** Confirmed — Medium.
- **Impact:** As a user accumulates records, query result hydration, relationship hydration, Inertia serialization, transfer, and client rendering scale with the full history. Current expected volume and measured impact are unknown.
- **Recommendation:** Paginate the listing according to UX needs (evaluate cursor pagination only if large/deep histories are expected), remove the unused profile relation, and select the fields required by the list while retaining keys required for relationship matching if a relation is later needed.
- **Proposed validation:** In an isolated database, create synthetic users with increasing application counts. Capture SQL query count/plans, server time and peak memory, serialized Inertia response bytes, and browser rendering behavior for the same record distributions. Compare unbounded and bounded implementations; verify stable page size and absence of profile payload. Measurements: **Not Measured**.
- **Overlap:** Profile-model serialization is separately identified in `SECURITY_REPORT.md` as SEC-005. This finding concerns list scalability and an unused eager load; SEC-005 concerns field minimization/sensitive data. Do not count the same field-minimization change as an independent fix twice.

### PERF-002 — Application submission performs three sequential model saves

- **Skill/rule:** Database Optimization — `eloquent-query-builder-hot-paths` (review repeated operations; rule reviewed), and query efficiency principles from the performance skill.
- **Location:** `app/Http/Controllers/Taxpayer/TinApplicationController.php:104-126`; number generation `app/Models/TinApplication.php:55-58`.
- **Evidence:** Store creates an empty application with `save()` to obtain its ID (line 111), calls `save()` after assigning the number (line 113), then saves the validated fields and upload paths after filling (lines 115-126). Source establishes three sequential persistence calls on the normal path; database round-trip count and whether each save issues an UPDATE were not captured.
- **Classification/severity:** Confirmed — Low.
- **Impact:** Adds database write operations and latency to each successful application submission; magnitude is unmeasured. File-storage operations are separate and were not included in this finding.
- **Recommendation:** Populate validated values and generated number as early as possible, then persist the minimum number of times compatible with ID-based number generation and upload-path handling. Preserve current failure and file cleanup semantics.
- **Proposed validation:** Use a query listener in an isolated synthetic-data test to record INSERT/UPDATE statements and transaction duration for a submission with representative uploads. Compare before/after operation counts and end-to-end time while asserting persisted fields and file paths. Measurements: **Not Measured**.
- **Overlap:** No matching performance root cause identified in `SECURITY_REPORT.md`.

### PERF-003 — Whole profile models are returned where views consume a subset

- **Skill/rule:** Eager Loading and N+1 Prevention — select only needed columns; database rule `query-select-columns`.
- **Location:** `app/Http/Controllers/Taxpayer/ProfileController.php:16-23`; `app/Http/Controllers/Taxpayer/TinApplicationController.php:57-69`; profile schema `database/migrations/2025_10_20_002839_create_taxpayer_profiles_table.php:9-56`; consumers `resources/js/Pages/Dashboard/Taxpayer/Profile.vue:8-33` and `resources/js/Pages/Dashboard/Taxpayer/TinApplications/Create.vue:8-12,66-89`.
- **Evidence:** Both endpoints pass full Eloquent profile models to Inertia. The profile page initializes/displays a subset of fields, while the application creation page displays only NID, DOB, and occupation from the profile. The schema includes additional identity, address, KYC, metadata, timestamps, and file-path columns. A full model query therefore hydrates and serializes fields not consumed by these page components. The profile duplication in `show` and `update` paths is a different concern and is not asserted here.
- **Classification/severity:** Confirmed — Low.
- **Impact:** Unused fields increase database transfer, model hydration, JSON serialization, and Inertia payload size, but actual payload sizes and sensitive-data impact are not measured here.
- **Recommendation:** Use view-specific selected fields or explicit resource/DTO data, retaining primary/foreign keys needed by any relationship and existing page requirements. Coordinate with SEC-005 in `SECURITY_REPORT.md`; avoid counting privacy and performance consequences as separate fixes when they share one projection change.
- **Proposed validation:** With synthetic profile data, compare SQL selected columns and Inertia response bytes before and after field projection; verify all Vue-consumed fields remain available. Measurements: **Not Measured**.
- **Overlap:** Directly overlaps SEC-005 (“Full taxpayer profile models are serialized to Inertia”). Treat as one shared root-cause improvement across security and performance reports.

### PERF-004 — New-application flow may repeat user/profile lookup work

- **Skill/rule:** Eager Loading and N+1 Prevention — avoid unnecessary database queries; database rule `eloquent-query-builder-hot-paths`.
- **Location:** `app/Http/Controllers/Taxpayer/TinApplicationController.php:36-69`; profile relationship available at `app/Models/User.php:78-79`; `app/Models/TinApplication.php:50-53`.
- **Evidence:** `create()` queries a profile by user ID (line 38), checks for a submitted application with `exists()` (48-50), invokes `firstOrCreate()` for a draft (57-63), then loads the draft's profile (66) even though the page reads profile from the separate `$profile` prop (Vue lines 77-87). This indicates a potentially redundant profile relationship load. The remaining reads enforce different conditions or retrieve a draft and are not presumed redundant. No SQL trace establishes actual query count or behavior of `firstOrCreate()` on existing/new drafts.
- **Classification/severity:** Needs Validation — severity not assigned.
- **Impact:** If the draft relationship fetch is executed and unused, it adds an avoidable query and model hydration per form visit. Other query reuse opportunities depend on ORM and state behavior.
- **Recommendation:** After query tracing, remove only proven redundant retrieval or reuse the already-fetched profile while preserving draft creation and submitted-state checks.
- **Proposed validation:** Isolated feature request with and without an existing draft; use `DB::listen` to map SQL statements to each operation and assert response props and behavior. Measurements: **Not Measured**.
- **Overlap:** No matching performance root cause identified in `SECURITY_REPORT.md`.

## Existing performance strengths

- The application listing scopes data by the authenticated user's ID and orders newest first (`TinApplicationController.php:20-22`), avoiding an unrestricted cross-user application query.
- `create()` uses `exists()` to answer a boolean submitted-application check rather than hydrating matching application models (`TinApplicationController.php:48-50`).
- Resource routes are grouped under authentication and taxpayer role middleware (`routes/web.php:20,39-45`); no global eager-loaded data is added in `HandleInertiaRequests::share()` (`app/Http/Middleware/HandleInertiaRequests.php:36-42`).
- The application migration defines a `(user_id, status)` index useful to the submitted-state lookup and a unique application number (`database/migrations/2025_10_22_061333_create_tin_applications_table.php:20-21,52-53`). The exact query plan and usefulness for the ordered listing were not measured.
- The profile's `user_id` is unique, supporting its one-to-one lookup (`database/migrations/2025_10_20_002839_create_taxpayer_profiles_table.php:11`).
- No concrete repeated relationship access inside an application-list loop was found; eager loading `taxpayerProfile` is currently an unnecessary batched load, not a demonstrated N+1.

## False positives and rejected candidates

- **N+1 in taxpayer application list — False Positive:** No repeated relationship access in the Vue loop was found. The controller eagerly loads one profile relation in a batch; it is unused, but source evidence does not support an N+1 characterization.
- **All `get()` calls are defects — False Positive:** The audited user application listing's `get()` is unbounded and confirmed in PERF-001. Other bounded/small/reference reads must be assessed against their purpose; no blanket classification was applied.
- **Missing pagination on profile/dashboard pages — False Positive:** Those responses are single-record or static role-routed pages in the inspected controllers, with no collection rendering shown.
- **Caching opportunity — Rejected:** The inspected taxpayer dashboard has no database-backed aggregate or stable expensive read. The application list is per-user and mutable, with no evidence of expensive query execution or traffic. Caching is not recommended without runtime evidence and a freshness/invalidation design.
- **Index defect — Rejected pending runtime evidence:** The migrations show indexes on `user_id,status`, unique `application_number`, `taxpayer_profiles.user_id`, and `nid`. No slow query or EXPLAIN evidence establishes a missing/ineffective index; adding indexes speculatively is not justified.
- **Unnecessary `with('taxpayerProfile')` in listing:** Confirmed as unused eager-loaded data and included in PERF-001, not counted as a second root cause/finding.

## Limitations and measurement status

This phase did not verify database isolation and therefore did not connect to a database, run tests, benchmarks, SQL tracing, `EXPLAIN`, or browser requests. Dataset sizes, query counts, plans, timings, memory, Inertia response sizes, production traffic, and growth rates are unknown and are reported as **Not Measured**. Findings are grounded in source paths and framework call patterns; runtime impact magnitude needs phase 2 validation. Installed database optimization guidance targets later Laravel/PHP versions; recommendations must be checked against Laravel 12.34.0 and PHP 8.2.12 before implementation.

The security report at `docs/SECURITY_REPORT.md` contains SEC-005, which overlaps PERF-003, and other findings about taxpayer application flows. Shared root causes are cross-referenced above rather than counted as independent performance improvements. No performance finding here proves a security vulnerability.

## Proposed before-and-after measurement plan

After explicit approval and verification of an isolated test database:

1. Use the same Laravel/PHP versions, synthetic fixtures, cache state, and request shape for each comparison. Never run reset commands against a development database.
2. For the application index, seed representative per-user histories (including growth tiers), trace SQL with `DB::listen`, record query count and normalized statements, query plans using MySQL `EXPLAIN`, response time, peak PHP memory, serialized Inertia bytes, and returned rows. Compare current behavior with bounded/paginated, projected data and verify stable page-size limits.
3. For application creation, test both existing and absent draft states. Record SQL statements by operation, read/write counts, DB duration, total response time, and response bytes. Include requests with a representative synthetic upload path while avoiding real taxpayer files.
4. For profile and creation pages, compare selected columns and Inertia JSON byte size; assert the page fields consumed by Vue remain present. Cross-check with SEC-005's exposure validation.
5. Record exact fixture counts, environment, warm/cold cache state, repeated-run summary, and raw output in `docs/evidence/`. Do not claim improvement without comparable measured results.

## Audit evidence

Command and Git evidence is recorded in `docs/evidence/performance-audit-baseline.md`.

## Final verification (2026-12-16)

Final isolated SQLite verification: original Unit/Feature suite excluding Audit tests passed (31 tests, 43 assertions, 0 failures/errors/risky, 4 conditional skips; exit 0). Complete active suite passed (52 tests, 225 assertions, 0 failures/errors/risky, 4 conditional skips; exit 0). The complete run includes corrected APP-001 duplicate-submission regression expectations. `npm.cmd run build` succeeded (Vite 7.1.10; 1,832 modules). See `docs/evidence/final-verification/` for raw outputs, exact exits, environment checks, and the five-skill re-audit. No MySQL or browser verification was performed. The isolated runner confirmed `.env` unchanged and removed its task-local files. Build regenerated the previously modified manifest; that generated change remains uncommitted.
