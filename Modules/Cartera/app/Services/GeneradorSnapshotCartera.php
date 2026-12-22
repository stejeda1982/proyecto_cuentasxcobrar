<?php

declare(strict_types=1);

namespace Modules\Cartera\Services;

use Carbon\CarbonInterface;
use Illuminate\Support\Carbon;
use Modules\Cartera\Models\Cliente;
use Modules\Cartera\Models\SnapshotCartera;

/**
 * Generador del snapshot diario de cartera (T1.11, RF-INT-09).
 *
 * Fotografía consolidada por cliente y día: saldo total, saldo vencido,
 * tramo de aging dominante y nivel de cobranza (DDB cartera.snapshot_cartera).
 * Idempotente por (fecha, cliente): rehacer el día actualiza la foto sin
 * duplicar filas, y permite reconstruir indicadores históricos (DSO/CEI de
 * la Fase 5) sin recurrir al ERP.
 */
class GeneradorSnapshotCartera
{
    /** Tramo de aging → nivel de cobranza (T2.2). */
    protected const NIVELES = [
        'corriente' => 'N0',
        '0-30' => 'N1',
        '31-60' => 'N2',
        '61-90' => 'N3',
        '90+' => 'N4',
        '91-180' => 'N4',
        '+180' => 'N4',
    ];

    /**
     * Generar el snapshot del día indicado (por defecto hoy).
     *
     * @return array{fecha: string, clientes: int, saldo_total: string, saldo_vencido: string}
     */
    public function generar(?CarbonInterface $fecha = null): array
    {
        $dia = ($fecha ?? Carbon::now())->toDateString();
        $clientes = 0;
        $saldoTotal = 0.0;
        $saldoVencido = 0.0;

        Cliente::query()
            ->where('activo', true)
            ->with('cobranzas')
            ->chunkById(500, function ($lote) use (&$clientes, &$saldoTotal, &$saldoVencido, $dia) {
                foreach ($lote as $cliente) {
                    $pendientes = $cliente->cobranzas
                        ->whereIn('estado', ['pendiente', 'parcial']);

                    if ($pendientes->isEmpty()) {
                        continue; // sin saldo no hay fotografía de cartera
                    }

                    $vencidas = $pendientes->filter(
                        fn ($c) => $c->fecha_vencimiento->format('Y-m-d') < $dia,
                    );

                    $tramo = $this->tramoDominante($pendientes, $dia);

                    SnapshotCartera::updateOrCreate(
                        ['fecha_snapshot' => $dia, 'cliente_id' => $cliente->id],
                        [
                            'saldo_total' => $pendientes->sum('monto'),
                            'saldo_vencido' => $vencidas->sum('monto'),
                            'tramo_aging' => $tramo,
                            'nivel_cobranza' => self::NIVELES[$tramo],
                        ],
                    );

                    $clientes++;
                    $saldoTotal += (float) $pendientes->sum('monto');
                    $saldoVencido += (float) $vencidas->sum('monto');
                }
            });

        return [
            'fecha' => $dia,
            'clientes' => $clientes,
            'saldo_total' => number_format($saldoTotal, 2, '.', ''),
            'saldo_vencido' => number_format($saldoVencido, 2, '.', ''),
        ];
    }

    /**
     * Purga por retención: elimina snapshots anteriores al número de días
     * configurado (integracion.snapshot.dias_retencion).
     */
    public function purgarAntiguos(): int
    {
        $retencion = (int) config('integracion.snapshot.dias_retencion', 730);
        $limite = Carbon::now()->subDays($retencion)->toDateString();

        return SnapshotCartera::query()->where('fecha_snapshot', '<', $limite)->delete();
    }

    /**
     * Tramo de aging dominante de la cartera pendiente: el del documento
     * con mayor antigüedad de vencimiento (el peor tramo manda).
     *
     * @param  iterable  $pendientes
     */
    protected function tramoDominante($pendientes, string $dia): string
    {
        $diaCarbon = Carbon::parse($dia);
        $dias = 0;

        foreach ($pendientes as $cobranza) {
            $vencimiento = Carbon::parse($cobranza->fecha_vencimiento->format('Y-m-d'));

            if ($vencimiento->lessThan($diaCarbon)) {
                // Días de vencido del documento más atrasado (Carbon: pasado es negativo)
                $dias = max($dias, (int) round(-$diaCarbon->diffInDays($vencimiento)));
            }
        }

        return $this->tramoPorDias($dias);
    }

    protected function tramoPorDias(int $dias): string
    {
        // T2.1: el tramo del snapshot usa el catálogo de buckets externalizado
        // (umbrales en seguridad.configuracion), no constantes locales.
        return CatálogoBuckets::bucket($dias);
    }
}
