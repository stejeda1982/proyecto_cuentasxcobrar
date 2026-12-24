<?php

declare(strict_types=1);

namespace Modules\Reportes\Services;

use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Modules\Cartera\Models\Cobranza;
use Modules\Cartera\Models\Factura;
use Modules\Cartera\Models\SnapshotCartera;

/**
 * Indicadores históricos DSO y CEI calculados desde los snapshots
 * diarios de cartera (Fase 5, T5.2, RF-REP-02/03), con comparativo de
 * aging entre fechas (RF-REP-06).
 *
 * El snapshot diario de la Fase 1 (T1.11, RF-INT-09) permite
 * reconstruir el estado de la cartera de cualquier día pasado sin
 * recurrir al ERP; sobre esa serie se calculan:
 *
 * - DSO (Days Sales Outstanding): días promedio de cobranza de la
 *   cartera. Para cada fecha f: DSO(f) = saldo_total(f) × V /
 *   facturado(f), donde facturado(f) es lo facturado a crédito en la
 *   ventana móvil V anterior a f (30 días por defecto,
 *   reportes.dso.ventana_dias). Si no hubo facturación en la ventana,
 *   la fecha no aporta valor y se omite.
 *
 * - CEI (Collection Effectiveness Index): porcentaje del saldo abierto
 *   que se cobró efectivamente en el periodo. Para cada mes m:
 *   CEI(m) = 100 × cobrado(m) / (apertura(m) + cobrado(m)), con la
 *   apertura tomada del snapshot más reciente anterior al inicio del
 *   mes y el cobrado de las Cobranzas del mes (tipo «cobranza»).
 */
class CalculadorIndicadoresHistoricos
{
    /**
     * Serie histórica de DSO por fecha de snapshot (RF-REP-02): saldo
     * total de cartera, facturado en la ventana móvil y DSO resultante.
     * Devuelve las fechas con facturación en la ventana, ordenadas por
     * fecha ascendente y limitadas a las más recientes.
     *
     * @return Collection<int, array{fecha: string, saldo_total: float, facturado_ventana: float, dso: float}>
     */
    public static function serieDso(?int $maxFechas = null): Collection
    {
        $ventana = max(1, (int) config('reportes.dso.ventana_dias', 30));
        $limite = $maxFechas ?? (int) config('reportes.dso.max_fechas_serie', 90);

        $saldos = self::saldosPorFecha();

        if ($saldos->isEmpty()) {
            return collect();
        }

        /** @var Carbon $primera */
        $primera = Carbon::parse((string) $saldos->keys()->first());
        /** @var Carbon $ultima */
        $ultima = Carbon::parse((string) $saldos->keys()->last());

        $facturado = self::facturadoPorDia(
            $primera->copy()->subDays($ventana - 1),
            $ultima,
        );

        $serie = $saldos->map(static function (float $saldo, string $fecha) use ($facturado, $ventana): ?array {
            $dia = Carbon::parse($fecha);
            $fin = $dia->copy()->endOfDay();
            $inicio = $dia->copy()->subDays($ventana - 1)->startOfDay();

            $facturadoVentana = 0.0;
            foreach ($facturado as $diaFacturado => $monto) {
                $momento = Carbon::parse($diaFacturado);
                if ($momento->betweenIncluded($inicio, $fin)) {
                    $facturadoVentana += $monto;
                }
            }

            if ($facturadoVentana <= 0.0) {
                return null; // sin facturación en la ventana, no aporta DSO
            }

            return [
                'fecha' => $fecha,
                'saldo_total' => $saldo,
                'facturado_ventana' => round($facturadoVentana, 2),
                'dso' => round($saldo * $ventana / $facturadoVentana, 1),
            ];
        })->filter()->values();

        return $serie->slice(-$limite)->values();
    }

    /**
     * DSO vigente: el de la última fecha de la serie (0.0 sin datos).
     */
    public static function dsoActual(): float
    {
        $serie = self::serieDso();

        return $serie->isEmpty() ? 0.0 : (float) $serie->last()['dso'];
    }

    /**
     * Serie mensual de CEI (RF-REP-03): apertura del saldo (último
     * snapshot anterior al mes), cobrado del mes y CEI resultante,
     * para los últimos N meses configurados.
     *
     * @return Collection<int, array{mes: string, apertura: float, cobrado: float, cei: float}>
     */
    public static function serieCei(?int $meses = null): Collection
    {
        $cantidad = max(1, $meses ?? (int) config('reportes.cei.meses', 6));

        $meses = [];
        for ($i = $cantidad - 1; $i >= 0; $i--) {
            $meses[] = now()->subMonths($i)->startOfMonth();
        }

        return collect($meses)->map(static fn (Carbon $inicioMes): array => [
            'mes' => $inicioMes->format('Y-m'),
            ...self::ceiDeVentana($inicioMes, $inicioMes->copy()->endOfMonth()),
        ])->values();
    }

