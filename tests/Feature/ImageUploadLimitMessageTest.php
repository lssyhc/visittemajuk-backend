<?php

declare(strict_types=1);

use App\Models\Accomodation;
use App\Models\Destination;
use App\Models\DestinationGallery;
use App\Models\PhotographyTip;
use App\Models\SiteSetting;
use App\Models\User;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;

function failedImageUpload(string $name = 'upload.jpg'): UploadedFile
{
    $file = UploadedFile::fake()->image($name);

    return new UploadedFile($file->getPathname(), $name, 'image/jpeg', UPLOAD_ERR_INI_SIZE, true);
}

function uploadLimitDestinationPayload(): array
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

function uploadLimitDestination(): Destination
{
    Storage::disk('public')->put('destinations/existing.jpg', 'old');

    return Destination::query()->create([
        'slug' => 'pantai-lama',
        'title' => 'Pantai Lama',
        'description' => 'desc lama',
        'full_description' => 'full lama',
        'image' => 'destinations/existing.jpg',
        'category' => 'Pantai',
        'price' => 'Rp 5.000',
        'location' => 'Desa Temajuk',
        'open_hours' => '24 jam',
        'facilities' => [],
        'activities' => [],
        'tips' => [],
    ]);
}

beforeEach(function () {
    Storage::fake('public');

    $this->withToken(User::factory()->create()->createToken('api-token', ['api:access'])->plainTextToken);
});

describe('POST /api/admin/destinations', function () {
    it('shows the upload limit when the main image or a gallery image fails to upload', function (string $field, array $files, string $message) {
        $response = $this->post('/api/admin/destinations', uploadLimitDestinationPayload() + $files)
            ->assertUnprocessable();

        expect($response->json('errors')[$field][0] ?? null)->toBe($message);

        $this->assertDatabaseCount(Destination::class, 0);
        $this->assertDatabaseCount(DestinationGallery::class, 0);
        expect(Storage::disk('public')->allFiles())->toBe([]);
    })->with([
        'image' => fn () => ['image', ['image' => failedImageUpload()], 'Gambar gagal diunggah. Ukuran maksimal 1 MB.'],
        'gallery' => fn () => ['gallery.0', [
            'image' => UploadedFile::fake()->image('main.jpg'),
            'gallery' => [failedImageUpload('gallery.jpg')],
        ], 'Gambar galeri gagal diunggah. Ukuran maksimal 1 MB.'],
    ]);

    it('keeps the custom map URL message', function () {
        $this->post('/api/admin/destinations', uploadLimitDestinationPayload() + [
            'image' => UploadedFile::fake()->image('main.jpg'),
            'locationMap' => 'peta-temajuk',
        ])
            ->assertUnprocessable()
            ->assertJsonPath('errors.locationMap.0', 'Tautan peta harus berupa URL lengkap yang diawali http:// atau https://.');
    });
});

describe('POST /api/admin/destinations/{slug} (update)', function () {
    it('shows the upload limit when the main image or a gallery image fails to upload', function (string $field, array $files, string $message) {
        $destination = uploadLimitDestination();
        $before = $destination->fresh()->getAttributes();

        $response = $this->post('/api/admin/destinations/pantai-lama', uploadLimitDestinationPayload() + $files)
            ->assertUnprocessable();

        expect($response->json('errors')[$field][0] ?? null)->toBe($message);

        expect($destination->fresh()->getAttributes())->toBe($before);
        $this->assertDatabaseCount(DestinationGallery::class, 0);
        expect(Storage::disk('public')->allFiles())->toBe(['destinations/existing.jpg']);
    })->with([
        'image' => fn () => ['image', ['image' => failedImageUpload()], 'Gambar gagal diunggah. Ukuran maksimal 1 MB.'],
        'gallery' => fn () => ['gallery.0', ['gallery' => [failedImageUpload('gallery.jpg')]], 'Gambar galeri gagal diunggah. Ukuran maksimal 1 MB.'],
    ]);

    it('keeps the custom map URL and removed gallery messages', function () {
        uploadLimitDestination();

        $this->post('/api/admin/destinations/pantai-lama', uploadLimitDestinationPayload() + [
            'locationMap' => 'peta-temajuk',
            'removed_gallery_ids' => [999],
        ])
            ->assertUnprocessable()
            ->assertJsonPath('errors.locationMap.0', 'Tautan peta harus berupa URL lengkap yang diawali http:// atau https://.')
            ->assertJsonValidationErrors(['removed_gallery_ids.0' => 'Gambar galeri yang dipilih tidak ditemukan pada destinasi ini.']);
    });
});

describe('POST /api/admin/destinations/{slug}/galleries', function () {
    it('shows the upload limit when the gallery image fails to upload', function () {
        uploadLimitDestination();

        $this->post('/api/admin/destinations/pantai-lama/galleries', ['image' => failedImageUpload()])
            ->assertUnprocessable()
            ->assertJsonPath('errors.image.0', 'Gambar gagal diunggah. Ukuran maksimal 1 MB.');

        $this->assertDatabaseCount(DestinationGallery::class, 0);
        expect(Storage::disk('public')->allFiles())->toBe(['destinations/existing.jpg']);
    });
});

