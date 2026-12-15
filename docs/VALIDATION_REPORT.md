# Task 4.4 – Practical Validation Report

**Decision: VALIDATION COMPLETED – AT LEAST FIVE INDEPENDENT APPLICATION DEFECTS CONFIRMED**

## 1. Executive summary

Eight independent application candidates from `docs/FINDINGS_REGISTER.md` were investigated with synthetic isolated data. Five were confirmed as application defects/findings by the runtime behavior and response evidence: **APP-001, APP-006, APP-007, APP-009, and APP-013**. APP-004 is partially confirmed as a fail-closed authorization infrastructure failure; no authorization bypass was demonstrated. APP-015's leftover-draft behavior was reproduced, but whether the draft should be consumed is a lifecycle/product-contract decision, so it is partially confirmed and has no validation severity. APP-010's GET-created draft was reproduced, but the expected behavior depends on whether first-visit draft creation is intended; product decision required. No candidate was disproved as a whole, and no false positive was counted.

The final evidence-bearing characterization suite consists of **10 independently run PHPUnit test methods, 90 assertions, 0 failures, 0 errors, 0 risky tests, 0 skipped tests, and exit code 0 for each invocation**. The tests characterize original behavior; they do not assert corrected behavior and are not regression tests. The original verified 31-test baseline output was preserved and not rerun because no application source or existing test was changed.

No application fixes were implemented. Five independently actionable confirmed outcomes are the duplicate-submission invariant (APP-001), own-profile over-serialization (APP-006), unbounded application listing (APP-007), incomplete database/file persistence (APP-009), and missing-NID message handoff (APP-013). Their changes can be accepted separately. APP-004, APP-010, and APP-015 need authorization/lifecycle decisions before implementation.

## 2. Testing environment and isolation safeguards

Verified versions: Laravel Framework **12.34.0**, PHP CLI **8.2.12**, Inertia Laravel **2.0.10**, Vue **3.5.22**, Inertia Vue adapter/core **1.3.0**, and PHPUnit **11.5.42**. These were read from the installed Laravel/PHPUnit executables and Composer/npm lock data. The installed PHPUnit executable was used directly; no dependency was installed or upgraded.

The verified Task 4.2.1 Procedure B was repeated before the validation runs:

1. A separate clean PHP process bootstrapped Laravel and providers, then checked the effective testing environment, SQLite driver and `:memory:` database, blank SQLite URL and `DB_URL`, array cache/session/mail, sync queue, nonexistent `APP_CONFIG_CACHE`, and isolated Laravel storage path. It did not request a database connection.
2. Each PHPUnit invocation ran in a new clean child. Its temporary fail-closed `--bootstrap` guard checked process variables, `phpunit.xml`, and evaluated database configuration using an unbooted application; the guard did not bootstrap Laravel. Composer autoloading followed the guard checks.
3. Child environments were cleared and populated only with `SystemRoot`, PHP `PATH`, task-local `TEMP`/`TMP`, testing settings, a generated synthetic `APP_KEY`, explicit SQLite `:memory:`, empty `DB_URL`, array cache/session/mail, sync queue, a unique nonexistent config-cache path, and the isolated storage path. No development database credentials were inherited.
4. A temporary synthetic `.env.testing` was used. Temporary storage and `storage/framework/views` directories were created under the task temp root. The full temporary root, `.env.testing`, and configuration-cache path were removed in `finally` cleanup.

The preflight passed. Laravel represented the blank SQLite connection URL as the empty string; this was verified as blank, not as a nonempty URL override. At recovery, `.env.testing` and `bootstrap/cache/config.php` were absent, and no `automataxaudit-validation-*` temporary directory remained. The original `.env` hash was reported unchanged after every test run. No development MySQL connection or MySQL concurrency test was made.

