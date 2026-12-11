<?php

declare(strict_types=1);

namespace Modules\Cartera\Services;

use Modules\Cartera\Models\Cliente;
use Modules\Cartera\Models\Cobranza;
use Modules\Cartera\Models\PromesaPago;
use Illuminate\Support\Collection;

/**
 * Motor de detección de vencimientos y acciones automáticas (Fase 3 preparatoria).
 *
 * Detecta automáticamente:
 * - Cuentas que requieren recordatorio
 * - Promesas que se van a incumplir
 * - Carteras para escalar a supervisor
 */
class MotorVencimientos
{
    /**
     * Obtener clientes que requieren recordatorio de pago.
     *
     * Se consideran clientes con cartera en rangos 61-90 o 90+ días,
     * o con promesas vencidas.
     *
     * @param Collection|Cliente[] $clientes
     * @return Collection Clientes con recordatorio necesario
     */
    public static function clientesConRecordatorio(Collection $clientes): Collection
    {
        return $clientes->filter(fn($cliente) => {
            $rango = $cliente->getRangoEnvejecimientoCategorical();
            $tieneVencidos = $cliente->tieneVencidos();

            // Recordatorio si: 61-90 días O 90+ días O tiene vencidos
            return in_array($rango, ['61-90', '90+']) || $tieneVencidos;
        });
    }

    /**
     * Obtener clientes con promesas de pago próximas a incumplirse.
     *
     * Una promesa se considera "próxima a incumplir" si falta menos de 3 días
     * para la fecha límite.
     *
     * @param Collection|Cliente[] $clientes
     * @return Collection Clientes con promesas en riesgo
     */
    public static function clientesPromesasProximas(Collection $clientes): Collection
    {
        return $clientes->filter(fn($cliente) => {
            $promesas = $cliente->promesasPago()
                ->where('estado', 'activa')
                ->get();

            foreach ($promesas as $promesa) {
                $diasFalta = $promesa->diasParaCumplir();

                // Próximo a incumplir: menos de 3 días faltan
                // O ya vencida: fecha límite pasó
                if ($diasFalla <= 3 && $diasFalla >= -1) {
                    return true;
                }
            }

            return false;
        });
    }

    /**
     * Obtener cartera que requiere escalación a supervisor.
     *
     * Se escalan:
     * - Carteras en rango 90+ días
     * - Carteras con monto vencido > 50% del límite
     * - Promesas incumplidas
     *
     * @param Collection|Cliente[] $clientes
     * @return Collection Clientes para escalación
     */
    public static function clientesEscalacion(Collection $clientes): Collection
    {
        return $clientes->filter(fn($cliente) => {
            $rango = $cliente->getRangoEnvejecimientoCategorical();

            // Rango 90+ días siempre requiere escalación
            if ($rango === '90+') {
                return true;
            }

            // Verificar si monto vencido > 50% límite
            $totalPendiente = $cliente->cobranzas()
                ->where('estado', '!=', 'pagado')
                ->where('fecha_vencimiento', '<', now())
                ->sum('monto') ?? 0;

            $limite = $cliente->limite_credito ?? 0;

            if ($limite > 0 && ($totalPendiente / $limite) >= 0.5) {
                return true;
            }

            // Verificar promesas incumplidas
            $promesasIncumplidas = $cliente->promesasPago()
                ->where('estado', 'incumplida')
                ->count();

            if ($promesasIncumplidas > 0) {
                return true;
            }

            return false;
        });
    }

