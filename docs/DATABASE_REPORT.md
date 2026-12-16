# Database Audit Report

## Executive summary

Phase 1 was a read-only, source-level database audit of the Laravel 12.34.0 / PHP 8.2.12 application at commit `e0b479a234c2088c04d8c99deadd18b4b13dd696`, branch `audit-improvements`. No application files, database, tests, or dependencies were changed or executed.

There are **4 findings**: **3 Confirmed**, **1 Needs Validation**, and **0 Hardening** entries in the numbered finding set. Separately, 3 rejected candidates are documented as false positives or not asserted. Confirmed severity totals: **High 0, Medium 2, Low 1**. Severity is not assigned to Needs Validation findings. Findings concern concurrent duplicate submissions, multi-step database/file consistency, GET-triggered draft persistence, and conditional migration rollback safety. These are source-level conclusions; none has been confirmed against runtime database contents or concurrent requests.

Existing protections include primary keys, unique user email, one taxpayer profile per user, unique application numbers, foreign keys and cascades on the main application ownership relationships, and an index on `(user_id, status)`. The application-number unique index already supports equality lookup; the separate same-column index is reported as a rejected candidate, not as a performance defect. No speculative index recommendation is made.

## Scope and method

Reviewed all checked-in migrations, seeders and factories; requested models and controllers; `config/database.php`; relevant taxpayer routes and application service usage; and prior security and performance reports. Review was static. No `.env` values were accessed, and no database connection, query, migration, seeder, test, upload, or filesystem operation against application data was run.

Repository dependency declarations are compatible with the supplied environment: `composer.json` requires PHP `^8.2`, Laravel `^12.0`, Inertia Laravel `^2.0`, and PHPUnit `^11.5.3`; the supplied installed versions are Laravel 12.34.0, PHP 8.2.12, Vue 3, Inertia.js and PHPUnit 11.5.42. Skill guidance was applied only as general audit criteria compatible with this application. Laravel 13/PHP 8.3-only examples and migration APIs are not implementation instructions here.

## Repository baseline and Git commit

- Branch: `audit-improvements`
- HEAD: `e0b479a234c2088c04d8c99deadd18b4b13dd696`
- Initial working tree included modified `public/build/manifest.json` and untracked `.agents/`, `AGENTS.md`, `docs/`, and `skills-lock.json`. These pre-existing changes are not audit findings.
- Command evidence and review boundary: `docs/evidence/database-audit-baseline.md`.

## External skill source and applied rules

- Source: `AsyrafHussin/agent-skills`, `.agents/skills/laravel-database-optimization/SKILL.md`, version 1.2.2, MIT.
- The skill declares Laravel 13.x / PHP 8.3+ (tested Laravel 13.43+), while this project is Laravel 12.34.0 / PHP 8.2.12. It was used as a review checklist, with compatibility checked against inspected project APIs and source.
- Supporting rule files read: `lock-short-transactions`, `lock-deadlock-retry`, `lock-pessimistic-locking`, `index-foreign-keys`, `index-composite-indexes`, `migrate-zero-downtime`, `migrate-safe-column-additions`, `naming-tables`, `naming-columns`, `naming-relationships`, `naming-migrations`, `debug-explain-analyze`, `data-avoid-unbounded`, `query-eager-loading`, and `query-select-columns`.
- Applied concepts: atomicity across related writes, concurrency and uniqueness enforcement, FK/index coverage, rollback safety, relationship cardinality, bounded query review, and evidence-based index analysis. No Redis/caching or index changes are recommended without a measured query pattern. No runtime EXPLAIN guidance was executed.

## Database schema overview

Schema inferred from checked-in migrations only; installed database schema and migration status are **Not Measured**.

| Table | Key columns and constraints | Notes |
|---|---|---|
| `users` | bigint ID PK; unique email; nullable phone; indexed role; status enum | `current_team_id` is nullable without FK in this migration. |
| `password_reset_tokens` | email PK | Token and nullable timestamp. |
| `sessions` | string ID PK; nullable indexed `user_id` (no FK); indexed `last_activity` | Framework session storage. |
| `taxpayer_profiles` | bigint ID PK; `user_id` FK, unique, cascade delete; indexed nullable NID | One-to-one profile-to-user enforced. Address IDs are nullable unsigned big integers without FK constraints; no address/reference tables were found in migrations. |
| `tin_applications` | bigint ID PK; FKs to users and taxpayer_profiles, both cascade delete; unique nullable application number; `(user_id,status)` index | Separate FKs do not enforce that the referenced profile belongs to the same user. Other indexed fields are limited to these declared keys. |
| `personal_access_tokens` | bigint ID PK; polymorphic `tokenable` composite index; unique token; indexed expiry | Morph references cannot use a conventional FK. |
| `cache`, `cache_locks` | string key PKs | Framework cache tables. |
| `jobs` | bigint ID PK; indexed queue | Framework queue storage. |
| `job_batches` | string ID PK | Framework queue batches. |
| `failed_jobs` | bigint ID PK; unique UUID | Framework failed-job storage. |

