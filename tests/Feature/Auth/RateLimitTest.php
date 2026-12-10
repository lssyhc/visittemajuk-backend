<?php

declare(strict_types=1);

use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Route;
use Illuminate\Testing\TestResponse;

function attemptRateLimitedLogin(string $clientIp, mixed $username, ?string $proxyIp = null): TestResponse
{
    $test = test();

    if ($proxyIp === null) {
        $test->withServerVariables(['REMOTE_ADDR' => $clientIp])
            ->withoutHeader('X-Forwarded-For');
    } else {
        $test->withServerVariables(['REMOTE_ADDR' => $proxyIp])
            ->withHeader('X-Forwarded-For', $clientIp);
    }

    return $test->postJson('/api/auth/login', [
        'username' => $username,
        'password' => 'wrong-password',
    ]);
}

describe('Trusted proxies', function () {
    beforeEach(function () {
        Route::middleware('api')->get('/api/testing/client-ip', fn (Request $request): array => [
            'ip' => $request->ip(),
        ]);
    });

    it('reads trusted proxies from TRUSTED_PROXIES', function (?string $value) {
        $previous = getenv('TRUSTED_PROXIES');

        putenv('TRUSTED_PROXIES');
        unset($_ENV['TRUSTED_PROXIES'], $_SERVER['TRUSTED_PROXIES']);

        try {
            if ($value !== null) {
                putenv('TRUSTED_PROXIES='.$value);
            }

            expect(require config_path('trustedproxy.php'))->toBe(['proxies' => $value]);
        } finally {
            putenv('TRUSTED_PROXIES');

            if (is_string($previous)) {
                putenv('TRUSTED_PROXIES='.$previous);
            }
        }
    })->with([
        'list' => ['10.0.0.5,172.16.0.0/12'],
        'unset' => [null],
    ]);

    it('documents an empty TRUSTED_PROXIES in the environment example', function () {
        expect(file_get_contents(base_path('.env.example')))->toContain("\nTRUSTED_PROXIES=\n");
    });

    it('ignores X-Forwarded-For when no proxy is trusted', function (?string $proxies) {
        config(['trustedproxy.proxies' => $proxies]);

        $this->withServerVariables(['REMOTE_ADDR' => '10.0.0.5'])
            ->withHeader('X-Forwarded-For', '203.0.113.7')
            ->getJson('/api/testing/client-ip')
            ->assertOk()
            ->assertJsonPath('ip', '10.0.0.5');
    })->with([
        'unset' => [null],
        'empty string' => [''],
    ]);

    it('reads the client ip from X-Forwarded-For only for trusted proxies', function () {
        config(['trustedproxy.proxies' => '10.0.0.0/8']);

        $this->withServerVariables(['REMOTE_ADDR' => '10.0.0.5'])
            ->withHeader('X-Forwarded-For', '203.0.113.7')
            ->getJson('/api/testing/client-ip')
            ->assertOk()
            ->assertJsonPath('ip', '203.0.113.7');

        $this->withServerVariables(['REMOTE_ADDR' => '198.51.100.9'])
            ->withHeader('X-Forwarded-For', '1.2.3.4')
            ->getJson('/api/testing/client-ip')
            ->assertOk()
            ->assertJsonPath('ip', '198.51.100.9');
    });

    it('does not let one client behind a trusted proxy lock out another', function () {
        config(['trustedproxy.proxies' => '10.0.0.0/8']);
        User::factory()->create(['username' => 'admin']);

        for ($i = 0; $i < 5; $i++) {
            attemptRateLimitedLogin('203.0.113.7', 'admin', proxyIp: '10.0.0.5')->assertUnauthorized();
        }

        attemptRateLimitedLogin('203.0.113.7', 'admin', proxyIp: '10.0.0.5')->assertTooManyRequests();
        attemptRateLimitedLogin('203.0.113.8', 'admin', proxyIp: '10.0.0.5')->assertUnauthorized();
    });
});

describe('Rate Limiting', function () {
    it('throttles login after 5 attempts', function () {
        User::factory()->create([
            'username' => 'admin',
        ]);

        for ($i = 0; $i < 5; $i++) {
            $this->postJson('/api/auth/login', [
                'username' => 'admin',
                'password' => 'wrong-password',
            ]);
        }

        $this->postJson('/api/auth/login', [
            'username' => 'admin',
            'password' => 'wrong-password',
        ])->assertStatus(429)
            ->assertHeader('Retry-After')
            ->assertJsonPath('success', false)
            ->assertJsonPath('message', 'Terlalu banyak percobaan. Silakan coba lagi nanti.');
    });

    it('reports the login limiter in the 429 rate limit headers', function () {
        User::factory()->create(['username' => 'admin']);

        for ($i = 0; $i < 5; $i++) {
            attemptRateLimitedLogin('198.51.100.40', 'admin')->assertUnauthorized();
        }

        attemptRateLimitedLogin('198.51.100.40', 'admin')
            ->assertTooManyRequests()
            ->assertHeader('Retry-After')
            ->assertHeader('X-RateLimit-Limit', '5')
            ->assertHeader('X-RateLimit-Remaining', '0')
            ->assertHeader('X-RateLimit-Reset')
            ->assertJsonPath('success', false)
            ->assertJsonPath('message', 'Terlalu banyak percobaan. Silakan coba lagi nanti.');
    });

    it('keeps other usernames from the same ip usable after one is throttled', function () {
        User::factory()->create(['username' => 'admin']);
        User::factory()->create(['username' => 'editor']);

        for ($i = 0; $i < 5; $i++) {
            attemptRateLimitedLogin('198.51.100.20', 'admin')->assertUnauthorized();
        }

        attemptRateLimitedLogin('198.51.100.20', 'admin')->assertTooManyRequests();
        attemptRateLimitedLogin('198.51.100.20', 'editor')->assertUnauthorized();
    });

    it('limits attempts per account across ips and collation variants', function () {
        User::factory()->create(['username' => 'admin']);

        $variants = ['admin', 'ADMIN', 'admín', 'ａｄｍｉｎ', "ad\u{200B}min"];

        for ($i = 0; $i < 10; $i++) {
            attemptRateLimitedLogin('198.51.100.'.($i + 1), $variants[$i % count($variants)])->assertUnauthorized();
        }

        attemptRateLimitedLogin('198.51.100.11', 'Admin')
            ->assertTooManyRequests()
            ->assertHeader('Retry-After')
            ->assertJsonPath('success', false)
            ->assertJsonPath('message', 'Terlalu banyak percobaan. Silakan coba lagi nanti.');
    });

    it('limits attempts per unknown username across ips', function () {
        for ($i = 0; $i < 10; $i++) {
            attemptRateLimitedLogin('198.51.100.'.($i + 1), 'ghost')->assertUnauthorized();
        }

        attemptRateLimitedLogin('198.51.100.11', 'ghost')->assertTooManyRequests();
    });

    it('rejects a non-string or empty username with 422', function (mixed $username) {
        attemptRateLimitedLogin('198.51.100.30', $username)->assertUnprocessable();
    })->with([
        'array' => [['x']],
        'empty string' => [''],
        'whitespace' => ['   '],
    ]);
});
