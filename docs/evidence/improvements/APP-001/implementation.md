# APP-001 implementation and regression evidence

## Change

Inside the APP-009 database transaction, the submission flow now locks the owning `users` row with `lockForUpdate()`, then checks for an existing `submitted` application before inserting. The parent row serializes same-taxpayer submissions on databases that implement row locks. A duplicate raises through the transaction so rollback is confirmed and APP-009 compensates this request's staged uploads; it then redirects with the existing one-application message. Other taxpayers lock separate parent rows. No migration or historical-row cleanup was added.

## Focused isolated verification

Runner: `docs/evidence/improvements/APP-009/run-isolated-phpunit.php`; output/evidence: `runs/20261216/focused/`. The two-process verifier confirmed SQLite `:memory:`, synthetic key, empty DB URL, task-local temp/storage/views, and no development database. PHPUnit 11.5.42 result: **13 tests, 82 assertions, 0 failures, 0 errors, 0 risky, 0 skipped; exit 0**.

The duplicate test began with one submitted row; the second request redirected with the duplicate error, left one row, and left zero staged files. The different-owner test observed one successful submitted row for each synthetic taxpayer. Structured measurements are in `duplicate-submission-rejected.json` and `different-taxpayers-submit.json`.

SQLite verification is sequential and does not establish MySQL lock or concurrent-request behavior. No MySQL connection or concurrency claim is made. Existing duplicate rows, if present in a deployment, are not removed by this change.
