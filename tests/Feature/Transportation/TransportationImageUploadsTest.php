<?php

declare(strict_types=1);

use App\Models\Transportation;
use App\Models\User;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;

function transportationImagePayload(): array
{
    return [
        'title' => 'Bus Sambas',
        'description' => 'Bus dari Sambas ke Temajuk.',
        'estimated_time' => '5 jam',
        'estimated_cost' => 'Rp100.000',
        'difficulty' => 'Mudah',
    ];
}

function transportationImageFixture(string $image = 'transportations/existing.jpg'): Transportation
{
    return Transportation::query()->create(transportationImagePayload() + ['image' => $image]);
}

beforeEach(function () {
    Storage::fake('public');

    $token = User::factory()->create()->createToken('api-token', ['api:access']);
    $this->withToken($token->plainTextToken);
});

it('rejects a text image on create without creating a record', function () {
    $this->postJson('/api/transportations', transportationImagePayload() + ['image' => 'destinations/hero.jpg'])
        ->assertUnprocessable()
        ->assertJsonValidationErrors('image');

    $this->assertDatabaseCount(Transportation::class, 0);
});

it('stores the uploaded image in the transportations directory', function () {
    $file = UploadedFile::fake()->image('upload.jpg');
    $path = 'transportations/'.$file->hashName();

    $this->post('/api/transportations', transportationImagePayload() + ['image' => $file])
        ->assertCreated()
        ->assertJsonPath('message', 'Transportasi berhasil dibuat')
        ->assertJsonPath('data.image', $path);

    Storage::disk('public')->assertExists($path);
});

it('rejects a text image on update and keeps the stored path', function () {
    $transportation = transportationImageFixture();

    $this->postJson("/api/transportations/{$transportation->id}", transportationImagePayload() + [
        'image' => 'destinations/hero.jpg',
    ])
        ->assertUnprocessable()
        ->assertJsonValidationErrors('image');

    expect($transportation->refresh()->image)->toBe('transportations/existing.jpg');
});

it('keeps the stored image when the update sends no new image', function (array $image) {
    $transportation = transportationImageFixture();
    Storage::disk('public')->put($transportation->image, 'previous');

    $this->post("/api/transportations/{$transportation->id}", ['title' => 'Bus Baru'] + transportationImagePayload() + $image)
        ->assertOk()
        ->assertJsonPath('message', 'Transportasi berhasil diperbarui')
        ->assertJsonPath('data.title', 'Bus Baru')
        ->assertJsonPath('data.image', 'transportations/existing.jpg');

    expect(Storage::disk('public')->allFiles())->toBe(['transportations/existing.jpg']);
})->with([
    'omitted' => [[]],
    'empty' => [['image' => '']],
]);

it('replaces the stored image when the update uploads a new one', function () {
    $transportation = transportationImageFixture();
    Storage::disk('public')->put($transportation->image, 'previous');
    $file = UploadedFile::fake()->image('replacement.jpg');
    $path = 'transportations/'.$file->hashName();

    $this->post("/api/transportations/{$transportation->id}", transportationImagePayload() + ['image' => $file])
        ->assertOk()
        ->assertJsonPath('data.image', $path);

    Storage::disk('public')->assertExists($path)->assertMissing('transportations/existing.jpg');
});

it('keeps the previous image and removes the replacement if updating fails', function () {
    $transportation = transportationImageFixture();
    Storage::disk('public')->put($transportation->image, 'previous');
    $file = UploadedFile::fake()->image('replacement.jpg');
    $path = 'transportations/'.$file->hashName();
    $failure = new RuntimeException('Update failed.');

    Transportation::updating(function () use ($path, $failure): never {
        Storage::disk('public')->assertExists(['transportations/existing.jpg', $path]);

        throw $failure;
    });

    $this->withoutExceptionHandling();
    expect(fn () => $this->post("/api/transportations/{$transportation->id}", transportationImagePayload() + [
        'image' => $file,
    ]))->toThrow($failure);

    expect($transportation->refresh()->image)->toBe('transportations/existing.jpg');
    Storage::disk('public')->assertExists('transportations/existing.jpg')->assertMissing($path);
});

it('removes the uploaded file if creating fails', function () {
    $file = UploadedFile::fake()->image('upload.jpg');
    $path = 'transportations/'.$file->hashName();
    $failure = new RuntimeException('Insert failed.');

    Transportation::creating(function () use ($path, $failure): never {
        Storage::disk('public')->assertExists($path);

        throw $failure;
    });

    $this->withoutExceptionHandling();
    expect(fn () => $this->post('/api/transportations', transportationImagePayload() + ['image' => $file]))
        ->toThrow($failure);

    $this->assertDatabaseCount(Transportation::class, 0);
    Storage::disk('public')->assertMissing($path);
});

it('deletes a record without touching files outside its directory', function (string $image) {
    Storage::disk('public')->put('destinations/hero.jpg', 'destination');
    $transportation = transportationImageFixture($image);

    $this->deleteJson("/api/transportations/{$transportation->id}")
        ->assertOk()
        ->assertJsonPath('message', 'Transportasi berhasil dihapus!');

    $this->assertModelMissing($transportation);
    Storage::disk('public')->assertExists('destinations/hero.jpg');
})->with([
    'another directory' => ['destinations/hero.jpg'],
    'relative path' => ['transportations/../destinations/hero.jpg'],
]);

it('deletes a record with its own image or a seeded URL', function (string $image) {
    Storage::disk('public')->put('transportations/existing.jpg', 'own image');
    $transportation = transportationImageFixture($image);

    $this->deleteJson("/api/transportations/{$transportation->id}")->assertOk();

    $this->assertModelMissing($transportation);
    expect(Storage::disk('public')->exists('transportations/existing.jpg'))
        ->toBe($image !== 'transportations/existing.jpg');
})->with([
    'own file' => ['transportations/existing.jpg'],
    'seeded URL' => ['https://images.pexels.com/photos/example.jpg'],
]);

it('shows the upload limit when PHP rejects the file', function (bool $update) {
    $url = $update ? '/api/transportations/'.transportationImageFixture()->id : '/api/transportations';
    $file = UploadedFile::fake()->image('upload.jpg');
    $failedUpload = new UploadedFile($file->getPathname(), 'upload.jpg', 'image/jpeg', UPLOAD_ERR_INI_SIZE, true);

    $this->post($url, transportationImagePayload() + ['image' => $failedUpload])
        ->assertUnprocessable()
        ->assertJsonPath('errors.image.0', 'Gambar gagal diunggah. Ukuran maksimal 1 MB.');
})->with([
    'create' => [false],
    'update' => [true],
]);
