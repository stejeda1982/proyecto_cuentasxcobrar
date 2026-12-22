<?php

declare(strict_types=1);

namespace Modules\Cartera\Services;

use Carbon\CarbonInterface;
use Illuminate\Support\Collection;
use Modules\Cartera\Models\AccionCobranza;
use Modules\Cartera\Models\Cobranza;
use Modules\Cartera\Models\Factura;
use Modules\Cartera\Models\PromesaPago;

/**
 * Indicadores de gestión de la cobranza (Fase 3, T3.6, RF-COB-07):
 * cálculo PARCIAL sobre los datos del módulo — CEI (Collection
 * Effectiveness Index) simplificado, cumplimiento de promesas del
 * periodo y resumen de acciones. Valores preliminares para el tablero
 * del supervisor; el PLN los pide «parciales» y se afinarán con el
 * volumen real del ERP en operación.
 */
class CalculadorIndicadores
{
    /**
     * CEI parcial del periodo (RF-COB-07): porcentaje de la cartera
     * gestionada que se cobró efectivamente en el periodo.
     *
     * CEI = 100 × cobrado en el periodo / (cobrado + saldo pendiente
     * gestionable al cierre). Sin cartera ni cobros devuelve 0.
     */
    public static function cei(CarbonInterface $desde, CarbonInterface $hasta): float
    {
        $cobrado = (float) Cobranza::query()
            ->where('tipo_movimiento', 'cobranza')
            ->whereBetween('fecha_movimiento', [$desde->startOfDay(), $hasta->endOfDay()])
            ->sum('monto');

        $pendiente = (float) Factura::query()
            ->whereIn('estado', ['vigente', 'vencida']) // gestionables (RF-CAR-05)
            ->sum('saldo_pendiente');

        if ($cobrado + $pendiente === 0.0) {
            return 0.0;
        }

        return round(100 * $cobrado / ($cobrado + $pendiente), 2);
    }

    /**
     * Cumplimiento de promesas cuyo límite venció dentro del periodo
     * (RF-COB-05/07): cumplidas a tiempo, cumplidas tarde, incumplidas
     * y el porcentaje de cumplimiento a tiempo. Las renegociadas no
     * cuentan (siguen vivas en una promesa nueva).
     *
     * @return array{total:int, a_tiempo:int, tarde:int, incumplidas:int, cumplimiento_pct:float}
     */
    public static function cumplimientoPromesas(CarbonInterface $desde, CarbonInterface $hasta): array
    {
        /** @var Collection<int, PromesaPago> $promesas */
        $promesas = PromesaPago::query()
            ->whereBetween('fecha_limite_cumplimiento', [$desde->toDateString(), $hasta->toDateString()])
            ->get();

        $total = $promesas->count();

        $aTiempo = $promesas->filter(fn (PromesaPago $promesa): bool => $promesa->cumplioATiempo())->count();
        $tarde = $promesas->filter(fn (PromesaPago $promesa): bool => $promesa->estado === 'cumplida' && ! $promesa->cumplioATiempo())->count();
        $incumplidas = $promesas->filter(
            fn (PromesaPago $promesa): bool => $promesa->estado === 'incumplida'
                || ($promesa->estaVencida() && $promesa->estado !== 'cumplida' && $promesa->estado !== 'renegociada'),
        )->count();

        $cumplimientoPct = $total === 0 ? 0.0 : round(100 * $aTiempo / $total, 2);

        return [
            'total' => $total,
            'a_tiempo' => $aTiempo,
            'tarde' => $tarde,
            'incumplidas' => $incumplidas,
            'cumplimiento_pct' => $cumplimientoPct,
        ];
    }

    /**
     * Resumen de acciones del periodo (RF-COB-02/07): realizadas,
     * pendientes a tiempo y pendientes vencidas.
     *
     * @return array{realizadas:int, pendientes:int, vencidas:int}
     */
    public static function accionesResumen(CarbonInterface $desde, CarbonInterface $hasta): array
    {
        $base = AccionCobranza::query()
            ->whereBetween('fecha_programada', [$desde->startOfDay(), $hasta->endOfDay()]);

        return [
            'realizadas' => (clone $base)->where('estado', 'realizada')->count(),
            'pendientes' => (clone $base)->where('estado', 'pendiente')->where('fecha_programada', '>=', now())->count(),
            'vencidas' => (clone $base)->where('estado', 'pendiente')->where('fecha_programada', '<', now())->count(),
        ];
    }
}
