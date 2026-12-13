<?php

declare(strict_types=1);

use App\Models\Destination;
use App\Models\DestinationGallery;
use App\Models\Review;
use App\Models\User;
use Database\Seeders\DestinationSeeder;
use Database\Seeders\ReviewSeeder;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;

function lifecycleDestinationPayload(): array
{
    return [
        'title' => 'Pantai Uji',
        'description' => 'desc',
        'fullDescription' => 'full',
        'category' => 'Pantai',
        'price' => 'Rp 10.000',
        'location' => 'Desa Temajuk',
        'openHours' => '24 jam',
    ];
}

/**
 * Create a destination whose main image and galleries are stored uploads.
 *
 * @return array{0: Destination, 1: list<DestinationGallery>}
 */
function lifecycleDestination(string $slug, int $galleryCount = 0): array
{
    $destination = Destination::query()->create([
        'slug' => $slug,
        'title' => $slug,
        'description' => 'desc',
        'full_description' => 'full',
        'image' => UploadedFile::fake()->image($slug.'.jpg')->store('destinations', 'public'),
        'category' => 'Pantai',
        'price' => 'Rp 10.000',
        'location' => 'Desa Temajuk',
        'open_hours' => '24 jam',
        'facilities' => [],
        'activities' => [],
        'tips' => [],
    ]);

    $galleries = [];

    for ($order = 1; $order <= $galleryCount; $order++) {
        $galleries[] = DestinationGallery::query()->create([
            'destination_id' => $destination->id,
            'image' => UploadedFile::fake()->image("{$slug}-{$order}.jpg")->store('destinations/galleries', 'public'),
            'sort_order' => $order,
        ]);
    }

    return [$destination, $galleries];
}

function lifecycleReview(Destination $destination, string $name): Review
{
    return Review::query()->create([
        'destination_id' => $destination->id,
        'name' => $name,
        'text' => 'Ulasan dari '.$name,
        'rating' => 5,
    ]);
}

/**
 * @return list<string>
 */
function lifecycleDestinationFiles(Destination $destination): array
{
    return [$destination->image, ...$destination->galleries()->pluck('image')->all()];
}

beforeEach(function () {
    Storage::fake('public');

    $this->withToken(User::factory()->create()->createToken('api-token', ['api:access'])->plainTextToken);
});

describe('DELETE /api/admin/destinations/{slug}', function () {
    it('deletes a destination with reviews and galleries, then its files', function () {
        [$destination] = lifecycleDestination('pantai-a', galleryCount: 2);
        [$other, $otherGalleries] = lifecycleDestination('pantai-b', galleryCount: 1);
        lifecycleReview($destination, 'Budi');
        lifecycleReview($destination, 'Sari');
        $otherReview = lifecycleReview($other, 'Ani');
        $files = lifecycleDestinationFiles($destination);

        $this->deleteJson('/api/admin/destinations/pantai-a')
            ->assertOk()
            ->assertExactJson([
                'success' => true,
                'message' => 'Destinasi berhasil dihapus.',
                'data' => null,
            ]);

        $this->assertModelMissing($destination);
        $this->assertDatabaseMissing('destination_galleries', ['destination_id' => $destination->id]);
        $this->assertDatabaseMissing('reviews', ['destination_id' => $destination->id]);
        expect(Review::query()->get(['id', 'destination_id', 'name', 'text', 'rating'])->toArray())
            ->toBe([$otherReview->only(['id', 'destination_id', 'name', 'text', 'rating'])]);

        Storage::disk('public')->assertMissing($files);
        Storage::disk('public')->assertExists([$other->image, $otherGalleries[0]->image]);
    });

    it('deletes a seeded destination with reviews and Pexels images without touching storage', function () {
        $this->seed([DestinationSeeder::class, ReviewSeeder::class]);
        $destination = Destination::query()->where('slug', 'pantai-temajuk')->firstOrFail();
        expect($destination->reviews()->count())->toBeGreaterThan(0)
            ->and($destination->image)->toStartWith('https://');
        Storage::disk('public')->put('destinations/unrelated.jpg', 'keep');

        $this->deleteJson('/api/admin/destinations/pantai-temajuk')
            ->assertOk()
            ->assertJsonPath('message', 'Destinasi berhasil dihapus.');

        $this->assertModelMissing($destination);
        $this->assertDatabaseMissing('reviews', ['destination_id' => $destination->id]);
        expect(Storage::disk('public')->allFiles())->toBe(['destinations/unrelated.jpg']);
    });

    it('keeps every file when deleting the destination row fails', function () {
        [$destination] = lifecycleDestination('pantai-a', galleryCount: 2);
        lifecycleReview($destination, 'Budi');
        $files = lifecycleDestinationFiles($destination);
        $failure = new RuntimeException('Delete failed.');

        Destination::deleting(function () use ($failure): never {
            throw $failure;
        });

        $this->withoutExceptionHandling();
        expect(fn () => $this->deleteJson('/api/admin/destinations/pantai-a'))->toThrow($failure);

        $this->assertModelExists($destination);
        $this->assertDatabaseCount('destination_galleries', 2);
        $this->assertDatabaseCount('reviews', 1);
        Storage::disk('public')->assertExists($files);
    });
});

