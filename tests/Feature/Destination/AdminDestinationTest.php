<?php

declare(strict_types=1);

use App\Models\Destination;
use App\Models\DestinationGallery;
use App\Models\User;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

function adminDestinationRow(
    int $id,
    string $slug,
    string $title,
    string $description,
    string $category = 'Pantai',
): array {
    return [
        'id' => $id,
        'slug' => $slug,
        'title' => $title,
        'description' => $description,
        'full_description' => $description.' Deskripsi lengkap.',
        'image' => 'https://example.test/'.$slug.'.jpg',
        'category' => $category,
        'price' => 'Rp 10.000',
        'location' => 'Desa Temajuk',
        'open_hours' => '24 jam',
        'facilities' => json_encode(['Area Parkir'], JSON_THROW_ON_ERROR),
        'activities' => json_encode(['Berenang'], JSON_THROW_ON_ERROR),
        'tips' => json_encode(['Bawalah sunblock'], JSON_THROW_ON_ERROR),
        'created_at' => now(),
        'updated_at' => now(),
    ];
}

function adminDestinationToken(): string
{
    $user = User::factory()->create();

    return $user->createToken('api-token', ['api:access'])->plainTextToken;
}

describe('GET /api/admin/destinations', function () {
    it('searches admin destinations by title only', function () {
        DB::table('destinations')->insert([
            adminDestinationRow(1, 'pantai-temajuk', 'Pantai Temajuk', 'Pantai eksotis di Temajuk.'),
            adminDestinationRow(2, 'bukit-maung', 'Bukit Maung', 'Penyu disebut di deskripsi saja.', 'Alam'),
            adminDestinationRow(3, 'penyu-point', 'Penyu Point', 'Spot konservasi.', 'Alam'),
        ]);

        $this->withHeader('Authorization', 'Bearer '.adminDestinationToken())
            ->getJson('/api/admin/destinations?search=penyu')
            ->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.id', 'penyu-point')
            ->assertJsonPath('meta.pagination.total', 1);
    });

    it('filters admin destinations by category', function () {
        DB::table('destinations')->insert([
            adminDestinationRow(1, 'pantai-temajuk', 'Pantai Temajuk', 'Pantai eksotis di Temajuk.', 'Pantai'),
            adminDestinationRow(2, 'bukit-maung', 'Bukit Maung', 'Pemandangan bukit dan hutan.', 'Alam'),
            adminDestinationRow(3, 'hutan-mangrove', 'Hutan Mangrove', 'Ekosistem mangrove.', 'Alam'),
        ]);

        $this->withHeader('Authorization', 'Bearer '.adminDestinationToken())
            ->getJson('/api/admin/destinations?category=Alam')
            ->assertOk()
            ->assertJsonCount(2, 'data')
            ->assertJsonPath('data.0.id', 'hutan-mangrove')
            ->assertJsonPath('data.1.id', 'bukit-maung')
            ->assertJsonPath('meta.filters.categories.0', 'Alam')
            ->assertJsonPath('meta.filters.categories.1', 'Pantai')
            ->assertJsonPath('meta.pagination.total', 2);
    });

    it('paginates admin destinations with metadata', function () {
        $rows = [];

        for ($number = 1; $number <= 12; $number++) {
            $rows[] = adminDestinationRow(
                $number,
                'destinasi-'.$number,
                'Destinasi '.$number,
                'Deskripsi destinasi '.$number,
            );
        }

        DB::table('destinations')->insert($rows);

        $this->withHeader('Authorization', 'Bearer '.adminDestinationToken())
            ->getJson('/api/admin/destinations?page=3&per_page=4')
            ->assertOk()
            ->assertJsonCount(4, 'data')
            ->assertJsonPath('data.0.id', 'destinasi-4')
            ->assertJsonPath('meta.pagination.current_page', 3)
            ->assertJsonPath('meta.pagination.per_page', 4)
            ->assertJsonPath('meta.pagination.last_page', 3)
            ->assertJsonPath('meta.pagination.total', 12);
    });

    it('rejects unauthenticated admin destination listing', function () {
        $this->getJson('/api/admin/destinations')
            ->assertUnauthorized()
            ->assertJsonPath('success', false)
            ->assertJsonPath('message', 'Anda belum terautentikasi.');
    });
});

