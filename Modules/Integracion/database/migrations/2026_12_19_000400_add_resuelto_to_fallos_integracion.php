<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Cola de errores con ciclo resuelto/reabierto (T1.6, DDB
 * integracion.error_carga.resuelto): un error corregido y reprocesado
 * queda marcado para que la administración vea solo lo pendiente.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('integracion_fallos', function (Blueprint $table) {
            $table->boolean('resuelto')->default(false)->after('contexto');
            $table->timestamp('fecha_resolucion')->nullable()->after('resuelto');
            $table->string('resuelto_por', 60)->nullable()->after('fecha_resolucion');
        });
    }

    public function down(): void
    {
        Schema::table('integracion_fallos', function (Blueprint $table) {
            $table->dropColumn(['resuelto', 'fecha_resolucion', 'resuelto_por']);
        });
    }
};
