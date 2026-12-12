<?php

declare(strict_types=1);

use App\Models\Accomodation;
use App\Models\RoomType;
use App\Models\User;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Testing\TestResponse;

/**
 * A valid multipart accomodation payload without the image, sent as strings like the admin form.
 *
 * @param  array<string, string>  $roomType
 * @return array<string, mixed>
 */
function roomTypeLimitPayload(array $roomType = []): array
{
    return [
        'title' => 'Resort Kamar',
        'description' => 'Resort tepi pantai.',
        'fullDescription' => 'Resort tepi pantai di Temajuk.',
        'category' => 'resort',
        'minPrice' => '100000',
        'maxPrice' => '250000',
        'location' => 'Desa Temajuk',
        'contacs' => '08123456789',
        'roomTypes' => [
            $roomType + ['name' => 'Standard', 'description' => 'Kamar standar', 'capacity' => '2', 'price' => '100000'],
        ],
    ];
}

/**
 * @param  array<string, string>  $roomType
 */
function roomTypeLimitStore(object $test, array $roomType): TestResponse
{
    return $test->post(
        '/api/admin/accomodations',
        roomTypeLimitPayload($roomType) + ['image' => UploadedFile::fake()->image('upload.jpg')],
        ['Accept' => 'application/json'],
    );
}

/**
 * @param  array<string, mixed>  $payload
 */
function roomTypeLimitUpdate(object $test, Accomodation $record, array $payload): TestResponse
{
    return $test->post('/api/admin/accomodations/'.$record->slug, $payload, ['Accept' => 'application/json']);
}

/**
 * A stored accomodation with one room type, so a rejected update can show it kept the room type.
 */
function roomTypeLimitRecord(): Accomodation
{
    $record = Accomodation::query()->create([
        'slug' => 'resort-kamar',
        'title' => 'Resort Kamar',
        'description' => 'Resort tepi pantai.',
        'full_description' => 'Resort tepi pantai di Temajuk.',
        'image' => 'accomodations/existing.jpg',
        'category' => 'resort',
        'min_price' => 100000,
        'max_price' => 250000,
        'location' => 'Desa Temajuk',
        'location_map' => null,
        'contacs' => '08123456789',
        'site_url' => null,
        'facilities' => [],
    ]);
    $record->roomTypes()->create([
        'name' => 'Standard',
        'description' => 'Kamar standar',
        'capacity' => 2,
        'price' => 650000,
    ]);

    return $record;
}

/**
 * @return array{accomodation: array<string, mixed>|null, roomTypes: list<array<string, mixed>>}
 */
function roomTypeLimitSnapshot(Accomodation $record): array
{
    return [
        'accomodation' => $record->fresh()?->getAttributes(),
        'roomTypes' => RoomType::query()->orderBy('id')->get()->map(
            static fn (RoomType $roomType): array => $roomType->getAttributes(),
        )->all(),
    ];
}

/**
 * Room type values the API accepts, with the stored capacity and price.
 *
 * @return array<string, array{0: array<string, string>, 1: int, 2: string}>
 */
function roomTypeLimitAccepted(): array
{
    return [
        'price zero' => [['price' => '0'], 2, '0.00'],
        'price at the maximum' => [['price' => '4294967295'], 2, '4294967295.00'],
        'price not a multiple of 1000' => [['price' => '250500'], 2, '250500.00'],
        'capacity one' => [['capacity' => '1'], 1, '100000.00'],
        'capacity at the maximum' => [['capacity' => '2147483647'], 2147483647, '100000.00'],
    ];
}

/**
 * Room type values the API rejects, with the field that must carry the error.
 *
 * @return array<string, array{0: array<string, string>, 1: string}>
 */
function roomTypeLimitRejected(): array
{
    return [
        'price over the maximum' => [['price' => '4294967296'], 'roomTypes.0.price'],
        'negative price' => [['price' => '-1'], 'roomTypes.0.price'],
        'fractional price' => [['price' => '0.5'], 'roomTypes.0.price'],
        'price with zero cents' => [['price' => '650000.00'], 'roomTypes.0.price'],
        'price in exponent notation' => [['price' => '1e3'], 'roomTypes.0.price'],
        'price with a leading zero' => [['price' => '05'], 'roomTypes.0.price'],
        'empty price' => [['price' => ''], 'roomTypes.0.price'],
        'capacity zero' => [['capacity' => '0'], 'roomTypes.0.capacity'],
        'capacity over the maximum' => [['capacity' => '2147483648'], 'roomTypes.0.capacity'],
        'fractional capacity' => [['capacity' => '1.5'], 'roomTypes.0.capacity'],
        'empty capacity' => [['capacity' => ''], 'roomTypes.0.capacity'],
    ];
}

beforeEach(function () {
    Storage::fake('public');

    $token = User::factory()->create()->createToken('api-token', ['api:access']);
    $this->withToken($token->plainTextToken);
});

describe('room type price and capacity', function () {
    it('stores an accepted room type', function (array $roomType, int $capacity, string $price) {
        roomTypeLimitStore($this, $roomType)->assertCreated();

        expect(RoomType::query()->sole()->only(['capacity', 'price']))
            ->toBe(['capacity' => $capacity, 'price' => $price]);
    })->with(roomTypeLimitAccepted());

    it('updates to an accepted room type', function (array $roomType, int $capacity, string $price) {
        $record = roomTypeLimitRecord();

        roomTypeLimitUpdate($this, $record, roomTypeLimitPayload($roomType))->assertOk();

        expect(RoomType::query()->sole()->only(['capacity', 'price']))
            ->toBe(['capacity' => $capacity, 'price' => $price]);
    })->with(roomTypeLimitAccepted());

    it('rejects an invalid room type on store', function (array $roomType, string $field) {
        roomTypeLimitStore($this, $roomType)
            ->assertUnprocessable()
            ->assertJsonValidationErrors([$field]);

        expect(Accomodation::query()->count())->toBe(0)
            ->and(RoomType::query()->count())->toBe(0)
            ->and(Storage::disk('public')->allFiles())->toBe([]);
    })->with(roomTypeLimitRejected());

    it('rejects an invalid room type on update', function (array $roomType, string $field) {
        $record = roomTypeLimitRecord();
        $before = roomTypeLimitSnapshot($record);

        roomTypeLimitUpdate($this, $record, roomTypeLimitPayload($roomType) + [
            'image' => UploadedFile::fake()->image('upload.jpg'),
        ])
            ->assertUnprocessable()
            ->assertJsonValidationErrors([$field]);

        expect(roomTypeLimitSnapshot($record))->toBe($before)
            ->and(Storage::disk('public')->allFiles())->toBe([]);
    })->with(roomTypeLimitRejected());

    it('names the room type price rule in its message', function () {
        roomTypeLimitStore($this, ['price' => '0.5'])
            ->assertJsonValidationErrors(['roomTypes.0.price' => 'Harga tipe kamar harus berupa angka bulat.']);
    });

    it('asks for room types on update with the same message as store', function () {
        $record = roomTypeLimitRecord();
        $before = roomTypeLimitSnapshot($record);

        roomTypeLimitUpdate($this, $record, array_diff_key(roomTypeLimitPayload(), ['roomTypes' => true]))
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['roomTypes' => 'Tipe kamar wajib disediakan.']);

        expect(roomTypeLimitSnapshot($record))->toBe($before);
    });
});
