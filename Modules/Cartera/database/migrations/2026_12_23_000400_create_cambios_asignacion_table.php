<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Historial de cambios de asignación (Fase 4, T4.2, RF-ASI-02): cada
 * asignación y reasignación deja registro del especialista anterior,
 * el nuevo, el usuario que ejecutó el cambio y la fecha (criterio de
 * aceptación de la fase). El servicio GestorAsignaciones escribe aquí
 * en cada transición de cartera.
 */
if (! function_exists('nombreTablaCambioAsignacion')) {
    function nombreTablaCambioAsignacion(string $esquema, string $tabla): string
    {
        $driver = Schema::getConnection()->getDriverName();

        return $driver === 'sqlite' ? "{$esquema}_{$tabla}" : "{$esquema}.{$tabla}";
    }
}

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('cartera_cambios_asignacion', function (Blueprint $table) {
            $table->id();
            $table->foreignId('cliente_id')->constrained('cartera_clientes')->onDelete('cascade');
            $table->foreignId('usuario_anterior_id')->nullable()->constrained(nombreTablaCambioAsignacion('seguridad', 'usuarios'))->onDelete('set null'); // especialista anterior (null en asignación nueva)
            $table->foreignId('usuario_nuevo_id')->nullable()->constrained(nombreTablaCambioAsignacion('seguridad', 'usuarios'))->onDelete('set null'); // especialista que recibe la cuenta
            $table->foreignId('usuario_accion_id')->nullable()->constrained(nombreTablaCambioAsignacion('seguridad', 'usuarios'))->onDelete('set null'); // quién ejecutó el cambio
            $table->string('tipo', 20); // asignacion|reasignacion
            $table->string('motivo'); // nuevo_cliente, rebalanceo, masiva_saldo, masiva_cuentas…
            $table->timestamp('fecha'); // cuándo ocurrió el cambio
            $table->timestamps();

            $table->index(['cliente_id', 'fecha']);
            $table->index(['usuario_nuevo_id']);
            $table->index(['tipo']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('cartera_cambios_asignacion');
    }
};
