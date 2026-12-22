<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Facturas de cartera (Fase 2, RF-CAR-01/02/05): el documento que se
 * gestiona y envejece por factura. Llega del ERP con folio único
 * (folio_erp, UPSERT idempotente) y se denormalizan estado, bucket de
 * aging, nivel de cobranza y días de vencida para que la bandeja
 * priorizada (RF-CAR-03) consulte por índice sin recalcular en cada
 * lectura (RF-CAR-06, T2.6).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('cartera_facturas', function (Blueprint $table) {
            $table->id();
            $table->foreignId('cliente_id')->constrained('cartera_clientes')->onDelete('cascade');
            $table->string('folio'); // folio visible del documento en el ERP
            $table->string('folio_erp')->unique(); // clave única del ERP (idempotencia de cargas)
            $table->string('servicio')->nullable(); // servicio del cliente: desglose de la ficha (RF-CAR-04)
            $table->decimal('monto_total', 15, 2);
            $table->decimal('saldo_pendiente', 15, 2);
            $table->string('moneda', 8)->default('MXN');
            $table->date('fecha_emision');
            $table->date('fecha_vencimiento'); // base del aging por factura (RF-CAR-01)
            $table->string('estado', 20)->default('vigente'); // vigente|vencida|castigada|conciliada (RF-CAR-05)
            $table->string('nivel_cobranza', 4)->default('N0'); // N0..N4 (RF-CAR-02)
            $table->integer('dias_vencidos')->default(0); // cache del último recálculo programado
            $table->string('bucket_aging', 12)->default('0-30'); // 0-30|31-60|61-90|91-180|+180
            $table->timestamp('fecha_calculo')->nullable(); // última ejecución del recálculo
            $table->timestamps();

            // Índices selectivos de la bandeja priorizada y la ficha (T2.6)
            $table->index(['cliente_id', 'estado']);
            $table->index(['estado', 'fecha_vencimiento']);
            $table->index('nivel_cobranza');
            $table->index('bucket_aging');
            $table->index('saldo_pendiente');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('cartera_facturas');
    }
};
