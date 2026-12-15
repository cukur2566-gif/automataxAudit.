# Task 4.2 – Controlled SQLite Baseline Results

## 1. Executive summary

The existing Unit and Feature suites ran under PHPUnit 11.5.42 after a temporary runtime guard bootstrapped Laravel and verified isolation before PHPUnit could execute tests. The final run exited 0 with 31 tests, 43 assertions, 4 conditional skips, 30 risky-test reports, no failures, and no test errors. PHPUnit reported 2.639 seconds and 52.00 MB.

The 30 risky reports all state that test code or tested code removed error handlers and exception handlers other than PHPUnit's own. This is recorded as a test-runner/framework interaction requiring investigation; it is not evidence by itself of an application defect. The four skips were feature-configuration conditions.

## 2. Repository baseline and Git commit

- Branch: `audit-improvements`.
- HEAD: `e0b479a234c2088c04d8c99deadd18b4b13dd696`.
- PHP CLI: 8.2.12.
- Laravel framework: 12.34.0 (locked version in `composer.lock`).
- PHPUnit: 11.5.42 (installed runner and locked version).
- PDO SQLite: available.
- Test files: 15 (14 Feature, 1 Unit).
- Declared test methods: 31, counted from existing `test_*` declarations in `tests/Unit` and `tests/Feature`; this inventory is separate from runner results.

## 3. Applied external skills and rules

- `.agents/skills/laravel-testing/SKILL.md` and its `http-refresh-database` and `db-assert-has` rule references were reviewed. The skill targets Laravel 13, PHP 8.3+, and PHPUnit 12/13, so only the version-neutral isolation principle for existing `RefreshDatabase` use was applied. No newer syntax or testing API was introduced.
- `.agents/skills/laravel-database-optimization/SKILL.md`, `AGENTS.md`, `README.md`, and relevant query and transaction rule references were reviewed. The skill targets Laravel 13/PHP 8.3+; optimization recommendations were outside this baseline task. Its database-safety guidance was limited to inspecting the target before database activity and keeping the test DB isolated.
- No application, test, migration, route, or tracked PHPUnit configuration file was changed.

## 4. Runtime isolation verification

A repeat of `docs/evidence/isolation-probe.php` was run in a clean child environment with `APP_ENV=testing`, `DB_CONNECTION=sqlite`, `DB_DATABASE=:memory:`, no `DB_URL` variable, and a unique nonexistent `APP_CONFIG_CACHE` path. It passed its configuration-only checks. This probe does not bootstrap Laravel.

Before test execution, a temporary PHPUnit bootstrap loaded Composer, bootstrapped the Laravel application and providers, and checked the effective configuration without resolving or opening a database connection. The guard passed all of these assertions:

- Application environment `testing`.
- Default connection `sqlite`; resolved SQLite driver `sqlite`; database target `:memory:`.
- `DB_URL` empty and SQLite connection URL empty; no non-empty URL override.
- Laravel configuration cache not loaded; the unique cache override file did not exist.
- Cache/session drivers `array`; queue `sync`; mail `array`.
- `APP_KEY` decoded to 32 synthetic random bytes. The key was not printed or retained in evidence.

The PHPUnit child environment was cleared and populated only with `SystemRoot`, the PHP executable directory in `PATH`, the above explicit test settings, the synthetic key, and the unique cache override. A temporary `.env.testing` with only synthetic test settings prevented Laravel from loading `.env`. No development database credentials were inherited. No pre-existing `.env.testing` existed. The original `.env` SHA-256 was compared before and after and remained unchanged. Temporary `.env.testing`, guard, and cache-override paths were removed in `finally` cleanup. The existing `bootstrap/cache/config.php` was absent.

Provider inspection preceded bootstrap: the configured application providers register rate limiting, Jetstream behavior, and Vite prefetching; none opens a database connection during provider boot. The guard inspects `config('database.connections.sqlite')` before any database connection is opened. Tests using `RefreshDatabase` then operated under the verified in-memory SQLite configuration.

## 5. Exact reproducible launch procedure

