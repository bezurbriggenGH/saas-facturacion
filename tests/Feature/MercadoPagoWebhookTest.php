<?php

namespace Tests\Feature;

use App\Enums\Role;
use App\Models\Invoice;
use App\Models\Tenant;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Testing\TestResponse;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

class MercadoPagoWebhookTest extends TestCase
{
    private const SECRET = 'clave-secreta-del-webhook';

    private User $user;

    protected function setUp(): void
    {
        parent::setUp();

        config(['services.payments.driver' => 'mercadopago']);
        $tenant = Tenant::factory()->create([
            'mp_access_token' => 'TEST-token-de-prueba',
            'mp_webhook_secret' => self::SECRET,
        ]);
        $this->user = $this->userWithRole(Role::Admin, $tenant);
    }

    #[Test]
    public function rechaza_una_notificacion_con_firma_invalida(): void
    {
        Http::fake();

        $this->notify($this->user->tenant, '999', secret: 'otra-clave')->assertUnauthorized();

        Http::assertNothingSent();
        $this->assertDatabaseCount('webhook_events', 0);
    }

    #[Test]
    public function un_pago_aprobado_por_el_monto_exacto_marca_la_factura_como_pagada(): void
    {
        $invoice = $this->issuedInvoice();
        $this->fakePayment('555', 'approved', $invoice->uuid, '1210.00');

        $this->notify($this->user->tenant, '555')->assertOk()->assertJsonPath('result', 'paid');

        $this->assertDatabaseHas('invoices', ['id' => $invoice->id, 'status' => 'paid']);
        $this->assertDatabaseHas('payments', ['invoice_id' => $invoice->id, 'provider_payment_id' => '555', 'amount_cents' => 121000]);
        $this->assertDatabaseHas('audit_logs', ['subject_id' => $invoice->id, 'action' => 'invoice.paid', 'user_id' => null]);
    }

    #[Test]
    public function la_misma_notificacion_repetida_se_procesa_una_sola_vez(): void
    {
        $invoice = $this->issuedInvoice();
        $this->fakePayment('555', 'approved', $invoice->uuid, '1210.00');

        $this->notify($this->user->tenant, '555', notificationId: 'n-1')->assertJsonPath('result', 'paid');
        $this->notify($this->user->tenant, '555', notificationId: 'n-1')->assertJsonPath('result', 'duplicate');

        $this->assertDatabaseCount('webhook_events', 1);
        $this->assertDatabaseCount('payments', 1);
        Http::assertSentCount(1);
    }

    #[Test]
    public function un_pago_por_un_monto_distinto_no_marca_la_factura_como_pagada(): void
    {
        $invoice = $this->issuedInvoice();
        $this->fakePayment('556', 'approved', $invoice->uuid, '1.00');

        $this->notify($this->user->tenant, '556')->assertOk()->assertJsonPath('result', 'amount_mismatch');

        $this->assertDatabaseHas('invoices', ['id' => $invoice->id, 'status' => 'issued']);
        $this->assertDatabaseHas('audit_logs', ['subject_id' => $invoice->id, 'action' => 'payment.amount_mismatch']);
    }

    #[Test]
    public function un_pago_pendiente_se_registra_pero_no_cambia_la_factura(): void
    {
        $invoice = $this->issuedInvoice();
        $this->fakePayment('557', 'pending', $invoice->uuid, '1210.00');

        $this->notify($this->user->tenant, '557')->assertJsonPath('result', 'payment_pending');

        $this->assertDatabaseHas('invoices', ['id' => $invoice->id, 'status' => 'issued']);
        $this->assertDatabaseHas('payments', ['provider_payment_id' => '557', 'status' => 'pending']);
    }

    #[Test]
    public function una_empresa_no_puede_cobrar_facturas_de_otra_por_su_webhook(): void
    {
        $other = User::factory()->role(Role::Admin)->create();
        $otherInvoice = $this->issuedInvoice($other);
        // El pago informa la factura de la otra empresa, pero llega al webhook de esta empresa.
        $this->fakePayment('558', 'approved', $otherInvoice->uuid, '1210.00');

        $this->notify($this->user->tenant, '558')->assertOk()->assertJsonPath('result', 'invoice_not_found');

        $this->assertDatabaseHas('invoices', ['id' => $otherInvoice->id, 'status' => 'issued']);
    }

