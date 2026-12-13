<?php

declare(strict_types=1);

namespace App\Providers;

use App\Models\User;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\ServiceProvider;
use Illuminate\Support\Str;
use Symfony\Component\HttpFoundation\Response;

final class AppServiceProvider extends ServiceProvider
{
    /**
     * Register any application services.
     */
    public function register(): void
    {
        // Laravel merges default auth password brokers into published config; this API intentionally has none.
        config([
            'auth.defaults.passwords' => null,
            'auth.passwords' => [],
        ]);
    }

    /**
     * Bootstrap any application services.
     */
    public function boot(): void
    {
        $this->configureModels();
        $this->configureCommands();
        $this->configureRateLimiting();
        $this->configureGates();
    }

    private function configureGates(): void
    {
        Gate::define('access-admin', static fn (User $user): bool => $user->isAdmin());
    }

    private function configureModels(): void
    {
        Model::shouldBeStrict(! $this->app->isProduction());
    }

    private function configureCommands(): void
    {
        DB::prohibitDestructiveCommands($this->app->isProduction());
    }

    private function configureRateLimiting(): void
    {
        RateLimiter::for('api', function (Request $request): Limit {
            return Limit::perMinute(60)->by($request->user()?->id ?: $request->ip());
        });

        RateLimiter::for('login', function (Request $request): array {
            $ip = (string) $request->ip();
            $username = $request->input('username');

            if (! is_string($username) || $username === '') {
                return [Limit::perMinute(5)->by('ip:'.$ip)];
            }

            // Same lookup as LoginController, so every variant the column collation matches shares one bucket.
            $userId = User::query()->where('username', $username)->value('id');
            $identity = $userId !== null
                ? 'user:'.$userId
                : 'name:'.Str::transliterate(Str::lower($username));

            return [
                Limit::perMinute(5)->by('identity-ip:'.$identity.'|'.$ip),
                Limit::perMinute(10)->by('identity:'.$identity),
            ];
        });

        // Only saved reviews count, so failed validation never locks a visitor out. The hit lands after
        // the response, so truly parallel valid posts can pass 3; throttle:api still caps them at 60/min.
        RateLimiter::for('reviews', function (Request $request): Limit {
            return Limit::perMinute(3)
                ->by($request->ip())
                ->after(static fn (Response $response): bool => $response->isSuccessful());
        });
    }
}
