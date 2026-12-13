<?php

declare(strict_types=1);

use App\Models\Accomodation;
use App\Models\AdditionalInformation;
use App\Models\PhotoSpot;
use App\Models\Transportation;
use App\Models\User;
use Database\Seeders\AdditionalInformationSeeder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Testing\TestResponse;

/**
 * Store and update endpoints, a valid payload without the image, and a factory
 * for a stored record, per module.
 *
 * @return array<string, array{model: class-string<Model>, store: string, update: Closure(Model): string, json: bool, image: bool, payload: Closure(): array<string, mixed>, create: Closure(): Model}>
 */
function fieldLimitModules(): array
{
    return [
        'photo spot' => [
            'model' => PhotoSpot::class,
            'store' => '/api/admin/photoSpots',
            'update' => fn (PhotoSpot $record): string => '/api/admin/photoSpots/'.$record->id,
            'json' => false,
            'image' => true,
            'payload' => fn (): array => [
                'title' => 'Spot Batas',
                'description' => 'Spot senja.',
                'full_description' => 'Spot senja di Temajuk.',
                'category' => 'Pantai',
                'bestHour' => '17:00',
                'location' => 'Desa Temajuk',
                'nearestAttraction' => ['Pantai Temajuk'],
            ],
            'create' => fn (): PhotoSpot => PhotoSpot::query()->create([
                'slug' => 'spot-batas',
                'title' => 'Spot Batas',
                'description' => 'Spot senja.',
                'full_description' => 'Spot senja di Temajuk.',
                'image' => 'photospots/existing.jpg',
                'category' => 'Pantai',
                'bestHour' => '17:00',
                'location' => 'Desa Temajuk',
                'location_map' => null,
                'tips' => [],
                'nearestAttraction' => ['Pantai Temajuk'],
            ]),
        ],
        'additional information' => [
            'model' => AdditionalInformation::class,
            'store' => '/api/additionalInformation',
            'update' => fn (AdditionalInformation $record): string => '/api/additionalInformation/'.$record->id,
            'json' => true,
            'image' => false,
            'payload' => fn (): array => [
                'title' => 'Info Batas',
                'type' => 'paragraph',
                'description' => 'Bawa uang tunai.',
            ],
            'create' => fn (): AdditionalInformation => AdditionalInformation::query()->create([
                'title' => 'Info Batas',
                'type' => 'paragraph',
                'description' => 'Bawa uang tunai.',
            ]),
        ],
        'accomodation' => [
            'model' => Accomodation::class,
            'store' => '/api/admin/accomodations',
            'update' => fn (Accomodation $record): string => '/api/admin/accomodations/'.$record->slug,
            'json' => false,
            'image' => true,
            'payload' => fn (): array => [
                'title' => 'Resort Batas',
                'description' => 'Resort tepi pantai.',
                'fullDescription' => 'Resort tepi pantai di Temajuk.',
                'category' => 'resort',
                'minPrice' => '100000',
                'maxPrice' => '250000',
                'location' => 'Desa Temajuk',
                'contacs' => '08123456789',
                'roomTypes' => [
                    ['name' => 'Standard', 'description' => 'Kamar standar', 'capacity' => '2', 'price' => '100000'],
                ],
            ],
            'create' => fn (): Accomodation => Accomodation::query()->create([
                'slug' => 'resort-batas',
                'title' => 'Resort Batas',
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
            ]),
        ],
        'transportation' => [
            'model' => Transportation::class,
            'store' => '/api/transportations',
            'update' => fn (Transportation $record): string => '/api/transportations/'.$record->id,
            'json' => false,
            'image' => true,
            'payload' => fn (): array => [
                'title' => 'Bus Batas',
                'description' => 'Bus dari Sambas ke Temajuk.',
                'estimated_time' => '5 jam',
                'estimated_cost' => 'Rp100.000',
                'difficulty' => 'Mudah',
            ],
            'create' => fn (): Transportation => Transportation::query()->create([
                'title' => 'Bus Batas',
                'description' => 'Bus dari Sambas ke Temajuk.',
                'image' => 'transportations/existing.jpg',
                'estimated_time' => '5 jam',
                'estimated_cost' => 'Rp100.000',
                'difficulty' => 'Mudah',
            ]),
        ],
    ];
}

function fieldLimitText(int $length): string
{
    // A multibyte character first, so the limit counts characters, not bytes.
    return 'é'.str_repeat('a', $length - 1);
}

