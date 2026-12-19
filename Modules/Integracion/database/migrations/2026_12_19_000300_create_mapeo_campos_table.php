<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Mapeo de campos ERP → modelo local, administrable (T1.13, DDB
 * integracion.mapeo_campo_erp). Sin filas, el transformador usa sus
 * valores por defecto; con filas, el mapeo gobierna el renombrado y la
 * transformación de cada campo.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('integracion_mapeo_campos', function (Blueprint $table) {
            $table->id();
            $table->string('entidad_erp', 40);
            $table->string('campo_erp', 60);
            $table->string('campo_local', 60);
            $table->string('transformacion', 120)->nullable(); // fecha_iso, decimal_2, entero, texto_mayus, texto_minus, texto
            $table->boolean('obligatorio')->default(false);

            $table->unique(['entidad_erp', 'campo_erp']);
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('integracion_mapeo_campos');
    }
};
