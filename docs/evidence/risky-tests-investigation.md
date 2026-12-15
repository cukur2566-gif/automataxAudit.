# Task 4.2.1 – Risky Test Diagnostics

## Decision

**RISKY TEST CAUSE CONFIRMED AND SAFE BASELINE VERIFIED**

The risky reports were caused by the Task 4.2 guard bootstrapping an extra Laravel application inside PHPUnit’s process. Procedure A reproduced warnings; Procedure B, with equivalent verified SQLite :memory: isolation and no extra Laravel bootstrap in the PHPUnit child, removed them from all three diagnostic cases and the full suite. This confirms the specific guard-induced cause for this setup. It does not claim all Laravel/PHPUnit handler interactions are resolved in every environment.

## Scope and compatibility

Only Task 4.2.1 was performed. No Task 4.3 work or application improvements began. No application source, tests, vendor files, phpunit.xml, dependencies, or original .env were modified. No MySQL connection was made; credentials were not read or emitted.

The required .agents/skills/laravel-testing/SKILL.md, rules/http-refresh-database.md, and bundled AGENTS.md were reviewed. The skill targets Laravel 13, PHP 8.3+, PHPUnit 12/13. Only compatible, version-neutral isolation guidance was applied to installed Laravel 12.34.0, PHP 8.2.12, PHPUnit 11.5.42. Existing tests were used; risky detection remained enabled and warnings were not suppressed.

Required evidence was read: docs/TESTING_REPORT.md, docs/evidence/test-database-isolation.md, docs/evidence/baseline-test-results.md, and docs/evidence/baseline-phpunit-output.txt.

## Original baseline (preserved)

Original Task 4.2 metrics: 31 tests, 43 assertions, 0 failures, 0 errors, 4 skipped, 30 risky, 2.639 seconds, 52.00 MB, exit 0. All 30 Feature reports contained both handler-removal messages. The standalone Unit test was not risky. All four skipped cases also appeared in the risky list. The original output and measurements remain unchanged in baseline-phpunit-output.txt, baseline-test-results.md, and the original baseline section of TESTING_REPORT.md.

## Hypothesis and evidence

Hypothesis: the temporary Task 4.2 PHPUnit bootstrap guard bootstrapped Laravel before PHPUnit started. Laravel installed error/exception handlers in that process. Laravel test teardown drained those global stacks, including handlers present before the current test. PHPUnit 11 then detected its pre-test snapshot had been shortened and reported risky tests.

Supporting sources:

- vendor/phpunit/phpunit/src/Framework/TestCase.php:1906-1969 snapshots global handlers, compares them after a test, reports removed handlers as risky, and attempts restoration. Lines 1978-2044 inspect handler stacks with temporary probes.
- vendor/laravel/framework/src/Illuminate/Foundation/Bootstrap/HandleExceptions.php:41-53 installs Laravel handlers at bootstrap; lines 331-352 drain global handler stacks during flush.
- vendor/laravel/framework/src/Illuminate/Foundation/Testing/TestCase.php:28-34 bootstraps the app for Feature tests; lines 52-55 refresh it; lines 64-66 delegate teardown.
- vendor/laravel/framework/src/Illuminate/Foundation/Testing/Concerns/InteractsWithTestCaseLifecycle.php:87-105 creates the app at setup; lines 115-125 tear it down; lines 170-180 call exception-state flush.
- tests/TestCase.php:1-10 has no project-specific lifecycle behavior.

Attempt to disprove: ordinary Feature test setup also bootstraps Laravel and teardown flushes handlers. The app providers were inspected: AppServiceProvider is empty; FortifyServiceProvider registers actions/rate limits; JetstreamServiceProvider registers permissions/deletion behavior and Vite prefetching. None opens a database connection during provider boot. Procedure B still executed the normal Feature lifecycle, but did not produce warnings. The distinguishing condition was the additional pre-test Laravel bootstrap in Procedure A. This contradicts the claim that ordinary Feature app lifecycle alone necessarily triggers these warnings here.

## Safe isolation procedure

Both procedures ran in fresh PHP child processes with cleared environments, a temporary synthetic .env.testing, APP_ENV=testing, DB_CONNECTION=sqlite, DB_DATABASE=:memory:, empty DB_URL, array cache/session/mail, sync queue, unique nonexistent APP_CONFIG_CACHE, and --do-not-cache-result. The original .env hash was unchanged. Temporary settings, guard/verifier scripts and cache paths were removed after execution.