/**
 * Free-text fields with their limits: [module, field, limit, URL prefix or null].
 *
 * @return array<string, array{0: string, 1: string, 2: int, 3: string|null}>
 */
function fieldLimitTextFields(): array
{
    return [
        'photo spot description' => ['photo spot', 'description', 255, null],
        'photo spot full_description' => ['photo spot', 'full_description', 896, null],
        'photo spot location' => ['photo spot', 'location', 255, null],
        'additional information description' => ['additional information', 'description', 512, null],
        'accomodation siteUrl' => ['accomodation', 'siteUrl', 255, 'https://example.com/'],
        'transportation title' => ['transportation', 'title', 255, null],
    ];
}

function fieldLimitValue(int $length, ?string $urlPrefix): string
{
    if ($urlPrefix === null) {
        return fieldLimitText($length);
    }

    return $urlPrefix.str_repeat('a', $length - strlen($urlPrefix));
}

/**
 * @param  array<string, mixed>  $overrides
 */
function fieldLimitStore(object $test, string $module, array $overrides): TestResponse
{
    $config = fieldLimitModules()[$module];
    $payload = $overrides + ($config['payload'])();

    if ($config['json']) {
        return $test->postJson($config['store'], $payload);
    }

    return $test->post($config['store'], $payload + ['image' => UploadedFile::fake()->image('upload.jpg')], ['Accept' => 'application/json']);
}

/**
 * @param  array<string, mixed>  $overrides
 */
function fieldLimitUpdate(object $test, string $module, Model $record, array $overrides): TestResponse
{
    $config = fieldLimitModules()[$module];
    $payload = $overrides + ($config['payload'])();

    if ($config['json']) {
        return $test->putJson(($config['update'])($record), $payload);
    }

    return $test->post(($config['update'])($record), $payload, ['Accept' => 'application/json']);
}

/**
 * Asserts a rejected store left no record and no file behind.
 */
function fieldLimitAssertNothingStored(string $module): void
{
    expect(fieldLimitModules()[$module]['model']::query()->count())->toBe(0)
        ->and(Storage::disk('public')->allFiles())->toBe([]);
}

/**
 * Asserts a rejected update left the record as it was.
 *
 * @param  array<string, mixed>  $before
 */
function fieldLimitAssertUnchanged(Model $record, array $before): void
{
    expect($record->fresh()?->getAttributes())->toBe($before);
}

beforeEach(function () {
    Storage::fake('public');

    $token = User::factory()->create()->createToken('api-token', ['api:access']);
    $this->withToken($token->plainTextToken);
});

describe('text length', function () {
    it('stores a value at the limit', function (string $module, string $field, int $limit, ?string $prefix) {
        fieldLimitStore($this, $module, [$field => fieldLimitValue($limit, $prefix)])->assertCreated();

        expect(fieldLimitModules()[$module]['model']::query()->count())->toBe(1);
    })->with(fieldLimitTextFields());

    it('rejects a value over the limit on store', function (string $module, string $field, int $limit, ?string $prefix) {
        fieldLimitStore($this, $module, [$field => fieldLimitValue($limit + 1, $prefix)])
            ->assertUnprocessable()
            ->assertJsonValidationErrors([$field]);

        fieldLimitAssertNothingStored($module);
    })->with(fieldLimitTextFields());

    it('updates to a value at the limit', function (string $module, string $field, int $limit, ?string $prefix) {
        $record = (fieldLimitModules()[$module]['create'])();

        fieldLimitUpdate($this, $module, $record, [$field => fieldLimitValue($limit, $prefix)])->assertOk();
    })->with(fieldLimitTextFields());

    it('rejects a value over the limit on update', function (string $module, string $field, int $limit, ?string $prefix) {
        $record = (fieldLimitModules()[$module]['create'])();
        $before = $record->fresh()?->getAttributes();

        fieldLimitUpdate($this, $module, $record, [$field => fieldLimitValue($limit + 1, $prefix)])
            ->assertUnprocessable()
            ->assertJsonValidationErrors([$field]);

        fieldLimitAssertUnchanged($record, $before);
    })->with(fieldLimitTextFields());
});

/**
 * A list description of exactly $length characters: rows joined by newlines,
 * each newline counted as one character.
 */
