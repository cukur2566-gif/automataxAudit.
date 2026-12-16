<?php

declare(strict_types=1);

if ($argc < 3) {
    fwrite(STDERR, "Usage: php run-isolated-phpunit.php OUTPUT_DIRECTORY [--no-evidence] TEST_PATH [TEST_PATH ...]\n");
    exit(64);
}

$root = getcwd();
$outputDirectory = $argv[1];
$disableEvidence = in_array('--no-evidence', $argv, true);
$testPaths = array_values(array_filter(array_slice($argv, 2), static fn (string $path): bool => $path !== '--no-evidence'));
$envFile = $root.'/.env.testing';

if (file_exists($envFile)) {
    fwrite(STDERR, "Refusing to overwrite an existing .env.testing.\n");
    exit(86);
}

if (! is_dir($outputDirectory) && ! mkdir($outputDirectory, 0777, true) && ! is_dir($outputDirectory)) {
    fwrite(STDERR, "Cannot create evidence output directory.\n");
    exit(86);
}

$tempBase = realpath(sys_get_temp_dir());
$taskRoot = $tempBase.DIRECTORY_SEPARATOR.'automataxaudit-app009-'.bin2hex(random_bytes(12));
$taskTemp = $taskRoot.'/temp';
$taskTmp = $taskRoot.'/tmp';
$storage = $taskRoot.'/storage';
$views = $storage.'/framework/views';
$configCache = $taskRoot.'/nonexistent-config-cache.php';
$verifier = $taskRoot.'/full-config-verifier.php';
$guard = $taskRoot.'/fail-closed-phpunit-guard.php';
$key = 'base64:'.base64_encode(random_bytes(32));

$environment = [
    'SystemRoot' => getenv('SystemRoot') ?: '',
    'PATH' => dirname(PHP_BINARY),
    'APP_ENV' => 'testing',
    'APP_KEY' => $key,
    'DB_CONNECTION' => 'sqlite',
    'DB_DATABASE' => ':memory:',
    'DB_URL' => '',
    'CACHE_STORE' => 'array',
    'SESSION_DRIVER' => 'array',
    'QUEUE_CONNECTION' => 'sync',
    'MAIL_MAILER' => 'array',
    'APP_CONFIG_CACHE' => $configCache,
    'LARAVEL_STORAGE_PATH' => $storage,
    'VIEW_COMPILED_PATH' => $views,
    'TEMP' => $taskTemp,
    'TMP' => $taskTmp,
];
if (! $disableEvidence) {
    $environment['AUDIT_EVIDENCE_DIR'] = realpath($outputDirectory);
} else {
    $environment['AUDIT_EVIDENCE_DISABLED'] = '1';
}

$originalEnvHash = hash_file('sha256', $root.'/.env');
$testExitCode = 0;

