<?php

namespace Tests\Feature;

use App\Enums\Role;
use App\Models\AuditLog;
use App\Tenancy\CurrentTenant;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

class InvoiceLifecycleTest extends TestCase
{
    #[Test]
    public function el_borrador_calcula_subtotal_iva_y_total_con_alicuotas_mixtas(): void
    {
        $user = $this->userWithRole(Role::Admin);
        $id = $this->createDraft($user, [
            ['description' => 'Servicio', 'quantity' => 1, 'unit_price' => '150000', 'tax_rate' => '21'],
            ['description' => 'Libros', 'quantity' => 2, 'unit_price' => '18500.50', 'tax_rate' => '10.5'],
        ]);

        $this->getJson("/api/invoices/{$id}")->assertOk()
            ->assertJsonPath('data.status', 'draft')
            ->assertJsonPath('data.number', null)
            ->assertJsonPath('data.subtotal', '187001.00')
            ->assertJsonPath('data.tax', '35385.11')
            ->assertJsonPath('data.total', '222386.11');
    }

    #[Test]
    public function la_numeracion_es_correlativa_dentro_de_cada_empresa(): void
    {
        $alice = $this->userWithRole(Role::Admin);
        $bob = $this->userWithRole(Role::Admin);

        $a1 = $this->createIssued($alice);
        $b1 = $this->createIssued($bob);
        $a2 = $this->createIssued($alice);

        $this->assertDatabaseHas('invoices', ['id' => $a1, 'number' => 1]);
        $this->assertDatabaseHas('invoices', ['id' => $a2, 'number' => 2]);
        $this->assertDatabaseHas('invoices', ['id' => $b1, 'number' => 1]);
    }

    #[Test]
    public function una_factura_emitida_no_se_puede_modificar_ni_emitir_de_nuevo(): void
    {
        $user = $this->userWithRole(Role::Admin);
        $id = $this->createIssued($user);

        $this->postJson("/api/invoices/{$id}/issue")->assertStatus(409);
        $this->putJson("/api/invoices/{$id}", [
            'customer_id' => $this->customerOf($user->tenant)->id,
            'items' => [['description' => 'Otro', 'quantity' => 1, 'unit_price' => '1', 'tax_rate' => '21']],
        ])->assertStatus(409);
    }

    #[Test]
    public function solo_se_anula_una_factura_emitida_y_queda_registrado_quien_y_por_que(): void
    {
        $user = $this->userWithRole(Role::Admin);
        $draft = $this->createDraft($user);
        $issued = $this->createIssued($user);

        $this->postJson("/api/invoices/{$draft}/void", ['reason' => 'x'])->assertStatus(409);
        $this->postJson("/api/invoices/{$issued}/void", ['reason' => 'Precio mal cargado'])
            ->assertOk()->assertJsonPath('data.status', 'void');

        $log = app(CurrentTenant::class)->run($user->tenant_id, fn () => AuditLog::where('action', 'invoice.voided')->first());
        $this->assertSame($user->id, $log->user_id);
        $this->assertSame('Precio mal cargado', $log->data['reason']);
    }

    #[Test]
    public function el_historial_muestra_cada_paso(): void
    {
        $user = $this->userWithRole(Role::Admin);
        $id = $this->createIssued($user);

        $actions = collect($this->getJson("/api/invoices/{$id}/audit")->assertOk()->json('data'))->pluck('action')->all();

        $this->assertSame(['invoice.created', 'invoice.issued'], $actions);
    }

    #[Test]
    public function valida_los_datos_de_los_renglones(): void
    {
        $user = $this->actingAsUser($this->userWithRole(Role::Admin));
        $customer = $this->customerOf($user->tenant);

        $this->postJson('/api/invoices', [
            'customer_id' => $customer->id,
            'items' => [
                ['description' => 'A', 'quantity' => 0, 'unit_price' => '10', 'tax_rate' => '21'],
                ['description' => 'B', 'quantity' => 1, 'unit_price' => '10.555', 'tax_rate' => '21'],
                ['description' => 'C', 'quantity' => 1, 'unit_price' => '10', 'tax_rate' => '19'],
            ],
        ])->assertUnprocessable()->assertJsonValidationErrors(['items.0.quantity', 'items.1.unit_price', 'items.2.tax_rate']);
    }

    #[Test]
    public function no_se_borra_un_cliente_con_facturas(): void
    {
        $user = $this->userWithRole(Role::Admin);
        $id = $this->createDraft($user);
        $customerId = $this->getJson("/api/invoices/{$id}")->json('data.customer.id');

        $this->deleteJson("/api/customers/{$customerId}")->assertStatus(409);
    }
}
