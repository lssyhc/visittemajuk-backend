<?php

declare(strict_types=1);

namespace Database\Seeders;

use App\Models\FooterSocial;
use Database\Seeders\Concerns\SeedsEmptyTable;
use Illuminate\Database\Seeder;

final class FooterSocialSeeder extends Seeder
{
    use SeedsEmptyTable;

    public function run(): void
    {
        $socials = [
            ['platform' => 'instagram', 'label' => 'Instagram', 'url' => 'https://instagram.com/visittemajuk', 'order' => 1],
            ['platform' => 'facebook', 'label' => 'Facebook', 'url' => 'https://facebook.com/visittemajuk', 'order' => 2],
            ['platform' => 'tiktok', 'label' => 'TikTok', 'url' => 'https://tiktok.com/@visittemajuk', 'order' => 3],
        ];

        $this->seedWhenEmpty(FooterSocial::class, function () use ($socials): void {
            foreach ($socials as $social) {
                FooterSocial::query()->create($social);
            }
        });
    }
}
