<?php

namespace App\Enums;

use App\Models\CourseClass;

/** The parts of a semester that get a grade of their own. */
enum GradePeriod: string
{
    case Prelim = 'prelim';
    case Midterm = 'midterm';
    case PreFinal = 'pre_final';
    case Final = 'final';
    case Quarter1 = 'quarter_1';
    case Quarter2 = 'quarter_2';

    private const SENIOR_HIGH_YEARS = [11, 12];

    /** @return array<self> Senior high has two quarters in a semester. The class code starts with the year, like 11A. */
    public static function forClass(CourseClass $class): array
    {
        return in_array((int) $class->code, self::SENIOR_HIGH_YEARS, true)
            ? [self::Quarter1, self::Quarter2]
            : [self::Prelim, self::Midterm, self::PreFinal, self::Final];
    }

    public function label(): string
    {
        return match ($this) {
            self::Prelim => 'Prelim',
            self::Midterm => 'Midterm',
            self::PreFinal => 'Pre-finals',
            self::Final => 'Finals',
            self::Quarter1 => '1st quarter',
            self::Quarter2 => '2nd quarter',
        };
    }
}
