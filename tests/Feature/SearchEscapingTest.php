<?php

declare(strict_types=1);

use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Testing\TestResponse;

const SEARCH_ESCAPING_TITLES = ['Diskon 50%', 'kata_kunci', 'C:\\temp', 'Biasa saja'];

dataset('literal LIKE searches', [
    'percent' => ['%', ['Diskon 50%']],
    'underscore' => ['_', ['kata_kunci']],
    'backslash' => ['\\', ['C:\\temp']],
]);

/**
 * @param  callable(int, string): array<string, mixed>  $row
 */
function seedSearchEscapingRows(string $table, callable $row): void
{
    foreach (SEARCH_ESCAPING_TITLES as $index => $title) {
        DB::table($table)->insert($row($index + 1, $title) + [
            'created_at' => now(),
            'updated_at' => now(),
        ]);
    }
}

/**
 * @return list<string>
 */
function searchEscapingTitles(TestResponse $response): array
{
    $titles = $response->assertOk()->json('data.*.title');
    sort($titles);

    return $titles;
}

function searchEscapingToken(): string
{
    return User::factory()->create()->createToken('api-token', ['api:access'])->plainTextToken;
}

describe('destination search', function () {
    beforeEach(function () {
        seedSearchEscapingRows('destinations', fn (int $id, string $title): array => [
            'slug' => 'destinasi-'.$id,
            'title' => $title,
            'description' => 'Deskripsi tanpa simbol',
            'full_description' => 'Deskripsi lengkap',
            'image' => 'https://example.test/destinasi.jpg',
            'category' => 'Pantai',
            'price' => 'Rp 10.000',
            'location' => 'Desa Temajuk',
            'open_hours' => '24 jam',
            'facilities' => '[]',
            'activities' => '[]',
            'tips' => '[]',
        ]);
    });

    it('matches LIKE special characters literally on the public list', function (string $search, array $expected) {
        expect(searchEscapingTitles($this->getJson('/api/destinations?search='.rawurlencode($search))))
            ->toBe($expected);
    })->with('literal LIKE searches');

    it('matches LIKE special characters literally on the admin list', function (string $search, array $expected) {
        $response = $this->withHeader('Authorization', 'Bearer '.searchEscapingToken())
            ->getJson('/api/admin/destinations?search='.rawurlencode($search));

        expect(searchEscapingTitles($response))->toBe($expected);
    })->with('literal LIKE searches');
});

describe('other list searches', function () {
    it('matches LIKE special characters literally on accomodations', function (string $search, array $expected) {
        seedSearchEscapingRows('accomodations', fn (int $id, string $title): array => [
            'slug' => 'akomodasi-'.$id,
            'title' => $title,
            'description' => 'Deskripsi tanpa simbol',
            'full_description' => 'Deskripsi lengkap',
            'image' => 'https://example.test/akomodasi.jpg',
            'category' => 'Homestay',
            'min_price' => 100000,
            'max_price' => 200000,
            'location' => 'Desa Temajuk',
            'contacs' => '08123456789',
            'facilities' => '[]',
        ]);

        expect(searchEscapingTitles($this->getJson('/api/accomodations?search='.rawurlencode($search))))
            ->toBe($expected);
    })->with('literal LIKE searches');

    it('matches LIKE special characters literally on culinaries', function (string $search, array $expected) {
        seedSearchEscapingRows('culinaries', fn (int $id, string $title): array => [
            'slug' => 'kuliner-'.$id,
            'title' => $title,
            'description' => 'Deskripsi tanpa simbol',
            'full_description' => 'Deskripsi lengkap',
            'image' => 'https://example.test/kuliner.jpg',
            'category' => 'Makanan',
            'price' => 'Rp 20.000',
            'location' => 'Desa Temajuk',
            'open_hours' => '08.00 - 20.00',
            'contact' => '08123456789',
        ]);

        expect(searchEscapingTitles($this->getJson('/api/culinaries?search='.rawurlencode($search))))
            ->toBe($expected);
    })->with('literal LIKE searches');

    it('matches LIKE special characters literally on photo spots', function (string $search, array $expected) {
        seedSearchEscapingRows('photo_spots', fn (int $id, string $title): array => [
            'slug' => 'spot-foto-'.$id,
            'title' => $title,
            'description' => 'Deskripsi tanpa simbol',
            'full_description' => 'Deskripsi lengkap',
            'image' => 'https://example.test/spot.jpg',
            'category' => 'Pantai',
            'bestHour' => '17.00',
            'location' => 'Desa Temajuk',
            'tips' => '[]',
            'nearestAttraction' => '[]',
        ]);

        expect(searchEscapingTitles($this->getJson('/api/photoSpots?search='.rawurlencode($search))))
            ->toBe($expected);
    })->with('literal LIKE searches');

    it('matches LIKE special characters literally on transportations', function (string $search, array $expected) {
        seedSearchEscapingRows('transportations', fn (int $id, string $title): array => [
            'title' => $title,
            'description' => 'Deskripsi tanpa simbol',
            'image' => 'https://example.test/transportasi.jpg',
            'estimated_time' => '2 jam',
            'estimated_cost' => 'Rp 50.000',
            'difficulty' => 'Mudah',
        ]);

        expect(searchEscapingTitles($this->getJson('/api/transportations?search='.rawurlencode($search))))
            ->toBe($expected);
    })->with('literal LIKE searches');

    it('matches LIKE special characters literally on articles', function (string $search, array $expected) {
        $userId = User::factory()->create()->id;

        seedSearchEscapingRows('articles', fn (int $id, string $title): array => [
            'slug' => 'artikel-'.$id,
            'title' => $title,
            'image' => 'https://example.test/artikel.jpg',
            'content' => 'Konten tanpa simbol',
            'user_id' => $userId,
        ]);

        expect(searchEscapingTitles($this->getJson('/api/articles?search='.rawurlencode($search))))
            ->toBe($expected);
    })->with('literal LIKE searches');
});
