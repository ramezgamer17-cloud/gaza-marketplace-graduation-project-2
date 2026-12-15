<?php

namespace App\Support;

class Money
{
    public static function roundedLineTotal(float|string $price, int $quantity): float
    {
        $cents = (int) round((float) $price * 100) * $quantity;

        // Round once per product, with quarter-shekel ties going up.
        return intdiv($cents + 25, 50) / 2;
    }

    /**
     * تنسيق المبالغ بالشيكل بصيغة عربية مقروءة
     * (رمز ₪ غير مدعوم في خط Cairo فيظهر مربعًا فارغًا).
     */
    public static function format(float|int|string|null $value, bool $withCurrency = true): string
    {
        $formatted = number_format((float) $value, 2);

        return $withCurrency ? $formatted.' شيكل' : $formatted;
    }
}
