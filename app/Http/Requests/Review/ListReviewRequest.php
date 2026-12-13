<?php

declare(strict_types=1);

namespace App\Http\Requests\Review;

use App\Models\Destination;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Validator;

final class ListReviewRequest extends FormRequest
{
    private const int DEFAULT_PER_PAGE = 9;

    private const int MAX_PER_PAGE = 50;

    private ?int $destinationId = null;

    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'search' => ['nullable', 'string', 'max:255'],
            'destination' => ['nullable', 'string', 'max:255'],
            'rate' => ['nullable', 'integer', 'min:1', 'max:5'],
            'page' => ['nullable', 'integer', 'min:1'],
            'per_page' => ['nullable', 'integer', 'min:1', 'max:'.self::MAX_PER_PAGE],
        ];
    }

    public function messages(): array
    {
        return [
            'rate.min' => 'Rating minimal :min.',
            'rate.max' => 'Rating maksimal :max.',
        ];
    }

    /**
     * @return array<int, callable(Validator): void>
     */
    public function after(): array
    {
        return [
            function (Validator $validator): void {
                if ($validator->errors()->has('destination')) {
                    return;
                }

                $value = $this->input('destination');

                if (! is_string($value) || trim($value) === '') {
                    return;
                }

                $this->destinationId = $this->resolveDestinationId(trim($value));

                if ($this->destinationId === null) {
                    $validator->errors()->add('destination', 'Destinasi tidak ditemukan.');
                }
            },
        ];
    }

    public function search(): ?string
    {
        $value = $this->validated('search');

        if (! is_string($value)) {
            return null;
        }

        $value = trim($value);

        return $value === '' ? null : $value;
    }

    /**
     * The destination id resolved by the after() validation hook, or null when no filter was given.
     */
    public function destination(): ?int
    {
        return $this->destinationId;
    }

    public function rate(): int
    {
        $value = $this->validated('rate');

        if (! is_numeric($value)) {
            return 0;
        }

        return (int) $value;
    }

    public function perPage(): int
    {
        $value = $this->validated('per_page');

        if (! is_numeric($value)) {
            return self::DEFAULT_PER_PAGE;
        }

        return min((int) $value, self::MAX_PER_PAGE);
    }

    /**
     * Resolve by slug first so numeric slugs win over a matching id, then fall
     * back to a strictly positive integer id. The regex rejects forms such as
     * "+1" that filter_var accepts, and filter_var rejects values that overflow int.
     */
    private function resolveDestinationId(string $value): ?int
    {
        $destinationId = Destination::query()->where('slug', $value)->value('id');

        if ($destinationId !== null) {
            return (int) $destinationId;
        }

        if (preg_match('/^[1-9]\\d*$/', $value) !== 1) {
            return null;
        }

        $id = filter_var($value, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);

        if ($id === false) {
            return null;
        }

        return Destination::query()->whereKey($id)->exists() ? $id : null;
    }
}