Run from the repository root in PowerShell. This describes the successful final launch. It refuses to overwrite `.env.testing`, uses a fresh nonexistent cache override, creates a synthetic key using the platform cryptographic RNG, clears the PHPUnit child's environment, and removes every temporary file in `finally`. The temporary bootstrap must assert the runtime conditions in section 4 and exit nonzero before returning if any check fails.

The temporary `$guard` contents used for the final run were:

```php
<?php
declare(strict_types=1);

$root = getcwd();
require $root.'/vendor/autoload.php';
$app = require $root.'/bootstrap/app.php';
$app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();

$checks = [
    'application environment is testing' => $app->environment() === 'testing',
    'default database connection is sqlite' => config('database.default') === 'sqlite',
    'SQLite target is :memory:' => config('database.connections.sqlite.database') === ':memory:',
    'SQLite URL override is empty' => empty(config('database.connections.sqlite.url')),
    'database URL environment override is empty' => getenv('DB_URL') === '',
    'configuration cache is not loaded' => ! $app->configurationIsCached(),
    'cache driver is array' => config('cache.default') === 'array',
    'session driver is array' => config('session.driver') === 'array',
    'queue connection is sync' => config('queue.default') === 'sync',
    'mail driver is array' => config('mail.default') === 'array',
    'synthetic APP_KEY is valid' => is_string(config('app.key'))
        && str_starts_with(config('app.key'), 'base64:')
        && strlen(base64_decode(substr(config('app.key'), 7), true) ?: '') === 32,
    'cache override file is nonexistent' => ! file_exists((string) env('APP_CONFIG_CACHE')),
];

$database = config('database.connections.sqlite');
$checks['resolved SQLite driver is sqlite'] = ($database['driver'] ?? null) === 'sqlite';
$checks['resolved SQLite target is :memory:'] = ($database['database'] ?? null) === ':memory:';
$checks['resolved SQLite URL is empty'] = empty($database['url']);

foreach ($checks as $label => $passed) {
    fwrite($passed ? STDOUT : STDERR, ($passed ? 'PASS: ' : 'FAIL: ').$label."\n");
}

if (in_array(false, $checks, true)) {
    fwrite(STDERR, "Runtime isolation guard aborted before PHPUnit tests.\n");
    exit(86);
}
```

