<?php

namespace Database\Seeders;

use App\Enums\Role;
use App\Models\Customer;
use App\Models\Tenant;
use App\Models\User;
use App\Payments\GatewayPayment;
use App\Services\InvoiceService;
use App\Tenancy\CurrentTenant;
use Illuminate\Database\Seeder;

/**
 * Datos de demostración para desarrollo local: dos empresas con sus usuarios,
 * clientes y facturas. Contraseña de todos los usuarios: "password".
 */
class DatabaseSeeder extends Seeder
{
    public function run(InvoiceService $invoices, CurrentTenant $currentTenant): void
    {
        foreach (['norte' => 'Distribuidora Norte SRL', 'sur' => 'Servicios Sur SA'] as $slug => $name) {
            $tenant = Tenant::factory()->create(['name' => $name]);

            $users = [];
            foreach (Role::cases() as $role) {
                $users[$role->value] = User::factory()->forTenant($tenant)->role($role)->create([
                    'name' => ucfirst($role->value).' '.ucfirst($slug),
                    'email' => "{$role->value}@{$slug}.test",
                ]);
            }

            $currentTenant->run($tenant->id, function () use ($tenant, $users, $invoices) {
                $customers = Customer::factory()->count(3)->forTenant($tenant)->create();

                foreach ($customers as $i => $customer) {
                    $invoice = $invoices->createDraft($users['vendedor'], $customer, [
                        ['description' => 'Servicio mensual', 'quantity' => 1, 'unit_price' => 150000, 'tax_rate' => '21'],
                        ['description' => 'Libros técnicos', 'quantity' => 2, 'unit_price' => 18500.50, 'tax_rate' => '10.5'],
                    ]);

                    if ($i >= 1) {
                        $invoices->issue($users['contador'], $invoice);
                    }
                    if ($i === 2) {
                        $invoices->registerPayment($invoice, 'fake', new GatewayPayment('seed-'.$invoice->id, 'approved', $invoice->uuid, $invoice->total_cents));
                    }
                }
            });
        }
    }
}
