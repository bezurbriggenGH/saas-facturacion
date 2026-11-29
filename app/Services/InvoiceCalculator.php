<?php

namespace App\Services;

use App\Support\Money;

/**
 * Cálculo de importes de factura en centavos.
 *
 * Regla: el subtotal y el IVA se redondean por renglón (al centavo, mitad hacia
 * arriba) y el total de la factura es la suma de los renglones. Así el total
 * siempre coincide con lo que se ve impreso línea por línea.
 */
final class InvoiceCalculator
{
    public const TAX_RATES = ['0', '10.5', '21', '27'];

    /**
     * @return array{subtotal_cents: int, tax_cents: int, total_cents: int}
     */
    public static function line(string|int|float $quantity, int $unitPriceCents, string|int|float $taxRate): array
    {
        $quantity = Money::decimalString($quantity);
        $taxRate = Money::decimalString($taxRate);

        $subtotal = self::roundHalfUp(bcmul($quantity, (string) $unitPriceCents, 6));
        $tax = self::roundHalfUp(bcdiv(bcmul((string) $subtotal, $taxRate, 6), '100', 6));

        return [
            'subtotal_cents' => $subtotal,
            'tax_cents' => $tax,
            'total_cents' => $subtotal + $tax,
        ];
    }

    /**
     * @param  iterable<array{subtotal_cents: int, tax_cents: int, total_cents: int}>  $lines
     * @return array{subtotal_cents: int, tax_cents: int, total_cents: int}
     */
    public static function totals(iterable $lines): array
    {
        $totals = ['subtotal_cents' => 0, 'tax_cents' => 0, 'total_cents' => 0];
        foreach ($lines as $line) {
            $totals['subtotal_cents'] += $line['subtotal_cents'];
            $totals['tax_cents'] += $line['tax_cents'];
            $totals['total_cents'] += $line['total_cents'];
        }

        return $totals;
    }

    /** Redondeo al entero, mitad hacia arriba. Solo para valores no negativos. */
    public static function roundHalfUp(string $value): int
    {
        return (int) bcadd($value, '0.5', 0);
    }
}
