<?php

declare(strict_types=1);

namespace Modules\Cartera\Services;

use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Log;
use Modules\Cartera\Models\Factura;

/**
 * Refrescador de estados de facturas (T2.5, RF-CAR-05).
 *
 * Recorre las facturas abiertas y aplica las transiciones automáticas:
 * vigente→vencida al pasar la fecha de vencimiento, y →pagada cuando el
 * ERP reporta saldo cero. Se invoca al cierre de la carga diaria (Fase 1)
 * y desde la bandeja, de modo que el estado mostrado siempre refleje el
 * vencimiento real sin intervención manual.
 */
class RefrescadorEstadoFacturas
{
    /**
     * Aplicar transiciones automáticas a las facturas abiertas.
     *
     * @param  int  $lote  Tamaño del chunk (rendimiento con cartera grande)
     * @return array{procesadas: int, vencidas: int, pagadas: int}
     */
    public function refrescar(int $lote = 500): array
    {
        $procesadas = 0;
        $vencidas = 0;
        $pagadas = 0;

        Factura::query()
            ->whereIn('estado', ['vigente', 'vencida'])
            ->orderBy('id')
            ->chunk($lote, function (Collection $facturas) use (&$procesadas, &$vencidas, &$pagadas) {
                /** @var Collection<int, Factura> $facturas */
                foreach ($facturas as $factura) {
                    $antes = $factura->estado;
                    $factura->sincronizarVencimiento();
                    $procesadas++;

                    if ($antes === 'vigente' && $factura->estado === 'vencida') {
                        $vencidas++;
                    }

                    if ($antes !== 'pagada' && $factura->estado === 'pagada') {
                        $pagadas++;
                    }
                }
            });

        if ($vencidas > 0 || $pagadas > 0) {
            Log::info('Estados de facturas refrescados', [
                'procesadas' => $procesadas,
                'vencidas' => $vencidas,
                'pagadas' => $pagadas,
            ]);
        }

        return ['procesadas' => $procesadas, 'vencidas' => $vencidas, 'pagadas' => $pagadas];
    }
}
