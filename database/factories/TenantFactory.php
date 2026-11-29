<?php

namespace Database\Factories;

use App\Models\Tenant;
use App\Support\Cuit;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Tenant>
 */
class TenantFactory extends Factory
{
    public function definition(): array
    {
        return [
            'name' => fake()->company(),
            'cuit' => self::validCuit('30'),
        ];
    }

    /** Genera un CUIT con dígito verificador correcto. */
    public static function validCuit(string $prefix): string
    {
        do {
            $cuit = Cuit::make($prefix, (string) fake()->unique()->numberBetween(10_000_000, 99_999_999));
        } while ($cuit === null);

        return $cuit;
    }
}
