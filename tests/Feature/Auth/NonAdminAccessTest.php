<?php

declare(strict_types=1);

use App\Models\User;
use Illuminate\Routing\Route;
use Illuminate\Support\Facades\Route as RouteFacade;
use Laravel\Sanctum\PersonalAccessToken;

describe('non-admin login', function () {
    it('refuses a viewer with the correct password without issuing a token', function () {
        $viewer = User::factory()->create(['username' => 'viewer', 'role' => 'viewer']);
        $viewer->createApiToken();
        $tokensBefore = $viewer->tokens()->count();

        $response = $this->postJson('/api/auth/login', [
            'username' => 'viewer',
            'password' => 'password',
        ]);

        $response->assertForbidden()
            ->assertExactJson([
                'success' => false,
                'message' => 'Akun ini tidak memiliki akses ke panel admin.',
                'errors' => null,
            ])
            ->assertJsonMissingPath('data.token');

        expect($viewer->tokens()->count())->toBe($tokensBefore);
    });

    it('answers a viewer with the wrong password exactly like an admin with the wrong password', function () {
        User::factory()->create(['username' => 'viewer', 'role' => 'viewer']);
        User::factory()->create(['username' => 'admin', 'role' => User::ROLE_ADMIN]);

        $viewerResponse = $this->postJson('/api/auth/login', [
            'username' => 'viewer',
            'password' => 'wrong-password',
        ]);
        $adminResponse = $this->postJson('/api/auth/login', [
            'username' => 'admin',
            'password' => 'wrong-password',
        ]);

        $viewerResponse->assertUnauthorized();
        $adminResponse->assertUnauthorized();
        expect($viewerResponse->getContent())->toBe($adminResponse->getContent());
    });
});

describe('non-admin token', function () {
    it('is refused on admin-only routes', function (string $method, string $uri) {
        $viewer = User::factory()->create(['role' => 'viewer']);
        $token = $viewer->createApiToken()->plainTextToken;

        $this->withToken($token)
            ->json($method, $uri)
            ->assertForbidden()
            ->assertJsonPath('success', false)
            ->assertJsonPath('message', 'Anda tidak memiliki izin untuk mengakses resource ini.');
    })->with([
        'user profile' => ['GET', '/api/user'],
        'token refresh' => ['POST', '/api/auth/refresh'],
        'password change' => ['PUT', '/api/auth/password'],
        'admin destinations' => ['GET', '/api/admin/destinations'],
        'site settings' => ['PUT', '/api/admin/site/settings'],
        'banner create' => ['POST', '/api/banners'],
    ]);

    it('does not run the controller when a write is refused', function () {
        $viewer = User::factory()->create(['role' => 'viewer']);

        $this->withToken($viewer->createApiToken()->plainTextToken)
            ->postJson('/api/banners', ['title' => 'Banner viewer'])
            ->assertForbidden();

        $this->assertDatabaseCount('banners', 0);
    });

    it('leaves the viewer tokens untouched when refresh is refused', function () {
        $viewer = User::factory()->create(['role' => 'viewer']);
        $token = $viewer->createApiToken();

        $this->withToken($token->plainTextToken)
            ->postJson('/api/auth/refresh')
            ->assertForbidden();

        expect(PersonalAccessToken::query()->whereKey($token->accessToken->id)->exists())->toBeTrue()
            ->and($viewer->tokens()->count())->toBe(1);
    });

    it('can still log out and revoke itself', function () {
        $viewer = User::factory()->create(['role' => 'viewer']);
        $token = $viewer->createApiToken();

        $this->withToken($token->plainTextToken)
            ->postJson('/api/auth/logout')
            ->assertOk();

        $this->assertDatabaseMissing('personal_access_tokens', [
            'id' => $token->accessToken->id,
        ]);
    });
});

describe('route registration', function () {
    it('requires the admin check on every route that requires the api:access ability', function () {
        $routes = collect(RouteFacade::getRoutes()->getRoutes())
            ->filter(fn (Route $route): bool => in_array('ability:api:access', $route->gatherMiddleware(), true));

        expect($routes)->not->toBeEmpty();

        $missing = $routes
            ->reject(fn (Route $route): bool => in_array('can:access-admin', $route->gatherMiddleware(), true))
            ->map(fn (Route $route): string => implode('|', $route->methods()).' '.$route->uri())
            ->values()
            ->all();

        expect($missing)->toBe([]);
    });

    it('keeps logout reachable without the admin check', function () {
        $logout = RouteFacade::getRoutes()->getByName('auth.logout');

        expect($logout)->not->toBeNull()
            ->and($logout->gatherMiddleware())->toContain('auth:sanctum')
            ->not->toContain('can:access-admin');
    });
});
