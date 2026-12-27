<?php

namespace App\Support;

/** Amounts are in pesos with two decimals. Round what is computed, so 0.1 + 0.2 is 0.3. */
class Money
{
    public static function peso(float $amount): string
    {
        return '₱'.number_format($amount, 2);
    }
}