### Table and relationship inventory

- `User::taxpayerProfile()` is `hasOne`; `TaxpayerProfile::user()` is `belongsTo`. `taxpayer_profiles.user_id` unique constraint enforces the one-to-one cardinality.
- `TinApplication::user()` and `TinApplication::taxpayerProfile()` are `belongsTo`; corresponding migrations define required FKs with cascade deletes.
- The migration permits a TIN application to reference a user and a different user's profile because the two FKs are independent. Reviewed controller creation paths populate both from the authenticated user's profile; no defect was observed on those paths.
- No missing inverse relationship is classified as a finding: no functional or maintainability failure was evidenced from its absence.

## Existing database design strengths

- Primary keys are consistently declared on application tables.
- User email, profile `user_id`, failed-job UUID, token, and application number have unique constraints.
- Profile/application ownership FKs and cascade behavior are explicit.
- NID has an index; application has `(user_id,status)` supporting the source-level submitted lookup; application number is unique and therefore indexed.
- Nullable/default choices support incomplete profiles/drafts and set application status, business boolean, role, KYC status and timestamps predictably.
- Eloquent fillable/cast definitions cover the reviewed fields: date and JSON profile casts; boolean, decimal, datetime and JSON application casts; user role enum and password hashing cast.

## Findings

### DB-001 — Concurrent submitted applications are not constrained to one per user

- **Skill/rule:** Database Optimization 1.2.2; `lock-pessimistic-locking`, `lock-short-transactions`; uniqueness and integrity review.
- **Location:** `app/Http/Controllers/Taxpayer/TinApplicationController.php:47-54,75-113`; `database/migrations/2025_10_22_061333_create_tin_applications_table.php:14-21,52-53`.
- **Evidence:** The `create()` action checks for an existing submitted row, but `store()` does not repeat that check. It creates a submitted row directly (controller lines 104-108). The table has no unique constraint on user plus submitted status; its unique constraint is only on application number, and `(user_id,status)` is non-unique (migration lines 20-21,52-53). Two concurrent submission requests can therefore both pass any UI/create check and insert separate submitted rows, assuming both otherwise validate.
- **Classification / severity:** **Confirmed — Medium**, source-level control gap. Concurrent manifestation and present data impact are not runtime verified.
- **Impact:** The stated one-submission business rule can be violated under duplicate requests or concurrent sessions; duplicate taxpayer records may require manual reconciliation.
- **Recommended solution:** After validation, enforce the one-submitted-application invariant using a database-compatible uniqueness strategy and handle duplicate-key conflicts. Design around the allowed draft/multiple-status lifecycle; a simple unique `(user_id,status)` would incorrectly prevent multiple non-submitted records. Recheck idempotency/transaction behavior in Phase 2 before choosing a migration.
- **Proposed validation:** In an isolated MySQL test database, issue simultaneous synthetic submissions for one user and assert at most one submitted row, then submit for different users and verify both succeed. Inspect actual constraints and error handling.
- **Related reports:** SEC-001 (submission eligibility and repeat-submission logic); PERF-004 (create-path query sequence). Shared business invariant; do not count one constraint/control correction twice.

### DB-002 — Submission writes the database row before file writes and has no compensating cleanup

- **Skill/rule:** Database Optimization 1.2.2; `lock-short-transactions` and transaction/integrity review.
- **Location:** `app/Http/Controllers/Taxpayer/TinApplicationController.php:104-126`.
- **Evidence:** The submitted application is inserted at line 111 and updated with its number at 113. Files are then stored one by one at lines 115-123, and application fields/path values are persisted at line 126. No DB transaction, storage failure check, compensating deletion, or row cleanup is present in this method. A failed storage operation after the insert can leave a submitted row with missing document paths; failure after one successful upload may leave an unreferenced stored object. Ordinary DB transactions alone would not roll back filesystem writes.
- **Classification / severity:** **Confirmed — Medium**, source-level non-atomic workflow. Failure occurrence and resulting live records/files are not runtime verified.
- **Impact:** Incomplete submitted applications or orphaned files can occur on partial failure; taxpayer processing and storage reconciliation may be affected.
- **Recommended solution:** Define explicit consistency semantics: keep database work in a short transaction, check storage outcomes, and compensate/delete newly written files and/or mark an application retryable on failure. Avoid wrapping slow file I/O in a long-held DB transaction. Preserve idempotency and ensure cleanup paths are safe.
- **Proposed validation:** Use isolated synthetic requests and a fake/failing storage disk to fail each upload position and DB persistence stage. Assert application status/path values and file inventory after each failure and retry.
- **Related reports:** PERF-002 (sequential saves); SEC-003 (document storage exposure). PERF-002's save-count optimization and this cross-resource consistency issue are related code but distinct outcomes; avoid counting the same reduced-save change as a separate integrity fix.

