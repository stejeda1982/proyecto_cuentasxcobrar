<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        Schema::create('integracion_fallos', function (Blueprint $table) {
            $table->id();
            $table->foreignId('registro_integracion_id')->constrained('integracion_registros')->onDelete('cascade');
            $table->string('categoria'); // e.g., 'validacion', 'transformacion', 'bd', 'externo'
            $table->string('codigo_error');
            $table->text('mensaje_error');
            $table->json('contexto'); // datos de contexto del error (sin datos sensibles)
            $table->integer('reintentos')->default(0);
            $table->timestamp('ultimo_intento')->nullable();
            $table->timestamps();

            $table->index(['registro_integracion_id', 'categoria']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('integracion_fallos');
    }
};