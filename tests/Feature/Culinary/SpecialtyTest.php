<?php

declare(strict_types=1);

use App\Models\Culinary;
use App\Models\Specialty;
use App\Models\User;

beforeEach(function () {
    $token = User::factory()->create()->createToken('api-token', ['api:access']);
    $this->withToken($token->plainTextToken);
});

it('rejects a missing culinary when creating a specialty', function () {
    $this->postJson('/api/specialties', [
        'menu' => 'Sate',
        'order' => 1,
        'culinary_id' => 99999,
    ])->assertUnprocessable()
        ->assertJsonPath('errors.culinary_id.0', 'Kuliner yang dipilih tidak valid.');

    $this->assertDatabaseCount('specialties', 0);
});

it('keeps a specialty unchanged when the new culinary does not exist', function () {
    $culinary = Culinary::query()->create([
        'slug' => 'test-restaurant',
        'title' => 'Test Restaurant',
        'description' => 'Restaurant description.',
        'full_description' => 'Full restaurant description.',
        'image' => 'culinaries/restaurant.jpg',
        'category' => 'Seafood',
        'price' => 50000,
        'location' => 'Temajuk',
        'open_hours' => '09:00-17:00',
        'contact' => '08123456789',
    ]);
    $original = [
        'menu' => 'Ikan Bakar',
        'order' => 2,
        'culinary_id' => $culinary->id,
    ];
    $specialty = Specialty::query()->create($original);

    $this->putJson('/api/specialties/'.$specialty->id, [
        'menu' => 'Sate',
        'order' => 1,
        'culinary_id' => 99999,
    ])->assertUnprocessable()
        ->assertJsonPath('errors.culinary_id.0', 'Kuliner yang dipilih tidak valid.');

    $this->assertDatabaseHas('specialties', ['id' => $specialty->id] + $original);
});
