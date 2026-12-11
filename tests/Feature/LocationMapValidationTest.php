<?php

declare(strict_types=1);

use App\Http\Requests\Culinary\SaveCulinaryRequest;
use App\Http\Requests\Culinary\UpdateCulinaryRequest;
use App\Models\Accomodation;
use App\Models\Culinary;
use App\Models\Destination;
use App\Models\PhotoSpot;
use App\Models\User;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Facades\Validator;

const LOCATION_MAP_VALID_EMBED = 'https://www.google.com/maps/embed?pb=!1m18!1m12!1m3!1d3989.2!2d109.17!3d2.01!2m3!1f0!2f0!3f0!3m2!1i1024!2i768!4f13.1!5e0!3m2!1sid!2sid!4v1700000000000';

const LOCATION_MAP_STORED = 'https://www.google.com/maps/embed?pb=!1m3!1d1000!2d109!3d2';

function locationMapPadded(string $base, int $length): string
{
    return $base.str_repeat('1', $length - strlen($base));
}

/**
 * Each module: its map key, store and update endpoints, a payload without the
 * map key, and a factory for a stored record.
 *
 * @return array<string, array{key: string, store: string, update: Closure(Model): string, payload: Closure(): array<string, mixed>, create: Closure(): Model}>
 */
function locationMapModules(): array
{
    return [
        'destination' => [
            'key' => 'locationMap',
            'store' => '/api/admin/destinations',
            'update' => fn (Destination $record): string => '/api/admin/destinations/'.$record->slug,
            'payload' => fn (): array => [
                'title' => 'Pantai Peta',
                'description' => 'Pantai pasir putih.',
                'fullDescription' => 'Pantai pasir putih di Temajuk.',
                'category' => 'Pantai',
                'price' => 'Rp 10.000',
                'location' => 'Desa Temajuk',
                'openHours' => '24 jam',
            ],
            'create' => fn (): Destination => Destination::query()->create([
                'slug' => 'pantai-peta',
                'title' => 'Pantai Peta',
                'description' => 'Pantai pasir putih.',
                'full_description' => 'Pantai pasir putih di Temajuk.',
                'image' => 'destinations/existing.jpg',
                'category' => 'Pantai',
                'price' => 'Rp 10.000',
                'location' => 'Desa Temajuk',
                'location_map' => LOCATION_MAP_STORED,
                'open_hours' => '24 jam',
                'facilities' => [],
                'activities' => [],
                'tips' => [],
            ]),
        ],
        'photo spot' => [
            'key' => 'location_map',
            'store' => '/api/admin/photoSpots',
            'update' => fn (PhotoSpot $record): string => '/api/admin/photoSpots/'.$record->id,
            'payload' => fn (): array => [
                'title' => 'Spot Peta',
                'description' => 'Spot senja.',
                'full_description' => 'Spot senja di Temajuk.',
                'category' => 'Pantai',
                'bestHour' => '17:00',
                'location' => 'Desa Temajuk',
                'nearestAttraction' => ['Pantai Temajuk'],
            ],
            'create' => fn (): PhotoSpot => PhotoSpot::query()->create([
                'slug' => 'spot-peta',
                'title' => 'Spot Peta',
                'description' => 'Spot senja.',
                'full_description' => 'Spot senja di Temajuk.',
                'image' => 'photospots/existing.jpg',
                'category' => 'Pantai',
                'bestHour' => '17:00',
                'location' => 'Desa Temajuk',
                'location_map' => LOCATION_MAP_STORED,
                'tips' => [],
                'nearestAttraction' => ['Pantai Temajuk'],
            ]),
        ],
        'culinary' => [
            'key' => 'location_map',
            'store' => '/api/culinaries',
            'update' => fn (Culinary $record): string => '/api/culinaries/'.$record->id,
            'payload' => fn (): array => [
                'title' => 'Warung Peta',
                'description' => 'Seafood segar.',
                'full_description' => 'Seafood segar di tepi pantai.',
                'category' => 'Seafood',
                'price' => 'Rp50.000',
                'location' => 'Desa Temajuk',
                'open_hours' => '09:00-17:00',
                'contact' => '08123456789',
            ],
            'create' => fn (): Culinary => Culinary::query()->create([
                'slug' => 'warung-peta',
                'title' => 'Warung Peta',
                'description' => 'Seafood segar.',
                'full_description' => 'Seafood segar di tepi pantai.',
                'image' => 'culinaries/existing.jpg',
                'category' => 'Seafood',
                'price' => 'Rp50.000',
                'location' => 'Desa Temajuk',
                'location_map' => LOCATION_MAP_STORED,
                'open_hours' => '09:00-17:00',
                'contact' => '08123456789',
            ]),
        ],
        'accomodation' => [
            'key' => 'location_map',
            'store' => '/api/admin/accomodations',
            'update' => fn (Accomodation $record): string => '/api/admin/accomodations/'.$record->slug,
            'payload' => fn (): array => [
                'title' => 'Resort Peta',
                'description' => 'Resort tepi pantai.',
                'fullDescription' => 'Resort tepi pantai di Temajuk.',
                'category' => 'resort',
                'minPrice' => 100000,
                'maxPrice' => 250000,
                'location' => 'Desa Temajuk',
                'contacs' => '08123456789',
                'roomTypes' => [
                    ['name' => 'Standard', 'description' => 'Kamar standar', 'capacity' => 2, 'price' => 100000],
                ],
            ],
            'create' => fn (): Accomodation => Accomodation::query()->create([
                'slug' => 'resort-peta',
                'title' => 'Resort Peta',
                'description' => 'Resort tepi pantai.',
                'full_description' => 'Resort tepi pantai di Temajuk.',
                'image' => 'accomodations/existing.jpg',
                'category' => 'resort',
                'min_price' => 100000,
                'max_price' => 250000,
                'location' => 'Desa Temajuk',
                'location_map' => LOCATION_MAP_STORED,
                'contacs' => '08123456789',
                'site_url' => null,
                'facilities' => [],
            ]),
        ],
    ];
}

