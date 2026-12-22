<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Trazabilidad de la escalada de niveles de cobranza (Fase 2, T2.2,
 * RF-CAR-02): cada vez que el recálculo del aging mueve una factura de
 * nivel (N0-N4) se registra la transición con su contexto para que la
 * administración pueda auditar cuándo y por qué una cuenta escaló o
 * descendió de nivel.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('cartera_transiciones_nivel', function (Blueprint $table) {
            $table->id();
            $table->foreignId('factura_id')->constrained('cartera_facturas')->onDelete('cascade');
            $table->string('nivel_anterior', 4); // nivel almacenado antes del recálculo (N0 al iniciar)
            $table->string('nivel_nuevo', 4); // nivel que corresponde tras el recálculo
            $table->integer('dias_vencidos'); // antigüedad al momento de la transición
            $table->string('bucket_aging', 12); // bucket vigente al momento (RF-CAR-01)
            $table->decimal('saldo_pendiente', 15, 2); // saldo en riesgo al momento
            $table->string('origen', 20)->default('recalculo'); // recalculo|manual|carga_erp
            $table->timestamps();

            // Consultas de auditoría: línea de nivel de una factura y
            // reportes por nivel u origen (T2.6, T2.8).
            $table->index(['factura_id', 'created_at']);
            $table->index('nivel_nuevo');
            $table->index('origen');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('cartera_transiciones_nivel');
    }
};
