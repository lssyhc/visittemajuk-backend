<?php

declare(strict_types=1);

namespace App\Http\Requests\Accomodation;

use App\Http\Validation\HasImageUploadMessage;
use App\Rules\GoogleMapsEmbedUrl;
use Illuminate\Foundation\Http\FormRequest;

final class SaveAccomodationRequest extends FormRequest
{
    use HasImageUploadMessage {
        messages as private imageUploadMessages;
    }

    // Accomodation prices are stored in unsigned INT columns. Room type prices use the same
    // range, which fits their DECIMAL(12,2) column.
    private const array PRICE_RULES = ['required', 'integer', 'min:0', 'max:4294967295'];

    // Room type capacity is stored in a signed INT column.
    private const array CAPACITY_RULES = ['required', 'integer', 'min:1', 'max:2147483647'];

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
            'category' => ['required', 'string', 'in:resort,wisma,bungalow,homestay,villa'],
            'minPrice' => self::PRICE_RULES,
            // Comparing against a missing or non-numeric minimum would only repeat the minPrice error.
            'maxPrice' => is_numeric($this->input('minPrice'))
                ? [...self::PRICE_RULES, 'gte:minPrice']
                : self::PRICE_RULES,
            'location' => ['required', 'string'],
            'location_map' => ['nullable', 'string', 'max:512', new GoogleMapsEmbedUrl],
            'contacs' => ['required', 'string', 'max:255'],
            'siteUrl' => ['nullable', 'string', 'url', 'max:255'],
            'facilities' => ['sometimes', 'nullable', 'array'],
            'facilities.*' => ['required', 'string', 'max:255'],
            'roomTypes' => ['present', 'array'],
            'roomTypes.*.name' => ['required', 'string', 'max:255'],
            'roomTypes.*.description' => ['required', 'string'],
            'roomTypes.*.capacity' => self::CAPACITY_RULES,
            'roomTypes.*.price' => self::PRICE_RULES,
        ];
    }

    public function messages(): array
    {
        return $this->imageUploadMessages() + [
            'image.mimes' => 'Gambar harus berformat jpg, jpeg, atau webp.',
            'image.max' => 'Ukuran gambar tidak boleh lebih dari 1 MB.',
            'category.in' => 'Kategori harus salah satu dari: resort, wisma, bungalow, homestay, villa.',
            'siteUrl.url' => 'URL website harus berupa URL yang valid.',
            'maxPrice.gte' => 'Harga maksimum tidak boleh lebih kecil dari harga minimum.',
            'facilities.*.string' => 'Fasilitas harus berupa string.',
            'roomTypes.present' => 'Tipe kamar wajib disediakan.',
            'roomTypes.*.name.required' => 'Nama tipe kamar wajib diisi.',
            'roomTypes.*.description.required' => 'Deskripsi tipe kamar wajib diisi.',
            'roomTypes.*.capacity.integer' => 'Kapasitas tipe kamar harus berupa angka bulat.',
            'roomTypes.*.price.integer' => 'Harga tipe kamar harus berupa angka bulat.',
        ];
    }

    /**
     * @return array{
     *     title: string,
     *     description: string,
     *     full_description: string,
     *     category: string,
     *     min_price: string,
     *     max_price: string,
     *     location: string,
     *     location_map: string|null,
     *     contacs: string,
     *     site_url: string|null,
     *     facilities: list<string>
     * }
     */
    public function accomodationAttributes(): array
    {
        $validated = $this->validated();

        return [
            'title' => (string) $validated['title'],
            'description' => (string) $validated['description'],
            'full_description' => (string) $validated['fullDescription'],
            'category' => (string) $validated['category'],
            'min_price' => (string) $validated['minPrice'],
            'max_price' => (string) $validated['maxPrice'],
            'location' => (string) $validated['location'],
            'location_map' => isset($validated['location_map']) ? (string) $validated['location_map'] : null,
            'contacs' => (string) $validated['contacs'],
            'site_url' => isset($validated['siteUrl']) ? (string) $validated['siteUrl'] : null,
            'facilities' => array_values($validated['facilities'] ?? []),
        ];
    }

    /**
     * @return list<array{name: string, description: string, capacity: int, price: int}>
     */
    public function roomTypeAttributes(): array
    {
        $validated = $this->validated();

        return array_values(array_map(
            static fn (array $rt): array => [
                'name' => (string) $rt['name'],
                'description' => (string) $rt['description'],
                'capacity' => (int) $rt['capacity'],
                'price' => (int) $rt['price'],
            ],
            $validated['roomTypes'],
        ));
    }
}
