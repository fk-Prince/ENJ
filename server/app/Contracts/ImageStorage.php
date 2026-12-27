<?php

namespace App\Contracts;

use Symfony\Component\HttpFoundation\Response;

/**
 * Where the pictures of the website are kept: profile photos, course pictures, school logos and the Photos page.
 * The database only has the path as text, like "photos/0f3c.webp".
 * AppServiceProvider chooses the implementation, so the rest of the code never asks which one it is.
 */
interface ImageStorage
{
    /** Pictures in this folder are only shown after a permission check. */
    public const PRIVATE_FOLDER = 'gallery';

    /** @return string The path to save in the database. */
    public function save(string $folder, string $image, string $type): string;

    public function put(string $path, string $image): void;

    public function get(string $path): ?string;

    public function exists(string $path): bool;

    public function delete(?string $path): void;

    public function url(?string $path): ?string;

    /** Answers a request for a private picture. */
    public function response(string $path): Response;
}
