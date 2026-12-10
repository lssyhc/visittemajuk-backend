<?php

declare(strict_types=1);

use App\Models\Destination;
use App\Models\User;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Schema;

describe('DatabaseSeeder', function () {
    it('does not configure password reset brokers', function () {
        expect(config('auth.defaults.passwords'))->toBeNull()
            ->and(config('auth.passwords'))->toBe([]);
    });

    it('creates the reference admin account', function () {
        config(['auth.admin_seed_password' => null]);

        $this->seed(DatabaseSeeder::class);

        $admin = User::query()
            ->where('username', 'admin')
            ->sole();

        expect($admin->role)->toBe('admin')
            ->and($admin->password)->not->toBeEmpty()
            ->and(Hash::needsRehash($admin->password))->toBeFalse()
            ->and(Schema::hasColumn('users', 'email'))->toBeFalse()
            ->and(Schema::hasColumn('users', 'email_verified_at'))->toBeFalse();
    });

    it('keeps a changed admin password when seeding again', function () {
        config(['auth.admin_seed_password' => null]);

        $this->seed(DatabaseSeeder::class);

        User::query()->where('username', 'admin')->sole()
            ->update(['password' => Hash::make('password-baru-123')]);

        $this->seed(DatabaseSeeder::class);

        $this->postJson('/api/auth/login', ['username' => 'admin', 'password' => 'password-baru-123'])
            ->assertOk();
        $this->postJson('/api/auth/login', ['username' => 'admin', 'password' => 'temajuk2024'])
            ->assertUnauthorized();
    });

    it('creates the admin account with the configured seed password', function () {
        config(['auth.admin_seed_password' => 'rahasia-admin-1']);

        $this->seed(DatabaseSeeder::class);

        $this->postJson('/api/auth/login', ['username' => 'admin', 'password' => 'rahasia-admin-1'])
            ->assertOk();
        $this->postJson('/api/auth/login', ['username' => 'admin', 'password' => 'temajuk2024'])
            ->assertUnauthorized();
    });

    it('rejects a configured seed password shorter than 8 characters', function (string $environment) {
        $this->app['env'] = $environment;
        config(['auth.admin_seed_password' => 'pendek7']);

        expect(fn () => $this->artisan('db:seed', ['--class' => DatabaseSeeder::class, '--force' => true])->run())
            ->toThrow(RuntimeException::class, 'ADMIN_PASSWORD');

        expect(User::query()->count())->toBe(0);
    })->with(['local', 'testing', 'production']);

    it('stops before writing data when no seed password is set outside local and testing', function (?string $password) {
        $this->app['env'] = 'production';
        config(['auth.admin_seed_password' => $password]);

        expect(fn () => $this->artisan('db:seed', ['--class' => DatabaseSeeder::class, '--force' => true])->run())
            ->toThrow(RuntimeException::class, 'ADMIN_PASSWORD');

        expect(User::query()->count())->toBe(0)
            ->and(Destination::query()->count())->toBe(0);
    })->with(['null' => [null], 'empty string' => ['']]);

    it('lets the admin log in with the local fallback password after a fresh seed', function () {
        config(['auth.admin_seed_password' => null]);

        $this->seed(DatabaseSeeder::class);

        expect(User::query()->where('username', 'admin')->count())->toBe(1);

        $this->postJson('/api/auth/login', ['username' => 'admin', 'password' => 'temajuk2024'])
            ->assertOk();
    });

    it('leaves an existing admin account untouched', function (string $environment, ?string $password) {
        $this->travelTo(now()->subDay());
        $admin = User::factory()->create(['username' => 'admin', 'role' => 'editor']);
        $this->travelBack();

        $this->app['env'] = $environment;
        config(['auth.admin_seed_password' => $password]);

        $this->artisan('db:seed', ['--class' => DatabaseSeeder::class, '--force' => true])
            ->assertSuccessful();

        $fresh = $admin->fresh();

        expect($fresh->role)->toBe('editor')
            ->and($fresh->password)->toBe($admin->password)
            ->and($fresh->updated_at->equalTo($admin->updated_at))->toBeTrue();
    })->with([
        'testing with another seed password' => ['testing', 'password-lain-99'],
        'testing with a too-short seed password' => ['testing', 'pendek7'],
        'production without a seed password' => ['production', null],
    ]);

    it('documents an empty ADMIN_PASSWORD in the environment example', function () {
        expect(file_get_contents(base_path('.env.example')))->toContain("\nADMIN_PASSWORD=\n");
    });
});
