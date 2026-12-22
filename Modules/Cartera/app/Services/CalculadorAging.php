<?php

declare(strict_types=1);

namespace Modules\Cartera\Services;

use Illuminate\Support\Collection;
use Modules\Cartera\Models\Cliente;

/**
 * Calculador de envejecimiento y riesgo de cartera (Fase 2).
 *
 * Proporciona:
 * - Cálculo de rangos de envejecimiento por cliente
 * - Detección de cartera vencida
 * - Análisis de riesgo por edad y monto
 * - Reportes resumidos para dashboard
 */
class CalculadorAging
{
    /**
     * Niveles de cobranza N0-N4 (T2.2, RF-CAR-02) por días de antigüedad
     * vencida, con los umbrales externalizados de CatálogoBuckets (PLN §6.4).
     *
     * @param  int  $dias  Días vencidos (negativo = aún no vence)
     */
    public static function nivelPorDias(int $dias): string
    {
        [$l30, $l60, $l90, $l180] = CatálogoBuckets::umbrales();

        return match (true) {
            $dias < 0 => 'N0',
            $dias <= $l30 => 'N1',
            $dias <= $l60 => 'N2',
            $dias <= $l90 => 'N3',
            default => 'N4',
        };
    }

    /**
     * Calcular el rango de envejecimiento para un cliente.
     *
     * @return array ['dias' => float, 'categoria' => string, 'riesgo' => string]
     */
    public static function calcularRango(Cliente $cliente): array
    {
        $dias = $cliente->getRangoEnvejecimiento();
        $categoria = $cliente->getRangoEnvejecimientoCategorical();

        // Determinar nivel de riesgo basado en días y límite de crédito
        $riesgo = self::determinarRiesgo($cliente, $dias);

        return [
            'dias' => round($dias, 1),
            'categoria' => $categoria,
            'riesgo' => $riesgo,
        ];
    }

    /**
     * Determinar nivel de riesgo para un cliente.
     *
     * @return string 'bajo', 'medio', 'alto', 'critico'
     */
    protected static function determinarRiesgo(Cliente $cliente, float $dias): string
    {
        // Factores de riesgo:
        // 1. Cartera vencida (>0 días)
        // 2. Monto vencido alto porcentaje del límite
        // 3. Promesas incumplidas
        // 4. Límite de crédito bajo vs. antigüedad

        $tieneVencidos = $cliente->tieneVencidos();
        $riesgoPromesas = self::verificarPromesasRiesgo($cliente);
        $porcentajeLimite = self::calcularPorcentajeLimite($cliente);

        // Lógica de decisión
        if ($dias >= 90 || ($tieneVencidos && $porcentajeLimite > 80)) {
            return 'critico';
        }

        if ($dias >= 60 || $tieneVencidos || $riesgoPromesas === 'alto' || $porcentajeLimite > 60)) {
            return 'alto';
        }

        if ($dias >= 30 || $riesgoPromesas === 'medio' || $porcentajeLimite > 40) {
            return 'medio';
        }

