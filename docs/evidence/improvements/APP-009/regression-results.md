# APP-009 regression results

## Commands and isolation

All test runs used `run-isolated-phpunit.php`. Each invocation first launched a separate, fully bootstrapped Laravel configuration verifier without opening a database connection, then launched a clean PHPUnit child with a fail-closed guard that does not bootstrap Laravel. The child used SQLite `:memory:`, empty `DB_URL`, a generated synthetic APP_KEY, task-local TEMP/TMP, task-local Laravel storage and compiled views, array cache/session/mail, sync queue, and a unique nonexistent config-cache path. The original `.env` SHA-256 remained `F860263B1F3273EA1A7A4B5A2CBF7B0FC32AD3381DADEAEA36512C08BB1A38FB`; temporary `.env.testing`, storage, views, guards, and cache path were removed. No MySQL connection was made.

The isolated full Laravel verifier and PHPUnit guard passed for each reported run. PHPUnit result caching was disabled. All fixtures and uploads were synthetic.

## Actual PHPUnit results

| Run | Tests | Assertions | Failures | Errors | Risky | Skipped | Exit code | Raw output |
|---|---:|---:|---:|---:|---:|---:|---:|---|
| Corrected APP-009 regressions | 10 | 64 | 0 | 0 | 0 | 0 | 0 | `runs/final/focused/phpunit-output.txt` |
| Original Unit/Feature suite, excluding Audit tests | 31 | 43 | 0 | 0 | 0 | 4 | 0 | `runs/final/original-suite/phpunit-output.txt` |
| Complete active suite, including Audit tests | 48 | 176 | 0 | 0 | 0 | 4 | 0 | `runs/final/complete-suite/phpunit-output.txt` |
| Corrected regression assertions against original controller | 10 | 40 | 8 | 0 | 0 | 0 | 1 | `runs/pre-fix/phpunit-output.txt` |

The pre-fix comparison used the original controller from baseline commit `88e7c03` and restored the fixed controller byte-for-byte afterward. Eight corrected-behavior tests failed against the original implementation. The two optional-upload compatibility cases passed on both versions. This comparison is a regression signal, not a second copy of historical Task 4.4 measurements.

The four suite skips are the existing conditional API-token and registration-support tests. There were no unexpected failures, errors, or risky reports. The original 31-test output and all historical APP-009 raw evidence were left unchanged.

## Scenario evidence

Each actual post-fix measurement is stored as a JSON file under `runs/final/focused/`: `successful-submission`, `storage-failure-before-first-write`, `partial-upload-cleanup`, `storage-false-return`, `sqlite-write-failure`, `sqlite-number-write-failure`, `unrelated-file-preservation` (included in the SQLite failure record), `optional-upload-omitted`, `optional-upload-supplied`, `compensation-failure`, and `failed-request-retry`.

The full verifier output and exact exit code are stored next to each run's PHPUnit output. The APP-009 raw output is captured separately from the original suite and complete suite outputs. The original Task 4.4 source and evidence remain at baseline commit `88e7c03` and `docs/evidence/validation/runs/`.

## Verification limits

The original Task 5.1 results above are preserved unchanged. Task 5.1.1 added a separate fresh run set under `runs/review-20261216/`:

| Run | Tests | Assertions | Failures | Errors | Risky | Skipped | Exit code | Raw output |
|---|---:|---:|---:|---:|---:|---:|---:|---|
| Focused APP-009, evidence enabled | 11 | 70 | 0 | 0 | 0 | 0 | 0 | `runs/review-20261216/focused-with-evidence-retry/phpunit-output.txt` |
| Focused APP-009, evidence absent | 11 | 70 | 0 | 0 | 0 | 0 | 0 | `runs/review-20261216/focused-without-evidence/phpunit-output.txt` |
| Original Unit/Feature suite excluding Audit tests | 31 | 43 | 0 | 0 | 0 | 4 | 0 | `runs/review-20261216/original-suite/phpunit-output.txt` |
| Complete active suite | 49 | 182 | 0 | 0 | 0 | 4 | 0 | `runs/review-20261216/complete-suite/phpunit-output.txt` |
| Initial focused assertion attempt (preserved) | 11 | 67 | 1 | 0 | 0 | 0 | 1 | `runs/review-20261216/focused-with-evidence/phpunit-output.txt` |

The initial focused failure asserted that Laravel's production-style 500 error page displayed the `HttpException` message. The renderer suppresses that detail when debug output is disabled. The assertion was corrected to verify that no success or "Please try again" retry guidance appears. The follow-up focused run passed. This does not establish that the generic 500 page tells users to contact support; it confirms that the response does not falsely invite resubmission.

The new `commit-outcome-unresolved` scenario uses an injected `TransactionCommitted` listener exception after Laravel releases the nested savepoint. Under `RefreshDatabase`, the row remains visible inside the still-open outer transaction; the endpoint returns 500, keeps all three fake-disk files, and logs `unknown`. This is simulated branch coverage. It is **not** a reproduction of physical commit ambiguity, MySQL behavior, or a durable commit. No test or database connection used MySQL.

With `AUDIT_EVIDENCE_DIR` present, scenario records were written to `runs/review-20261216/focused-with-evidence-retry/`; the helper validates the directory, refuses existing scenario files, and checks the byte count from each write. With the variable absent, the focused regression assertions passed and did not produce scenario JSON. Both modes used the established isolated two-process runner.

Laravel 12.34.0's `ManagesTransactions` implementation begins an outer PDO transaction at level zero, creates savepoints for nested levels when supported, and rolls back nested failures to the entry savepoint. Laravel decrements its tracked transaction level after PDO commit returns; on commit exceptions it can decrement the counter without establishing durable outcome. The corrected catch path therefore confirms rollback only after an incomplete callback and restored entry transaction level plus PDO `inTransaction()` state. A completed callback followed by an exception, boundary mismatch, or boundary-read error is unknown. It retains uploads and returns no success/retry instruction. The ordinary success path remains unchanged when `DB::transaction()` returns normally.

The controller cannot establish a durable commit after a commit-stage exception from SQLite test evidence alone. Actual MySQL commit ambiguity, production remote-storage behavior, process-crash recovery, and a visible support-contact flow remain unverified limitations. Storage deletion failure was exercised separately with a controlled adapter; it left one object, returned failure, and emitted safe structured logging.
