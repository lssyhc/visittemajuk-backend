<?php

declare(strict_types=1);

use App\Models\Accomodation;
use App\Models\AccomodationGalleries;
use App\Models\Culinary;
use App\Models\CulinaryGalleries;
use App\Models\PhotoSpot;
use App\Models\PhotoSpotGalleries;
use App\Models\User;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;

function photoSpotUploadPayload(): array
{
    return [
        'title' => 'Sunset Point',
        'description' => 'View of the coast.',
        'full_description' => 'View of the coast at sunset.',
        'category' => 'Pantai',
        'bestHour' => '17:00',
        'location' => 'Temajuk',
        'nearestAttraction' => ['Pantai Temajuk'],
    ];
}

function photoSpotUploadFixture(string $image = 'photospots/existing.jpg'): PhotoSpot
{
    return PhotoSpot::query()->create(photoSpotUploadPayload() + [
        'slug' => 'sunset-point',
        'tips' => [],
        'image' => $image,
    ]);
}

function galleryUploadPayload(string $model): array
{
    return match ($model) {
        PhotoSpotGalleries::class => ['photo_spot_id' => photoSpotUploadFixture()->id],
        AccomodationGalleries::class => ['accomodation_id' => Accomodation::query()->create([
            'slug' => 'test-resort',
            'title' => 'Test Resort',
            'description' => 'Resort description.',
            'full_description' => 'Full resort description.',
            'image' => 'accomodations/resort.jpg',
            'category' => 'resort',
            'min_price' => 100000,
            'max_price' => 250000,
            'location' => 'Temajuk',
            'contacs' => '08123456789',
            'facilities' => [],
        ])->id],
        CulinaryGalleries::class => [
            'culinary_id' => Culinary::query()->create([
                'slug' => 'test-restaurant',
                'title' => 'Test Restaurant',
                'description' => 'Restaurant description.',
                'full_description' => 'Full restaurant description.',
                'image' => 'culinaries/restaurant.jpg',
                'category' => 'Seafood',
                'price' => 50000,
                'location' => 'Temajuk',
                'open_hours' => '09:00-17:00',
                'contact' => '08123456789',
            ])->id,
            'order' => 1,
        ],
    };
}

function imageUploadRequest(string $model, string $url, bool $update): array
{
    $payload = $model === PhotoSpot::class ? photoSpotUploadPayload() : galleryUploadPayload($model);

    if ($update) {
        $url .= '/'.photoSpotUploadFixture()->id;
    }

    return [$url, $payload];
}

$galleryUploads = [
    'photo spot gallery' => [PhotoSpotGalleries::class, '/api/admin/photoSpotGalleries', 'photospots/galleries'],
    'accommodation gallery' => [AccomodationGalleries::class, '/api/admin/accomodationGalleries', 'accomodations/galleries'],
    'culinary gallery' => [CulinaryGalleries::class, '/api/culinaryGalleries', 'culinaries/galleries'],
];

dataset('gallery uploads', $galleryUploads);

dataset('image uploads', [
    'photo spot' => [PhotoSpot::class, '/api/admin/photoSpots', 'photospots'],
    ...$galleryUploads,
]);

beforeEach(function () {
    Storage::fake('public');

    $token = User::factory()->create()->createToken('api-token', ['api:access']);
    $this->withToken($token->plainTextToken);
});

it('rejects an empty slug before storing the image', function (string $title) {
    $this->post('/api/admin/photoSpots', ['title' => $title] + photoSpotUploadPayload() + [
        'image' => UploadedFile::fake()->image('upload.jpg'),
    ])
        ->assertUnprocessable()
        ->assertJsonPath('errors.title.0', 'Judul harus mengandung huruf latin atau angka.');

    $this->assertDatabaseCount(PhotoSpot::class, 0);
    expect(Storage::disk('public')->allFiles())->toBe([]);
})->with(['!!!', '🌊', '日本料理']);

it('rejects a duplicate slug before storing the image', function () {
    photoSpotUploadFixture();

    $this->post('/api/admin/photoSpots', ['title' => 'Sunset  Point'] + photoSpotUploadPayload() + [
        'image' => UploadedFile::fake()->image('upload.jpg'),
    ])
        ->assertUnprocessable()
        ->assertJsonPath('errors.title.0', 'Judul ini menghasilkan alamat halaman yang sudah dipakai data lain. Gunakan judul lain.');

    $this->assertDatabaseCount(PhotoSpot::class, 1);
    expect(Storage::disk('public')->allFiles())->toBe([]);
});

