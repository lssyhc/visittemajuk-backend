<?php

declare(strict_types=1);

require_once dirname(__DIR__, 2).'/scripts/run-tests-env.php';

describe('run-tests.php environment helpers', function () {
    it('includes ADMIN_PASSWORD and TRUSTED_PROXIES in the native host wipe list', function () {
        $keys = run_tests_wiped_env_keys();

        expect($keys)->toContain('ADMIN_PASSWORD')
            ->toContain('TRUSTED_PROXIES')
            ->toContain('APP_ENV')
            ->toContain('DB_HOST');
    });

    it('reads <env> declarations from phpunit.xml and returns an empty list when missing', function () {
        $phpunitEnv = run_tests_read_phpunit_env(dirname(__DIR__, 2).'/phpunit.xml');

        expect($phpunitEnv['APP_ENV'] ?? null)->toBe('testing')
            ->and($phpunitEnv['DB_HOST'] ?? null)->toBe('127.0.0.1')
            ->and($phpunitEnv['DB_PORT'] ?? null)->toBe('3306')
            ->and($phpunitEnv['DB_DATABASE'] ?? null)->toBe('visittemajuk_test')
            ->and($phpunitEnv['CACHE_STORE'] ?? null)->toBe('array')
            ->and(run_tests_read_phpunit_env(dirname(__DIR__, 2).'/nonexistent-phpunit.xml'))->toBe([]);
    });

    it('identifies only keys added during preflight so Docker container env vars survive', function () {
        $before = [
            'PATH' => '/usr/bin',
            'DOCKER_CONTAINER' => 'true',
            'DB_HOST' => 'db',
        ];
        $after = [
            'PATH' => '/usr/bin',
            'DOCKER_CONTAINER' => 'true',
            'DB_HOST' => 'db',
            'APP_KEY' => '',
            'APP_LOCALE' => 'id',
            'CACHE_STORE' => 'array',
            'SESSION_DRIVER' => 'array',
        ];

        expect(run_tests_env_keys_added_after($before, $after))->toBe([
            'APP_KEY',
            'APP_LOCALE',
            'CACHE_STORE',
            'SESSION_DRIVER',
        ]);
    });
});
