# APP-009 implementation

## Finding and decision

APP-009 was confirmed at Medium severity in the baseline. A submitted application was inserted before file writes and the storage result was unchecked. A storage exception could leave a submitted row with no paths; a real SQLite write failure after three fake-disk writes left a submitted row and three orphan files. The successful control persisted three paths and three files. Historical evidence remains unchanged under `docs/evidence/validation/runs/`.

Task 5.1 implements staging-first persistence in `app/Http/Controllers/Taxpayer/TinApplicationController.php`. Validation and the NID prerequisite remain before file writes. The current public disk and its configured visibility are unchanged. A source search found no application consumer that constructs a document URL or reads these application document paths; the model paths remain persisted and serialized as before.

## Implementation

For every supplied upload, the controller first generates a request UUID directory and a random server-generated filename. The extension comes from the validated upload's MIME-based extension guess; the original filename is not used. It registers all intended paths before writing, checks for an existing path, and records each path as attempted before calling `storeAs`. A storage exception, `false`, empty, or unexpected result is treated as failure.

All upload I/O remains outside the database transaction. After uploads succeed, one `DB::transaction()` inserts the submitted row with validated fields and document paths, then persists the existing ID-derived application number. The project's existing migration makes `application_number` nullable, so no schema change was needed. The transaction has one attempt; the closure contains only database work.

For a storage failure, or a database failure whose rollback is confirmed, the controller deletes only paths attempted by this request. It does not touch other paths or shared directories. It returns a generic failure response and logs structured fields: stage, random correlation ID, exception class, transaction outcome, and cleanup result. It does not log exception messages, SQL, file contents, taxpayer identifiers, or credentials.

Task 5.1.1 corrected transaction outcome handling after manual review. It captures Laravel's transaction level and PDO `inTransaction()` state at entry, and marks when the database callback completes. In Laravel 12.34.0, callback failures run Laravel's rollback path; for nested transactions, this rolls back to a savepoint and restores the prior transaction level while leaving the outer PDO transaction active. The controller confirms rollback only when both entry boundaries are restored and the callback did not complete. A completed callback followed by an exception, a changed boundary, or an unreadable boundary is `unknown`. A write-connection read is not used to infer durability. On an unknown outcome, the controller retains uploads, returns no success response, and directs the applicant to contact support before resubmitting. A normal return from `DB::transaction()` preserves the existing success behavior.

## Compatible skill guidance applied

The five preserved external skills were reviewed; no external skill file was modified.

- `.agents/skills/laravel-database-optimization/SKILL.md`: `lock-short-transactions`; database-only transaction, with storage I/O outside it. `lock-deadlock-retry` was considered; automatic retries were not enabled because commit-outcome ambiguity needs explicit verification.
- `.agents/skills/laravel-owasp-security/SKILL.md`: `audit-prove-with-tests`, `audit-verdicts-severity`, `sec-security-misconfiguration`. Validation remains before persistence, generated paths do not use untrusted filenames, and diagnostics do not disclose raw exception details. The installed OWASP rule set has no dedicated upload-storage rule.
- `.agents/skills/laravel-best-practices/SKILL.md`: `validation`, `error-handling`, and `eloquent`; existing validated data and model boundaries are retained, and failure handling is explicit.
- `.agents/skills/laravel-testing/SKILL.md`: `http-test-structure`, `http-refresh-database`, `fake-storage`, `db-assert-has`, and `db-assert-missing`; tests use PHPUnit, synthetic fixtures, isolated SQLite, persistence assertions, fake storage, and controlled failures.
- `.agents/skills/laravel-performance-eager-loading/SKILL.md`: `Load Relations Explicitly` and `Verify`; no relationship loading was added to this write path, and storage I/O was excluded from the transaction to keep database lock time short.

The testing/database skills target newer Laravel/PHP/PHPUnit releases. Only compatible concepts were applied to Laravel 12.34.0, PHP 8.2.12, and PHPUnit 11.5.42. No Laravel 13, PHP 8.3, or PHPUnit 12/13 API was introduced. Vue/Inertia code, authorization, and storage visibility were not changed.

## Changed files

- `app/Http/Controllers/Taxpayer/TinApplicationController.php`
- `tests/Feature/Audit/SubmissionConsistencyValidationTest.php`
- `docs/IMPROVEMENTS.md`
- `docs/FINDINGS_REGISTER.md`
- `docs/evidence/improvements/APP-009/implementation.md`
- `docs/evidence/improvements/APP-009/before-after.md`
- `docs/evidence/improvements/APP-009/regression-results.md`
- `docs/evidence/improvements/APP-009/run-isolated-phpunit.php`
- Raw test output, exit codes, isolation-verifier output, and structured scenario measurements under `docs/evidence/improvements/APP-009/runs/`.

No other application or test file, migration, dependency, environment file, Vue component, or external skill source changed.

## Limitations and unresolved reconciliation

- SQL transactions do not roll back filesystem writes. Ordinary caught failures are compensated; this does not provide crash-level atomicity.
- Process termination after an upload and before database completion can leave a request-scoped object. There is no durable upload-intent/outbox or scheduled orphan reconciler in this change.
- If storage deletion fails after a confirmed rollback, the request fails and a safe structured error is logged, but the object can remain. The correlation ID identifies the request-specific directory for operational reconciliation; no automatic retry queue was introduced.
- If the transaction outcome cannot be established from Laravel and PDO transaction-boundary evidence, uploads are deliberately retained to avoid deleting files for a possibly committed row. A later manual reconciliation is required. The controlled post-savepoint event failure exercises the conservative `unknown` branch while the row is visible in `RefreshDatabase`'s unresolved outer transaction. It does not reproduce an ambiguous physical database commit.
- Tests use Laravel fake storage and SQLite `:memory:`. Production S3/network failure semantics and MySQL behavior were not exercised.
- Request-specific uploads are written to the existing public disk before a database row exists. The public disk/visibility contract was intentionally preserved; this is not a privacy or access-control change.
- No browser or production-storage test was part of APP-009.
