<?php

declare(strict_types=1);

use App\Models\User;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Route;
use Laravel\Sanctum\PersonalAccessToken;

/**
 * Loads a config file with the given environment variable unset, or set to $value.
 *
 * @return array<string, mixed>
 */
function requireConfigWithEnv(string $file, string $key, ?string $value): array
{
    $previous = getenv($key);
    $previousEnv = $_ENV[$key] ?? null;
    $previousServer = $_SERVER[$key] ?? null;

    putenv($key);
    unset($_ENV[$key], $_SERVER[$key]);

    try {
        if ($value !== null) {
            putenv($key.'='.$value);
        }

        return require config_path($file);
    } finally {
        putenv($key);

        if (is_string($previous)) {
            putenv($key.'='.$previous);
        }

        if ($previousEnv !== null) {
            $_ENV[$key] = $previousEnv;
        }

        if ($previousServer !== null) {
            $_SERVER[$key] = $previousServer;
        }
    }
}

describe('Session configuration', function () {
    it('defaults the session driver to array', function () {
        expect(requireConfigWithEnv('session.php', 'SESSION_DRIVER', null)['driver'])->toBe('array');
    });

    it('lets SESSION_DRIVER override the session driver', function () {
        expect(requireConfigWithEnv('session.php', 'SESSION_DRIVER', 'file')['driver'])->toBe('file');
    });

    it('sets SESSION_DRIVER to array in the environment example', function () {
        $values = Dotenv\Dotenv::parse((string) file_get_contents(base_path('.env.example')));

        expect($values['SESSION_DRIVER'] ?? null)->toBe('array');
    });

    it('does not register the Sanctum CSRF cookie route', function () {
        expect(Route::has('sanctum.csrf-cookie'))->toBeFalse();

        $this->getJson('/sanctum/csrf-cookie')
            ->assertNotFound()
            ->assertJsonPath('success', false)
            ->assertJsonPath('message', 'Rute tidak ditemukan.');
    });
});

describe('Sanctum token expiration', function () {
    it('falls back to 1440 minutes for a missing or invalid SANCTUM_TOKEN_EXPIRATION', function (?string $value) {
        expect(requireConfigWithEnv('sanctum.php', 'SANCTUM_TOKEN_EXPIRATION', $value)['expiration'])->toBe(1440);
    })->with([
        'unset' => [null],
        'empty' => [''],
        'null' => ['null'],
        '(null)' => ['(null)'],
        'zero' => ['0'],
        'negative' => ['-5'],
        'text' => ['abc'],
        'decimal' => ['1.5'],
        'scientific notation' => ['1e3'],
        'above PHP_INT_MAX' => ['99999999999999999999'],
    ]);

    it('uses a positive whole number of minutes from SANCTUM_TOKEN_EXPIRATION', function () {
        expect(requireConfigWithEnv('sanctum.php', 'SANCTUM_TOKEN_EXPIRATION', '30')['expiration'])->toBe(30);
    });

    it('keeps a freshly issued token valid when SANCTUM_TOKEN_EXPIRATION is empty', function () {
        config(['sanctum.expiration' => requireConfigWithEnv('sanctum.php', 'SANCTUM_TOKEN_EXPIRATION', '')['expiration']]);
        $this->freezeSecond();

        User::factory()->create(['username' => 'admin', 'role' => User::ROLE_ADMIN]);

        $token = (string) $this->postJson('/api/auth/login', [
            'username' => 'admin',
            'password' => 'password',
        ])->assertOk()->json('data.token');

        $issuedAt = now();
        $accessToken = PersonalAccessToken::findToken($token);

        expect($accessToken?->expires_at?->equalTo($issuedAt->copy()->addMinutes(1440)))->toBeTrue();

        $this->travel(1)->seconds();
        Auth::forgetGuards();

        $this->withToken($token)->getJson('/api/user')->assertOk();
    });
});

describe('API token pruning', function () {
    it('deletes the token with the lowest id when created_at ties', function () {
        $this->freezeSecond();
        $user = User::factory()->create();

        $tokenIds = collect(range(1, 5))
            ->map(fn (): int => $user->createApiToken()->accessToken->getKey());

        $user->createApiToken();

        expect($user->tokens()->where('name', User::API_TOKEN_NAME)->count())->toBe(5)
            ->and(DB::table('personal_access_tokens')->where('id', $tokenIds->min())->exists())->toBeFalse()
            ->and(DB::table('personal_access_tokens')->whereIn('id', $tokenIds->slice(1))->count())->toBe(4);
    });
});