/**
 * Values every module accepts, with the value each one stores.
 *
 * @return array<string, array{0: string|null, 1: string|null}>
 */
function locationMapSharedAccepted(): array
{
    return [
        'embed' => [LOCATION_MAP_VALID_EMBED, LOCATION_MAP_VALID_EMBED],
        'surrounding spaces' => ['  '.LOCATION_MAP_VALID_EMBED.'  ', LOCATION_MAP_VALID_EMBED],
        'empty string' => ['', null],
        'blank string' => ['   ', null],
        '512 characters' => [
            locationMapPadded('https://www.google.com/maps/embed?pb=!1m', 512),
            locationMapPadded('https://www.google.com/maps/embed?pb=!1m', 512),
        ],
        '512 characters with surrounding spaces' => [
            ' '.locationMapPadded('https://www.google.com/maps/embed?pb=!1m', 512).' ',
            locationMapPadded('https://www.google.com/maps/embed?pb=!1m', 512),
        ],
    ];
}

/**
 * @return array<string, string>
 */
function locationMapSharedRejected(): array
{
    return [
        '513 characters' => locationMapPadded('https://www.google.com/maps/embed?pb=!1m', 513),
        'javascript' => 'javascript:alert(1)',
        'ftp' => 'ftp://example.com/peta',
        'data' => 'data:text/html,<script>alert(1)</script>',
        'relative' => '/maps/embed?pb=!1m18',
        'protocol relative' => '//www.google.com/maps/embed?pb=!1m18',
        'without protocol' => 'maps.google.com/foo',
        'missing slashes' => 'http:example.com',
        'one slash' => 'https:/example.com',
        'empty host' => 'https:///example.com',
    ];
}

/**
 * @return array<string, string>
 */
function locationMapEmbedOnlyRejected(): array
{
    return [
        'share link' => 'https://maps.app.goo.gl/AbCdEf123',
        'place link' => 'https://www.google.com/maps/place/Pantai+Temajuk',
        'http embed' => 'http://www.google.com/maps/embed?pb=!1m18',
        'fake host' => 'https://www.google.com.evil.test/maps/embed?pb=!1m18',
        'userinfo' => 'https://user:pass@www.google.com/maps/embed?pb=!1m18',
        'nonstandard port' => 'https://www.google.com:8443/maps/embed?pb=!1m18',
        'other path' => 'https://www.google.com/maps/embed/v1?pb=!1m18',
        'empty pb' => 'https://www.google.com/maps/embed?pb=',
        'double pb' => 'https://www.google.com/maps/embed?pb=!1m18&pb=!2m3',
        'extra parameter' => 'https://www.google.com/maps/embed?pb=!1m18&z=10',
        'fragment' => 'https://www.google.com/maps/embed?pb=!1m18#peta',
    ];
}

/**
 * @return array<string, string>
 */
