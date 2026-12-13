<?php

declare(strict_types=1);

use App\Models\User;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;

function createGalleryAccommodation(int $id, string $slug): void
{
    DB::table('accomodations')->insert([
        'id' => $id,
        'slug' => $slug,
        'title' => 'Resort Baru',
        'description' => 'Deskripsi resort baru.',
        'full_description' => 'Deskripsi lengkap resort baru.',
        'image' => 'accomodations/resort-baru.jpg',
        'category' => 'resort',
        'min_price' => 100000,
        'max_price' => 250000,
        'location' => 'Temajuk',
        'contacs' => '08123456789',
        'facilities' => json_encode([], JSON_THROW_ON_ERROR),
        'created_at' => now(),
        'updated_at' => now(),
    ]);
}

describe('POST /api/admin/accomodationGalleries', function () {
    beforeEach(function () {
        Storage::fake('public');

        $user = User::factory()->create([
            'role' => 'admin',
        ]);

        $token = $user->createToken('api-token', ['api:access']);
        $this->withToken($token->plainTextToken)
            ->withHeader('Accept', 'application/json');

        createGalleryAccommodation(1, 'resort-baru');
    });

    it('stores a gallery for an existing accommodation slug or id', function (int|string $reference) {
        $response = $this->post('/api/admin/accomodationGalleries', [
            'image' => UploadedFile::fake()->image('gallery.jpg'),
            'accomodation_id' => $reference,
        ]);

        $response
            ->assertCreated()
            ->assertJsonPath('data.accomodation_id', 1)
            ->assertJsonPath('message', 'Galeri akomodasi berhasil dibuat.');

        Storage::disk('public')->assertExists($response->json('data.image'));
    })->with([
        'slug' => ['resort-baru'],
        'string id' => ['1'],
        'integer id' => [1],
    ]);

    it('rejects an invalid accommodation reference without storing a gallery', function (mixed $reference) {
        $this->post('/api/admin/accomodationGalleries', [
            'image' => UploadedFile::fake()->image('gallery.jpg'),
            'accomodation_id' => $reference,
        ])->assertUnprocessable()
            ->assertJsonPath('errors.accomodation_id.0', 'Akomodasi tidak ditemukan.');

        $this->assertDatabaseCount('accomodationgalleries', 0);
        Storage::disk('public')->assertDirectoryEmpty('accomodations/galleries');
    })->with([
        'missing id' => [99999],
        'missing slug' => ['unknown-resort'],
        'decimal string' => ['1.5'],
        'float' => [1.5],
        'zero' => [0],
        'negative' => [-1],
        'exponent' => ['1e3'],
        'plus sign' => ['+1'],
        'leading zero' => ['01'],
        'overflow' => [(string) PHP_INT_MAX.'0'],
        'array' => [[1]],
        'null' => [null],
        'boolean' => [true],
    ]);

    it('rejects a file as the accommodation reference even with an id in the query', function () {
        $this->post('/api/admin/accomodationGalleries?accomodation_id=1', [
            'image' => UploadedFile::fake()->image('gallery.jpg'),
            'accomodation_id' => UploadedFile::fake()->create('reference.txt'),
        ])->assertUnprocessable()
            ->assertJsonPath('errors.accomodation_id.0', 'Akomodasi tidak ditemukan.');

        $this->assertDatabaseCount('accomodationgalleries', 0);
        Storage::disk('public')->assertDirectoryEmpty('accomodations/galleries');
    });

    it('resolves a numeric slug before an existing accommodation id', function () {
        createGalleryAccommodation(2026, '1');

        $this->post('/api/admin/accomodationGalleries', [
            'image' => UploadedFile::fake()->image('gallery.jpg'),
            'accomodation_id' => '1',
        ])->assertCreated()
            ->assertJsonPath('data.accomodation_id', 2026);
    });

    it('reports an invalid accommodation together with an invalid image', function () {
        $this->post('/api/admin/accomodationGalleries', [
            'image' => UploadedFile::fake()->image('gallery.png'),
            'accomodation_id' => 'unknown-resort',
        ])->assertUnprocessable()
            ->assertJsonValidationErrors(['accomodation_id', 'image'])
            ->assertJsonPath('errors.accomodation_id.0', 'Akomodasi tidak ditemukan.');
    });
});
