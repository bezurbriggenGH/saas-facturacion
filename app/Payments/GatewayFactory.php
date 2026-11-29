<?php

namespace App\Payments;

use App\Models\Tenant;

/**
 * Cada empresa cobra con su propia cuenta de Mercado Pago. Si la empresa no
 * cargó credenciales, o la app corre en modo simulado, se usa FakeGateway.
 */
class GatewayFactory
{
    public function forTenant(Tenant $tenant): PaymentGateway
    {
        if (config('services.payments.driver') !== 'mercadopago' || ! $tenant->hasPaymentCredentials()) {
            return new FakeGateway;
        }

        return new MercadoPagoGateway(
            $tenant->mp_access_token,
            $tenant->mp_webhook_secret,
            (string) config('services.mercadopago.base_url'),
        );
    }
}
