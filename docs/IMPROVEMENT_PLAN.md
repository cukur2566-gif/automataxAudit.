# Task 4.5 – Improvement Implementation Plan

**Status:** Planning only; no application fix or test change is authorized by this plan.  
**Scope:** Five independently validated findings: APP-009, APP-001, APP-007, APP-006, APP-013.  
**Compatibility baseline:** Laravel 12.34.0, PHP 8.2.12, Inertia Laravel 2.0.10, Vue 3.5.22 / Inertia Vue adapter 1.3.0, PHPUnit 11.5.42. No dependency upgrade is proposed.

## 1. Executive summary

Task 4.4 independently validated five findings with ten targeted PHPUnit methods (10 tests, 90 assertions, zero failures/errors/risky/skipped; each invocation exited 0). Those methods characterize current behavior. They are not post-fix tests. The independently preserved SQLite trigger experiment reproduced database failure after uploads. The evidence supports prioritizing cross-resource submission consistency (APP-009), then the one-submitted-application invariant (APP-001), then bounded listing (APP-007), page-specific profile projection (APP-006), and missing-NID guidance (APP-013).

This plan specifies minimal future changes, their acceptance checks, and measurements. It does not claim any after-fix result. No tests, migrations, database connections, or application changes were performed for Task 4.5.

## 2. Selected findings and evidence

| Finding | Validated behavior and evidence | Classification / calibrated impact |
|---|---|---|
| APP-009 – Database and Storage Consistency | `docs/evidence/validation/runs/20261214-162341/APP-009-storage-failure.json`: injected storage exception left one submitted row. `docs/evidence/validation/runs/20261214-162951/APP-009-database-failure.json`: SQLite trigger aborted the path UPDATE after three fake-disk files were written; one submitted row with null paths and three orphan files remained. Success control `runs/20261214-162341/APP-009-success-control.json` persisted three expected paths/files. | Confirmed, Medium as originally assessed. Incomplete submitted state and orphaned uploads are directly demonstrated; no broader security claim. |
| APP-001 – Duplicate TIN Submission | `runs/20261214-162341/APP-001-duplicate-submission.json`: same taxpayer’s sequential counts 0→1→2; other taxpayer independently submitted one. Source: `app/Http/Controllers/Taxpayer/TinApplicationController.php`, `database/migrations/2025_10_22_061333_create_tin_applications_table.php`. | Confirmed, Medium as originally assessed. Business invariant failure; no concurrency experiment or unauthorized access claim. |
| APP-007 – Unbounded Application Listing | `runs/20261214-162709/APP-007-listing-measurements.json`: 10/100/500 owner rows all returned, one other-owner row excluded; 2 SELECTs at each size, including a profile query and serialized relation not consumed by the Vue page. Payloads 17,786 / 169,079 / 842,279 bytes. | Confirmed, Medium as originally assessed. Unbounded work and response growth; no N+1 claim. |
| APP-006 – Excessive Profile Serialization | `runs/20261214-162709/APP-006-profile-serialization.json`: profile response had 34 keys, inspected Profile.vue referenced 15; own marker present, other-taxpayer marker absent. Profile JSON 1,077 bytes; complete Inertia payload 2,018 bytes. | Confirmed source/response inefficiency, Low. Data minimization and performance only; no cross-user disclosure proven. |
| APP-013 – Missing NID Feedback | `runs/20261214-162709/APP-013-missing-nid-feedback.json` (run directory `20261214-162709`): no-NID route supplies an `error` prop to `Dashboard/Taxpayer/Index`, but Vue neither declares nor renders it; NID-present request reaches `Dashboard/Taxpayer/TinApplications/Create`. | Confirmed, Low. Server contract observed; actual browser-visible rendering remains unverified. |

The individual JSON evidence, raw PHPUnit output and exit-code files are the source of the figures above. Additional context and limitations are in `docs/VALIDATION_REPORT.md`, `docs/FINDINGS_REGISTER.md`, and `docs/evidence/validation/validation-summary.md`.

