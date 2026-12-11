<?php

declare(strict_types=1);

namespace App\Rules;

use Closure;
use Illuminate\Contracts\Validation\ValidationRule;

/**
 * Accepts only the `src` of a Google Maps embed: https://www.google.com/maps/embed
 * with exactly one non-blank `pb` parameter. The checks mirror the frontend's
 * `toGoogleMapsEmbedUrl`, so the form and the API agree on every value.
 */
final class GoogleMapsEmbedUrl implements ValidationRule
{
    public function validate(string $attribute, mixed $value, Closure $fail): void
    {
        if (! is_string($value) || ! self::isEmbedUrl($value)) {
            $fail('Tautan peta harus berupa URL src dari kode sematan Google Maps, bukan tautan berbagi atau kode iframe.');
        }
    }

    private static function isEmbedUrl(string $value): bool
    {
        // ASCII whitespace, control characters, backslashes and fragments are rejected
        // on the raw string, because URL parsers drop or rewrite them silently.
        if (preg_match('/[\x00-\x20\x7F\\\\#]/', $value) === 1) {
            return false;
        }

        $parts = parse_url($value);

        if ($parts === false
            || strtolower($parts['scheme'] ?? '') !== 'https'
            || strtolower($parts['host'] ?? '') !== 'www.google.com'
            || isset($parts['user'])
            || isset($parts['pass'])
            || isset($parts['port'])
            || ($parts['path'] ?? '') !== '/maps/embed'
            || ! isset($parts['query'])
        ) {
            return false;
        }

        // The frontend applies the same literal prefix check, so both sides reject
        // authority and path spellings that one parser would normalize away.
        if (! preg_match('#^https://www\.google\.com/maps/embed\?#i', $value)) {
            return false;
        }

        return self::hasSinglePbParameter($parts['query']);
    }

    private static function hasSinglePbParameter(string $query): bool
    {
        $pairs = explode('&', $query);

        if (count($pairs) !== 1 || ! str_starts_with($pairs[0], 'pb=')) {
            return false;
        }

        $encoded = substr($pairs[0], 3);

        // decodeURIComponent on the frontend throws on a stray "%" or invalid UTF-8.
        if (preg_match('/%(?![0-9A-Fa-f]{2})/', $encoded) === 1) {
            return false;
        }

        $decoded = urldecode($encoded);

        if (! mb_check_encoding($decoded, 'UTF-8')) {
            return false;
        }

        // Same character set as JavaScript's String.prototype.trim.
        return preg_replace('/^[\s\p{Z}\x{FEFF}]+|[\s\p{Z}\x{FEFF}]+$/u', '', $decoded) !== '';
    }
}