    /**
     * CEI de un periodo arbitrario (RF-REP-03/06): porcentaje del saldo
     * abierto al inicio que se cobró en el periodo.
     */
    public static function ceiPeriodo(Carbon $desde, Carbon $hasta): float
    {
        return self::ceiDeVentana($desde->copy()->startOfDay(), $hasta->copy()->endOfDay())['cei'];
    }

    /**
     * Comparativo de aging entre dos fechas de snapshot (RF-REP-06):
     * saldo por tramo de aging en cada fecha y su variación.
     *
     * @return Collection<int, array{tramo: string, saldo_a: float, saldo_b: float, variacion: float}>
     */
    public static function comparativoAging(Carbon $fechaA, Carbon $fechaB): Collection
    {
        $tramosA = self::saldoPorTramo($fechaA);
        $tramosB = self::saldoPorTramo($fechaB);

        $tramos = $tramosA->keys()->merge($tramosB->keys())->unique()->sort()->values();

        return $tramos->map(static fn (string $tramo): array => [
            'tramo' => $tramo,
            'saldo_a' => round((float) $tramosA->get($tramo, 0.0), 2),
            'saldo_b' => round((float) $tramosB->get($tramo, 0.0), 2),
            'variacion' => round(
                (float) $tramosB->get($tramo, 0.0) - (float) $tramosA->get($tramo, 0.0),
                2,
            ),
        ]);
    }

    /**
     * Apertura y CEI de una ventana [desde, hasta]: cobrado del periodo
     * y saldo del snapshot más reciente anterior al inicio.
     *
     * @return array{apertura: float, cobrado: float, cei: float}
     */
    private static function ceiDeVentana(Carbon $desde, Carbon $hasta): array
    {
        $apertura = self::aperturaAnteriorA($desde);

        $cobrado = (float) Cobranza::query()
            ->where('tipo_movimiento', 'cobranza')
            ->whereBetween('fecha_movimiento', [$desde, $hasta])
            ->sum('monto');

        $base = $apertura + $cobrado;

        return [
            'apertura' => round($apertura, 2),
            'cobrado' => round($cobrado, 2),
            'cei' => $base > 0.0 ? round(100 * $cobrado / $base, 2) : 0.0,
        ];
    }

    /**
     * Saldo total de cartera del snapshot más reciente ANTERIOR a la
     * fecha dada (apertura del periodo); 0.0 sin snapshots previos.
     */
    private static function aperturaAnteriorA(Carbon $desde): float
    {
        $fecha = SnapshotCartera::query()
            ->where('fecha_snapshot', '<', $desde->toDateString())
            ->max('fecha_snapshot');

        if ($fecha === null) {
            return 0.0;
        }

        return (float) SnapshotCartera::query()
            ->where('fecha_snapshot', $fecha)
            ->sum('saldo_total');
    }

    /**
     * Saldo total de cartera por fecha de snapshot, ordenado por fecha
     * ascendente.
     *
     * @return Collection<string, float> [fecha Y-m-d => saldo]
     */
    private static function saldosPorFecha(): Collection
    {
        return SnapshotCartera::query()
            ->selectRaw('fecha_snapshot, SUM(saldo_total) AS saldo')
            ->groupBy('fecha_snapshot')
            ->orderBy('fecha_snapshot')
            ->get()
            ->mapWithKeys(static fn (object $fila): array => [
                Carbon::parse($fila->fecha_snapshot)->toDateString() => (float) $fila->saldo,
            ]);
    }

    /**
     * Facturación a crédito por día de emisión (RF-REP-02) en la
     * ventana [desde, hasta]. Las cotizaciones usan el día completo
     * (startOfDay/endOfDay) porque la columna se guarda como datetime.
     *
     * @return Collection<string, float> [fecha Y-m-d => monto]
     */
    private static function facturadoPorDia(Carbon $desde, Carbon $hasta): Collection
    {
        return Factura::query()
            ->whereBetween('fecha_emision', [$desde->copy()->startOfDay(), $hasta->copy()->endOfDay()])
            ->selectRaw('DATE(fecha_emision) AS dia, SUM(monto_total) AS monto')
            ->groupBy('dia')
            ->get()
            ->mapWithKeys(static fn (object $fila): array => [
                Carbon::parse((string) $fila->dia)->toDateString() => (float) $fila->monto,
            ]);
    }

    /**
     * Saldo de cartera por tramo de aging en una fecha de snapshot.
     *
     * @return Collection<string, float> [tramo => saldo]
     */
    private static function saldoPorTramo(Carbon $fecha): Collection
    {
        return SnapshotCartera::query()
            ->where('fecha_snapshot', $fecha->toDateString())
            ->selectRaw('tramo_aging, SUM(saldo_total) AS saldo')
            ->groupBy('tramo_aging')
            ->get()
            ->mapWithKeys(static fn (object $fila): array => [
                (string) $fila->tramo_aging => (float) $fila->saldo,
            ]);
    }
}
