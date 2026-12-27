<?php

namespace App\Enums;

/** The highest school someone finished. */
enum Education: string
{
    case HighSchool = 'high_school';
    case Vocational = 'vocational';
    case Bachelor = 'bachelor';
    case Master = 'master';
    case Doctorate = 'doctorate';
}
