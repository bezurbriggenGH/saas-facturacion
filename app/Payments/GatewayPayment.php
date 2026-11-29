<?php

namespace App\Payments;

/** Pago tal como lo informa la pasarela, ya normalizado a centavos. */
final class GatewayPayment
{
    public function __construct(
        public readonly string $id,
        public readonly string $status,
        public readonly ?string $externalReference,
        public readonly int $amountCents,
    ) {}
}
