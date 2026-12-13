<?php

declare(strict_types=1);

namespace App\Http\Requests\Destination;

use App\Http\Validation\HasImageUploadMessage;
use App\Http\Validation\ImageUploadMessage;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Http\UploadedFile;

final class CreateDestinationRequest extends FormRequest
{
    use HasImageUploadMessage {
        messages as private imageUploadMessages;
    }

    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'title' => ['required', 'string', 'max:255'],
            'description' => ['required', 'string'],
            'fullDescription' => ['required', 'string'],
            'image' => ['required', 'image', 'mimes:jpg,jpeg,webp', 'max:1024'],
            'category' => ['required', 'string', 'max:255'],
            'price' => ['required', 'string', 'max:255'],
            'location' => ['required', 'string'],
            'locationMap' => ['nullable', 'string', 'max:512', 'url:http,https'],
            'openHours' => ['required', 'string', 'max:255'],
            'facilities' => ['sometimes', 'nullable', 'array'],
            'facilities.*' => ['required', 'string', 'max:255'],
            'activities' => ['sometimes', 'nullable', 'array'],
            'activities.*' => ['required', 'string', 'max:255'],
            'tips' => ['sometimes', 'nullable', 'array'],
            'tips.*' => ['required', 'string', 'max:512'],
            'gallery' => ['sometimes', 'array'],
            'gallery.*' => ['image', 'mimes:jpg,jpeg,webp', 'max:1024'],
        ];
    }

    public function messages(): array
    {
        return $this->imageUploadMessages() + [
            'gallery.*.uploaded' => ImageUploadMessage::failed('Gambar galeri'),
            'locationMap.url' => 'Tautan peta harus berupa URL lengkap yang diawali http:// atau https://.',
        ];
    }

    /**
     * @return array{
     *     title: string,
     *     description: string,
     *     full_description: string,
     *     category: string,
     *     price: string,
     *     location: string,
     *     location_map: string|null,
     *     open_hours: string,
     *     facilities: list<string>,
     *     activities: list<string>,
     *     tips: list<string>
     * }
     */
    public function destinationAttributes(): array
    {
        $validated = $this->validated();

        return [
            'title' => (string) $validated['title'],
            'description' => (string) $validated['description'],
            'full_description' => (string) $validated['fullDescription'],
            'category' => (string) $validated['category'],
            'price' => (string) $validated['price'],
            'location' => (string) $validated['location'],
            'location_map' => isset($validated['locationMap']) ? (string) $validated['locationMap'] : null,
            'open_hours' => (string) $validated['openHours'],
            'facilities' => array_values($validated['facilities'] ?? []),
            'activities' => array_values($validated['activities'] ?? []),
            'tips' => array_values($validated['tips'] ?? []),
        ];
    }

    /**
     * @return array<int, UploadedFile>
     */
    public function galleryFiles(): array
    {
        return $this->file('gallery') ?? [];
    }
}