Starting repository state: branch `audit-improvements`, HEAD `e0b479a234c2088c04d8c99deadd18b4b13dd696`. Starting status was `M public/build/manifest.json`, `?? .agents/`, `?? AGENTS.md`, `?? docs/`, and `?? skills-lock.json`; all were pre-existing. No baseline evidence file was overwritten.

## 3. External skills and compatible rules applied

The five required `SKILL.md` sources and relevant rule references were read. Because several bundled skill sources target Laravel 13/PHP 8.3+ and the security skill also has React rules, only version-neutral principles applicable to Laravel 12.34/PHP 8.2 and Vue/Inertia were used. No Laravel 13/PHP 8.3 API, React rule, or Blade reference was executed.

- `.agents/skills/laravel-owasp-security/SKILL.md`: `audit-candidate-gate`, `audit-verdicts-severity`, `sec-broken-access-control`, `sec-inertia-data-exposure`. Applied the actor/control/boundary/result gate; treated a control that throws for both owner and non-owner as fail-closed, not an access bypass; adapted Inertia props to Vue consumers.
- `.agents/skills/laravel-performance-eager-loading/SKILL.md`: necessary relation/data loading and evidence-based query claims. No N+1 claim was made without per-row queries.
- `.agents/skills/laravel-database-optimization/SKILL.md`: `data-avoid-unbounded`, `query-eager-loading`, `query-select-columns`, `lock-short-transactions`, and `lock-pessimistic-locking`. SQLite evidence is limited to sequential and controlled failure behavior; it is not a MySQL concurrency proof.
- `.agents/skills/laravel-best-practices/SKILL.md`: `rules/routing.md`, `rules/validation.md`, and `rules/error-handling.md`. Findings remain tied to concrete route, response, and persistence behavior rather than style preferences.
- `.agents/skills/laravel-testing/SKILL.md`: `http-test-structure`, `http-refresh-database`, `http-assert-response`, `auth-acting-as`, and `fake-storage`. PHPUnit 11-compatible test classes, `RefreshDatabase`, synthetic actors, and fake storage were used.

## 4. Validation method and test organization

Six new PHP files were added under `tests/Feature/Audit/`. All feature cases use `RefreshDatabase`; uploaded files are synthetic; upload cases use `Storage::fake('public')` or a controlled adapter. APP-009's database failure is injected by a temporary SQLite trigger in the isolated in-memory test database. This creates a real SQLite write abort after fake-disk writes, rather than relying on a mocked database failure. The trigger exists only in that test's ephemeral database.

Each final test method was run alone in a separate guarded PHPUnit child with `--do-not-cache-result --display-skipped`. Request SQL listeners were cleared after fixture creation and immediately before measured requests. APP-007 used deterministic rows for one owner at 10, 100, and 500 records plus one other-taxpayer control. APP-006 compared actual Inertia profile keys against the fields referenced by the relevant Vue page. The tests are **characterization tests** that assert observed baseline outcomes. No intentionally failing regression assertion was mixed into the suite.

The final distinct test results are:

| Finding | Test method | Tests | Assertions | Failures / errors / risky / skipped | PHPUnit process time / peak memory | Exit |
|---|---|---:|---:|---|---|---:|
| APP-001 | `test_app_001_accepts_two_sequential_submissions_for_one_taxpayer` | 1 | 11 | 0 / 0 / 0 / 0 | 1.303 s / 44 MB | 0 |
| APP-004 | `test_app_004_resource_actions_fail_closed_for_owner_and_non_owner` | 1 | 12 | 0 / 0 / 0 / 0 | 37.959 s / 42 MB | 0 |
| APP-009 | `test_app_009_controlled_storage_write_failure_leaves_submitted_row` | 1 | 7 | 0 / 0 / 0 / 0 | 1.284 s / 46 MB | 0 |
| APP-009 | `test_app_009_controlled_database_failure_after_file_write_leaves_orphan_files` | 1 | 7 | 0 / 0 / 0 / 0 | 0.995 s / 46 MB | 0 |
| APP-009 | `test_app_009_successful_submission_control_persists_paths_and_files` | 1 | 7 | 0 / 0 / 0 / 0 | 1.082 s / 46 MB | 0 |
| APP-007 | `test_app_007_unbounded_listing_returns_10_100_and_500_owned_rows` | 1 | 16 | 0 / 0 / 0 / 0 | 1.558 s / 50 MB | 0 |
| APP-010 | `test_app_010_get_create_persists_one_draft_and_repeated_get_is_idempotent_in_count` | 1 | 7 | 0 / 0 / 0 / 0 | 0.684 s / 42 MB | 0 |
| APP-015 | `test_app_015_submission_leaves_a_separate_existing_draft` | 1 | 7 | 0 / 0 / 0 / 0 | 1.194 s / 44 MB | 0 |
| APP-013 | `test_app_013_missing_nid_error_is_present_in_server_props_but_not_declared_or_rendered_in_vue` | 1 | 7 | 0 / 0 / 0 / 0 | 0.674 s / 42 MB | 0 |
| APP-006 | `test_app_006_profile_response_serializes_fields_unused_by_vue_and_is_owner_scoped` | 1 | 9 | 0 / 0 / 0 / 0 | 0.806 s / 42 MB | 0 |
| **Total distinct final methods** |  | **10** | **90** | **0 / 0 / 0 / 0** | **Process figures are per invocation; not summed** | **0 each** |

PHPUnit process duration/memory shown in each raw output are test-process figures, not request-level benchmarks. The original verified 31-test output remains at `docs/evidence/baseline-phpunit-output-verified.txt`: 31 tests, 43 assertions, 0 failures, 0 errors, 0 risky, 4 skipped, 6.091 seconds, 52 MB, exit 0. It was not overwritten or included in the validation-test counts.

## 5. Selected findings and expected versus actual behavior

### APP-001 – Duplicate TIN submission

- **Skill/rule:** OWASP `audit-candidate-gate`; database integrity and lock guidance.
- **Location:** `app/Http/Controllers/Taxpayer/TinApplicationController.php:48-54,75-126`; `database/migrations/2025_10_22_061333_create_tin_applications_table.php:14-53`.
- **Expected:** At most one submitted application per taxpayer under the documented lifecycle.
- **Actual:** Two sequential valid submissions by the same synthetic taxpayer both returned 302 redirects. Application count moved 0 → 1 → 2, and both rows had status `submitted`. A different synthetic taxpayer's valid request also returned 302 and created one row.
- **Disproof/limits:** Different-taxpayer control passed. No simultaneous requests or MySQL operation was run, so this proves the sequential invariant failure only, not concurrent behavior.
- **Verdict/severity:** **Confirmed by runtime evidence – Medium** (existing source-level severity retained).
- **Impact/recommendation:** A taxpayer can create multiple submitted application records. Enforce the business invariant at the write boundary and database level in a lifecycle-compatible way; separately validate concurrent MySQL behavior before claiming race safety.
- **Evidence:** `docs/evidence/validation/runs/20261214-162341/APP-001-duplicate-submission.json` and its `APP-001-...-output.txt`.

### APP-004 – Authorization infrastructure unavailable