### DB-003 — GET form rendering creates a persistent draft

- **Skill/rule:** Database Optimization 1.2.2; transaction/integrity review and `naming`/query usage principles; HTTP route/write-path evidence.
- **Location:** `routes/web.php:39-44`; `app/Http/Controllers/Taxpayer/TinApplicationController.php:36-69`.
- **Evidence:** The resource route registers `create` as GET. The action calls `TinApplication::firstOrCreate()` at lines 57-63, persisting a draft when none exists. Thus a read/form request has a database write side effect. The draft insert uses a per-user, per-second application number (`DRAFT-{user}-{time}`), and there is no unique `(user_id,status)` constraint. Repeated/concurrent GET behavior depends on existing rows and request timing.
- **Classification / severity:** **Confirmed — Low**, source-level behavior. Production frequency/impact is not measured.
- **Impact:** Crawlers, prefetch/retry behavior or users opening the form can create persistent rows without submitting; concurrent form opens can race to create more than one draft and can collide on the unique application number within a second.
- **Recommended solution:** Make draft creation an explicit idempotent write operation (for example, a deliberate POST or a user action) with database-backed uniqueness/duplicate handling. Do not treat GET as the persistence trigger. Ensure draft-number generation remains unique under concurrency.
- **Proposed validation:** Isolated feature checks verify GET has no write effect after the change, while explicit draft creation is idempotent under parallel requests; test number uniqueness.
- **Related reports:** PERF-004 (create-path retrieval); SEC-001 (submission eligibility). This finding concerns persistent draft creation from GET, not authorization or repeat submission.

### DB-004 — Application-number nullability migration rollback can fail when nullable rows exist

- **Skill/rule:** Database Optimization 1.2.2; migration rollback review (`migrate-zero-downtime`, migration correctness).
- **Location:** `database/migrations/2025_10_22_061333_create_tin_applications_table.php:20`; `database/migrations/2025_10_22_063448_make_application_number_nullable_in_tin_applications_table.php:14-26`; `app/Http/Controllers/Taxpayer/TinApplicationController.php:110-113`.
- **Evidence:** Initial schema creates a non-null unique application number. The next migration makes the column nullable while preserving uniqueness. Its `down()` changes it back to non-null unique, but does not backfill or reject nulls beforehand. The submission path also inserts the application before generating/updating its number (lines 111-113), so an interrupted write can in principle leave null if that state commits. MySQL unique indexes allow multiple NULL values; exact engine behavior and actual row contents are not inspected here.
- **Classification / severity:** **Needs Validation**; no severity assigned. Rollback failure depends on database state and migration execution behavior.
- **Impact:** Rolling back the nullable migration may fail, blocking deployment rollback, if one or more null application numbers exist.
- **Recommended solution:** Before any rollback, inspect null rows in an authorized isolated copy and define a safe backfill or migration guard. Reconsider transient nullability in the creation flow when implementation is authorized.
- **Proposed validation:** On an isolated MySQL database, exercise migration up/down with zero, one, and multiple null rows, capturing actual engine/version behavior. Do not run against development data.
- **Related reports:** PERF-002 (multiple saves); no direct security-report finding identified.

## False positives and rejected candidates

- **Application number uniqueness — False Positive as a duplicate-number defect:** `tin_applications.application_number` is unique (initial migration line 20); generator uses the auto-incrementing row ID (`TinApplication.php:55-58`). This source design prevents duplicate non-null generated numbers within the table, subject to runtime validation. It does not enforce one submission per user (DB-001).
- **All foreign keys missing — False Positive:** Explicit user/profile FKs are present on applications and user FK on profiles, with cascade deletes. Address IDs and `sessions.user_id` lack FKs, but no referenced geography tables or application-specific orphan impact were established; no finding is asserted without that context.
- **Missing inverse Eloquent relationship — Rejected:** No actual feature or maintainability failure from a missing inverse was found. `User` has the needed profile relation; both application `belongsTo` relationships exist.
- **Every non-unique index is suspect — False Positive:** The application `(user_id,status)` index matches the source submitted check. Its runtime plan was not measured. No additional index is proposed.
- **Standalone application-number index — Rejected as an additional finding:** It duplicates the same-column unique index at source level. Whether the database creates/retains both after the nullable-column migration was not verified; no runtime inefficiency claim is made.
- **Cross-user profile relationship mismatch — Needs further investigation, not numbered as a confirmed defect:** Two independent FKs permit `tin_applications.user_id` to differ from `taxpayer_profile_id`'s profile owner. The reviewed taxpayer create/store paths assign both from the authenticated user's profile. No alternate write path or inconsistent record was evidenced. Phase 2 should inspect all write paths and database contents in isolation before deciding whether composite integrity is justified.
- **Orphaned live rows/files, duplicate live submissions, and actual rollback failure:** None was inspected in a database or filesystem. Source paths show possible failure modes, not that such records exist.

