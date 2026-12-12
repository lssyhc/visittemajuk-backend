<?php

declare(strict_types=1);

namespace App\Http\Requests\PhotographyTip;

use App\Http\Validation\HasImageUploadMessage;
use Illuminate\Foundation\Http\FormRequest;

final class UpdatePhotographyTipRequest extends FormRequest
{
    use HasImageUploadMessage;

    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'title' => ['sometimes', 'required', 'string', 'max:255'],
            'description' => ['sometimes', 'required', 'string'],
            'image' => ['sometimes', 'nullable', 'image', 'mimes:jpg,jpeg,webp', 'max:1024'],
            'order' => ['sometimes', 'nullable', 'integer', 'min:0'],
        ];
    }

    /**
     * @return array<string, mixed>
     */
    public function tipAttributes(): array
    {
        $validated = $this->validated();

        if (array_key_exists('order', $validated)) {
            $validated['order'] = $validated['order'] === null ? 0 : (int) $validated['order'];
        }

        return $validated;
    }
}
