<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Usuario que dispara reprocesos/consultas dirigidas (RF-INT-08):
 * columna usuario_id en la bitácora de cargas. FK portable a
 * seguridad.usuarios (PG) / seguridad_usuarios (SQLite).
 */
if (! function_exists('usuarioTablaSeguridad')) {
    function usuarioTablaSeguridad(): string
    {
        $driver = Schema::getConnection()->getDriverName();

        return $driver === 'sqlite' ? 'seguridad_usuarios' : 'seguridad.usuarios';
    }
}

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('integracion_lote_cargas', function (Blueprint $table) {
            $table->foreignId('usuario_id')->nullable()
                ->after('fecha_proceso')
                ->constrained(usuarioTablaSeguridad())
                ->nullOnDelete();
        });
    }

    public function down(): void
    {
        Schema::table('integracion_lote_cargas', function (Blueprint $table) {
            $table->dropForeign(['usuario_id']);
            $table->dropColumn('usuario_id');
        });
    }
};
