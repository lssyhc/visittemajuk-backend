<?php

declare(strict_types=1);

namespace App\Http\Validation;

final class ImageUploadMessage
{
    /**
     * Message for a file PHP rejected before validation, which happens to images
     * between upload_max_filesize and post_max_size.
     */
    public static function failed(string $label): string
    {
        return "{$label} gagal diunggah. Ukuran maksimal 1 MB.";
    }
}
