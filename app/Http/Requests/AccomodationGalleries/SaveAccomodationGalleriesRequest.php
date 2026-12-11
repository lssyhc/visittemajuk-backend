<?php

declare(strict_types=1);

namespace App\Http\Requests\AccomodationGalleries;

use App\Http\Validation\HasImageUploadMessage;
use App\Models\Accomodation;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\ValidationException;

final class SaveAccomodationGalleriesRequest extends FormRequest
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
            'accomodation_id' => ['required'],
        ];
    }

    /**
     * @return array{
     *     accomodation_id: int
     * }
     */
    public function accomodationGalleriesAttributes(): array
    {
        $validated = $this->validated();
        $accomodationReference = $validated['accomodation_id'];

        $accomodationId = is_numeric($accomodationReference)
            ? (int) $accomodationReference
            : Accomodation::query()->where('slug', (string) $accomodationReference)->value('id');

        if ($accomodationId === null) {
            throw ValidationException::withMessages([
                'accomodation_id' => ['Akomodasi tidak ditemukan.'],
            ]);
        }

        return [
            'accomodation_id' => (int) $accomodationId,
        ];
    }
}
