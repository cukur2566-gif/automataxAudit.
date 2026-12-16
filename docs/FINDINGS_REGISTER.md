# Consolidated Findings Register

## 1. Executive summary

The five original reports contain **23 numbered findings**: Security 5, Performance 4, Database 4, Code Review 4, Testing 6. These IDs were enumerated directly from each report. Consolidation produces **15 unique application finding records**, **6 distinct test-coverage gaps**, and one separate test-environment issue. No Task 4.4 validation or application fix was performed.

- 10 application records are confirmed by source inspection. This does not mean they were reproduced at runtime.
- 4 application records need validation because deployment state, query behavior, or database contents are unknown.
- 1 application record is hardening. The authorization calls fail closed; no bypass is claimed.
- 6 records are testing coverage gaps, not application defects.
- PHPUnit handler diagnostics are a test-environment issue, not an application fix.

## 2. Compatibility and skill guidance

Project versions recorded in source evidence and the verified test run: Laravel 12.34.0, PHP 8.2.12, Inertia Laravel 2.0.10, Vue 3.5.22 / Inertia Vue adapter 1.3.0, PHPUnit 11.5.42. Security, database optimization, and testing skills target Laravel 13 and/or PHP 8.3+; security guidance also includes React. Only compatible, version-neutral guidance was applied. Vue/Inertia server prop review was adapted; React rules and newer APIs were not applied.

Relevant installed guidance reviewed:

- .agents/skills/laravel-owasp-security/SKILL.md; audit-candidate-gate, audit-verdicts-severity, audit-outside-repo-controls, sec-broken-access-control, sec-inertia-data-exposure.
- .agents/skills/laravel-performance-eager-loading/SKILL.md: load only necessary relations and columns; substantiate query claims.
- .agents/skills/laravel-database-optimization/SKILL.md; lock-short-transactions, lock-pessimistic-locking, data-avoid-unbounded, migrate-zero-downtime.
- .agents/skills/laravel-best-practices/SKILL.md; rules/routing.md, rules/validation.md, rules/error-handling.md.
- .agents/skills/laravel-testing/SKILL.md; rules/http-refresh-database.md, rules/fake-storage.md, rules/auth-acting-as.md. PHPUnit 11-compatible concepts only.

OWASP candidate gating, outside-repository uncertainty, bounded result sets, short persistence workflows, and test isolation were especially relevant. The original skill files and attribution remain unchanged.

## 3. Original findings inventory

This inventory preserves each original ID, rule, classification, severity, location, supporting evidence, and proposed solution. Evidence is static unless identified as test-run evidence. Paths are repository-relative.

