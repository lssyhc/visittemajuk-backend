<?php

declare(strict_types=1);

use App\Models\Destination;
use App\Models\User;
use Illuminate\Support\Facades\Gate;
use Laravel\Sanctum\Sanctum;

describe('Gate view ability', function () {
    it('denies view on a model without a policy for an admin', function () {
        $admin = User::factory()->create();

        expect(Gate::forUser($admin)->allows('view', new Destination))->toBeFalse();
    });

    it('denies view on a model without a policy for a guest', function () {
        expect(Gate::forUser(null)->allows('view', new Destination))->toBeFalse();
    });

    it('denies a guest viewing an unsaved user', function () {
        expect(Gate::forUser(null)->allows('view', new User))->toBeFalse();
    });

    it('allows a user to view their own account', function () {
        $admin = User::factory()->create();

        expect(Gate::forUser($admin)->allows('view', $admin))->toBeTrue();
    });

    it('denies a user viewing another account', function () {
        $admin = User::factory()->create();
        $other = User::factory()->create();

        expect(Gate::forUser($admin)->allows('view', $other))->toBeFalse();
    });

    it('lets an authenticated admin read their own profile', function () {
        $admin = User::factory()->create();

        Sanctum::actingAs($admin, ['api:access']);

        $this->getJson('/api/user')
            ->assertOk()
            ->assertJsonPath('data.id', $admin->id);
    });
});
