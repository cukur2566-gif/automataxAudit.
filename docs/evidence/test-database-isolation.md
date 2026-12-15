# Task 4.1 – Test Database Isolation Verification

## Decision

**READY FOR CONTROLLED SQLITE BASELINE TESTING**

This decision authorizes no test run by itself. Task 4.1 stopped after a configuration-only probe. The PHPUnit command below is a reproducible procedure for a later, explicitly approved baseline run; it was not executed as part of this verification.

## Scope and safeguards

- No application tests, migrations, or seeders were run.
- No database connection was opened. The probe did not bootstrap Laravel; it loaded Composer autoloading, constructed an unbooted Laravel application solely to provide path helpers, parsed `phpunit.xml`, and evaluated `config/database.php`.
- The probe ran as a fresh PHP process with its environment cleared. It received only `SystemRoot`, the PHP executable directory in `PATH`, `APP_ENV=testing`, `DB_CONNECTION=sqlite`, `DB_DATABASE=:memory:`, and an `APP_CONFIG_CACHE` path under the system temporary directory.
- `DB_URL` was absent from the process environment. No `.env` contents or credential values were read or printed.
- The original `.env`, application source, and existing tests were not modified.
- At inspection time, `bootstrap/cache/config.php` and `.env.testing` did not exist. These checks inspected paths only; they did not read `.env`.
- `phpunit.xml` declares `DB_CONNECTION=sqlite` and `DB_DATABASE=:memory:`. `config/database.php` uses `DB_URL` for each connection URL, so the future launch below explicitly sets it empty in both process environment and its temporary testing environment file.

## Actual probe evidence

The reviewed probe source is [isolation-probe.php](isolation-probe.php). It exited successfully and printed:

```text
PASS: controlled environment and evaluated database config target sqlite :memory:.
PASS: phpunit.xml declares sqlite :memory:.
PASS: DB_URL absent; no Laravel application bootstrap or database connection performed.
```

The configuration assertions observed `database.default = sqlite`, `database.connections.sqlite.database = :memory:`, and `database.connections.sqlite.url = null`. The probe's call to `config/database.php` was made after loading the composer autoloader and constructing `Illuminate\Foundation\Application` without bootstrapping providers or the dotenv loader. The PHP process had only the explicitly listed environment values, so it had no development database credentials available to read.

Additional environment evidence:

- PHP CLI: `8.2.12`.
- PHPUnit executable version: `11.5.42` (queried with `vendor/bin/phpunit --version`; no test was started).
- Initial probe launcher attempt stopped before PHP started because this PowerShell runtime lacks `ProcessStartInfo.ArgumentList`. The launcher was changed to the supported `Arguments` property.
- First PHP probe attempt failed before assertions completed because Laravel's `database_path()` helper needs an application container. The probe was updated to construct, but not boot, an application and then rerun; the successful output above is from that rerun.

## Reproducible configuration probe

Run from the project root in PowerShell. This repeats only the PHP configuration probe and does not run PHPUnit:

```powershell
$probe = (Resolve-Path 'docs/evidence/isolation-probe.php').Path
$php = (Get-Command php).Source
$start = [System.Diagnostics.ProcessStartInfo]::new()
$start.FileName = $php
$start.Arguments = '"' + $probe + '"'
$start.WorkingDirectory = (Get-Location).Path
$start.UseShellExecute = $false
$start.RedirectStandardOutput = $true
$start.RedirectStandardError = $true
$start.Environment.Clear()
$start.Environment['SystemRoot'] = $env:SystemRoot
$start.Environment['PATH'] = (Split-Path $php)
$start.Environment['APP_ENV'] = 'testing'
$start.Environment['DB_CONNECTION'] = 'sqlite'
$start.Environment['DB_DATABASE'] = ':memory:'
$start.Environment['APP_CONFIG_CACHE'] = (Join-Path $env:TEMP 'automataxaudit-no-config-cache.php')
$p = [System.Diagnostics.Process]::Start($start)
$out = $p.StandardOutput.ReadToEnd()
$err = $p.StandardError.ReadToEnd()
$p.WaitForExit()
$out
if ($err) { [Console]::Error.WriteLine($err) }
if ($p.ExitCode -ne 0) { exit $p.ExitCode }
```

## Proposed future PHPUnit launch procedure

Use this only after explicit approval to begin baseline testing. Run from the project root in PowerShell. The wrapper refuses to overwrite a pre-existing `.env.testing`, creates a temporary file containing only synthetic test settings, starts PHPUnit in a clean child environment, and removes the temporary file in `finally`. It also pins Laravel to a nonexistent config-cache file so any normal project config cache cannot supply database settings. The child working directory remains the project root, causing Laravel's testing environment loader to select the temporary `.env.testing` file. Do not omit the guard or environment settings.

```powershell
$project = (Get-Location).Path
$testingEnv = Join-Path $project '.env.testing'
if (Test-Path -LiteralPath $testingEnv) {
    throw 'Refusing to overwrite existing .env.testing; review it before proceeding.'
}
$php = (Get-Command php).Source
$cacheOverride = Join-Path $env:TEMP ('automataxaudit-no-config-cache-' + [guid]::NewGuid().ToString('N') + '.php')
if (Test-Path -LiteralPath $cacheOverride) {
    throw 'Unexpected config-cache override path already exists.'
}
$testExitCode = 1

try {
    @(
        'APP_ENV=testing'
        'DB_CONNECTION=sqlite'
        'DB_DATABASE=:memory:'
        'DB_URL='
    ) | Set-Content -LiteralPath $testingEnv -Encoding ascii

    $start = [System.Diagnostics.ProcessStartInfo]::new()
    $start.FileName = $php
    $start.Arguments = '"' + (Join-Path $project 'vendor\bin\phpunit') + '"'
    $start.WorkingDirectory = $project
    $start.UseShellExecute = $false
    $start.Environment.Clear()
    $start.Environment['SystemRoot'] = $env:SystemRoot
    $start.Environment['PATH'] = (Split-Path $php)
    $start.Environment['APP_ENV'] = 'testing'
    $start.Environment['DB_CONNECTION'] = 'sqlite'
    $start.Environment['DB_DATABASE'] = ':memory:'
    $start.Environment['DB_URL'] = ''
    $start.Environment['APP_CONFIG_CACHE'] = $cacheOverride
    $p = [System.Diagnostics.Process]::Start($start)
    $p.WaitForExit()
    $testExitCode = $p.ExitCode
}
finally {
    if (Test-Path -LiteralPath $testingEnv) {
        Remove-Item -LiteralPath $testingEnv
    }
}
exit $testExitCode
```

The PHPUnit XML also declares SQLite `:memory:`. The wrapper repeats these settings at process level so PHPUnit's non-forced XML environment entries cannot replace them, and it suppresses inherited `DB_URL` and all inherited development credentials. The temporary `.env.testing` prevents Laravel from loading the original `.env` while resolving application configuration. The separate config-cache override prevents cached application configuration from superseding those values.

## Limits

This is a configuration-isolation result, not evidence that tests pass, that SQLite migrations are compatible, or that the full PHPUnit lifecycle connects only to SQLite. Those outcomes remain unmeasured until a controlled test run is explicitly approved. No tests were run and no test counts, query counts, or timing measurements are claimed here.
