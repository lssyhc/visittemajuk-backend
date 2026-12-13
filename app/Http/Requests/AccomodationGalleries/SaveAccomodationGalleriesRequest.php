<?php

declare(strict_types=1);

namespace App\Http\Requests\AccomodationGalleries;

use App\Http\Validation\HasImageUploadMessage;
use App\Models\Accomodation;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Validator;

final class SaveAccomodationGalleriesRequest extends FormRequest
{
    use HasImageUploadMessage {
        messages as private imageUploadMessages;
    }

    private const string ACCOMODATION_NOT_FOUND = 'Akomodasi tidak ditemukan.';

    private int $accomodationId;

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

    public function messages(): array
    {
        return $this->imageUploadMessages() + [
            'accomodation_id.required' => self::ACCOMODATION_NOT_FOUND,
        ];
    }

    /**
     * @return array<int, callable(Validator): void>
     */
    public function after(): array
    {
        return [
            function (Validator $validator): void {
                if ($validator->errors()->has('accomodation_id')) {
                    return;
                }

                $reference = $this->file('accomodation_id') ?? $validator->getValue('accomodation_id');
                $id = is_string($reference) || is_int($reference)
                    ? $this->resolveAccomodationId((string) $reference)
                    : null;

                if ($id === null) {
                    $validator->errors()->add('accomodation_id', self::ACCOMODATION_NOT_FOUND);

                    return;
                }

                $this->accomodationId = $id;
            },
        ];
    }

    /**
     * @return array{
     *     accomodation_id: int
     * }
     */
    public function accomodationGalleriesAttributes(): array
    {
        return [
            'accomodation_id' => $this->accomodationId,
        ];
    }

    private function resolveAccomodationId(string $reference): ?int
    {
        $id = Accomodation::query()->where('slug', $reference)->value('id');

        if ($id !== null) {
            return (int) $id;
        }

        if (preg_match('/^[1-9]\\d*\z/', $reference) !== 1) {
            return null;
        }

        $id = filter_var($reference, FILTER_VALIDATE_INT);

        if ($id === false) {
            return null;
        }

        return Accomodation::query()->whereKey($id)->exists() ? $id : null;
    }
}