describe('POST /api/admin/destinations', function () {
    it('creates a destination with an uploaded image file', function () {
        Storage::fake('public');

        $user = User::factory()->create();
        $token = $user->createToken('api-token', ['api:access'])->plainTextToken;

        $response = $this->withHeader('Authorization', 'Bearer '.$token)
            ->post('/api/admin/destinations', [
                'title' => 'Pantai Temajuk',
                'description' => 'Pantai eksotis dengan pasir putih.',
                'fullDescription' => 'Pantai Temajuk adalah pantai eksotis di ujung barat Indonesia.',
                'image' => UploadedFile::fake()->image('pantai.jpg'),
                'category' => 'Pantai',
                'price' => 'Rp 10.000',
                'location' => 'Desa Temajuk',
                'openHours' => '24 jam',
                'facilities' => ['Area Parkir', 'Toilet Umum'],
                'activities' => ['Berenang', 'Melihat Sunset'],
                'tips' => ['Bawalah sunblock'],
            ]);

        $response
            ->assertCreated()
            ->assertJsonPath('success', true)
            ->assertJsonPath('message', 'Destinasi berhasil dibuat.')
            ->assertJsonPath('data.id', 'pantai-temajuk')
            ->assertJsonPath('data.facilities.1', 'Toilet Umum');

        Storage::disk('public')->assertExists($response->json('data.image'));
    });

    it('creates a destination when optional array fields are omitted in multipart form data', function () {
        Storage::fake('public');

        $token = adminDestinationToken();

        $response = $this->withHeader('Authorization', 'Bearer '.$token)
            ->post('/api/admin/destinations', [
                'title' => 'Pantai Tanpa Array',
                'description' => 'Pantai dengan array kosong.',
                'fullDescription' => 'Pantai tanpa fasilitas, aktivitas, atau tips.',
                'image' => UploadedFile::fake()->image('pantai.jpg'),
                'category' => 'Pantai',
                'price' => 'Rp 10.000',
                'location' => 'Desa Temajuk',
                'openHours' => '24 jam',
            ]);

        $response
            ->assertCreated()
            ->assertJsonPath('data.facilities', [])
            ->assertJsonPath('data.activities', [])
            ->assertJsonPath('data.tips', []);

        $destination = Destination::query()->where('slug', 'pantai-tanpa-array')->firstOrFail();

        expect($destination->facilities)->toBe([])
            ->and($destination->activities)->toBe([])
            ->and($destination->tips)->toBe([]);
    });

    it('creates a destination when optional array fields are null', function () {
        Storage::fake('public');

        $token = adminDestinationToken();

        $response = $this->withHeader('Authorization', 'Bearer '.$token)
            ->post('/api/admin/destinations', [
                'title' => 'Pantai Null Array',
                'description' => 'Pantai dengan array null.',
                'fullDescription' => 'Pantai dengan field array bernilai null.',
                'image' => UploadedFile::fake()->image('pantai.jpg'),
                'category' => 'Pantai',
                'price' => 'Rp 10.000',
                'location' => 'Desa Temajuk',
                'openHours' => '24 jam',
                'facilities' => null,
                'activities' => null,
                'tips' => null,
            ]);

        $response
            ->assertCreated()
            ->assertJsonPath('data.facilities', [])
            ->assertJsonPath('data.activities', [])
            ->assertJsonPath('data.tips', []);

        $destination = Destination::query()->where('slug', 'pantai-null-array')->firstOrFail();

        expect($destination->facilities)->toBe([])
            ->and($destination->activities)->toBe([])
            ->and($destination->tips)->toBe([]);
    });

    it('rejects non-array non-empty values for facilities, activities, and tips on create', function () {
        Storage::fake('public');

        $token = adminDestinationToken();

        $this->withHeader('Authorization', 'Bearer '.$token)
            ->post('/api/admin/destinations', [
                'title' => 'Pantai Invalid Array',
                'description' => 'Field array bukan array.',
                'fullDescription' => 'Field array dikirim sebagai string.',
                'image' => UploadedFile::fake()->image('pantai.jpg'),
                'category' => 'Pantai',
                'price' => 'Rp 10.000',
                'location' => 'Desa Temajuk',
                'openHours' => '24 jam',
                'facilities' => 'parkir',
                'activities' => 'berenang',
                'tips' => 'bawa air',
            ])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['facilities', 'activities', 'tips']);
    });

    it('rejects destination creation without an image', function () {
        $user = User::factory()->create();
        $token = $user->createToken('api-token', ['api:access'])->plainTextToken;

        $this->withHeader('Authorization', 'Bearer '.$token)
            ->postJson('/api/admin/destinations', [
                'title' => 'Pantai No Image',
                'description' => 'Tanpa gambar.',
                'fullDescription' => 'Tanpa gambar seharusnya ditolak.',
                'category' => 'Pantai',
                'price' => 'Rp 10.000',
                'location' => 'Desa Temajuk',
                'openHours' => '24 jam',
                'facilities' => [],
                'activities' => [],
                'tips' => [],
            ])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['image']);
    });

    it('rejects non-image file upload', function () {
        Storage::fake('public');

        $user = User::factory()->create();
        $token = $user->createToken('api-token', ['api:access'])->plainTextToken;

        $this->withHeader('Authorization', 'Bearer '.$token)
            ->post('/api/admin/destinations', [
                'title' => 'Pantai Teks',
                'description' => 'Gambar bukan gambar.',
                'fullDescription' => 'File yang dikirim bukan gambar.',
                'image' => UploadedFile::fake()->create('not-image.pdf', 100, 'application/pdf'),
                'category' => 'Pantai',
                'price' => 'Rp 10.000',
                'location' => 'Desa Temajuk',
                'openHours' => '24 jam',
                'facilities' => [],
                'activities' => [],
                'tips' => [],
            ])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['image']);
    });

    it('rejects a destination title that would duplicate an existing slug', function () {
        DB::table('destinations')->insert([
            adminDestinationRow(1, 'pantai-temajuk', 'Pantai Temajuk', 'Pantai eksotis di Temajuk.'),
        ]);

        Storage::fake('public');
        $token = adminDestinationToken();

        $this->withHeader('Authorization', 'Bearer '.$token)
            ->post('/api/admin/destinations', [
                'title' => 'Pantai  Temajuk',
                'description' => 'Pantai lain dengan judul yang menghasilkan slug sama.',
                'fullDescription' => 'Pantai lain dengan judul yang menghasilkan slug sama.',
                'image' => UploadedFile::fake()->image('pantai-dup.jpg'),
                'category' => 'Pantai',
                'price' => 'Rp 10.000',
                'location' => 'Desa Temajuk',
                'openHours' => '24 jam',
                'facilities' => [],
                'activities' => [],
                'tips' => [],
            ])
            ->assertUnprocessable()
            ->assertJsonPath('success', false)
            ->assertJsonPath('message', 'Data yang diberikan tidak valid.')
            ->assertJsonPath('errors.title.0', 'Judul ini menghasilkan alamat halaman yang sudah dipakai data lain. Gunakan judul lain.');

        $this->assertDatabaseCount(Destination::class, 1);
        expect(Storage::disk('public')->allFiles())->toBe([]);
    });
});