try {
    foreach ([$taskTemp, $taskTmp, $views, $storage.'/app/public', $storage.'/app/private'] as $directory) {
        if (! is_dir($directory) && ! mkdir($directory, 0777, true) && ! is_dir($directory)) {
            throw new RuntimeException('Could not create an isolated test directory.');
        }
    }

    file_put_contents($envFile, implode("\n", [
        'APP_ENV=testing',
        'APP_KEY='.$key,
        'DB_CONNECTION=sqlite',
        'DB_DATABASE=:memory:',
        'DB_URL=',
        'CACHE_STORE=array',
        'SESSION_DRIVER=array',
        'QUEUE_CONNECTION=sync',
        'MAIL_MAILER=array',
        'APP_CONFIG_CACHE='.$configCache,
        'LARAVEL_STORAGE_PATH='.$storage,
        'VIEW_COMPILED_PATH='.$views,
        '',
    ]), LOCK_EX);

    file_put_contents($verifier, <<<'PHP'
<?php
declare(strict_types=1);
$root = getcwd();
require $root.'/vendor/autoload.php';
$app = require $root.'/bootstrap/app.php';
$app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();
$storage = getenv('LARAVEL_STORAGE_PATH');
$checks = [
    'testing environment' => $app->environment() === 'testing',
    'default connection is sqlite' => config('database.default') === 'sqlite',
    'sqlite driver/database are isolated memory' => config('database.connections.sqlite.driver') === 'sqlite' && config('database.connections.sqlite.database') === ':memory:',
    'sqlite URL and DB_URL are empty' => empty(config('database.connections.sqlite.url')) && getenv('DB_URL') === '',
    'configuration cache is disabled and override absent' => ! $app->configurationIsCached() && ! file_exists((string) getenv('APP_CONFIG_CACHE')),
    'synthetic APP_KEY is valid' => is_string(config('app.key')) && str_starts_with(config('app.key'), 'base64:') && strlen(base64_decode(substr(config('app.key'), 7), true) ?: '') === 32,
    'array cache/session/mail and sync queue' => config('cache.default') === 'array' && config('session.driver') === 'array' && config('mail.default') === 'array' && config('queue.default') === 'sync',
    'storage and public disk root are task-local' => realpath(storage_path()) === realpath($storage) && str_starts_with(realpath(config('filesystems.disks.public.root')), realpath($storage)),
    'compiled views are task-local' => realpath(config('view.compiled')) === realpath(getenv('VIEW_COMPILED_PATH')),
    'PHP temp, TEMP, and TMP are task-local' => in_array(realpath(sys_get_temp_dir()), [realpath(getenv('TEMP')), realpath(getenv('TMP'))], true) && str_starts_with(realpath(getenv('TEMP')), realpath(dirname($storage))) && str_starts_with(realpath(getenv('TMP')), realpath(dirname($storage))),
];
foreach ($checks as $name => $passed) {
    fwrite($passed ? STDOUT : STDERR, ($passed ? 'PASS: ' : 'FAIL: ').$name."\n");
}
exit(in_array(false, $checks, true) ? 86 : 0);
PHP);

    file_put_contents($guard, <<<'PHP'
<?php
declare(strict_types=1);
$root = getcwd();
$checks = [
    'testing process environment' => getenv('APP_ENV') === 'testing',
    'SQLite memory and empty URL' => getenv('DB_CONNECTION') === 'sqlite' && getenv('DB_DATABASE') === ':memory:' && empty(getenv('DB_URL')),
    'synthetic key shape' => is_string(getenv('APP_KEY')) && str_starts_with(getenv('APP_KEY'), 'base64:') && strlen(base64_decode(substr(getenv('APP_KEY'), 7), true) ?: '') === 32,
    'task-local temp/storage/views exist' => is_dir((string) getenv('TEMP')) && is_dir((string) getenv('TMP')) && str_starts_with(realpath(getenv('TEMP')), realpath(dirname(getenv('LARAVEL_STORAGE_PATH')))) && str_starts_with(realpath(getenv('TMP')), realpath(dirname(getenv('LARAVEL_STORAGE_PATH')))) && is_dir((string) getenv('LARAVEL_STORAGE_PATH')) && is_dir((string) getenv('VIEW_COMPILED_PATH')),
    'config-cache override is nonexistent' => ! file_exists((string) getenv('APP_CONFIG_CACHE')),
    'phpunit XML declares SQLite memory' => preg_match('/<env name="DB_CONNECTION" value="sqlite"\s*\/>/', file_get_contents($root.'/phpunit.xml')) === 1 && preg_match('/<env name="DB_DATABASE" value=":memory:"\s*\/>/', file_get_contents($root.'/phpunit.xml')) === 1,
    'evidence mode matches runner option' => getenv('AUDIT_EVIDENCE_DISABLED') === '1'
        ? getenv('AUDIT_EVIDENCE_DIR') === false
        : is_dir((string) getenv('AUDIT_EVIDENCE_DIR')),
];
foreach ($checks as $name => $passed) {
    fwrite($passed ? STDOUT : STDERR, ($passed ? 'PASS: ' : 'FAIL: ').$name."\n");
}
if (in_array(false, $checks, true)) {
    fwrite(STDERR, "Fail-closed guard stopped before framework bootstrap.\n");
    exit(86);
}
require $root.'/vendor/autoload.php';
new Illuminate\Foundation\Application($root);
$database = require $root.'/config/database.php';
$checks = [
    'static default connection is sqlite' => $database['default'] === 'sqlite',
    'static sqlite config is memory with no URL' => $database['connections']['sqlite']['driver'] === 'sqlite' && $database['connections']['sqlite']['database'] === ':memory:' && empty($database['connections']['sqlite']['url']),
];
foreach ($checks as $name => $passed) {
    fwrite($passed ? STDOUT : STDERR, ($passed ? 'PASS: ' : 'FAIL: ').$name."\n");
}
if (in_array(false, $checks, true)) {
    exit(86);
}
PHP);

    $verifierResult = runChild([PHP_BINARY, $verifier], $environment, $root);
    file_put_contents($outputDirectory.'/configuration-verifier-output.txt', $verifierResult['output']);
    file_put_contents($outputDirectory.'/configuration-verifier-exit-code.txt', (string) $verifierResult['exit_code']);
    if ($verifierResult['exit_code'] !== 0) {
        throw new RuntimeException('Full Laravel configuration verifier failed; PHPUnit was not started.');
    }

    $command = [PHP_BINARY, $root.'/vendor/bin/phpunit', '--bootstrap='.$guard, '--do-not-cache-result', '--display-skipped', ...$testPaths];
    $testResult = runChild($command, $environment, $root);
    file_put_contents($outputDirectory.'/phpunit-output.txt', $testResult['output']);
    file_put_contents($outputDirectory.'/phpunit-exit-code.txt', (string) $testResult['exit_code']);
    fwrite(STDOUT, $testResult['output']);
    fwrite(STDOUT, 'PHPUnit exit code: '.$testResult['exit_code']."\n");
    $testExitCode = $testResult['exit_code'];
} finally {
    if (hash_file('sha256', $root.'/.env') !== $originalEnvHash) {
        fwrite(STDERR, "Original .env hash changed; investigate immediately.\n");
    }
    if (file_exists($envFile)) {
        unlink($envFile);
    }

    $resolvedTaskRoot = realpath($taskRoot);
    if ($resolvedTaskRoot !== false && str_starts_with($resolvedTaskRoot, $tempBase.DIRECTORY_SEPARATOR)) {
        removeTaskDirectory($resolvedTaskRoot, $tempBase);
    } elseif ($resolvedTaskRoot !== false) {
        fwrite(STDERR, "Refused to remove task directory outside TEMP.\n");
    }
}