## 3. Prioritization matrix and scoring rationale

Scores below are planning judgments, not new measured findings. Each dimension uses 1 (lowest) through 5 (highest). Implementation complexity and regression risk are costs (higher means more difficult/risky). Priority reflects data integrity, impact, likelihood, and urgency; complexity does not erase an integrity defect. See `docs/evidence/prioritization.md` for the dimension-by-dimension rationale.

| Order | Finding | Severity (confirmed only) | Data integrity | Security / business impact | User impact | Performance impact | Complexity (cost) | Regression risk (cost) | Dependencies / testability |
|---:|---|---|---:|---:|---:|---:|---:|---|
| 1 | APP-009 | Medium | 5 | 4 | 4 | 1 | 4 | 4 | Depends on storage/disk contract; excellent deterministic failure injection and SQLite trigger testability. |
| 2 | APP-001 | Medium | 5 | 5 | 4 | 1 | 4 | 4 | Coordinate with APP-009 transaction; sequential SQLite tests plus separate MySQL concurrency verification. |
| 3 | APP-007 | Medium | 1 | 2 | 4 | 5 | 2 | 2 | Vue/Inertia pagination contract; straightforward fixture-based tests and repeated baseline measurements. |
| 4 | APP-006 | Low | 1 | 2 | 3 | 2 | 2 | 3 | Audit all Inertia consumers and preserve edit/create initialization fields; props tests are direct. |
| 5 | APP-013 | Low | 1 | 1 | 4 | 1 | 1 | 1 | Existing prop only; component test plus manual browser check if available. |

The supplied order is retained. APP-009 precedes APP-001 because the failure can leave a persisted submitted record and unreferenced documents. APP-001 follows because it prevents repeat submissions and coordinates with the transaction boundary. APP-007 precedes APP-006 because the measured listing payload expands markedly with row count; this is not a claim that its total SELECT count must fall. APP-006 is a small page-scoped minimization with no demonstrated cross-user exposure. APP-013 is low-complexity but lower data/security impact. APP-004, although important, is explicitly deferred because changing authorization infrastructure is a separate, broader policy and behavior decision.

## 4. Final implementation order and technical designs

### 4.1 APP-009 – Database and Storage Consistency

**Observed persistence sequence:** `store()` validates, creates a `submitted` Eloquent row and saves it to obtain an ID, saves again for the generated application number, writes each upload to `public/tin-applications/{id}`, fills form fields and file paths, then saves a third time. Storage return values are not checked. There is no transaction or compensation. Existing baseline failure tests should remain the realistic starting evidence: a disk exception at the real write boundary and a SQLite trigger aborting the actual path UPDATE after successful writes.

**Proposed minimal strategy:**

1. Keep validation and prerequisite checks before persistence. Generate a request-unique staging directory/token and explicit random object names before attempting writes. Do not derive names from user input. Ensure cleanup targets are created by this request only; never clean a shared directory or delete a pre-existing path.
2. Write the supplied documents to a unique staging namespace, checking every returned path for `false`/empty as well as catching exceptions. Register each intended unique object path before the write so a partial write that reports failure can still be removed. On any storage failure, attempt cleanup of every path attempted by this request, report cleanup failures through safe structured logging, and return/raise the normal safe application failure. No DB row should yet exist.
3. After all required writes succeed, start a short `DB::transaction()` for only database work: create the row as submitted with its final document paths, generate/persist the ID-dependent application number, and commit. Since the uploaded objects are already in the staging namespace, their persisted paths need not depend on the row ID. Keep retries bounded (Laravel transaction deadlock retry only for database deadlocks; never blindly repeat file writes inside a transaction).
4. If any DB operation/commit fails, let the transaction roll back the row and then compensate by deleting only this request’s newly created staged objects. Catch exceptions around the transaction and compensation together; log the stage, safe request correlation ID, exception class, and cleanup outcome without logging document contents, raw taxpayer identifiers, or user-facing SQL/exception details. If deletion fails, record an operationally actionable cleanup failure and a bounded retry/reconciliation task can be considered separately; do not report the submission as successful. Avoid claiming filesystem atomicity or that SQL rollback removes files.
5. On success, retain files and their stored paths and return the current success redirect/flash behavior. A client retry after an ambiguous network response must be handled by APP-001 duplicate protection; it must not overwrite or clean files belonging to the committed submission.

