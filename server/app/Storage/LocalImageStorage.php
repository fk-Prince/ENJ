<?php

namespace App\Storage;

use Illuminate\Filesystem\FilesystemAdapter;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Symfony\Component\HttpFoundation\Response;

/** This computer, until the R2_... settings in .env are filled in. */
class LocalImageStorage extends DiskImageStorage
{
    protected function disk(string $path): FilesystemAdapter
    {
        /** @var FilesystemAdapter */
        return Storage::disk(Str::startsWith($path, self::PRIVATE_FOLDER.'/') ? 'local' : 'public');
    }

    public function url(?string $path): ?string
    {
        return $path ? $this->disk($path)->url($path) : null;
    }

    public function response(string $path): Response
    {
        abort_unless($this->exists($path), 404);

        return $this->disk($path)->response($path);
    }
}