A was the previous guarded launch: the PHPUnit bootstrap guard bootstrapped Laravel, checked effective DB config without opening a connection, and left the app/handlers in PHPUnit’s process.

B ran a separate full-bootstrap verification process first. It booted Laravel/providers and asserted testing environment, effective default and SQLite driver/database, empty SQLite URL and DB_URL, and nonexistent config cache, then exited. A clean PHPUnit child then ran a fail-closed guard that did not bootstrap Laravel. It checked process environment, phpunit.xml declarations, and evaluated config/database.php using an unbooted application for path helpers. Composer autoloading followed those checks. The child received no development DB credentials or MySQL settings. Tests could not start if a check failed. This verifies the fully bootstrapped runtime config in a separate process and independently enforces the same SQLite :memory: target immediately before tests.

## Minimal results

Exact invocations, with each procedure’s bootstrap guard and the isolation environment above:

- php vendor/bin/phpunit --bootstrap=<guard> --do-not-cache-result --display-skipped tests/Unit/ExampleTest.php
- php vendor/bin/phpunit --bootstrap=<guard> --do-not-cache-result --display-skipped tests/Feature/ExampleTest.php
- php vendor/bin/phpunit --bootstrap=<guard> --do-not-cache-result --display-skipped tests/Feature/AuthenticationTest.php

Procedure A:

| Case | Tests | Assertions | Failures | Errors | Risky | Skips | Exit |
|---|---:|---:|---:|---:|---:|---:|---:|
| Unit Example | 1 | 1 | 0 | 0 | 0 | 0 | 0 |
| Feature Example | 1 | 1 | 0 | 0 | 1 | 0 | 0 |
| Authentication | 3 | 5 | 0 | 0 | 3 | 0 | 0 |

Procedure B (all verifier exits 0):

| Case | Tests | Assertions | Failures | Errors | Risky | Skips | PHPUnit exit |
|---|---:|---:|---:|---:|---:|---:|---:|
| Unit Example | 1 | 1 | 0 | 0 | 0 | 0 | 0 |
| Feature Example | 1 | 1 | 0 | 0 | 0 | 0 | 0 |
| Authentication | 3 | 5 | 0 | 0 | 0 | 0 | 0 |

Full captured comparison and exact handler messages are in risky-tests-diagnostic-output.txt.

## Controlled full baseline

The alternative passed the full-bootstrap verifier and all minimal cases, so the existing full suite was rerun under B. Result: 31 tests, 43 assertions, 0 failures, 0 errors, 0 risky, 4 skipped, 6.091 seconds, 52.00 MB, exit 0. Output is preserved separately in baseline-phpunit-output-verified.txt. Skips are unchanged conditional cases. Original baseline output and measurements were not overwritten.

## Recommended launch procedure

Use a clean child with APP_ENV=testing, DB_CONNECTION=sqlite, DB_DATABASE=:memory:, empty DB_URL, unique nonexistent APP_CONFIG_CACHE, and temporary synthetic .env.testing so Laravel cannot load .env. Before PHPUnit, fully bootstrap Laravel/providers in a separate process and assert effective SQLite :memory: config with no URL override. Then run PHPUnit in a fresh process with a fail-closed bootstrap guard checking the process environment, phpunit.xml, and evaluated static DB config without booting Laravel. Use --do-not-cache-result if result-cache persistence is unavailable. Do not use the former app-booting guard in PHPUnit’s process.

## Limitations

- Results apply to these installed versions, configuration, and Windows PHP runtime.
- The full-bootstrap verifier checks effective config without opening a connection; the test child independently validates all DB inputs, and the suite ran under that enforced SQLite target.
- Four feature-dependent cases remain skipped.
- Query count and coverage were not measured. Verified run took 6.091 seconds versus original 2.639 seconds; runtime variation was not analyzed.
- No MySQL-specific behavior was tested.
- No application code or test behavior changed.

## Final Git status

Branch remains audit-improvements. Existing modified/untracked items were preserved. This task adds risky-tests-investigation.md, risky-tests-diagnostic-output.txt, baseline-phpunit-output-verified.txt and a cross-reference in TESTING_REPORT.md. No commit or push was made.