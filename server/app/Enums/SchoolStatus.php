<?php

namespace App\Enums;

enum SchoolStatus: string
{
    case Active = 'active';
    case OpeningSoon = 'opening_soon';
    case Inactive = 'inactive';
}
