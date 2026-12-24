<?php

declare(strict_types=1);

namespace App\Services;

use Illuminate\Support\Facades\DB;
use Modules\Cartera\Models\Cliente;
use Modules\Cartera\Models\Cobranza;
use Modules\Cartera\Models\PromesaPago;
use Modules\Seguridad\Models\Usuario;

/**
 * Servicio de KPIs ejecutivos (Fase 5).
 *
 * Proporciona indicadores clave para el dashboard ejecutivo:
 * - Cartera total, vencida, en proceso
 * - Métricas de cobranza
 * - Eficiencia del equipo
 * - Tendencias temporales
 */
class KpiService
{
    /**
     * Obtener KPIs principales para el dashboard ejecutivo.
     *
     * @return array KPIs estructurados
     */
    public function obtenerKpisPrincipales(): array
    {
        // Total de clientes activos
        $totalClientes = Cliente::where('activo', true)->count();

        // Monto total cartera pendiente. PDO pgsql devuelve los agregados
        // NUMERIC como string (SQLite entrega int|float), así que se
        // normaliza a float para operar y redondear en cualquier driver.
        $totalCartera = (float) (DB::table('cartera_cobranzas')
            ->where('estado', '!=', 'pagado')
            ->sum('monto') ?? 0);

        // Monto vencido
        $montoVencido = (float) (DB::table('cartera_cobranzas')
            ->where('fecha_vencimiento', '<', now())
            ->where('estado', '!=', 'pagado')
            ->sum('monto') ?? 0);

        // Porcentaje de cartera vencida
        $pctVencido = $totalCartera > 0 ? round(($montoVencido / $totalCartera) * 100, 2) : 0;

        // Clientes con riesgo alto
        $clientesRiesgoAlto = Cliente::where('activo', true)
            ->whereHas('cobranzas', fn ($q) => $q
                ->where('estado', '!=', 'pagado')
                ->where('fecha_vencimiento', '<', now())
            )->count();

        // Promesas activas y su cumplimiento
        $promesasActivas = PromesaPago::where('estado', 'activa')->count();
        $promesasIncumplidas = PromesaPago::where('estado', 'incumplida')->count();

        // Cobranzas del último mes (para tendencia)
        $ultimoMes = now()->subMonth();
        $cobranzasMes = DB::table('cartera_cobranzas')
            ->where('fecha_movimiento', '>=', $ultimoMes)
            ->where('estado', '!=', 'pagado')
            ->count();

        // Evolución simple: comparar último mes vs mes anterior
        $mesAnterior = now()->subMonths(2);
        $cobranzasMesAnterior = DB::table('cartera_cobranzas')
            ->where('fecha_movimiento', '>=', $mesAnterior)
            ->where('fecha_movimiento', '<', $ultimoMes)
            ->where('estado', '!=', 'pagado')
            ->count();

        $evolucionCobranzas = $cobranzasMesAnterior > 0
            ? round((($cobranzasMes - $cobranzasMesAnterior) / $cobranzasMesAnterior) * 100, 1)
            : ($cobranzasMes > 0 ? 100.0 : 0.0);

        return [
            'kpis' => [
                'cartera_total' => [
                    'monto' => round($totalCartera, 2),
                    'clientes' => $totalClientes,
                    'monto_promedio_por_cliente' => $totalClientes > 0 ? round($totalCartera / $totalClientes, 2) : 0,
                ],
                'vencido' => [
                    'monto' => round($montoVencido, 2),
                    'porcentaje_cartera' => $pctVencido,
                    'clientes_afectados' => $clientesRiesgoAlto,
                ],
                'promesas' => [
                    'activas' => $promesasActivas,
                    'incumplidas' => $promesasIncumplidas,
                    'tasa_incumplimiento' => $promesasActivas > 0 ? round(($promesasIncumplidas / $promesasActivas) * 100, 1) : 0,
                ],
                'actividad' => [
                    'cobranzas_ultimo_mes' => $cobranzasMes,
                    'evolucion_percent' => $evolucionCobranzas,
                    'es_positiva' => $evolucionCobranzas >= 0,
                ],
            ],
            'timestamp' => now(),
        ];
    }

