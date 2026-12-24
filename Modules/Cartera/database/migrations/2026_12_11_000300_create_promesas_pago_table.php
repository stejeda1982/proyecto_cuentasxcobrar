<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Nombre de tabla portable: calificado en PostgreSQL y plano en
 * SQLite, que no soporta esquemas (helper local de la migración).
 */
if (! function_exists('nombreTablaPromesa')) {
    function nombreTablaPromesa(string $esquema, string $tabla): string
    {
        $driver = Schema::getConnection()->getDriverName();

        return $driver === 'sqlite' ? "{$esquema}_{$tabla}" : "{$esquema}.{$tabla}";
    }
}

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('cartera_promesas_pago', function (Blueprint $table) {
            $table->id();
            $table->foreignId('cliente_id')->constrained('cartera_clientes')->onDelete('cascade');
            $table->decimal('monto_prometido', 15, 2);
            $table->string('moneda')->default('MXN');
            // timestamp (no date): mismo criterio que cobranzas — la hora del
            // compromiso importa (alertas por horas de atraso) y PostgreSQL
            // trunca date; los casts del modelo son datetime.
            $table->timestamp('fecha_promesa');
            $table->timestamp('fecha_limite_cumplimiento');
            $table->timestamp('fecha_cumplimiento_real')->nullable();
            $table->string('estado');              // 'activa', 'cumplida', 'incumplida', 'renegociada'
            $table->string('metodo_pago')->nullable(); // 'transferencia', 'cheque', 'efectivo', 'tarjeta'
            $table->string('referencia')->nullable();
            $table->text('descripcion')->nullable();
            $table->foreignId('usuario_id')->nullable()->constrained(nombreTablaPromesa('seguridad', 'usuarios'))->onDelete('set null');

            $table->timestamps();

            $table->index(['cliente_id']);
            $table->index(['fecha_limite_cumplimiento']);
            $table->index(['estado']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('cartera_promesas_pago');
    }
};
