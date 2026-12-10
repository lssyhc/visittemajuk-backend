<?php

declare(strict_types=1);

describe('CORS configuration', function () {
    it('allows Vite development and preview origins only on API paths', function () {
        $frontendUrls = getenv('FRONTEND_URLS');
        $previousEnv = $_ENV['FRONTEND_URLS'] ?? null;
        $previousServer = $_SERVER['FRONTEND_URLS'] ?? null;

        putenv('FRONTEND_URLS');
        unset($_ENV['FRONTEND_URLS'], $_SERVER['FRONTEND_URLS']);

        try {
            $cors = require config_path('cors.php');

            expect($cors['allowed_origins'])->toContain('http://localhost:5173')
                ->and($cors['allowed_origins'])->toContain('http://127.0.0.1:5173')
                ->and($cors['allowed_origins'])->toContain('http://localhost:4173')
                ->and($cors['allowed_origins'])->toContain('http://127.0.0.1:4173')
                ->and($cors['paths'])->toBe(['api/*']);
        } finally {
            if (is_string($frontendUrls)) {
                putenv('FRONTEND_URLS='.$frontendUrls);
            }

            if ($previousEnv !== null) {
                $_ENV['FRONTEND_URLS'] = $previousEnv;
            }

            if ($previousServer !== null) {
                $_SERVER['FRONTEND_URLS'] = $previousServer;
            }
        }
    });

    it('documents both localhost and 127 vite origins in the environment example', function () {
        $environmentExample = file_get_contents(base_path('.env.example'));

        $values = Dotenv\Dotenv::parse($environmentExample);

        expect(explode(',', $values['FRONTEND_URLS'] ?? ''))->toContain(
            'http://localhost:5173',
            'http://127.0.0.1:5173',
            'http://localhost:4173',
            'http://127.0.0.1:4173',
        )->and($values)->not->toHaveKey('FRONTEND_URL');
    });
});
