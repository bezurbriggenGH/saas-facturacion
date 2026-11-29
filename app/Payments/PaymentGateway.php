<?php

namespace App\Payments;

use App\Models\Invoice;
use Illuminate\Http\Request;

/**
 * Contrato que cumple cada pasarela de pago. El resto del sistema solo conoce
 * esta interfaz, así que sumar otra pasarela (por ejemplo Stripe) no cambia
 * la lógica de facturas ni de webhooks.
 */
interface PaymentGateway
{
    public function name(): string;

    /** Crea el link de pago de la factura y devuelve la URL a la que se envía al cliente. */
    public function createCheckout(Invoice $invoice, string $notificationUrl): string;

    /** Consulta el pago a la pasarela. Nunca se confía en los datos que llegan en el webhook. */
    public function fetchPayment(string $paymentId): GatewayPayment;

    /** Verifica que la notificación venga realmente de la pasarela (firma HMAC). */
    public function verifySignature(Request $request): bool;
}
