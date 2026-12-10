<?php

declare(strict_types=1);

use App\Models\FooterSocial;
use App\Models\User;
use Laravel\Sanctum\Sanctum;

describe('GET /api/footer/socials', function () {
    it('returns all socials ordered for public endpoint', function () {
        FooterSocial::query()->create([
            'platform' => 'instagram', 'url' => 'https://instagram.com/a', 'order' => 2,
        ]);
        FooterSocial::query()->create([
            'platform' => 'facebook', 'url' => 'https://facebook.com/b', 'order' => 1,
        ]);

        $this->getJson('/api/footer/socials')
            ->assertOk()
            ->assertJsonCount(2, 'data')
            ->assertJsonPath('data.0.platform', 'facebook'); // order=1 first
    });
});

describe('FooterSocial admin CRUD', function () {
    it('admin can create social', function () {
        Sanctum::actingAs(User::factory()->create(), ['api:access']);

        $this->postJson('/api/admin/footer/socials', [
            'platform' => 'instagram',
            'url' => 'https://instagram.com/visit',
            'order' => 1,
        ])
            ->assertCreated()
            ->assertJsonPath('data.platform', 'instagram');

        $this->assertDatabaseHas('footer_socials', ['platform' => 'instagram']);
    });

    it('admin can update social', function () {
        Sanctum::actingAs(User::factory()->create(), ['api:access']);
        $social = FooterSocial::query()->create([
            'platform' => 'facebook', 'url' => 'https://facebook.com/x', 'order' => 1,
        ]);

        $this->putJson("/api/admin/footer/socials/{$social->id}", [
            'platform' => 'tiktok',
            'url' => 'https://tiktok.com/x',
        ])
            ->assertOk()
            ->assertJsonPath('data.platform', 'tiktok');
    });

    it('admin can delete social', function () {
        Sanctum::actingAs(User::factory()->create(), ['api:access']);
        $social = FooterSocial::query()->create([
            'platform' => 'twitter', 'url' => 'https://twitter.com/x', 'order' => 1,
        ]);

        $this->deleteJson("/api/admin/footer/socials/{$social->id}")
            ->assertOk();
        $this->assertDatabaseMissing('footer_socials', ['id' => $social->id]);
    });

    it('rejects invalid platform value', function () {
        Sanctum::actingAs(User::factory()->create(), ['api:access']);

        $this->postJson('/api/admin/footer/socials', [
            'platform' => 'invalid-platform',
            'url' => 'https://example.com',
        ])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['platform']);
    });
});

describe('PUT /api/admin/footer/socials/{social} order handling', function () {
    beforeEach(function () {
        Sanctum::actingAs(User::factory()->create(), ['api:access']);
        $this->social = FooterSocial::query()->create([
            'platform' => 'instagram',
            'label' => 'Instagram',
            'url' => 'https://instagram.com/visit',
            'order' => 5,
        ]);
    });

    it('normalizes json order null to zero', function () {
        $this->putJson("/api/admin/footer/socials/{$this->social->id}", ['order' => null])
            ->assertOk()
            ->assertJsonPath('data.order', 0);

        expect($this->social->refresh()->order)->toBe(0);
    });

    it('normalizes multipart order empty string to zero', function () {
        $this->post("/api/admin/footer/socials/{$this->social->id}", [
            '_method' => 'PUT',
            'order' => '',
        ])->assertOk();

        expect($this->social->refresh()->order)->toBe(0);
    });

    it('normalizes whitespace-only order to zero', function () {
        $this->putJson("/api/admin/footer/socials/{$this->social->id}", ['order' => '   '])
            ->assertOk();

        expect($this->social->refresh()->order)->toBe(0);
    });

    it('casts multipart numeric order string to int', function () {
        $this->post("/api/admin/footer/socials/{$this->social->id}", [
            '_method' => 'PUT',
            'order' => '3',
        ])->assertOk();

        expect($this->social->refresh()->order)->toBe(3);
    });

    it('keeps existing order when order key is omitted', function () {
        $this->putJson("/api/admin/footer/socials/{$this->social->id}", ['platform' => 'tiktok'])
            ->assertOk();

        $social = $this->social->refresh();
        expect($social->order)->toBe(5)
            ->and($social->platform)->toBe('tiktok');
    });

    it('clears label when label null is sent', function () {
        $this->putJson("/api/admin/footer/socials/{$this->social->id}", ['label' => null])
            ->assertOk();

        $social = $this->social->refresh();
        expect($social->label)->toBeNull()
            ->and($social->order)->toBe(5);
    });

    it('rejects invalid order values', function (mixed $order) {
        $this->putJson("/api/admin/footer/socials/{$this->social->id}", ['order' => $order])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['order']);

        expect($this->social->refresh()->order)->toBe(5);
    })->with([-1, 'abc', 1.5]);
});

describe('FooterSocial url protocol validation', function () {
    $invalidUrls = [
        'smb' => 'smb://attacker.example/share',
        'file' => 'file:///etc/passwd',
        'ftp' => 'ftp://example.com/a',
        'javascript' => 'javascript:alert(1)',
        'data' => 'data:text/html,<h1>x</h1>',
        'mailto' => 'mailto:test@example.com',
        'protocol-relative' => '//evil.com',
        'relative path' => '/destinasi',
        'missing slashes' => 'http:example.com',
    ];

    $validUrls = [
        'http' => 'http://example.com/visittemajuk',
        'https' => 'https://instagram.com/visittemajuk',
        'uppercase scheme' => 'HTTPS://instagram.com/visittemajuk',
    ];

    beforeEach(function () {
        Sanctum::actingAs(User::factory()->create(), ['api:access']);
    });

    it('rejects non-http(s) url on create', function (string $url) {
        $this->postJson('/api/admin/footer/socials', [
            'platform' => 'other',
            'url' => $url,
        ])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['url'])
            ->assertJsonPath('errors.url.0', 'URL harus menggunakan protokol http:// atau https:// yang valid.');

        $this->assertDatabaseCount('footer_socials', 0);
    })->with($invalidUrls);

    it('rejects non-http(s) url on update', function (string $url) {
        $social = FooterSocial::query()->create([
            'platform' => 'instagram', 'url' => 'https://instagram.com/visit', 'order' => 1,
        ]);

        $this->putJson("/api/admin/footer/socials/{$social->id}", ['url' => $url])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['url'])
            ->assertJsonPath('errors.url.0', 'URL harus menggunakan protokol http:// atau https:// yang valid.');

        expect($social->refresh()->url)->toBe('https://instagram.com/visit');
    })->with($invalidUrls);

    it('accepts http(s) url on create', function (string $url) {
        $this->postJson('/api/admin/footer/socials', [
            'platform' => 'instagram',
            'url' => $url,
        ])
            ->assertCreated()
            ->assertJsonPath('data.url', $url);
    })->with($validUrls);

    it('accepts http(s) url on update', function (string $url) {
        $social = FooterSocial::query()->create([
            'platform' => 'instagram', 'url' => 'https://instagram.com/visit', 'order' => 1,
        ]);

        $this->putJson("/api/admin/footer/socials/{$social->id}", ['url' => $url])
            ->assertOk()
            ->assertJsonPath('data.url', $url);

        expect($social->refresh()->url)->toBe($url);
    })->with($validUrls);
});
