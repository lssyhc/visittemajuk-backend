<?php

declare(strict_types=1);

namespace App\Http\Requests\Footer;

use Illuminate\Foundation\Http\FormRequest;

final class UpdateFooterSocialRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'platform' => ['sometimes', 'required', 'string', 'in:instagram,facebook,twitter,tiktok,youtube,threads,other'],
            'label' => ['sometimes', 'nullable', 'string', 'max:64'],
            'url' => ['sometimes', 'required', 'url:http,https', 'max:2048'],
            'order' => ['sometimes', 'nullable', 'integer', 'min:0'],
        ];
    }

    public function messages(): array
    {
        return [
            'platform.in' => 'Platform harus salah satu dari: instagram, facebook, twitter, tiktok, youtube, threads, other.',
            'url.url' => 'URL harus menggunakan protokol http:// atau https:// yang valid.',
        ];
    }

    /**
     * @return array<string, mixed>
     */
    public function socialAttributes(): array
    {
        $validated = $this->validated();

        if (array_key_exists('order', $validated)) {
            $validated['order'] = $validated['order'] === null ? 0 : (int) $validated['order'];
        }

        return $validated;
    }
}
