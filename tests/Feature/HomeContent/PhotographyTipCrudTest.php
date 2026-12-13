<?php

declare(strict_types=1);

use App\Models\PhotographyTip;
use App\Models\User;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Laravel\Sanctum\Sanctum;

describe('GET /api/photography-tips', function () {
    it('returns all tips ordered for public endpoint', function () {
        PhotographyTip::query()->create([
            'title' => 'Golden Hour', 'description' => 'Shoot during golden hour.', 'order' => 2,
        ]);
        PhotographyTip::query()->create([
            'title' => 'Rule of Thirds', 'description' => 'Use the rule of thirds.', 'order' => 1,
        ]);

        $this->getJson('/api/photography-tips')
            ->assertOk()
            ->assertJsonCount(2, 'data')
            ->assertJsonPath('data.0.title', 'Rule of Thirds')
            ->assertJsonPath('data.1.title', 'Golden Hour');
    });

    it('returns empty array when no tips exist', function () {
        $this->getJson('/api/photography-tips')
            ->assertOk()
            ->assertJsonCount(0, 'data');
    });
});

describe('PhotographyTip admin CRUD', function () {
    it('admin can list tips', function () {
        Sanctum::actingAs(User::factory()->create(), ['api:access']);

        PhotographyTip::query()->create([
            'title' => 'Tip A', 'description' => 'Desc A', 'order' => 1,
        ]);

        $this->getJson('/api/admin/photography-tips')
            ->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.title', 'Tip A');
    });

    it('admin can create tip', function () {
        Sanctum::actingAs(User::factory()->create(), ['api:access']);

        $this->postJson('/api/admin/photography-tips', [
            'title' => 'Composition',
            'description' => 'Learn about composition techniques.',
            'order' => 1,
        ])
            ->assertCreated()
            ->assertJsonPath('success', true)
            ->assertJsonPath('message', 'Tips fotografi berhasil dibuat.')
            ->assertJsonPath('data.title', 'Composition');

        $this->assertDatabaseHas('photography_tips', ['title' => 'Composition']);
    });

    it('admin can create tip with image', function () {
        Storage::fake('public');
        Sanctum::actingAs(User::factory()->create(), ['api:access']);

        $response = $this->post('/api/admin/photography-tips', [
            'title' => 'With Image',
            'description' => 'Tip with an image.',
            'image' => UploadedFile::fake()->image('tip.jpg'),
        ]);

        $response->assertCreated();
        Storage::disk('public')->assertExists($response->json('data.image'));
    });

    it('admin can update tip', function () {
        Sanctum::actingAs(User::factory()->create(), ['api:access']);
        $tip = PhotographyTip::query()->create([
            'title' => 'Old Title', 'description' => 'Old desc.', 'order' => 1,
        ]);

        $this->putJson("/api/admin/photography-tips/{$tip->id}", [
            'title' => 'New Title',
            'description' => 'New description.',
        ])
            ->assertOk()
            ->assertJsonPath('data.title', 'New Title');
    });

    it('admin can delete tip and cleanup image', function () {
        Storage::fake('public');
        Sanctum::actingAs(User::factory()->create(), ['api:access']);

        $tip = PhotographyTip::query()->create([
            'title' => 'To Delete', 'description' => 'Will be deleted.', 'order' => 1,
        ]);
        Storage::disk('public')->put('photography-tips/test.jpg', 'content');
        $tip->update(['image' => 'photography-tips/test.jpg']);

        $this->deleteJson("/api/admin/photography-tips/{$tip->id}")
            ->assertOk()
            ->assertJsonPath('message', 'Tips fotografi berhasil dihapus.');

        $this->assertDatabaseMissing('photography_tips', ['id' => $tip->id]);
        Storage::disk('public')->assertMissing('photography-tips/test.jpg');
    });

    it('rejects invalid image format', function () {
        Storage::fake('public');
        Sanctum::actingAs(User::factory()->create(), ['api:access']);

        $this->post('/api/admin/photography-tips', [
            'title' => 'Bad Image',
            'description' => 'Has a PNG image.',
            'image' => UploadedFile::fake()->create('bad.png', 100, 'image/png'),
        ])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['image']);
    });

    it('rejects oversized image', function () {
        Storage::fake('public');
        Sanctum::actingAs(User::factory()->create(), ['api:access']);

        $this->post('/api/admin/photography-tips', [
            'title' => 'Large Image',
            'description' => 'Image too large.',
            'image' => UploadedFile::fake()->image('big.jpg')->size(1025),
        ])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['image']);
    });

    it('requires authentication', function () {
        $this->postJson('/api/admin/photography-tips', [
            'title' => 'No Auth', 'description' => 'Should fail.',
        ])
            ->assertUnauthorized();
    });
});

