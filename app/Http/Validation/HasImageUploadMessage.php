<?php

declare(strict_types=1);

namespace App\Http\Validation;

trait HasImageUploadMessage
{
    public function messages(): array
    {
        return [
            'image.uploaded' => 'Gambar gagal diunggah. Ukuran maksimal 1 MB.',
        ];
    }
}
