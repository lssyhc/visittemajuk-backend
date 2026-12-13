<?php

declare(strict_types=1);

use App\Models\Destination;
use App\Models\Review;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\QueryException;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

function createReviewMigrationDestination(): Destination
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

function createDuplicateReviews(Destination $destination): void
{
    foreach (['Budi', 'budi', 'Budi'] as $name) {
        Review::query()->create([
            'destination_id' => $destination->id,
            'name' => $name,
            'text' => "Ulasan dari {$name}",
            'rating' => 5,
        ]);
    }
}

function reviewMigration(string $name): Migration
{
    return require database_path("migrations/{$name}.php");
}

function addReviewUniqueMigration(): Migration
{
    return reviewMigration('2026_07_31_033301_add_unique_constraint_to_reviews_table');
}

function dropReviewUniqueMigration(): Migration
{
    return reviewMigration('2026_12_10_000000_drop_unique_constraint_from_reviews_table');
}

/**
 * @return list<array<string, mixed>>
 */
function reviewRows(): array
{
    return Review::query()
        ->orderBy('id')
        ->get(['id', 'destination_id', 'name', 'text', 'rating'])
        ->toArray();
}

function hasReviewNameUniqueIndex(): bool
{
    return Schema::hasIndex('reviews', ['destination_id', 'name'], 'unique');
}

// Schema changes commit the RefreshDatabase transaction on MySQL. Laravel then
// marks the database as dirty and runs migrate:fresh before the next test, so
// the tests below that alter the schema do not leak into other tests.

describe('reviews table after a fresh migration', function () {
    it('has no unique index on destination and name but keeps the destination foreign key', function () {
        expect(hasReviewNameUniqueIndex())->toBeFalse()
            ->and(Schema::hasForeignKey('reviews', ['destination_id']))->toBeTrue();
    });

    it('accepts reviews with the same destination and name, including different casing', function () {
        createDuplicateReviews(createReviewMigrationDestination());

        expect(Review::query()->count())->toBe(3);
    });
});

describe('database that already ran the old unique index migration', function () {
    beforeEach(function () {
        Schema::table('reviews', function (Blueprint $table) {
            $table->unique(['destination_id', 'name']);
        });
    });

    it('drops the unique index and keeps an index for the destination foreign key', function () {
        // MySQL drops the implicit foreign key index once the composite unique
        // index can serve the constraint, which is what makes a plain drop fail.
        expect(Schema::hasIndex('reviews', ['destination_id']))->toBeFalse();

        dropReviewUniqueMigration()->up();

        expect(hasReviewNameUniqueIndex())->toBeFalse()
            ->and(Schema::hasIndex('reviews', ['destination_id']))->toBeTrue()
            ->and(Schema::hasForeignKey('reviews', ['destination_id']))->toBeTrue();
    });

    it('accepts duplicate reviews once the unique index is dropped', function () {
        dropReviewUniqueMigration()->up();

        createDuplicateReviews(createReviewMigrationDestination());

        expect(Review::query()->count())->toBe(3);
    });

    it('rolls back the old migration while keeping an index for the destination foreign key', function () {
        addReviewUniqueMigration()->down();

        expect(hasReviewNameUniqueIndex())->toBeFalse()
            ->and(Schema::hasIndex('reviews', ['destination_id']))->toBeTrue()
            ->and(Schema::hasForeignKey('reviews', ['destination_id']))->toBeTrue();
    });

    it('still rejects reviews for a missing destination', function () {
        dropReviewUniqueMigration()->up();

        Review::query()->create([
            'destination_id' => 999999,
            'name' => 'Budi',
            'text' => 'Ulasan',
            'rating' => 5,
        ]);
    })->throws(QueryException::class);
});

describe('database with duplicate reviews that has not run the old unique index migration', function () {
    it('runs both migrations without error and keeps every review', function () {
        createDuplicateReviews(createReviewMigrationDestination());
        $before = reviewRows();

        addReviewUniqueMigration()->up();
        dropReviewUniqueMigration()->up();

        expect(hasReviewNameUniqueIndex())->toBeFalse()
            ->and(reviewRows())->toBe($before);
    });
});

describe('rolling back on a schema without the unique index', function () {
    it('runs both down methods without error and does not recreate the unique index', function () {
        dropReviewUniqueMigration()->down();
        addReviewUniqueMigration()->down();

        expect(hasReviewNameUniqueIndex())->toBeFalse()
            ->and(Schema::hasForeignKey('reviews', ['destination_id']))->toBeTrue();
    });
});
