<?php

declare(strict_types=1);

namespace Modules\Cartera\Console\Commands;

use Illuminate\Console\Command;
use Modules\Cartera\Services\EscaladorNiveles;

/**
 * Recálculo del aging y escalada de niveles de cobranza (Fase 2, T2.2,
 * RF-CAR-02). Proceso programado diario (tras la carga batch y el
 * snapshot de la Fase 1) que también se puede correr a mano, total o
 * limitado a un cliente, sin tocar código: los umbrales viven en
 * `configuracion` (§6.4 del PLN).
 */
class RecalcularAgingCartera extends Command
{
    protected $signature = 'cartera:recalcular-aging
        {--cliente= : Recalcular solo las facturas de un cliente (id)}';

    protected $description = 'T2.2 — Recalcula el aging por factura y escala los niveles de cobranza N0-N4 con trazabilidad';

    public function handle(): int
    {
        $cliente = $this->option('cliente');
        $clienteId = $cliente !== null ? (int) $cliente : null;

        if ($clienteId !== null) {
            $this->info("Recalculando las facturas del cliente #{$clienteId}...");
        }

        $resumen = EscaladorNiveles::recalcularTodo(null, $clienteId);

        $this->info(sprintf(
            'Aging recalculado: %d factura(s) procesada(s) · %d escalada(s) · %d descenso(s) · %d pasada(s) a vencida',
            $resumen['procesadas'],
            $resumen['escaladas'],
            $resumen['descensos'],
            $resumen['vencidas_nuevas'],
        ));

        return self::SUCCESS;
    }
}
