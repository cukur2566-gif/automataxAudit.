<?php

declare(strict_types=1);

// Configuration-only probe. It does not bootstrap Laravel or open a connection.
$root = dirname(__DIR__, 2);
require $root.'/vendor/autoload.php';

$failures = [];
$expect = static function (bool $condition, string $message) use (&$failures): void {
    if (! $condition) {
        $failures[] = $message;
    }
};

$expect(getenv('APP_ENV') === 'testing', 'APP_ENV is not testing');
$expect(getenv('DB_CONNECTION') === 'sqlite', 'DB_CONNECTION is not sqlite');
$expect(getenv('DB_DATABASE') === ':memory:', 'DB_DATABASE is not :memory:');
$expect(getenv('DB_URL') === false || getenv('DB_URL') === '', 'DB_URL is present');
$expect(getenv('APP_CONFIG_CACHE') !== false, 'APP_CONFIG_CACHE is not pinned');

// Construct (but do not boot) the application so Laravel path helpers work.
// No provider, dotenv loader, or database connection is started here.
$app = new Illuminate\Foundation\Application($root);

$xml = simplexml_load_file($root.'/phpunit.xml');
$expect($xml !== false, 'phpunit.xml could not be parsed');
if ($xml !== false) {
    $phpEnv = $xml->php->env;
    $xmlValues = [];
    foreach ($phpEnv as $item) {
        $xmlValues[(string) $item['name']] = (string) $item['value'];
    }
    $expect(($xmlValues['DB_CONNECTION'] ?? null) === 'sqlite', 'phpunit.xml does not declare sqlite');
    $expect(($xmlValues['DB_DATABASE'] ?? null) === ':memory:', 'phpunit.xml does not declare :memory:');
}

$database = require $root.'/config/database.php';
$expect($database['default'] === 'sqlite', 'Effective default database is not sqlite');
$expect($database['connections']['sqlite']['database'] === ':memory:', 'Effective sqlite database is not :memory:');
$expect($database['connections']['sqlite']['url'] === null, 'Effective sqlite URL is not null');

if ($failures !== []) {
    fwrite(STDERR, "FAIL\n- ".implode("\n- ", $failures)."\n");
    exit(1);
}

fwrite(STDOUT, "PASS: controlled environment and evaluated database config target sqlite :memory:.\n");
fwrite(STDOUT, "PASS: phpunit.xml declares sqlite :memory:.\n");
fwrite(STDOUT, "PASS: DB_URL absent; no Laravel application bootstrap or database connection performed.\n");
