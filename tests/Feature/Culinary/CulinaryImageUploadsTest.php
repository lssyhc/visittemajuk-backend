<?php

declare(strict_types=1);

use App\Models\Culinary;
use App\Models\User;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;

function culinaryImagePayload(): array
{
    return [
        'title' => 'Warung Pantai',
        'description' => 'Seafood segar.',
        'full_description' => 'Seafood segar di tepi pantai.',
        'category' => 'Seafood',
        'price' => 'Rp50.000',
        'location' => 'Temajuk',
        'location_map' => 'https://www.google.com/maps/embed?pb=!1m18!1m12!1m3!1d3989.2!2d109.17!3d2.01',
        'open_hours' => '09:00-17:00',
        'contact' => '08123456789',
    ];
}

function culinaryImageFixture(string $image = 'culinaries/existing.jpg'): Culinary
{
    return Culinary::query()->create(culinaryImagePayload() + ['slug' => 'warung-pantai', 'image' => $image]);
}

beforeEach(function () {
    Storage::fake('public');

    $token = User::factory()->create()->createToken('api-token', ['api:access']);
    $this->withToken($token->plainTextToken);
});

it('rejects an empty slug before storing the image', function (string $title) {
    $this->post('/api/culinaries', ['title' => $title] + culinaryImagePayload() + [
        'image' => UploadedFile::fake()->image('upload.jpg'),
    ])
        ->assertUnprocessable()
        ->assertJsonPath('errors.title.0', 'Judul harus mengandung huruf latin atau angka.');

    $this->assertDatabaseCount(Culinary::class, 0);
    expect(Storage::disk('public')->allFiles())->toBe([]);
})->with(['!!!', '🌊', '日本料理']);

it('rejects a duplicate slug before storing the image', function () {
    culinaryImageFixture();

    $this->post('/api/culinaries', ['title' => 'Warung  Pantai'] + culinaryImagePayload() + [
        'image' => UploadedFile::fake()->image('upload.jpg'),
    ])
        ->assertUnprocessable()
        ->assertJsonPath('errors.title.0', 'Judul ini menghasilkan alamat halaman yang sudah dipakai data lain. Gunakan judul lain.');

    $this->assertDatabaseCount(Culinary::class, 1);
    expect(Storage::disk('public')->allFiles())->toBe([]);
});

it('removes the uploaded image when the slug collides at insert', function () {
    $image = UploadedFile::fake()->image('upload.jpg');
    $path = 'culinaries/'.$image->hashName();

    Culinary::creating(function (Culinary $culinary) use ($path): void {
        Storage::disk('public')->assertExists($path);
        $culinary->getConnection()->table('culinaries')->insert([
            ...$culinary->getAttributes(),
            'image' => 'culinaries/existing.jpg',
        ]);
    });

    $this->post('/api/culinaries', culinaryImagePayload() + ['image' => $image])
        ->assertUnprocessable()
        ->assertJsonPath('errors.title.0', 'Judul ini menghasilkan alamat halaman yang sudah dipakai data lain. Gunakan judul lain.');

    $this->assertDatabaseCount(Culinary::class, 0);
    expect(Storage::disk('public')->allFiles())->toBe([]);
});

it('propagates a unique constraint violation on another column', function () {
    $existing = culinaryImageFixture();

    Culinary::creating(function (Culinary $culinary) use ($existing): void {
        $culinary->id = $existing->id;
    });

    $this->withoutExceptionHandling();
    expect(fn () => $this->post('/api/culinaries', ['title' => 'Warung Baru'] + culinaryImagePayload() + [
        'image' => UploadedFile::fake()->image('upload.jpg'),
    ]))->toThrow(UniqueConstraintViolationException::class, 'PRIMARY');

    $this->assertDatabaseCount(Culinary::class, 1);
    expect(Storage::disk('public')->allFiles())->toBe([]);
});

it('rejects a text image on create without creating a record', function () {
    $this->postJson('/api/culinaries', culinaryImagePayload() + ['image' => 'destinations/hero.jpg'])
        ->assertUnprocessable()
        ->assertJsonValidationErrors('image');

    $this->assertDatabaseCount(Culinary::class, 0);
});

it('stores the uploaded image in the culinaries directory', function () {
    $file = UploadedFile::fake()->image('upload.jpg');
    $path = 'culinaries/'.$file->hashName();

    $this->post('/api/culinaries', culinaryImagePayload() + ['image' => $file])
        ->assertCreated()
        ->assertJsonPath('message', 'Kuliner berhasil dibuat.')
        ->assertJsonPath('data.image', $path);

    Storage::disk('public')->assertExists($path);
});

it('rejects a text image on update and keeps the stored path', function () {
    $culinary = culinaryImageFixture();

    $this->postJson("/api/culinaries/{$culinary->id}", culinaryImagePayload() + [
        'image' => 'destinations/hero.jpg',
    ])
        ->assertUnprocessable()
        ->assertJsonValidationErrors('image');

    expect($culinary->refresh()->image)->toBe('culinaries/existing.jpg');
});

