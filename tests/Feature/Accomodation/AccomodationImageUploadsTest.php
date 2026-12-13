<?php

declare(strict_types=1);

use App\Models\Accomodation;
use App\Models\User;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;

function accomodationImagePayload(): array
{
    return [
        'title' => 'Resort Test',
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

function accomodationImageFixture(string $image = 'accomodations/existing.jpg'): Accomodation
{
    return Accomodation::query()->create([
        'slug' => 'resort-test',
        'title' => 'Resort Test',
        'description' => 'Desc.',
        'full_description' => 'Full desc.',
        'image' => $image,
        'category' => 'resort',
        'min_price' => 100000,
        'max_price' => 250000,
        'location' => 'Desa Temajuk',
        'contacs' => '08123456789',
        'facilities' => [],
    ]);
}

beforeEach(function () {
    Storage::fake('public');

    $token = User::factory()->create()->createToken('api-token', ['api:access']);
    $this->withToken($token->plainTextToken);
});

it('rejects an empty slug before storing the image', function (string $title) {
    $this->post('/api/admin/accomodations', ['title' => $title] + accomodationImagePayload() + [
        'image' => UploadedFile::fake()->image('upload.jpg'),
    ])
        ->assertUnprocessable()
        ->assertJsonPath('errors.title.0', 'Judul harus mengandung huruf latin atau angka.');

    $this->assertDatabaseCount(Accomodation::class, 0);
    expect(Storage::disk('public')->allFiles())->toBe([]);
})->with(['!!!', '🌊', '日本料理']);

it('rejects a duplicate slug before storing the image', function () {
    accomodationImageFixture();

    $this->post('/api/admin/accomodations', ['title' => 'Resort  Test'] + accomodationImagePayload() + [
        'image' => UploadedFile::fake()->image('upload.jpg'),
    ])
        ->assertUnprocessable()
        ->assertJsonPath('errors.title.0', 'Judul ini menghasilkan alamat halaman yang sudah dipakai data lain. Gunakan judul lain.');

    $this->assertDatabaseCount(Accomodation::class, 1);
    expect(Storage::disk('public')->allFiles())->toBe([]);
});

it('rejects a text image on create without creating a record', function () {
    $this->postJson('/api/admin/accomodations', accomodationImagePayload() + ['image' => 'destinations/hero.jpg'])
        ->assertUnprocessable()
        ->assertJsonValidationErrors('image');

    $this->assertDatabaseCount(Accomodation::class, 0);
});

it('stores the uploaded image in the accomodations directory', function () {
    $file = UploadedFile::fake()->image('upload.jpg');
    $path = 'accomodations/'.$file->hashName();

    $this->post('/api/admin/accomodations', accomodationImagePayload() + ['image' => $file])
        ->assertCreated()
        ->assertJsonPath('message', 'Akomodasi berhasil dibuat.')
        ->assertJsonPath('data.image', $path);

    Storage::disk('public')->assertExists($path);
});

it('rejects a text image on update and keeps the stored path', function () {
    $accomodation = accomodationImageFixture();

    $this->postJson("/api/admin/accomodations/{$accomodation->slug}", accomodationImagePayload() + [
        'image' => 'destinations/hero.jpg',
    ])
        ->assertUnprocessable()
        ->assertJsonValidationErrors('image');

    expect($accomodation->refresh()->image)->toBe('accomodations/existing.jpg');
});

it('keeps the stored image when the update sends no new image', function (array $image) {
    $accomodation = accomodationImageFixture();
    Storage::disk('public')->put($accomodation->image, 'previous');

    $this->post("/api/admin/accomodations/{$accomodation->slug}", ['title' => 'Resort Baru'] + accomodationImagePayload() + $image)
        ->assertOk()
        ->assertJsonPath('message', 'Akomodasi berhasil diperbarui.')
        ->assertJsonPath('data.title', 'Resort Baru')
        ->assertJsonPath('data.id', 'resort-test')
        ->assertJsonPath('data.image', 'accomodations/existing.jpg');

    expect(Storage::disk('public')->allFiles())->toBe(['accomodations/existing.jpg']);
})->with([
    'omitted' => [[]],
    'empty' => [['image' => '']],
]);

it('replaces the stored image when the update uploads a new one', function () {
    $accomodation = accomodationImageFixture();
    Storage::disk('public')->put($accomodation->image, 'previous');
    $file = UploadedFile::fake()->image('replacement.jpg');
    $path = 'accomodations/'.$file->hashName();

    $this->post("/api/admin/accomodations/{$accomodation->slug}", accomodationImagePayload() + ['image' => $file])
        ->assertOk()
        ->assertJsonPath('data.image', $path);

    Storage::disk('public')->assertExists($path)->assertMissing('accomodations/existing.jpg');
});

it('keeps the previous image and removes the replacement if updating fails', function () {
    $accomodation = accomodationImageFixture();
    Storage::disk('public')->put($accomodation->image, 'previous');
    $file = UploadedFile::fake()->image('replacement.jpg');
    $path = 'accomodations/'.$file->hashName();
    $failure = new RuntimeException('Update failed.');

    Accomodation::updating(function () use ($path, $failure): never {
        Storage::disk('public')->assertExists(['accomodations/existing.jpg', $path]);

        throw $failure;
    });

    $this->withoutExceptionHandling();
    expect(fn () => $this->post("/api/admin/accomodations/{$accomodation->slug}", accomodationImagePayload() + [
        'image' => $file,
    ]))->toThrow($failure);

    expect($accomodation->refresh()->image)->toBe('accomodations/existing.jpg');
    Storage::disk('public')->assertExists('accomodations/existing.jpg')->assertMissing($path);
});

it('removes the uploaded file if creating fails', function () {
    $file = UploadedFile::fake()->image('upload.jpg');
    $path = 'accomodations/'.$file->hashName();
    $failure = new RuntimeException('Insert failed.');

    Accomodation::creating(function () use ($path, $failure): never {
        Storage::disk('public')->assertExists($path);

        throw $failure;
    });

    $this->withoutExceptionHandling();
    expect(fn () => $this->post('/api/admin/accomodations', accomodationImagePayload() + ['image' => $file]))
        ->toThrow($failure);

    $this->assertDatabaseCount(Accomodation::class, 0);
    Storage::disk('public')->assertMissing($path);
});

it('deletes a record without touching files outside its directory', function (string $image) {
    Storage::disk('public')->put('destinations/hero.jpg', 'destination');
    $accomodation = accomodationImageFixture($image);

    $this->deleteJson("/api/admin/accomodations/{$accomodation->slug}")
        ->assertOk()
        ->assertJsonPath('message', 'Akomodasi berhasil dihapus.');

    $this->assertModelMissing($accomodation);
    Storage::disk('public')->assertExists('destinations/hero.jpg');
})->with([
    'another directory' => ['destinations/hero.jpg'],
    'relative path' => ['accomodations/../destinations/hero.jpg'],
]);

it('deletes a record with its own image or a seeded URL', function (string $image) {
    Storage::disk('public')->put('accomodations/existing.jpg', 'own image');
    $accomodation = accomodationImageFixture($image);

    $this->deleteJson("/api/admin/accomodations/{$accomodation->slug}")->assertOk();

    $this->assertModelMissing($accomodation);
    expect(Storage::disk('public')->exists('accomodations/existing.jpg'))
        ->toBe($image !== 'accomodations/existing.jpg');
})->with([
    'own file' => ['accomodations/existing.jpg'],
    'seeded URL' => ['https://images.pexels.com/photos/example.jpg'],
]);

it('shows the upload limit when PHP rejects the file on create', function () {
    $file = UploadedFile::fake()->image('upload.jpg');
    $failedUpload = new UploadedFile($file->getPathname(), 'upload.jpg', 'image/jpeg', UPLOAD_ERR_INI_SIZE, true);

    $this->post('/api/admin/accomodations', accomodationImagePayload() + ['image' => $failedUpload])
        ->assertUnprocessable()
        ->assertJsonPath('errors.image.0', 'Gambar gagal diunggah. Ukuran maksimal 1 MB.');
});

it('keeps the custom image messages on create', function () {
    $this->post('/api/admin/accomodations', accomodationImagePayload() + [
        'image' => UploadedFile::fake()->image('upload.jpg')->size(1025),
    ])
        ->assertUnprocessable()
        ->assertJsonPath('errors.image.0', 'Ukuran gambar tidak boleh lebih dari 1 MB.');
});
