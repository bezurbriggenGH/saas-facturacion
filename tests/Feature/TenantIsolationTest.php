<?php

namespace Tests\Feature;

use App\Enums\Role;
use App\Models\Customer;
use App\Models\Invoice;
use App\Tenancy\CurrentTenant;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

/**
 * La garantía central de un SaaS multi-tenant: ninguna empresa puede ver ni
 * tocar datos de otra, ni siquiera conociendo los ids.
 */
class TenantIsolationTest extends TestCase
{
    #[Test]
    public function cada_empresa_lista_solo_sus_facturas(): void
    {
        $alice = $this->userWithRole(Role::Admin);
        $bob = $this->userWithRole(Role::Admin);
        $this->createDraft($alice);
        $this->createDraft($alice);
        $this->createDraft($bob);

        $this->actingAsUser($alice);
        $this->getJson('/api/invoices')->assertOk()->assertJsonCount(2, 'data');

        $this->actingAsUser($bob);
        $this->getJson('/api/invoices')->assertOk()->assertJsonCount(1, 'data');
    }

    #[Test]
    public function una_factura_de_otra_empresa_responde_404(): void
    {
        $alice = $this->userWithRole(Role::Admin);
        $bob = $this->userWithRole(Role::Admin);
        $bobInvoice = $this->createDraft($bob);

        $this->actingAsUser($alice);
        $this->getJson("/api/invoices/{$bobInvoice}")->assertNotFound();
        $this->postJson("/api/invoices/{$bobInvoice}/issue")->assertNotFound();
        $this->getJson("/api/invoices/{$bobInvoice}/audit")->assertNotFound();

        $this->assertDatabaseHas('invoices', ['id' => $bobInvoice, 'status' => 'draft']);
    }

    #[Test]
    public function no_se_puede_modificar_ni_borrar_un_cliente_de_otra_empresa(): void
    {
        $alice = $this->userWithRole(Role::Admin);
        $bob = $this->userWithRole(Role::Admin);
        $bobCustomer = $this->customerOf($bob->tenant);

        $this->actingAsUser($alice);
        $this->putJson("/api/customers/{$bobCustomer->id}", ['name' => 'Hackeado', 'tax_condition' => 'consumidor_final'])
            ->assertNotFound();
        $this->deleteJson("/api/customers/{$bobCustomer->id}")->assertNotFound();

        $this->assertDatabaseHas('customers', ['id' => $bobCustomer->id, 'name' => $bobCustomer->name]);
    }

    #[Test]
    public function no_se_puede_facturar_a_un_cliente_de_otra_empresa(): void
    {
        $alice = $this->userWithRole(Role::Admin);
        $bob = $this->userWithRole(Role::Admin);
        $bobCustomer = $this->customerOf($bob->tenant);

        $this->actingAsUser($alice);
        $this->postJson('/api/invoices', [
            'customer_id' => $bobCustomer->id,
            'items' => [['description' => 'X', 'quantity' => 1, 'unit_price' => '10', 'tax_rate' => '21']],
        ])->assertUnprocessable()->assertJsonValidationErrors('customer_id');
    }

    #[Test]
    public function un_usuario_no_ve_los_usuarios_de_otra_empresa(): void
    {
        $alice = $this->userWithRole(Role::Admin);
        $this->userWithRole(Role::Vendedor, $alice->tenant);
        $this->userWithRole(Role::Admin); // otra empresa

        $this->actingAsUser($alice);
        $this->getJson('/api/users')->assertOk()->assertJsonCount(2, 'data');
    }

    #[Test]
    public function sin_empresa_activa_las_consultas_no_devuelven_nada(): void
    {
        $alice = $this->userWithRole(Role::Admin);
        $this->customerOf($alice->tenant);

        // Falla cerrado: si se olvida fijar la empresa, no se filtran datos de todas.
        app(CurrentTenant::class)->set(null);
        $this->assertSame(0, Customer::count());
        $this->assertSame(1, app(CurrentTenant::class)->run($alice->tenant_id, fn () => Customer::count()));
        $this->assertSame(0, Invoice::count());
    }
}
