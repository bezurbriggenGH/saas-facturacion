<?php

namespace Tests\Unit;

use App\Support\Cuit;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

class CuitTest extends TestCase
{
    #[Test]
    public function acepta_un_cuit_con_digito_verificador_correcto(): void
    {
        $cuit = Cuit::make('20', '12345678');

        $this->assertNotNull($cuit);
        $this->assertTrue(Cuit::isValid($cuit));
        // Con guiones también
        $this->assertTrue(Cuit::isValid(substr($cuit, 0, 2).'-'.substr($cuit, 2, 8).'-'.substr($cuit, 10)));
    }

    #[Test]
    public function rechaza_un_digito_verificador_incorrecto(): void
    {
        $cuit = Cuit::make('20', '12345678');
        $wrong = substr($cuit, 0, 10).(((int) $cuit[10] + 1) % 10);

        $this->assertFalse(Cuit::isValid($wrong));
    }

    #[Test]
    public function rechaza_largos_incorrectos(): void
    {
        $this->assertFalse(Cuit::isValid('2012345678'));
        $this->assertFalse(Cuit::isValid(''));
    }
}