it('rejects a text image without creating a record', function (string $model, string $url, string $directory) {
    $payload = $model === PhotoSpot::class ? photoSpotUploadPayload() : galleryUploadPayload($model);

    $this->postJson($url, $payload + ['image' => 'destinations/hero.jpg'])
        ->assertUnprocessable()
        ->assertJsonValidationErrors('image');

    $this->assertDatabaseCount(new $model, 0);
})->with('image uploads');

it('rejects an accommodation gallery image sent as multipart text', function () {
    $this->withHeader('Content-Type', 'multipart/form-data')
        ->post('/api/admin/accomodationGalleries', galleryUploadPayload(AccomodationGalleries::class) + [
            'image' => '[object Object]',
        ])
        ->assertUnprocessable()
        ->assertJsonValidationErrors('image');

    $this->assertDatabaseCount(AccomodationGalleries::class, 0);
});

it('stores the jpg in its own directory and returns its path', function (string $model, string $url, string $directory) {
    $payload = $model === PhotoSpot::class ? photoSpotUploadPayload() : galleryUploadPayload($model);
    $file = UploadedFile::fake()->image('upload.jpg');
    $path = $directory.'/'.$file->hashName();

    $this->post($url, $payload + ['image' => $file])
        ->assertCreated()
        ->assertJsonPath('data.image', $path);

    Storage::disk('public')->assertExists($path);
})->with('image uploads');

dataset('image upload requests', [
    'photo spot update' => [PhotoSpot::class, '/api/admin/photoSpots', 'photospots', true],
    'photo spot create' => [PhotoSpot::class, '/api/admin/photoSpots', 'photospots'],
    ...$galleryUploads,
]);

it('shows the upload limit when PHP rejects the file', function (string $model, string $url, string $directory, bool $update = false) {
    [$url, $payload] = imageUploadRequest($model, $url, $update);
    $file = UploadedFile::fake()->image('upload.jpg');
    $failedUpload = new UploadedFile($file->getPathname(), 'upload.jpg', 'image/jpeg', UPLOAD_ERR_INI_SIZE, true);

    $this->post($url, $payload + ['image' => $failedUpload])
        ->assertUnprocessable()
        ->assertJsonPath('errors.image.0', 'Gambar gagal diunggah. Ukuran maksimal 1 MB.');
})->with('image upload requests');

it('keeps the max-size validation message for a 1025 KB file', function (string $model, string $url, string $directory, bool $update = false) {
    [$url, $payload] = imageUploadRequest($model, $url, $update);

    $this->post($url, $payload + ['image' => UploadedFile::fake()->image('upload.jpg')->size(1025)])
        ->assertUnprocessable()
        ->assertJsonPath('errors.image.0', 'Gambar tidak boleh lebih dari 1024 KB.');
})->with('image upload requests');

it('cleans up the uploaded file if inserting a record fails', function (string $model, string $url, string $directory) {
    $payload = $model === PhotoSpot::class ? photoSpotUploadPayload() : galleryUploadPayload($model);
    $file = UploadedFile::fake()->image('upload.jpg');
    $path = $directory.'/'.$file->hashName();
    $failure = new RuntimeException('Insert failed.');

    $model::creating(function () use ($path, $failure): never {
        Storage::disk('public')->assertExists($path);

        throw $failure;
    });

    $this->withoutExceptionHandling();
    expect(fn () => $this->post($url, $payload + ['image' => $file]))->toThrow($failure);

    $this->assertDatabaseCount($model, 0);
    Storage::disk('public')->assertMissing($path);
})->with('image uploads');

it('replaces the previous image when the photo spot update succeeds and keeps the slug for a duplicate title', function () {
    $spot = photoSpotUploadFixture();
    $spot->replicate()->fill(['slug' => 'spot-lain', 'title' => 'Spot Lain'])->save();
    $previousPath = $spot->image;
    Storage::disk('public')->put($previousPath, 'previous');

    $file = UploadedFile::fake()->image('replacement.jpg');
    $path = 'photospots/'.$file->hashName();

    $this->post("/api/admin/photoSpots/{$spot->id}", ['title' => 'Spot Lain'] + photoSpotUploadPayload() + ['image' => $file])
        ->assertOk()
        ->assertJsonPath('data.title', 'Spot Lain')
        ->assertJsonPath('data.slug', 'sunset-point')
        ->assertJsonPath('data.image', $path);

    expect($spot->refresh()->slug)->toBe('sunset-point');
    Storage::disk('public')->assertExists($path)->assertMissing($previousPath);
});

