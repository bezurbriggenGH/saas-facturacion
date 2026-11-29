<?php

namespace App\Http\Controllers;

use App\Models\Tenant;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class PaymentSettingsController extends Controller
{
    /** Guarda las credenciales de Mercado Pago de la empresa (se guardan encriptadas). */
    public function update(Request $request): JsonResponse
    {
        $data = $request->validate([
            'access_token' => ['required', 'string', 'max:255'],
            'webhook_secret' => ['required', 'string', 'max:255'],
        ]);

        Tenant::findOrFail($request->user()->tenant_id)->update([
            'mp_access_token' => $data['access_token'],
            'mp_webhook_secret' => $data['webhook_secret'],
        ]);

        return response()->json([
            'message' => 'Credenciales guardadas.',
            'webhook_url' => route('webhooks.mercadopago', ['tenant' => $request->user()->tenant_id]),
        ]);
    }
}