describe('PUT /api/admin/photography-tips/{tip} order and image handling', function () {
    beforeEach(function () {
        Storage::fake('public');
        Sanctum::actingAs(User::factory()->create(), ['api:access']);
        Storage::disk('public')->put('photography-tips/old.jpg', 'old-content');
        $this->tip = PhotographyTip::query()->create([
            'title' => 'Golden Hour',
            'description' => 'Shoot during golden hour.',
            'image' => 'photography-tips/old.jpg',
            'order' => 4,
        ]);
    });

    it('normalizes json order null to zero', function () {
        $this->putJson("/api/admin/photography-tips/{$this->tip->id}", ['order' => null])
            ->assertOk()
            ->assertJsonPath('data.order', 0);

        expect($this->tip->refresh()->order)->toBe(0);
    });

    it('normalizes multipart order empty string to zero', function () {
        $this->post("/api/admin/photography-tips/{$this->tip->id}", [
            '_method' => 'PUT',
            'order' => '',
        ])->assertOk();

        expect($this->tip->refresh()->order)->toBe(0);
    });

    it('normalizes whitespace-only order to zero', function () {
        $this->putJson("/api/admin/photography-tips/{$this->tip->id}", ['order' => '   '])
            ->assertOk();

        expect($this->tip->refresh()->order)->toBe(0);
    });

    it('keeps existing order and image when keys are omitted', function () {
        $this->post("/api/admin/photography-tips/{$this->tip->id}", [
            '_method' => 'PUT',
            'title' => 'Blue Hour',
        ])->assertOk();

        $tip = $this->tip->refresh();
        expect($tip->title)->toBe('Blue Hour')
            ->and($tip->order)->toBe(4)
            ->and($tip->image)->toBe('photography-tips/old.jpg');
        Storage::disk('public')->assertExists('photography-tips/old.jpg');
    });

    it('clears image and deletes old file on json image null', function () {
        $this->putJson("/api/admin/photography-tips/{$this->tip->id}", ['image' => null])
            ->assertOk()
            ->assertJsonPath('data.image', null);

        expect($this->tip->refresh()->image)->toBeNull();
        Storage::disk('public')->assertMissing('photography-tips/old.jpg');
    });

    it('clears image and deletes old file on multipart image empty string', function () {
        $this->post("/api/admin/photography-tips/{$this->tip->id}", [
            '_method' => 'PUT',
            'image' => '',
        ])->assertOk();

        expect($this->tip->refresh()->image)->toBeNull();
        Storage::disk('public')->assertMissing('photography-tips/old.jpg');
    });

    it('clears external image url without touching storage', function () {
        Storage::disk('public')->put('other/keep.jpg', 'keep');
        $this->tip->update(['image' => 'https://cdn.example.com/tip.jpg']);

        $this->putJson("/api/admin/photography-tips/{$this->tip->id}", ['image' => null])
            ->assertOk();

        expect($this->tip->refresh()->image)->toBeNull();
        Storage::disk('public')->assertExists('photography-tips/old.jpg');
        Storage::disk('public')->assertExists('other/keep.jpg');
    });

    it('replaces image file and deletes old file', function (string $filename) {
        $this->post("/api/admin/photography-tips/{$this->tip->id}", [
            '_method' => 'PUT',
            'image' => UploadedFile::fake()->image($filename),
        ])->assertOk();

        $newPath = $this->tip->refresh()->image;
        expect($newPath)->not->toBe('photography-tips/old.jpg')
            ->and($newPath)->toStartWith('photography-tips/');
        Storage::disk('public')->assertExists($newPath);
        Storage::disk('public')->assertMissing('photography-tips/old.jpg');
    })->with(['new.jpg', 'new.jpeg', 'new.webp']);

    it('rejects invalid order values', function (mixed $order) {
        $this->putJson("/api/admin/photography-tips/{$this->tip->id}", ['order' => $order])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['order']);

        expect($this->tip->refresh()->order)->toBe(4);
    })->with([-1, 'abc', 1.5]);

    it('rejects invalid image values and keeps old file', function (mixed $image) {
        $this->post("/api/admin/photography-tips/{$this->tip->id}", [
            '_method' => 'PUT',
            'image' => $image,
        ])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['image']);

        expect($this->tip->refresh()->image)->toBe('photography-tips/old.jpg');
        Storage::disk('public')->assertExists('photography-tips/old.jpg');
    })->with([
        'png' => fn () => UploadedFile::fake()->create('bad.png', 100, 'image/png'),
        'oversized' => fn () => UploadedFile::fake()->image('big.jpg')->size(1025),
        'arbitrary path' => fn () => 'photography-tips/other.jpg',
    ]);
});
