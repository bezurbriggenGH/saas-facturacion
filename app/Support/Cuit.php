<?php

namespace App\Support;

/**
 * Validación del CUIT/CUIL argentino con su dígito verificador (módulo 11).
 */
final class Cuit
{
    private const WEIGHTS = [5, 4, 3, 2, 7, 6, 5, 4, 3, 2];

    public static function normalize(string $value): string
    {
        return preg_replace('/\D/', '', $value) ?? '';
    }

    public static function isValid(string $value): bool
    {
        $digits = self::normalize($value);
        if (strlen($digits) !== 11) {
            return false;
        }

        $check = self::checkDigit(substr($digits, 0, 10));

        return $check !== null && (int) $digits[10] === $check;
    }

    /**
     * Dígito verificador de los primeros 10 dígitos. Devuelve null cuando el
     * resultado es 10: esa combinación no es válida y AFIP/ARCA cambia el prefijo.
     */
    public static function checkDigit(string $firstTen): ?int
    {
        $sum = 0;
        foreach (self::WEIGHTS as $i => $weight) {
            $sum += (int) $firstTen[$i] * $weight;
        }

        $result = 11 - ($sum % 11);

        return match ($result) {
            11 => 0,
            10 => null,
            default => $result,
        };
    }

    /** Arma un CUIT válido a partir de un prefijo (20, 27, 30...) y un DNI de 8 dígitos. */
    public static function make(string $prefix, string $dni): ?string
    {
        $base = $prefix.str_pad($dni, 8, '0', STR_PAD_LEFT);
        $check = self::checkDigit($base);

        return $check === null ? null : $base.$check;
    }
}
