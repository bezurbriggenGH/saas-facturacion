<?php

namespace App\Support;

/**
 * Conversión entre pesos (texto con hasta 2 decimales) y centavos (entero).
 * Se usa bcmath para que "0.1 + 0.2" no termine en 0.30000000000000004.
 */
final class Money
{
    public static function toCents(string|int|float $amount): int
    {
        return (int) bcmul(self::decimalString($amount), '100', 0);
    }

    public static function format(int $cents): string
    {
        $sign = $cents < 0 ? '-' : '';
        $cents = abs($cents);

        return $sign.intdiv($cents, 100).'.'.str_pad((string) ($cents % 100), 2, '0', STR_PAD_LEFT);
    }

    public static function decimalString(string|int|float $value): string
    {
        return is_float($value) ? number_format($value, 6, '.', '') : (string) $value;
    }
}