    #[Test]
    public function si_la_consulta_a_mercado_pago_falla_responde_error_para_que_reintente(): void
    {
        $invoice = $this->issuedInvoice();
        Http::fake(['api.mercadopago.com/v1/payments/*' => Http::response(['message' => 'error'], 500)]);

        $this->notify($this->user->tenant, '559')->assertServerError();

        // No quedó registrada: el reintento de Mercado Pago se va a procesar.
        $this->assertDatabaseCount('webhook_events', 0);
        $this->assertDatabaseHas('invoices', ['id' => $invoice->id, 'status' => 'issued']);
    }

    #[Test]
    public function una_respuesta_inesperada_de_mercado_pago_tambien_se_reintenta(): void
    {
        $invoice = $this->issuedInvoice();
        Http::fake(['api.mercadopago.com/v1/payments/*' => Http::response(['otra' => 'cosa'])]);

        $this->notify($this->user->tenant, '560')->assertServerError();

        $this->assertDatabaseCount('webhook_events', 0);
        $this->assertDatabaseHas('invoices', ['id' => $invoice->id, 'status' => 'issued']);
    }

    #[Test]
    public function el_checkout_crea_la_preferencia_con_el_total_y_la_url_del_webhook(): void
    {
        $invoice = $this->issuedInvoice();
        Http::fake(['api.mercadopago.com/checkout/preferences' => Http::response(['init_point' => 'https://mp.test/pagar/abc'], 201)]);

        $this->actingAsUser($this->user);
        $this->postJson("/api/invoices/{$invoice->id}/checkout")
            ->assertOk()
            ->assertJsonPath('provider', 'mercadopago')
            ->assertJsonPath('checkout_url', 'https://mp.test/pagar/abc');

        Http::assertSent(fn ($request) => $request->hasHeader('Authorization', 'Bearer TEST-token-de-prueba')
            && $request['external_reference'] === $invoice->uuid
            && $request['items'][0]['unit_price'] == 1210
            && str_ends_with($request['notification_url'], '/api/webhooks/mercadopago/'.$this->user->tenant_id));
    }

    #[Test]
    public function las_credenciales_se_guardan_encriptadas(): void
    {
        $raw = DB::table('tenants')->where('id', $this->user->tenant_id)->value('mp_access_token');

        $this->assertNotSame('TEST-token-de-prueba', $raw);
        $this->assertSame('TEST-token-de-prueba', $this->user->tenant->fresh()->mp_access_token);
    }

    private function issuedInvoice(?User $user = null): Invoice
    {
        $user ??= $this->user;
        $id = $this->createIssued($user);

        return Invoice::withoutGlobalScopes()->findOrFail($id);
    }

    private function fakePayment(string $id, string $status, string $externalReference, string $amount): void
    {
        Http::fake(["api.mercadopago.com/v1/payments/{$id}" => Http::response([
            'id' => (int) $id,
            'status' => $status,
            'external_reference' => $externalReference,
            'transaction_amount' => (float) $amount,
        ])]);
    }

    /** Envía una notificación firmada como lo hace Mercado Pago. */
    private function notify(Tenant $tenant, string $paymentId, string $secret = self::SECRET, string $notificationId = 'notif-1'): TestResponse
    {
        $ts = (string) now()->getTimestampMs();
        $requestId = 'req-'.$notificationId;
        $hash = hash_hmac('sha256', "id:{$paymentId};request-id:{$requestId};ts:{$ts};", $secret);

        return $this->postJson(
            "/api/webhooks/mercadopago/{$tenant->id}?data.id={$paymentId}&type=payment",
            ['id' => $notificationId, 'type' => 'payment', 'action' => 'payment.updated', 'data' => ['id' => $paymentId]],
            ['x-signature' => "ts={$ts},v1={$hash}", 'x-request-id' => $requestId],
        );
    }
}