## Cross-report overlaps

| Prior finding | Database overlap | Treatment |
|---|---|---|
| SEC-001 | Repeat-submission control overlaps DB-001; create/store paths also affect DB-003. | One underlying submission invariant is shared; DB report focuses on missing database-level enforcement and write path. Do not count a single fix twice. |
| SEC-003 | Public document storage overlaps DB-002's file/database consistency only in the same upload flow. | Separate root causes: storage access exposure versus failure atomicity. One storage relocation may address both but is not two separate database improvements. |
| PERF-001 | Application list eagerly loads an unused profile and is unbounded. | Query/payload scalability issue; no separate integrity finding here. Existing user/status index was noted, with no query-plan assertion. |
| PERF-002 | Three saves in submission overlaps DB-002 workflow. | Extra writes are performance; partial state across DB/storage is integrity. Do not count a shared save reduction twice. |
| PERF-003 | Full profile models serialized to pages. | Projection/payload issue; not counted as database integrity. |
| PERF-004 | New-application create flow performs reads and GET draft creation. | Shared path context for DB-003; query count remains unmeasured. |

No findings were copied as independent defects solely because they appeared in earlier reports.

## Prioritized validation plan

Validation is explicitly out of scope until approval. If approved, use an isolated MySQL database and synthetic records only:

1. **DB-001:** inspect existing DDL and application write entry points; parallel same-user submitted requests; assert exactly one submitted row and verify duplicate conflict response.
2. **DB-002:** use fake/failing storage and injected DB errors to exercise each upload/write failure point; compare DB row/path state and stored objects.
3. **DB-003:** assert GET route does not write after proposed redesign; parallel explicit draft creation and unique numbering behavior.
4. **DB-004:** migration up/down tests with controlled null application numbers; record MySQL version and exact result. Never reset or migrate the development database.
5. Check the cross-user profile FK invariant across all write paths and synthetic invalid pairings before proposing schema changes.

## Proposed before-and-after measurements

All measurements below are **Not Measured** in Phase 1. For comparable before/after runs, record Laravel/PHP/MySQL versions, schema and fixture counts, request concurrency, cache state, run repetitions, and raw outputs.

| Concern | Measurement proposal |
|---|---|
| Duplicate submissions/drafts | Rows per synthetic user/status, success/conflict responses under parallel requests, unique-constraint result. |
| Submission consistency | SQL statement count and transaction duration, storage operation outcomes, application rows with missing paths, orphaned object count after injected failures. |
| GET draft creation | Before/after row count after repeated GET requests; query/write count per request. |
| Index/query behavior | Capture actual relevant SQL and MySQL `EXPLAIN` for application list and submitted lookup with representative synthetic cardinalities; query count and elapsed time. Do not infer index effectiveness from schema alone. |
| Migration behavior | Migration up/down result for null-row scenarios, duration and lock behavior on comparable isolated datasets. |
| Tests | Passed/failed counts after approved isolated validation; no test result exists for this audit. |

## Audit limitations

- Source-level only; no database connection, schema introspection, row inspection, query trace, query plan, benchmark, request, file operation, migration, seed, or test was run.
- Database driver defaults to SQLite when `DB_CONNECTION` is unset, while project environment says MySQL. The active environment, MySQL version, server SQL mode, actual engine, migration status, and constraints must be verified only in an authorized isolated environment. No `.env` values were read.
- Database contents, orphaned records, duplicate submissions, null application numbers, file inventory/ACLs and migration completion are unknown.
- Runtime query counts, plans, times, lock behavior, storage failure behavior and test outcomes are **Not Measured**.
- Production scale, data retention, deployment topology, and operational backup/restore behavior are unavailable.
- Recommendations are proposed investigation/design directions, not approved changes. No Phase 2 validation or Phase 3 improvement was started.


## Final verification (2026-12-16)

Final isolated SQLite verification: original Unit/Feature suite excluding Audit tests passed (31 tests, 43 assertions, 0 failures/errors/risky, 4 conditional skips; exit 0). Complete active suite passed (52 tests, 225 assertions, 0 failures/errors/risky, 4 conditional skips; exit 0). The complete run includes corrected APP-001 duplicate-submission regression expectations. `npm.cmd run build` succeeded (Vite 7.1.10; 1,832 modules). See `docs/evidence/final-verification/` for raw outputs, exact exits, environment checks, and the five-skill re-audit. No MySQL or browser verification was performed. The isolated runner confirmed `.env` unchanged and removed its task-local files. Build regenerated the previously modified manifest; that generated change remains uncommitted.