it('keeps the previous photo spot image when no replacement is uploaded and keeps the slug after renaming', function () {
    $spot = photoSpotUploadFixture();
    Storage::disk('public')->put($spot->image, 'previous');

    $this->post("/api/admin/photoSpots/{$spot->id}", ['title' => 'Sunset Point Baru'] + photoSpotUploadPayload())
        ->assertOk()
        ->assertJsonPath('data.title', 'Sunset Point Baru')
        ->assertJsonPath('data.slug', 'sunset-point')
        ->assertJsonPath('data.image', $spot->image);

    expect($spot->refresh()->slug)->toBe('sunset-point');
    expect(Storage::disk('public')->allFiles())->toBe([$spot->image]);
});

it('keeps the previous photo spot image and cleans up its replacement if updating fails', function () {
    $spot = photoSpotUploadFixture();
    $previousPath = $spot->image;
    Storage::disk('public')->put($previousPath, 'previous');

    $file = UploadedFile::fake()->image('replacement.jpg');
    $path = 'photospots/'.$file->hashName();
    $failure = new RuntimeException('Update failed.');

    PhotoSpot::updating(function () use ($previousPath, $path, $failure): never {
        Storage::disk('public')->assertExists([$previousPath, $path]);

        throw $failure;
    });

    $this->withoutExceptionHandling();
    expect(fn () => $this->post("/api/admin/photoSpots/{$spot->id}", photoSpotUploadPayload() + [
        'image' => $file,
    ]))->toThrow($failure);

    expect($spot->refresh()->image)->toBe($previousPath);
    Storage::disk('public')->assertExists($previousPath)->assertMissing($path);
});

it('deletes a gallery record while preserving files from other directories', function (string $model, string $url, string $directory, string $image) {
    Storage::disk('public')->put('destinations/hero.jpg', 'destination');
    $gallery = $model::query()->create(galleryUploadPayload($model) + ['image' => $image]);

    $this->deleteJson($url.'/'.$gallery->getKey())->assertOk();

    $this->assertModelMissing($gallery);
    Storage::disk('public')->assertExists('destinations/hero.jpg');
})->with('gallery uploads')->with([
    'another directory' => ['destinations/hero.jpg'],
    'legacy relative path' => ['photospots/../destinations/hero.jpg'],
]);

it('deletes a photo spot with a local image or a seeded URL', function (string $image) {
    $spot = photoSpotUploadFixture($image);
    Storage::disk('public')->put('photospots/existing.jpg', 'photo spot');

    $this->deleteJson("/api/admin/photoSpots/{$spot->id}")->assertOk();

    $this->assertModelMissing($spot);
    if ($image === 'photospots/existing.jpg') {
        Storage::disk('public')->assertMissing('photospots/existing.jpg');
    } else {
        Storage::disk('public')->assertExists('photospots/existing.jpg');
    }
})->with([
    'local file' => ['photospots/existing.jpg'],
    'seeded URL' => ['https://images.pexels.com/photos/example.jpg'],
]);

it('deletes an owned image only after deleting its record', function (string $model, string $url, string $directory) {
    $path = $directory.'/existing.jpg';
    Storage::disk('public')->put($path, 'uploaded');
    $record = $model === PhotoSpot::class
        ? photoSpotUploadFixture($path)
        : $model::query()->create(galleryUploadPayload($model) + ['image' => $path]);

    $model::deleted(function () use ($path): void {
        Storage::disk('public')->assertExists($path);
    });

    $this->deleteJson($url.'/'.$record->getKey())->assertOk();

    $this->assertModelMissing($record);
    Storage::disk('public')->assertMissing($path);
})->with('image uploads');

it('keeps the gallery image when a legacy photo spot references it as its main image', function () {
    $path = 'photospots/galleries/owned.jpg';
    $spot = photoSpotUploadFixture($path);
    Storage::disk('public')->put($path, 'gallery image');

    $this->deleteJson("/api/admin/photoSpots/{$spot->id}")->assertOk();

    $this->assertModelMissing($spot);
    Storage::disk('public')->assertExists($path);
});

it('deletes the current image when the bound photo spot still holds a previous path', function () {
    $spot = photoSpotUploadFixture();
    $path = 'photospots/replacement.jpg';
    Storage::disk('public')->put($path, 'replacement');

    PhotoSpot::retrieved(function (PhotoSpot $boundSpot) use ($spot, $path): void {
        if ($boundSpot->getKey() === $spot->getKey()) {
            PhotoSpot::query()->whereKey($spot->getKey())->update(['image' => $path]);
        }
    });

    $this->deleteJson("/api/admin/photoSpots/{$spot->id}")->assertOk();

    $this->assertModelMissing($spot);
    Storage::disk('public')->assertMissing($path);
});
