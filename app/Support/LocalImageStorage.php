<?php

namespace App\Support;

use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;

// shortcut: stores uploads on local public disk; swap to S3/R2 disk when moving past school demo.
class LocalImageStorage
{
    public static function store(UploadedFile $file, string $directory, string $baseUrl): string
    {
        $path = $file->store($directory, 'public');

        return rtrim($baseUrl, '/').'/storage/'.$path;
    }

    public static function deleteIfLocal(?string $imageUrl): void
    {
        if ($imageUrl === null || $imageUrl === '') {
            return;
        }

        $path = parse_url($imageUrl, PHP_URL_PATH);

        if (! is_string($path)) {
            return;
        }

        $marker = '/storage/';
        $position = strpos($path, $marker);

        if ($position === false) {
            return;
        }

        $relativePath = ltrim(substr($path, $position + strlen($marker)), '/');

        if ($relativePath === '' || str_contains($relativePath, '..')) {
            return;
        }

        Storage::disk('public')->delete($relativePath);
    }
}
