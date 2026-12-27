<?php

namespace App\Enums;

/** How the tuition is paid: for each exam or quarter of a semester, one semester, the semesters of a school year, or the program until the end. */
enum PricePlan: string
{
    case Exam = 'exam';
    case Term = 'term';
    case Year = 'year';
    case Whole = 'whole';

    /** The column of the program with this price. */
    public function column(): string
    {
        return match ($this) {
            self::Exam => 'price_per_exam',
            self::Term => 'price_per_term',
            self::Year => 'price_per_year',
            self::Whole => 'price_whole',
        };
    }
}
