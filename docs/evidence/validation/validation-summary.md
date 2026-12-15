# Task 4.4 Validation Summary

**Decision: VALIDATION COMPLETED – AT LEAST FIVE INDEPENDENT APPLICATION DEFECTS CONFIRMED**

## Outcome

- Eight findings investigated: APP-001, APP-004, APP-006, APP-007, APP-009, APP-010, APP-013, APP-015.
- Five confirmed by runtime evidence, including APP-013's runtime server prop plus static Vue rendering contract: APP-001, APP-006, APP-007, APP-009, APP-013.
- Two partially confirmed: APP-004 (authorization calls fail closed for both owner and non-owner) and APP-015 (existing draft remains; lifecycle expectation needs a product contract).
- One product decision required: APP-010 (GET creates one persistent draft, then remains count-idempotent on repeat GET).
- False positives: 0. Unauthorized access, cross-user profile exposure, N+1 behavior, concurrent MySQL safety, and browser-visible APP-013 messaging were not demonstrated.
- Resolved application findings: 0; no fixes were authorized or implemented.

## Final evidence-bearing test results

Ten distinct PHPUnit test methods were run individually in guarded clean processes: **10 tests, 90 assertions, 0 failures, 0 errors, 0 risky, 0 skipped; each PHPUnit exit code was 0.** These are passing characterization tests of current behavior, not regression tests of a fix.

| Finding | Test result | Primary evidence |
|---|---|---|
| APP-001 | 1 test, 11 assertions, exit 0 | `runs/20261214-162341/APP-001-duplicate-submission.json`; `APP-001-test_app_001_accepts_two_sequential_submissions_for_one_taxpayer-output.txt` |
| APP-004 | 1 test, 12 assertions, exit 0 | `runs/20261215-134826/APP-004-authorization-infrastructure.json`; `APP-004-expanded-wrong-role-routes-output.txt`; exit file in same run |
| APP-009 storage failure | 1 test, 7 assertions, exit 0 | `runs/20261214-162341/APP-009-storage-failure.json`; corresponding raw output |
| APP-009 SQLite write failure | 1 test, 7 assertions, exit 0 | `runs/20261214-162951/APP-009-database-failure.json`; `APP-009-sqlite-trigger-database-failure-output.txt` |
| APP-009 successful control | 1 test, 7 assertions, exit 0 | `runs/20261214-162341/APP-009-success-control.json`; corresponding raw output |
| APP-007 | 1 test, 16 assertions, exit 0 | `runs/20261214-162709/APP-007-listing-measurements.json`; corresponding raw output |
| APP-010 | 1 test, 7 assertions, exit 0 | `runs/20261214-162709/APP-010-get-creates-draft.json`; corresponding raw output |
| APP-015 | 1 test, 7 assertions, exit 0 | `runs/20261214-162341/APP-015-stale-draft-after-submit.json`; corresponding raw output |
| APP-013 | 1 test, 7 assertions, exit 0 | `runs/20261214-162709/APP-013-missing-nid-feedback.json`; corresponding raw output |
| APP-006 | 1 test, 9 assertions, exit 0 | `runs/20261214-162709/APP-006-profile-serialization.json`; corresponding raw output |

The raw individual PHPUnit output and exact exit code are captured in the referenced run directories. Intermediate attempts with environment/setup errors are retained in `runs/20261214-162006`, `runs/20261214-162201`, and `runs/20261214-162522`; they are not counted as application findings. The event-listener DB failure experiment in `runs/20261214-162341/APP-009-database-failure.json` was superseded by the actual SQLite-trigger failure in run `20261214-162951`.

## Isolation record

Branch `audit-improvements`; starting HEAD `e0b479a234c2088c04d8c99deadd18b4b13dd696`. Laravel 12.34.0, PHP 8.2.12, Inertia Laravel 2.0.10, Vue 3.5.22, Inertia Vue adapter/core 1.3.0, PHPUnit 11.5.42. Separate full-bootstrap configuration verification and a clean PHPUnit child with a no-Laravel-bootstrap guard both passed. The child used SQLite `:memory:`, blank `DB_URL`, synthetic key, task-local `TEMP`/`TMP`, array cache/session/mail, sync queue, isolated Laravel storage, and a unique nonexistent config-cache path. Temporary `.env.testing`, storage, guards, and cache path were cleaned; no MySQL connection was made.

The Task 4.2.1 verified baseline remains preserved at `docs/evidence/baseline-phpunit-output-verified.txt` (31 tests, 43 assertions, 0 failures/errors/risky, 4 skipped, exit 0). It was not overwritten or mixed with these validation tests.

Local browser executables and Playwright/Puppeteer packages were not available, so APP-013 browser visibility is Not Measured. Server props were captured at runtime and Vue prop/render declarations were inspected statically.

## Measurements

APP-007 returned all available owner rows (10, 100, 500), excluded one other-owner row, issued 2 SELECTs at each size (one application query and one batched profile query), and serialized `taxpayer_profile` even though the Vue index does not use it. Payload sizes were 17,786, 169,079, and 842,279 bytes. Single-run request durations were 180.795, 76.374, and 230.164 ms; these are retained as raw, noisy observations and not treated as a reliable benchmark. Request memory is Not Measured. No N+1 claim is made.

APP-006 returned 34 profile keys; Vue referenced 15; 19 returned keys were unused in the inspected page. Profile JSON was 1,077 bytes and the full Inertia response was 2,018 bytes. The requesting owner's marker was present and the other synthetic taxpayer's marker was absent.

APP-001 sequential counts were 0 → 1 → 2 for the same taxpayer and 1 for the separate taxpayer. APP-009 storage failure left one submitted row, no paths, and no files; SQLite DB-write failure left one submitted row, no paths, and three orphan fake-disk files; the success control persisted three paths and three files. No concurrency guarantee is inferred.

## Files created

Validation tests: `tests/Feature/Audit/AuditValidationTestCase.php`, `TinLifecycleValidationTest.php`, `AuthorizationInfrastructureValidationTest.php`, `SubmissionConsistencyValidationTest.php`, `ApplicationListingValidationTest.php`, and `InertiaProfileValidationTest.php`.

Individual finding JSON evidence and per-invocation PHPUnit output/exit files are in the run directories listed above. No source application file or existing test was modified. No application fix was implemented.