describe('POST /api/admin/destinations/{slug} (update)', function () {
    it('updates a destination without changing its frontend id', function () {
        Storage::fake('public');

        $user = User::factory()->create();
        $token = $user->createToken('api-token', ['api:access'])->plainTextToken;

        $destination = Destination::query()->create([
            'slug' => 'pantai-temajuk',
            'title' => 'Pantai Temajuk',
            'description' => 'Pantai eksotis dengan pasir putih.',
            'full_description' => 'Pantai Temajuk adalah pantai eksotis di ujung barat Indonesia.',
            'image' => 'destinations/old-pantai.jpg',
            'category' => 'Pantai',
            'price' => 'Rp 10.000',
            'location' => 'Desa Temajuk',
            'open_hours' => '24 jam',
            'facilities' => ['Area Parkir'],
            'activities' => ['Berenang'],
            'tips' => ['Bawalah sunblock'],
        ]);

        $response = $this->withHeader('Authorization', 'Bearer '.$token)
            ->post('/api/admin/destinations/pantai-temajuk', [
                '_method' => 'POST',
                'title' => 'Pantai Temajuk Baru',
                'description' => 'Deskripsi baru.',
                'fullDescription' => 'Deskripsi lengkap baru untuk Pantai Temajuk.',
                'category' => 'Pantai',
                'price' => 'Rp 12.000',
                'location' => 'Desa Temajuk Baru',
                'openHours' => '06.00 - 18.00 WIB',
                'facilities' => ['Area Parkir', 'Warung Makan'],
                'activities' => ['Berenang', 'Snorkeling'],
                'tips' => ['Datang pagi hari'],
            ]);

        $response
            ->assertOk()
            ->assertJsonPath('success', true)
            ->assertJsonPath('message', 'Destinasi berhasil diperbarui.')
            ->assertJsonPath('data.id', 'pantai-temajuk')
            ->assertJsonPath('data.title', 'Pantai Temajuk Baru')
            ->assertJsonPath('data.openHours', '06.00 - 18.00 WIB')
            ->assertJsonPath('data.facilities.1', 'Warung Makan');

        // Original image preserved (no new upload)
        expect($destination->fresh()->image)->toBe('destinations/old-pantai.jpg');
    });

    it('replaces image and deletes old file when new file uploaded', function () {
        Storage::fake('public');
        // seed an existing image file
        Storage::disk('public')->put('destinations/old.jpg', 'old-content');

        $user = User::factory()->create();
        $token = $user->createToken('api-token', ['api:access'])->plainTextToken;

        Destination::query()->create([
            'slug' => 'pantai-temajuk',
            'title' => 'Pantai Temajuk',
            'description' => 'desc',
            'full_description' => 'full',
            'image' => 'destinations/old.jpg',
            'category' => 'Pantai',
            'price' => 'Rp 10.000',
            'location' => 'Desa Temajuk',
            'open_hours' => '24 jam',
            'facilities' => [],
            'activities' => [],
            'tips' => [],
        ]);

        $this->withHeader('Authorization', 'Bearer '.$token)
            ->post('/api/admin/destinations/pantai-temajuk', [
                '_method' => 'POST',
                'title' => 'Pantai Temajuk',
                'description' => 'desc',
                'fullDescription' => 'full',
                'image' => UploadedFile::fake()->image('new.jpg'),
                'category' => 'Pantai',
                'price' => 'Rp 10.000',
                'location' => 'Desa Temajuk',
                'openHours' => '24 jam',
                'facilities' => [],
                'activities' => [],
                'tips' => [],
            ])
            ->assertOk();

        Storage::disk('public')->assertMissing('destinations/old.jpg');
    });

    it('clears facilities, activities, and tips to empty arrays when omitted on multipart update', function () {
        $token = adminDestinationToken();

        $destination = Destination::query()->create([
            'slug' => 'pantai-temajuk',
            'title' => 'Pantai Temajuk',
            'description' => 'desc',
            'full_description' => 'full',
            'image' => 'destinations/old.jpg',
            'category' => 'Pantai',
            'price' => 'Rp 10.000',
            'location' => 'Desa Temajuk',
            'open_hours' => '24 jam',
            'facilities' => ['Area Parkir', 'Toilet'],
            'activities' => ['Berenang'],
            'tips' => ['Bawa sunblock'],
        ]);

        $this->withHeader('Authorization', 'Bearer '.$token)
            ->post('/api/admin/destinations/pantai-temajuk', [
                'title' => 'Pantai Temajuk',
                'description' => 'desc',
                'fullDescription' => 'full',
                'category' => 'Pantai',
                'price' => 'Rp 10.000',
                'location' => 'Desa Temajuk',
                'openHours' => '24 jam',
            ])
            ->assertOk()
            ->assertJsonPath('data.facilities', [])
            ->assertJsonPath('data.activities', [])
            ->assertJsonPath('data.tips', []);

        $destination->refresh();

        expect($destination->facilities)->toBe([])
            ->and($destination->activities)->toBe([])
            ->and($destination->tips)->toBe([]);
    });

    it('clears facilities, activities, and tips to empty arrays when null on update', function () {
        $token = adminDestinationToken();

        $destination = Destination::query()->create([
            'slug' => 'pantai-temajuk',
            'title' => 'Pantai Temajuk',
            'description' => 'desc',
            'full_description' => 'full',
            'image' => 'destinations/old.jpg',
            'category' => 'Pantai',
            'price' => 'Rp 10.000',
            'location' => 'Desa Temajuk',
            'open_hours' => '24 jam',
            'facilities' => ['Area Parkir'],
            'activities' => ['Berenang'],
            'tips' => ['Bawa sunblock'],
        ]);

        $this->withHeader('Authorization', 'Bearer '.$token)
            ->post('/api/admin/destinations/pantai-temajuk', [
                'title' => 'Pantai Temajuk',
                'description' => 'desc',
                'fullDescription' => 'full',
                'category' => 'Pantai',
                'price' => 'Rp 10.000',
                'location' => 'Desa Temajuk',
                'openHours' => '24 jam',
                'facilities' => null,
                'activities' => null,
                'tips' => null,
            ])
            ->assertOk()
            ->assertJsonPath('data.facilities', [])
            ->assertJsonPath('data.activities', [])
            ->assertJsonPath('data.tips', []);

        $destination->refresh();

        expect($destination->facilities)->toBe([])
            ->and($destination->activities)->toBe([])
            ->and($destination->tips)->toBe([]);
    });

    it('rejects non-array non-empty values for facilities, activities, and tips on update', function () {
        $token = adminDestinationToken();

        Destination::query()->create([
            'slug' => 'pantai-temajuk',
            'title' => 'Pantai Temajuk',
            'description' => 'desc',
            'full_description' => 'full',
            'image' => 'destinations/old.jpg',
            'category' => 'Pantai',
            'price' => 'Rp 10.000',
            'location' => 'Desa Temajuk',
            'open_hours' => '24 jam',
            'facilities' => [],
            'activities' => [],
            'tips' => [],
        ]);

        $this->withHeader('Authorization', 'Bearer '.$token)
            ->post('/api/admin/destinations/pantai-temajuk', [
                'title' => 'Pantai Temajuk',
                'description' => 'desc',
                'fullDescription' => 'full',
                'category' => 'Pantai',
                'price' => 'Rp 10.000',
                'location' => 'Desa Temajuk',
                'openHours' => '24 jam',
                'facilities' => 'parkir',
                'activities' => 'berenang',
                'tips' => 'bawa air',
            ])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['facilities', 'activities', 'tips']);
    });
});

