# Testing Audit Baseline Evidence

This file records source-derived inventory and configuration evidence for `docs/TESTING_REPORT.md`. It contains no test execution results.

## Baseline identity

- Branch at start: `audit-improvements`
- HEAD at start: `e0b479a234c2088c04d8c99deadd18b4b13dd696`
- Starting working tree included modified `public/build/manifest.json` and untracked `.agents/`, `AGENTS.md`, `docs/`, and `skills-lock.json`. Existing content was preserved.

## Commands and review boundary

Read-only commands used:

- `Get-Content AGENTS.md`
- `Get-Content .agents/skills/laravel-testing/SKILL.md`
- `rg --files .agents/skills/laravel-testing docs tests database/factories database/migrations app routes resources/js config`
- `Get-Content composer.json`, `phpunit.xml`, `tests/TestCase.php`, `config/database.php`
- Read the testing skill's bundled `AGENTS.md`, `README.md`, and relevant `rules/*.md` references listed in the report.
- Read all files under `tests/Feature/`, `tests/Unit/`, and `database/factories/`; inspect relevant app controller/model/middleware/route/migration/Vue files and four prior audit reports.
- `rg -n` searches over tests and relevant source for method declarations, assertions, `RefreshDatabase`, database settings, route/controller behaviors, validation, relationships, and Inertia patterns.
- `Get-ChildItem` existence check for `.env.testing.example` and `.env.example` (only names; no environment-file contents).
- `git status --short --branch` and `git rev-parse HEAD`.

One PowerShell search command had a quoting parse error while collecting line excerpts and did not execute its intended search. It made no changes. No PHP/Artisan/PHPUnit/test runner, database, migration, seeder, app request, or filesystem operation against application data was invoked. No dependency or environment operation occurred.

## Inventory ledger

| Suite | File | Declared methods |
|---|---|---:|
| Feature | `tests/Feature/ApiTokenPermissionsTest.php` | 1 |
| Feature | `tests/Feature/AuthenticationTest.php` | 3 |
| Feature | `tests/Feature/BrowserSessionsTest.php` | 1 |
| Feature | `tests/Feature/CreateApiTokenTest.php` | 1 |
| Feature | `tests/Feature/DeleteAccountTest.php` | 2 |
| Feature | `tests/Feature/DeleteApiTokenTest.php` | 1 |
| Feature | `tests/Feature/EmailVerificationTest.php` | 3 |
| Feature | `tests/Feature/ExampleTest.php` | 1 |
| Feature | `tests/Feature/PasswordConfirmationTest.php` | 3 |
| Feature | `tests/Feature/PasswordResetTest.php` | 4 |
| Feature | `tests/Feature/ProfileInformationTest.php` | 1 |
| Feature | `tests/Feature/RegistrationTest.php` | 3 |
| Feature | `tests/Feature/TwoFactorAuthenticationSettingsTest.php` | 3 |
| Feature | `tests/Feature/UpdatePasswordTest.php` | 3 |
| Unit | `tests/Unit/ExampleTest.php` | 1 |
| **Total** | **15 files** | **31 declared methods** |

Count rule: count source methods named `test_*` in PHP files within `tests/Feature` and `tests/Unit`; no Pest declarations/data-provider-generated test cases were identified. Application-specific taxpayer/TIN count is zero because no inspected test references taxpayer domain models/routes/pages. This does not say that tests were executed.

## Configuration excerpts (repository-relative paths and lines)

- `composer.json:7-16`: PHP `^8.2`, Inertia Laravel `^2.0`, Laravel `^12.0`; development dependency `phpunit/phpunit: ^11.5.3` at line 24.
- `composer.json:34-37`: Composer `test` script runs `artisan config:clear` and `artisan test`; this script was not executed.
- `phpunit.xml:8-17`: two suites, `tests/Unit` and `tests/Feature`.
- `phpunit.xml:20-31`: testing environment defaults; lines 25-26 explicitly set `DB_CONNECTION=sqlite`, `DB_DATABASE=:memory:`; cache/mail/queue/session values at lines 24, 27-30.
- `tests/TestCase.php:7-12`: base class extends Laravel test case; no global database trait is present.
- `tests/Feature/AuthenticationTest.php:11-13`: Feature class uses `RefreshDatabase`; `tests/Feature/ExampleTest.php:5` has only a commented trait import and its method performs a GET `/` at lines 13-18.
- `config/database.php:19`: default connection is `env('DB_CONNECTION', 'sqlite')`; lines 34-43 define SQLite path fallback; lines 46-69 define MySQL and accept `DB_URL` at line 49. Other connection blocks also accept `DB_URL`.
- `.env.example` exists. `.env.testing.example` was not found. No `.env` or `.env.testing` content was read.

Isolation conclusion: checked-in PHPUnit config explicitly targets in-memory SQLite. `RefreshDatabase` is used in all 13 stateful-looking Feature tests; the only Feature test without it is a non-persistent GET example. Active environment, config cache, `DB_URL`, external runner overrides, and actual runtime selected connection were not examined; therefore runtime isolation is Not Measured and must be verified in Phase 2.

## Existing test assertion themes

Source review identified existing tests for login acceptance/rejection and guest state; HTTP status/redirect/session errors; account profile name/email update; password changes and confirmation; registration; email verification; password resets; account deletion; browser sessions; API token ability/create/delete; two-factor setup/recovery codes. Tests use `UserFactory`, conditional feature skips, `Event::fake()`, and `Notification::fake()`.

No test file contained application taxpayer profile or TIN application domain coverage, `Storage::fake()`, uploaded-file assertions, policy/ownership tests, taxpayer role checks, Inertia component/prop assertions, pagination assertions, or query count assertions.

## Prior report cross-reference baseline

- Security: `SEC-001` repeat TIN submissions; `SEC-003` public document storage; `SEC-004` resource authorization calls fail closed; `SEC-005` full profile serialization.
- Performance: `PERF-001` unbounded application listing/unused eager load; `PERF-002` sequential saves; `PERF-003` whole-profile Inertia data; `PERF-004` create-flow query sequence.
- Database: `DB-001` concurrency invariant; `DB-002` DB/file failure consistency; `DB-003` GET creates draft; `DB-004` migration rollback candidate (Needs Validation).
- Code review: `CODE-001` show/edit route/page contract; `CODE-002` missing-NID guidance; `CODE-003` unsupported navigation routes; `CODE-004` stale draft after successful submission.

Testing report findings cover only absence of test coverage. Prior application defect IDs are related references and are not added as duplicate application defects.

## Measurement ledger

| Metric | Value |
|---|---|
| Test files | 15, source-derived |
| Unit / Feature files | 1 / 14, source-derived |
| Declared test methods | 31, source-derived |
| Application taxpayer/TIN test methods | 0, source-derived |
| Proposed regression scenarios | 17, matrix rows |
| Tests executed / passed / failed / skipped | Not Measured; runner not invoked |
| Coverage percentage | Not Measured; coverage not collected |
| Execution time | Not Measured; runner not invoked |
| Query count / request timing | Not Measured; no request/query executed |
| Runtime database isolation | Not Measured; configuration inspected statically only |

