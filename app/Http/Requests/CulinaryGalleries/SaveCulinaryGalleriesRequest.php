<?php

declare(strict_types=1);

namespace App\Http\Requests\CulinaryGalleries;

use App\Http\Validation\HasImageUploadMessage;
use Illuminate\Foundation\Http\FormRequest;

final class SaveCulinaryGalleriesRequest extends FormRequest
{
    use HasImageUploadMessage;

    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'image' => ['required', 'image', 'mimes:jpg,jpeg,webp', 'max:1024'],
            'order' => ['required', 'integer'],
            'culinary_id' => ['required', 'integer', 'exists:culinaries,id'],
        ];
    }

    /**
     * @return array{
     *     order: int,
     *     culinary_id: int
     * }
     */
    public function culinaryGalleriesAttributes(): array
    {
        $validated = $this->validated();

        return [
            'order' => (int) $validated['order'],
            'culinary_id' => (int) $validated['culinary_id'],
        ];
    }
}
