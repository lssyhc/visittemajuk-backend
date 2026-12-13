<?php

declare(strict_types=1);

use App\Models\Destination;
use App\Models\Review;
use Illuminate\Support\Facades\DB;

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

function insertDestinationWithReview(int $id, string $slug): void
{
    DB::table('destinations')->insert([
        'id' => $id,
        'slug' => $slug,
        'title' => 'Destinasi '.$slug,
        'description' => 'desc',
        'full_description' => 'full',
        'image' => 'https://example.test/img.jpg',
        'category' => 'Pantai',
        'price' => 'Rp 10.000',
        'location' => 'Temajuk',
        'open_hours' => '24 jam',
        'facilities' => '[]',
        'activities' => '[]',
        'tips' => '[]',
        'created_at' => now(),
        'updated_at' => now(),
    ]);

    Review::query()->create([
        'destination_id' => $id,
        'name' => 'Pengunjung '.$slug,
        'text' => 'Ulasan untuk '.$slug,
        'rating' => 4,
    ]);
}

describe('GET /api/reviews?destination=', function () {
    beforeEach(function () {
        insertDestinationWithReview(1, 'pantai-temajuk');
        insertDestinationWithReview(2, 'bukit-maung');
    });

    it('filters reviews by an existing destination slug or id', function (string $destination) {
        $this->getJson('/api/reviews?destination='.rawurlencode($destination))
            ->assertOk()
            ->assertJsonPath('meta.pagination.total', 1)
            ->assertJsonPath('data.0.destination.id', 'pantai-temajuk');
    })->with([
        'slug' => 'pantai-temajuk',
        'slug in another case' => 'Pantai-Temajuk',
        'numeric id' => '1',
    ]);

    it('prefers a numeric slug over a destination whose id equals it', function () {
        insertDestinationWithReview(7, '2025');
        insertDestinationWithReview(2025, 'pulau-datok');

        $this->getJson('/api/reviews?destination=2025')
            ->assertOk()
            ->assertJsonPath('meta.pagination.total', 1)
            ->assertJsonPath('data.0.destination.id', '2025');
    });

    it('rejects a destination that is neither an existing slug nor an existing positive id', function (string $destination) {
        $this->getJson('/api/reviews?destination='.rawurlencode($destination))
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['destination' => 'Destinasi tidak ditemukan.']);
    })->with([
        'zero' => '0',
        'fraction below one' => '0.5',
        'fraction above one' => '1.5',
        'negative' => '-1',
        'leading zero' => '01',
        'explicit plus sign' => '+1',
        'scientific notation' => '1e2',
        'missing id' => '99999',
        'integer overflow' => '99999999999999999999999',
        'missing slug' => 'tidak-ada',
    ]);

    it('lists every review when the destination is empty or absent', function (string $query) {
        $this->getJson('/api/reviews'.$query)
            ->assertOk()
            ->assertJsonPath('meta.pagination.total', 2);
    })->with([
        'empty' => '?destination=',
        'blank' => '?destination=%20%20',
        'absent' => '',
    ]);

    it('reports destination and rate errors together', function () {
        $this->getJson('/api/reviews?destination=99999&rate=99')
            ->assertUnprocessable()
            ->assertJsonValidationErrors([
                'destination' => 'Destinasi tidak ditemukan.',
                'rate' => 'Rating maksimal 5.',
            ]);
    });
});
