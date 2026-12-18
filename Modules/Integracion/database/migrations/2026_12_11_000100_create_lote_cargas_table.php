<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('integracion_lote_cargas', function (Blueprint $table) {
            $table->id();
            $table->string('nombre')->nullable();
            $table->string('fuente_erp')->nullable(); // e.g., 'contabilidad', 'ventas'
            $table->string('estado')->default('pending'); // pending, processing, completed, failed
            $table->integer('total_registros')->default(0);
            $table->integer('registros_procesados')->default(0);
            $table->integer('registros_exitosos')->default(0);
            $table->integer('registros_con_error')->default(0);
            $table->timestamps();

            $table->index(['estado', 'created_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('integracion_lote_cargas');
    }
};
