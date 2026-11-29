<?php

namespace Tests\Feature;

use App\Enums\Role;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

/** Control de acceso por roles: cada rol puede hacer solo lo suyo. */
class RbacTest extends TestCase
{
    #[Test]
    public function el_vendedor_no_puede_anular_facturas_ni_ver_reportes_ni_gestionar_usuarios(): void
    {
        $seller = $this->userWithRole(Role::Vendedor);
        $invoice = $this->createIssued($seller);

        $this->postJson("/api/invoices/{$invoice}/void", ['reason' => 'error'])->assertForbidden();
        $this->getJson('/api/reports/sales?from=2026-01-01&to=2026-12-31')->assertForbidden();
        $this->getJson('/api/users')->assertForbidden();
        $this->putJson('/api/settings/payments', ['access_token' => 'x', 'webhook_secret' => 'y'])->assertForbidden();

        $this->assertDatabaseHas('invoices', ['id' => $invoice, 'status' => 'issued']);
    }

    #[Test]
    public function el_contador_puede_anular_y_ver_reportes_pero_no_gestionar_clientes(): void
    {
        $accountant = $this->userWithRole(Role::Contador);
        $invoice = $this->createIssued($accountant);

        $this->postJson("/api/invoices/{$invoice}/void", ['reason' => 'Error de carga'])->assertOk();
        $this->getJson('/api/reports/sales?from=2026-01-01&to=2026-12-31')->assertOk();
        $this->postJson('/api/customers', ['name' => 'Nuevo', 'tax_condition' => 'consumidor_final'])->assertForbidden();
    }

    #[Test]
    public function el_vendedor_puede_cargar_clientes(): void
    {
        $this->actingAsUser($this->userWithRole(Role::Vendedor));

        $this->postJson('/api/customers', ['name' => 'Kiosco Pepe', 'tax_condition' => 'consumidor_final'])
            ->assertCreated();
    }

    #[Test]
    public function el_admin_crea_usuarios_en_su_propia_empresa(): void
    {
        $admin = $this->actingAsUser($this->userWithRole(Role::Admin));

        $this->postJson('/api/users', [
            'name' => 'Carla', 'email' => 'carla@test.test', 'password' => 'una-clave-segura', 'role' => 'contador',
        ])->assertCreated();

        $this->assertDatabaseHas('users', ['email' => 'carla@test.test', 'tenant_id' => $admin->tenant_id, 'role' => 'contador']);
    }

    #[Test]
    public function me_devuelve_los_permisos_del_rol(): void
    {
        $this->actingAsUser($this->userWithRole(Role::Vendedor));

        $permissions = $this->getJson('/api/me')->assertOk()->json('permissions');

        $this->assertContains('invoices.create', $permissions);
        $this->assertNotContains('invoices.void', $permissions);
    }
}
