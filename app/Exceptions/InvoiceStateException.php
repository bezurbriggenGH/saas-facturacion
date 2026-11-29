<?php

namespace App\Exceptions;

use RuntimeException;

/** Operación no permitida en el estado actual de la factura. Se responde con HTTP 409. */
class InvoiceStateException extends RuntimeException {}
