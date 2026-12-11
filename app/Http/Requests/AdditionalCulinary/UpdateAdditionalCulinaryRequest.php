<?php

declare(strict_types=1);

namespace App\Http\Requests\AdditionalCulinary;

use App\Http\Validation\HasImageUploadMessage;
use Illuminate\Foundation\Http\FormRequest;

final class UpdateAdditionalCulinaryRequest extends FormRequest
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
            'image' => ['sometimes', 'nullable', 'image', 'mimes:jpg,jpeg,webp', 'max:1024'],
        ];
    }

    /**
     * @return array{
     *     title : string,
     *     description: string
     * }
     */
    public function additionalCulinaryAttributes(): array
    {
        $validated = $this->validated();

        return [
            'title' => (string) $validated['title'],
            'description' => (string) $validated['description'],
        ];
    }
}
