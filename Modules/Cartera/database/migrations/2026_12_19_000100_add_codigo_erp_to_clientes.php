<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Código estable del cliente en el ERP (DDB cartera.cliente.codigo_erp):
 * clave natural de deduplicación para el UPSERT idempotente de la carga
 * (RF-INT-03) y para resolver las facturas a su cliente.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('cartera_clientes', function (Blueprint $table) {
            $table->string('codigo_erp', 30)->nullable()->after('id');

            $table->unique('codigo_erp');
        });
    }

    public function down(): void
    {
        Schema::table('cartera_clientes', function (Blueprint $table) {
            $table->dropUnique(['codigo_erp']);
            $table->dropColumn('codigo_erp');
        });
    }
};
