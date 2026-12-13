<?php

declare(strict_types=1);

namespace App\Http\Requests\PhotoSpotGalleries;

use App\Http\Validation\HasImageUploadMessage;
use Illuminate\Foundation\Http\FormRequest;

final class SavePhotoSpotGalleriesRequest extends FormRequest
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
            'photo_spot_id' => ['required', 'integer', 'exists:photo_spots,id'],
        ];
    }

    /**
     * @return array{
     *     photo_spot_id: int
     * }
     */
    public function photoSpotGalleriesAttributes(): array
    {
        $validated = $this->validated();

        return [
            'photo_spot_id' => (int) $validated['photo_spot_id'],
        ];
    }
}
