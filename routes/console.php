<?php

use App\Models\Invoice;
use App\Payments\GatewayPayment;
use App\Services\InvoiceService;
use App\Tenancy\CurrentTenant;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Str;

/*
 * Simula que el cliente pagó una factura, para probar la app sin una cuenta de Mercado Pago.
 * Pasa por la misma lógica que un webhook real (InvoiceService::registerPayment).
 */
Artisan::command('pagos:simular {uuid : UUID de la factura} {--monto= : Monto pagado (por defecto, el total)}', function (string $uuid, InvoiceService $invoices, CurrentTenant $currentTenant) {
    $invoice = Invoice::withoutGlobalScopes()->where('uuid', $uuid)->first();
    if ($invoice === null) {
        $this->error('No existe una factura con ese UUID.');

        return 1;
    }

    $amountCents = $this->option('monto') === null
        ? $invoice->total_cents
        : (int) round(((float) $this->option('monto')) * 100);

    $result = $currentTenant->run($invoice->tenant_id, fn () => $invoices->registerPayment(
        $invoice,
        'fake',
        new GatewayPayment('sim-'.Str::random(10), 'approved', $invoice->uuid, $amountCents),
    ));

    $this->info("Resultado: {$result}");

    return 0;
})->purpose('Simula el pago de una factura (pasarela de prueba)');
