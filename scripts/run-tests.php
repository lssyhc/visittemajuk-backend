<?php

declare(strict_types=1);
use Illuminate\Contracts\Console\Kernel;
use Illuminate\Support\Env;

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
// silently override the testing configuration that .env.testing declares.
if (! $inDocker) {
    $wipe = [
        'APP_ENV', 'APP_KEY', 'APP_DEBUG', 'APP_URL',
        'APP_LOCALE', 'APP_FALLBACK_LOCALE', 'APP_FAKER_LOCALE', 'APP_MAINTENANCE_DRIVER',
        'DB_CONNECTION', 'DB_HOST', 'DB_PORT', 'DB_DATABASE', 'DB_USERNAME', 'DB_PASSWORD', 'DB_URL',
        'CACHE_STORE', 'QUEUE_CONNECTION', 'SESSION_DRIVER', 'BROADCAST_CONNECTION',
        'MAIL_MAILER', 'LOG_CHANNEL', 'LOG_STACK', 'LOG_LEVEL',
        'BCRYPT_ROUNDS', 'FILESYSTEM_DISK',
        'SANCTUM_STATEFUL_DOMAINS', 'SANCTUM_TOKEN_EXPIRATION',
        'FRONTEND_URLS', 'APP_NAME',
    ];

    foreach ($wipe as $key) {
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

// Let PHPUnit supply these values after the preflight loads .env.testing.
Env::getRepository()->clear('APP_KEY');
Env::getRepository()->clear('APP_LOCALE');

$args = array_slice($_SERVER['argv'] ?? [], 1);
$cmd = escapeshellcmd(PHP_BINARY).' artisan test'.($args === [] ? '' : ' '.implode(' ', array_map('escapeshellarg', $args)));

passthru($cmd, $testStatus);

exit($testStatus);
