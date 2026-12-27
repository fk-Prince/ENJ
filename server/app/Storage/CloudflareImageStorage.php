<?php

namespace App\Storage;

use Illuminate\Filesystem\FilesystemAdapter;
use Illuminate\Support\Facades\Storage;
use Symfony\Component\HttpFoundation\Response;

/** Cloudflare R2. The bucket stays private: links are signed and stop working after an hour. */
class CloudflareImageStorage extends DiskImageStorage
{
    protected function disk(string $path): FilesystemAdapter
    {
        /** @var FilesystemAdapter */
        return Storage::disk('r2');
    }

    public function url(?string $path): ?string
    {
        return $path ? $this->disk($path)->temporaryUrl($path, now()->addHour()) : null;
    }

    public function response(string $path): Response
    {
        return redirect()->away($this->url($path));
    }
}