describe('DELETE /api/admin/destinations/{slug}', function () {
    it('deletes a destination by frontend id', function () {
        Storage::fake('public');
        Storage::disk('public')->put('destinations/pantai.jpg', 'content');

        $user = User::factory()->create();
        $token = $user->createToken('api-token', ['api:access'])->plainTextToken;

        Destination::query()->create([
            'slug' => 'pantai-temajuk',
            'title' => 'Pantai Temajuk',
            'description' => 'desc',
            'full_description' => 'full',
            'image' => 'destinations/pantai.jpg',
            'category' => 'Pantai',
            'price' => 'Rp 10.000',
            'location' => 'Desa Temajuk',
            'open_hours' => '24 jam',
            'facilities' => [],
            'activities' => [],
            'tips' => [],
        ]);

        $this->withHeader('Authorization', 'Bearer '.$token)
            ->deleteJson('/api/admin/destinations/pantai-temajuk')
            ->assertOk()
            ->assertJsonPath('success', true)
            ->assertJsonPath('message', 'Destinasi berhasil dihapus.');

        Storage::disk('public')->assertMissing('destinations/pantai.jpg');
        $this->assertDatabaseMissing('destinations', ['slug' => 'pantai-temajuk']);
    });
});

describe('POST /api/admin/destinations/{slug}/galleries', function () {
    it('stores and returns the gallery sort order', function (array $existingOrders, array $input, int $expectedOrder) {
        Storage::fake('public');

        $user = User::factory()->create();
        $token = $user->createToken('api-token', ['api:access'])->plainTextToken;

        $destination = Destination::query()->create([
            'slug' => 'pantai-temajuk',
            'title' => 'Pantai Temajuk',
            'description' => 'desc',
            'full_description' => 'full',
            'image' => 'destinations/main.jpg',
            'category' => 'Pantai',
            'price' => 'Rp 10.000',
            'location' => 'Desa Temajuk',
            'open_hours' => '24 jam',
            'facilities' => [],
            'activities' => [],
            'tips' => [],
        ]);

        foreach ($existingOrders as $order) {
            $destination->galleries()->create([
                'image' => "destinations/galleries/existing-{$order}.jpg",
                'sort_order' => $order,
            ]);
        }

        $response = $this->withHeader('Authorization', 'Bearer '.$token)
            ->post('/api/admin/destinations/pantai-temajuk/galleries', [
                ...$input,
                'image' => UploadedFile::fake()->image('gallery.jpg'),
            ])
            ->assertCreated()
            ->assertJsonPath('data.sort_order', $expectedOrder)
            ->assertJsonMissingPath('data.sortOrder');

        $this->assertDatabaseHas('destination_galleries', [
            'id' => $response->json('data.id'),
            'destination_id' => $destination->id,
            'image' => $response->json('data.image'),
            'sort_order' => $expectedOrder,
        ]);
        Storage::disk('public')->assertExists($response->json('data.image'));
    })->with([
        'append to the gallery' => [[1, 2], [], 3],
        'use explicit zero' => [[1, 2], ['sort_order' => 0], 0],
        'start the gallery at one' => [[], [], 1],
    ]);
});

