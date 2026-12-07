<?php

namespace App\Support;

// money is added up in whole centavos, so 0.1 + 0.2 is never 0.30000000000000004
class Cents
{
    public static function from(float|int|string|null $pesos): int
    {
        return (int) round((float) $pesos * 100);
    }

    public static function toPesos(int $cents): string
    {
        return number_format($cents / 100, 2, '.', '');
    }

    // "₱1,250.00" for messages
    public static function label(int $cents): string
    {
        return '₱' . number_format($cents / 100, 2);
    }
}