This staging-first approach keeps slow storage I/O outside the database transaction. Its tradeoff is that files temporarily exist before a row. Ordinary caught exceptions are compensated; process termination, machine loss, or storage API uncertainty can still leave staging objects. A production-grade crash-recovery guarantee needs a durable upload-intent/outbox or periodic orphan-reconciliation design, lifecycle/retention rules, and storage-specific semantics. That additional system is not part of the minimal change and requires separate design/approval. If the selected configured disk cannot guarantee unique object naming or reliable delete outcomes, document that limitation and revisit the adapter contract.

An alternative of opening the transaction before ID creation and uploading into the final ID directory holds DB locks across network/filesystem calls and is not preferred. Database transactions do not roll back filesystem writes. Keep the DB transaction limited to row creation/number/path persistence, and do not hold it across uploads.

**Acceptance:** each storage exception and unsuccessful return value leaves zero incomplete submitted rows and no newly created objects; a SQLite-trigger DB failure after writes leaves no incomplete row and no newly created objects; cleanup failure is safely logged and never reported as success; successful request stores all expected required paths and files; optional file behavior remains compatible; previously existing unrelated files remain untouched; a retry after successful commit is safely rejected by APP-001 without deleting committed files.

### 4.2 APP-001 – Duplicate TIN Submission

**Lifecycle facts:** `GET taxpayer.tin-applications.create` checks for an existing row with status `submitted`, then uses `firstOrCreate` for a `draft`. `POST store` currently makes a new submitted row without checking existing submitted rows. The migration permits multiple rows per `user_id` and has an existing `user_id,status` index; `status` also includes `draft`, `under_review`, `approved`, and `rejected`, so a blanket unique `(user_id,status)` index would incorrectly constrain other lifecycle states. Historical duplicate rows are evidenced by tests only; do not delete records automatically.

**Recommended invariant:** perform a same-taxpayer lock and existence check inside the same transaction as the submitted-row creation (integrated with APP-009’s database transaction). Lock the stable parent `users` row (`SELECT … FOR UPDATE` via Laravel `lockForUpdate`) before checking for a submitted row. This serializes competing submission requests for that taxpayer on MySQL when all submission paths follow the protocol. If one exists, abort/return a stable validation or redirect error before creating DB state; the APP-009 staging uploads must be cleaned when this check rejects. Other taxpayers lock different parent rows and proceed independently.

For database defense in depth, evaluate a nullable `submitted_user_id` column with a unique index: populate it with `user_id` exactly for `status='submitted'`, leave it null for every other lifecycle state, and update it transactionally with status changes. MySQL permits multiple nulls in a unique index, while each submitted user ID can appear once. This avoids a blanket `(user_id,status)` uniqueness rule and is compatible in principle with SQLite sequential testing. Confirm exact Laravel 12/MySQL and bundled SQLite migration behavior in the approved isolated implementation phase before adoption. A generated-column/partial-index shortcut is not assumed portable across deployed database versions.

Before adding/backfilling the unique key, query for existing duplicate submitted users and stop migration with a documented remediation report if any exist. Do not merge or delete applications automatically; resolving duplicates is a product/data-owner decision. Make the migration additive and forward-safe; rollback should remove only the added index/column and never mutate application rows. Check deployed database version, table size, lock/downtime profile, and backup/restore procedure before rollout. If a constraint is adopted, all status-transition writers must keep the derived key synchronized; include an invariant test and consider database-level enforcement only if compatible with project operations.