```powershell
$ErrorActionPreference = 'Stop'
$root = (Get-Location).Path
$envFile = Join-Path $root '.env.testing'
if (Test-Path -LiteralPath $envFile) { throw 'Refusing to overwrite existing .env.testing' }
$php = (Get-Command php).Source
$id = [guid]::NewGuid().ToString('N')
$cache = Join-Path $env:TEMP "automataxaudit-cache-$id.php"
$guard = Join-Path $env:TEMP "automataxaudit-guard-$id.php"
if ((Test-Path -LiteralPath $cache) -or (Test-Path -LiteralPath $guard)) { throw 'Temporary path exists' }
$rng = [Security.Cryptography.RandomNumberGenerator]::Create()
$bytes = New-Object byte[] 32
$rng.GetBytes($bytes)
$key = 'base64:' + [Convert]::ToBase64String($bytes)
try {
    @('APP_ENV=testing', "APP_KEY=$key", 'DB_CONNECTION=sqlite',
      'DB_DATABASE=:memory:', 'DB_URL=', 'CACHE_STORE=array',
      'SESSION_DRIVER=array', 'QUEUE_CONNECTION=sync', 'MAIL_MAILER=array') |
        Set-Content -LiteralPath $envFile -Encoding ascii

    @'
<?php
declare(strict_types=1);
$root = getcwd();
require $root.'/vendor/autoload.php';
$app = require $root.'/bootstrap/app.php';
$app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();
$checks = [
    'application environment is testing' => $app->environment() === 'testing',
    'default database connection is sqlite' => config('database.default') === 'sqlite',
    'SQLite target is :memory:' => config('database.connections.sqlite.database') === ':memory:',
    'SQLite URL override is empty' => empty(config('database.connections.sqlite.url')),
    'database URL environment override is empty' => getenv('DB_URL') === '',
    'configuration cache is not loaded' => ! $app->configurationIsCached(),
    'cache driver is array' => config('cache.default') === 'array',
    'session driver is array' => config('session.driver') === 'array',
    'queue connection is sync' => config('queue.default') === 'sync',
    'mail driver is array' => config('mail.default') === 'array',
    'synthetic APP_KEY is valid' => is_string(config('app.key')) && str_starts_with(config('app.key'), 'base64:') && strlen(base64_decode(substr(config('app.key'), 7), true) ?: '') === 32,
    'cache override file is nonexistent' => ! file_exists((string) env('APP_CONFIG_CACHE')),
];
$database = config('database.connections.sqlite');
$checks['resolved SQLite driver is sqlite'] = ($database['driver'] ?? null) === 'sqlite';
$checks['resolved SQLite target is :memory:'] = ($database['database'] ?? null) === ':memory:';
$checks['resolved SQLite URL is empty'] = empty($database['url']);
foreach ($checks as $label => $passed) {
    fwrite($passed ? STDOUT : STDERR, ($passed ? 'PASS: ' : 'FAIL: ').$label."\n");
}
if (in_array(false, $checks, true)) {
    fwrite(STDERR, "Runtime isolation guard aborted before PHPUnit tests.\n");
    exit(86);
}
'@ | Set-Content -LiteralPath $guard -Encoding ascii

    $start = [Diagnostics.ProcessStartInfo]::new()
    $start.FileName = $php
    $start.Arguments = '"' + (Join-Path $root 'vendor\bin\phpunit') +
        '" --bootstrap="' + $guard + '" --do-not-cache-result --display-skipped'
    $start.WorkingDirectory = $root
    $start.UseShellExecute = $false
    $start.RedirectStandardOutput = $true
    $start.RedirectStandardError = $true
    $start.Environment.Clear()
    $start.Environment['SystemRoot'] = $env:SystemRoot
    $start.Environment['PATH'] = Split-Path $php
    foreach ($entry in (@{
        APP_ENV='testing'; APP_KEY=$key; DB_CONNECTION='sqlite';
        DB_DATABASE=':memory:'; DB_URL=''; CACHE_STORE='array';
        SESSION_DRIVER='array'; QUEUE_CONNECTION='sync'; MAIL_MAILER='array';
        APP_CONFIG_CACHE=$cache
    }).GetEnumerator()) { $start.Environment[$entry.Key] = $entry.Value }

    $process = [Diagnostics.Process]::Start($start)
    $stdout = $process.StandardOutput.ReadToEnd()
    $stderr = $process.StandardError.ReadToEnd()
    $process.WaitForExit()
    $captured = $stdout + $stderr
    [IO.File]::WriteAllText((Join-Path $root 'docs/evidence/baseline-phpunit-output.txt'), $captured, [Text.UTF8Encoding]::new($false))
    $captured
    "PHPUnit exit code: $($process.ExitCode)"
}
finally {
    foreach ($path in @($envFile, $guard, $cache)) {
        if (Test-Path -LiteralPath $path) { Remove-Item -LiteralPath $path -Force }
    }
}
```

The command used the two suites already declared in `phpunit.xml` (`Unit` and `Feature`) and no additional path or test filter. `--do-not-cache-result` was used after an initial attempt completed the tests but PHPUnit could not persist its result cache in this execution environment. The tracked `phpunit.xml` was not changed. No Artisan migration or seeder command was run.

## 6. Actual PHPUnit results

The full final runner output, including all risky-test and skipped-test messages and exit status, is in [`baseline-phpunit-output.txt`](baseline-phpunit-output.txt). No secrets appear in the capture; the synthetic key was never printed.

| Metric | Actual result |
|---|---:|
| Declared test methods | 31 |
| PHPUnit tests reported | 31 |
| Assertions | 43 |
| Passed without risky/skipped status | 1 |
| Failed | 0 |
| Errors | 0 |
| Skipped | 4 |
| Risky | 30 |
| Incomplete | 0 reported |
| PHPUnit execution time | 2.639 seconds |
| PHPUnit peak memory | 52.00 MB |
| PHPUnit exit code | 0 |

Risky and skipped counts are taken directly from PHPUnit's output and are not treated as mutually exclusive categories. PHPUnit does not report a coverage percentage; coverage is **Not Measured**.

## 7. Failed, risky, and skipped test analysis

