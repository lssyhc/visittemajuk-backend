<?php

declare(strict_types=1);

use App\Models\User;
use Illuminate\Support\Facades\DB;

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