| ID / report | Skill and rule | Original class / severity | Location | Evidence and proposed solution |
|---|---|---|---|---|
| SEC-001 / SECURITY_REPORT.md | OWASP: audit-candidate-gate, audit-verdicts-severity, sec-broken-access-control | Confirmed source-level / Medium | TinApplicationController.php:47-55,75,104-113; routes/web.php:40 | GET checks submitted state; POST store does not and creates submitted rows. Enforce the invariant at write and database boundaries, including concurrency. |
| SEC-002 / SECURITY_REPORT.md | OWASP: sec-authentication-rate-limiting, audit-outside-repo-controls | Needs Validation / none | DatabaseSeeder.php:18; UsersSeeder.php:14-36 | Default seeder creates role accounts with fixed source-controlled passwords. Production seeding, account status, and rotation are unknown. Verify through an authorized operator; do not attempt production login. |
| SEC-003 / SECURITY_REPORT.md | OWASP: audit-outside-repo-controls, sec-broken-access-control, file-upload checks | Needs Validation / none | ProfileController.php:55,64; TinApplicationController.php:97,115; filesystems.php:41-48 | Sensitive files use public disk. Actual web-root, proxy, or bucket exposure is unknown. Verify with synthetic staging files; public config alone is not proof of unauthorized access. |
| SEC-004 / SECURITY_REPORT.md | OWASP: audit-candidate-gate, audit-verdicts-severity | Hardening / none | Controller.php:5-8; TinApplicationController.php:136,148,165,215 | Base controller lacks authorize(); resource actions call it and fail closed by source trace. Restore a Laravel 12 authorization path with ownership policy; test owner/non-owner. No bypass claimed. |
| SEC-005 / SECURITY_REPORT.md | OWASP: sec-inertia-data-exposure, audit-candidate-gate (Inertia/Vue adapted) | Hardening / none | ProfileController.php:21; TinApplicationController.php:65; TaxpayerProfile.php:8 onward | Full own-profile models are Inertia props and include identity/address/KYC/path fields. Routes and lookup are owner-scoped. Minimize page props and inspect synthetic responses; no cross-user path shown. |
| PERF-001 / PERFORMANCE_REPORT.md | Performance skill; database data-avoid-unbounded, query-select-columns | Confirmed source-level / Medium | TinApplicationController.php:20-29; Vue TIN Index.vue:6-9,102-194; TinApplication.php:50-53 | User-scoped query uses unused with(taxpayerProfile) and unbounded get(); Vue renders all rows. Bound/paginate, remove unused relation, select required fields. No N+1 claim. |
| PERF-002 / PERFORMANCE_REPORT.md | Database eloquent-query-builder-hot-paths; performance query-efficiency principles | Confirmed source-level / Low | TinApplicationController.php:104-126; TinApplication.php:55-58 | Normal submit calls save three times to create row, assign number, then persist fields/paths. Measure SQL first; reduce writes only while preserving ID/number/upload behavior. |
| PERF-003 / PERFORMANCE_REPORT.md | Performance skill: necessary columns; database query-select-columns | Confirmed source-level / Low | ProfileController.php:16-23; TinApplicationController.php:57-69; profile migration 2025_10_20_002839_create_taxpayer_profiles_table.php:9-56; Vue Profile.vue:8-33 and Create.vue:8-12,66-89 | Full profile models passed while pages consume subsets. Use page projection; preserve consumed fields and measure payload. Overlaps SEC-005. |
| PERF-004 / PERFORMANCE_REPORT.md | Performance skill: avoid unnecessary queries; database eloquent-query-builder-hot-paths | Needs Validation / none | TinApplicationController.php:36-69; User.php:78-79; TinApplication.php:50-53 | create() reads profile, checks submitted state, firstOrCreate draft, then loads draft profile though Vue uses separate profile prop. Trace SQL for new/existing draft and remove only proven redundant retrieval. |
| DB-001 / DATABASE_REPORT.md | Database optimization: lock-pessimistic-locking, lock-short-transactions, uniqueness/integrity | Confirmed source-level / Medium | TinApplicationController.php:47-54,75-113; migration 2025_10_22_061333_create_tin_applications_table.php:14-21,52-53 | No write-boundary check or one-submitted-per-user constraint. Concurrent requests may duplicate. Design lifecycle-compatible enforcement; validate concurrency on isolated MySQL. |
| DB-002 / DATABASE_REPORT.md | Database optimization: lock-short-transactions and transaction/integrity review | Confirmed source-level / Medium | TinApplicationController.php:104-126 | Row is saved before files; write outcomes are unchecked and no compensation is present. Failure may leave incomplete row/orphan file. Define consistency/retry policy and inject synthetic failures. |
| DB-003 / DATABASE_REPORT.md | Database optimization: integrity/query usage; GET route/write-path review | Confirmed source-level / Low | routes/web.php:39-44; TinApplicationController.php:36-69 | GET create uses firstOrCreate, persisting draft. Make draft creation explicit/idempotent and validate repeated/concurrent behavior. |
| DB-004 / DATABASE_REPORT.md | Database optimization: migration correctness, migrate-zero-downtime | Needs Validation / none | database/migrations/2025_10_22_061333_create_tin_applications_table.php:20; database/migrations/2025_10_22_063448_make_application_number_nullable_in_tin_applications_table.php:14-26; app/Http/Controllers/Taxpayer/TinApplicationController.php:110-113 | Rollback makes nullable number non-null without backfill. Null-row state and engine behavior unknown. Test up/down on isolated MySQL with controlled rows. |
| CODE-001 / CODE_REVIEW_REPORT.md | Best practices: rules/routing.md, rules/architecture.md | Confirmed source-level / Medium | Controller.php:5-8; TinApplicationController.php:134-140,146-157; Index.vue:150-164; TIN page directory | Two blockers: authorize() unavailable (SEC-004) and Show/Edit Vue components absent. Separate authorization acceptance from page/component contract. |
| CODE-002 / CODE_REVIEW_REPORT.md | Best practices: rules/error-handling.md, rules/routing.md | Confirmed source-level / Low | TinApplicationController.php:36-45; Dashboard/Taxpayer/Index.vue:6,26-42 | Missing-NID branch passes error prop that dashboard does not consume. Display guidance and verify Inertia/visible output with synthetic state. |
| CODE-003 / CODE_REVIEW_REPORT.md | Best practices: rules/routing.md, rules/style.md | Confirmed source-level / Low | Dashboard/Taxpayer/Index.vue:44-48,89-105; Footer.vue:67-72; routes/web.php:20-45; routes/api.php:1-16 | Support/payments/receipts links lack route definitions. Route mismatch is source-confirmed; feature intent may be prototype. Implement or remove/label after product decision. |
| CODE-004 / CODE_REVIEW_REPORT.md | Best practices: rules/validation.md, rules/architecture.md; DB integrity guidance | Confirmed source-level / Low | TinApplicationController.php:57-63,75-76,104-126 | GET creates draft; store creates separate submitted model and does not reconcile. Verify rows around synthetic GET+POST and define coherent lifecycle/retry behavior. |
| TEST-001 / TESTING_REPORT.md | Testing: http-test-structure, http-assert-response, db-assert-has, db-assert-missing | Confirmed coverage gap / report priority Medium | tests/Feature/*, tests/Unit/ExampleTest.php:12-15; routes/web.php:27-45 | No taxpayer/TIN tests among 31 declarations. Add PHPUnit feature coverage for profile/TIN routes and persistence. |
| TEST-002 / TESTING_REPORT.md | Testing: auth-acting-as, http-assert-response, http-test-structure | Confirmed coverage gap / report priority High | tests/Feature/*; routes/web.php:27-45; TinApplicationController.php:134-155,163-165,213-215; RoleMiddleware.php:15-29 | No guest/wrong-role/owner/non-owner/document access tests. Add synthetic actors and assert responses/state; this gap is not evidence of bypass. |
| TEST-003 / TESTING_REPORT.md | Testing: http-assert-response, Inertia-adapted assertions, http-test-structure | Confirmed coverage gap / report priority Medium | ProfileController.php:14-76; TinApplicationController.php:36-85,134-155; Vue TIN page directory | No taxpayer validation, NID branch, or Inertia contract assertions. Cover valid/invalid input and exact component/props. |
| TEST-004 / TESTING_REPORT.md | Testing: fake-storage, db-assert-has, db-assert-missing, http-test-structure | Confirmed coverage gap / report priority Medium | tests/Feature/*; ProfileController.php:56-76; TinApplicationController.php:85-126 | No storage fake/upload tests. Add success/invalid uploads and injected failures asserting rows, paths, and fake-disk contents. Not another vulnerability. |
| TEST-005 / TESTING_REPORT.md | Testing: http-refresh-database, factory-relationships, db-assert-has, db-assert-missing | Confirmed coverage gap / report priority High | tests/Feature/*; app/Http/Controllers/Taxpayer/TinApplicationController.php:47-63,75-128; database/migrations/2025_10_22_061333_create_tin_applications_table.php:14-53 | No TIN draft/repeat/concurrent/persistence tests. Add sequential tests; MySQL required for concurrency guarantees. |
| TEST-006 / TESTING_REPORT.md | Testing: http-assert-response, Inertia-adapted assertions, http-test-structure | Confirmed coverage gap / report priority Low | TinApplicationController.php:17-33; ProfileController.php:21-24; Index.vue; routes/web.php:27-45 | No pagination/query/payload/navigation assertions. Add bounded-list and payload/route contracts; record query count only for a defined comparable fixture. |

## 4. Consolidated findings register

“Confirmed by source inspection” records source-supported behavior, not runtime reproduction. Severity is retained only on those application findings, using original source-report severity after duplicate removal. Needs-validation and hardening entries have no severity. Testing severities are coverage priority only.

| ID | Title / classification | Original IDs | Evidence and location | Impact / proposed disposition |
|---|---|---|---|---|
| APP-001 | Repeat TIN submission invariant absent — Confirmed by source inspection; Medium | SEC-001, DB-001 | TinApplicationController.php:47-55,75,104-113; migration:20-21,52-53. GET checks; POST does not; no lifecycle-safe unique constraint. | Duplicate rows including concurrent submissions. Enforce at write/database boundary; validate sequentially and on MySQL concurrency. |
| APP-002 | Seeded fixed credentials may be active — Needs validation; no severity | SEC-002 | DatabaseSeeder.php:18; UsersSeeder.php:14-36. Production use/status/rotation unknown. | Conditional privileged access. Authorized deployment/account inspection only; no production login. |
| APP-003 | KYC/document public exposure — Needs validation; no severity | SEC-003 | ProfileController.php:64; TinApplicationController.php:115; filesystems.php:41-48. Public disk configured, deployment access unknown. | Sensitive retrieval only if deployment exposes paths. Check links, ACL, proxy using synthetic staging files. |
| APP-004 | Authorization infrastructure unavailable — Hardening; no severity | SEC-004; auth portion of CODE-001 | Controller.php:5-8; TinApplicationController.php:136,148,165,215. Calls fail closed by source trace. | Resource operations may error; no access bypass shown. Add/verify Laravel 12 ownership authorization. |
| APP-005 | Show/Edit components absent — Confirmed by source inspection; Medium | Page-contract portion of CODE-001 | TinApplicationController.php:138-140,155-157; Index.vue:150-164; directory contains Create.vue and Index.vue only. | Advertised page contract cannot resolve. Implement intended pages or remove unsupported links; distinct from authorization. |
| APP-006 | Full profile props exceed page projection — Confirmed source inefficiency; Low; privacy impact is hardening only | PERF-003, SEC-005 | ProfileController.php:21-23; TinApplicationController.php:65-69; TaxpayerProfile.php:9-15; Vue consumers. | Unused fields are serialized; props are owner-scoped. Use explicit projections and verify required props/payload. No cross-user disclosure shown. |
| APP-007 | TIN listing is unbounded and loads unused profile — Confirmed by source inspection; Medium | PERF-001 | TinApplicationController.php:18-29; Vue Index renders rows and does not use taxpayer_profile. | Work/payload/rendering grow with history. Bound/paginate, remove relation, select needed fields; measure comparable fixtures. Not N+1. |
| APP-008 | Submission performs three sequential saves — Confirmed by source inspection; Low | PERF-002 | TinApplicationController.php:104-126; TinApplication.php:55-58. | Extra writes/latency. Trace SQL; reduce only preserving ID/number/file semantics. Distinct from partial-state integrity. |
| APP-009 | Submission DB/files lack compensation — Confirmed by source inspection; Medium | DB-002 | TinApplicationController.php:104-126; row saved before files; no checked outcome/compensation. | Partial failure may leave incomplete row/orphan file. Define consistency/retry semantics and inject failures. |
| APP-010 | GET create persists a draft — Confirmed by source inspection; Low | DB-003 | routes/web.php:39-44; TinApplicationController.php:36-69. GET uses firstOrCreate. | Read request creates persistent state. Validate repeated GET and move draft creation to an explicit write if product intent agrees. |
| APP-011 | Create flow may load redundant profile relation — Needs validation; no severity | PERF-004 | TinApplicationController.php:36-69; Create.vue consumes separate profile prop. | Possible extra query. Trace existing/new draft cases; remove only proven unused retrieval. |
| APP-012 | Nullable-number rollback may fail — Needs validation; no severity | DB-004 | database/migrations/2025_10_22_061333_create_tin_applications_table.php:20; database/migrations/2025_10_22_063448_make_application_number_nullable_in_tin_applications_table.php:14-26; TinApplicationController.php:110-113. | Rollback depends on null rows/engine. Test controlled migration on isolated MySQL. |
| APP-013 | Missing-NID explanation is not displayed — Confirmed by source inspection; Low | CODE-002 | TinApplicationController.php:36-45; Dashboard/Taxpayer/Index.vue:6,26-42. | Taxpayer may not learn why form was withheld. Display guidance; test synthetic profiles with/without NID. |
| APP-014 | Product links point to undefined routes — Confirmed route mismatch; Low, product intent qualified | CODE-003 | Dashboard/Taxpayer/Index.vue:44-48,89-105; Footer.vue:67-72; routes/web.php:20-45; routes/api.php:1-16. | Support/payments/receipts destinations absent. Decide product intent, implement or remove/label. |
| APP-015 | Successful submission leaves a separate draft — Confirmed by source inspection; Low | CODE-004 | TinApplicationController.php:57-63,75-76,104-126. Store creates a new submitted model without reconciling an existing draft. | A draft may remain alongside the submitted row. Validate this transition independently and define how submission consumes/updates the intended draft. |

Six testing gaps remain separate as GAP-001 through GAP-006, mapping one-to-one to TEST-001 through TEST-006. They do not increase application defect totals.

| Gap ID | Original ID | Coverage-only scope |
|---|---|---|
| GAP-001 | TEST-001 | Taxpayer profile and TIN workflow feature tests. |
| GAP-002 | TEST-002 | Role, ownership, policy, and document-access tests. |
| GAP-003 | TEST-003 | Profile validation, NID prerequisite, and Inertia component/prop contracts. |
| GAP-004 | TEST-004 | Upload success/failure, DB/storage consistency, and file-access assertions. |
| GAP-005 | TEST-005 | Draft lifecycle, duplicate/concurrent submission, and persistence invariants. |
| GAP-006 | TEST-006 | Listing bounds, payload/serialization, and navigation contracts. |

| ENV-001 | Task 4.2.1 PHPUnit handler tracking interacts with the extra bootstrapped Laravel guard — Test environment issue | Not an original numbered application finding | docs/evidence/risky-tests-investigation.md; risky-tests-diagnostic-output.txt; baseline-phpunit-output-verified.txt | Procedure A’s app-booting guard reproduced risky handler removals; Procedure B’s separate full-bootstrap verifier and no-Laravel-bootstrap PHPUnit guard retained SQLite :memory: and yielded zero risky reports. Use Procedure B for future approved tests. |

## 5. Original-to-consolidated ID mapping

| Original ID | Destination | Treatment |
|---|---|---|
| SEC-001 | APP-001 | Merge with DB-001: same one-submitted-application invariant. |
| SEC-002 | APP-002 | Retain; deployment/account facts unknown. |
| SEC-003 | APP-003 | Retain conditionally; public disk alone does not prove exposure. |
| SEC-004 | APP-004 | Retain as fail-closed hardening; not a bypass. |
| SEC-005 | APP-006 | Merge with PERF-003; one projection change; security aspect remains hardening. |
| PERF-001 | APP-007 | Retain unbounded list/unused relation; no N+1 claim. |
| PERF-002 | APP-008 | Retain write-count outcome, separate from integrity. |
| PERF-003 | APP-006 | Merge with SEC-005. |
| PERF-004 | APP-011 | Retain as query hypothesis needing trace. |
| DB-001 | APP-001 | Merge with SEC-001. |
| DB-002 | APP-009 | Retain partial database/filesystem state issue. |
| DB-003 | APP-010 | Retain GET-side-effect finding. Related to CODE-004 but independently reproducible and fixable. |
| DB-004 | APP-012 | Retain as state/engine-dependent. |
| CODE-001 | APP-004 and APP-005 | Split by remediation boundary: authorization infrastructure vs absent pages; no extra authorization count. |
| CODE-002 | APP-013 | Retain. |
| CODE-003 | APP-014 | Retain, product intent qualified. |
| CODE-004 | APP-015 | Retain stale-draft-after-submit outcome separately from GET persistence; related lifecycle, distinct behavior. |
| TEST-001 | GAP-001 | Retain application-domain test gap only. |
| TEST-002 | GAP-002 | Retain authorization/document coverage gap, not bypass. |
| TEST-003 | GAP-003 | Retain validation/Inertia contract gap. |
| TEST-004 | GAP-004 | Retain upload/consistency test gap, not vulnerability. |
| TEST-005 | GAP-005 | Retain lifecycle/duplicate/concurrency test gap. |
| TEST-006 | GAP-006 | Retain list/payload/navigation assertion gap. |

## 6. Classification and severity reconciliation

Original totals: Security 5 (one confirmed Medium, two Needs Validation, two Hardening); Performance 4 (three source-confirmed: one Medium, two Low; one Needs Validation); Database 4 (three source-confirmed: two Medium, one Low; one Needs Validation); Code Review 4 (one Medium, three Low); Testing 6 (two High, three Medium, one Low coverage priority). Total 23.

Original application findings contain 11 source-confirmed labels (Medium 5, Low 6), four Needs Validation, and two Hardening. Merge only SEC-001/DB-001 (one duplicate Medium): **10 unique source-confirmed app findings, Medium 4 and Low 6**. DB-003 and CODE-004 remain separate: GET persistence and stale-draft-after-submit have distinct baseline behavior and can require different changes, even though they share the broader draft lifecycle. SEC-005 merges into PERF-003, which remains the source-confirmed performance consequence; the privacy claim adds no severity. The 6 testing report priorities are excluded from application vulnerability severity totals. No severity is assigned to APP-002, APP-003, APP-004, APP-011, APP-012.

The individual report summaries are internally consistent with their own listed entries. Aggregate inflation arises from overlapping IDs and mixing coverage priority with application severity. Original reports/evidence remain unchanged.

## 7. Duplicates, false positives, rejected items, and conditional risks

| Item | Decision and rationale |
|---|---|
| SEC-001 / DB-001 | Merge APP-001: same per-user submission invariant; DB adds concurrency/schema perspective. |
| SEC-004 / CODE-001 authorization | Merge APP-004: same missing authorize() capability, fail-closed; no bypass. |
| CODE-001 authorization / missing pages | Keep APP-004 and APP-005 distinct: different blockers and acceptance assertions. |
| SEC-005 / PERF-003 | Merge APP-006: one profile projection root; privacy stays hardening because props are owner-scoped. |
| DB-003 / CODE-004 | Keep APP-010 and APP-015 separate. GET persistence and leftover draft after a later submit are independent outcomes; fixing the GET side effect alone does not reconcile existing drafts. |
| DB-002 / PERF-002 | Keep APP-009 and APP-008 distinct: partial-state integrity versus persistence count. |
| SEC-003 public disk | Conditional APP-003; web/bucket/proxy exposure unknown, no unauthorized request made. |
| SEC-002 seed credentials | Conditional APP-002; production seeding/status/rotation unknown. |
| DB-004 rollback | Needs validation; null-row state and MySQL behavior unknown. |
| PERF-004 relation load | Needs validation; SQL query not traced. |
| Duplicate application number | False positive: unique application_number and ID-based generator address duplicate non-null numbers, not duplicate submissions. |
| All foreign keys missing | False positive: key ownership constraints exist; address/session orphan impact not established. |
| Every index suspect / standalone duplicate index | False positive/rejected: existing composite index has a relevant predicate; no EXPLAIN evidence for another index or runtime duplicate cost. |
| Missing inverse relation | Rejected: no concrete issue; relationships used by source exist. |
| N+1 list claim | False positive: one unused batched eager load, no repeated per-row lazy relation access found. |
| All get() calls or all dashboards need pagination | False positive: only application history is identified as unbounded. |
| Caching recommendation | Rejected: no measured expensive stable read or invalidation design. |
| Mandatory service/repository/FormRequest refactor | Rejected: convention alone is not a defect; keep changes targeted. |
| Apply link broken | Not confirmed/rejected as worded: named create route exists; APP-013 is the missing-NID message path. |
| Support/payment/receipt functionality | Route mismatch confirmed; product intent is unresolved. |
| All tests lack isolation | False positive: phpunit.xml declares SQLite :memory: and Tasks 4.2/4.2.1 verified launch isolation. |
| ExampleTest pollutes DB | Rejected: GET / example has no domain DB write. |
| ProfileInformationTest covers taxpayer data | False positive: covers User name/email only. |
| SQLite proves MySQL concurrency | Rejected: SQLite does not establish MySQL lock/unique-index behavior. |
| Mass-assignable role/status fields | No finding: fillability alone does not prove attacker-controlled sensitive writes; reviewed paths set these server-side. |
| Inertia model means unauthorized disclosure | Not confirmed; hardening only. Own profile is scoped; no cross-user path established. |
| ENV-001 PHPUnit risky handler reports | Test environment issue. App-booting guard produced warnings; separate full bootstrap verifier plus clean child removed them with SQLite :memory: preserved. Excluded from application fixes. |

## 8. Independent validation candidates for Task 4.4

This table records the candidate plan as it stood before Task 4.4 began. Actual outcomes from the completed validation supersede the provisional status for the eight selected IDs in Section 13. “Independent fix” means the behavior can have a narrow separate acceptance assertion.

| Candidate / IDs | Class / priority | Evidence, expected vs suspected behavior | Baseline reproduction and proposed regression assertion | Environment / MySQL / dependencies / independent? |
|---|---|---|---|---|
| APP-001 duplicate submission (SEC-001, DB-001; GAP-005) | Source-confirmed; Medium, high priority | Expected: at most one submitted application/user. Suspected: store permits another; no DB invariant. | Baseline: two valid synthetic same-user submissions, inspect responses/count; then race requests. Regression: one submitted row and deterministic duplicate response; different users both succeed. | Verified isolated SQLite for sequential case; isolated MySQL required for concurrent guarantee. Depends on product rule and APP-010/APP-015 lifecycle. Yes. |
| APP-004 authorization/ownership (SEC-004, CODE-001; GAP-002) | Hardening; no severity | Expected: owner follows policy, other owner denied. Source: authorize() unavailable; calls fail closed, no bypass. | Baseline guest/owner/non-owner/wrong-role requests for show/edit/update/delete; capture response/state. Regression owner allowed only intended action, non-owner denied, no state mutation on denial. | Verified isolated SQLite, synthetic actors. MySQL no. Depends on product policy; coordinate APP-005. Yes. |
| APP-003 document access (SEC-003; GAP-002/004) | Needs validation; no severity, conditional | Expected guest/non-owner denied. Source has public disk but deployment ACL/link unknown. | Synthetic upload in authorized staging; inspect ACL and request as guest/owner/other. Regression only intended actor retrieves content. | Isolated staging and fake/synthetic file; DB can be SQLite. MySQL no. Deployment config dependency. Yes if exposure confirmed. |
| APP-009 DB/file consistency (DB-002; GAP-004) | Source-confirmed; Medium | Expected defined retryable/clean state after failure. Source saves row before unchecked file writes. | Fail each upload and DB stage; record row/status/path and fake-disk inventory. Regression each injected failure follows approved cleanup/retry invariant; success persists expected paths. | SQLite plus fake/failing storage; synthetic files. MySQL no for basic injection. Depends on consistency policy. Yes. |
| APP-007 unbounded list (PERF-001; GAP-006) | Source-confirmed; Medium | Expected bounded page/required data. Source get() has no limit and loads unused profile. | Vary synthetic row count; capture SQL, Inertia bytes, time/memory, rendered rows. Regression explicit page boundary/metadata, no unused relation payload, comparable query contract. | SQLite for functional contract; MySQL useful for production plan, not necessary for pagination behavior. Yes. |
| APP-005 missing pages (CODE-001; GAP-003) | Source-confirmed; Medium | Expected retained View/Edit link resolves. Source renders absent components. | Owner request and record current component resolution; inspect links. Regression intended page resolves or unsupported controls/routes are removed; authorization asserted separately. | Isolated SQLite synthetic record. MySQL no. Product intent and APP-004 dependency. Yes. |
| APP-010 GET draft creation (DB-003; GAP-005) | Source-confirmed; Low | Expected GET read-only. Source GET persists draft. | Count rows before/after GET and repeat GET. Regression GET does not write; explicit draft creation has defined idempotency. | SQLite sequential; isolated MySQL for concurrent draft creation/number race. Related to APP-015 and APP-001. Yes. |
| APP-015 stale draft (CODE-004; GAP-005) | Source-confirmed; Low | Expected submit transitions/consumes intended draft. Source store creates a separate submitted model. | Create draft, submit, inspect rows by user/status. Regression only intended lifecycle state remains and retry/failure behavior is defined. | SQLite sequential; isolated MySQL for concurrent submit. Related to APP-010, APP-001, APP-009. Yes. |
| APP-013 NID feedback (CODE-002; GAP-003) | Source-confirmed; Low | Expected actionable missing-NID guidance; source sends unconsumed prop. | Synthetic profile with/without NID; inspect Inertia and visible output. Regression missing branch displays guidance and valid branch reaches Create. | Isolated SQLite. MySQL no. Yes. |
| APP-014 undefined product links (CODE-003; GAP-006) | Source-confirmed mismatch; Low, intent-qualified | Expected retained links resolve. Source route files lack paths. | Route inventory/local request and product-intent decision. Regression links resolve with role controls or are removed/labelled. | Route checks; no DB. MySQL no. Product intent dependency. Yes. |
| APP-006 profile prop minimization (SEC-005, PERF-003; GAP-006) | Source-confirmed payload inefficiency; Low; privacy hardening | Expected required page fields only. Source sends full own-profile model. | Synthetic marker fields, capture Inertia props/bytes and Vue consumers. Regression required fields remain and unrelated fields absent. | Isolated SQLite. MySQL no. Yes as projection change; not proven disclosure. |

APP-002, APP-011 and APP-012 remain additional candidates only if deployment/account, query-trace, or migration-state evidence can be safely obtained.

## 9. Proposed validation matrix

| ID | Baseline | Regression acceptance | Environment | MySQL-specific? |
|---|---|---|---|---|
| APP-001 | Two sequential submissions, then concurrent same-user requests | One submitted row; duplicate response; different users unaffected | SQLite sequential; disposable MySQL concurrency | Yes, concurrency |
| APP-004 | Guest/owner/non-owner/wrong-role resource actions | Intended owner access; denied actions do not mutate | Verified isolated test DB | No |
| APP-003 | Synthetic upload, guest/non-owner access, inspect serving ACL | Unauthorized retrieval denied | Synthetic isolated staging | No |
| APP-009 | Fail each file and DB operation | Defined row/file compensation or retry state | SQLite + fake/failing storage | No for basic failure test |
| APP-007 | Vary synthetic list cardinality and capture query/payload/rendering | Bounded page; required payload only | Repeatable isolated dataset | No; MySQL plan optional |
| APP-005 | Owner show/edit page request | Intended component resolves or unsupported control removed | Isolated synthetic record | No |
| APP-010 | GET/repeated GET row state | GET has no persistent effect; explicit draft write is idempotent | SQLite sequential; MySQL for races | Yes for concurrency |
| APP-015 | Draft then POST row state | Submission consumes/updates intended draft; retry state defined | SQLite sequential; MySQL for races | Yes for concurrency |
| APP-013 | Profiles with/without NID | Visible guidance; valid profile reaches create | Isolated synthetic profile | No |
| APP-014 | Compare UI links to route map | Every retained link resolves or is removed | Route checks | No |
| APP-006 | Capture synthetic Inertia props | Required fields only; unrelated fields absent | Isolated synthetic profile | No |
| APP-012 | Up/down with controlled null counts | Actual rollback behavior and safe policy documented | Disposable MySQL | Yes |

## 10. Verified testing baseline

Values were checked against docs/evidence/baseline-test-results.md, baseline-phpunit-output.txt, risky-tests-investigation.md, risky-tests-diagnostic-output.txt, and baseline-phpunit-output-verified.txt.

| Metric | Original guarded | Verified safe launch |
|---|---:|---:|
| Tests | 31 | 31 |
| Assertions | 43 | 43 |
| Failures | 0 | 0 |
| Errors | 0 | 0 |
| Risky | 30 | 0 |
| Skipped | 4 | 4 |
| Time | 2.639 s | 6.091 s |
| Peak memory | 52 MB | 52 MB |
| Exit code | 0 | 0 |

Coverage, query counts, and request performance remain **Not Measured**. The 3.452-second test-run difference is not an application performance comparison: launch conditions/processes differ and no comparable request benchmark exists.

Future testing, after its applicable approval, should use the Task 4.2.1 procedure: separate full Laravel bootstrap verifier, clean PHPUnit child with fail-closed no-Laravel-bootstrap guard, no inherited DB credentials, empty DB_URL, explicit SQLite :memory:, unique nonexistent config-cache path, and temporary synthetic .env.testing. Stop if any guard fails. MySQL-specific work needs a separate disposable database and target verification.

## 11. Limitations

- The original reports and classifications remain source-level history. Task 4.4 runtime outcomes for selected candidates are recorded in Section 13 and `docs/VALIDATION_REPORT.md`.
- Deployment accounts/storage ACLs, actual file access, live rows/nulls, query plans/counts, payload sizes, and production volumes are unknown.
- Task 4.4 added isolated characterization tests only; no application fix or existing-test modification was made. Product decisions remain for draft/submission lifecycle, page availability, and planned navigation.
- Source confirmation does not establish impact magnitude beyond the specific runtime measurements and synthetic cases recorded in Section 13.
- Newer-version skill recommendations were filtered for Laravel 12/PHP 8.2/Vue/Inertia/PHPUnit 11.
- Testing priorities are coverage gaps, not application vulnerability severities.
- No MySQL connection, migration, benchmark, request, or destructive database operation was performed for Task 4.3.

## 12. Next steps

Task 4.3 consolidation and approved Task 4.4 practical validation are complete. Task 4.5 or application fixes require separate explicit approval. Do not treat the characterization tests as regression tests until corrected behavior is approved and implemented.

## 13. Task 4.4 actual validation outcomes

Task 4.4 used the verified Task 4.2.1 two-process isolation procedure. The separate full-bootstrap verifier and clean no-Laravel-bootstrap PHPUnit guard passed with SQLite `:memory:`, empty `DB_URL`, synthetic key, task-local `TEMP`/`TMP`, array cache/session/mail, sync queue, isolated storage, and unique nonexistent config-cache path. No development MySQL connection was made. See `docs/VALIDATION_REPORT.md` for exact procedure and limitations.

Eight selected findings were investigated with synthetic isolated data. The final evidence-bearing set contains **10 distinct individually executed characterization methods, 90 assertions, 0 failures, 0 errors, 0 risky, 0 skipped, and exit code 0 for each invocation**. The original verified baseline (31 tests / 43 assertions) remains unchanged and separate.

| ID | Runtime validation status | Actual observation / negative control | Evidence | Validation severity |
|---|---|---|---|---|
| APP-001 | **Confirmed** | Two sequential valid same-taxpayer submissions both returned 302; rows 0→1→2, both submitted. Separate taxpayer control returned 302 and created one row. Sequential SQLite only; no concurrency inference. | `docs/evidence/validation/runs/20261214-162341/APP-001-duplicate-submission.json` and individual PHPUnit output. | Medium (source-level severity retained) |
| APP-004 | **Partially confirmed; fail-closed** | `authorize()` unavailable. Owner and non-owner show/edit/update/delete each threw the same undefined-method Error before access checks. Guest actions returned 302 and wrong-role actions returned 403 for all four routes; no state changed. No bypass demonstrated. | `docs/evidence/validation/runs/20261215-134826/APP-004-authorization-infrastructure.json` and individual PHPUnit output/exit file. | None; original Hardening class retained |
| APP-009 | **Confirmed** | Storage failure: submitted row remains with null paths and no files. Actual SQLite trigger write failure after three fake-disk writes: submitted row remains with null paths and 3 orphan files. Successful control returned 302 with 3 paths and 3 files. | `docs/evidence/validation/runs/20261214-162341/APP-009-storage-failure.json`, `APP-009-success-control.json`; actual trigger failure `docs/evidence/validation/runs/20261214-162951/APP-009-database-failure.json`, plus individual PHPUnit outputs. | Medium (source-level severity retained) |
| APP-007 | **Confirmed** | At 10/100/500 available owner rows, all 10/100/500 were returned; other taxpayer excluded. Two SELECTs at each size (applications + one batched profile query); unused `taxpayer_profile` serialized. Not N+1. Payload 17,786 / 169,079 / 842,279 bytes. | `docs/evidence/validation/runs/20261214-162709/APP-007-listing-measurements.json` and individual PHPUnit output. | Medium (source-level severity retained) |
| APP-010 | **Product decision required** | First GET returned 200/Create and count 0→1 with a `draft`; repeated GET returned 200 and count stayed 1. Whether first GET should write is not determined by runtime evidence. | `docs/evidence/validation/runs/20261214-162709/APP-010-get-creates-draft.json` and individual PHPUnit output. | None |
| APP-015 | **Partially confirmed** | Existing draft id 1 remained `draft`; valid POST returned 302 and created distinct submitted id 2, count 1→2. Product lifecycle contract determines whether this is stale state. Distinct from APP-001 and APP-010. | `docs/evidence/validation/runs/20261214-162341/APP-015-stale-draft-after-submit.json` and individual PHPUnit output. | None for validation; prior source-level rating retained as history |
| APP-013 | **Confirmed at server/Vue contract; no browser verification** | Missing-NID route returned 200 with `Dashboard/Taxpayer/Index` and `error` prop; Vue statically declares only `user` and does not render `error`. Valid-NID control returned 200/Create. Browser visibility was not tested. | `docs/evidence/validation/runs/20261214-162709/APP-013-missing-nid-feedback.json` and individual PHPUnit output. | Low (source-level severity retained) |
| APP-006 | **Confirmed; owner-scoped** | Inertia profile had 34 keys; Vue used 15; 19 unused. Profile JSON 1,077 bytes, full payload 2,018 bytes. Owner marker present and other taxpayer marker absent. No cross-user disclosure shown. | `docs/evidence/validation/runs/20261214-162709/APP-006-profile-serialization.json` and individual PHPUnit output. | Low for over-serialization; privacy remains Hardening |

Candidate totals: 8 investigated; 5 confirmed; 2 partially confirmed (APP-004, APP-015); 1 product decision required (APP-010); 0 false positives. The five confirmed outcomes APP-001/006/007/009/013 have independent acceptance criteria. APP-004 was not counted as an authorization vulnerability; APP-015 was not counted toward the minimum while lifecycle intent remains open.

### Task 4.4 measurements and evidence handling

- APP-007 request durations were single-run observations of 180.795 ms, 76.374 ms, and 230.164 ms for 10, 100, and 500 rows. They are noisy/non-monotonic and **Not Measured as a reliable benchmark**. Request memory is **Not Measured**. The exact repeat procedure is in `docs/VALIDATION_REPORT.md` and `ApplicationListingValidationTest.php`.
- APP-001 concurrency safety and all MySQL-specific behavior: **Not Measured**; no MySQL connection or concurrent request was made.
- APP-013 browser-visible rendering: **Not Measured**; only runtime server props and static Vue rendering references were examined.
- Early run outputs under `docs/evidence/validation/runs/` include setup errors (missing GD, then temp/view-path setup, then Inertia asset-version header) and are preserved but excluded from application results. An earlier APP-009 Eloquent-event experiment is superseded; the confirmed DB failure evidence is the later SQLite trigger test.
- Temporary `.env.testing`, guards, storage, and cache path were removed. Original `.env` was not changed. No baseline file was overwritten.

## Task 5.1 remediation update — APP-009

APP-009 remains **Confirmed, Medium** as the historical finding classification. Task 5.1 implements staging-first uploads, a database-only transaction, request-scoped compensation, and conservative handling of transaction outcomes. Review correction 5.1.1 only treats callback failures as rolled back when Laravel restored both the entry transaction level and PDO transaction state; commit-stage exceptions remain unknown and retain uploads. A deletion failure can still leave an object and requires operational reconciliation; process-crash recovery and actual MySQL commit ambiguity are not measured. The implementation was committed as `e086ffa`.

Evidence: `docs/evidence/improvements/APP-009/implementation.md`, `before-after.md`, `regression-results.md`, `final-review.md`, and raw/structured runs under `docs/evidence/improvements/APP-009/runs/`. Historical baseline evidence and the original characterization source in commit `88e7c03` remain unchanged. No other finding was implemented.

## Task 5.2.1 remediation update — APP-007

APP-007 remains **Confirmed, Medium** as historically classified. The owner-scoped index now paginates at 15, selects only page fields, orders by `created_at DESC, id DESC`, removes the unused profile eager load, and preserves owner-wide `hasSubmitted`. Focused isolated verification passed (1 test, 35 assertions; zero failures/errors/risky/skipped; exit 0). Before/after payload bytes at 10/100/500 owner records were 17,786/169,079/842,279 and 3,948/5,870/6,450. Page-one returned 10/15/15 rows, with 0/15/15 on page two. SELECT counts were 2 before and 3 after; the additional query is the explicit submitted-existence check. These synthetic SQLite measurements make no MySQL or timing-performance claim.

Evidence: `docs/evidence/improvements/APP-007/runs/20261216/focused-final/APP-007-listing-measurements.json` and adjacent isolation/PHPUnit outputs. Historical Task 4.4 evidence remains unchanged.

## Task 5.2.2 remediation update — APP-006

APP-006 remains **Confirmed, Low** for over-serialization; no cross-user disclosure was demonstrated. Profile now returns the 15 page form fields (baseline 34); its JSON dropped from 1,077 to 491 bytes and the complete Inertia payload from 2,018 to 1,435 bytes. TIN Create returns only NID, date of birth, and occupation: 3 fields, 103 profile JSON bytes, 2,768 complete payload bytes; comparable before values were not measured. Focused isolated verification passed: 3 tests, 24 assertions, zero failures/errors/risky/skipped; exit 0. Owner-marker checks passed. Browser rendering and MySQL behavior were not tested.

Evidence: `docs/evidence/improvements/APP-006/runs/20261216/focused-final/` (raw measurements, isolation verification, PHPUnit output, and exit codes). Historical Task 4.4 evidence is preserved.

## Task 5.2.3 remediation update — APP-013

APP-013 remains **Confirmed, Low** as historically classified. The taxpayer dashboard now declares and conditionally renders its existing missing-NID `error` prop inside an accessible `role="alert"` region with a profile-update link. Focused isolated verification passed: 3 tests, 26 assertions, zero failures/errors/risky/skipped; exit 0. The missing-NID response remained HTTP 200 / Dashboard with guidance; the valid-NID response remained HTTP 200 / TIN Create. The test verified the Vue source contract, not browser rendering; browser verification remains **Not Measured**.

Evidence: `docs/evidence/improvements/APP-013/runs/20261216/focused/`. The original validation record remains unchanged.

## Final verification

The original non-Audit suite passed (31 tests / 43 assertions) and the complete suite passed (52 tests / 225 assertions); both had zero failures/errors/risky, four existing conditional skips, and exit code 0. The frontend build passed. Final five-skill re-audit and raw evidence are in `docs/evidence/final-verification/`. No MySQL or browser verification is claimed.

## Sources

- Original reports: docs/SECURITY_REPORT.md, docs/PERFORMANCE_REPORT.md, docs/DATABASE_REPORT.md, docs/CODE_REVIEW_REPORT.md, docs/TESTING_REPORT.md.
- Audit evidence: docs/evidence/security-audit-baseline.md, performance-audit-baseline.md, database-audit-baseline.md, code-review-audit-baseline.md, testing-audit-baseline.md.
- Isolation/baseline evidence: docs/evidence/test-database-isolation.md, baseline-test-results.md, baseline-phpunit-output.txt, risky-tests-investigation.md, risky-tests-diagnostic-output.txt, baseline-phpunit-output-verified.txt.
