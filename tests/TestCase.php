<?php

namespace Tests;

use App\Enums\Role;
use App\Models\Customer;
use App\Models\Tenant;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Foundation\Testing\TestCase as BaseTestCase;
use Laravel\Sanctum\Sanctum;

abstract class TestCase extends BaseTestCase
{
    use RefreshDatabase;

    protected function userWithRole(Role $role, ?Tenant $tenant = null): User
    {
        return User::factory()->forTenant($tenant ?? Tenant::factory()->create())->role($role)->create();
    }

    protected function actingAsUser(User $user): User
    {
        Sanctum::actingAs($user);

        return $user;
    }

    protected function customerOf(Tenant $tenant): Customer
    {
        return Customer::factory()->forTenant($tenant)->create();
    }

    /**
     * Crea una factura en borrador por la API, como el usuario dado.
     *
     * @param  list<array<string, mixed>>|null  $items
     */
    protected function createDraft(User $user, ?array $items = null): int
    {
        $this->actingAsUser($user);

        return $this->postJson('/api/invoices', [
            'customer_id' => $this->customerOf($user->tenant)->id,
            'items' => $items ?? [
                ['description' => 'Servicio', 'quantity' => 1, 'unit_price' => '1000.00', 'tax_rate' => '21'],
            ],
        ])->assertCreated()->json('data.id');
    }

    /** Crea y emite una factura por la API. */
    protected function createIssued(User $user, ?array $items = null): int
    {
        $id = $this->createDraft($user, $items);
        $this->postJson("/api/invoices/{$id}/issue")->assertOk();

        return $id;
    }
}
