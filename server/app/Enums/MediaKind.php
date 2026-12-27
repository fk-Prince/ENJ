<?php

namespace App\Enums;

/** What can be shown or played inside a message or comment. */
enum MediaKind: string
{
    case Image = 'image';
    case Audio = 'audio';
    case Video = 'video';

    /** Voice recordings are weba, or m4a on Apple devices. */
    private const TYPES = [
        'jpg' => 'image/jpeg', 'jpeg' => 'image/jpeg', 'png' => 'image/png', 'gif' => 'image/gif', 'webp' => 'image/webp',
        'mp3' => 'audio/mpeg', 'm4a' => 'audio/mp4', 'wav' => 'audio/wav', 'ogg' => 'audio/ogg', 'weba' => 'audio/webm',
        'mp4' => 'video/mp4', 'mov' => 'video/quicktime', 'webm' => 'video/webm',
    ];

    /** @return array<string> */
    public static function extensions(): array
    {
        return array_keys(self::TYPES);
    }

    public static function mimeType(string $fileName): string
    {
        return self::TYPES[strtolower(pathinfo($fileName, PATHINFO_EXTENSION))] ?? 'application/octet-stream';
    }

    public static function of(string $fileName): ?self
    {
        return self::tryFrom(strtok(self::mimeType($fileName), '/'));
    }
}
