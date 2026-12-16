# Improvements

## APP-009 — Database and Storage Consistency

**Status:** Implemented for review; not committed. Original finding classification and Medium severity are retained in the findings register.

Uploads are written first to unique request-specific paths on the existing public disk. The application row, validated fields, document paths, and ID-derived application number are then persisted inside a short database transaction. Storage failures and confirmed database rollbacks compensate only paths attempted by that request. An uncertain commit outcome preserves uploads until the outcome can be reconciled. No migration, dependency, visibility, or unrelated finding was changed.

- Implementation and limitations: [`evidence/improvements/APP-009/implementation.md`](evidence/improvements/APP-009/implementation.md)
- Before/after measurements: [`evidence/improvements/APP-009/before-after.md`](evidence/improvements/APP-009/before-after.md)
- Regression results: [`evidence/improvements/APP-009/regression-results.md`](evidence/improvements/APP-009/regression-results.md)
- Task 5.1.1 manual review: [`evidence/improvements/APP-009/final-review.md`](evidence/improvements/APP-009/final-review.md)
- Test isolation runner: [`evidence/improvements/APP-009/run-isolated-phpunit.php`](evidence/improvements/APP-009/run-isolated-phpunit.php)

## Deferred findings

APP-001, APP-004, APP-006, APP-007, APP-010, APP-013, and APP-015 were not changed by Task 5.1.
