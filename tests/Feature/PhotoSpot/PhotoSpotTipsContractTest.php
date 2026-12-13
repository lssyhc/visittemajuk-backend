<?php

declare(strict_types=1);

use App\Models\PhotoSpot;
use App\Models\User;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;

/**
 * The admin form sends the full tips list on every save. A request without a
 * `tips` key means the admin cleared every tip, so the column becomes [].
 */
describe('PhotoSpot tips contract', function () {
    beforeEach(function () {
        Storage::fake('public');

        $this->user = User::factory()->create();
        $this->token = $this->user->createToken('api-token', ['api:access'])->plainTextToken;

        $this->spotPayload = fn (array $overrides = []): array => array_merge([
            'title' => 'Sunset Point',
            'description' => 'Nice spot.',
            'full_description' => 'Full description.',
            'image' => UploadedFile::fake()->image('spot.jpg'),
            'category' => 'Pantai',
            'bestHour' => '17:00',
            'location' => 'Temajuk',
            'nearestAttraction' => ['Pantai Temajuk'],
        ], $overrides);

        $this->createExistingSpot = fn (): PhotoSpot => PhotoSpot::create([
            'title' => 'Sunset Point',
            'description' => 'Nice spot.',
            'full_description' => 'Full description.',
            'image' => 'photospots/existing.jpg',
            'category' => 'Pantai',
            'bestHour' => '17:00',
            'location' => 'Temajuk',
            'location_map' => null,
            'tips' => ['Bawa tripod', 'Datang sebelum senja', 'Pakai filter ND'],
            'nearestAttraction' => ['Pantai Temajuk'],
            'slug' => 'sunset-point',
        ]);
    });

    it('stores the submitted tips in order when creating a spot', function () {
        $response = $this->withHeader('Authorization', 'Bearer '.$this->token)
            ->post('/api/admin/photoSpots', ($this->spotPayload)([
                'tips' => ['Bawa tripod', 'Datang sebelum senja'],
            ]))
            ->assertCreated()
            ->assertJsonPath('data.tips', ['Bawa tripod', 'Datang sebelum senja']);

        expect(PhotoSpot::findOrFail($response->json('data.id'))->tips)
            ->toBe(['Bawa tripod', 'Datang sebelum senja']);
    });

    it('stores an empty tips list when creating a spot without the tips key', function () {
        $response = $this->withHeader('Authorization', 'Bearer '.$this->token)
            ->post('/api/admin/photoSpots', ($this->spotPayload)())
            ->assertCreated()
            ->assertJsonPath('data.tips', []);

        expect(PhotoSpot::findOrFail($response->json('data.id'))->tips)->toBe([]);
    });

    it('replaces the tips with the submitted list in order when updating a spot', function () {
        $spot = ($this->createExistingSpot)();

        $this->withHeader('Authorization', 'Bearer '.$this->token)
            ->post("/api/admin/photoSpots/{$spot->id}", ($this->spotPayload)([
                'tips' => ['Pakai filter ND', 'Bawa lensa lebar'],
            ]))
            ->assertOk()
            ->assertJsonPath('data.tips', ['Pakai filter ND', 'Bawa lensa lebar']);

        expect($spot->refresh()->tips)->toBe(['Pakai filter ND', 'Bawa lensa lebar']);
    });

    it('clears the tips when updating a spot without the tips key', function () {
        $spot = ($this->createExistingSpot)();

        $this->withHeader('Authorization', 'Bearer '.$this->token)
            ->post("/api/admin/photoSpots/{$spot->id}", ($this->spotPayload)())
            ->assertOk()
            ->assertJsonPath('data.tips', []);

        expect($spot->refresh()->tips)->toBe([]);
    });

    it('rejects tips sent as a string when creating a spot', function () {
        $this->withHeader('Authorization', 'Bearer '.$this->token)
            ->post('/api/admin/photoSpots', ($this->spotPayload)(['tips' => 'Bawa tripod']))
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['tips']);

        expect(PhotoSpot::count())->toBe(0);
    });

    it('rejects tips sent as a string when updating a spot and keeps the saved tips', function () {
        $spot = ($this->createExistingSpot)();

        $this->withHeader('Authorization', 'Bearer '.$this->token)
            ->post("/api/admin/photoSpots/{$spot->id}", ($this->spotPayload)(['tips' => 'Bawa tripod']))
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['tips']);

        expect($spot->refresh()->tips)->toBe(['Bawa tripod', 'Datang sebelum senja', 'Pakai filter ND']);
    });
});
