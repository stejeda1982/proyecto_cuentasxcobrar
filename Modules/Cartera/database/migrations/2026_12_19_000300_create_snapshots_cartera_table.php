<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Snapshot diario de cartera (T1.11, RF-INT-09, DDB cartera.snapshot_cartera):
 * fotografía consolidada por cliente y día (saldos, tramo de aging y
 * nivel de cobranza) para reconstruir indicadores históricos sin recurrir
 * al ERP. Único por (fecha, cliente): rehacer el día lo actualiza.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('cartera_snapshots_cartera', function (Blueprint $table) {
            $table->id();
            $table->date('fecha_snapshot');
            $table->foreignId('cliente_id')->constrained('cartera_clientes')->cascadeOnDelete();
            $table->decimal('saldo_total', 15, 2)->default(0);
            $table->decimal('saldo_vencido', 15, 2)->default(0);
            $table->string('tramo_aging', 12);
            $table->string('nivel_cobranza', 4);

            $table->timestamps();

            $table->unique(['fecha_snapshot', 'cliente_id']);
            $table->index(['fecha_snapshot', 'tramo_aging']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('cartera_snapshots_cartera');
    }
};
