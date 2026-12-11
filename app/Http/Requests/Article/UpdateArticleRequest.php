<?php

declare(strict_types=1);

namespace App\Http\Requests\Article;

use App\Http\Validation\HasImageUploadMessage;
use Illuminate\Foundation\Http\FormRequest;

final class UpdateArticleRequest extends FormRequest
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
            'content' => ['required', 'string'],
            'image' => ['sometimes', 'nullable', 'image', 'mimes:jpg,jpeg,webp', 'max:1024'],
            'user_id' => ['required', 'integer'],
        ];
    }

    /**
     * @return array{
     *     title: string,
     *     content: string,
     *     user_id: int,
     * }
     */
    public function articleAttributes(): array
    {
        $validated = $this->validated();

        return [
            'title' => (string) $validated['title'],
            'content' => (string) $validated['content'],
            'user_id' => (int) $validated['user_id'],
        ];
    }
}