**SQLite boundary:** sequential SQLite regression tests can assert first success/second safe rejection, independent taxpayer success, and zero upload leftovers. SQLite’s lock behavior does not prove simultaneous-request safety. Only a dedicated disposable MySQL environment with synchronized independent workers can experimentally validate that deployment behavior. Even then, test the exact chosen lock/index implementation and report driver/version, transaction isolation, schema, and result; the design argument and observed test result should remain distinct.

**Acceptance:** first valid submission succeeds; second same-user request is rejected with no second submitted row or orphan files; separate users submit independently; existing duplicate rows are reported for manual remediation rather than deleted; MySQL concurrency test, when approved and available, yields one accepted submission and one safe duplicate result. Concurrency remains unverified until that MySQL experiment is performed.

### 4.3 APP-007 – Paginate application history

Change `TinApplicationController::index()` to retain `where('user_id', $request->user()->id)`, remove the unused `with('taxpayerProfile')`, use an explicit deterministic ordering with a unique tie-breaker (for example `created_at DESC, id DESC`), and use `paginate()` with an initial configurable page size of 15. Select the application columns required by the index Vue page, `hasSubmitted`, links, and actions; retain the primary key and any foreign keys needed for routing/relationships. Do not claim a SELECT-count reduction: paginator count SQL can replace the removed relation SELECT, so total count may remain two. Return Laravel’s paginator through Inertia’s compatible paginator serialization (`data`, links, and meta) rather than changing the page into an unrelated API shape. Update `Index.vue` to iterate `applications.data` and render accessible previous/next and page links using the supplied pagination URLs; preserve status display, application links/actions, and owner scoping.

Re-run the original deterministic fixture methodology at exactly 10, 100, and 500 owner records plus one other-owner control. Clear the SQL listener after fixture insertion and before each request; preserve the existing request payload byte methodology and record elapsed-time observations with the same caveat that a single in-process time is noisy. For each dataset, assert at most 15 records on page one and the next page, correct total/current/last-page metadata, all pages reachable, no foreign record, no unused `taxpayer_profile` serialization, and stable tie ordering. Compare raw payload bytes to original 17,786 / 169,079 / 842,279 byte measurements and separately record query count/time; do not call this N+1 remediation.

### 4.4 APP-006 – Explicit profile page projections

Audit every consumer of `profile` props passed by `ProfileController::show()` and `TinApplicationController::create()` before editing. The Profile page currently references 15 profile fields: `first_name`, `last_name`, `father_name`, `mother_name`, `spouse_name`, `gender`, `date_of_birth`, `nid`, `tin`, `occupation`, `alt_phone`, `present_address_line`, `present_post_code`, `permanent_address_line`, `permanent_post_code`. However, inspect the full Vue form bindings, defaults, validation errors, document preview behavior, and update flow before treating the static regex result as complete. Keep every field needed to initialize or submit the existing profile update form, including address hierarchy IDs or path fields if their UI consumers require them. The TIN create page independently uses NID, date of birth, and occupation; do not reuse a too-small Profile projection there.

Use explicit page-specific arrays/resource projections at each Inertia boundary (or an equivalent local projection), not global hidden attributes on `TaxpayerProfile`. Preserve owner-scoped queries and profile creation behavior. Add response assertions for each page: all consumed/initialization fields remain, irrelevant fields are absent, owner ID/marker is correct, and an other-taxpayer marker remains absent. Measure returned profile key count and JSON bytes plus full page payload bytes with the same synthetic profile fixtures and serializer method. Compare Profile page baseline 34 keys / 1,077 profile JSON bytes / 2,018 full Inertia payload bytes to the after values; measure the TIN create page separately because no comparable baseline byte figure is supplied. The target is fewer irrelevant fields and bytes, not a cross-user security fix.

### 4.5 APP-013 – Render missing-NID guidance

The controller already supplies the actionable `error` string when profile/NID is missing. Make the smallest Vue change in `resources/js/Pages/Dashboard/Taxpayer/Index.vue`: declare the optional message prop and render it in a visible, accessible alert/status area with a profile-update link using the existing profile route/navigation conventions. Preserve dashboard navigation and avoid duplicating the message in global shared props. If the dashboard is also used for non-NID contexts, render only when the prop is present. Keep the existing with-NID route leading to the TIN Create page.

