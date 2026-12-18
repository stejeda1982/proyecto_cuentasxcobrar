<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('cartera_clientes', function (Blueprint $table) {
            $table->id();
            $table->string('nombre')->nullable();
            $table->string('rfc')->nullable();
            $table->string('correo_electronico')->nullable();
            $table->string('telefono')->nullable();
            $table->text('direccion')->nullable();
            $table->string('ciudad')->nullable();
            $table->string('estado')->nullable();
            $table->string('codigo_postal')->nullable();
            $table->string('pais')->default('México');
            $table->string('tipo_cliente')->nullable(); // 'regular', 'premium', 'empresa'
            $table->decimal('limite_credito', 15, 2)->default(0);
            $table->integer('dias_congelacion')->default(0); // 0 = no congelado
            $table->boolean('activo')->default(true);
            $table->timestamps();

            $table->index(['rfc']);
            $table->index(['tipo_cliente']);
            $table->index(['activo']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('cartera_clientes');
    }
};