describe('POST /api/admin/destinations', function () {
    it('rejects an empty slug before storing destination files', function (string $title) {
        $this->post('/api/admin/destinations', ['title' => $title] + lifecycleDestinationPayload() + [
            'image' => UploadedFile::fake()->image('main.jpg'),
            'gallery' => [UploadedFile::fake()->image('gallery.jpg')],
        ])
            ->assertUnprocessable()
            ->assertJsonPath('errors.title.0', 'Judul harus mengandung huruf latin atau angka.');

        $this->assertDatabaseCount(Destination::class, 0);
        expect(Storage::disk('public')->allFiles())->toBe([]);
    })->with(['!!!', '🌊', '日本料理']);

    it('removes the main image and gallery when the slug collides at insert', function () {
        $image = UploadedFile::fake()->image('main.jpg');
        $gallery = UploadedFile::fake()->image('gallery.jpg');
        $paths = [
            'destinations/'.$image->hashName(),
            'destinations/galleries/'.$gallery->hashName(),
        ];

        Destination::creating(function (Destination $destination) use ($paths): void {
            Storage::disk('public')->assertExists($paths);
            $destination->getConnection()->table('destinations')->insert([
                ...$destination->getAttributes(),
                'image' => 'destinations/existing.jpg',
            ]);
        });

        $this->post('/api/admin/destinations', lifecycleDestinationPayload() + [
            'image' => $image,
            'gallery' => [$gallery],
        ])
            ->assertUnprocessable()
            ->assertJsonPath('errors.title.0', 'Judul ini menghasilkan alamat halaman yang sudah dipakai data lain. Gunakan judul lain.');

        $this->assertDatabaseCount(Destination::class, 0);
        $this->assertDatabaseCount(DestinationGallery::class, 0);
        expect(Storage::disk('public')->allFiles())->toBe([]);
    });

    it('stores the main image and galleries with sequential sort orders', function () {
        $image = UploadedFile::fake()->image('main.jpg');
        $galleries = [UploadedFile::fake()->image('g1.jpg'), UploadedFile::fake()->image('g2.jpg')];

        $response = $this->post('/api/admin/destinations', lifecycleDestinationPayload() + [
            'image' => $image,
            'gallery' => $galleries,
        ]);

        $response->assertCreated()
            ->assertJsonPath('message', 'Destinasi berhasil dibuat.')
            ->assertJsonPath('data.image', 'destinations/'.$image->hashName())
            ->assertJsonPath('data.galleries.0.image', 'destinations/galleries/'.$galleries[0]->hashName())
            ->assertJsonPath('data.galleries.0.sort_order', 1)
            ->assertJsonPath('data.galleries.1.image', 'destinations/galleries/'.$galleries[1]->hashName())
            ->assertJsonPath('data.galleries.1.sort_order', 2);

        Storage::disk('public')->assertExists([
            'destinations/'.$image->hashName(),
            'destinations/galleries/'.$galleries[0]->hashName(),
            'destinations/galleries/'.$galleries[1]->hashName(),
        ]);
    });

    it('stores no rows and leaves no files when an insert fails', function (string $failingModel, int $failOnCall) {
        $image = UploadedFile::fake()->image('main.jpg');
        $galleries = [UploadedFile::fake()->image('g1.jpg'), UploadedFile::fake()->image('g2.jpg')];
        $failure = new RuntimeException('Insert failed.');
        $calls = 0;

        $failingModel::creating(function () use ($image, $galleries, $failure, $failOnCall, &$calls): void {
            // Every new file is already on disk before any row is written.
            Storage::disk('public')->assertExists([
                'destinations/'.$image->hashName(),
                'destinations/galleries/'.$galleries[0]->hashName(),
                'destinations/galleries/'.$galleries[1]->hashName(),
            ]);

            if (++$calls === $failOnCall) {
                throw $failure;
            }
        });

        $this->withoutExceptionHandling();
        expect(fn () => $this->post('/api/admin/destinations', lifecycleDestinationPayload() + [
            'image' => $image,
            'gallery' => $galleries,
        ]))->toThrow($failure);

        $this->assertDatabaseCount('destinations', 0);
        $this->assertDatabaseCount('destination_galleries', 0);
        expect(Storage::disk('public')->allFiles())->toBe([]);
    })->with([
        'destination insert' => [Destination::class, 1],
        'second gallery insert' => [DestinationGallery::class, 2],
    ]);
});