Acceptance requires a server-side Inertia assertion that the missing-NID prop still exists and a component/browser check that a taxpayer sees actionable guidance and can navigate to profile. The NID-present server request must still return the Create component. Plan a manual browser verification with synthetic users if an isolated browser environment is available; otherwise record browser-visible behavior as Not Measured. Server assertions alone do not establish that the browser rendered the message.

## 5. Expected files to change

Paths are anticipated and subject to final implementation review; no changes are made now.

| Finding | Expected application files |
|---|---|
| APP-009 | `app/Http/Controllers/Taxpayer/TinApplicationController.php`; possibly a focused upload/persistence helper only if it materially simplifies compensation; later regression coverage in `tests/Feature/Audit/SubmissionConsistencyValidationTest.php` or a new non-characterization feature test. |
| APP-001 | `app/Http/Controllers/Taxpayer/TinApplicationController.php`; possibly `app/Models/TinApplication.php` for lifecycle-key synchronization; additive migration under `database/migrations/` only if constraint chosen; later tests in `tests/Feature/Audit/TinLifecycleValidationTest.php` or new feature test. |
| APP-007 | `app/Http/Controllers/Taxpayer/TinApplicationController.php`; `resources/js/Pages/Dashboard/Taxpayer/TinApplications/Index.vue`; focused feature tests. |
| APP-006 | `app/Http/Controllers/Taxpayer/ProfileController.php`; `app/Http/Controllers/Taxpayer/TinApplicationController.php` create projection; focused Inertia props tests. |
| APP-013 | `resources/js/Pages/Dashboard/Taxpayer/Index.vue`; focused Inertia/component test and manual browser evidence if available. |

Avoid changing shared middleware/model serialization or unrelated route contracts unless later evidence shows a necessary dependency.

## 6. Independent acceptance criteria

1. **APP-009:** storage throw and false return, DB trigger failure after uploads, rollback of all partial row writes, cleanup of request-created paths, preservation of unrelated paths, successful paths/files, retry safety, safe cleanup-failure logging. Use the existing SQLite trigger scenario as baseline and preserve its raw evidence.
2. **APP-001:** first succeeds; second same-user is rejected; exactly one submitted record; different taxpayers work independently; rejected second upload leaves no orphan; historical duplicates are not deleted; MySQL concurrency design and runtime evidence are separately reported.
3. **APP-007:** use 10/100/500 owner records plus one other owner; max 15 returned on each page; correct metadata and navigation; no cross-owner rows; unused relation absent; original response-size comparison; no N+1 statement.
4. **APP-006:** page-specific consumed fields remain for Profile and TIN Create, unnecessary fields are absent, owner-scoping and other-taxpayer marker checks remain; before/after key and byte measurements use comparable fixtures.
5. **APP-013:** no-NID guidance prop renders visibly and offers a working profile navigation path; NID-present route still yields the TIN form; manual browser result is separately recorded.

## 7. Regression testing strategy

The six PHP files under `tests/Feature/Audit/` are validation characterization assets. Preserve their original source and raw Task 4.4 outputs as immutable baseline evidence. During the later approved implementation task, replace only assertions that encode defective behavior with corrected-behavior regression assertions in the corresponding test, or move immutable characterization logic into a clearly named archive/evidence artifact before changing the active test. Do not leave tests that require the old defect after the fix. Keep APP-010/APP-015 lifecycle characterization assertions active until separately approved lifecycle changes; keep APP-004 fail-closed behavior covered and do not change authorization contracts incidentally.

For each fix, run a focused corrected-behavior regression first, then the preserved original 31-test suite, then the complete active test suite. Record active suite numbers independently from the original baseline (31 tests, 43 assertions, four conditional skips, zero failures/errors/risky in the verified Task 4.2.1 run). Preserve ten Task 4.4 method results as separate evidence, not as a new suite baseline. Do not execute any of these tests in Task 4.5.

