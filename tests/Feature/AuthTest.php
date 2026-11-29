<?php

namespace Tests\Feature;

use App\Models\User;
use App\Support\Cuit;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

class AuthTest extends TestCase
{
    #[Test]
    public function el_registro_crea_la_empresa_y_su_administrador(): void
    {
        $response = $this->postJson('/api/register', [
            'company_name' => 'Mi Empresa SRL',
            'cuit' => Cuit::make('30', '71234567') ?? Cuit::make('33', '71234567'),
            'name' => 'Ana',
            'email' => 'ana@empresa.test',
            'password' => 'una-clave-segura',
        ]);

        $response->assertCreated()
            ->assertJsonPath('user.role', 'admin')
            ->assertJsonPath('user.company.name', 'Mi Empresa SRL');
        $this->assertNotEmpty($response->json('token'));
    }

    #[Test]
    public function el_registro_rechaza_un_cuit_invalido(): void
    {
        $this->postJson('/api/register', [
            'company_name' => 'X', 'cuit' => '30-12345678-0', 'name' => 'Ana',
            'email' => 'ana@x.test', 'password' => 'una-clave-segura',
        ])->assertUnprocessable()->assertJsonValidationErrors('cuit');
    }

    #[Test]
    public function login_correcto_devuelve_un_token_y_uno_incorrecto_no(): void
    {
        $user = User::factory()->create(['email' => 'eva@test.test']);

        $this->postJson('/api/login', ['email' => 'eva@test.test', 'password' => 'password'])
            ->assertOk()->assertJsonStructure(['token']);

        $this->postJson('/api/login', ['email' => 'eva@test.test', 'password' => 'otra'])
            ->assertUnprocessable();

        $this->assertSame(1, $user->tokens()->count());
    }

    #[Test]
    public function sin_token_no_se_accede_a_la_api(): void
    {
        $this->getJson('/api/invoices')->assertUnauthorized();
    }
}