describe('Photography tips', function () {
    it('shows the upload limit when the image fails to upload on create', function () {
        $this->post('/api/admin/photography-tips', [
            'title' => 'Golden Hour',
            'description' => 'Shoot during golden hour.',
            'image' => failedImageUpload(),
        ])
            ->assertUnprocessable()
            ->assertJsonPath('errors.image.0', 'Gambar gagal diunggah. Ukuran maksimal 1 MB.');

        $this->assertDatabaseCount(PhotographyTip::class, 0);
        expect(Storage::disk('public')->allFiles())->toBe([]);
    });

    it('shows the upload limit when the image fails to upload on update', function () {
        Storage::disk('public')->put('photography-tips/old.jpg', 'old');
        $tip = PhotographyTip::query()->create([
            'title' => 'Golden Hour',
            'description' => 'Shoot during golden hour.',
            'image' => 'photography-tips/old.jpg',
            'order' => 4,
        ]);
        $before = $tip->fresh()->getAttributes();

        $this->post("/api/admin/photography-tips/{$tip->id}", [
            '_method' => 'PUT',
            'title' => 'Blue Hour',
            'image' => failedImageUpload(),
        ])
            ->assertUnprocessable()
            ->assertJsonPath('errors.image.0', 'Gambar gagal diunggah. Ukuran maksimal 1 MB.');

        expect($tip->fresh()->getAttributes())->toBe($before);
        expect(Storage::disk('public')->allFiles())->toBe(['photography-tips/old.jpg']);
    });
});

describe('PUT /api/admin/site/settings', function () {
    it('shows the upload limit when a home image fails to upload', function (string $group, string $message) {
        Storage::disk('public')->put("home/{$group}-existing.jpg", 'old');
        SiteSetting::query()->create([
            'key' => "home.{$group}",
            'value' => ['title' => 'Lama', 'image' => "home/{$group}-existing.jpg"],
        ]);
        $before = SiteSetting::query()->get()->map->getAttributes()->all();

        $response = $this->post('/api/admin/site/settings', [
            '_method' => 'PUT',
            'home' => [$group => ['title' => 'Baru', 'image' => failedImageUpload()]],
        ])->assertUnprocessable();

        expect($response->json('errors')["home.{$group}.image"][0] ?? null)->toBe($message);

        expect(SiteSetting::query()->get()->map->getAttributes()->all())->toBe($before);
        expect(Storage::disk('public')->allFiles())->toBe(["home/{$group}-existing.jpg"]);
    })->with([
        'hero' => ['hero', 'Gambar hero gagal diunggah. Ukuran maksimal 1 MB.'],
        'intro' => ['intro', 'Gambar pendukung gagal diunggah. Ukuran maksimal 1 MB.'],
        'transport_cta' => ['transport_cta', 'Gambar call to action gagal diunggah. Ukuran maksimal 1 MB.'],
    ]);
});

function uploadLimitAccomodationPayload(): array
{
    return [
        'title' => 'Resort Baru',
        'description' => 'Deskripsi singkat.',
        'fullDescription' => 'Deskripsi lengkap.',
        'category' => 'resort',
        'minPrice' => 100000,
        'maxPrice' => 250000,
        'location' => 'Desa Temajuk',
        'contacs' => '08123456789',
        'roomTypes' => [
            ['name' => 'Standard', 'description' => 'Kamar standar', 'capacity' => 2, 'price' => 100000],
        ],
    ];
}

function uploadLimitAccomodation(): Accomodation
{
    Storage::disk('public')->put('accomodations/existing.jpg', 'old');

    return Accomodation::query()->create([
        'slug' => 'resort-test',
        'title' => 'Resort Test',
        'description' => 'Desc.',
        'full_description' => 'Full desc.',
        'image' => 'accomodations/existing.jpg',
        'category' => 'resort',
        'min_price' => 100000,
        'max_price' => 250000,
        'location' => 'Desa Temajuk',
        'contacs' => '08123456789',
        'facilities' => [],
    ]);
}

describe('POST /api/admin/accomodations/{slug} (update)', function () {
    it('shows the upload limit when the image fails to upload', function () {
        $accomodation = uploadLimitAccomodation();
        $before = $accomodation->fresh()->getAttributes();

        $this->post('/api/admin/accomodations/resort-test', uploadLimitAccomodationPayload() + [
            'image' => failedImageUpload(),
        ])
            ->assertUnprocessable()
            ->assertJsonPath('errors.image.0', 'Gambar gagal diunggah. Ukuran maksimal 1 MB.');

        expect($accomodation->fresh()->getAttributes())->toBe($before);
        $this->assertDatabaseCount('room_types', 0);
        expect(Storage::disk('public')->allFiles())->toBe(['accomodations/existing.jpg']);
    });

    it('keeps the custom category, URL, price, and room type messages', function () {
        uploadLimitAccomodation();

        $response = $this->post('/api/admin/accomodations/resort-test', [
            'category' => 'hotel',
            'siteUrl' => 'bukan-url',
            'minPrice' => 250000,
            'maxPrice' => 100000,
            'roomTypes' => [['name' => '', 'description' => 'Kamar standar', 'capacity' => 2, 'price' => 100000]],
        ] + uploadLimitAccomodationPayload())->assertUnprocessable();

        $errors = $response->json('errors');

        expect($errors['category'][0])->toBe('Kategori harus salah satu dari: resort, wisma, bungalow, homestay, villa.')
            ->and($errors['siteUrl'][0])->toBe('URL website harus berupa URL yang valid.')
            ->and($errors['maxPrice'][0])->toBe('Harga maksimum tidak boleh lebih kecil dari harga minimum.')
            ->and($errors['roomTypes.0.name'][0])->toBe('Nama tipe kamar wajib diisi.');
    });
});
