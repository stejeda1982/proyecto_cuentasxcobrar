<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Versionado de maestros de cliente con fecha de vigencia (T1.12,
 * RF-INT-10): cada cambio relevante (límite de crédito, condición de
 * pago, estado) abre una nueva versión; la anterior se cierra.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('cartera_cliente_versiones', function (Blueprint $table) {
            $table->id();
            $table->foreignId('cliente_id')->constrained('cartera_clientes')->cascadeOnDelete();
            $table->decimal('limite_credito', 15, 2)->nullable();
            $table->string('condicion_pago', 120)->nullable();
            $table->string('estado_credito', 20)->default('activo');
            $table->date('fecha_vigencia');
            $table->date('fecha_fin')->nullable();
            $table->string('origen_cambio', 20)->default('erp'); // 'erp' | 'manual'
            $table->json('datos_erp')->nullable();

            $table->timestamps();

            $table->index(['cliente_id', 'fecha_vigencia']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('cartera_cliente_versiones');
    }
};
