<?php

declare(strict_types=1);

use App\Models\Culinary;
use App\Models\CulinaryGalleries;
use App\Models\Specialty;
use Illuminate\Testing\TestResponse;

function culinaryIndexOrderParent(string $slug, string $title, string $category): Culinary
{
    return Culinary::query()->create([
        'slug' => $slug,
        'title' => $title,
        'description' => 'Deskripsi '.$title.'.',
        'full_description' => 'Deskripsi lengkap '.$title.'.',
        'image' => 'culinaries/'.$slug.'.jpg',
        'category' => $category,
        'price' => 'Rp25.000',
        'location' => 'Temajuk',
        'open_hours' => '09:00-17:00',
        'contact' => '08123456789',
    ]);
}

/**
 * @param  array<int, array<string, mixed>>  $children
 * @return array<int, array{0: mixed, 1: mixed}>
 */
function culinaryIndexOrderPairs(array $children): array
{
    return array_map(fn (array $child): array => [$child['id'], $child['order']], $children);
}

/**
 * @param  class-string<Specialty|CulinaryGalleries>  $model
 * @return array<int, array{0: mixed, 1: mixed}>
 */
function culinaryIndexOrderDatabasePairs(string $model, Culinary $culinary): array
{
    return $model::query()
        ->where('culinary_id', $culinary->id)
        ->orderBy('order')
        ->get(['id', 'order'])
        ->map(fn ($child): array => [$child->id, $child->order])
        ->all();
}

/**
 * @return array<string, mixed>
 */
function culinaryIndexOrderItem(TestResponse $response, Culinary $culinary): array
{
    $item = collect($response->json('data'))->firstWhere('id', $culinary->id);

    expect($item)->toBeArray();

    return $item;
}

beforeEach(function () {
    $this->withChildren = culinaryIndexOrderParent('warung-urutan', 'Warung Urutan', 'Seafood');
    $this->withoutChildren = culinaryIndexOrderParent('kedai-kosong', 'Kedai Kosong', 'Minuman');
    $this->newest = culinaryIndexOrderParent('kafe-terbaru', 'Kafe Terbaru', 'Seafood');

    // Insert in reverse so the higher order gets the lower id.
    $this->laterSpecialty = Specialty::query()->create(['menu' => 'Ikan Bakar', 'order' => 7, 'culinary_id' => $this->withChildren->id]);
    $this->earlierSpecialty = Specialty::query()->create(['menu' => 'Sate Udang', 'order' => 3, 'culinary_id' => $this->withChildren->id]);
    $this->laterGallery = CulinaryGalleries::query()->create(['image' => 'culinaries/gallery-a.jpg', 'order' => 9, 'culinary_id' => $this->withChildren->id]);
    $this->earlierGallery = CulinaryGalleries::query()->create(['image' => 'culinaries/gallery-b.jpg', 'order' => 2, 'culinary_id' => $this->withChildren->id]);
});

it('returns the stored order of every specialty and gallery in the culinary list', function () {
    $index = $this->getJson('/api/culinaries')->assertOk();
    $show = $this->getJson('/api/culinaries/'.$this->withChildren->id)->assertOk();

    $item = culinaryIndexOrderItem($index, $this->withChildren);
    $expectedSpecialties = [[$this->earlierSpecialty->id, 3], [$this->laterSpecialty->id, 7]];
    $expectedGalleries = [[$this->earlierGallery->id, 2], [$this->laterGallery->id, 9]];

    expect(culinaryIndexOrderPairs($item['specialties']))
        ->toBe($expectedSpecialties)
        ->toBe(culinaryIndexOrderDatabasePairs(Specialty::class, $this->withChildren))
        ->toBe(culinaryIndexOrderPairs($show->json('data.specialties')));
    expect(culinaryIndexOrderPairs($item['culinary_galleries']))
        ->toBe($expectedGalleries)
        ->toBe(culinaryIndexOrderDatabasePairs(CulinaryGalleries::class, $this->withChildren))
        ->toBe(culinaryIndexOrderPairs($show->json('data.culinary_galleries')));
});

