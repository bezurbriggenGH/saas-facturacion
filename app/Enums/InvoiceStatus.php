<?php

namespace App\Enums;

/**
 * Ciclo de vida de una factura:
 * borrador → emitida → pagada, o emitida → anulada.
 */
enum InvoiceStatus: string
{
    case Draft = 'draft';
    case Issued = 'issued';
    case Paid = 'paid';
    case Void = 'void';
}