- **Skill/rule:** OWASP `sec-broken-access-control`, `audit-candidate-gate`; testing `auth-acting-as`.
- **Location:** `app/Http/Controllers/Controller.php:5-8`; `app/Http/Controllers/Taxpayer/TinApplicationController.php:134-165,213-215`; `routes/web.php:39-44`.
- **Expected:** The owner reaches permitted resource actions; non-owners are denied; guest and wrong-role requests are stopped by middleware.
- **Actual:** The `authorize()` method was unavailable. Owner and non-owner taxpayer requests to show, edit, update, and delete all threw `Error: Call to undefined method ...::authorize()` before an ownership decision. Guest requests returned 302 for all four actions; wrong-role requests returned 403 for all four actions. The application row state did not change.
- **Disproof/limits:** No non-owner data read or write occurred. This is a fail-closed functional/authorization infrastructure failure, **not an authorization bypass**. The exact action exception was captured with test exception handling disabled; no HTTP status was asserted for those thrown exceptions.
- **Verdict/severity:** **Partially confirmed; original Hardening classification retained; no severity.**
- **Impact/recommendation:** Intended resource actions are unavailable to the owner. Restore a Laravel 12-compatible authorization path and define the owner policy; keep the non-owner denied. Page/component availability (APP-005) is a separate contract.
- **Evidence:** `docs/evidence/validation/runs/20261215-134826/APP-004-authorization-infrastructure.json`, `APP-004-expanded-wrong-role-routes-output.txt`, and `APP-004-expanded-wrong-role-routes-exit-code.txt`.

### APP-009 – Database and file storage consistency

- **Skill/rule:** Database `lock-short-transactions`; best-practices `error-handling`; testing `fake-storage`.
- **Location:** `app/Http/Controllers/Taxpayer/TinApplicationController.php:104-126`.
- **Expected:** A failed document write or later database persistence should not leave an application marked submitted without complete document state or orphaned stored files.
- **Actual – storage failure:** A controlled fake-disk write exception occurred after the application row had been saved. It left one row with status `submitted`, null document paths, and no fake-disk files. The request threw `RuntimeException: Synthetic disk write failure`.
- **Actual – database failure:** A test-only SQLite trigger aborted the actual UPDATE that persisted document paths, after three uploads had succeeded to fake storage. The request threw `Illuminate\Database\QueryException`; one submitted row remained with null paths and three files remained on the fake disk without persisted path references.
- **Successful control:** A normal valid synthetic submission returned 302, persisted all three paths, and left the same three files present.
- **Disproof/limits:** The storage exception was injected at the actual adapter write boundary; the database failure was a real SQLite constraint/trigger abort, not a Mockery database exception. The test establishes the sequence under SQLite and fake storage. It does not establish MySQL behavior or production storage semantics.
- **Verdict/severity:** **Confirmed by runtime evidence – Medium** (existing source-level severity retained).
- **Impact/recommendation:** A failure can leave a submitted but incomplete row, or files with no recorded paths. Define an atomic/compensating workflow and failure-state policy, then test each persistence boundary and retry path.
- **Evidence:** `APP-009-storage-failure.json`, `APP-009-success-control.json` in run `20261214-162341`; actual trigger result in `docs/evidence/validation/runs/20261214-162951/APP-009-database-failure.json` plus its raw PHPUnit output.

### APP-007 – Unbounded application listing

- **Skill/rule:** Performance eager-loading guidance; database `data-avoid-unbounded`, `query-eager-loading`.
- **Location:** `app/Http/Controllers/Taxpayer/TinApplicationController.php:18-29`; `resources/js/Pages/Dashboard/Taxpayer/TinApplications/Index.vue:6-9,102-194`.
- **Expected:** Application history should be bounded as data grows; other taxpayers' rows must be excluded.
- **Actual:** The route returned every owner row: 10/10, 100/100, and 500/500. The other taxpayer's row was excluded. The response also serialized `taxpayer_profile`, which the Vue index does not consume.
- **Before-fix measurements:**

  | Available / returned | SELECT queries | Inertia payload bytes | Raw request duration |
  |---:|---:|---:|---:|
  | 10 / 10 | 2 | 17,786 | 180.795 ms |
  | 100 / 100 | 2 | 169,079 | 76.374 ms |
  | 500 / 500 | 2 | 842,279 | 230.164 ms |

