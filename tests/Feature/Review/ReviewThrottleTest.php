<?php

declare(strict_types=1);

use App\Models\Destination;
use App\Models\Review;
use Illuminate\Testing\TestResponse;

function createThrottledReviewDestination(): void
{
    Destination::query()->create([
        'slug' => 'pantai-temajuk',
        'title' => 'Pantai Temajuk',
        'description' => 'desc',
        'full_description' => 'full',
        'image' => 'https://example.test/img.jpg',
        'category' => 'Pantai',
        'price' => 'Rp 10.000',
        'location' => 'Temajuk',
        'open_hours' => '24 jam',
        'facilities' => [],
        'activities' => [],
        'tips' => [],
    ]);
}

function postValidReview(): TestResponse
{
    return test()->postJson('/api/reviews', [
        'name' => 'Rina Wijaya',
        'text' => 'Pantainya bersih.',
        'destination_slug' => 'pantai-temajuk',
        'rating' => 5,
    ]);
}

function postInvalidReview(): TestResponse
{
    return test()->postJson('/api/reviews', [
        'name' => 'Rina Wijaya',
        'text' => str_repeat('a', 513),
        'destination_slug' => 'pantai-temajuk',
        'rating' => 5,
    ]);
}

describe('POST /api/reviews throttle', function () {
    beforeEach(function () {
        createThrottledReviewDestination();
    });

    it('rejects the fourth valid review in a minute with Retry-After', function () {
        for ($i = 0; $i < 3; $i++) {
            postValidReview()->assertCreated();
        }

        postValidReview()
            ->assertTooManyRequests()
            ->assertHeader('Retry-After')
            ->assertJsonPath('success', false)
            ->assertJsonStructure(['success', 'message']);

        expect(Review::query()->count())->toBe(3);
    });

    it('does not count reviews rejected by validation', function () {
        for ($i = 0; $i < 5; $i++) {
            postInvalidReview()->assertUnprocessable()->assertJsonValidationErrors('text');
        }

        postValidReview()->assertCreated();
    });

    it('counts only saved reviews toward the limit', function () {
        postValidReview()->assertCreated();
        postValidReview()->assertCreated();

        for ($i = 0; $i < 3; $i++) {
            postInvalidReview()->assertUnprocessable();
        }

        postValidReview()->assertCreated();
        postValidReview()->assertTooManyRequests()->assertHeader('Retry-After');

        expect(Review::query()->count())->toBe(3);
    });
});
