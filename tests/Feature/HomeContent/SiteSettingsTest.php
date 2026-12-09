<?php

declare(strict_types=1);

use App\Models\SiteSetting;
use App\Models\User;
use Illuminate\Foundation\Http\Middleware\ConvertEmptyStringsToNull;
use Illuminate\Foundation\Http\Middleware\TrimStrings;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Laravel\Sanctum\Sanctum;

describe('GET /api/site/settings', function () {
    it('returns settings as flat keys with decoded JSON values', function () {
        SiteSetting::query()->create([
            'key' => 'home.hero',
            'value' => ['title' => 'T', 'subtitle' => 'S'],
        ]);

        $response = $this->getJson('/api/site/settings')->assertOk();
        $payload = $response->json('data');
        expect($payload['home.hero']['title'])->toBe('T');
        expect($payload['home.hero']['subtitle'])->toBe('S');
    });

    it('returns empty object when no settings configured', function () {
        $this->getJson('/api/site/settings')
            ->assertOk()
            ->assertJsonStructure(['success', 'message', 'data']);
    });
});

describe('PUT /api/admin/site/settings', function () {
    $buttonLinkSections = [
        'hero' => ['hero'],
        'transport_cta' => ['transport_cta'],
    ];

    it('requires authentication', function () {
        $this->putJson('/api/admin/site/settings', [])
            ->assertUnauthorized();
    });

    it('updates the home.hero settings as a group', function () {
        Sanctum::actingAs(User::factory()->create(), ['api:access']);

        $this->putJson('/api/admin/site/settings', [
            'home' => [
                'hero' => [
                    'title' => 'New Hero Title',
                    'subtitle' => 'New Subtitle',
                ],
            ],
        ])
            ->assertOk();

        $row = SiteSetting::query()->where('key', 'home.hero')->first();
        expect($row->value)->toMatchArray([
            'title' => 'New Hero Title',
            'subtitle' => 'New Subtitle',
        ]);
    });

    it('updates section titles from a nested array', function () {
        Sanctum::actingAs(User::factory()->create(), ['api:access']);

        $this->putJson('/api/admin/site/settings', [
            'home' => [
                'section_titles' => [
                    'destinations' => 'Wisata Andalan',
                    'accommodations' => 'Penginapan Rekomendasi',
                ],
            ],
        ])
            ->assertOk();

        $row = SiteSetting::query()->where('key', 'home.section_titles')->first();
        expect($row->value)->toMatchArray([
            'destinations' => 'Wisata Andalan',
            'accommodations' => 'Penginapan Rekomendasi',
        ]);
    });

    it('stores uploaded hero image to disk', function () {
        Storage::fake('public');
        Sanctum::actingAs(User::factory()->create(), ['api:access']);

        $response = $this->post('/api/admin/site/settings', [
            '_method' => 'PUT',
            'home' => [
                'hero' => [
                    'title' => 'Hero with Image',
                    'image' => UploadedFile::fake()->image('hero.jpg'),
                ],
            ],
        ]);

        $response->assertOk();

        $row = SiteSetting::query()->where('key', 'home.hero')->first();
        expect($row)->not->toBeNull();
        expect($row->value)->toHaveKey('image');
        Storage::disk('public')->assertExists($row->value['image']);
    });

    it('updates features as an array', function () {
        Sanctum::actingAs(User::factory()->create(), ['api:access']);

        $this->putJson('/api/admin/site/settings', [
            'home' => [
                'features' => [
                    ['title' => 'Feature One', 'body' => 'Body one', 'icon' => 'Map'],
                    ['title' => 'Feature Two', 'body' => 'Body two', 'icon' => 'Camera'],
                ],
            ],
        ])->assertOk();

        $row = SiteSetting::query()->where('key', 'home.features')->first();
        expect($row->value)->toBeArray();
        expect($row->value[0]['title'])->toBe('Feature One');
        expect($row->value[1]['icon'])->toBe('Camera');
    });

    it('updates transport_cta as an object', function () {
        Sanctum::actingAs(User::factory()->create(), ['api:access']);

        $this->putJson('/api/admin/site/settings', [
            'home' => [
                'transport_cta' => [
                    'title' => 'Panduan Transportasi',
                    'body' => 'Info lengkap transportasi.',
                    'button_text' => 'Lihat Panduan',
                    'button_link' => '/transportasi',
                ],
            ],
        ])->assertOk();

        $row = SiteSetting::query()->where('key', 'home.transport_cta')->first();
        expect($row->value)->toMatchArray([
            'title' => 'Panduan Transportasi',
            'button_link' => '/transportasi',
        ]);
    });

    it('rejects unsafe button_link values for hero and transport_cta', function (string $section, string $invalidLink) {
        Sanctum::actingAs(User::factory()->create(), ['api:access']);

        $this->putJson('/api/admin/site/settings', [
            'home' => [
                $section => [
                    'button_link' => $invalidLink,
                ],
            ],
        ])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(["home.{$section}.button_link"]);
    })->with($buttonLinkSections)->with([
        'protocol-relative' => ['//evil.com'],
        'triple slash' => ['///evil.com'],
        'slash backslash' => ['/\\evil.com'],
        'embedded tab' => ["/\t/evil.com"],
        'embedded newline' => ["/\n/evil.com"],
        'embedded carriage return' => ["/\r/evil.com"],
        'external https url' => ['https://evil.com'],
        'javascript scheme' => ['javascript:alert(1)'],
        'bare relative path' => ['destinasi'],
    ]);

    it('rejects trailing newline in button_link when input is not trimmed', function (string $section) {
        Sanctum::actingAs(User::factory()->create(), ['api:access']);

        $this->withoutMiddleware(TrimStrings::class)
            ->putJson('/api/admin/site/settings', [
                'home' => [
                    $section => [
                        'button_link' => "/destinasi\n",
                    ],
                ],
            ])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(["home.{$section}.button_link"]);
    })->with($buttonLinkSections);

    it('trims trailing newline in button_link under default middleware without storing newline', function (string $section) {
        Sanctum::actingAs(User::factory()->create(), ['api:access']);

        $this->putJson('/api/admin/site/settings', [
            'home' => [
                $section => [
                    'button_link' => "/destinasi\n",
                ],
            ],
        ])->assertOk();

        $row = SiteSetting::query()->where('key', "home.{$section}")->first();
        expect($row)->not->toBeNull();
        expect($row->value['button_link'])->toBe('/destinasi');
    })->with($buttonLinkSections);

    it('accepts valid internal button_link values for hero and transport_cta', function (string $section, string $validLink) {
        Sanctum::actingAs(User::factory()->create(), ['api:access']);

        $this->putJson('/api/admin/site/settings', [
            'home' => [
                $section => [
                    'button_link' => $validLink,
                ],
            ],
        ])->assertOk();

        $row = SiteSetting::query()->where('key', "home.{$section}")->first();
        expect($row)->not->toBeNull();
        expect($row->value['button_link'])->toBe($validLink);
    })->with($buttonLinkSections)->with([
        'root path' => ['/'],
        'internal path' => ['/destinasi'],
        'path with query and fragment' => ['/destinasi/pantai-temajuk?tab=1#info'],
        'anchor fragment' => ['#features'],
    ]);

    it('accepts null and empty string button_link values for hero and transport_cta', function (string $section, ?string $emptyLink) {
        Sanctum::actingAs(User::factory()->create(), ['api:access']);

        $this->putJson('/api/admin/site/settings', [
            'home' => [
                $section => [
                    'button_link' => $emptyLink,
                ],
            ],
        ])->assertOk();
    })->with($buttonLinkSections)->with([
        'null' => [null],
        'empty string' => [''],
    ]);

    it('ignores unregistered keys under footer.brand and footer.contact when no settings exist', function () {
        Sanctum::actingAs(User::factory()->create(), ['api:access']);

        $this->putJson('/api/admin/site/settings', [
            'footer' => [
                'brand' => [
                    'key_bebas' => ['<script>alert(1)</script>'],
                ],
                'contact' => [
                    'ekstra' => 'nilai',
                ],
            ],
        ])->assertOk();

        expect(SiteSetting::query()->where('key', 'footer.brand')->exists())->toBeFalse();
        expect(SiteSetting::query()->where('key', 'footer.contact')->exists())->toBeFalse();

        $publicData = $this->getJson('/api/site/settings')->assertOk()->json('data');
        expect($publicData)->not->toHaveKey('footer.brand');
        expect($publicData)->not->toHaveKey('footer.contact');
    });

    it('ignores unregistered keys under footer.brand and footer.contact and preserves existing settings', function () {
        Sanctum::actingAs(User::factory()->create(), ['api:access']);

        $existingBrand = ['brand_text' => 'Visit Temajuk', 'tagline' => 'Surga Tersembunyi'];
        $existingContact = ['address' => 'Desa Temajuk', 'phone' => '08123456789', 'email' => 'info@temajuk.id'];

        SiteSetting::query()->create([
            'key' => 'footer.brand',
            'value' => $existingBrand,
        ]);
        SiteSetting::query()->create([
            'key' => 'footer.contact',
            'value' => $existingContact,
        ]);

        $this->putJson('/api/admin/site/settings', [
            'footer' => [
                'brand' => [
                    'key_bebas' => ['<script>alert(1)</script>'],
                ],
                'contact' => [
                    'ekstra' => 'nilai',
                ],
            ],
        ])->assertOk();

        $brand = SiteSetting::query()->where('key', 'footer.brand')->first();
        expect($brand?->value)->toEqual($existingBrand);

        $contact = SiteSetting::query()->where('key', 'footer.contact')->first();
        expect($contact?->value)->toEqual($existingContact);

        $publicData = $this->getJson('/api/site/settings')->assertOk()->json('data');
        expect($publicData['footer.brand'])->not->toHaveKey('key_bebas');
        expect($publicData['footer.contact'])->not->toHaveKey('ekstra');
    });

    it('saves only registered keys when footer.brand and footer.contact contain mixed keys', function () {
        Sanctum::actingAs(User::factory()->create(), ['api:access']);

        $expectedBrand = [
            'brand_text' => 'Visit Temajuk',
            'tagline' => 'Wisata Pantai Kalbar',
        ];
        $expectedContact = [
            'address' => 'Desa Temajuk, Sambas',
            'phone' => '+62 812-3456-7890',
            'email' => 'kontak@temajuk.id',
        ];

        $this->putJson('/api/admin/site/settings', [
            'footer' => [
                'brand' => [
                    ...$expectedBrand,
                    'key_bebas' => ['<script>alert(1)</script>'],
                    'ekstra_string' => 'tidak boleh tersimpan',
                ],
                'contact' => [
                    ...$expectedContact,
                    'ekstra' => 'nilai',
                    'ekstra_array' => ['<b>x</b>'],
                ],
            ],
        ])->assertOk();

        $brand = SiteSetting::query()->where('key', 'footer.brand')->first();
        expect($brand?->value)->toEqual($expectedBrand);

        $contact = SiteSetting::query()->where('key', 'footer.contact')->first();
        expect($contact?->value)->toEqual($expectedContact);

        $publicData = $this->getJson('/api/site/settings')->assertOk()->json('data');
        expect($publicData['footer.brand'])->toEqual($expectedBrand);
        expect($publicData['footer.contact'])->toEqual($expectedContact);
    });

    it('rejects invalid footer.brand and footer.contact field values with 422', function (array $footerPayload, string $errorField) {
        Sanctum::actingAs(User::factory()->create(), ['api:access']);

        $this->putJson('/api/admin/site/settings', [
            'footer' => $footerPayload,
        ])
            ->assertUnprocessable()
            ->assertJsonValidationErrors([$errorField]);

        expect(SiteSetting::query()->whereIn('key', ['footer.brand', 'footer.contact'])->exists())->toBeFalse();
    })->with([
        'brand tagline as array' => [
            ['brand' => ['tagline' => ['<script>alert(1)</script>']]],
            'footer.brand.tagline',
        ],
        'brand brand_text as array' => [
            ['brand' => ['brand_text' => ['Visit Temajuk']]],
            'footer.brand.brand_text',
        ],
        'brand tagline exceeding max length' => [
            ['brand' => ['tagline' => str_repeat('a', 513)]],
            'footer.brand.tagline',
        ],
        'brand brand_text exceeding max length' => [
            ['brand' => ['brand_text' => str_repeat('a', 256)]],
            'footer.brand.brand_text',
        ],
        'contact address as array' => [
            ['contact' => ['address' => ['Desa Temajuk']]],
            'footer.contact.address',
        ],
        'contact address exceeding max length' => [
            ['contact' => ['address' => str_repeat('a', 513)]],
            'footer.contact.address',
        ],
        'contact phone exceeding max length' => [
            ['contact' => ['phone' => str_repeat('1', 65)]],
            'footer.contact.phone',
        ],
        'contact email with invalid format' => [
            ['contact' => ['email' => 'bukan-email']],
            'footer.contact.email',
        ],
        'contact email exceeding max length' => [
            [
                'contact' => [
                    'email' => str_repeat('a', 60).'@'.str_repeat('b', 60).'.'.str_repeat('c', 60).'.'.str_repeat('d', 60).'.visittemajuk.id',
                ],
            ],
            'footer.contact.email',
        ],
    ]);

    it('strips HTML tags from footer.brand and footer.contact string fields', function () {
        Sanctum::actingAs(User::factory()->create(), ['api:access']);

        $this->putJson('/api/admin/site/settings', [
            'footer' => [
                'brand' => [
                    'brand_text' => '<b>Visit Temajuk</b>',
                    'tagline' => '<script>alert(1)</script>Surga <em>Tersembunyi</em>',
                ],
                'contact' => [
                    'address' => '<p>Desa Temajuk</p>',
                    'phone' => '<span>08123456789</span>',
                ],
            ],
        ])->assertOk();

        $brand = SiteSetting::query()->where('key', 'footer.brand')->first();
        expect($brand?->value)->toEqual([
            'brand_text' => 'Visit Temajuk',
            'tagline' => 'alert(1)Surga Tersembunyi',
        ]);

        $contact = SiteSetting::query()->where('key', 'footer.contact')->first();
        expect($contact?->value)->toEqual([
            'address' => 'Desa Temajuk',
            'phone' => '08123456789',
        ]);
    });

    it('replaces home.features completely when removing the last item', function () {
        Sanctum::actingAs(User::factory()->create(), ['api:access']);

        $initialFeatures = [
            ['title' => 'Destinasi Eksotis', 'body' => 'Body 1', 'icon' => 'Map'],
            ['title' => 'Lokasi Unik', 'body' => 'Body 2', 'icon' => 'MapPin'],
            ['title' => 'Kuliner Lezat', 'body' => 'Body 3', 'icon' => 'Utensils'],
            ['title' => 'Spot Foto Menarik', 'body' => 'Body 4', 'icon' => 'Camera'],
        ];

        SiteSetting::query()->create([
            'key' => 'home.features',
            'value' => $initialFeatures,
        ]);

        $remaining = array_slice($initialFeatures, 0, 3);

        $this->putJson('/api/admin/site/settings', [
            'home' => [
                'features' => $remaining,
            ],
        ])->assertOk();

        $row = SiteSetting::query()->where('key', 'home.features')->first();
        expect($row?->value)->toEqual($remaining);
        expect(array_is_list($row?->value ?? []))->toBeTrue();

        $publicData = $this->getJson('/api/site/settings')->assertOk()->json('data');
        expect($publicData['home.features'])->toEqual($remaining);
    });

    it('replaces home.features without duplicating the last item when removing a middle item and sanitizes strings', function () {
        Sanctum::actingAs(User::factory()->create(), ['api:access']);

        $initialFeatures = [
            ['title' => 'Destinasi Eksotis', 'body' => 'Body 1', 'icon' => 'Map'],
            ['title' => 'Lokasi Unik', 'body' => 'Body 2', 'icon' => 'MapPin'],
            ['title' => 'Kuliner Lezat', 'body' => 'Body 3', 'icon' => 'Utensils'],
            ['title' => 'Spot Foto Menarik', 'body' => 'Body 4', 'icon' => 'Camera'],
        ];

        SiteSetting::query()->create([
            'key' => 'home.features',
            'value' => $initialFeatures,
        ]);

        $this->putJson('/api/admin/site/settings', [
            'home' => [
                'features' => [
                    ['title' => '<b>Destinasi Eksotis</b>', 'body' => 'Body 1', 'icon' => 'Map'],
                    ['title' => 'Kuliner Lezat', 'body' => '<p>Body 3</p>', 'icon' => 'Utensils'],
                    ['title' => 'Spot Foto Menarik', 'body' => 'Body 4', 'icon' => 'Camera'],
                ],
            ],
        ])->assertOk();

        $expected = [
            ['title' => 'Destinasi Eksotis', 'body' => 'Body 1', 'icon' => 'Map'],
            ['title' => 'Kuliner Lezat', 'body' => 'Body 3', 'icon' => 'Utensils'],
            ['title' => 'Spot Foto Menarik', 'body' => 'Body 4', 'icon' => 'Camera'],
        ];

        $row = SiteSetting::query()->where('key', 'home.features')->first();
        expect($row?->value)->toEqual($expected);
        expect(array_is_list($row?->value ?? []))->toBeTrue();

        $publicData = $this->getJson('/api/site/settings')->assertOk()->json('data');
        expect($publicData['home.features'])->toEqual($expected);
    });

    it('re-indexes sparse home.features keys sequentially', function () {
        Sanctum::actingAs(User::factory()->create(), ['api:access']);

        $this->putJson('/api/admin/site/settings', [
            'home' => [
                'features' => [
                    0 => ['title' => 'Feature A', 'body' => 'Body A', 'icon' => 'Map'],
                    2 => ['title' => 'Feature C', 'body' => 'Body C', 'icon' => 'Camera'],
                ],
            ],
        ])->assertOk();

        $expected = [
            ['title' => 'Feature A', 'body' => 'Body A', 'icon' => 'Map'],
            ['title' => 'Feature C', 'body' => 'Body C', 'icon' => 'Camera'],
        ];

        $row = SiteSetting::query()->where('key', 'home.features')->first();
        expect($row?->value)->toEqual($expected);
        expect(array_is_list($row?->value ?? []))->toBeTrue();
    });

    it('clears home.features to an empty array via JSON empty array or null', function (?array $featuresPayload) {
        Sanctum::actingAs(User::factory()->create(), ['api:access']);

        SiteSetting::query()->create([
            'key' => 'home.features',
            'value' => [
                ['title' => 'Destinasi Eksotis', 'body' => 'Body 1', 'icon' => 'Map'],
            ],
        ]);

        $this->putJson('/api/admin/site/settings', [
            'home' => [
                'features' => $featuresPayload,
            ],
        ])->assertOk();

        $row = SiteSetting::query()->where('key', 'home.features')->first();
        expect($row?->value)->toBe([]);

        $publicData = $this->getJson('/api/site/settings')->assertOk()->json('data');
        expect($publicData['home.features'])->toBe([]);
    })->with([
        'empty array' => [[]],
        'explicit null' => [null],
    ]);

    it('clears home.features to an empty array via multipart empty string signal', function () {
        Sanctum::actingAs(User::factory()->create(), ['api:access']);

        SiteSetting::query()->create([
            'key' => 'home.features',
            'value' => [
                ['title' => 'Destinasi Eksotis', 'body' => 'Body 1', 'icon' => 'Map'],
            ],
        ]);

        $this->post('/api/admin/site/settings', [
            '_method' => 'PUT',
            'home' => [
                'features' => '',
            ],
        ])->assertOk();

        $row = SiteSetting::query()->where('key', 'home.features')->first();
        expect($row?->value)->toBe([]);
    });

    it('clears home.features via empty string even without ConvertEmptyStringsToNull middleware', function () {
        Sanctum::actingAs(User::factory()->create(), ['api:access']);

        SiteSetting::query()->create([
            'key' => 'home.features',
            'value' => [
                ['title' => 'Destinasi Eksotis', 'body' => 'Body 1', 'icon' => 'Map'],
            ],
        ]);

        $this->withoutMiddleware(ConvertEmptyStringsToNull::class)
            ->post('/api/admin/site/settings', [
                '_method' => 'PUT',
                'home' => [
                    'features' => '',
                ],
            ])->assertOk();

        $row = SiteSetting::query()->where('key', 'home.features')->first();
        expect($row?->value)->toBe([]);
    });

    it('clears home.features and stores uploaded hero image in the same multipart request', function () {
        Storage::fake('public');
        Sanctum::actingAs(User::factory()->create(), ['api:access']);

        SiteSetting::query()->create([
            'key' => 'home.features',
            'value' => [
                ['title' => 'Destinasi Eksotis', 'body' => 'Body 1', 'icon' => 'Map'],
            ],
        ]);

        $this->post('/api/admin/site/settings', [
            '_method' => 'PUT',
            'home' => [
                'features' => '',
                'hero' => [
                    'title' => 'Updated Hero Title',
                    'image' => UploadedFile::fake()->image('hero-new.jpg'),
                ],
            ],
        ])->assertOk();

        $featuresRow = SiteSetting::query()->where('key', 'home.features')->first();
        expect($featuresRow?->value)->toBe([]);

        $heroRow = SiteSetting::query()->where('key', 'home.hero')->first();
        expect($heroRow)->not->toBeNull();
        expect($heroRow->value['title'])->toBe('Updated Hero Title');
        expect($heroRow->value)->toHaveKey('image');
        Storage::disk('public')->assertExists($heroRow->value['image']);
    });

    it('clears home.features and stores uploaded image when no text field is sent in that image group', function (string $group) {
        Storage::fake('public');
        Sanctum::actingAs(User::factory()->create(), ['api:access']);

        SiteSetting::query()->create([
            'key' => 'home.features',
            'value' => [
                ['title' => 'Destinasi Eksotis', 'body' => 'Body 1', 'icon' => 'Map'],
            ],
        ]);

        $this->post('/api/admin/site/settings', [
            '_method' => 'PUT',
            'home' => [
                'features' => '',
                $group => [
                    'image' => UploadedFile::fake()->image("{$group}.jpg"),
                ],
            ],
        ])->assertOk();

        $featuresRow = SiteSetting::query()->where('key', 'home.features')->first();
        expect($featuresRow?->value)->toBe([]);

        $groupRow = SiteSetting::query()->where('key', "home.{$group}")->first();
        expect($groupRow)->not->toBeNull();
        expect($groupRow->value)->toHaveKey('image');
        Storage::disk('public')->assertExists($groupRow->value['image']);
    })->with([
        'hero' => ['hero'],
        'intro' => ['intro'],
        'transport_cta' => ['transport_cta'],
    ]);

    it('preserves existing home.features on partial updates that omit home.features', function (array $payload) {
        Sanctum::actingAs(User::factory()->create(), ['api:access']);

        $existingFeatures = [
            ['title' => 'Destinasi Eksotis', 'body' => 'Body 1', 'icon' => 'Map'],
            ['title' => 'Lokasi Unik', 'body' => 'Body 2', 'icon' => 'MapPin'],
        ];

        SiteSetting::query()->create([
            'key' => 'home.features',
            'value' => $existingFeatures,
        ]);

        $this->putJson('/api/admin/site/settings', $payload)->assertOk();

        $row = SiteSetting::query()->where('key', 'home.features')->first();
        expect($row?->value)->toEqual($existingFeatures);
    })->with([
        'home.hero partial update' => [['home' => ['hero' => ['title' => 'Hero Only']]]],
        'footer.contact partial update' => [['footer' => ['contact' => ['phone' => '08123456789']]]],
    ]);

    it('rejects non-empty non-array values for home.features with 422', function (mixed $invalidFeatures) {
        Sanctum::actingAs(User::factory()->create(), ['api:access']);

        $this->putJson('/api/admin/site/settings', [
            'home' => [
                'features' => $invalidFeatures,
            ],
        ])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['home.features']);
    })->with([
        'non-empty string' => ['invalid'],
        'zero string' => ['0'],
        'integer' => [123],
        'boolean false' => [false],
    ]);
});