For approved test execution, reuse the verified Task 4.2.1 isolated two-process procedure and the successful Task 4.4 Windows adjustments: independent full-bootstrap configuration verification, then clean PHPUnit child with a no-Laravel-bootstrap PHPUnit guard; SQLite `:memory:`, blank DB_URL, synthetic key, task-local TEMP/TMP, array cache/session/mail, sync queue, isolated Laravel storage, unique nonexistent config-cache path. Keep raw command/output/exit status. Do not contact MySQL in Task 4.5. Any later MySQL concurrency validation requires a dedicated disposable database independently verified before use; no reset command against development DB.

## 8. Before/after measurement methodology

All values below are measured baselines from Task 4.4; targets are proposed. There are no after-fix values.

| Finding | Measured baseline | Proposed after measurements |
|---|---|---|
| APP-009 | Storage failure: 1 submitted row, 0 paths, 0 files. SQLite DB trigger after file writes: 1 submitted row, 0 paths, 3 files. Success: 1 submitted row, 3 paths/files. | For each failure point: rows/status/paths, attempted and surviving request-created objects, unrelated object preservation, exception/response class, compensation/log outcome. Success: redirect, submitted row and exact paths/files. |
| APP-001 | Same user sequential submission count 0→1→2; other taxpayer has 1. | Response class/status, submitted rows per taxpayer, generated constraint/lock outcome, storage object inventory on rejected duplicate. MySQL concurrency result only in an approved MySQL environment. |
| APP-007 | 10/100/500 rows all returned; 2 SELECTs each; payload 17,786 / 169,079 / 842,279 bytes; single-run times 180.795 / 76.374 / 230.164 ms (noisy). | Fixed same fixture sizes, page size/total/metadata, SQL SELECT count and query shapes, payload bytes, single and repeated request timings under same local conditions, owner-control count. No required SELECT-count reduction. |
| APP-006 | 34 keys / 15 Vue-referenced keys; 1,077 profile JSON bytes / 2,018 whole Inertia bytes; own/other marker check passed. | Per-page returned field count, profile JSON bytes, complete payload bytes, required-field assertions, owner markers. Separate TIN create measurement; baseline not measured there. |
| APP-013 | Server prop and components measured; browser rendering Not Measured. | Server prop/component test result and, if available, manual browser observation on synthetic users; otherwise browser remains Not Measured. |

Use the exact original fixture shape, serialization calculation, query listener reset point, runtime/database driver, and cache state for comparability. Record deviations and do not turn noisy single-run timings into claims of performance improvement. Query count is not presumed to decline for paginated listing.

## 9. Risks, migration, and rollback

- **APP-009:** Filesystem and SQL are separate systems. Compensation can itself fail, and process crashes can occur between write and DB commit. Use uniquely namespaced paths and safe failure reporting; production crash recovery is a separate need. Rollback is code revert; no schema change expected.
- **APP-001:** Legacy duplicate submitted rows can block a unique invariant migration. Preflight and present a report; no automatic deletion. Migration lock/downtime and database support must be checked. A rollback removes only added schema objects; it cannot undo duplicate user-visible submissions.
- **APP-007:** Inertia page props change from a collection to paginator shape; update server and Vue together. Preserve owner scope and action links, test page navigation and deterministic tie ordering. Rollback reverts both code files.
- **APP-006:** Omitting a field used indirectly for edit initialization/preview could break profile updates. Inspect every consumer independently and test filled/empty values before rollout. Rollback controller projection only.
- **APP-013:** Styling/accessibility/navigation regressions are possible; use existing app conventions and verify browser behavior where possible. Rollback the isolated Vue change.

For any migration, take normal deployment backup and verify rollback against the supported MySQL version using an isolated copy before release. No migration or MySQL access is authorized here.

## 10. Dependencies and deferred findings

Deferred findings are not silently addressed by this plan:

