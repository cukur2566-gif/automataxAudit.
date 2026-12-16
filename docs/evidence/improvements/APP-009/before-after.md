# APP-009 before/after measurements

Before values are the preserved Task 4.4 synthetic validation results. After values come from the isolated Task 5.1 PHPUnit runs and structured JSON scenario records. Counts describe synthetic fixtures and Laravel fake storage, not production traffic or storage.

| Scenario | Before | After | After evidence |
|---|---|---|---|
| Storage failure: incomplete submitted rows | 1 submitted row; required paths null | 0 rows; 0 persisted paths; 0 files | `runs/final/focused/storage-failure-before-first-write.json` |
| Database failure after successful uploads: incomplete rows | 1 submitted row; paths null | 0 rows; 0 paths | `runs/final/focused/sqlite-write-failure.json` |
| Database failure: request-created orphan files | 3 orphan files | 0 request-created files; one unrelated pre-existing file remained | `runs/final/focused/sqlite-write-failure.json` |
| Database failure after row insert, during application-number update | Not separately measured | Inserted row rolled back; 0 rows and 0 files after compensation | `runs/final/focused/sqlite-number-write-failure.json` |
| Successful submission: persisted required paths | 3 | 3 | `runs/final/focused/successful-submission.json` |
| Successful submission: stored required files | 3 | 3 | `runs/final/focused/successful-submission.json` |
| Storage exception after one successful write and a partial second write | Not separately measured | 0 submitted rows; 0 files after compensation | `runs/final/focused/partial-upload-cleanup.json` |
| Storage returning `false` after writing an object | Not separately measured | 0 submitted rows; 0 files after compensation | `runs/final/focused/storage-false-return.json` |
| Unrelated pre-existing file preservation | Not separately measured | Preserved; no request-created files remained | `runs/final/focused/sqlite-write-failure.json` |
| Compensation failure | Not separately measured | 0 rows; failed request returned 500; one fake object remained; safe cleanup failure log asserted | `runs/final/focused/compensation-failure.json` |
| Failed request retry | Not separately measured | First attempt: 0 rows / 0 files. Retry: 1 row / 3 required paths / 3 files | `runs/final/focused/failed-request-retry.json` |
| Optional upload omitted | Not separately measured | Submission succeeded with null optional path and 3 files | `runs/final/focused/optional-upload-omitted.json` |
| Optional upload supplied | Not separately measured | Submission succeeded with optional path and 4 files | `runs/final/focused/optional-upload-supplied.json` |

Task 5.1.1 transaction-outcome branch evidence is separately recorded at `runs/review-20261216/focused-with-evidence-retry/commit-outcome-unresolved.json`. The injected post-savepoint failure left one row visible only inside the test's unresolved outer transaction and retained all three uploaded fake files. This is simulated branch coverage, not evidence of a durable commit or MySQL commit ambiguity.

Original baseline evidence, including the raw SQLite trigger experiment and successful/storage-failure controls, remains unchanged in `docs/evidence/validation/runs/20261214-162341/` and `docs/evidence/validation/runs/20261214-162951/`.

The after database-failure test injects an actual SQLite trigger failure at the new `INSERT` boundary where paths are persisted. The one remaining file in the inventory is the unrelated pre-existing control; the test verifies its identity and continued existence. This demonstrates no request-created orphan in the fake disk. It does not model remote storage consistency or process crashes.

Database query counts, request timings, MySQL behavior, and production storage semantics are **Not Measured**. This change makes no query-count or elapsed-time improvement claim.
