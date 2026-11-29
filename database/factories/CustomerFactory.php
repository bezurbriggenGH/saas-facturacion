<?php

namespace Database\Factories;

use App\Enums\TaxCondition;
use App\Models\Customer;
use App\Models\Tenant;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Customer>
 */
class CustomerFactory extends Factory
{
    public function definition(): array
    {
        return [
            'tenant_id' => Tenant::factory(),
            'name' => fake()->company(),
            'tax_id' => TenantFactory::validCuit('30'),
            'tax_condition' => TaxCondition::ResponsableInscripto,
            'email' => fake()->companyEmail(),
        ];
    }

    public function forTenant(Tenant $tenant): static
    {
        return $this->state(fn () => ['tenant_id' => $tenant->id]);
    }
}
