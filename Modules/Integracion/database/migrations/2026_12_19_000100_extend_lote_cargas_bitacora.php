<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Bitácora de cargas alineada con el DDB (T1.7): origen de la carga
 * (batch nocturno, API dirigida o reproceso), fecha de proceso, usuario
 * que la disparó y duración medida.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('integracion_lote_cargas', function (Blueprint $table) {
            $table->string('origen', 20)->default('batch_nocturno')->after('fuente_erp')
                ->comment('batch_nocturno | api_dirigida | reproceso');
            $table->date('fecha_proceso')->nullable()->after('origen');
            $table->timestamp('inicio')->nullable()->after('fecha_proceso');
            $table->timestamp('fin')->nullable()->after('inicio');
            $table->integer('duracion_ms')->nullable()->after('fin');

            $table->index(['origen', 'fecha_proceso']);
        });
    }

    public function down(): void
    {
        Schema::table('integracion_lote_cargas', function (Blueprint $table) {
            $table->dropIndex(['origen', 'fecha_proceso']);
            $table->dropColumn(['origen', 'fecha_proceso', 'inicio', 'fin', 'duracion_ms']);
        });
    }
};
