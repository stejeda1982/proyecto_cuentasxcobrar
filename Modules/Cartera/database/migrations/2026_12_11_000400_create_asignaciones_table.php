<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Nombre de tabla portable: calificado en PostgreSQL y plano en
 * SQLite, que no soporta esquemas (helper local de la migración).
 */
if (! function_exists('nombreTablaAsignacion')) {
    function nombreTablaAsignacion(string $esquema, string $tabla): string
    {
        $driver = Schema::getConnection()->getDriverName();

        return $driver === 'sqlite' ? "{$esquema}_{$tabla}" : "{$esquema}.{$tabla}";
    }
}

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('cartera_asignaciones', function (Blueprint $table) {
            $table->id();
            $table->foreignId('cliente_id')->constrained('cartera_clientes')->onDelete('cascade');
            $table->foreignId('usuario_id')->nullable()->constrained(nombreTablaAsignacion('seguridad', 'usuarios'))->onDelete('set null');
            $table->timestamp('fecha_asignacion');
            $table->string('motivo'); // 'nuevo_cliente', 'rebalanceo', 'distribucion_automatica', 'solicitud_ejecutivo'
            $table->string('estado')->default('activa'); // 'activa', 'finalizada', 'reasignada'
            $table->timestamp('fecha_finalizacion')->nullable();
            $table->string('motivo_finalizacion')->nullable();
            $table->integer('carga_trabajo_actual')->nullable();

            $table->timestamps();

            $table->index(['usuario_id', 'estado']);
            $table->index(['cliente_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('cartera_asignaciones');
    }
};
