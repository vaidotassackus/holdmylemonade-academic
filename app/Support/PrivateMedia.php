<?php

namespace App\Support;

use Illuminate\Support\Facades\Storage;

class PrivateMedia
{
    public static function validPath(?string $path): bool
    {
        return is_string($path) && preg_match('~^(avatars|evidence)/[A-Za-z0-9_-]+\.(jpg|jpeg|png|webp|mp4)$~D', $path) === 1;
    }

    public static function url(?string $path): ?string
    {
        if (! self::validPath($path)) {
            return null;
        }

        [$kind, $filename] = explode('/', $path, 2);

        return route('family-media.show', ['kind' => $kind, 'filename' => $filename]);
    }

    public static function delete(?string $path): void
    {
        if (self::validPath($path)) {
            Storage::disk('private_media')->delete($path);
        }
    }
}