### Failures and errors

There were no failed or errored test cases, so there are no failure stack traces to classify or map to application findings.

### Risky tests

All 30 risky reports identify the same behavior: test code or tested code removed error handlers and exception handlers other than PHPUnit's. PHPUnit attributes these reports to the Feature test methods (the source locations are in the captured output). The standalone Unit example is the one test without a risky status. This pattern is consistent with Laravel's application/test lifecycle interacting with PHPUnit 11's handler tracking, but the baseline run does not prove the precise owner or cause. Recommended follow-up: inspect PHPUnit 11.5.42 handler tracking alongside Laravel 12.34.0's exception bootstrap and test application teardown, then reproduce on a minimal existing Feature test without changing tests. This is a framework/test-environment investigation, not a confirmed application defect. No linked previous audit finding.

### Conditional skips

1. `Tests\Feature\ApiTokenPermissionsTest::test_api_token_permissions_can_be_updated` — Jetstream API support is not enabled (`tests/Feature/ApiTokenPermissionsTest.php:17-18`).
2. `Tests\Feature\CreateApiTokenTest::test_api_tokens_can_be_created` — API support is not enabled (`tests/Feature/CreateApiTokenTest.php:16-17`).
3. `Tests\Feature\DeleteApiTokenTest::test_api_tokens_can_be_deleted` — API support is not enabled (`tests/Feature/DeleteApiTokenTest.php:17-18`).
4. `Tests\Feature\RegistrationTest::test_registration_screen_cannot_be_rendered_if_support_is_disabled` — registration is enabled, so the disabled-feature scenario skips (`tests/Feature/RegistrationTest.php:25-28`).

These are conditional feature skips, not failures. They reflect the app's current feature configuration and do not establish that the skipped behavior passes.

### Initial result-cache attempt

The first fully guarded execution reached all 31 methods, then PHPUnit exited 255 while persisting its result cache: `DefaultResultCache` reported that the repository directory did not exist or could not be created. This occurred after the test progress reached `31 / 31`; it is a PHPUnit execution-environment error, not a test failure. The successful baseline run was repeated with `--do-not-cache-result`; its complete actual output and exit code 0 are the evidence file linked above.

## 8. Baseline metrics and comparisons

| Measurement | Task 4.2 result | Notes |
|---|---:|---|
| Test files | 15 | Source inventory: 14 Feature, 1 Unit |
| Declared test methods | 31 | Source declarations, not execution count |
| Tests reported by PHPUnit | 31 | Existing Unit + Feature suites |
| Assertions | 43 | PHPUnit summary |
| Failures / errors | 0 / 0 | Final cache-disabled run |
| Skips / risky | 4 / 30 | Raw PHPUnit categories; may overlap |
| Execution time | 2.639 sec | PHPUnit reported |
| Peak memory | 52.00 MB | PHPUnit reported |
| Coverage | Not Measured | No coverage collection was requested or enabled |
| Query count / response timing | Not Measured | No query instrumentation or comparable request benchmark |
| Database driver / target | SQLite / `:memory:` | Runtime guard passed before tests |

## 9. Limitations

- SQLite results do not validate MySQL locking, isolation, concurrency, or vendor-specific SQL behavior. No MySQL connection or concurrency test was run.
- The risky handler warnings remain unexplained beyond their common PHPUnit message; they should be investigated separately before treating this suite as clean.
- Four feature-conditional scenarios were skipped as listed above.
- No tests were added or modified; no application behavior was changed. No coverage, query count, or request timing was measured.
- The first result-cache persistence attempt had exit code 255 after test execution; the reported baseline is the second run with PHPUnit result caching disabled.

## 10. Final Git status and cleanup

After execution, `.env.testing`, the temporary runtime guard, and the unique cache override were absent. The original `.env` hash was unchanged. The branch and HEAD remain `audit-improvements` and `e0b479a234c2088c04d8c99deadd18b4b13dd696`. Pre-existing changes remain: modified `public/build/manifest.json`; untracked `.agents/`, `AGENTS.md`, `docs/`, and `skills-lock.json`. Task 4.2 adds the two evidence files and updates `docs/TESTING_REPORT.md`; no application or existing test files were modified.