function locationMapDestinationOnlyAccepted(): array
{
    return [
        'share link' => 'https://maps.app.goo.gl/AbCdEf123',
        'place link' => 'https://www.google.com/maps/place/Pantai+Temajuk/@1.9,109.6,15z',
        'plain http' => 'http://example.com/peta',
        'uppercase scheme' => 'HTTPS://example.com/peta',
        'single-label host with port' => 'http://localhost:8000/peta',
        'brackets in query' => 'https://example.com/peta?titik[]=1',
        'unicode host' => 'https://bücher.example/peta',
    ];
}

/**
 * Absolute http(s) URLs that the browser's URL parser would accept after encoding,
 * but the `url` rule rejects. The frontend mirrors these in tests/unit/locationMapUrl.test.ts.
 *
 * @return array<string, string>
 */
function locationMapDestinationRejected(): array
{
    return [
        'space in path' => 'https://example.com/a b',
        'pipe in path' => 'https://example.com/a|b',
        'stray percent' => 'https://example.com/%zz',
        'braces in path' => 'https://example.com/{x}',
        'backslash' => 'http://example.com\\a',
        'quote in path' => 'https://example.com/a"b',
        'angle bracket in path' => 'https://example.com/a<b',
        'caret in path' => 'https://example.com/a^b',
        'backtick in path' => 'https://example.com/a`b',
        'space in host' => 'https://exa mple.com/peta',
    ];
}

/**
 * @return array<string, mixed>
 */
function locationMapStorePayload(string $module, ?string $value): array
{
    $config = locationMapModules()[$module];

    return ($config['payload'])() + [
        'image' => UploadedFile::fake()->image('upload.jpg'),
        $config['key'] => $value,
    ];
}

/**
 * @return array<string, mixed>
 */
function locationMapUpdatePayload(string $module, ?string $value): array
{
    $config = locationMapModules()[$module];

    return ($config['payload'])() + [$config['key'] => $value];
}

function locationMapModelClass(string $module): string
{
    return [
        'destination' => Destination::class,
        'photo spot' => PhotoSpot::class,
        'culinary' => Culinary::class,
        'accomodation' => Accomodation::class,
    ][$module];
}

function locationMapStored(string $module): mixed
{
    return locationMapModelClass($module)::query()->sole()->location_map;
}

/**
 * Culinary requests still cast a missing map to an empty string, which is
 * outside this contract, so an empty map may be stored as either form there.
 */
function locationMapExpectStored(string $module, ?string $stored): void
{
    if ($stored === null && $module === 'culinary') {
        expect(locationMapStored($module))->toBeIn([null, '']);

        return;
    }

    expect(locationMapStored($module))->toBe($stored);
}

beforeEach(function () {
    Storage::fake('public');

    $token = User::factory()->create()->createToken('api-token', ['api:access']);
    $this->withToken($token->plainTextToken);
});

$modules = ['destination', 'photo spot', 'culinary', 'accomodation'];
$embedModules = ['photo spot', 'culinary', 'accomodation'];

describe('store', function () use ($modules, $embedModules) {
    it('stores an accepted map value', function (string $module, ?string $value, ?string $stored) {
        $this->post(locationMapModules()[$module]['store'], locationMapStorePayload($module, $value))
            ->assertCreated();

        locationMapExpectStored($module, $stored);
    })->with($modules)->with(locationMapSharedAccepted());

    it('stores a null map value', function (string $module) {
        $this->post(locationMapModules()[$module]['store'], locationMapStorePayload($module, null))
            ->assertCreated();

        locationMapExpectStored($module, null);
    })->with($modules);

    it('rejects an invalid map value without storing the record', function (string $module, string $value) {
        $key = locationMapModules()[$module]['key'];

        $this->post(locationMapModules()[$module]['store'], locationMapStorePayload($module, $value))
            ->assertUnprocessable()
            ->assertJsonValidationErrors([$key])
            ->assertJsonMissingValidationErrors([$key === 'location_map' ? 'locationMap' : 'location_map']);

        $this->assertDatabaseCount(locationMapModelClass($module), 0);
        expect(Storage::disk('public')->allFiles())->toBe([]);
    })->with($modules)->with(locationMapSharedRejected());

    it('rejects a non-embed URL for embedded maps', function (string $module, string $value) {
        $this->post(locationMapModules()[$module]['store'], locationMapStorePayload($module, $value))
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['location_map']);

        $this->assertDatabaseCount(locationMapModelClass($module), 0);
        expect(Storage::disk('public')->allFiles())->toBe([]);
    })->with($embedModules)->with(locationMapEmbedOnlyRejected());

    it('rejects a destination URL the url rule does not accept', function (string $value) {
        $this->post('/api/admin/destinations', locationMapStorePayload('destination', $value))
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['locationMap']);

        $this->assertDatabaseCount(Destination::class, 0);
        expect(Storage::disk('public')->allFiles())->toBe([]);
    })->with(locationMapDestinationRejected());

    it('stores any absolute http(s) URL for a destination', function (string $value) {
        $this->post('/api/admin/destinations', locationMapStorePayload('destination', $value))
            ->assertCreated();

        expect(locationMapStored('destination'))->toBe($value);
    })->with(locationMapDestinationOnlyAccepted());
});

