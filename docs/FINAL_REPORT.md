# AutomataxAudit — Final Report

## Executive summary

This work audited the open-source Automated Tax application attributed to Esteham, validated candidate findings with isolated synthetic data, implemented five approved improvements, and completed final regression/build verification. The five improvements are committed separately. Final verification passed: original suite 31 tests / 43 assertions; complete suite 52 / 225; each had zero failures, errors, and risky tests, with four existing conditional skips. The production frontend build passed. No development MySQL connection or browser session was used.

## Project selection and AI agent

The selected project was [Esteham's Automated Tax](https://github.com/esteham/automated-tax), an MIT-licensed open-source Laravel tax management application. This audit was performed with OpenAI Codex under the repository instructions in `AGENTS.md`. The audited stack is Laravel 12.34.0, PHP 8.2.12, Inertia Laravel 2.0.10, Vue 3.5.22, Inertia Vue adapter 1.3.0, and PHPUnit 11.5.42. MySQL is the application's configured database; audit tests used isolated SQLite `:memory:`.

## External skills

The five preserved external skills were applied during the audit and again during final re-audit:

| Skill | Attribution/source | Applied purpose |
|---|---|---|
| Laravel OWASP Security | AsyrafHussin, MIT | Trust boundaries, ownership, validation, upload safety, calibrated evidence-based findings; Vue/Inertia-aware server checks. |
| Laravel Performance Eager Loading | Installed skill package | Query shape, pagination, unused relations, selected fields and measurement. |
| Laravel Database Optimization | agent-skills, MIT | Transaction scope, stable-row locking, data integrity and query behavior. |
| Laravel Best Practices | Laravel, MIT | Minimal changes consistent with the existing Laravel architecture and version. |
| Laravel Testing | Laravel Community, MIT | PHPUnit feature tests, RefreshDatabase, fake storage, assertions and isolated execution. |

The installed skills target newer Laravel/PHP/PHPUnit versions in places. Recommendations were filtered for Laravel 12, PHP 8.2, Vue, Inertia and PHPUnit 11. Skill sources remain under `.agents/skills/` with attribution intact.

## Initial audit findings

The initial read-only audits consolidated 23 report-level findings into 15 unique application findings, six test-coverage gaps, and one test-environment issue. Five application findings were confirmed and selected for improvement:

- APP-009: database and storage submission consistency (Medium).
- APP-001: duplicate submitted applications (Medium).
- APP-007: unbounded application history (Medium).
- APP-006: unnecessary profile serialization (Low; privacy remains hardening because owner scope held).
- APP-013: missing-NID error not rendered by the dashboard (Low).

Other candidates were investigated, including authorization infrastructure, document exposure, application lifecycle, routes, indexes, N+1 claims, and test isolation. The validation report/register preserve rejected and conditional findings. No cross-owner data disclosure, MySQL concurrency outcome, or browser-visible defect was fabricated.

## Practical validation and rejected findings

Task 4.4 used synthetic records and isolated SQLite tests. It reproduced sequential duplicate submissions, unbounded list serialization, missing-NID server props without Vue rendering, and APP-009 storage/database failure states. Negative controls confirmed owner scoping in relevant profile/list responses. SQLite did not prove MySQL locking or concurrency.

Rejected or qualified recommendations included blanket unique `(user_id,status)` constraints, N+1 claims, broad pagination/caching assertions without evidence, authorization-bypass claims, SQLite-as-MySQL-concurrency claims, and security claims based only on mass assignment or serialized owner-scoped models. Product intent remains unresolved for several draft lifecycle and route findings.

## Prioritization methodology

The improvement plan ranked findings by data integrity, business/security impact, user impact, performance impact, implementation complexity, regression risk, dependencies, and testability. The order was APP-009, APP-001, APP-007, APP-006, APP-013. Scores are planning judgments; runtime evidence and calibrated severity remain separately documented.

## Implemented fixes and before/after comparisons

### APP-009 — Database and storage consistency

Uploads use generated request-specific paths; row data and paths are persisted in a short DB transaction. Confirmed rollback triggers request-scoped compensation. Unknown transaction outcomes retain uploads and do not return success/retry guidance. Tests cover storage failures, SQL trigger failures, success, compensation failure and a simulated unresolved nested outcome. Real MySQL commit ambiguity and process-crash recovery remain unverified.

### APP-001 — Duplicate submitted applications

The controller locks the authenticated taxpayer's stable user row and checks for an existing submitted application inside the submission transaction. Duplicate uploads are compensated; a different taxpayer can submit independently. Focused sequential SQLite tests passed. No unique migration or historical-row cleanup was added; MySQL concurrency remains untested.

### APP-007 — Paginated application history

Owner-scoped 15-row pagination, selected columns, deterministic `created_at DESC, id DESC` ordering, and accessible paginator links replace the unbounded collection and unused profile eager load. Owner-wide `hasSubmitted` remains intact.

| Owner rows | Before returned / SELECTs / payload bytes | After page-one/page-two rows / SELECTs / payload bytes |
|---:|---|---|
| 10 | 10 / 2 / 17,786 | 10 / 0 / 3 / 3,948 |
| 100 | 100 / 2 / 169,079 | 15 / 15 / 3 / 5,870 |
| 500 | 500 / 2 / 842,279 | 15 / 15 / 3 / 6,450 |

The SELECT count increased to three due to the explicit owner-wide submitted-existence check plus paginator count and page query. The result makes no N+1 or query-reduction claim. Timing observations are noisy and not used as a benchmark.

### APP-006 — Page-specific profile projections

| Page | Before fields / profile bytes / full payload bytes | After fields / profile bytes / full payload bytes |
|---|---|---|
| Profile | 34 / 1,077 / 2,018 | 15 / 491 / 1,435 |
| TIN Create | Not measured | 3 / 103 / 2,768 |

Required Profile form values and the TIN Create NID/date-of-birth/occupation values remain. Synthetic owner markers passed; other-user markers were absent. No cross-user exposure was demonstrated.

### APP-013 — Missing-NID guidance

The existing server message is rendered conditionally in a `role="alert"` area with a route link to profile update. Focused tests confirm missing-NID props/component and the valid-NID Create component. Browser rendering was not performed.

## Final tests and re-audit

Both final suites ran through the established two-process isolated SQLite procedure. The original suite excluding Audit tests passed with 31 tests, 43 assertions, zero failures/errors/risky, four existing skips, exit 0. The complete active suite passed with 52 tests, 225 assertions, zero failures/errors/risky, four existing skips, exit 0. A stale APP-001 characterization test was corrected to assert the approved invariant; the APP-009 injected event listener was cleaned up after its test to avoid leakage. These test-only changes have their own commit.

`npm.cmd run build` passed using Vite 7.1.10 and transformed 1,832 modules. Existing browser-mapping/caniuse data warnings remain; no dependencies were updated. The final OWASP, performance, database, best-practices, and testing re-audit is recorded at `docs/evidence/final-verification/re-audit.md`. `.env` SHA-256 matched before/after and temporary test files were removed.

## Git history

| Commit | Change |
|---|---|
| `88e7c03` | Audit and validation baseline |
| `e086ffa` | APP-009 atomic submission and upload compensation |
| `ad73cb7` | APP-001 duplicate submitted application prevention |
| `ec22ace` | APP-007 application pagination and selected fields |
| `fdcabc7` | APP-006 profile response projections |
| `0d0e4e6` | APP-013 missing-NID guidance |
| `55e19bf` | Test characterization correction and listener isolation |
| Pending | Final reports, README and verification evidence commit |

No changes were pushed. The generated `public/build/manifest.json` modification and temporary review export are excluded from submission commits.

## Remaining findings and limitations

No MySQL connection was made. Parent-row lock behavior under simultaneous MySQL requests, durable commit ambiguity, production object-store semantics, and crash recovery are unverified. No browser verification was performed. Public-disk exposure depends on deployment controls. Four conditional tests remain skipped. Other findings remain documented, including APP-004 authorization hardening, APP-005 absent Show/Edit pages, APP-010 draft-on-GET product decision, APP-014 route/product mismatch, APP-015 draft lifecycle, and deployment-dependent APP-002/003.

## Conclusion

The five scoped fixes were implemented in separate commits, their acceptance behavior was covered with isolated synthetic regressions, and final test/build verification passed. The README, reports, and evidence package document actual measurements and explicitly retain unresolved deployment, MySQL and browser limitations. The repository is ready for final submission review after the documentation commit and the remaining uncommitted-file check.
