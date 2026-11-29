<?php

namespace Tests\Unit;

use App\Services\InvoiceCalculator;
use App\Support\Money;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

class InvoiceCalculatorTest extends TestCase
{
    #[Test]
    public function calcula_iva_21_sobre_un_renglon_simple(): void
    {
        // 1 × $1.000,00 + 21% = $1.210,00
        $this->assertSame(
            ['subtotal_cents' => 100000, 'tax_cents' => 21000, 'total_cents' => 121000],
            InvoiceCalculator::line('1', 100000, '21'),
        );
    }

    #[Test]
    public function redondea_el_iva_al_centavo_mitad_hacia_arriba(): void
    {
        // 2 × $18.500,50 = $37.001,00; 10,5% = $3.885,105 → $3.885,11
        $line = InvoiceCalculator::line('2', 1850050, '10.5');

        $this->assertSame(3700100, $line['subtotal_cents']);
        $this->assertSame(388511, $line['tax_cents']);
    }

    #[Test]
    public function acepta_cantidades_con_decimales(): void
    {
        // 1,5 kg × $333,33 = $499,995 → $500,00; 21% = $105,00
        $line = InvoiceCalculator::line('1.5', 33333, '21');

        $this->assertSame(50000, $line['subtotal_cents']);
        $this->assertSame(10500, $line['tax_cents']);
    }

    #[Test]
    public function el_total_es_la_suma_de_los_renglones(): void
    {
        $lines = [
            InvoiceCalculator::line('1', 100000, '21'),
            InvoiceCalculator::line('3', 999, '10.5'),
            InvoiceCalculator::line('1', 5000, '0'),
        ];

        $this->assertSame(
            ['subtotal_cents' => 107997, 'tax_cents' => 21315, 'total_cents' => 129312],
            InvoiceCalculator::totals($lines),
        );
    }

    #[Test]
    public function no_arrastra_errores_de_coma_flotante(): void
    {
        // En coma flotante, 0.1 + 0.2 = 0.30000000000000004
        $this->assertSame(10, Money::toCents('0.1'));
        $this->assertSame(30, Money::toCents('0.1') + Money::toCents('0.2'));
        $this->assertSame(1850050, Money::toCents(18500.50));
        $this->assertSame('1234.05', Money::format(123405));
    }
}