describe('GET /api/admin/destinations/{slug} (adminShow)', function () {
    it('returns a single destination with galleries', function () {
        $destination = Destination::query()->create([
            'slug' => 'pantai-temajuk',
            'title' => 'Pantai Temajuk',
            'description' => 'desc',
            'full_description' => 'full desc',
            'image' => 'destinations/main.jpg',
            'category' => 'Pantai',
            'price' => 'Rp 10.000',
            'location' => 'Desa Temajuk',
            'open_hours' => '24 jam',
            'facilities' => [],
            'activities' => [],
            'tips' => [],
        ]);

        DestinationGallery::query()->create([
            'destination_id' => $destination->id,
            'image' => 'destinations/galleries/g1.jpg',
            'sort_order' => 1,
        ]);

        $this->withHeader('Authorization', 'Bearer '.adminDestinationToken())
            ->getJson('/api/admin/destinations/pantai-temajuk')
            ->assertOk()
            ->assertJsonPath('success', true)
            ->assertJsonPath('data.id', 'pantai-temajuk')
            ->assertJsonPath('data.title', 'Pantai Temajuk')
            ->assertJsonPath('data.galleries.0.image', 'destinations/galleries/g1.jpg');
    });

    it('returns 404 for non-existent slug', function () {
        $this->withHeader('Authorization', 'Bearer '.adminDestinationToken())
            ->getJson('/api/admin/destinations/tidak-ada')
            ->assertNotFound();
    });

    it('rejects unauthenticated request', function () {
        $this->getJson('/api/admin/destinations/pantai-temajuk')
            ->assertUnauthorized();
    });
});

