<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/*
 * T1.x — Tabla de tokens API de Sanctum.
 *
 * Las rutas API v1 (los routes/api.php de cada módulo) usan el middleware
 * auth:sanctum. Sin esta tabla, la emisión (createToken) y la
 * validación de Bearer tokens fallan con "relation does not exist".
 *
 * Nota: se crea en el esquema por defecto (public). El morph
 * tokenable admite cualquier modelo autenticable, incluido
 * Modules\Seguridad\Models\Usuario.
 */
return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        Schema::create('personal_access_tokens', function (Blueprint $table) {
            $table->id();
            $table->morphs('tokenable');
            $table->string('name');
            $table->string('token', 64)->unique();
            $table->text('abilities')->nullable();
            $table->timestamp('last_used_at')->nullable();
            $table->timestamp('expires_at')->nullable();
            $table->timestamps();
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('personal_access_tokens');
    }
};
