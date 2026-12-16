# Improvements

## APP-009 — Database and Storage Consistency

**Status:** Implemented and committed as `e086ffa`. Original finding classification and Medium severity are retained in the findings register.

Uploads are written first to unique request-specific paths on the existing public disk. The application row, validated fields, document paths, and ID-derived application number are then persisted inside a short database transaction. Storage failures and confirmed database rollbacks compensate only paths attempted by that request. An uncertain commit outcome preserves uploads until the outcome can be reconciled. No migration, dependency, visibility, or unrelated finding was changed.

- Implementation and limitations: [`evidence/improvements/APP-009/implementation.md`](evidence/improvements/APP-009/implementation.md)
- Before/after measurements: [`evidence/improvements/APP-009/before-after.md`](evidence/improvements/APP-009/before-after.md)
- Regression results: [`evidence/improvements/APP-009/regression-results.md`](evidence/improvements/APP-009/regression-results.md)
- Task 5.1.1 manual review: [`evidence/improvements/APP-009/final-review.md`](evidence/improvements/APP-009/final-review.md)
- Test isolation runner: [`evidence/improvements/APP-009/run-isolated-phpunit.php`](evidence/improvements/APP-009/run-isolated-phpunit.php)

## APP-007 — Paginated taxpayer application history

**Status:** Implemented and committed as `ec22ace`; scoped validation was focused, with final full-suite/build verification recorded below.

The index now returns 15 owner-scoped applications per page, selects only fields used by the page, orders by `created_at DESC, id DESC`, and computes `hasSubmitted` across all owner rows. Vue renders paginator data and accessible pagination links. Focused isolated SQLite verification passed: 1 test, 35 assertions, 0 failures/errors/risky/skipped; exit 0.

| Owner records | Before returned | After page one | After page two | Before SELECTs | After SELECTs | Before payload bytes | After payload bytes |
|---:|---:|---:|---:|---:|---:|---:|---:|
| 10 | 10 | 10 | 0 | 2 | 3 | 17,786 | 3,948 |
| 100 | 100 | 15 | 15 | 2 | 3 | 169,079 | 5,870 |
| 500 | 500 | 15 | 15 | 2 | 3 | 842,279 | 6,450 |

The additional SELECT is the owner-wide submitted-existence check; the paginator also performs its count query. This is not an N+1 fix or a query-count reduction. Different-owner rows were excluded, page totals were correct, page 2 links worked, stable ordering was asserted, and `hasSubmitted` remained true with the submitted row outside page one. Single-run durations are noisy and not claimed as a benchmark. Raw measurements: [`APP-007 run evidence`](evidence/improvements/APP-007/runs/20261216/focused-final/APP-007-listing-measurements.json); PHPUnit and isolation evidence are adjacent.

## APP-013 — Missing-NID dashboard guidance

**Status:** Implemented and committed as `0d0e4e6`. The taxpayer dashboard now accepts the optional existing `error` prop and renders it in a `role="alert"` region with a link to `taxpayer.profile.show`. The with-NID path remains unchanged.

Focused isolated SQLite verification passed: **3 tests, 26 assertions, zero failures/errors/risky/skipped; exit 0**. No-NID returned HTTP 200 and the Dashboard component with the NID message; source-contract assertions found the accessible alert and profile link. With-NID returned HTTP 200 and the TIN Create component. Browser rendering was not performed, so visible behavior in a browser is not claimed.

Evidence: [`APP-013 focused run`](evidence/improvements/APP-013/runs/20261216/focused/), including scenario JSON and runner outputs.

## APP-006 — Page-specific taxpayer profile projections

**Status:** Implemented and committed as `fdcabc7`.

The Profile page receives its 15 form fields only; the TIN Create page receives only NID, date of birth, and occupation. Both endpoints keep their existing authenticated owner-scoped profile lookup. Focused isolated SQLite verification passed: **3 tests, 24 assertions, zero failures/errors/risky/skipped; exit 0**.

| Page | Before fields | After fields | Before profile bytes | After profile bytes | Before full payload bytes | After full payload bytes |
|---|---:|---:|---:|---:|---:|---:|
| Profile | 34 | 15 | 1,077 | 491 | 2,018 | 1,435 |
| TIN Create | Not measured | 3 | Not measured | 103 | Not measured | 2,768 |

Synthetic owner and other-taxpayer markers verified that the owner marker is present and the other marker is absent. Profile form fields are preserved; TIN Create retains its three rendered values. Browser rendering was not measured. Raw measurements and PHPUnit/isolation outputs: [`APP-006 focused-final evidence`](evidence/improvements/APP-006/runs/20261216/focused-final/).

## Final verification (2026-12-16)

Final isolated SQLite verification: original Unit/Feature suite excluding Audit tests passed (31 tests, 43 assertions, 0 failures/errors/risky, 4 conditional skips; exit 0). Complete active suite passed (52 tests, 225 assertions, 0 failures/errors/risky, 4 conditional skips; exit 0). The complete run includes corrected APP-001 duplicate-submission regression expectations. `npm.cmd run build` succeeded (Vite 7.1.10; 1,832 modules). See `docs/evidence/final-verification/` for raw outputs, exact exits, environment checks, and the five-skill re-audit. No MySQL or browser verification was performed. The isolated runner confirmed `.env` unchanged and removed its task-local files. Build regenerated the previously modified manifest; that generated change remains uncommitted.

## Deferred findings

APP-002, APP-003, APP-004, APP-005, APP-008, APP-010, APP-011, APP-012, APP-014, and APP-015 remain as classified or product/deployment dependent in FINDINGS_REGISTER.md; they were not included in the five approved improvements.
