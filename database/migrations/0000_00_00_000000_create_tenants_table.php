<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Cada tenant es una empresa cliente del SaaS. Todas las tablas de negocio
 * guardan tenant_id, así cada empresa ve solamente sus propios datos.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('tenants', function (Blueprint $table) {
            $table->id();
            $table->string('name');
            $table->string('cuit', 13)->unique();
            // Credenciales de la pasarela de pago de cada empresa: se guardan encriptadas (ver el cast en Tenant).
            $table->text('mp_access_token')->nullable();
            $table->text('mp_webhook_secret')->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('tenants');
    }
};