describe('POST /api/admin/destinations/{slug} (update)', function () {
    it('replaces the main image and keeps the response contract', function () {
        [$destination] = lifecycleDestination('pantai-a');
        $previous = $destination->image;
        $image = UploadedFile::fake()->image('new.jpg');

        $this->post('/api/admin/destinations/pantai-a', lifecycleDestinationPayload() + ['image' => $image])
            ->assertOk()
            ->assertJsonPath('message', 'Destinasi berhasil diperbarui.')
            ->assertJsonPath('data.id', 'pantai-a')
            ->assertJsonPath('data.image', 'destinations/'.$image->hashName());

        Storage::disk('public')->assertMissing($previous)->assertExists('destinations/'.$image->hashName());
    });

    it('keeps the old image and removes the new one when updating the row fails', function () {
        [$destination] = lifecycleDestination('pantai-a');
        $previous = $destination->image;
        $image = UploadedFile::fake()->image('new.jpg');
        $newPath = 'destinations/'.$image->hashName();
        $failure = new RuntimeException('Update failed.');

        Destination::updating(function () use ($previous, $newPath, $failure): never {
            Storage::disk('public')->assertExists([$previous, $newPath]);

            throw $failure;
        });

        $this->withoutExceptionHandling();
        expect(fn () => $this->post('/api/admin/destinations/pantai-a', lifecycleDestinationPayload() + [
            'image' => $image,
        ]))->toThrow($failure);

        expect($destination->refresh()->image)->toBe($previous);
        Storage::disk('public')->assertExists($previous)->assertMissing($newPath);
    });

    it('removes a listed gallery row and file and appends new galleries after the remaining ones', function () {
        [$destination, $galleries] = lifecycleDestination('pantai-a', galleryCount: 2);
        $upload = UploadedFile::fake()->image('g3.jpg');

        $this->post('/api/admin/destinations/pantai-a', lifecycleDestinationPayload() + [
            'removed_gallery_ids' => [$galleries[1]->id],
            'gallery' => [$upload],
        ])
            ->assertOk()
            ->assertJsonCount(2, 'data.galleries')
            ->assertJsonPath('data.galleries.0.id', $galleries[0]->id)
            ->assertJsonPath('data.galleries.1.image', 'destinations/galleries/'.$upload->hashName())
            ->assertJsonPath('data.galleries.1.sort_order', 2);

        $this->assertModelMissing($galleries[1]);
        Storage::disk('public')
            ->assertMissing($galleries[1]->image)
            ->assertExists([$destination->image, $galleries[0]->image, 'destinations/galleries/'.$upload->hashName()]);
    });

    it('keeps removed galleries and old files and cleans up new files when the update transaction fails', function (string $failingEvent) {
        [$destination, $galleries] = lifecycleDestination('pantai-a', galleryCount: 1);
        $previousFiles = lifecycleDestinationFiles($destination);
        $image = UploadedFile::fake()->image('new.jpg');
        $upload = UploadedFile::fake()->image('g2.jpg');
        $failure = new RuntimeException('Update failed.');

        match ($failingEvent) {
            'destination update' => Destination::updating(fn () => throw $failure),
            'gallery insert' => DestinationGallery::creating(fn () => throw $failure),
        };

        $this->withoutExceptionHandling();
        expect(fn () => $this->post('/api/admin/destinations/pantai-a', lifecycleDestinationPayload() + [
            'image' => $image,
            'removed_gallery_ids' => [$galleries[0]->id],
            'gallery' => [$upload],
        ]))->toThrow($failure);

        $this->assertModelExists($galleries[0]);
        expect($destination->refresh()->title)->toBe('pantai-a')
            ->and($destination->image)->toBe($previousFiles[0])
            ->and(Storage::disk('public')->allFiles())->toEqualCanonicalizing($previousFiles);
    })->with(['destination update', 'gallery insert']);

    it('does not touch any file when nothing is uploaded or removed', function () {
        [$destination] = lifecycleDestination('pantai-a', galleryCount: 1);
        $files = lifecycleDestinationFiles($destination);

        $this->post('/api/admin/destinations/pantai-a', lifecycleDestinationPayload())
            ->assertOk()
            ->assertJsonPath('data.image', $files[0]);

        expect(Storage::disk('public')->allFiles())->toEqualCanonicalizing($files);
    });
});

describe('destination gallery endpoints', function () {
    it('leaves no file when inserting the gallery row fails', function () {
        lifecycleDestination('pantai-a');
        $files = Storage::disk('public')->allFiles();
        $upload = UploadedFile::fake()->image('g1.jpg');
        $failure = new RuntimeException('Insert failed.');

        DestinationGallery::creating(function () use ($upload, $failure): never {
            Storage::disk('public')->assertExists('destinations/galleries/'.$upload->hashName());

            throw $failure;
        });

        $this->withoutExceptionHandling();
        expect(fn () => $this->post('/api/admin/destinations/pantai-a/galleries', ['image' => $upload]))
            ->toThrow($failure);

        $this->assertDatabaseCount('destination_galleries', 0);
        expect(Storage::disk('public')->allFiles())->toBe($files);
    });

    it('keeps the file when deleting the gallery row fails', function () {
        [, $galleries] = lifecycleDestination('pantai-a', galleryCount: 1);
        $failure = new RuntimeException('Delete failed.');

        DestinationGallery::deleting(fn () => throw $failure);

        $this->withoutExceptionHandling();
        expect(fn () => $this->deleteJson("/api/admin/destinations/galleries/{$galleries[0]->id}"))
            ->toThrow($failure);

        $this->assertModelExists($galleries[0]);
        Storage::disk('public')->assertExists($galleries[0]->image);
    });
});
