<?php

declare(strict_types=1);

namespace App\Http\Requests\Transportation;

use App\Http\Validation\HasImageUploadMessage;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

final class UpdateTransportationRequest extends FormRequest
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
            'estimated_time' => ['required', 'string', 'max:255'],
            'estimated_cost' => ['required', 'string', 'max:255'],
            'difficulty' => ['required', 'string', 'max:255', Rule::in(['Mudah', 'Sedang', 'Sulit'])],
        ];
    }

    /**
     * @return array{
     *     title: string,
     *     description: string,
     *     estimated_time: string,
     *     estimated_cost: string,
     *     difficulty: string,
     * }
     */
    public function transportationAttributes(): array
    {
        $validated = $this->validated();

        return [
            'title' => (string) $validated['title'],
            'description' => (string) $validated['description'],
            'estimated_time' => (string) $validated['estimated_time'],
            'estimated_cost' => (string) $validated['estimated_cost'],
            'difficulty' => (string) $validated['difficulty'],
        ];
    }
}
