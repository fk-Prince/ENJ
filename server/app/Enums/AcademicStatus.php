<?php

namespace App\Enums;

/** The registrar decides this each term. The system only suggests it. */
enum AcademicStatus: string
{
    case Regular = 'regular';
    case Irregular = 'irregular';

    public function label(): string
    {
        return match ($this) {
            self::Regular => 'Regular',
            self::Irregular => 'Irregular',
        };
    }
}
