<?php

declare(strict_types=1);

use App\Models\Destination;
use App\Models\Review;

function createReviewListDestination(): Destination
{
    return Destination::query()->create([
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

describe('GET /api/reviews', function () {
    beforeEach(function () {
        $destination = createReviewListDestination();

        foreach (range(1, 5) as $rating) {
            Review::query()->create([
                'destination_id' => $destination->id,
                'name' => "Pengunjung {$rating}",
                'text' => "Ulasan bintang {$rating}",
                'rating' => $rating,
            ]);
        }
    });

    it('lists every review when rate is absent', function () {
        $this->getJson('/api/reviews')
            ->assertOk()
            ->assertJsonPath('meta.pagination.total', 5);
    });

    it('filters reviews by a rate between 1 and 5', function (int $rate) {
        $this->getJson("/api/reviews?rate={$rate}")
            ->assertOk()
            ->assertJsonPath('meta.pagination.total', 1)
            ->assertJsonPath('data.0.rating', $rate);
    })->with([1, 2, 3, 4, 5]);

    it('rejects a rate below 1 with an Indonesian message', function () {
        $this->getJson('/api/reviews?rate=0')
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['rate' => 'Rating minimal 1.']);
    });

    it('rejects a rate above 5 with an Indonesian message', function (int $rate) {
        $this->getJson("/api/reviews?rate={$rate}")
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['rate' => 'Rating maksimal 5.']);
    })->with([6, 99]);
});

describe('GET /api/reviews?search=', function () {
    beforeEach(function () {
        $destination = createReviewListDestination();

        foreach (['Diskon 50%', 'kata_kunci', 'C:\\temp', 'a\\%b', 'a\\_b', 'Biasa saja'] as $name) {
            Review::query()->create([
                'destination_id' => $destination->id,
                'name' => $name,
                'text' => 'Ulasan tanpa simbol',
                'rating' => 5,
            ]);
        }
    });

    it('treats LIKE special characters in the search as literal text', function (string $search, array $expected) {
        $names = $this->getJson('/api/reviews?search='.rawurlencode($search))
            ->assertOk()
            ->json('data.*.name');

        sort($names);
        sort($expected);

        expect($names)->toBe($expected);
    })->with([
        'percent' => ['%', ['Diskon 50%', 'a\\%b']],
        'underscore' => ['_', ['kata_kunci', 'a\\_b']],
        'backslash' => ['\\', ['C:\\temp', 'a\\%b', 'a\\_b']],
        'backslash percent' => ['\\%', ['a\\%b']],
        'backslash underscore' => ['\\_', ['a\\_b']],
        'plain text' => ['Biasa', ['Biasa saja']],
    ]);
});
