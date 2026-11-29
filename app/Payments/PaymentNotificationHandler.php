<?php

namespace App\Payments;

use App\Models\Invoice;
use App\Models\WebhookEvent;
use App\Services\InvoiceService;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\DB;

/**
 * Procesa una notificación de pago ya verificada.
 *
 * - Idempotente: si la misma notificación llega dos veces, la segunda se ignora.
 * - No confía en el cuerpo del webhook: consulta el pago a la pasarela.
 * - Si la consulta falla, la transacción se revierte y la respuesta es un error,
 *   así la pasarela reintenta más tarde.
 */
class PaymentNotificationHandler
{
    public function __construct(private InvoiceService $invoices) {}

    /** @param  array<string, mixed>  $payload */
    public function handle(PaymentGateway $gateway, string $eventId, string $type, array $payload, ?string $paymentId): string
    {
        try {
            return DB::transaction(function () use ($gateway, $eventId, $type, $payload, $paymentId) {
                $event = WebhookEvent::create([
                    'provider' => $gateway->name(),
                    'event_id' => $eventId,
                    'payload' => $payload,
                ]);

                $result = $this->process($gateway, $type, $paymentId);
                $event->update(['result' => $result]);

                return $result;
            });
        } catch (UniqueConstraintViolationException) {
            return 'duplicate';
        }
    }

    private function process(PaymentGateway $gateway, string $type, ?string $paymentId): string
    {
        if ($type !== 'payment' || $paymentId === null || $paymentId === '') {
            return 'ignored';
        }

        $payment = $gateway->fetchPayment($paymentId);

        // El filtro por empresa está activo: solo se encuentra una factura de la empresa de la URL.
        $invoice = $payment->externalReference === null
            ? null
            : Invoice::where('uuid', $payment->externalReference)->first();

        if ($invoice === null) {
            return 'invoice_not_found';
        }

        return $this->invoices->registerPayment($invoice, $gateway->name(), $payment);
    }
}