function fieldLimitListDescription(int $length): string
{
    $rows = [];
    $remaining = $length;

    while ($remaining > 0) {
        $separator = $rows === [] ? 0 : 1;
        $rowLength = min(100, $remaining - $separator);
        $rows[] = fieldLimitText(max(1, $rowLength));
        $remaining -= $separator + max(1, $rowLength);
    }

    return implode("\n", $rows);
}

/**
 * Choice fields: [module, field, accepted values, rejected values].
 *
 * @return array<string, array{0: string, 1: string, 2: list<string>, 3: list<string>}>
 */
function fieldLimitChoiceFields(): array
{
    return [
        'additional information type' => [
            'additional information',
            'type',
            ['paragraph', 'list'],
            ['Paragraph', 'LIST', 'paragraf', 'table', fieldLimitText(256)],
        ],
        'transportation difficulty' => [
            'transportation',
            'difficulty',
            ['Mudah', 'Sedang', 'Sulit'],
            ['mudah', 'SULIT', 'Sangat Sulit', 'Easy', fieldLimitText(256)],
        ],
    ];
}

describe('choices', function () {
    it('stores and updates every accepted choice', function (string $module, string $field, array $accepted) {
        $record = (fieldLimitModules()[$module]['create'])();

        foreach ($accepted as $value) {
            fieldLimitStore($this, $module, [$field => $value])->assertCreated();
            fieldLimitUpdate($this, $module, $record, [$field => $value])->assertOk();

            expect($record->fresh()?->getAttribute($field))->toBe($value);
        }
    })->with(fieldLimitChoiceFields());

    it('rejects a choice outside the list on store', function (string $module, string $field, array $accepted, array $rejected) {
        foreach ($rejected as $value) {
            fieldLimitStore($this, $module, [$field => $value])
                ->assertUnprocessable()
                ->assertJsonValidationErrors([$field]);
        }

        fieldLimitAssertNothingStored($module);
    })->with(fieldLimitChoiceFields());

    it('rejects a choice outside the list on update', function (string $module, string $field, array $accepted, array $rejected) {
        $record = (fieldLimitModules()[$module]['create'])();
        $before = $record->fresh()?->getAttributes();

        foreach ($rejected as $value) {
            fieldLimitUpdate($this, $module, $record, [$field => $value])
                ->assertUnprocessable()
                ->assertJsonValidationErrors([$field]);
        }

        fieldLimitAssertUnchanged($record, $before);
    })->with(fieldLimitChoiceFields());
});

describe('additional information description', function () {
    it('counts every newline of a joined list toward the limit', function () {
        $atLimit = fieldLimitListDescription(512);
        $overLimit = fieldLimitListDescription(513);

        expect(mb_strlen($atLimit))->toBe(512)
            ->and(substr_count($atLimit, "\n"))->toBe(5)
            ->and(mb_strlen($overLimit))->toBe(513);

        fieldLimitStore($this, 'additional information', ['type' => 'list', 'description' => $atLimit])
            ->assertCreated();

        $record = AdditionalInformation::query()->sole();
        expect($record->description)->toBe($atLimit);

        fieldLimitUpdate($this, 'additional information', $record, ['type' => 'list', 'description' => $atLimit])
            ->assertOk();

        $before = $record->fresh()?->getAttributes();

        fieldLimitStore($this, 'additional information', ['type' => 'list', 'description' => $overLimit])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['description']);
        fieldLimitUpdate($this, 'additional information', $record, ['type' => 'list', 'description' => $overLimit])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['description']);

        expect(AdditionalInformation::query()->count())->toBe(1);
        fieldLimitAssertUnchanged($record, $before);
    });

    it('saves every seeded entry again without changes', function () {
        $this->seed(AdditionalInformationSeeder::class);
        $entries = AdditionalInformation::query()->orderBy('id')->get();

        expect($entries)->not->toBeEmpty()
            ->and($entries->max(fn (AdditionalInformation $entry): int => mb_strlen($entry->description)))->toBeGreaterThan(255);

        foreach ($entries as $entry) {
            $before = $entry->only(['title', 'type', 'description']);

            $this->putJson('/api/additionalInformation/'.$entry->id, $before)->assertOk();

            expect($entry->fresh()?->only(['title', 'type', 'description']))->toBe($before);
        }
    });
});

/**
 * Price pairs the API accepts, sent as multipart strings like the admin form.
 *
 * @return array<string, array{0: string, 1: string}>
 */