describe('update', function () use ($modules, $embedModules) {
    it('updates to an accepted map value', function (string $module, ?string $value, ?string $stored) {
        $config = locationMapModules()[$module];
        $record = ($config['create'])();

        $this->post(($config['update'])($record), locationMapUpdatePayload($module, $value))
            ->assertOk();

        locationMapExpectStored($module, $stored);
    })->with($modules)->with(locationMapSharedAccepted());

    it('clears the map with null', function (string $module) {
        $config = locationMapModules()[$module];
        $record = ($config['create'])();

        $this->post(($config['update'])($record), locationMapUpdatePayload($module, null))
            ->assertOk();

        locationMapExpectStored($module, null);
    })->with($modules);

    it('rejects an invalid map value and keeps the stored record', function (string $module, string $value) {
        $config = locationMapModules()[$module];
        $record = ($config['create'])();
        $before = $record->fresh()?->getAttributes();

        $this->post(($config['update'])($record), ['title' => 'Judul Baru'] + locationMapUpdatePayload($module, $value))
            ->assertUnprocessable()
            ->assertJsonValidationErrors([$config['key']]);

        expect($record->fresh()?->getAttributes())->toBe($before);
    })->with($modules)->with(locationMapSharedRejected());

    it('rejects a non-embed URL for embedded maps and keeps the stored record', function (string $module, string $value) {
        $config = locationMapModules()[$module];
        $record = ($config['create'])();

        $this->post(($config['update'])($record), locationMapUpdatePayload($module, $value))
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['location_map']);

        expect(locationMapStored($module))->toBe(LOCATION_MAP_STORED);
    })->with($embedModules)->with(locationMapEmbedOnlyRejected());

    it('rejects a destination URL the url rule does not accept and keeps the stored record', function (string $value) {
        $config = locationMapModules()['destination'];
        $record = ($config['create'])();

        $this->post(($config['update'])($record), locationMapUpdatePayload('destination', $value))
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['locationMap']);

        expect(locationMapStored('destination'))->toBe(LOCATION_MAP_STORED);
    })->with(locationMapDestinationRejected());

    it('updates a destination to any absolute http(s) URL', function (string $value) {
        $config = locationMapModules()['destination'];
        $record = ($config['create'])();

        $this->post(($config['update'])($record), locationMapUpdatePayload('destination', $value))
            ->assertOk();

        expect(locationMapStored('destination'))->toBe($value);
    })->with(locationMapDestinationOnlyAccepted());
});

describe('culinary request rules', function () {
    it('accept an absent map key', function (string $request) {
        $data = (locationMapModules()['culinary']['payload'])() + ['image' => UploadedFile::fake()->image('upload.jpg')];

        expect(Validator::make($data, (new $request)->rules())->passes())->toBeTrue();
    })->with(['save' => [SaveCulinaryRequest::class], 'update' => [UpdateCulinaryRequest::class]]);
});

describe('error messages', function () use ($embedModules) {
    it('explains the destination link contract', function () {
        $this->post('/api/admin/destinations', locationMapStorePayload('destination', 'maps.google.com/foo'))
            ->assertUnprocessable()
            ->assertJsonPath('errors.locationMap.0', 'Tautan peta harus berupa URL lengkap yang diawali http:// atau https://.');
    });

    it('explains the embed contract', function (string $module) {
        $this->post(locationMapModules()[$module]['store'], locationMapStorePayload($module, 'https://maps.app.goo.gl/AbCdEf123'))
            ->assertUnprocessable()
            ->assertJsonPath('errors.location_map.0', 'Tautan peta harus berupa URL src dari kode sematan Google Maps, bukan tautan berbagi atau kode iframe.');
    })->with($embedModules);
});