- **Query analysis:** Each request issued one application SELECT and one batched profile SELECT. Query count stayed at 2; this is **not an N+1 finding**. The relationship is nevertheless unused by the page and adds a query/serialized data.
- **Measurement reuse:** `tests/Feature/Audit/ApplicationListingValidationTest.php` `insertFixtures()` inserts deterministic draft rows in batches of 100. Create 10/100/500 owner records and one other-owner control before each measured request. Register `DB::listen`, clear captured queries after fixture work immediately before the request, time only the HTTP request with `hrtime(true)`, and measure `strlen($response->getContent())`. Record returned records, owner scope, SQL count, and relation presence. Repeat requests in the same runtime for benchmark-quality timing; these one-run timings are observations only. Request memory was **Not Measured**.
- **Verdict/severity:** **Confirmed by runtime evidence – Medium** (existing source-level severity retained).
- **Impact/recommendation:** Response size grows from 17,786 to 842,279 bytes across these fixtures. Paginate/bound history and remove the unused profile relation; select only fields consumed by the page.
- **Evidence:** `docs/evidence/validation/runs/20261214-162709/APP-007-listing-measurements.json` and raw PHPUnit output.

### APP-010 – GET creates a persistent draft

- **Skill/rule:** Database `data-avoid-unbounded` / write-path integrity review; testing `http-refresh-database`.
- **Location:** `routes/web.php:39-44`; `app/Http/Controllers/Taxpayer/TinApplicationController.php:36-69`.
- **Expected:** A GET is read-only unless creating a draft on first visit is an explicit product decision.
- **Actual:** For a synthetic taxpayer with valid NID and no applications, create GET returned 200 and rendered `Dashboard/Taxpayer/TinApplications/Create`; count changed 0 → 1 and the new row had status `draft`. A repeated GET returned 200 and count remained 1.
- **Disproof/limits:** Repeated sequential GET did not create duplicate drafts. No concurrent claim was tested. Whether the first GET should create a draft is a product decision, not established by this test.
- **Verdict/severity:** **Product decision required; no validation severity.** Original source classification remains recorded in the register.
- **Impact/recommendation:** If draft creation must be explicit, move persistence to an intentional write action; if first-visit draft creation is intended, document the lifecycle and test retries/concurrency separately.
- **Evidence:** `docs/evidence/validation/runs/20261214-162709/APP-010-get-creates-draft.json` and raw PHPUnit output.

### APP-015 – Stale draft remains after submission

- **Skill/rule:** Best-practices `routing.md` / `error-handling.md`; database lifecycle/integrity review.
- **Location:** `app/Http/Controllers/Taxpayer/TinApplicationController.php:57-63,104-126`.
- **Expected:** If a persistent draft represents the application being submitted, the submit transition should consume or update that draft.
- **Actual:** Starting with one synthetic draft (id 1), the valid POST returned 302 and created a distinct submitted row (id 2); count changed 1 → 2 and the original row remained status `draft`.
- **Disproof/limits:** This is separate from APP-001 (two submitted POSTs) and APP-010 (GET side effect). It confirms state transition behavior; whether submission should reuse the draft depends on the intended lifecycle contract.
- **Verdict/severity:** **Partially confirmed; no validation severity assigned pending lifecycle contract.** The original source-level classification/rating is retained as audit history only.
- **Impact/recommendation:** If the draft is the work in progress being submitted, users can see a stale draft alongside the submitted application. Decide the lifecycle transition, then implement/test it independently from duplicate-submission enforcement.
- **Evidence:** `docs/evidence/validation/runs/20261214-162341/APP-015-stale-draft-after-submit.json` and raw PHPUnit output.

### APP-013 – Missing NID feedback is not consumed by Vue

