<?php

namespace App\Casts;

use Illuminate\Contracts\Database\Eloquent\CastsAttributes;
use Illuminate\Database\Eloquent\Model;

/** "set up a network" becomes "Set Up a Network". Words that already have a capital, like NC II or iPhone, stay as they are. */
class Title implements CastsAttributes
{
    private const SMALL_WORDS = ['a', 'an', 'and', 'as', 'at', 'by', 'for', 'from', 'in', 'of', 'on', 'or', 'the', 'to', 'with'];

    public function get(Model $model, string $key, mixed $value, array $attributes): ?string
    {
        return $value === null ? null : self::capitalize($value);
    }

    public function set(Model $model, string $key, mixed $value, array $attributes): ?string
    {
        return $value === null ? null : self::capitalize($value);
    }

    private static function capitalize(string $title): string
    {
        return preg_replace_callback("/(?<![\p{L}\p{N}'’-])\p{Ll}[\p{L}\p{N}'’]*/u", function (array $match) {
            [[$word, $start]] = $match;
            $stays = preg_match('/\p{Lu}/u', $word) || ($start > 0 && in_array($word, self::SMALL_WORDS, true));

            return $stays ? $word : mb_strtoupper(mb_substr($word, 0, 1)).mb_substr($word, 1);
        }, $title, flags: PREG_OFFSET_CAPTURE) ?? $title;
    }
}
