<?php

namespace App\Support\Money;

use Cknow\Money\Money;

/**
 * An amount with an explicit sign, for results that can swing either way (a Saldo): "+1.234,56 €",
 * "−1.234,56 €" with the real minus sign (U+2212) rather than the formatter's hyphen, and no sign for 0.
 */
class SignedMoney
{
    public static function format(Money $money): string
    {
        $sign = match (true) {
            $money->isNegative() => '−',
            $money->isPositive() => '+',
            default => '',
        };

        return $sign.$money->absolute()->format();
    }
}