describe('DELETE /api/admin/destinations/galleries/{gallery} (removeGalleryImage)', function () {
    it('removes gallery image and deletes file from storage', function () {
        Storage::fake('public');
        Storage::disk('public')->put('destinations/galleries/g1.jpg', 'content');

        $destination = Destination::query()->create([
            'slug' => 'pantai-temajuk',
            'title' => 'Pantai Temajuk',
            'description' => 'desc',
            'full_description' => 'full',
            'image' => 'destinations/main.jpg',
            'category' => 'Pantai',
            'price' => 'Rp 10.000',
            'location' => 'Desa Temajuk',
            'open_hours' => '24 jam',
            'facilities' => [],
            'activities' => [],
            'tips' => [],
        ]);

        $gallery = DestinationGallery::query()->create([
            'destination_id' => $destination->id,
            'image' => 'destinations/galleries/g1.jpg',
            'sort_order' => 1,
        ]);

        $this->withHeader('Authorization', 'Bearer '.adminDestinationToken())
            ->deleteJson("/api/admin/destinations/galleries/{$gallery->id}")
            ->assertOk()
            ->assertJsonPath('message', 'Galeri destinasi berhasil dihapus.');

        $this->assertDatabaseMissing('destination_galleries', ['id' => $gallery->id]);
        Storage::disk('public')->assertMissing('destinations/galleries/g1.jpg');
    });

    it('rejects unauthenticated request', function () {
        $this->deleteJson('/api/admin/destinations/galleries/1')
            ->assertUnauthorized();
    });
});

