<?php

declare(strict_types=1);

namespace App\Http\Validation;

trait HasImageUploadMessage
{
    public function messages(): array
    {
        return [
            'image.uploaded' => ImageUploadMessage::failed('Gambar'),
        ];
    }
}
