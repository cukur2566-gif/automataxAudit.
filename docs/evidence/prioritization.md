# Task 4.5 Prioritization Evidence

This is a planning artifact based on the independently reviewed Task 4.4 evidence. Scores are explicit comparative judgments, not measurements and not a replacement for confirmed severity. Only confirmed findings have severity labels.

## Scoring scale

Impact dimensions use 1 (low) to 5 (high). Complexity and regression risk are costs: 1 (low cost) to 5 (high cost). Testability is described qualitatively because availability of MySQL/browser environments is conditional. Dependencies identify cross-finding coupling and operational decisions.

| Finding | Severity | Data integrity | Security/business impact | User impact | Performance impact | Complexity cost | Regression risk cost | Testability / dependencies |
|---|---|---:|---:|---:|---:|---:|---:|---|
| APP-009 | Medium | 5 | 4 | 4 | 1 | 4 | 4 | Strong deterministic tests: controlled storage exception, false-return case to add, SQLite trigger DB abort after upload, successful control. Depends on disk delete semantics and must coordinate transaction with APP-001. |
| APP-001 | Medium | 5 | 5 | 4 | 1 | 4 | 4 | Sequential SQLite assertion is direct. Same-user concurrency requires separate MySQL workers/database; migration choice depends on existing duplicates and deployed engine/version. Shares APP-009 transaction and compensation. |
| APP-007 | Medium | 1 | 2 | 4 | 5 | 2 | 2 | Strong repeatable fixture sizes 10/100/500 plus other-owner control. Inertia paginator contract and Vue controls change together; counts/payloads measurable. |
| APP-006 | Low | 1 | 2 | 3 | 2 | 2 | 3 | Props/key/byte tests are direct; must inspect Profile and TIN create consumers separately. No security boundary failure was demonstrated. |
| APP-013 | Low | 1 | 1 | 4 | 1 | 1 | 1 | Server prop assertion plus browser-visible manual verification. Browser is currently unavailable, so client rendering evidence is conditional. |

## Why this order

1. **APP-009 first:** The real failure injections leave an incomplete `submitted` row and/or uploaded files without DB paths. This directly affects persisted application integrity and document state. The successful control proves the expected normal result that must be preserved.
2. **APP-001 second:** The sequential test observed two submitted rows for one taxpayer. The failure affects a central business invariant. It follows APP-009 because duplicate rejection must safely compensate files and both designs meet at the submission transaction. No concurrency claim is based on the SQLite result.
3. **APP-007 third:** The original fixture returns all 500 owner records and grows to 842,279 response bytes. Pagination has measurable user/performance benefit and moderate UI contract risk. Two SELECTs remained constant in baseline; no query-count reduction or N+1 remediation is inferred.
4. **APP-006 fourth:** It reduces unnecessary page data, with 19 of 34 returned keys unused by the inspected Profile.vue page. The own/other marker test found no cross-user data. Its scope is data minimization and payload reduction, below unbounded listing impact.
5. **APP-013 fifth:** The actionable server prop is dropped by Vue, which harms a prerequisite flow. It is a small isolated UI change with low complexity and regression risk, but lower data-integrity, security, and performance impact than the preceding findings.

## Evidence references

- Validation overview and limitations: `docs/evidence/validation/validation-summary.md`.
- APP-009 storage failure and success: `docs/evidence/validation/runs/20261214-162341/APP-009-storage-failure.json`, `APP-009-success-control.json`, plus their adjacent raw PHPUnit output and exit-code files.
- APP-009 actual DB failure: `docs/evidence/validation/runs/20261214-162951/APP-009-database-failure.json` and `APP-009-sqlite-trigger-database-failure-output.txt` with adjacent exit-code file.
- APP-001 sequential duplicate: `docs/evidence/validation/runs/20261214-162341/APP-001-duplicate-submission.json` and adjacent raw PHPUnit output/exit code.
- APP-007 measurements: `docs/evidence/validation/runs/20261214-162709/APP-007-listing-measurements.json` and adjacent raw PHPUnit output/exit code.
- APP-006 profile response: `docs/evidence/validation/runs/20261214-162709/APP-006-profile-serialization.json` and adjacent raw PHPUnit output/exit code.
- APP-013 server/Vue contract: `docs/evidence/validation/runs/20261214-162709/APP-013-missing-nid-feedback.json` and adjacent raw PHPUnit output/exit code.
- Source/rule and original severity context: `docs/FINDINGS_REGISTER.md`, `docs/VALIDATION_REPORT.md`, `docs/SECURITY_REPORT.md`, `docs/PERFORMANCE_REPORT.md`, `docs/DATABASE_REPORT.md`, `docs/CODE_REVIEW_REPORT.md`, `docs/TESTING_REPORT.md`.

## Explicit boundaries

- Confirmed severities remain the values documented in the original register; scores do not inflate severity.
- There is no measured MySQL concurrency result, post-fix test result, post-fix query count, post-fix payload, or post-fix runtime.
- APP-006 is not described as unauthorized disclosure; the inspected response remained owner-scoped.
- APP-007 is not described as N+1; the recorded query count was two at all three fixture sizes.
- Product decisions on APP-004 authorization policy, APP-010 GET-created drafts, and APP-015 stale drafts remain deferred.

