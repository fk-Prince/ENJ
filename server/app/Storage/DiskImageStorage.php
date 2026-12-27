<?php

namespace App\Storage;

use App\Contracts\ImageStorage;
use Illuminate\Filesystem\FilesystemAdapter;
use Illuminate\Support\Str;

/** What all storages share. A new one only says which disk it uses and how people get a picture. */
abstract class DiskImageStorage implements ImageStorage
{
    abstract protected function disk(string $path): FilesystemAdapter;

    public function save(string $folder, string $image, string $type): string
    {
        $path = "{$folder}/".Str::uuid().'.'.($type === 'jpeg' ? 'jpg' : $type);
        $this->put($path, $image);

        return $path;
    }

    public function put(string $path, string $image): void
    {
        $type = pathinfo($path, PATHINFO_EXTENSION);
        $this->disk($path)->put($path, $image, ['ContentType' => $type === 'jpg' ? 'image/jpeg' : "image/{$type}"]);
    }

    public function get(string $path): ?string
    {
        return $this->exists($path) ? $this->disk($path)->get($path) : null;
    }

    public function exists(string $path): bool
    {
        return $this->disk($path)->exists($path);
    }

    public function delete(?string $path): void
    {
        if ($path) {
            $this->disk($path)->delete($path);
        }
    }
}
