<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Facturas de cartera (T2.5, RF-CAR-05, DDB cartera.factura).
 *
 * Documento por cobrar emitido en el ERP, persistido por la Fase 1 con
 * clave_unicidad natural (idempotencia de la carga). La Fase 2 añade el
 * estado de gestión (vigente | vencida | pagada | castigada | conciliada)
 * con transiciones controladas en el modelo Factura, y alimenta el aging
 * por factura (RF-CAR-01) a partir de fecha_vencimiento.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('cartera_facturas', function (Blueprint $table) {
            $table->id();
            $table->foreignId('cliente_id')->constrained('cartera_clientes')->cascadeOnDelete();
            $table->string('numero', 40);
            $table->string('serie', 20)->nullable();
            $table->string('tipo', 20)->default('ingreso');
            $table->string('clave_unicidad', 80)->unique();
            $table->date('fecha_emision');
            $table->date('fecha_vencimiento');
            $table->string('moneda', 3)->default('MXN');
            $table->decimal('importe_bruto', 15, 2)->default(0);
            $table->decimal('impuestos', 15, 2)->default(0);
            $table->decimal('total', 15, 2);
            $table->decimal('saldo_pendiente', 15, 2);
            $table->string('estado', 20)->default('vigente');
            $table->date('fecha_carga')->nullable();
            $table->timestamps();

            // RF-CAR-06: índices selectivos para la bandeja y el aging
            $table->index(['cliente_id']);
            $table->index(['fecha_vencimiento']);
            $table->index(['estado']);
            $table->index(['cliente_id', 'estado', 'fecha_vencimiento']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('cartera_facturas');
    }
};
