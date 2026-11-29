<?php

namespace App\Http\Controllers;

use App\Models\Tenant;
use App\Payments\GatewayFactory;
use App\Payments\PaymentNotificationHandler;
use App\Tenancy\CurrentTenant;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * Recibe las notificaciones de Mercado Pago. La URL incluye el id de la
 * empresa, porque cada empresa tiene su propia cuenta y su propia clave
 * secreta. Sin una firma válida no se procesa nada.
 */
class MercadoPagoWebhookController extends Controller
{
    public function __invoke(
        Request $request,
        int $tenant,
        GatewayFactory $gateways,
        PaymentNotificationHandler $handler,
        CurrentTenant $currentTenant,
    ): JsonResponse {
        $company = Tenant::find($tenant);
        $gateway = $company ? $gateways->forTenant($company) : null;

        // Misma respuesta si la empresa no existe o si la firma es inválida: no se revela cuál de las dos falló.
        if ($gateway === null || ! $gateway->verifySignature($request)) {
            return response()->json(['message' => 'Firma inválida.'], 401);
        }

        $payload = $request->json()->all();
        $eventId = (string) ($payload['id'] ?? $request->header('x-request-id', ''));
        if ($eventId === '') {
            return response()->json(['message' => 'Notificación sin identificador.'], 400);
        }

        $type = (string) ($payload['type'] ?? $request->query('type', ''));
        $paymentId = data_get($payload, 'data.id') ?? $request->query('data_id');

        $currentTenant->set($company->id);
        $result = $handler->handle($gateway, $eventId, $type, $payload, $paymentId === null ? null : (string) $paymentId);

        return response()->json(['result' => $result]);
    }
}