it('keeps the culinary list child columns and adds only order', function () {
    $item = culinaryIndexOrderItem($this->getJson('/api/culinaries')->assertOk(), $this->withChildren);

    foreach ($item['specialties'] as $specialty) {
        expect(array_keys($specialty))->toEqualCanonicalizing(['id', 'menu', 'order', 'culinary_id']);
    }

    foreach ($item['culinary_galleries'] as $gallery) {
        expect(array_keys($gallery))->toEqualCanonicalizing(['id', 'image', 'order', 'culinary_id']);
    }

    expect($item['specialties'][0])->toEqual([
        'id' => $this->earlierSpecialty->id,
        'menu' => 'Sate Udang',
        'order' => 3,
        'culinary_id' => $this->withChildren->id,
    ]);
    expect($item['culinary_galleries'][0])->toEqual([
        'id' => $this->earlierGallery->id,
        'image' => 'culinaries/gallery-b.jpg',
        'order' => 2,
        'culinary_id' => $this->withChildren->id,
    ]);
});

it('keeps empty culinary relations as empty arrays in the list', function () {
    $item = culinaryIndexOrderItem($this->getJson('/api/culinaries')->assertOk(), $this->withoutChildren);

    expect($item['specialties'])->toBe([])
        ->and($item['culinary_galleries'])->toBe([]);
});

it('keeps the culinary list parent order, filters, and pagination metadata', function () {
    $this->getJson('/api/culinaries')
        ->assertOk()
        ->assertJsonPath('data.*.id', [$this->newest->id, $this->withoutChildren->id, $this->withChildren->id])
        ->assertJsonPath('meta.pagination', [
            'current_page' => 1,
            'per_page' => 9,
            'last_page' => 1,
            'total' => 3,
            'from' => 1,
            'to' => 3,
        ])
        ->assertJsonPath('meta.filters.categories', ['Minuman', 'Seafood']);

    $secondPage = $this->getJson('/api/culinaries?per_page=2&page=2')
        ->assertOk()
        ->assertJsonPath('data.*.id', [$this->withChildren->id])
        ->assertJsonPath('meta.pagination', [
            'current_page' => 2,
            'per_page' => 2,
            'last_page' => 2,
            'total' => 3,
            'from' => 3,
            'to' => 3,
        ]);

    expect(culinaryIndexOrderPairs($secondPage->json('data.0.specialties')))
        ->toBe([[$this->earlierSpecialty->id, 3], [$this->laterSpecialty->id, 7]]);
    expect(culinaryIndexOrderPairs($secondPage->json('data.0.culinary_galleries')))
        ->toBe([[$this->earlierGallery->id, 2], [$this->laterGallery->id, 9]]);

    $this->getJson('/api/culinaries?category=Seafood')
        ->assertOk()
        ->assertJsonPath('data.*.id', [$this->newest->id, $this->withChildren->id])
        ->assertJsonPath('meta.pagination.total', 2);
});

it('returns child order for culinary list search results', function () {
    $response = $this->getJson('/api/culinaries?search='.rawurlencode('Urutan'))
        ->assertOk()
        ->assertJsonPath('data.*.id', [$this->withChildren->id])
        ->assertJsonPath('meta.pagination.total', 1);

    expect(culinaryIndexOrderPairs($response->json('data.0.specialties')))
        ->toBe([[$this->earlierSpecialty->id, 3], [$this->laterSpecialty->id, 7]]);
    expect(culinaryIndexOrderPairs($response->json('data.0.culinary_galleries')))
        ->toBe([[$this->earlierGallery->id, 2], [$this->laterGallery->id, 9]]);

    $this->getJson('/api/culinaries?search='.rawurlencode('Deskripsi Kedai'))
        ->assertOk()
        ->assertJsonPath('data.*.id', [$this->withoutChildren->id]);
});
