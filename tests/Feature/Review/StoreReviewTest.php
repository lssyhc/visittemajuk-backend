<?php

declare(strict_types=1);

use App\Models\Destination;
use App\Models\Review;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

function createStoreReviewDestination(): Destination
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

describe('POST /api/reviews', function () {
    afterEach(function () {
        Carbon::setTestNow();
    });

    it('creates a separate review when the same name reviews the same destination again', function () {
        createStoreReviewDestination();
        Carbon::setTestNow('2026-12-01 08:00:00');

        $this->postJson('/api/reviews', [
            'name' => 'Rina Wijaya',
            'text' => 'Pantainya bersih.',
            'destination_slug' => 'pantai-temajuk',
            'rating' => 5,
        ])->assertCreated()->assertJsonPath('message', 'Review berhasil dibuat.');

        Carbon::setTestNow('2026-12-02 09:30:00');

        $this->postJson('/api/reviews', [
            'name' => 'Rina Wijaya',
            'text' => 'Timpa',
            'destination_slug' => 'pantai-temajuk',
            'rating' => 1,
        ])->assertCreated()->assertJsonPath('message', 'Review berhasil dibuat.');

        $reviews = Review::query()->orderBy('id')->get();

        expect($reviews)->toHaveCount(2);
        expect($reviews[0]->name)->toBe('Rina Wijaya');
        expect($reviews[0]->text)->toBe('Pantainya bersih.');
        expect($reviews[0]->rating)->toBe(5);
        expect($reviews[0]->created_at->toDateTimeString())->toBe('2026-12-01 08:00:00');
        expect($reviews[0]->updated_at->toDateTimeString())->toBe('2026-12-01 08:00:00');
        expect($reviews[1]->text)->toBe('Timpa');
        expect($reviews[1]->rating)->toBe(1);
    });

    it('creates a separate review when the same name differs only in casing', function () {
        createStoreReviewDestination();

        $this->postJson('/api/reviews', [
            'name' => 'Rina Wijaya',
            'text' => 'Pantainya bersih.',
            'destination_slug' => 'pantai-temajuk',
            'rating' => 5,
        ])->assertCreated();

        $this->postJson('/api/reviews', [
            'name' => 'rina wijaya',
            'text' => 'Timpa',
            'destination_slug' => 'pantai-temajuk',
            'rating' => 1,
        ])->assertCreated()->assertJsonPath('message', 'Review berhasil dibuat.');

        $reviews = Review::query()->orderBy('id')->get();

        expect($reviews)->toHaveCount(2);
        expect($reviews[0]->name)->toBe('Rina Wijaya');
        expect($reviews[0]->text)->toBe('Pantainya bersih.');
        expect($reviews[0]->rating)->toBe(5);
        expect($reviews[1]->name)->toBe('rina wijaya');
        expect($reviews[1]->text)->toBe('Timpa');
        expect($reviews[1]->rating)->toBe(1);
    });

    it('returns the destination slug and title without lazy loading the relation', function () {
        createStoreReviewDestination();
        DB::enableQueryLog();

        $this->postJson('/api/reviews', [
            'name' => 'Rina Wijaya',
            'text' => 'Pantainya bersih.',
            'destination_slug' => 'pantai-temajuk',
            'rating' => 5,
        ])
            ->assertCreated()
            ->assertJsonPath('data.destination.id', 'pantai-temajuk')
            ->assertJsonPath('data.destination.title', 'Pantai Temajuk');

        $destinationQueries = collect(DB::getQueryLog())
            ->pluck('query')
            ->filter(fn (string $query): bool => str_contains($query, 'from `destinations`'))
            ->values();

        expect($destinationQueries->filter(fn (string $query): bool => str_starts_with($query, 'select *')))->toBeEmpty();
        expect($destinationQueries->filter(
            fn (string $query): bool => str_starts_with($query, 'select `id`, `slug`, `title` from `destinations`'),
        ))->toHaveCount(1);
    });

    it('lists the newest review first while keeping the older one', function () {
        createStoreReviewDestination();

        $this->postJson('/api/reviews', [
            'name' => 'Rina Wijaya',
            'text' => 'Pantainya bersih.',
            'destination_slug' => 'pantai-temajuk',
            'rating' => 5,
        ])->assertCreated();

        $this->postJson('/api/reviews', [
            'name' => 'Rina Wijaya',
            'text' => 'Ombaknya tenang.',
            'destination_slug' => 'pantai-temajuk',
            'rating' => 4,
        ])->assertCreated();

        $this->getJson('/api/reviews?page=1')
            ->assertOk()
            ->assertJsonCount(2, 'data')
            ->assertJsonPath('data.0.text', 'Ombaknya tenang.')
            ->assertJsonPath('data.1.text', 'Pantainya bersih.');
    });
});
