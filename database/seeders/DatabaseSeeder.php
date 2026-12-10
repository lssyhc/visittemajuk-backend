<?php

declare(strict_types=1);

namespace Database\Seeders;

use App\Models\User;
use Illuminate\Database\Console\Seeds\WithoutModelEvents;
use Illuminate\Database\Seeder;
use RuntimeException;

final class DatabaseSeeder extends Seeder
{
    use WithoutModelEvents;

    private const int MIN_ADMIN_PASSWORD_LENGTH = 8;

    private const string LOCAL_FALLBACK_ADMIN_PASSWORD = 'temajuk2024';

    /**
     * Seed the application's database.
     */
    public function run(): void
    {
        User::query()->firstOrCreate(
            ['username' => 'admin'],
            fn (): array => [
                'role' => 'admin',
                'password' => $this->adminSeedPassword(),
            ],
        );

        $this->call(DestinationSeeder::class);
        $this->call(AccomodationSeeder::class);
        $this->call(CulinarySeeder::class);
        $this->call(TransportationSeeder::class);
        $this->call(AdditionalCulinarySeeder::class);
        $this->call(AdditionalInformationSeeder::class);
        $this->call(PhotoSpotSeeder::class);
        $this->call(PhotographyTipSeeder::class);
        $this->call(ReviewSeeder::class);
        $this->call(SiteSettingsSeeder::class);
        $this->call(FooterSocialSeeder::class);
    }

    /**
     * Resolve the initial password for a new admin account. The model's
     * "hashed" cast hashes the plaintext value on save.
     */
    private function adminSeedPassword(): string
    {
        $password = config('auth.admin_seed_password');

        if (is_string($password) && $password !== '') {
            if (mb_strlen($password) < self::MIN_ADMIN_PASSWORD_LENGTH) {
                throw new RuntimeException(sprintf(
                    'ADMIN_PASSWORD minimal %d karakter.',
                    self::MIN_ADMIN_PASSWORD_LENGTH,
                ));
            }

            return $password;
        }

        if (! app()->environment('local', 'testing')) {
            throw new RuntimeException(sprintf(
                'Akun admin belum ada. Isi ADMIN_PASSWORD (minimal %d karakter) sebelum menjalankan seeder di environment ini.',
                self::MIN_ADMIN_PASSWORD_LENGTH,
            ));
        }

        return self::LOCAL_FALLBACK_ADMIN_PASSWORD;
    }
}
