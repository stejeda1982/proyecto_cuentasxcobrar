<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Conciliaciones con ciclo de vida (Fase 3, T3.3, RF-COB-04): abierta →
 * en revisión → cerrada, con montos reclamado/reconocido y el hallazgo
 * documentado para su resolución en el ERP (RF-COB-08) sin tocar datos
 * contables del sistema. Solo el supervisor cierra/aprueba (T3.5).
 */
if (! function_exists('nombreTablaConciliacion')) {
    function nombreTablaConciliacion(string $esquema, string $tabla): string
    {
        $driver = Schema::getConnection()->getDriverName();

        return $driver === 'sqlite' ? "{$esquema}_{$tabla}" : "{$esquema}.{$tabla}";
    }
}

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('cartera_conciliaciones', function (Blueprint $table) {
            $table->id();
            $table->foreignId('cliente_id')->constrained('cartera_clientes')->onDelete('cascade');
            $table->foreignId('factura_id')->nullable()->constrained('cartera_facturas')->onDelete('set null'); // documento conciliado (nullable: conciliación de cuenta)
            $table->string('tipo', 20)->default('diferencia'); // diferencia|saldo|movimiento
            $table->string('estado', 20)->default('abierta'); // abierta|en_revision|cerrada
            $table->decimal('monto_reclamado', 15, 2); // saldo según el sistema
            $table->decimal('monto_reconocido', 15, 2)->nullable(); // saldo que reconoce el cliente/ERP al cerrar
            $table->text('hallazgo')->nullable(); // hallazgo documentado (RF-COB-08)
            $table->string('resolucion_erp', 120)->nullable(); // referencia del ERP donde se resuelve
            $table->foreignId('usuario_id')->nullable()->constrained(nombreTablaConciliacion('seguridad', 'usuarios'))->onDelete('set null'); // quién abrió
            $table->foreignId('supervisor_id')->nullable()->constrained(nombreTablaConciliacion('seguridad', 'usuarios'))->onDelete('set null'); // quién cerró/aprobó
            $table->timestamp('fecha_apertura');
            $table->timestamp('fecha_revision')->nullable();
            $table->timestamp('fecha_cierre')->nullable();
            $table->timestamps();

            $table->index(['cliente_id', 'estado']);
            $table->index(['estado']);
            $table->index(['factura_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('cartera_conciliaciones');
    }
};
