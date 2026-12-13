<?php

declare(strict_types=1);

use App\Models\User;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Facades\Route;
use Symfony\Component\HttpKernel\Exception\HttpException;

const EXCEPTION_RENDERING_SERVER_ERROR_MESSAGE = 'Terjadi kesalahan pada server. Silakan coba lagi nanti.';

describe('Exception Rendering', function () {
    it('renders 404 for non-existent API route', function () {
        $this->getJson('/api/nonexistent')
            ->assertStatus(404)
            ->assertJson([
                'success' => false,
                'message' => 'Rute tidak ditemukan.',
            ]);
    });

    it('renders 401 for unauthenticated API request', function () {
        $this->getJson('/api/user')
            ->assertStatus(401)
            ->assertJson([
                'success' => false,
                'message' => 'Anda belum terautentikasi.',
            ]);
    });

    it('renders 403 for token without required ability', function () {
        $user = User::factory()->create();
        $token = $user->createToken('limited', ['some:other:ability']);

        $this->withHeader('Authorization', 'Bearer '.$token->plainTextToken)
            ->getJson('/api/user')
            ->assertStatus(403)
            ->assertJson([
                'success' => false,
                'message' => 'Anda tidak memiliki izin untuk mengakses resource ini.',
            ]);
    });

    it('renders 422 with structured validation errors', function () {
        $this->postJson('/api/auth/login', [])
            ->assertStatus(422)
            ->assertJsonPath('success', false)
            ->assertJsonPath('message', 'Data yang diberikan tidak valid.')
            ->assertJsonStructure([
                'success',
                'message',
                'errors' => ['username', 'password'],
            ]);
    });

    it('renders invalid credentials with the API error envelope', function () {
        $this->postJson('/api/auth/login', [
            'username' => 'missing-admin',
            'password' => 'password',
        ])->assertStatus(401)
            ->assertJson([
                'success' => false,
                'message' => 'Username atau password salah.',
            ]);
    });

    it('does not expose raw messages from unmapped HTTP exceptions', function () {
        Route::get('/api/http-exception-probe', fn () => throw new HttpException(418, 'Internal English detail'));

        $this->getJson('/api/http-exception-probe')
            ->assertStatus(418)
            ->assertJson([
                'success' => false,
                'message' => 'Terjadi kesalahan.',
                'errors' => null,
            ]);
    });

    it('renders an unexpected exception as a 500 envelope without details when debug is off', function () {
        config(['app.debug' => false]);
        Route::get('/api/runtime-exception-probe', fn () => throw new RuntimeException('Secret database detail'));

        $response = $this->getJson('/api/runtime-exception-probe')
            ->assertStatus(500)
            ->assertExactJson([
                'success' => false,
                'message' => EXCEPTION_RENDERING_SERVER_ERROR_MESSAGE,
                'errors' => null,
            ]);

        expect($response->getContent())->not->toContain('Secret database detail');
    });

    it('adds exception details under meta.debug only when debug is on', function () {
        config(['app.debug' => true]);
        Route::get('/api/runtime-exception-probe', fn () => throw new RuntimeException('Secret database detail'));

        $response = $this->getJson('/api/runtime-exception-probe')
            ->assertStatus(500)
            ->assertJsonPath('success', false)
            ->assertJsonPath('message', EXCEPTION_RENDERING_SERVER_ERROR_MESSAGE)
            ->assertJsonPath('errors', null)
            ->assertJsonPath('meta.debug.exception', RuntimeException::class)
            ->assertJsonPath('meta.debug.message', 'Secret database detail')
            ->assertJsonPath('meta.debug.file', __FILE__)
            ->assertJsonStructure(['meta' => ['debug' => ['exception', 'message', 'file', 'line']]]);

        expect($response->json('meta.debug.line'))->toBeInt()
            ->and($response->json())->not->toHaveKey('trace')
            ->and($response->json('meta.debug'))->not->toHaveKey('trace');
    });

    it('renders abort(500) with the server error message', function () {
        Route::get('/api/abort-probe', fn () => abort(500, 'Internal English detail'));

        $this->getJson('/api/abort-probe')
            ->assertStatus(500)
            ->assertExactJson([
                'success' => false,
                'message' => EXCEPTION_RENDERING_SERVER_ERROR_MESSAGE,
                'errors' => null,
            ]);
    });

    it('renders 503 with its own message and keeps the exception headers', function () {
        Route::get('/api/unavailable-probe', fn () => throw new HttpException(503, 'Service Unavailable', null, ['Retry-After' => 120]));

        $this->getJson('/api/unavailable-probe')
            ->assertStatus(503)
            ->assertHeader('Retry-After', '120')
            ->assertExactJson([
                'success' => false,
                'message' => 'Layanan sedang tidak tersedia. Silakan coba lagi nanti.',
                'errors' => null,
            ]);
    });

    it('renders 405 with an Allow header listing the supported methods', function () {
        $response = $this->deleteJson('/api/auth/login')
            ->assertStatus(405)
            ->assertHeader('Allow')
            ->assertJson([
                'success' => false,
                'message' => 'Metode HTTP tidak diizinkan.',
            ]);

        expect($response->headers->get('Allow'))->toContain('POST');
    });

    it('renders 413 when the request body exceeds post_max_size', function () {
        $postMaxSize = ini_parse_quantity((string) ini_get('post_max_size'));

        expect($postMaxSize)->toBeGreaterThan(0);

        $this->call('POST', '/api/auth/login', server: [
            'CONTENT_LENGTH' => (string) ($postMaxSize + 1),
            'HTTP_ACCEPT' => 'application/json',
        ])->assertStatus(413)
            ->assertJson([
                'success' => false,
                'message' => 'Ukuran data yang dikirim terlalu besar.',
            ]);
    });

    it('passes a custom limiter response thrown by middleware through unchanged', function () {
        config(['app.debug' => false]);
        RateLimiter::for('http-response-probe', fn () => Limit::perMinute(1)
            ->response(fn () => response()->json(['custom' => 'payload'], 409)));
        Route::get('/api/http-response-probe', fn () => 'unreachable')
            ->middleware('throttle:http-response-probe');

        $this->getJson('/api/http-response-probe')->assertOk();

        $this->getJson('/api/http-response-probe')
            ->assertStatus(409)
            ->assertExactJson(['custom' => 'payload']);
    });

    it('renders an AuthorizationException as 403', function () {
        Route::get('/api/authorization-probe', fn () => throw new AuthorizationException('Internal English detail'));

        $this->getJson('/api/authorization-probe')
            ->assertStatus(403)
            ->assertExactJson([
                'success' => false,
                'message' => 'Anda tidak memiliki izin untuk mengakses resource ini.',
                'errors' => null,
            ]);
    });
});
