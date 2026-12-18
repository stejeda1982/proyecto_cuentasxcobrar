<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Nombre de tabla portable: calificado en PostgreSQL y plano en
 * SQLite, que no soporta esquemas (helper local de la migración).
 */
if (! function_exists('nombreTablaAccion')) {
    function nombreTablaAccion(string $esquema, string $tabla): string
    {
        $driver = Schema::getConnection()->getDriverName();

        return $driver === 'sqlite' ? "{$esquema}_{$tabla}" : "{$esquema}.{$tabla}";
    }
}

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('cartera_accion_cobranza', function (Blueprint $table) {
            $table->id();
            $table->foreignId('cliente_id')->constrained('cartera_clientes')->onDelete('cascade');
            $table->string('tipo_accion'); // 'llamada', 'carta', 'email', 'sms', 'escalacion'
            $table->timestamp('fecha_programada');
            $table->timestamp('fecha_realizacion')->nullable();
            $table->string('estado')->default('pendiente'); // 'pendiente', 'realizada', 'cancelada', 'postergada'
            $table->string('resultado')->nullable();
            $table->decimal('monto_cobrado', 15, 2)->nullable();
            $table->string('metodo_comunicacion')->nullable();
            $table->text('descripcion')->nullable();
            $table->foreignId('usuario_id')->nullable()->constrained(nombreTablaAccion('seguridad', 'usuarios'))->onDelete('set null');

            $table->timestamps();

            $table->index(['cliente_id', 'estado']);
            $table->index(['fecha_programada']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('cartera_accion_cobranza');
    }
};
