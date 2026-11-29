<?php

namespace App\Enums;

/** Condición frente al IVA del cliente. */
enum TaxCondition: string
{
    case ResponsableInscripto = 'responsable_inscripto';
    case Monotributo = 'monotributo';
    case ConsumidorFinal = 'consumidor_final';
    case Exento = 'exento';
}