function fieldLimitAcceptedPrices(): array
{
    return [
        'both zero' => ['0', '0'],
        'zero and one' => ['0', '1'],
        'equal prices' => ['150000', '150000'],
        'zero to the maximum' => ['0', '4294967295'],
        'both at the maximum' => ['4294967295', '4294967295'],
        'surrounding spaces' => [' 100 ', ' 200 '],
    ];
}

/**
 * Price pairs the API rejects, with the fields that must carry an error and
 * the field that must not.
 *
 * @return array<string, array{0: string, 1: string, 2: list<string>, 3: string|null}>
 */
function fieldLimitRejectedPrices(): array
{
    return [
        'minimum overflow' => ['4294967296', '4294967296', ['minPrice', 'maxPrice'], null],
        'maximum overflow' => ['0', '4294967296', ['maxPrice'], 'minPrice'],
        'very large maximum' => ['0', '99999999999999999999', ['maxPrice'], 'minPrice'],
        'negative minimum' => ['-1', '100', ['minPrice'], 'maxPrice'],
        'negative maximum' => ['0', '-1', ['maxPrice'], 'minPrice'],
        'fractional minimum' => ['0.5', '100', ['minPrice'], null],
        'fractional maximum' => ['0', '1.5', ['maxPrice'], 'minPrice'],
        'decimal zero' => ['100.0', '200', ['minPrice'], null],
        'exponent' => ['0', '1e3', ['maxPrice'], 'minPrice'],
        'leading zero' => ['05', '100', ['minPrice'], null],
        'empty minimum' => ['', '100', ['minPrice'], 'maxPrice'],
        'empty maximum' => ['100', '', ['maxPrice'], 'minPrice'],
        'text' => ['murah', '100', ['minPrice'], 'maxPrice'],
        'reversed range' => ['200000', '100000', ['maxPrice'], 'minPrice'],
        'reversed by one' => ['1', '0', ['maxPrice'], 'minPrice'],
    ];
}

describe('accomodation prices', function () {
    it('stores and updates an accepted price pair', function (string $min, string $max) {
        fieldLimitStore($this, 'accomodation', ['minPrice' => $min, 'maxPrice' => $max])->assertCreated();

        $stored = Accomodation::query()->sole();
        expect($stored->only(['min_price', 'max_price']))
            ->toEqual(['min_price' => (int) trim($min), 'max_price' => (int) trim($max)]);
        $stored->delete();

        $record = (fieldLimitModules()['accomodation']['create'])();
        fieldLimitUpdate($this, 'accomodation', $record, ['minPrice' => $min, 'maxPrice' => $max])->assertOk();

        expect($record->fresh()?->only(['min_price', 'max_price']))
            ->toEqual(['min_price' => (int) trim($min), 'max_price' => (int) trim($max)]);
    })->with(fieldLimitAcceptedPrices());

    it('accepts JSON integers', function () {
        $record = (fieldLimitModules()['accomodation']['create'])();

        $this->postJson('/api/admin/accomodations/'.$record->slug, ['minPrice' => 0, 'maxPrice' => 4294967295] + array_diff_key(
            (fieldLimitModules()['accomodation']['payload'])(),
            ['minPrice' => true, 'maxPrice' => true],
        ))->assertOk();
    });

    it('rejects an invalid price pair on store', function (string $min, string $max, array $errors, ?string $clean) {
        $response = fieldLimitStore($this, 'accomodation', ['minPrice' => $min, 'maxPrice' => $max])
            ->assertUnprocessable()
            ->assertJsonValidationErrors($errors);

        if ($clean !== null) {
            $response->assertJsonMissingValidationErrors([$clean]);
        }

        fieldLimitAssertNothingStored('accomodation');
    })->with(fieldLimitRejectedPrices());

    it('rejects an invalid price pair on update', function (string $min, string $max, array $errors, ?string $clean) {
        $record = (fieldLimitModules()['accomodation']['create'])();
        $before = $record->fresh()?->getAttributes();

        $response = fieldLimitUpdate($this, 'accomodation', $record, ['minPrice' => $min, 'maxPrice' => $max])
            ->assertUnprocessable()
            ->assertJsonValidationErrors($errors);

        if ($clean !== null) {
            $response->assertJsonMissingValidationErrors([$clean]);
        }

        fieldLimitAssertUnchanged($record, $before);
    })->with(fieldLimitRejectedPrices());

    it('stores an accomodation without a site URL', function () {
        fieldLimitStore($this, 'accomodation', ['siteUrl' => ''])->assertCreated();

        expect(Accomodation::query()->sole()->site_url)->toBeNull();
    });
});
