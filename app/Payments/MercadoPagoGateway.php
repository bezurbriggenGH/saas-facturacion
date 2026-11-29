<?php

namespace App\Payments;

use App\Models\Invoice;
use Illuminate\Http\Client\PendingRequest;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Http;
use UnexpectedValueException;

/**
 * Integración con Mercado Pago (Checkout Pro + webhooks).
 *
 * - createCheckout: crea una "preferencia" y devuelve el link de pago.
 * - fetchPayment: consulta el pago por API con el token de la empresa.
 * - verifySignature: valida el header x-signature con la clave secreta del webhook.
 */
class MercadoPagoGateway implements PaymentGateway
{
    public function __construct(
        private string $accessToken,
        private string $webhookSecret,
        private string $baseUrl = 'https://api.mercadopago.com',
    ) {}

    public function name(): string
    {
        return 'mercadopago';
    }

    public function createCheckout(Invoice $invoice, string $notificationUrl): string
    {
        $response = $this->http()->post('/checkout/preferences', [
            'items' => [[
                'id' => $invoice->uuid,
                'title' => 'Factura N° '.str_pad((string) $invoice->number, 8, '0', STR_PAD_LEFT),
                'quantity' => 1,
                'currency_id' => 'ARS',
                'unit_price' => round($invoice->total_cents / 100, 2),
            ]],
            'external_reference' => $invoice->uuid,
            'notification_url' => $notificationUrl,
        ])->throw();

        return (string) $response->json('init_point');
    }

    public function fetchPayment(string $paymentId): GatewayPayment
    {
        $data = $this->http()->get('/v1/payments/'.rawurlencode($paymentId))->throw()->json();

        if (! is_array($data) || ! isset($data['id'], $data['status'], $data['transaction_amount'])) {
            // Error → la transacción del webhook se revierte y Mercado Pago reintenta.
            throw new UnexpectedValueException('Respuesta inesperada de Mercado Pago al consultar el pago '.$paymentId.'.');
        }

        return new GatewayPayment(
            id: (string) $data['id'],
            status: (string) $data['status'],
            externalReference: $data['external_reference'] ?? null,
            amountCents: (int) round(((float) $data['transaction_amount']) * 100),
        );
    }

    /**
     * Mercado Pago firma cada notificación. El header x-signature trae
     * "ts=<timestamp>,v1=<hash>", y el hash es un HMAC-SHA256 de
     * "id:<data.id>;request-id:<x-request-id>;ts:<ts>;" con la clave secreta.
     */
    public function verifySignature(Request $request): bool
    {
        if ($this->webhookSecret === '') {
            return false;
        }

        $parts = [];
        foreach (explode(',', (string) $request->header('x-signature')) as $pair) {
            [$key, $value] = array_pad(explode('=', trim($pair), 2), 2, '');
            $parts[$key] = $value;
        }
        $ts = $parts['ts'] ?? '';
        $hash = $parts['v1'] ?? '';
        if ($ts === '' || $hash === '') {
            return false;
        }

        $expected = hash_hmac('sha256', self::manifest($request, $ts), $this->webhookSecret);

        return hash_equals($expected, $hash);
    }

    /** Texto que se firma. Si falta un dato, esa parte se omite (así lo arma Mercado Pago). */
    public static function manifest(Request $request, string $ts): string
    {
        $dataId = self::dataId($request);
        $requestId = (string) $request->header('x-request-id');

        $manifest = '';
        if ($dataId !== '') {
            $manifest .= 'id:'.$dataId.';';
        }
        if ($requestId !== '') {
            $manifest .= 'request-id:'.$requestId.';';
        }

        return $manifest.'ts:'.$ts.';';
    }

    /** El id viene en la URL (?data.id=..., que PHP convierte en data_id) o en el cuerpo. */
    public static function dataId(Request $request): string
    {
        $id = (string) ($request->query('data_id') ?? data_get($request->json()->all(), 'data.id', ''));

        // Mercado Pago pide pasar a minúsculas los ids alfanuméricos.
        return ctype_alnum($id) ? strtolower($id) : $id;
    }

    private function http(): PendingRequest
    {
        return Http::baseUrl($this->baseUrl)
            ->withToken($this->accessToken)
            ->acceptJson()
            ->timeout(10)
            ->retry(2, 300, throw: false);
    }
}
