<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Nombre de tabla portable: calificado en PostgreSQL y plano en
 * SQLite, que no soporta esquemas (helper local de la migración).
 */
if (! function_exists('nombreTablaCartera')) {
    function nombreTablaCartera(string $esquema, string $tabla): string
    {
        $driver = Schema::getConnection()->getDriverName();

        return $driver === 'sqlite' ? "{$esquema}_{$tabla}" : "{$esquema}.{$tabla}";
    }
}

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('cartera_cobranzas', function (Blueprint $table) {
            $table->id();
            $table->foreignId('cliente_id')->constrained('cartera_clientes')->onDelete('cascade');
            $table->string('tipo_movimiento');      // 'cobranza', 'promesa', 'ajuste', 'escritura'
            $table->decimal('monto', 15, 2);
            $table->string('moneda')->default('MXN');
            // timestamp (no date): el dominio registra la hora del movimiento
            // y los casts del modelo son datetime; con date, PostgreSQL trunca
            // la hora al escribir now() (SQLite la conserva en texto) y el
            // aging por cliente se descuadra entre motores.
            $table->timestamp('fecha_vencimiento');
            $table->timestamp('fecha_movimiento');
            $table->string('metodo_pago')->nullable(); // 'transferencia', 'cheque', 'efectivo', 'tarjeta'
            $table->string('referencia')->nullable();
            $table->text('descripcion')->nullable();
            $table->string('estado');              // 'pendiente', 'parcial', 'pagado', 'escrito'
            $table->foreignId('usuario_id')->nullable()->constrained(nombreTablaCartera('seguridad', 'usuarios'))->onDelete('set null');

            $table->timestamps();

            $table->index(['cliente_id']);
            $table->index(['fecha_vencimiento']);
            $table->index(['estado']);
            $table->index(['tipo_movimiento']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('cartera_cobranzas');
    }
};
