<?php

declare(strict_types=1);

use Database\Seeders\DatabaseSeeder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

const SEEDED_EXTERNAL_LINKS_REMOVED_PEXELS_PHOTO_IDS = ['1470510', '2471970'];

const SEEDED_EXTERNAL_LINKS_FICTIONAL_ACCOMODATION_SLUGS = [
    'temajuk-paradise-resort',
    'bungalow-mangrove-temajuk',
    'villa-cakrawala-temajuk',
    'bungalow-sunrise-paloh',
];

describe('Seeded external links', function () {
    beforeEach(function () {
        config(['auth.admin_seed_password' => null]);

        $this->seed(DatabaseSeeder::class);
    });

    it('uses a reachable Pexels photo for the young coconut drink', function () {
        $image = DB::table('additionalculinaries')
            ->where('title', 'Minuman Segar Kelapa Muda Temajuk')
            ->value('image');

        expect($image)->toBe('https://images.pexels.com/photos/12548555/pexels-photo-12548555.jpeg?auto=compress&cs=tinysrgb&w=1260&h=750&dpr=1');
    });

    it('seeds the border monument gallery in order', function () {
        $destinationId = DB::table('destinations')->where('slug', 'tugu-perbatasan')->value('id');

        $images = DB::table('destination_galleries')
            ->where('destination_id', $destinationId)
            ->orderBy('sort_order')
            ->pluck('image', 'sort_order')
            ->all();

        expect($images)->toBe([
            1 => 'https://images.pexels.com/photos/2559941/pexels-photo-2559941.jpeg?auto=compress&cs=tinysrgb&w=1260&h=750&dpr=1',
            2 => 'https://images.pexels.com/photos/18525510/pexels-photo-18525510.jpeg?auto=compress&cs=tinysrgb&w=1260&h=750&dpr=1',
            3 => 'https://images.pexels.com/photos/1576937/pexels-photo-1576937.jpeg?auto=compress&cs=tinysrgb&w=1260&h=750&dpr=1',
        ]);
    });

    it('seeds no image that points to a removed Pexels photo', function () {
        $tablesWithImages = array_filter(
            Schema::getTableListing(schemaQualified: false),
            fn (string $table): bool => Schema::hasColumn($table, 'image'),
        );

        expect($tablesWithImages)->toContain('additionalculinaries', 'destination_galleries');

        foreach ($tablesWithImages as $table) {
            $deadImages = DB::table($table)
                ->where(function ($query) {
                    foreach (SEEDED_EXTERNAL_LINKS_REMOVED_PEXELS_PHOTO_IDS as $photoId) {
                        $query->orWhere('image', 'like', "%photos/{$photoId}/%");
                    }
                })
                ->count();

            expect($deadImages)->toBe(0, "{$table} still seeds a removed Pexels photo");
        }
    });

    it('seeds no website for the fictional accomodations', function () {
        $siteUrls = DB::table('accomodations')
            ->whereIn('slug', SEEDED_EXTERNAL_LINKS_FICTIONAL_ACCOMODATION_SLUGS)
            ->pluck('site_url', 'slug');

        expect($siteUrls)->toHaveCount(4)
            ->and($siteUrls->filter()->all())->toBe([]);

        $this->getJson('/api/accomodations/bungalow-sunrise-paloh')
            ->assertOk()
            ->assertJsonPath('data.siteUrl', null);
    });
});
