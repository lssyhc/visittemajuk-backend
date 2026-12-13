<?php

declare(strict_types=1);

use App\Models\Accomodation;
use App\Models\User;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;

function adminAccomodationToken(): string
{
    $user = User::factory()->create();

    return $user->createToken('api-token', ['api:access'])->plainTextToken;
}

/**
 * @param  array<string, mixed>  $overrides
 * @return array<string, mixed>
 */
function adminAccomodationPayload(array $overrides = []): array
{
    return array_merge([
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
    ], $overrides);
}

/**
 * @param  array<string, mixed>  $overrides
 */
function createAdminAccomodation(array $overrides = []): Accomodation
{
    return Accomodation::query()->create(array_merge([
        'slug' => 'resort-test',
        'title' => 'Resort Test',
        'description' => 'Desc.',
        'full_description' => 'Full desc.',
        'image' => 'accomodations/resort.jpg',
        'category' => 'resort',
        'min_price' => 100000,
        'max_price' => 250000,
        'location' => 'Desa Temajuk',
        'location_map' => null,
        'contacs' => '08123456789',
        'site_url' => null,
        'facilities' => [],
    ], $overrides));
}

describe('POST /api/admin/accomodations', function () {
    it('creates an accomodation when facilities is omitted in multipart form data', function () {
        Storage::fake('public');

        $response = $this->withHeader('Authorization', 'Bearer '.adminAccomodationToken())
            ->post('/api/admin/accomodations', adminAccomodationPayload([
                'title' => 'Resort Tanpa Fasilitas',
                'image' => UploadedFile::fake()->image('resort.jpg'),
            ]));

        $response
            ->assertCreated()
            ->assertJsonPath('data.facilities', []);

        $accomodation = Accomodation::query()->where('slug', 'resort-tanpa-fasilitas')->firstOrFail();

        expect($accomodation->facilities)->toBe([]);
    });

    it('creates an accomodation when facilities is null', function () {
        Storage::fake('public');

        $response = $this->withHeader('Authorization', 'Bearer '.adminAccomodationToken())
            ->post('/api/admin/accomodations', adminAccomodationPayload([
                'title' => 'Resort Null Fasilitas',
                'image' => UploadedFile::fake()->image('resort.jpg'),
                'facilities' => null,
            ]));

        $response
            ->assertCreated()
            ->assertJsonPath('data.facilities', []);

        $accomodation = Accomodation::query()->where('slug', 'resort-null-fasilitas')->firstOrFail();

        expect($accomodation->facilities)->toBe([]);
    });

    it('rejects non-array non-empty facilities value on create', function () {
        Storage::fake('public');

        $this->withHeader('Authorization', 'Bearer '.adminAccomodationToken())
            ->post('/api/admin/accomodations', adminAccomodationPayload([
                'title' => 'Resort Invalid Fasilitas',
                'image' => UploadedFile::fake()->image('resort.jpg'),
                'facilities' => 'parkir',
            ]))
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['facilities']);
    });
});

describe('POST /api/admin/accomodations/{slug} (update)', function () {
    it('clears facilities to an empty array when omitted on multipart update', function () {
        $accomodation = createAdminAccomodation([
            'facilities' => ['WiFi', 'Parkir'],
        ]);

        $this->withHeader('Authorization', 'Bearer '.adminAccomodationToken())
            ->post('/api/admin/accomodations/resort-test', adminAccomodationPayload())
            ->assertOk()
            ->assertJsonPath('data.facilities', []);

        expect($accomodation->fresh()->facilities)->toBe([]);
    });

    it('clears facilities to an empty array when null on update', function () {
        $accomodation = createAdminAccomodation([
            'facilities' => ['WiFi', 'Parkir'],
        ]);

        $this->withHeader('Authorization', 'Bearer '.adminAccomodationToken())
            ->post('/api/admin/accomodations/resort-test', adminAccomodationPayload([
                'facilities' => null,
            ]))
            ->assertOk()
            ->assertJsonPath('data.facilities', []);

        expect($accomodation->fresh()->facilities)->toBe([]);
    });

    it('rejects non-array non-empty facilities value on update', function () {
        createAdminAccomodation();

        $this->withHeader('Authorization', 'Bearer '.adminAccomodationToken())
            ->post('/api/admin/accomodations/resort-test', adminAccomodationPayload([
                'facilities' => 'parkir',
            ]))
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['facilities']);
    });
});
