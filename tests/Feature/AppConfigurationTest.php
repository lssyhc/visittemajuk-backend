<?php

declare(strict_types=1);

it('provides a 32-byte application key for encryption in tests', function () {
    $key = (string) config('app.key');

    expect($key)->toStartWith('base64:');

    $decoded = base64_decode(substr($key, strlen('base64:')), true);

    expect($decoded)->toBeString()
        ->and(strlen($decoded))->toBe(32)
        ->and(decrypt(encrypt('test value')))->toBe('test value');
});

it('defaults to Indonesian with English as the fallback locale', function () {
    $keys = ['APP_LOCALE', 'APP_FALLBACK_LOCALE'];
    $previous = [];
    $previousEnv = array_intersect_key($_ENV, array_flip($keys));
    $previousServer = array_intersect_key($_SERVER, array_flip($keys));

    foreach ($keys as $key) {
        $previous[$key] = getenv($key);
        putenv($key);
        unset($_ENV[$key], $_SERVER[$key]);
    }

    try {
        $app = require config_path('app.php');

        expect($app['locale'])->toBe('id')
            ->and($app['fallback_locale'])->toBe('en');
    } finally {
        foreach ($previous as $key => $value) {
            if (is_string($value)) {
                putenv($key.'='.$value);
            }
        }

        $_ENV = array_replace($_ENV, $previousEnv);
        $_SERVER = array_replace($_SERVER, $previousServer);
    }
});
