<?php

declare(strict_types=1);

namespace App\Http\Requests\Culinary;

use App\Http\Validation\HasImageUploadMessage;
use App\Rules\GoogleMapsEmbedUrl;
use Illuminate\Foundation\Http\FormRequest;

final class UpdateCulinaryRequest extends FormRequest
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
            'price' => ['required', 'string', 'max:255'],
            'location' => ['required', 'string', 'max:255'],
            'location_map' => ['nullable', 'string', 'max:512', new GoogleMapsEmbedUrl],
            'open_hours' => ['required', 'string', 'max:255'],
            'contact' => ['required', 'string', 'max:255'],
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
     *     location_map: string,
     *     open_hours: string,
     *     contact: string
     * }
     */
    public function culinaryAttributes(): array
    {
        $validated = $this->validated();

        return [
            'title' => (string) $validated['title'],
            'description' => (string) $validated['description'],
            'full_description' => (string) $validated['full_description'],
            'category' => (string) $validated['category'],
            'price' => (string) $validated['price'],
            'location' => (string) $validated['location'],
            'location_map' => (string) $validated['location_map'],
            'open_hours' => (string) $validated['open_hours'],
            'contact' => (string) $validated['contact'],
        ];
    }
}
