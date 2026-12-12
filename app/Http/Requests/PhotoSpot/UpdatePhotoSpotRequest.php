<?php

declare(strict_types=1);

namespace App\Http\Requests\PhotoSpot;

use App\Http\Validation\HasImageUploadMessage;
use App\Rules\GoogleMapsEmbedUrl;
use Illuminate\Foundation\Http\FormRequest;

final class UpdatePhotoSpotRequest extends FormRequest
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
            'full_description' => ['required', 'string', 'max:896'],
            'image' => ['sometimes', 'nullable', 'image', 'mimes:jpg,jpeg,webp', 'max:1024'],
            'category' => ['required', 'string', 'max:255'],
            'bestHour' => ['required', 'string', 'max:255'],
            'location' => ['required', 'string', 'max:255'],
            'location_map' => ['nullable', 'string', 'max:512', new GoogleMapsEmbedUrl],
            'tips' => ['sometimes', 'array'],
            'tips.*' => ['required', 'string'],
            'nearestAttraction' => ['present', 'array'],
            'nearestAttraction.*' => ['required', 'string'],
        ];
    }

    /**
     * @return array{
     *     title: string,
     *     description: string,
     *     full_description: string,
     *     category: string,
     *     bestHour: string,
     *     location: string,
     *     location_map: string|null,
     *     tips: list<string>,
     *     nearestAttraction: list<string>
     * }
     */
    public function photoSpotAttributes(): array
    {
        $validated = $this->validated();

        return [
            'title' => (string) $validated['title'],
            'description' => (string) $validated['description'],
            'full_description' => (string) $validated['full_description'],
            'category' => (string) $validated['category'],
            'bestHour' => (string) $validated['bestHour'],
            'location' => (string) $validated['location'],
            'location_map' => isset($validated['location_map']) ? (string) $validated['location_map'] : null,
            'tips' => isset($validated['tips']) ? array_values($validated['tips']) : [],
            'nearestAttraction' => array_values($validated['nearestAttraction']),
        ];
    }
}
