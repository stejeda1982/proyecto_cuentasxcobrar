<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Coherencia código-esquema: el modelo Cliente ya declaraba «origen_erp» y
 * «fecha_ultima_sincronizacion» (fillable/casts) pero la tabla no las
 * tenía. Con la carga del ERP (Fase 1) ambos campos se escriben en cada
 * UPSERT, así que pasan a existir de verdad.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('cartera_clientes', function (Blueprint $table) {
            $table->string('origen_erp', 60)->nullable()->after('dias_congelacion');
            $table->timestamp('fecha_ultima_sincronizacion')->nullable()->after('origen_erp');
        });
    }

    public function down(): void
    {
        Schema::table('cartera_clientes', function (Blueprint $table) {
            $table->dropColumn(['origen_erp', 'fecha_ultima_sincronizacion']);
        });
    }
};
