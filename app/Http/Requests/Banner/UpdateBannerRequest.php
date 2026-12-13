<?php

declare(strict_types=1);

namespace App\Http\Requests\Banner;

use App\Http\Validation\HasImageUploadMessage;
use Illuminate\Foundation\Http\FormRequest;

final class UpdateBannerRequest extends FormRequest
{
    use HasImageUploadMessage;

    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'title' => ['required', 'string', 'max:255'],
            'description' => ['required', 'string', 'max:255'],
            'menu' => ['required', 'string'],
            'image' => ['sometimes', 'nullable', 'image', 'mimes:jpg,jpeg,webp', 'max:1024'],
        ];
    }

    /**
     * @return array{
     *     title : string,
     *     description: string,
     *     menu: string
     * }
     */
    public function bannerAttributes(): array
    {
        $validated = $this->validated();

        return [
            'title' => (string) $validated['title'],
            'description' => (string) $validated['description'],
            'menu' => (string) $validated['menu'],
        ];
    }
}
