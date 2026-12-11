<?php

declare(strict_types=1);

use App\Models\Banner;
use App\Models\User;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;

function bannerImagePayload(): array
{
    return [
        'title' => 'Banner Destinasi',
        'description' => 'Jelajahi Temajuk.',
        'menu' => 'destinasi',
    ];
}

function bannerImageFixture(string $image = 'banners/existing.jpg'): Banner
{
    return Banner::query()->create(bannerImagePayload() + ['image' => $image]);
}

beforeEach(function () {
    Storage::fake('public');

    $token = User::factory()->create()->createToken('api-token', ['api:access']);
    $this->withToken($token->plainTextToken);
});

it('rejects a text image on create without creating a record', function () {
    $this->postJson('/api/banners', bannerImagePayload() + ['image' => 'destinations/hero.jpg'])
        ->assertUnprocessable()
        ->assertJsonValidationErrors('image');

    $this->assertDatabaseCount(Banner::class, 0);
});

it('stores the uploaded image in the banners directory', function () {
    $file = UploadedFile::fake()->image('upload.jpg');
    $path = 'banners/'.$file->hashName();

    $this->post('/api/banners', bannerImagePayload() + ['image' => $file])
        ->assertCreated()
        ->assertJsonPath('message', 'Banner berhasil ditambahkan.')
        ->assertJsonPath('data.image', $path);

    Storage::disk('public')->assertExists($path);
});

it('rejects a text image on update and keeps the stored path', function () {
    $banner = bannerImageFixture();

    $this->postJson("/api/banners/{$banner->id}", bannerImagePayload() + [
        'image' => 'destinations/hero.jpg',
    ])
        ->assertUnprocessable()
        ->assertJsonValidationErrors('image');

    expect($banner->refresh()->image)->toBe('banners/existing.jpg');
});

it('keeps the stored image when the update sends no new image', function (array $image) {
    $banner = bannerImageFixture();
    Storage::disk('public')->put($banner->image, 'previous');

    $this->post("/api/banners/{$banner->id}", ['title' => 'Banner Baru'] + bannerImagePayload() + $image)
        ->assertOk()
        ->assertJsonPath('message', 'Banner berhasil diperbarui.')
        ->assertJsonPath('data.title', 'Banner Baru')
        ->assertJsonPath('data.image', 'banners/existing.jpg');

    expect(Storage::disk('public')->allFiles())->toBe(['banners/existing.jpg']);
})->with([
    'omitted' => [[]],
    'empty' => [['image' => '']],
]);

it('replaces the stored image when the update uploads a new one', function () {
    $banner = bannerImageFixture();
    Storage::disk('public')->put($banner->image, 'previous');
    $file = UploadedFile::fake()->image('replacement.jpg');
    $path = 'banners/'.$file->hashName();

    $this->post("/api/banners/{$banner->id}", bannerImagePayload() + ['image' => $file])
        ->assertOk()
        ->assertJsonPath('data.image', $path);

    Storage::disk('public')->assertExists($path)->assertMissing('banners/existing.jpg');
});

it('keeps the previous image and removes the replacement if updating fails', function () {
    $banner = bannerImageFixture();
    Storage::disk('public')->put($banner->image, 'previous');
    $file = UploadedFile::fake()->image('replacement.jpg');
    $path = 'banners/'.$file->hashName();
    $failure = new RuntimeException('Update failed.');

    Banner::updating(function () use ($path, $failure): never {
        Storage::disk('public')->assertExists(['banners/existing.jpg', $path]);

        throw $failure;
    });

    $this->withoutExceptionHandling();
    expect(fn () => $this->post("/api/banners/{$banner->id}", bannerImagePayload() + [
        'image' => $file,
    ]))->toThrow($failure);

    expect($banner->refresh()->image)->toBe('banners/existing.jpg');
    Storage::disk('public')->assertExists('banners/existing.jpg')->assertMissing($path);
});

it('removes the uploaded file if creating fails', function () {
    $file = UploadedFile::fake()->image('upload.jpg');
    $path = 'banners/'.$file->hashName();
    $failure = new RuntimeException('Insert failed.');

    Banner::creating(function () use ($path, $failure): never {
        Storage::disk('public')->assertExists($path);

        throw $failure;
    });

    $this->withoutExceptionHandling();
    expect(fn () => $this->post('/api/banners', bannerImagePayload() + ['image' => $file]))
        ->toThrow($failure);

    $this->assertDatabaseCount(Banner::class, 0);
    Storage::disk('public')->assertMissing($path);
});

it('deletes a record without touching files outside its directory', function (string $image) {
    Storage::disk('public')->put('destinations/hero.jpg', 'destination');
    $banner = bannerImageFixture($image);

    $this->deleteJson("/api/banners/{$banner->id}")
        ->assertOk()
        ->assertJsonPath('message', 'Banner berhasil dihapus.');

    $this->assertModelMissing($banner);
    Storage::disk('public')->assertExists('destinations/hero.jpg');
})->with([
    'another directory' => ['destinations/hero.jpg'],
    'relative path' => ['banners/../destinations/hero.jpg'],
]);

it('deletes a record with its own image or a seeded URL', function (string $image) {
    Storage::disk('public')->put('banners/existing.jpg', 'own image');
    $banner = bannerImageFixture($image);

    $this->deleteJson("/api/banners/{$banner->id}")->assertOk();

    $this->assertModelMissing($banner);
    expect(Storage::disk('public')->exists('banners/existing.jpg'))
        ->toBe($image !== 'banners/existing.jpg');
})->with([
    'own file' => ['banners/existing.jpg'],
    'seeded URL' => ['https://images.pexels.com/photos/example.jpg'],
]);

it('shows the upload limit when PHP rejects the file', function (bool $update) {
    $url = $update ? '/api/banners/'.bannerImageFixture()->id : '/api/banners';
    $file = UploadedFile::fake()->image('upload.jpg');
    $failedUpload = new UploadedFile($file->getPathname(), 'upload.jpg', 'image/jpeg', UPLOAD_ERR_INI_SIZE, true);

    $this->post($url, bannerImagePayload() + ['image' => $failedUpload])
        ->assertUnprocessable()
        ->assertJsonPath('errors.image.0', 'Gambar gagal diunggah. Ukuran maksimal 1 MB.');
})->with([
    'create' => [false],
    'update' => [true],
]);
