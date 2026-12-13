<?php

declare(strict_types=1);

use App\Models\Article;
use App\Models\User;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;

function articleImagePayload(): array
{
    return [
        'title' => 'Pesona Temajuk',
        'content' => '<p>Isi artikel.</p>',
        'user_id' => User::query()->firstOrFail()->id,
    ];
}

function articleImageFixture(string $image = 'articles/existing.jpg'): Article
{
    return Article::query()->create(articleImagePayload() + ['slug' => 'pesona-temajuk', 'image' => $image]);
}

beforeEach(function () {
    Storage::fake('public');

    $token = User::factory()->create()->createToken('api-token', ['api:access']);
    $this->withToken($token->plainTextToken);
});

it('rejects a text image on create without creating a record', function () {
    $this->postJson('/api/articles', articleImagePayload() + ['image' => 'destinations/hero.jpg'])
        ->assertUnprocessable()
        ->assertJsonValidationErrors('image');

    $this->assertDatabaseCount(Article::class, 0);
});

it('stores the uploaded image in the articles directory', function () {
    $file = UploadedFile::fake()->image('upload.jpg');
    $path = 'articles/'.$file->hashName();

    $this->post('/api/articles', articleImagePayload() + ['image' => $file])
        ->assertCreated()
        ->assertJsonPath('message', 'Artikel berhasil dibuat.')
        ->assertJsonPath('data.image', $path);

    Storage::disk('public')->assertExists($path);
});

it('rejects a text image on update and keeps the stored path', function () {
    $article = articleImageFixture();

    $this->postJson("/api/articles/{$article->id}", articleImagePayload() + [
        'image' => 'destinations/hero.jpg',
    ])
        ->assertUnprocessable()
        ->assertJsonValidationErrors('image');

    expect($article->refresh()->image)->toBe('articles/existing.jpg');
});

it('keeps the stored image when the update sends no new image', function (array $image) {
    $article = articleImageFixture();
    Storage::disk('public')->put($article->image, 'previous');

    $this->post("/api/articles/{$article->id}", ['title' => 'Artikel Baru'] + articleImagePayload() + $image)
        ->assertOk()
        ->assertJsonPath('message', 'Artikel berhasil diperbarui.')
        ->assertJsonPath('data.title', 'Artikel Baru')
        ->assertJsonPath('data.image', 'articles/existing.jpg');

    expect(Storage::disk('public')->allFiles())->toBe(['articles/existing.jpg']);
})->with([
    'omitted' => [[]],
    'empty' => [['image' => '']],
]);

it('replaces the stored image when the update uploads a new one', function () {
    $article = articleImageFixture();
    Storage::disk('public')->put($article->image, 'previous');
    $file = UploadedFile::fake()->image('replacement.jpg');
    $path = 'articles/'.$file->hashName();

    $this->post("/api/articles/{$article->id}", articleImagePayload() + ['image' => $file])
        ->assertOk()
        ->assertJsonPath('data.image', $path);

    Storage::disk('public')->assertExists($path)->assertMissing('articles/existing.jpg');
});

it('keeps the previous image and removes the replacement if updating fails', function () {
    $article = articleImageFixture();
    Storage::disk('public')->put($article->image, 'previous');
    $file = UploadedFile::fake()->image('replacement.jpg');
    $path = 'articles/'.$file->hashName();
    $failure = new RuntimeException('Update failed.');

    Article::updating(function () use ($path, $failure): never {
        Storage::disk('public')->assertExists(['articles/existing.jpg', $path]);

        throw $failure;
    });

    $this->withoutExceptionHandling();
    expect(fn () => $this->post("/api/articles/{$article->id}", articleImagePayload() + [
        'image' => $file,
    ]))->toThrow($failure);

    expect($article->refresh()->image)->toBe('articles/existing.jpg');
    Storage::disk('public')->assertExists('articles/existing.jpg')->assertMissing($path);
});

it('removes the uploaded file if creating fails', function () {
    $file = UploadedFile::fake()->image('upload.jpg');
    $path = 'articles/'.$file->hashName();
    $failure = new RuntimeException('Insert failed.');

    Article::creating(function () use ($path, $failure): never {
        Storage::disk('public')->assertExists($path);

        throw $failure;
    });

    $this->withoutExceptionHandling();
    expect(fn () => $this->post('/api/articles', articleImagePayload() + ['image' => $file]))
        ->toThrow($failure);

    $this->assertDatabaseCount(Article::class, 0);
    Storage::disk('public')->assertMissing($path);
});

it('deletes a record without touching files outside its directory', function (string $image) {
    Storage::disk('public')->put('destinations/hero.jpg', 'destination');
    $article = articleImageFixture($image);

    $this->deleteJson("/api/articles/{$article->id}")
        ->assertOk()
        ->assertJsonPath('message', 'Artikel berhasil dihapus.');

    $this->assertModelMissing($article);
    Storage::disk('public')->assertExists('destinations/hero.jpg');
})->with([
    'another directory' => ['destinations/hero.jpg'],
    'relative path' => ['articles/../destinations/hero.jpg'],
]);

it('deletes a record with its own image or a seeded URL', function (string $image) {
    Storage::disk('public')->put('articles/existing.jpg', 'own image');
    $article = articleImageFixture($image);

    $this->deleteJson("/api/articles/{$article->id}")->assertOk();

    $this->assertModelMissing($article);
    expect(Storage::disk('public')->exists('articles/existing.jpg'))
        ->toBe($image !== 'articles/existing.jpg');
})->with([
    'own file' => ['articles/existing.jpg'],
    'seeded URL' => ['https://images.pexels.com/photos/example.jpg'],
]);

it('shows the upload limit when PHP rejects the file', function (bool $update) {
    $url = $update ? '/api/articles/'.articleImageFixture()->id : '/api/articles';
    $file = UploadedFile::fake()->image('upload.jpg');
    $failedUpload = new UploadedFile($file->getPathname(), 'upload.jpg', 'image/jpeg', UPLOAD_ERR_INI_SIZE, true);

    $this->post($url, articleImagePayload() + ['image' => $failedUpload])
        ->assertUnprocessable()
        ->assertJsonPath('errors.image.0', 'Gambar gagal diunggah. Ukuran maksimal 1 MB.');
})->with([
    'create' => [false],
    'update' => [true],
]);
