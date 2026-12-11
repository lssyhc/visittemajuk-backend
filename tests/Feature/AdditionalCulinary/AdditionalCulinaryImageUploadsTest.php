<?php

declare(strict_types=1);

use App\Models\AdditionalCulinary;
use App\Models\User;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;

function additionalCulinaryImagePayload(): array
{
    return [
        'title' => 'Bubur Pedas',
        'description' => 'Bubur khas Sambas.',
    ];
}

function additionalCulinaryImageFixture(string $image = 'additionalculinaries/existing.jpg'): AdditionalCulinary
{
    return AdditionalCulinary::query()->create(additionalCulinaryImagePayload() + ['image' => $image]);
}

beforeEach(function () {
    Storage::fake('public');

    $token = User::factory()->create()->createToken('api-token', ['api:access']);
    $this->withToken($token->plainTextToken);
});

it('rejects a text image on create without creating a record', function () {
    $this->postJson('/api/additionalCulinaries', additionalCulinaryImagePayload() + ['image' => 'destinations/hero.jpg'])
        ->assertUnprocessable()
        ->assertJsonValidationErrors('image');

    $this->assertDatabaseCount(AdditionalCulinary::class, 0);
});

it('stores the uploaded image in the additionalculinaries directory', function () {
    $file = UploadedFile::fake()->image('upload.jpg');
    $path = 'additionalculinaries/'.$file->hashName();

    $this->post('/api/additionalCulinaries', additionalCulinaryImagePayload() + ['image' => $file])
        ->assertCreated()
        ->assertJsonPath('message', 'Kuliner khas berhasil dibuat')
        ->assertJsonPath('data.image', $path);

    Storage::disk('public')->assertExists($path);
});

it('rejects a text image on update and keeps the stored path', function () {
    $additionalCulinary = additionalCulinaryImageFixture();

    $this->postJson("/api/additionalCulinaries/{$additionalCulinary->id}", additionalCulinaryImagePayload() + [
        'image' => 'destinations/hero.jpg',
    ])
        ->assertUnprocessable()
        ->assertJsonValidationErrors('image');

    expect($additionalCulinary->refresh()->image)->toBe('additionalculinaries/existing.jpg');
});

it('keeps the stored image when the update sends no new image', function (array $image) {
    $additionalCulinary = additionalCulinaryImageFixture();
    Storage::disk('public')->put($additionalCulinary->image, 'previous');

    $this->post("/api/additionalCulinaries/{$additionalCulinary->id}", ['title' => 'Bubur Baru'] + additionalCulinaryImagePayload() + $image)
        ->assertOk()
        ->assertJsonPath('message', 'Kuliner khas berhasil diperbarui')
        ->assertJsonPath('data.title', 'Bubur Baru')
        ->assertJsonPath('data.image', 'additionalculinaries/existing.jpg');

    expect(Storage::disk('public')->allFiles())->toBe(['additionalculinaries/existing.jpg']);
})->with([
    'omitted' => [[]],
    'empty' => [['image' => '']],
]);

it('replaces the stored image when the update uploads a new one', function () {
    $additionalCulinary = additionalCulinaryImageFixture();
    Storage::disk('public')->put($additionalCulinary->image, 'previous');
    $file = UploadedFile::fake()->image('replacement.jpg');
    $path = 'additionalculinaries/'.$file->hashName();

    $this->post("/api/additionalCulinaries/{$additionalCulinary->id}", additionalCulinaryImagePayload() + ['image' => $file])
        ->assertOk()
        ->assertJsonPath('data.image', $path);

    Storage::disk('public')->assertExists($path)->assertMissing('additionalculinaries/existing.jpg');
});

it('keeps the previous image and removes the replacement if updating fails', function () {
    $additionalCulinary = additionalCulinaryImageFixture();
    Storage::disk('public')->put($additionalCulinary->image, 'previous');
    $file = UploadedFile::fake()->image('replacement.jpg');
    $path = 'additionalculinaries/'.$file->hashName();
    $failure = new RuntimeException('Update failed.');

    AdditionalCulinary::updating(function () use ($path, $failure): never {
        Storage::disk('public')->assertExists(['additionalculinaries/existing.jpg', $path]);

        throw $failure;
    });

    $this->withoutExceptionHandling();
    expect(fn () => $this->post("/api/additionalCulinaries/{$additionalCulinary->id}", additionalCulinaryImagePayload() + [
        'image' => $file,
    ]))->toThrow($failure);

    expect($additionalCulinary->refresh()->image)->toBe('additionalculinaries/existing.jpg');
    Storage::disk('public')->assertExists('additionalculinaries/existing.jpg')->assertMissing($path);
});

it('removes the uploaded file if creating fails', function () {
    $file = UploadedFile::fake()->image('upload.jpg');
    $path = 'additionalculinaries/'.$file->hashName();
    $failure = new RuntimeException('Insert failed.');

    AdditionalCulinary::creating(function () use ($path, $failure): never {
        Storage::disk('public')->assertExists($path);

        throw $failure;
    });

    $this->withoutExceptionHandling();
    expect(fn () => $this->post('/api/additionalCulinaries', additionalCulinaryImagePayload() + ['image' => $file]))
        ->toThrow($failure);

    $this->assertDatabaseCount(AdditionalCulinary::class, 0);
    Storage::disk('public')->assertMissing($path);
});

it('deletes a record without touching files outside its directory', function (string $image) {
    Storage::disk('public')->put('destinations/hero.jpg', 'destination');
    $additionalCulinary = additionalCulinaryImageFixture($image);

    $this->deleteJson("/api/additionalCulinaries/{$additionalCulinary->id}")
        ->assertOk()
        ->assertJsonPath('message', 'Kuliner khas berhasil dihapus');

    $this->assertModelMissing($additionalCulinary);
    Storage::disk('public')->assertExists('destinations/hero.jpg');
})->with([
    'another directory' => ['destinations/hero.jpg'],
    'relative path' => ['additionalculinaries/../destinations/hero.jpg'],
]);

it('deletes a record with its own image or a seeded URL', function (string $image) {
    Storage::disk('public')->put('additionalculinaries/existing.jpg', 'own image');
    $additionalCulinary = additionalCulinaryImageFixture($image);

    $this->deleteJson("/api/additionalCulinaries/{$additionalCulinary->id}")->assertOk();

    $this->assertModelMissing($additionalCulinary);
    expect(Storage::disk('public')->exists('additionalculinaries/existing.jpg'))
        ->toBe($image !== 'additionalculinaries/existing.jpg');
})->with([
    'own file' => ['additionalculinaries/existing.jpg'],
    'seeded URL' => ['https://images.pexels.com/photos/example.jpg'],
]);

it('shows the upload limit when PHP rejects the file', function (bool $update) {
    $url = $update ? '/api/additionalCulinaries/'.additionalCulinaryImageFixture()->id : '/api/additionalCulinaries';
    $file = UploadedFile::fake()->image('upload.jpg');
    $failedUpload = new UploadedFile($file->getPathname(), 'upload.jpg', 'image/jpeg', UPLOAD_ERR_INI_SIZE, true);

    $this->post($url, additionalCulinaryImagePayload() + ['image' => $failedUpload])
        ->assertUnprocessable()
        ->assertJsonPath('errors.image.0', 'Gambar gagal diunggah. Ukuran maksimal 1 MB.');
})->with([
    'create' => [false],
    'update' => [true],
]);
