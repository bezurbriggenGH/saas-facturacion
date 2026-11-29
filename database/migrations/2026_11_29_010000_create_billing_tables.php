<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Tablas de facturación. Los montos se guardan en centavos (enteros) para no
 * arrastrar errores de redondeo de los números con coma flotante.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('customers', function (Blueprint $table) {
            $table->id();
            $table->foreignId('tenant_id')->constrained()->cascadeOnDelete();
            $table->string('name');
            $table->string('tax_id', 13)->nullable(); // CUIT o DNI
            $table->string('tax_condition'); // responsable_inscripto | monotributo | consumidor_final | exento
            $table->string('email')->nullable();
            $table->timestamps();

            $table->index(['tenant_id', 'name']);
        });

        Schema::create('invoices', function (Blueprint $table) {
            $table->id();
            $table->uuid('uuid')->unique(); // identificador público (se manda a la pasarela de pago)
            $table->foreignId('tenant_id')->constrained()->cascadeOnDelete();
            $table->foreignId('customer_id')->constrained()->restrictOnDelete();
            $table->foreignId('created_by')->constrained('users');
            $table->unsignedInteger('number')->nullable(); // correlativo por empresa, se asigna al emitir
            $table->string('status'); // draft | issued | paid | void
            $table->date('issued_at')->nullable();
            $table->date('due_at')->nullable();
            $table->bigInteger('subtotal_cents')->default(0);
            $table->bigInteger('tax_cents')->default(0);
            $table->bigInteger('total_cents')->default(0);
            $table->timestamps();

            $table->unique(['tenant_id', 'number']);
            $table->index(['tenant_id', 'status']);
        });

        Schema::create('invoice_items', function (Blueprint $table) {
            $table->id();
            $table->foreignId('invoice_id')->constrained()->cascadeOnDelete();
            $table->string('description');
            $table->decimal('quantity', 12, 3);
            $table->bigInteger('unit_price_cents');
            $table->decimal('tax_rate', 5, 2); // 0, 10.5, 21 o 27
            $table->bigInteger('subtotal_cents');
            $table->bigInteger('tax_cents');
            $table->bigInteger('total_cents');
            $table->timestamps();
        });

        Schema::create('payments', function (Blueprint $table) {
            $table->id();
            $table->foreignId('tenant_id')->constrained()->cascadeOnDelete();
            $table->foreignId('invoice_id')->constrained()->cascadeOnDelete();
            $table->string('provider'); // mercadopago | fake
            $table->string('provider_payment_id');
            $table->string('status'); // approved | pending | rejected | ...
            $table->bigInteger('amount_cents');
            $table->timestamps();

            $table->unique(['provider', 'provider_payment_id']);
        });

        // Idempotencia: cada notificación de la pasarela se procesa una sola vez, aunque llegue repetida.
        Schema::create('webhook_events', function (Blueprint $table) {
            $table->id();
            $table->string('provider');
            $table->string('event_id');
            $table->json('payload');
            $table->string('result')->nullable();
            $table->timestamps();

            $table->unique(['provider', 'event_id']);
        });

        // Trazabilidad: quién hizo qué sobre cada factura y cuándo.
        Schema::create('audit_logs', function (Blueprint $table) {
            $table->id();
            $table->foreignId('tenant_id')->constrained()->cascadeOnDelete();
            $table->foreignId('user_id')->nullable()->constrained()->nullOnDelete(); // null = sistema (webhook)
            $table->string('action'); // invoice.issued, invoice.paid, invoice.voided, ...
            $table->morphs('subject');
            $table->json('data')->nullable();
            $table->timestamp('created_at')->useCurrent();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('audit_logs');
        Schema::dropIfExists('webhook_events');
        Schema::dropIfExists('payments');
        Schema::dropIfExists('invoice_items');
        Schema::dropIfExists('invoices');
        Schema::dropIfExists('customers');
    }
};
