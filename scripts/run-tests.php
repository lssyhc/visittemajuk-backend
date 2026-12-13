<?php

declare(strict_types=1);

use Illuminate\Contracts\Console\Kernel;
use Illuminate\Support\Env;

require_once __DIR__.'/run-tests-env.php';

// Test runner used by `composer test`. Ensures `.env.testing` is in place, then
// unsets any host-shell env vars that would override the testing configuration
// before invoking the artisan test runner. Without this, a polluted dev shell
// (e.g. one that exports APP_ENV=local) silently wins against the immutable
// Dotenv loader and tests fail for environment reasons rather than code ones.

$root = dirname(__DIR__);
chdir($root);

$inDocker = getenv('DOCKER_CONTAINER') === 'true' || is_file('/.dockerenv');

$envFile = $root.'/.env.testing';
$template = $root.'/.env.testing.example';

if (! $inDocker && ! is_file($envFile) && is_file($template)) {
    copy($template, $envFile);
    fwrite(STDERR, '[test] copied .env.testing.example to .env.testing'.PHP_EOL);
}

// Drop every env var Laravel reads from so a polluted host shell can't
// silently override the testing configuration declared by phpunit.xml and .env.testing.
if (! $inDocker) {
    foreach (run_tests_wiped_env_keys() as $key) {
        unset($GLOBALS['_ENV'][$key], $GLOBALS['_SERVER'][$key]);
        putenv($key);
    }
}

passthru(escapeshellcmd(PHP_BINARY).' artisan config:clear --ansi', $clearStatus);

if ($clearStatus !== 0) {
    exit($clearStatus);
}

putenv('APP_ENV=testing');
$_ENV['APP_ENV'] = 'testing';
$_SERVER['APP_ENV'] = 'testing';

// Snapshot env right before preflight so anything loaded from phpunit.xml or
// .env.testing during preflight is cleared again before `artisan test` runs,
// while container-supplied env vars (in Docker) stay intact.
$envBeforePreflight = array_merge(getenv(), $_ENV);

if (! $inDocker) {
    foreach (run_tests_read_phpunit_env($root.'/phpunit.xml') as $key => $value) {
        putenv($key.'='.$value);
        $_ENV[$key] = $value;
        $_SERVER[$key] = $value;
    }
}

require_once $root.'/vendor/autoload.php';
$app = require $root.'/bootstrap/app.php';
$app->make(Kernel::class)->bootstrap();

$host = (string) config('database.connections.mysql.host');
$port = (int) config('database.connections.mysql.port');
$database = (string) config('database.connections.mysql.database');
$username = (string) config('database.connections.mysql.username');
$password = (string) config('database.connections.mysql.password');

try {
    $pdo = new PDO(
        sprintf('mysql:host=%s;port=%d;dbname=%s', $host, $port, $database),
        $username,
        $password,
        [PDO::ATTR_TIMEOUT => 3, PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION],
    );
    $pdo = null;
} catch (Throwable) {
    fwrite(STDERR, sprintf(
        '[test] MySQL testing database is unreachable at %s:%d/%s.%s',
        $host,
        $port,
        $database,
        PHP_EOL,
    ));
    if (! $inDocker) {
        fwrite(STDERR, '[test] Native tests use the database settings in phpunit.xml. To use Docker MySQL, run `composer test:docker`.'.PHP_EOL);
    }

    exit(1);
}

// Clear every env var introduced by the preflight so PHPUnit's phpunit.xml values
// win over .env.testing in the child `artisan test` process.
foreach (run_tests_env_keys_added_after($envBeforePreflight, array_merge(getenv(), $_ENV)) as $key) {
    Env::getRepository()->clear($key);
    unset($GLOBALS['_ENV'][$key], $GLOBALS['_SERVER'][$key]);
    putenv($key);
}

$args = array_slice($_SERVER['argv'] ?? [], 1);
$cmd = escapeshellcmd(PHP_BINARY).' artisan test'.($args === [] ? '' : ' '.implode(' ', array_map('escapeshellarg', $args)));

passthru($cmd, $testStatus);

exit($testStatus);