    /**
     * Generar acciones automáticas sugeridas para un cliente.
     *
     * @param Cliente $cliente
     * @return array Acciones sugeridas [tipo, descripcion, prioridad]
     */
    public static function accionesSugeridas(Cliente $cliente): array
    {
        $acciones = [];
        $rango = $cliente->getRangoEnvejecimientoCategorical();

        switch ($rango) {
            case 'corriente':
                // Ninguna acción necesaria, mantener vigilancia normal
                break;

            case '0-30':
                // Recordatorio suave por correo/mensaje
                $acciones[] = [
                    'tipo' => 'recordatorio_suave',
                    'descripcion' => 'Recordatorio de pago próximo a vencer',
                    'prioridad' => 'baja',
                ];
                break;

            case '31-60':
                // Recordatorio medio + llamada telefónica
                $acciones[] = [
                    'tipo' => 'llamada',
                    'descripcion' => 'Seguimiento de cartera 31-60 días',
                    'prioridad' => 'media',
                ];
                $acciones[] = [
                    'tipo' => 'email',
                    'descripcion' => 'Recordatorio por correo escrito',
                    'prioridad' => 'media',
                ];
                break;

            case '61-90':
                // Llamada fuerte + propuesta de plan de pagos
                $acciones[] = [
                    'tipo' => 'llamada_fuerte',
                    'descripcion' => 'Seguimiento intensivo cartera 61-90 días',
                    'prioridad' => 'alta',
                ];
                $acciones[] = [
                    'tipo' => 'propuesta_plan_pagos',
                    'descripcion' => 'Proponer plan de pagos a 3 o 6 meses',
                    'prioridad' => 'alta',
                ];
                break;

            case '90+':
                // Escalación a supervisor + carta formal
                $acciones[] = [
                    'tipo' => 'escalacion_supervisor',
                    'descripcion' => 'Cartera >90 días requiere supervisión',
                    'prioridad' => 'critica',
                ];
                $acciones[] = [
                    'tipo' => 'carta_formal',
                    'descripcion' => 'Notificación legal de intención de cobro',
                    'prioridad' => 'critica',
                ];
                break;

            default:
                break;
        }

        // Agregar acción de promesas si aplica
        $promesas = $cliente->promesasPago()->where('estado', 'activa')->count();
        if ($promesas > 0) {
            $promesaVencida = $cliente->promesasPago()
                ->where('estado', '!=', 'cumplida')
                ->where('fecha_limite_cumplimiento', '<', now())
                ->first();

            if ($promesaVencida) {
                $acciones[] = [
                    'tipo' => 'seguimiento_promesa',
                    'descripcion' => 'Promesa de pago vencida - seguimiento inmediato',
                    'prioridad' => 'alta',
                ];
            }
        }

        return $acciones;
    }

    /**
     * Obtener reporte resumen de vencimientos para dashboard.
     *
     * @param Collection|Cliente[] $clientes
     * @return array Resumen para UI/dashboard
     */
    public static function reporteDashboard(Collection $clientes): array
    {
        $totalClientes = $clientes->count();
        $totalMonto = 0.0;

        $conteoRangos = [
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

        $alertas = [
            'promesas_proximas' => 0,
            'escalacion_necesaria' => 0,
            'vencidos_criticos' => 0,
        ];

        foreach ($clientes as $cliente) {
            $rango = $cliente->getRangoEnvejecimientoCategorical();
            $dias = $cliente->getRangoEnvejecimiento();
            $montoPendiente = $cliente->cobranzas()
                ->where('estado', '!=', 'pagado')
                ->sum('monto') ?? 0;

            $totalMonto += $montoPendiente;

            if (array_key_exists($rango, $conteoRangos)) {
                $conteoRangos[$rango]++;
                $montoPorRango[$rango] += $montoPendiente;
            }

            // Contar alertas
            if (in_array($rango, ['61-90', '90+'])) {
                $alertas['escalacion_necesaria']++;
            }

            if ($cliente->tieneVencidos()) {
                $alertas['vencidos_criticos']++;
            }

            $promesas = $cliente->promesasPago()->where('estado', 'activa')->count();
            if ($promesas > 0) {
                $promesasVencidas = $cliente->promesasPago()
                    ->where('fecha_limite_cumplimiento', '<', now())
                    ->where('estado', '!=', 'cumplida')
                    ->count();

                if ($promesasVencidas > 0) {
                    $alertas['promesas_proximas']++;
                }
            }
        }

        // Calcular promedios
        $promedioGeneral = $totalClientes > 0 ? round($totalMonto / $totalClientes, 2) : 0;

        return [
            'total_clientes' => $totalClientes,
            'total_monto_pendiente' => round($totalMonto, 2),
            'promedio_por_cliente' => $promedioGeneral,
            'distribucion_rangos' => $conteoRangos,
            'monto_por_rango' => $montoPorRango,
            'alertas' => $alertas,
            'porcentaje_escalacion' => $totalClientes > 0 ? round((($alertas['escalacion_necesaria'] + $alertas['vencidos_criticos']) / $totalClientes) * 100, 1) : 0,
        ];
    }
}