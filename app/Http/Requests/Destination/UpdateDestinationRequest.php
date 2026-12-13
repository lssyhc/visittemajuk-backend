<?php

declare(strict_types=1);

namespace App\Http\Requests\Destination;

use App\Http\Validation\HasImageUploadMessage;
use App\Http\Validation\ImageUploadMessage;
use App\Models\Destination;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Http\UploadedFile;
use Illuminate\Validation\Rule;
use LogicException;

final class UpdateDestinationRequest extends FormRequest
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
            'image' => ['sometimes', 'nullable', 'image', 'mimes:jpg,jpeg,webp', 'max:1024'],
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
            'removed_gallery_ids' => ['sometimes', 'array'],
            'removed_gallery_ids.*' => [
                'integer',
                Rule::exists('destination_galleries', 'id')
                    ->where('destination_id', $this->routeDestination()->id),
            ],
        ];
    }

    public function messages(): array
    {
        return $this->imageUploadMessages() + [
            'gallery.*.uploaded' => ImageUploadMessage::failed('Gambar galeri'),
            'locationMap.url' => 'Tautan peta harus berupa URL lengkap yang diawali http:// atau https://.',
            'removed_gallery_ids.*.exists' => 'Gambar galeri yang dipilih tidak ditemukan pada destinasi ini.',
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

    /**
     * @return list<int>
     */
    public function removedGalleryIds(): array
    {
        return array_map('intval', $this->validated('removed_gallery_ids') ?? []);
    }

    private function routeDestination(): Destination
    {
        $destination = $this->route('destination');

        if (! $destination instanceof Destination) {
            throw new LogicException('Destinasi pada rute tidak valid.');
        }

        return $destination;
    }
}
