<?php

declare(strict_types=1);

namespace App\Http\Requests\Site;

use App\Http\Validation\ImageUploadMessage;
use Illuminate\Foundation\Http\FormRequest;

final class UpdateSiteSettingsRequest extends FormRequest
{
    private const string INTERNAL_LINK_REGEX = '/\A(?:\/(?![\/\\\\])|#)[^\r\n\t]*\z/';

    public function authorize(): bool
    {
        return true;
    }

    protected function prepareForValidation(): void
    {
        $home = $this->input('home');

        if (
            is_array($home)
            && array_key_exists('features', $home)
            && ($home['features'] === null || $home['features'] === '')
        ) {
            $home['features'] = [];
            $this->merge(['home' => $home]);
        }
    }

    public function rules(): array
    {
        return [
            'home' => ['sometimes', 'array'],
            'home.hero' => ['sometimes', 'array'],
            'home.hero.title' => ['sometimes', 'nullable', 'string', 'max:255'],
            'home.hero.subtitle' => ['sometimes', 'nullable', 'string', 'max:255'],
            'home.hero.image' => ['sometimes', 'file', 'image', 'mimes:jpg,jpeg,webp', 'max:1024'],
            'home.hero.button_text' => ['sometimes', 'nullable', 'string', 'max:255'],
            'home.hero.button_link' => ['sometimes', 'nullable', 'string', 'max:2048', 'regex:'.self::INTERNAL_LINK_REGEX],
            'home.intro' => ['sometimes', 'array'],
            'home.intro.title' => ['sometimes', 'nullable', 'string', 'max:255'],
            'home.intro.body' => ['sometimes', 'nullable', 'string'],
            'home.intro.image' => ['sometimes', 'file', 'image', 'mimes:jpg,jpeg,webp', 'max:1024'],
            'home.section_titles' => ['sometimes', 'array'],
            'home.section_titles.*' => ['sometimes', 'nullable', 'string', 'max:255'],
            'home.features' => ['sometimes', 'array'],
            'home.features.*' => ['array'],
            'home.features.*.title' => ['sometimes', 'nullable', 'string', 'max:255'],
            'home.features.*.body' => ['sometimes', 'nullable', 'string'],
            'home.features.*.icon' => ['sometimes', 'nullable', 'string', 'max:64'],
            'home.transport_cta' => ['sometimes', 'array'],
            'home.transport_cta.title' => ['sometimes', 'nullable', 'string', 'max:255'],
            'home.transport_cta.body' => ['sometimes', 'nullable', 'string'],
            'home.transport_cta.button_text' => ['sometimes', 'nullable', 'string', 'max:255'],
            'home.transport_cta.button_link' => ['sometimes', 'nullable', 'string', 'max:2048', 'regex:'.self::INTERNAL_LINK_REGEX],
            'home.transport_cta.image' => ['sometimes', 'file', 'image', 'mimes:jpg,jpeg,webp', 'max:1024'],
            'footer' => ['sometimes', 'array'],
            'footer.brand' => ['sometimes', 'array'],
            'footer.brand.tagline' => ['sometimes', 'nullable', 'string', 'max:512'],
            'footer.brand.brand_text' => ['sometimes', 'nullable', 'string', 'max:255'],
            'footer.contact' => ['sometimes', 'array'],
            'footer.contact.address' => ['sometimes', 'nullable', 'string', 'max:512'],
            'footer.contact.phone' => ['sometimes', 'nullable', 'string', 'max:64'],
            'footer.contact.email' => ['sometimes', 'nullable', 'email:rfc', 'max:255'],
        ];
    }

    public function messages(): array
    {
        return [
            'home.hero.image.uploaded' => ImageUploadMessage::failed('Gambar hero'),
            'home.intro.image.uploaded' => ImageUploadMessage::failed('Gambar pendukung'),
            'home.transport_cta.image.uploaded' => ImageUploadMessage::failed('Gambar call to action'),
        ];
    }
}
