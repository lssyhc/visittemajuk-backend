<?php

declare(strict_types=1);

use App\Models\Destination;
use App\Models\Review;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\QueryException;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

function reviewCascadeMigration(): Migration
{
    return require database_path('migrations/2026_12_11_000000_cascade_review_destination_foreign_key.php');
}

function reviewDestinationForeignKeyOnDelete(): ?string
{
    $foreignKey = collect(Schema::getForeignKeys('reviews'))
        ->first(fn (array $foreignKey): bool => $foreignKey['columns'] === ['destination_id']);

    return $foreignKey === null ? null : $foreignKey['on_delete'];
}

function reviewCascadeDestination(string $slug): Destination
{
    return Destination::query()->create([
        'slug' => $slug,
        'title' => $slug,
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

function reviewCascadeReview(Destination $destination): Review
{
    return Review::query()->create([
        'destination_id' => $destination->id,
        'name' => 'Budi',
        'text' => 'Ulasan',
        'rating' => 5,
    ]);
}

// Schema changes commit the RefreshDatabase transaction on MySQL, so Laravel
// runs migrate:fresh before the next test and the schema does not leak.

describe('reviews.destination_id foreign key after a fresh migration', function () {
    it('cascades deletes from destinations to their reviews', function () {
        expect(reviewDestinationForeignKeyOnDelete())->toBe('cascade');

        $destination = reviewCascadeDestination('pantai-a');
        $other = reviewCascadeDestination('pantai-b');
        reviewCascadeReview($destination);
        $otherReview = reviewCascadeReview($other);

        $destination->delete();

        expect(Review::query()->pluck('id')->all())->toBe([$otherReview->id]);
    });
});

describe('rolling the cascade migration back and forth', function () {
    it('restores a foreign key without cascade on rollback and cascades again after re-running', function () {
        reviewCascadeMigration()->down();

        expect(reviewDestinationForeignKeyOnDelete())->toBeIn(['restrict', 'no action']);

        $destination = reviewCascadeDestination('pantai-a');
        reviewCascadeReview($destination);

        expect(fn () => $destination->delete())->toThrow(QueryException::class);

        reviewCascadeMigration()->up();

        expect(reviewDestinationForeignKeyOnDelete())->toBe('cascade');

        $destination->delete();

        expect(Review::query()->count())->toBe(0);
    });

    it('still rejects reviews for a missing destination after rollback', function () {
        reviewCascadeMigration()->down();

        reviewCascadeReview((new Destination)->forceFill(['id' => 999999]));
    })->throws(QueryException::class);
});

describe('database that went through the old unique index migration', function () {
    it('runs and rolls back the cascade migration without error', function () {
        // Rebuild the schema an old database has: the unique index took over the
        // foreign key index, then the drop migration restored a plain index.
        reviewCascadeMigration()->down();
        Schema::table('reviews', function (Blueprint $table) {
            $table->unique(['destination_id', 'name']);
        });
        (require database_path('migrations/2026_12_10_000000_drop_unique_constraint_from_reviews_table.php'))->up();

        reviewCascadeMigration()->up();

        expect(reviewDestinationForeignKeyOnDelete())->toBe('cascade')
            ->and(Schema::hasIndex('reviews', ['destination_id']))->toBeTrue();

        reviewCascadeMigration()->down();

        expect(reviewDestinationForeignKeyOnDelete())->toBeIn(['restrict', 'no action'])
            ->and(Schema::hasIndex('reviews', ['destination_id']))->toBeTrue();
    });
});
