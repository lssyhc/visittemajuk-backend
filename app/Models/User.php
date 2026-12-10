<?php

declare(strict_types=1);

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;
use Laravel\Sanctum\HasApiTokens;
use Laravel\Sanctum\NewAccessToken;

final class User extends Authenticatable
{
    public const string ROLE_ADMIN = 'admin';

    public const string API_TOKEN_NAME = 'api-token';

    public const array API_TOKEN_ABILITIES = [
        'api:access',
    ];

    use HasApiTokens;
    use HasFactory;
    use Notifiable;

    /**
     * The attributes that are mass assignable.
     *
     * @var list<string>
     */
    protected $fillable = [
        'username',
        'role',
        'password',
    ];

    /**
     * The attributes that should be hidden for serialization.
     *
     * @var list<string>
     */
    protected $hidden = [
        'password',
    ];

    /**
     * Get the attributes that should be cast.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'password' => 'hashed',
        ];
    }

    public function isAdmin(): bool
    {
        return $this->role === self::ROLE_ADMIN;
    }

    public function createApiToken(): NewAccessToken
    {
        $maxTokens = 5;

        $existingTokens = $this->tokens()
            ->where('name', self::API_TOKEN_NAME)
            ->orderBy('created_at', 'asc')
            ->orderBy('id', 'asc')
            ->pluck('id');

        if ($existingTokens->count() >= $maxTokens) {
            $this->tokens()
                ->whereIn('id', $existingTokens->take($existingTokens->count() - $maxTokens + 1))
                ->delete();
        }

        return $this->createToken(
            self::API_TOKEN_NAME,
            self::API_TOKEN_ABILITIES,
            now()->addMinutes((int) config('sanctum.expiration', 1440)),
        );
    }

    public function articles(): HasMany
    {
        return $this->hasMany(Article::class);
    }
}
