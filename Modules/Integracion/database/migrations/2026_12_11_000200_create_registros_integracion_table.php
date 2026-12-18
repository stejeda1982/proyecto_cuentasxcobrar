<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Nombre de tabla portable: calificado en PostgreSQL y plano en
 * SQLite, que no soporta esquemas (helper local de la migración).
 */
if (! function_exists('nombreTablaIntegracion')) {
    function nombreTablaIntegracion(string $esquema, string $tabla): string
    {
        $driver = Schema::getConnection()->getDriverName();

        return $driver === 'sqlite' ? "{$esquema}_{$tabla}" : "{$esquema}.{$tabla}";
    }
}

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('integracion_registros', function (Blueprint $table) {
            $table->id();
            $table->foreignId('lote_carga_id')->constrained('integracion_lote_cargas')->onDelete('cascade');
            $table->string('clave_erp')->nullable(); // identificador único del ERP
            $table->string('tipo_registro')->nullable(); // e.g., 'cliente', 'factura', 'pago'
            $table->json('datos_originales'); // datos crudos del ERP (JSON)
            $table->json('datos_transformados')->nullable(); // datos transformados al modelo local (JSON)
            $table->string('estado')->default('pendiente'); // pendiente, procesado, error, duplicado
            $table->string('mensaje_error')->nullable();
            $table->foreignId('usuario_id')->nullable()->constrained(nombreTablaIntegracion('seguridad', 'usuarios'))->onDelete('set null');
            $table->timestamp('procesado_en')->nullable();
            $table->timestamps();

            $table->index(['lote_carga_id', 'estado']);
            $table->index(['clave_erp', 'tipo_registro']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('integracion_registros');
    }
};