- **APP-004 – Authorization infrastructure:** Current `authorize()` calls fail closed for both owner and non-owner, and wrong-role routes are denied. No unauthorized access was demonstrated. Restoring Laravel 12 authorization traits/policies and defining ownership/status rules is a broad policy decision requiring separate scope and approval. Do not alter it while fixing the five selected findings.
- **APP-010 – GET-created draft:** Runtime confirmed one draft is created on first GET and repeated GET is count-idempotent. Whether GET should mutate state is a product decision; preserve current lifecycle during these fixes.
- **APP-015 – stale draft after submission:** Runtime confirmed separate draft remains after a new submitted row. Whether POST should consume/update a draft requires an explicit lifecycle/product contract. Do not fold draft reconciliation into APP-001 duplicate enforcement.
- **Other unresolved findings:** APP-002 seeded fixed credentials and APP-003 public disk exposure require deployment/operator facts; APP-005 missing Show/Edit pages needs product intent; APP-008 three saves is a separate optimization; APP-011 query redundancy needs measurement; APP-012 rollback migration behavior needs isolated MySQL validation; APP-014 undefined product links need product decision. Existing coverage gaps remain pending their own justified regression scope. No claims are upgraded or assigned new severities here.

Dependencies needing separate decisions/approval include legacy duplicate disposition before a unique index, production file cleanup/recovery policy if crash-level guarantees are required, APP-010/015 lifecycle behavior, and APP-004 authorization policy. APP-009 should precede APP-001 because the duplicate path must compensate rejected request uploads; APP-001 and APP-009 share the transaction boundary and need coordinated implementation/review.

## 11. Proposed Git sequence

First, prepare one **baseline audit documentation and validation evidence** commit (subject to explicit approval) that includes the reviewed Task 4 audit reports/register, original skill files/attribution, validation source/evidence/raw output, and this planning documentation as appropriate. Keep `public/build/manifest.json` out of that commit unless a separate investigation establishes it is an intentional source change; it is currently a pre-existing modified generated asset and must remain untouched/un-staged until the owner decides whether to revert, retain, or regenerate it in an explicitly approved frontend build. Do not mix generated assets into application fix commits.

After separate Task 5 approval, use one reviewable commit per independent fix, in this sequence:

1. `fix: ensure atomic TIN submission and compensate failed uploads`
2. `fix: prevent duplicate submitted TIN applications`
3. `perf: paginate taxpayer applications and remove unused eager loading`
4. `perf: minimize taxpayer profile response data`
5. `fix: display missing NID guidance on taxpayer dashboard`

Review each diff, tests, and evidence before the corresponding commit. No commit or push is made by Task 4.5. Preserve the `baseline-original` branch and do not rewrite history.

## 12. Required future approvals

This task’s approval authorizes Task 4.5 planning and documentation only. Before Task 5.1, obtain explicit approval to modify application/tests and perform the approved validation/regression work. If using a schema constraint, obtain approval for migration and legacy duplicate remediation policy. Obtain separate product decisions for APP-004, APP-010, and APP-015 if their behavior is to change. Any eventual commit/push needs explicit approval under the project workflow.

## 13. Limitations

- No tests, migrations, seeders, MySQL connections, or application fixes were run/performed for Task 4.5.
- MySQL concurrency behavior is a design expectation pending an isolated synchronized-worker experiment; SQLite is not proof.
- Storage crash recovery, delete semantics, and production object-store consistency are deployment-specific and unmeasured.
- APP-013 browser rendering remains unverified; browser environment availability is unknown for future implementation.
- Query count after pagination may remain the same because count queries can replace the relation query. No N+1 was observed or claimed.
- Before/after results do not exist yet. All future measurements must be reported as actual results or Not Measured.
- Skill materials include Laravel 13 / PHP 8.3+, React, and newer PHPUnit recommendations. Only version-neutral ideas were used; Laravel 12, PHP 8.2, Vue/Inertia, and PHPUnit 11 compatibility governs implementation. Original external skill files and attribution remain unchanged.

