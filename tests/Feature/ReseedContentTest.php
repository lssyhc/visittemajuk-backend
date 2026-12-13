<?php

declare(strict_types=1);

use App\Models\Destination;
use App\Models\DestinationGallery;
use App\Models\FooterSocial;
use App\Models\Review;
use App\Models\SiteSetting;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Support\Facades\DB;

const RESEED_CONTENT_SEEDED_ROW_COUNTS = [
    'destinations' => 16,
    'destination_galleries' => 38,
    'accomodations' => 7,
    'room_types' => 21,
    'culinaries' => 4,
    'specialties' => 20,
    'culinarygalleries' => 9,
    'transportations' => 3,
    'transportationsteps' => 10,
    'transportationtips' => 13,
    'photo_spots' => 3,
    'photospotgalleries' => 9,
    'additionalculinaries' => 3,
    'additionalinformations' => 5,
    'photography_tips' => 4,
    'reviews' => 14,
    'footer_socials' => 3,
    'site_settings' => 7,
];

/**
 * @return array<string, int>
 */
function reseedContentRowCounts(): array
{
    $counts = [];

    foreach (array_keys(RESEED_CONTENT_SEEDED_ROW_COUNTS) as $table) {
        $counts[$table] = DB::table($table)->count();
    }

    return $counts;
}

/**
 * @return array<string, string>
 */
function reseedContentUpdatedAt(): array
{
    $stamps = [];

    foreach (array_keys(RESEED_CONTENT_SEEDED_ROW_COUNTS) as $table) {
        foreach (DB::table($table)->get(['id', 'updated_at']) as $row) {
            $stamps["{$table}.{$row->id}"] = (string) $row->updated_at;
        }
    }

    return $stamps;
}

describe('Running the content seeders again', function () {
    beforeEach(function () {
        config(['auth.admin_seed_password' => null]);

        $this->seed(DatabaseSeeder::class);
    });

    it('seeds the same number of rows into an empty database', function () {
        expect(reseedContentRowCounts())->toBe(RESEED_CONTENT_SEEDED_ROW_COUNTS);
    });

    it('leaves every row untouched when nothing was removed', function () {
        $stamps = reseedContentUpdatedAt();

        $this->travel(5)->minutes();
        $this->seed(DatabaseSeeder::class);

        expect(reseedContentUpdatedAt())->toBe($stamps)
            ->and(reseedContentRowCounts())->toBe(RESEED_CONTENT_SEEDED_ROW_COUNTS);
    });

    it('keeps admin edits to a seeded destination and site setting', function () {
        Destination::query()->where('slug', 'pantai-temajuk')->sole()
            ->update(['description' => 'Deskripsi dari admin.']);

        $hero = SiteSetting::query()->where('key', 'home.hero')->sole();
        $hero->update(['value' => [...$hero->value, 'title' => 'Judul hero dari admin']]);

        $this->travel(5)->minutes();
        $this->seed(DatabaseSeeder::class);

        expect(Destination::query()->where('slug', 'pantai-temajuk')->value('description'))
            ->toBe('Deskripsi dari admin.')
            ->and(SiteSetting::query()->where('key', 'home.hero')->sole()->value['title'])
            ->toBe('Judul hero dari admin');
    });

    it('does not bring back seeded rows the admin deleted', function () {
        FooterSocial::query()->where('platform', 'tiktok')->sole()->delete();
        Destination::query()->where('slug', 'teluk-melano')->sole()->delete();

        $this->seed(DatabaseSeeder::class);

        expect(FooterSocial::query()->where('platform', 'tiktok')->exists())->toBeFalse()
            ->and(FooterSocial::query()->count())->toBe(2)
            ->and(Destination::query()->where('slug', 'teluk-melano')->exists())->toBeFalse()
            ->and(Destination::query()->count())->toBe(15);
    });

    it('keeps gallery images the admin added to a seeded destination', function () {
        $destination = Destination::query()->where('slug', 'pantai-temajuk')->sole();
        $uploaded = DestinationGallery::query()->create([
            'destination_id' => $destination->id,
            'image' => 'destinations/galleries/unggahan-admin.jpg',
            'sort_order' => 99,
        ]);
        $galleryCount = DestinationGallery::query()->where('destination_id', $destination->id)->count();

        $this->seed(DatabaseSeeder::class);

        expect(DestinationGallery::query()->whereKey($uploaded->id)->exists())->toBeTrue()
            ->and(DestinationGallery::query()->where('destination_id', $destination->id)->count())
            ->toBe($galleryCount);
    });

    it('keeps an admin destination whose slug the seeder used to delete', function () {
        $destination = Destination::query()->create([
            'slug' => 'kampung-nelayan-temajuk',
            'title' => 'Kampung Nelayan Temajuk',
            'description' => 'Kampung nelayan.',
            'full_description' => 'Kampung nelayan di Temajuk.',
            'category' => 'Pantai',
            'price' => 'Gratis',
            'location' => 'Temajuk',
            'open_hours' => '24 jam',
            'facilities' => [],
            'activities' => [],
            'tips' => [],
        ]);
        $review = Review::query()->create([
            'destination_id' => $destination->id,
            'name' => 'Pengunjung',
            'text' => 'Ramah dan tenang.',
            'rating' => 5,
        ]);

        $this->seed(DatabaseSeeder::class);

        expect(Destination::query()->whereKey($destination->id)->exists())->toBeTrue()
            ->and(Review::query()->whereKey($review->id)->exists())->toBeTrue();
    });

    it('recreates a missing site setting key with its default and leaves the others alone', function () {
        SiteSetting::query()->where('key', 'footer.contact')->sole()->delete();

        $hero = SiteSetting::query()->where('key', 'home.hero')->sole();
        $hero->update(['value' => [...$hero->value, 'title' => 'Judul hero dari admin']]);

        $this->seed(DatabaseSeeder::class);

        expect(SiteSetting::query()->where('key', 'footer.contact')->sole()->value)
            ->toEqual([
                'address' => 'Temajuk, Kecamatan Paloh, Kabupaten Sambas, Kalimantan Barat, Indonesia',
                'phone' => '+62 8123 4567 890',
                'email' => 'info@visittemajuk.id',
            ])
            ->and(SiteSetting::query()->where('key', 'home.hero')->sole()->value['title'])
            ->toBe('Judul hero dari admin')
            ->and(SiteSetting::query()->count())->toBe(7);
    });

    it('refills an emptied footer social list without touching other tables', function () {
        FooterSocial::query()->delete();
        Destination::query()->where('slug', 'pantai-temajuk')->sole()
            ->update(['description' => 'Deskripsi dari admin.']);
        $otherStamps = array_filter(
            reseedContentUpdatedAt(),
            fn (string $row): bool => ! str_starts_with($row, 'footer_socials.'),
            ARRAY_FILTER_USE_KEY,
        );

        $this->travel(5)->minutes();
        $this->seed(DatabaseSeeder::class);

        expect(FooterSocial::query()->orderBy('order')->pluck('platform')->all())
            ->toBe(['instagram', 'facebook', 'tiktok'])
            ->and(reseedContentRowCounts())->toBe(RESEED_CONTENT_SEEDED_ROW_COUNTS)
            ->and(reseedContentUpdatedAt())->toMatchArray($otherStamps)
            ->and(Destination::query()->where('slug', 'pantai-temajuk')->value('description'))
            ->toBe('Deskripsi dari admin.');
    });
});
