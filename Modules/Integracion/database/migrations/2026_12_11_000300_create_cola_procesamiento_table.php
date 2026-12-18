<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('integracion_cola_procesamiento', function (Blueprint $table) {
            $table->id();
            $table->string('tipo_tarea')->nullable(); // e.g., 'carga_erp', 'validacion', 'envio_email'
            $table->foreignId('entidad_id')->nullable(); // ID de la entidad afectada (lote o registro)
            $table->string('entidad_tipo')->nullable(); // 'lote_carga' o 'registro_integracion'
            $table->string('estado')->default('pendiente'); // pendiente, en_progreso, completado, fallo
            $table->json('datos_tarea'); // parámetros específicos de la tarea
            $table->integer('intento')->default(1);
            $table->timestamp('proximo_intento')->nullable();
            $table->timestamps();

            $table->index(['estado', 'proximo_intento', 'created_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('integracion_cola_procesamiento');
    }
};
