<?php

namespace App\Support;

use Illuminate\Http\UploadedFile;

class AvatarManager
{
    public static function url(?string $path): ?string
    {
        return PrivateMedia::url($path);
    }

    public static function store(UploadedFile $file): string
    {
        return $file->store('avatars', 'private_media');
    }

    public static function delete(?string $path): void
    {
        PrivateMedia::delete($path);
    }
}