const ADMIN_DESTINATION_FOREIGN_GALLERY_MESSAGE = 'Gambar galeri yang dipilih tidak ditemukan pada destinasi ini.';

/**
 * @return array{0: Destination, 1: DestinationGallery}
 */
function adminDestinationWithGallery(string $slug, string $galleryFile): array
{
    Storage::disk('public')->put('destinations/galleries/'.$galleryFile, 'content');

    $destination = Destination::query()->create([
        'slug' => $slug,
        'title' => Str::headline($slug),
        'description' => 'desc',
        'full_description' => 'full',
        'image' => 'destinations/'.$slug.'.jpg',
        'category' => 'Pantai',
        'price' => 'Rp 10.000',
        'location' => 'Desa Temajuk',
        'open_hours' => '24 jam',
        'facilities' => [],
        'activities' => [],
        'tips' => [],
    ]);

    $gallery = DestinationGallery::query()->create([
        'destination_id' => $destination->id,
        'image' => 'destinations/galleries/'.$galleryFile,
        'sort_order' => 1,
    ]);

    return [$destination, $gallery];
}

/**
 * @param  list<int>  $removedGalleryIds
 */
function adminDestinationRemoveGalleryPayload(array $removedGalleryIds): array
{
    return [
        'title' => 'Judul Baru',
        'description' => 'desc baru',
        'fullDescription' => 'full baru',
        'category' => 'Pantai',
        'price' => 'Rp 10.000',
        'location' => 'Desa Temajuk',
        'openHours' => '24 jam',
        'removed_gallery_ids' => $removedGalleryIds,
    ];
}

