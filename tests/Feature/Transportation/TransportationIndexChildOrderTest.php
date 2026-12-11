<?php

declare(strict_types=1);

use App\Models\Transportation;
use App\Models\TransportationSteps;
use App\Models\TransportationTips;
use Illuminate\Testing\TestResponse;

function transportationIndexOrderParent(string $title, string $difficulty): Transportation
{
    return Transportation::query()->create([
        'title' => $title,
        'description' => 'Deskripsi '.$title.'.',
        'image' => 'transportations/'.str($title)->slug().'.jpg',
        'estimated_time' => '5 jam',
        'estimated_cost' => 'Rp100.000',
        'difficulty' => $difficulty,
    ]);
}

/**
 * @param  array<int, array<string, mixed>>  $children
 * @return array<int, array{0: mixed, 1: mixed}>
 */
function transportationIndexOrderPairs(array $children): array
{
    return array_map(fn (array $child): array => [$child['id'], $child['order']], $children);
}

/**
 * @param  class-string<TransportationSteps|TransportationTips>  $model
 * @return array<int, array{0: mixed, 1: mixed}>
 */
function transportationIndexOrderDatabasePairs(string $model, Transportation $transportation): array
{
    return $model::query()
        ->where('transportation_id', $transportation->id)
        ->orderBy('order')
        ->get(['id', 'order'])
        ->map(fn ($child): array => [$child->id, $child->order])
        ->all();
}

/**
 * @return array<string, mixed>
 */
function transportationIndexOrderItem(TestResponse $response, Transportation $transportation): array
{
    $item = collect($response->json('data'))->firstWhere('id', $transportation->id);

    expect($item)->toBeArray();

    return $item;
}

beforeEach(function () {
    $this->withChildren = transportationIndexOrderParent('Bus Urutan', 'Mudah');
    $this->withoutChildren = transportationIndexOrderParent('Perahu Kosong', 'Sulit');
    $this->newest = transportationIndexOrderParent('Travel Terbaru', 'Mudah');

    // Insert in reverse so the higher order gets the lower id.
    $this->laterStep = TransportationSteps::query()->create([
        'description' => 'Naik bus ke Temajuk',
        'duration' => '3 jam',
        'order' => 8,
        'cost' => 'Rp60.000',
        'vehicle' => 'Bus',
        'transportation_id' => $this->withChildren->id,
    ]);
    $this->earlierStep = TransportationSteps::query()->create([
        'description' => 'Naik ojek ke terminal',
        'duration' => '30 menit',
        'order' => 4,
        'cost' => 'Rp20.000',
        'vehicle' => 'Ojek',
        'transportation_id' => $this->withChildren->id,
    ]);
    $this->laterTip = TransportationTips::query()->create(['tip' => 'Bawa jas hujan', 'order' => 6, 'transportation_id' => $this->withChildren->id]);
    $this->earlierTip = TransportationTips::query()->create(['tip' => 'Berangkat pagi', 'order' => 1, 'transportation_id' => $this->withChildren->id]);
});

it('returns the stored order of every step and tip in the transportation list', function () {
    $index = $this->getJson('/api/transportations')->assertOk();
    $show = $this->getJson('/api/transportations/'.$this->withChildren->id)->assertOk();

    $item = transportationIndexOrderItem($index, $this->withChildren);
    $expectedSteps = [[$this->earlierStep->id, 4], [$this->laterStep->id, 8]];
    $expectedTips = [[$this->earlierTip->id, 1], [$this->laterTip->id, 6]];

    expect(transportationIndexOrderPairs($item['transportation_steps']))
        ->toBe($expectedSteps)
        ->toBe(transportationIndexOrderDatabasePairs(TransportationSteps::class, $this->withChildren))
        ->toBe(transportationIndexOrderPairs($show->json('data.transportation_steps')));
    expect(transportationIndexOrderPairs($item['transportation_tips']))
        ->toBe($expectedTips)
        ->toBe(transportationIndexOrderDatabasePairs(TransportationTips::class, $this->withChildren))
        ->toBe(transportationIndexOrderPairs($show->json('data.transportation_tips')));
});

it('keeps the transportation list child columns and adds only order', function () {
    $item = transportationIndexOrderItem($this->getJson('/api/transportations')->assertOk(), $this->withChildren);

    foreach ($item['transportation_steps'] as $step) {
        expect(array_keys($step))->toEqualCanonicalizing(['id', 'description', 'cost', 'duration', 'vehicle', 'order', 'transportation_id']);
    }

    foreach ($item['transportation_tips'] as $tip) {
        expect(array_keys($tip))->toEqualCanonicalizing(['id', 'tip', 'order', 'transportation_id']);
    }

    expect($item['transportation_steps'][0])->toEqual([
        'id' => $this->earlierStep->id,
        'description' => 'Naik ojek ke terminal',
        'cost' => 'Rp20.000',
        'duration' => '30 menit',
        'vehicle' => 'Ojek',
        'order' => 4,
        'transportation_id' => $this->withChildren->id,
    ]);
    expect($item['transportation_tips'][0])->toEqual([
        'id' => $this->earlierTip->id,
        'tip' => 'Berangkat pagi',
        'order' => 1,
        'transportation_id' => $this->withChildren->id,
    ]);
});

it('keeps empty transportation relations as empty arrays in the list', function () {
    $item = transportationIndexOrderItem($this->getJson('/api/transportations')->assertOk(), $this->withoutChildren);

    expect($item['transportation_steps'])->toBe([])
        ->and($item['transportation_tips'])->toBe([]);
});

it('keeps the transportation list parent order, filters, and pagination metadata', function () {
    $this->getJson('/api/transportations')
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
        ->assertJsonPath('meta.filters.difficulties', ['Mudah', 'Sulit']);

    $secondPage = $this->getJson('/api/transportations?per_page=2&page=2')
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

    expect(transportationIndexOrderPairs($secondPage->json('data.0.transportation_steps')))
        ->toBe([[$this->earlierStep->id, 4], [$this->laterStep->id, 8]]);
    expect(transportationIndexOrderPairs($secondPage->json('data.0.transportation_tips')))
        ->toBe([[$this->earlierTip->id, 1], [$this->laterTip->id, 6]]);

    $this->getJson('/api/transportations?difficulty=Mudah')
        ->assertOk()
        ->assertJsonPath('data.*.id', [$this->newest->id, $this->withChildren->id])
        ->assertJsonPath('meta.pagination.total', 2);
});

it('returns child order for transportation list search results', function () {
    $response = $this->getJson('/api/transportations?search='.rawurlencode('Urutan'))
        ->assertOk()
        ->assertJsonPath('data.*.id', [$this->withChildren->id])
        ->assertJsonPath('meta.pagination.total', 1);

    expect(transportationIndexOrderPairs($response->json('data.0.transportation_steps')))
        ->toBe([[$this->earlierStep->id, 4], [$this->laterStep->id, 8]]);
    expect(transportationIndexOrderPairs($response->json('data.0.transportation_tips')))
        ->toBe([[$this->earlierTip->id, 1], [$this->laterTip->id, 6]]);

    $this->getJson('/api/transportations?search='.rawurlencode('Deskripsi Perahu'))
        ->assertOk()
        ->assertJsonPath('data.*.id', [$this->withoutChildren->id]);
});
