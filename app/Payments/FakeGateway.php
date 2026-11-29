<?php

namespace App\Payments;

use App\Models\Invoice;
use Illuminate\Http\Request;
use RuntimeException;

/**
 * Pasarela simulada para usar la app sin una cuenta de Mercado Pago.
 * El pago se simula con el comando: php artisan pagos:simular {uuid}
 */
class FakeGateway implements PaymentGateway
{
    public function name(): string
    {
        return 'fake';
    }

    public function createCheckout(Invoice $invoice, string $notificationUrl): string
    {
        return rtrim((string) config('app.url'), '/').'/pago-simulado/'.$invoice->uuid;
    }

    public function fetchPayment(string $paymentId): GatewayPayment
    {
        throw new RuntimeException('La pasarela simulada no recibe webhooks: usá php artisan pagos:simular.');
    }

    public function verifySignature(Request $request): bool
    {
        return false;
    }
}