it('keeps the stored image when the update sends no new image and keeps the slug after renaming', function (array $image) {
    $culinary = culinaryImageFixture();
    Storage::disk('public')->put($culinary->image, 'previous');

    $this->post("/api/culinaries/{$culinary->id}", ['title' => 'Warung Baru'] + culinaryImagePayload() + $image)
        ->assertOk()
        ->assertJsonPath('message', 'Kuliner berhasil diperbarui.')
        ->assertJsonPath('data.title', 'Warung Baru')
        ->assertJsonPath('data.slug', 'warung-pantai')
        ->assertJsonPath('data.image', 'culinaries/existing.jpg');

    expect($culinary->refresh()->slug)->toBe('warung-pantai');
    expect(Storage::disk('public')->allFiles())->toBe(['culinaries/existing.jpg']);
})->with([
    'omitted' => [[]],
    'empty' => [['image' => '']],
]);

it('replaces the stored image when the update uploads a new one and keeps the slug for a duplicate title', function () {
    $culinary = culinaryImageFixture();
    $culinary->replicate()->fill(['slug' => 'warung-lain', 'title' => 'Warung Lain'])->save();
    Storage::disk('public')->put($culinary->image, 'previous');
    $file = UploadedFile::fake()->image('replacement.jpg');
    $path = 'culinaries/'.$file->hashName();

    $this->post("/api/culinaries/{$culinary->id}", ['title' => 'Warung Lain'] + culinaryImagePayload() + ['image' => $file])
        ->assertOk()
        ->assertJsonPath('data.title', 'Warung Lain')
        ->assertJsonPath('data.slug', 'warung-pantai')
        ->assertJsonPath('data.image', $path);

    expect($culinary->refresh()->slug)->toBe('warung-pantai');
    Storage::disk('public')->assertExists($path)->assertMissing('culinaries/existing.jpg');
});

it('keeps the previous image and removes the replacement if updating fails', function () {
    $culinary = culinaryImageFixture();
    Storage::disk('public')->put($culinary->image, 'previous');
    $file = UploadedFile::fake()->image('replacement.jpg');
    $path = 'culinaries/'.$file->hashName();
    $failure = new RuntimeException('Update failed.');

    Culinary::updating(function () use ($path, $failure): never {
        Storage::disk('public')->assertExists(['culinaries/existing.jpg', $path]);

        throw $failure;
    });

    $this->withoutExceptionHandling();
    expect(fn () => $this->post("/api/culinaries/{$culinary->id}", culinaryImagePayload() + [
        'image' => $file,
    ]))->toThrow($failure);

    expect($culinary->refresh()->image)->toBe('culinaries/existing.jpg');
    Storage::disk('public')->assertExists('culinaries/existing.jpg')->assertMissing($path);
});

it('removes the uploaded file if creating fails', function () {
    $file = UploadedFile::fake()->image('upload.jpg');
    $path = 'culinaries/'.$file->hashName();
    $failure = new RuntimeException('Insert failed.');

    Culinary::creating(function () use ($path, $failure): never {
        Storage::disk('public')->assertExists($path);

        throw $failure;
    });

    $this->withoutExceptionHandling();
    expect(fn () => $this->post('/api/culinaries', culinaryImagePayload() + ['image' => $file]))
        ->toThrow($failure);

    $this->assertDatabaseCount(Culinary::class, 0);
    Storage::disk('public')->assertMissing($path);
});

it('deletes a record without touching files outside its directory', function (string $image) {
    Storage::disk('public')->put('destinations/hero.jpg', 'destination');
    $culinary = culinaryImageFixture($image);

    $this->deleteJson("/api/culinaries/{$culinary->id}")
        ->assertOk()
        ->assertJsonPath('message', 'Kuliner berhasil dihapus.');

    $this->assertModelMissing($culinary);
    Storage::disk('public')->assertExists('destinations/hero.jpg');
})->with([
    'another directory' => ['destinations/hero.jpg'],
    'relative path' => ['culinaries/../destinations/hero.jpg'],
]);

it('deletes a record with its own image or a seeded URL', function (string $image) {
    Storage::disk('public')->put('culinaries/existing.jpg', 'own image');
    $culinary = culinaryImageFixture($image);

    $this->deleteJson("/api/culinaries/{$culinary->id}")->assertOk();

    $this->assertModelMissing($culinary);
    expect(Storage::disk('public')->exists('culinaries/existing.jpg'))
        ->toBe($image !== 'culinaries/existing.jpg');
})->with([
    'own file' => ['culinaries/existing.jpg'],
    'seeded URL' => ['https://images.pexels.com/photos/example.jpg'],
]);

it('shows the upload limit when PHP rejects the file', function (bool $update) {
    $url = $update ? '/api/culinaries/'.culinaryImageFixture()->id : '/api/culinaries';
    $file = UploadedFile::fake()->image('upload.jpg');
    $failedUpload = new UploadedFile($file->getPathname(), 'upload.jpg', 'image/jpeg', UPLOAD_ERR_INI_SIZE, true);

    $this->post($url, culinaryImagePayload() + ['image' => $failedUpload])
        ->assertUnprocessable()
        ->assertJsonPath('errors.image.0', 'Gambar gagal diunggah. Ukuran maksimal 1 MB.');
})->with([
    'create' => [false],
    'update' => [true],
]);
