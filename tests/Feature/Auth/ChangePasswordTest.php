<?php

declare(strict_types=1);

use App\Models\User;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Hash;
use Laravel\Sanctum\PersonalAccessToken;
use Laravel\Sanctum\Sanctum;

describe('PUT /api/auth/password', function () {
    it('changes password and returns user with a new api token when current password is correct', function () {
        $user = User::factory()->create([
            'password' => Hash::make('old-secret-1234'),
        ]);

        $oldToken = $user->createApiToken();

        $response = $this->withHeader('Authorization', 'Bearer '.$oldToken->plainTextToken)
            ->putJson('/api/auth/password', [
                'current_password' => 'old-secret-1234',
                'password' => 'new-secret-1234',
                'password_confirmation' => 'new-secret-1234',
            ]);

        $response
            ->assertOk()
            ->assertJsonStructure([
                'success',
                'message',
                'data' => [
                    'user' => ['id', 'username', 'role', 'created_at', 'updated_at'],
                    'token',
                ],
            ])
            ->assertJsonPath('success', true)
            ->assertJsonPath('message', 'Password berhasil diperbarui.')
            ->assertJsonPath('data.user.id', $user->id)
            ->assertJsonPath('data.user.username', $user->username);

        $newPlainTextToken = (string) $response->json('data.token');
        expect($newPlainTextToken)->not->toBeEmpty()
            ->and($newPlainTextToken)->not->toBe($oldToken->plainTextToken);

        $this->assertTrue(Hash::check('new-secret-1234', $user->fresh()->password));
    });

    it('rejects wrong current password with 422 and keeps active tokens valid', function () {
        $user = User::factory()->create([
            'password' => Hash::make('correct-old-password'),
        ]);

        $currentToken = $user->createApiToken();
        $otherDeviceToken = $user->createApiToken();

        $this->withHeader('Authorization', 'Bearer '.$currentToken->plainTextToken)
            ->putJson('/api/auth/password', [
                'current_password' => 'WRONG-OLD-PASSWORD',
                'password' => 'new-password-1234',
                'password_confirmation' => 'new-password-1234',
            ])
            ->assertUnprocessable()
            ->assertJsonPath('success', false)
            ->assertJsonPath('errors.current_password.0', 'Password lama salah.');

        $this->assertTrue(Hash::check('correct-old-password', $user->fresh()->password));
        $this->assertDatabaseHas('personal_access_tokens', ['id' => $currentToken->accessToken->id]);
        $this->assertDatabaseHas('personal_access_tokens', ['id' => $otherDeviceToken->accessToken->id]);

        Auth::forgetGuards();
        $this->withHeader('Authorization', 'Bearer '.$currentToken->plainTextToken)
            ->getJson('/api/user')
            ->assertOk();

        Auth::forgetGuards();
        $this->withHeader('Authorization', 'Bearer '.$otherDeviceToken->plainTextToken)
            ->getJson('/api/user')
            ->assertOk();
    });

    it('rejects mismatched password confirmation', function () {
        $user = User::factory()->create([
            'password' => Hash::make('old-password'),
        ]);

        Sanctum::actingAs($user, ['api:access']);

        $this->putJson('/api/auth/password', [
            'current_password' => 'old-password',
            'password' => 'new-password-1234',
            'password_confirmation' => 'different-password-5678',
        ])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['password']);
    });

    it('rejects password shorter than 8 characters', function () {
        $user = User::factory()->create([
            'password' => Hash::make('old-password'),
        ]);

        Sanctum::actingAs($user, ['api:access']);

        $this->putJson('/api/auth/password', [
            'current_password' => 'old-password',
            'password' => 'short',
            'password_confirmation' => 'short',
        ])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['password']);
    });

    it('requires authentication', function () {
        $this->putJson('/api/auth/password', [
            'current_password' => 'whatever',
            'password' => 'whatever1234',
            'password_confirmation' => 'whatever1234',
        ])->assertUnauthorized();
    });

    it('revokes all previous tokens and issues a usable replacement token with api:access ability', function () {
        $user = User::factory()->create([
            'password' => Hash::make('original-password'),
        ]);
        $otherUser = User::factory()->create();

        $currentToken = $user->createApiToken();
        $otherDeviceToken = $user->createApiToken();
        $otherUserToken = $otherUser->createApiToken();

        $response = $this->withHeader('Authorization', 'Bearer '.$currentToken->plainTextToken)
            ->putJson('/api/auth/password', [
                'current_password' => 'original-password',
                'password' => 'updated-password',
                'password_confirmation' => 'updated-password',
            ])
            ->assertOk();

        $newPlainTextToken = (string) $response->json('data.token');
        $newAccessToken = PersonalAccessToken::findToken($newPlainTextToken);

        expect($newAccessToken)->not->toBeNull()
            ->and($newAccessToken?->abilities)->toBe(['api:access']);

        $this->assertDatabaseMissing('personal_access_tokens', ['id' => $currentToken->accessToken->id]);
        $this->assertDatabaseMissing('personal_access_tokens', ['id' => $otherDeviceToken->accessToken->id]);
        $this->assertDatabaseHas('personal_access_tokens', ['id' => $otherUserToken->accessToken->id]);

        Auth::forgetGuards();
        $this->withHeader('Authorization', 'Bearer '.$currentToken->plainTextToken)
            ->getJson('/api/user')
            ->assertUnauthorized();

        Auth::forgetGuards();
        $this->withHeader('Authorization', 'Bearer '.$otherDeviceToken->plainTextToken)
            ->getJson('/api/user')
            ->assertUnauthorized();

        Auth::forgetGuards();
        $this->withHeader('Authorization', 'Bearer '.$newPlainTextToken)
            ->getJson('/api/user')
            ->assertOk()
            ->assertJsonPath('data.id', $user->id);
    });
});