    /**
     * Obtener distribución de cartera por rango de envejecimiento.
     *
     * @return array Distribución por rangos
     */
    public function distribucionRangosEnvejecimiento(): array
    {
        $clientes = Cliente::where('activo', true)->get();

        $conteo = [
            'corriente' => 0,
            '0-30' => 0,
            '31-60' => 0,
            '61-90' => 0,
            '90+' => 0,
        ];

        $montoPorRango = [
            'corriente' => 0.0,
            '0-30' => 0.0,
            '31-60' => 0.0,
            '61-90' => 0.0,
            '90+' => 0.0,
        ];

        foreach ($clientes as $cliente) {
            $rango = $cliente->getRangoEnvejecimientoCategorical();

            if (array_key_exists($rango, $conteo)) {
                $conteo[$rango]++;
                $montoPendiente = $cliente->cobranzas()
                    ->where('estado', '!=', 'pagado')
                    ->sum('monto') ?? 0;
                $montoPorRango[$rango] += $montoPendiente;
            }
        }

        // Calcular porcentajes
        $totalClientes = $clientes->count();
        $totalCartera = array_sum($montoPorRango);

        $resultado = [];
        foreach ($conteo as $rango => $cantidad) {
            $resultado[$rango] = [
                'clientes' => $cantidad,
                'porcentaje' => $totalClientes > 0 ? round(($cantidad / $totalClientes) * 100, 1) : 0,
                'monto' => round($montoPorRango[$rango], 2),
                'porcentaje_monto' => $totalCartera > 0 ? round(($montoPorRango[$rango] / $totalCartera) * 100, 2) : 0,
            ];
        }

        return $resultado;
    }

    /**
     * Obtener reporte de rendimiento por ejecutivo/usuario.
     *
     * @return array Rendimiento por usuario
     */
    public function reporteRendimientoEjecutivo(): array
    {
        // Obtener usuarios con rol de cobranza o supervisor
        // (la tabla usuarios no tiene columna 'rol': usa rol_id con FK a
        // seguridad.roles, cuyo slug identifica el rol)
        $usuarios = Usuario::whereHas('rol', fn ($q) => $q->whereIn('slug', ['supervisor', 'especialista', 'adm_cartera']))->get();

        $reporte = [];

        foreach ($usuarios as $usuario) {
            // Cobranzas atribuidas a este usuario (por usuario_id en cobranzas)
            $cobranzas = Cobranza::where('usuario_id', $usuario->id)
                ->where('estado', '!=', 'pagado')
                ->get();

            $totalMonto = $cobranzas->sum(fn ($c) => $c->monto) ?? 0;
            $cobranzasPagadas = $cobranzas->where('estado', 'pagado')->count();
            $cobranzasVencidas = $cobranzas->where('fecha_vencimiento', '<', now())->where('estado', '!=', 'pagado')->count();

            $reporte[$usuario->id] = [
                'usuario' => $usuario->usuario,
                'rol' => $usuario->rolEnum()?->etiqueta() ?? $usuario->rol,
                'cobranzas_asignadas' => $cobranzas->count(),
                'monto_total' => round($totalMonto, 2),
                'cobranzas_pagadas' => $cobranzasPagadas,
                'cobranzas_vencidas' => $cobranzasVencidas,
                'tasa_cobro' => $cobranzas->count() > 0 ? round(($cobranzasPagadas / $cobranzas->count()) * 100, 1) : 0,
                'ultima_actividad' => $cobranzas->isNotEmpty()
                    ? $cobranzas->max('fecha_movimiento')
                    : null,
            ];
        }

        // Ordenar por monto total (descendente)
        uasort($reporte, fn ($a, $b) => $b['monto_total'] <=> $a['monto_total']);

        return [
            'usuarios' => $reporte,
            'total_usuario' => count($reporte),
        ];
    }

    /**
     * Obtener reporte de promesas por vencer (próximos 7, 15, 30 días).
     *
     * @return array Promesas por período
     */
    public function reportePromesasPorPeriodo(): array
    {
        $ahora = now();
        $en7Dias = $ahora->copy()->addDays(7);
        $en15Dias = $ahora->copy()->addDays(15);
        $en30Dias = $ahora->copy()->addDays(30);

        $promesas = PromesaPago::where('estado', 'activa')->get();

        $porPeriodo = [
            'hasta_7_dias' => 0,
            'de_8_a_15_dias' => 0,
            'de_16_a_30_dias' => 0,
            'despues_30_dias' => 0,
            'ya_vencidas' => 0,
        ];

        foreach ($promesas as $promesa) {
            $dias = $promesa->diasParaCumplir();

            if ($dias <= 0) {
                $porPeriodo['ya_vencidas']++;
            } elseif ($dias <= 7) {
                $porPeriodo['hasta_7_dias']++;
            } elseif ($dias <= 15) {
                $porPeriodo['de_8_a_15_dias']++;
            } elseif ($dias <= 30) {
                $porPeriodo['de_16_a_30_dias']++;
            } else {
                $porPeriodo['despues_30_dias']++;
            }
        }

        return [
            'promesas' => $promesas->count(),
            'por_periodo' => $porPeriodo,
            'urgente' => $porPeriodo['hasta_7_dias'] + $porPeriodo['de_8_a_15_dias'],
        ];
    }
}
