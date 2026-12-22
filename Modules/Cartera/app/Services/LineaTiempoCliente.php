<?php

declare(strict_types=1);

namespace Modules\Cartera\Services;

use Carbon\CarbonInterface;
use Illuminate\Support\Collection;
use Modules\Cartera\Models\Cliente;
use Modules\Cartera\Models\TransicionNivel;

/**
 * Línea de tiempo de la relación con el cliente (Fase 3, T3.2,
 * RF-COB-03): unifica en una sola secuencia cronológica las acciones de
 * cobranza (RF-COB-02), los movimientos de cobranza, las promesas de
 * pago (RF-COB-05) y las escaladas de nivel trazadas por el recálculo
 * (T2.2, RF-CAR-02). Cada entrada lleva tipo, fecha, título, detalle y
 * el usuario responsable — el criterio de aceptación de la fase pide
 * que la acción registrada aparezca con usuario y fecha.
 *
 * Orden: el evento más reciente primero (lectura de bandeja y ficha).
 */
class LineaTiempoCliente
{
    /**
     * Secuencia unificada de la relación con el cliente.
     *
     * @return Collection<int, array{tipo:string, fecha:CarbonInterface, titulo:string, detalle:string, usuario:string}>
     */
    public static function secuencia(Cliente $cliente): Collection
    {
        $eventos = collect();

        foreach ($cliente->accionesCobranza()->with('usuario')->get() as $accion) {
            $eventos->push([
                'tipo' => 'accion',
                'fecha' => $accion->fecha_realizacion ?? $accion->fecha_programada,
                'titulo' => 'Acción: '.($accion->getEstadoTexto()),
                'detalle' => trim(($accion->tipo_accion.' — '.($accion->descripcion ?? '')).' '.($accion->resultado !== null ? '· resultado: '.$accion->resultado : '')),
                'usuario' => $accion->usuario->nombre ?? 'sistema',
            ]);
        }

        foreach ($cliente->cobranzas()->with('usuario')->get() as $movimiento) {
            $eventos->push([
                'tipo' => 'cobranza',
                'fecha' => $movimiento->fecha_movimiento,
                'titulo' => 'Movimiento de '.($movimiento->tipo_movimiento ?? 'cartera'),
                'detalle' => trim(($movimiento->descripcion ?? '').' monto: '.number_format((float) $movimiento->monto, 2).' MXN · estado: '.$movimiento->estado),
                'usuario' => $movimiento->usuario->nombre ?? 'sistema',
            ]);
        }

        foreach ($cliente->promesasPago()->with('usuario')->get() as $promesa) {
            $eventos->push([
                'tipo' => 'promesa',
                'fecha' => $promesa->fecha_limite_cumplimiento,
                'titulo' => 'Promesa de pago ('.$promesa->estado.')',
                'detalle' => trim(($promesa->descripcion ?? '').' monto: '.number_format((float) $promesa->monto_prometido, 2).' MXN · límite: '.$promesa->fecha_limite_cumplimiento->format('Y-m-d')),
                'usuario' => $promesa->usuario->nombre ?? 'sistema',
            ]);
        }

        $idsFacturas = $cliente->facturas()->pluck('id');

        TransicionNivel::query()
            ->whereIn('factura_id', $idsFacturas)
            ->orderBy('created_at')
            ->get()
            ->each(function (TransicionNivel $transicion) use ($eventos): void {
                $movimiento = $transicion->esEscalada() ? 'escalada' : 'descenso';

                $eventos->push([
                    'tipo' => 'escalada',
                    'fecha' => $transicion->created_at,
                    'titulo' => ucfirst($movimiento).' de nivel '.$transicion->nivel_anterior.' → '.$transicion->nivel_nuevo,
                    'detalle' => trim('folio '.$transicion->factura->folio.' · '.$transicion->dias_vencidos.' días · bucket '.$transicion->bucket_aging),
                    'usuario' => 'recálculo programado',
                ]);
            });

        return $eventos
            ->sortByDesc(fn (array $evento): string => ($evento['fecha'] instanceof CarbonInterface ? $evento['fecha']->format('YmdHisu') : '0'))
            ->values();
    }
}