exit($testExitCode);

/** @param list<string> $command @param array<string, string> $environment @return array{exit_code:int,output:string} */
function runChild(array $command, array $environment, string $workingDirectory): array
{
    $pipes = [];
    $process = proc_open($command, [1 => ['pipe', 'w'], 2 => ['pipe', 'w']], $pipes, $workingDirectory, $environment);
    if (! is_resource($process)) {
        throw new RuntimeException('Could not start an isolated PHP child process.');
    }

    $stdout = stream_get_contents($pipes[1]);
    $stderr = stream_get_contents($pipes[2]);
    fclose($pipes[1]);
    fclose($pipes[2]);

    return ['exit_code' => proc_close($process), 'output' => $stdout.$stderr];
}

function removeTaskDirectory(string $directory, string $tempBase): void
{
    if (! str_starts_with($directory, $tempBase.DIRECTORY_SEPARATOR)) {
        throw new RuntimeException('Refusing recursive cleanup outside TEMP.');
    }

    $iterator = new RecursiveIteratorIterator(
        new RecursiveDirectoryIterator($directory, FilesystemIterator::SKIP_DOTS),
        RecursiveIteratorIterator::CHILD_FIRST
    );

    foreach ($iterator as $item) {
        $item->isDir() ? rmdir($item->getPathname()) : unlink($item->getPathname());
    }
    rmdir($directory);
}