- **Skill/rule:** Best-practices `error-handling.md`; Vue/Inertia server-prop contract review.
- **Location:** `app/Http/Controllers/Taxpayer/TinApplicationController.php:36-45`; `resources/js/Pages/Dashboard/Taxpayer/Index.vue:6` and its template.
- **Expected:** A taxpayer without NID should receive actionable guidance; a taxpayer with NID should reach the create form.
- **Actual:** The no-NID request returned 200 with Inertia component `Dashboard/Taxpayer/Index` and an `error` prop saying NID is required. The valid-NID control returned 200 with `Dashboard/Taxpayer/TinApplications/Create`. Static Vue inspection found only a `user` prop declaration and no error display expression.
- **Disproof/limits:** Server-prop behavior is runtime evidence; Vue prop/render behavior is static source evidence. No browser rendering check was performed, so the report does not claim direct visual verification.
- **Verdict/severity:** **Confirmed by runtime server-prop and static Vue evidence – Low** (existing source-level severity retained); actual browser visibility remains unverified. Local browser executables and Playwright/Puppeteer packages were not available in the workspace.
- **Impact/recommendation:** Missing-NID users may not receive the reason the form is withheld. Consume and render the error prop (or use an established flash/error channel) and verify it in a browser when available.
- **Evidence:** `docs/evidence/validation/runs/20261214-162709/APP-013-missing-nid-feedback.json` and raw PHPUnit output.

### APP-006 – Excessive own-profile serialization

- **Skill/rule:** OWASP `sec-inertia-data-exposure` adapted to Vue; performance necessary-data/column guidance.
- **Location:** `app/Http/Controllers/Taxpayer/ProfileController.php:16-23`; `resources/js/Pages/Dashboard/Taxpayer/Profile.vue:8-29`; `database/migrations/2025_10_20_002839_create_taxpayer_profiles_table.php:9-56`.
- **Expected:** Serialize fields needed by the profile page and scope them to the requesting taxpayer.
- **Actual:** Inertia returned 34 profile keys; Vue referenced 15; 19 returned keys were unused. Profile serialization was 1,077 bytes and the full response 2,018 bytes in this synthetic fixture. The own marker and owner ID were present; the second taxpayer's marker was absent.
- **Disproof/limits:** Owner scoping held. This is a serialization/performance concern, not evidence of cross-user disclosure. The fixed synthetic payload size is not a production volume estimate.
- **Verdict/severity:** **Confirmed by runtime evidence – Low** for excess serialization; privacy concern remains hardening only (existing source classification preserved).
- **Impact/recommendation:** Unneeded KYC paths/metadata and other fields are serialized to the owner's page. Return an explicit page projection and preserve all fields actually consumed by Vue.
- **Evidence:** `docs/evidence/validation/runs/20261214-162709/APP-006-profile-serialization.json` and raw PHPUnit output.

## 6. Attempts to disprove and rejected claims

- APP-001's different-taxpayer negative control created one row and remained isolated from the owner's two submissions.
- APP-004's guest and wrong-role controls were redirected/forbidden. Owner and non-owner both failed before access-control logic, and resource state was unchanged. No authorization bypass claim survives.
- APP-006's second synthetic profile marker was absent from the owner's response. Own-profile serialization is not a cross-user disclosure.
- APP-007's application query was scoped to the owner; one other-owner row was excluded. Query count was constant at two. The candidate is unbounded loading/unused relation, not N+1.
- APP-009's successful control showed normal writes persist three paths and files. The two injected failures occurred at realistic storage/database write boundaries and each produced a distinct incomplete state.
- APP-010's repeated GET remained at one row, disproving duplicate draft creation for sequential revisits; the first GET's persistent write remains observed but needs product intent.
- APP-015's existing draft remained after submission; this does not duplicate the two-submitted-row condition of APP-001.
- APP-013's valid-NID control reached the create component. No browser visibility claim was used.

No selected candidate was classified as a false positive. Claims not demonstrated include an authorization bypass, cross-user profile exposure, N+1 behavior, MySQL concurrency safety, and actual browser-visible APP-013 feedback.

## 7. Confirmed findings, partial findings, and decisions

| Outcome | Findings | Count |
|---|---|---:|
| Confirmed by runtime evidence (including explicitly noted static Vue evidence for APP-013) | APP-001, APP-006, APP-007, APP-009, APP-013 | 5 |
| Partially confirmed; contract/control design still needed | APP-004, APP-015 | 2 |
| Product decision required | APP-010 | 1 |
| False positives | None | 0 |

