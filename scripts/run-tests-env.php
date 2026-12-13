<?php

declare(strict_types=1);

/**
 * Host-shell environment variables cleared before native `composer test` runs so a
 * polluted dev shell cannot silently override phpunit.xml or .env.testing.
 *
 * @return list<string>
 */
function run_tests_wiped_env_keys(): array
{
    return [
        'APP_ENV', 'APP_KEY', 'APP_DEBUG', 'APP_URL',
        'APP_LOCALE', 'APP_FALLBACK_LOCALE', 'APP_FAKER_LOCALE', 'APP_MAINTENANCE_DRIVER',
        'DB_CONNECTION', 'DB_HOST', 'DB_PORT', 'DB_DATABASE', 'DB_USERNAME', 'DB_PASSWORD', 'DB_URL',
        'CACHE_STORE', 'QUEUE_CONNECTION', 'SESSION_DRIVER', 'BROADCAST_CONNECTION',
        'MAIL_MAILER', 'LOG_CHANNEL', 'LOG_STACK', 'LOG_LEVEL',
        'BCRYPT_ROUNDS', 'FILESYSTEM_DISK',
        'SANCTUM_STATEFUL_DOMAINS', 'SANCTUM_TOKEN_EXPIRATION',
        'FRONTEND_URLS', 'APP_NAME',
        'ADMIN_PASSWORD', 'TRUSTED_PROXIES',
    ];
}

/**
 * Reads <env name="..." value="..."/> entries from phpunit.xml so the native DB preflight
 * checks the same testing configuration that PHPUnit will apply.
 *
 * @return array<string, string>
 */
function run_tests_read_phpunit_env(string $phpunitXmlPath): array
{
    if (! is_file($phpunitXmlPath)) {
        return [];
    }

    $previousErrors = libxml_use_internal_errors(true);
    try {
        $dom = new DOMDocument;
        if (! $dom->load($phpunitXmlPath)) {
            return [];
        }

        $env = [];
        foreach ($dom->getElementsByTagName('env') as $node) {
            if (! $node instanceof DOMElement) {
                continue;
            }
            $name = $node->getAttribute('name');
            if ($name === '' || ! $node->hasAttribute('value')) {
                continue;
            }
            $env[$name] = $node->getAttribute('value');
        }

        return $env;
    } finally {
        libxml_clear_errors();
        libxml_use_internal_errors($previousErrors);
    }
}

/**
 * Returns environment variable names present in $afterEnv that were not present in
 * $beforeEnv, so preflight-loaded values can be cleared without stripping Docker env vars.
 *
 * @param  array<string, mixed>  $beforeEnv
 * @param  array<string, mixed>  $afterEnv
 * @return list<string>
 */
function run_tests_env_keys_added_after(array $beforeEnv, array $afterEnv): array
{
    $added = [];
    foreach (array_keys($afterEnv) as $key) {
        if (! is_string($key) || array_key_exists($key, $beforeEnv)) {
            continue;
        }
        $added[] = $key;
    }

    return $added;
}
