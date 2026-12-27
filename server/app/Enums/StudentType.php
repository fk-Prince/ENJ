<?php

namespace App\Enums;

/** Old students and returnees have a record already. */
enum StudentType: string
{
    case New = 'new';
    case Old = 'old';
    case Returnee = 'returnee';
    case Transferee = 'transferee';

    public function label(): string
    {
        return match ($this) {
            self::New => 'New student',
            self::Old => 'Old student',
            self::Returnee => 'Returnee',
            self::Transferee => 'Transferee',
        };
    }

    /** They were here before, so they are found by their student number. */
    public function hasRecord(): bool
    {
        return in_array($this, [self::Old, self::Returnee], true);
    }

    /** @return array<string> The documents they bring. Confirmed by ENJ. */
    public function documents(): array
    {
        return match ($this) {
            self::New => ['Birth certificate', 'Report card', 'Good moral certificate', 'ID photo'],
            self::Transferee => ['Birth certificate', 'Transcript or report card', 'Transfer credential (honorable dismissal)', 'Good moral certificate'],
            default => [],
        };
    }
}