Five confirmed findings above have independent acceptance criteria and separately scoped changes. APP-004's functional failure and APP-015's state transition remain separately documented but are not counted toward the five because they require a policy/lifecycle decision. APP-010 is not severity-ranked pending product intent.

## 8. Before-fix performance measurements

APP-007 before-fix records returned and response bytes are measured above. The list has no pagination, returns 10/100/500 rows as available, and serializes the unused profile relation. The SELECT count is two at all three sizes. The single-run durations (180.795 ms, 76.374 ms, 230.164 ms) are non-monotonic and noisy; they are retained as raw observations but are **Not Measured as a reliable performance benchmark**. Request-level memory is **Not Measured**. APP-006 measured its synthetic own-profile JSON at 1,077 bytes and the whole Inertia response at 2,018 bytes. No after-fix comparison exists because no fix was authorized.

## 9. Dependencies and independent application fix candidates

- **APP-001 / APP-010 / APP-015:** Shared TIN lifecycle/controller area but distinct behavior. Draft creation policy (APP-010) and draft consumption policy (APP-015) should be decided; duplicate submitted-request prevention (APP-001) remains its own invariant. APP-001 concurrency claims require a disposable MySQL test later.
- **APP-009 / APP-001:** Both touch submission writes, but consistency compensation and duplicate prevention have separate acceptance conditions.
- **APP-006 / APP-007:** Both reduce payloads, but cover different page contracts: own-profile projection versus application-history bounds and unused relation loading.
- **APP-004 / APP-005:** Authorization method availability and missing Show/Edit components are separate. This validation did not validate APP-005.

Independent fix candidates, after a separate Task 4.5 approval:

1. APP-001: enforce the one-submitted-application lifecycle invariant, including an engine-appropriate concurrency design.
2. APP-009: define failed-write state/compensation and remove orphan files or avoid leaving incomplete submitted rows.
3. APP-007: paginate/bound history and omit the unused relation/fields.
4. APP-006: return only profile fields the Vue page consumes.
5. APP-013: render the missing-NID explanation through the page's Vue contract.

Also decide whether GET should create drafts (APP-010), whether successful POST should consume/update an existing draft (APP-015), and what owner policy should govern resource actions (APP-004). No candidate was fixed in this task.

## 10. Environment errors and limitations

Early exploratory executions were retained in `docs/evidence/validation/runs/` and are not counted as application outcomes: the first upload fake required unavailable GD; subsequent isolated child runs initially lacked `TEMP`/`TMP` and the temporary compiled-view directory; then initial Inertia requests lacked the current asset-version header. These setup issues were corrected and the affected candidate tests were rerun in clean children. An earlier Eloquent-event exception experiment for APP-009 was superseded by the actual SQLite-trigger write failure; it is not the evidence used to confirm APP-009.

Other limits: no MySQL or concurrent requests; no browser verification; no production-volume dataset; no reliable repeated timing benchmark; request memory Not Measured; APP-010/APP-015 lifecycle expectations require product decisions; APP-004 needs authorization policy design. No existing tests were modified. The original baseline was not rerun because the application source and original tests were untouched. **Resolved application findings: 0**; no fixes were authorized or made.

## 11. Final Git status

Branch remains `audit-improvements`; HEAD remains `e0b479a234c2088c04d8c99deadd18b4b13dd696`. Final `git status --short`:

```text
 M public/build/manifest.json
?? .agents/
?? AGENTS.md
?? docs/
?? skills-lock.json
?? tests/Feature/Audit/
```

The first five entries predate Task 4.4; `tests/Feature/Audit/` contains the six new validation files. No commit or push was made. No application source, existing test, vendor file, tracked `phpunit.xml`, dependency, or `.env` file was changed.

Task 4.4 is complete. Stop here pending explicit approval for Task 4.5.