        return 'bajo';
    }

    /**
     * Verificar si el cliente tiene promesas de pago con riesgo.
     *
     * @return string 'ninguno', 'bajo', 'alto'
     */
    protected static function verificarPromesasRiesgo(Cliente $cliente): string
    {
        $promesasIncumplidas = $cliente->promesasPago()
            ->where('estado', 'incumplida')
            ->count();

        $promesasVencidas = $cliente->promesasPago()
            ->where('estado', '!=', 'activa')
            ->where('fecha_limite_cumplimiento', '<', now())
            ->count();

        $promesasActivas = $cliente->promesasPago()
            ->where('estado', 'activa')
            ->count();

        if ($promesasIncumplidas > 0) {
            return 'alto';
        }

        if ($promesasVencidas > 0) {
            return 'medio';
        }

        if ($promesasActivas > 0) {
            return 'bajo';
        }

        return 'ninguno';
    }

    /**
     * Calcular el porcentaje del límite de crédito ya utilizado.
     *
     * @return float Percentil 0-100
     */
    protected static function calcularPorcentajeLimite(Cliente $cliente): float
    {
        $totalPendiente = $cliente->cobranzas()
            ->where('estado', '!=', 'pagado')
            ->sum('monto') ?? 0;

        if ($cliente->limite_credito == 0) {
            return 0;
        }

        return min(round(($totalPendiente / $cliente->limite_credito) * 100, 1), 100);
    }

    /**
     * Obtener resumen de cartera por rango de envejecimiento.
     *
     * @param  Collection|Cliente[]  $clientes
     * @return array Resumen agrupado por categoría
     */
    public static function resumenPorRango(Collection $clientes): array
    {
        $resumen = [
            'corriente' => ['clientes' => 0, 'monto' => 0.0, 'dias_promedio' => 0],
            '0-30' => ['clientes' => 0, 'monto' => 0.0, 'dias_promedio' => 0],
            '31-60' => ['clientes' => 0, 'monto' => 0.0, 'dias_promedio' => 0],
            '61-90' => ['clientes' => 0, 'monto' => 0.0, 'dias_promedio' => 0],
            '90+' => ['clientes' => 0, 'monto' => 0.0, 'dias_promedio' => 0],
        ];

        $totalDias = 0;
        $totalClientes = 0;

        foreach ($clientes as $cliente) {
            $rango = $cliente->getRangoEnvejecimientoCategorical();
            $dias = $cliente->getRangoEnvejecimiento();
            $montoCliente = $cliente->cobranzas()
                ->where('estado', '!=', 'pagado')
                ->sum('monto') ?? 0;

            if (array_key_exists($rango, $resumen)) {
                $resumen[$rango]['clientes']++;
                $resumen[$rango]['monto'] += $montoCliente;
            }

            $totalDias += $dias;
            $totalClientes++;

            // Agregar a la categoría correcta incluso si no está en los 5 principales
            if (! array_key_exists($rango, $resumen)) {
                $resumen['90+']['clientes']++; // fallback
            }
        }

        // Calcular promedios
        if ($totalClientes > 0) {
            foreach ($resumen as $clave => $datos) {
                $clientesRango = collect($clientes)->filter(fn ($c) => $c->getRangoEnvejecimientoCategorical() === $clave);
                if ($clientesRango->count() > 0) {
                    $resumen[$clave]['dias_promedio'] = round(
                        collect($clientesRango)->avg(fn ($c) => $c->getRangoEnvejecimiento()), 1
                    );
                }
            }
        }

        return $resumen;
    }

    /**
     * Obtener cartera vencida (todos los clientes con al menos un movimiento vencido).
     *
     * @param  Collection|Cliente[]  $clientes
     * @return Collection Clientes con cartera vencida
     */
    public static function carteraVencida(Collection $clientes): Collection
    {
        return $clientes->filter(fn ($cliente) => $cliente->tieneVencidos());
    }

    /**
     * Obtener reporte de riesgo ejecutivo.
     *
     * @param  Collection|Cliente[]  $clientes
     * @return array ['total' => int, 'riesgo_alto' => int, 'riesgo_medio' => int, 'riesgo_bajo' => int, 'total_monto' => float]
     */
    public static function reporteRiesgoEjecutivo(Collection $clientes): array
    {
        $riesgos = ['alto' => 0, 'medio' => 0, 'bajo' => 0];
        $totalMonto = 0.0;

        foreach ($clientes as $cliente) {
            $rango = self::calcularRango($cliente);
            $riesgos[$rango['riesgo']]++;

            $totalMonto += $cliente->cobranzas()
                ->where('estado', '!=', 'pagado')
                ->sum('monto') ?? 0;
        }

        return [
            'total_clientes' => $clientes->count(),
            'total_monto_pendiente' => round($totalMonto, 2),
            'distribucion_riesgo' => [
                'alto' => $riesgos['alto'],
                'medio' => $riesgos['medio'],
                'bajo' => $riesgos['bajo'],
            ],
            'porcentaje_alto' => $clientes->count() > 0 ? round(($riesgos['alto'] / $clientes->count()) * 100, 1) : 0,
        ];
    }
}