describe('POST /api/admin/destinations/{slug} (removed_gallery_ids)', function () {
    beforeEach(function () {
        Storage::fake('public');
    });

    it('rejects a gallery id owned by another destination without changing anything', function () {
        [$destinationA, $galleryA] = adminDestinationWithGallery('pantai-a', 'a.jpg');
        [, $galleryB] = adminDestinationWithGallery('pantai-b', 'b.jpg');

        $this->withHeader('Authorization', 'Bearer '.adminDestinationToken())
            ->postJson('/api/admin/destinations/pantai-a', adminDestinationRemoveGalleryPayload([$galleryB->id]))
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['removed_gallery_ids.0' => ADMIN_DESTINATION_FOREIGN_GALLERY_MESSAGE]);

        $this->assertDatabaseHas('destination_galleries', ['id' => $galleryB->id]);
        $this->assertDatabaseHas('destination_galleries', ['id' => $galleryA->id]);
        Storage::disk('public')->assertExists('destinations/galleries/b.jpg');
        Storage::disk('public')->assertExists('destinations/galleries/a.jpg');
        expect($destinationA->fresh()->title)->toBe('Pantai A');
    });

    it('rejects a mix of own and foreign gallery ids without removing any gallery', function () {
        [, $galleryA] = adminDestinationWithGallery('pantai-a', 'a.jpg');
        [, $galleryB] = adminDestinationWithGallery('pantai-b', 'b.jpg');

        $this->withHeader('Authorization', 'Bearer '.adminDestinationToken())
            ->postJson('/api/admin/destinations/pantai-a', adminDestinationRemoveGalleryPayload([$galleryA->id, $galleryB->id]))
            ->assertUnprocessable()
            ->assertJsonMissingValidationErrors(['removed_gallery_ids.0'])
            ->assertJsonValidationErrors(['removed_gallery_ids.1' => ADMIN_DESTINATION_FOREIGN_GALLERY_MESSAGE]);

        $this->assertDatabaseHas('destination_galleries', ['id' => $galleryA->id]);
        $this->assertDatabaseHas('destination_galleries', ['id' => $galleryB->id]);
        Storage::disk('public')->assertExists('destinations/galleries/a.jpg');
        Storage::disk('public')->assertExists('destinations/galleries/b.jpg');
    });

    it('removes own gallery rows and files while leaving other destinations untouched', function () {
        [, $galleryA] = adminDestinationWithGallery('pantai-a', 'a.jpg');
        [, $galleryB] = adminDestinationWithGallery('pantai-b', 'b.jpg');

        $this->withHeader('Authorization', 'Bearer '.adminDestinationToken())
            ->postJson('/api/admin/destinations/pantai-a', adminDestinationRemoveGalleryPayload([$galleryA->id, $galleryA->id]))
            ->assertOk()
            ->assertJsonCount(0, 'data.galleries');

        $this->assertDatabaseMissing('destination_galleries', ['id' => $galleryA->id]);
        Storage::disk('public')->assertMissing('destinations/galleries/a.jpg');
        $this->assertDatabaseHas('destination_galleries', ['id' => $galleryB->id]);
        Storage::disk('public')->assertExists('destinations/galleries/b.jpg');
    });

    it('rejects a gallery id that does not exist with the same message', function () {
        [, $galleryA] = adminDestinationWithGallery('pantai-a', 'a.jpg');

        $this->withHeader('Authorization', 'Bearer '.adminDestinationToken())
            ->postJson('/api/admin/destinations/pantai-a', adminDestinationRemoveGalleryPayload([999999]))
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['removed_gallery_ids.0' => ADMIN_DESTINATION_FOREIGN_GALLERY_MESSAGE]);

        $this->assertDatabaseHas('destination_galleries', ['id' => $galleryA->id]);
        Storage::disk('public')->assertExists('destinations/galleries/a.jpg');
    });
});
