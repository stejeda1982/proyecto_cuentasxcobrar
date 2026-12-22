<?php

declare(strict_types=1);

namespace Modules\Cartera\Services;

use Carbon\CarbonInterface;
use Illuminate\Support\Facades\DB;
use Modules\Cartera\Models\Factura;
use Modules\Cartera\Models\TransicionNivel;

/**
 * Escalada automática de niveles de cobranza (Fase 2, T2.2, RF-CAR-02).
 *
 * El recálculo programado recorre las facturas gestionables
 * (vigente|vencida, RF-CAR-05), recomputa su aging con los umbrales
 * vigentes (RF-CAR-01) y sincroniza las columnas denormalizadas que
 * consume la bandeja priorizada (RF-CAR-03, RF-CAR-06). Cuando el
 * nivel que corresponde difiere del almacenado, la factura transiciona
 * de nivel y la transición queda registrada en
 * `cartera_transiciones_nivel` con su contexto para auditoría.
 *
 * Las castigadas y conciliadas quedan congeladas: su aging y nivel
 * dejan de moverse al salir de la bandeja. El paso vigente→vencida es
 * automático en el mismo pase (según lo declarado por la máquina de
 * estados de Factura).
 */
class EscaladorNiveles
{
    /**
     * Recalcular el aging y sincronizar los niveles de TODA la cartera
     * gestionable, por lotes (cartera grande sin agotar memoria).
     *
     * @param  CarbonInterface|null  $hoy  Fecha de referencia (pruebas y corridas reproducibles)
     * @param  int|null  $clienteId  Recalcular solo las facturas de un cliente
     * @return array{procesadas:int, escaladas:int, descensos:int, vencidas_nuevas:int}
     */
    public static function recalcularTodo(?CarbonInterface $hoy = null, ?int $clienteId = null): array
    {
        $resumen = ['procesadas' => 0, 'escaladas' => 0, 'descensos' => 0, 'vencidas_nuevas' => 0];

        Factura::query()
            ->whereIn('estado', ['vigente', 'vencida']) // gestionables (RF-CAR-05)
            ->when($clienteId !== null, fn ($consulta) => $consulta->where('cliente_id', $clienteId))
            ->orderBy('id')
            ->chunkById(500, function ($lote) use (&$resumen, $hoy): void {
                foreach ($lote as $factura) {
                    $resultado = self::recalcular($factura, $hoy);

                    $resumen['procesadas']++;

                    if ($resultado['vencida_nueva']) {
                        $resumen['vencidas_nuevas']++;
                    }

                    if ($resultado['transicion'] !== null) {
                        $resumen[$resultado['transicion']->esEscalada() ? 'escaladas' : 'descensos']++;
                    }
                }
            });

        return $resumen;
    }

    /**
     * Recalcular el aging de una factura, transicionar su estado si el
     * vencimiento ya pasó y registrar la transición de nivel si la hay.
     *
     * @param  CarbonInterface|null  $hoy  Fecha de referencia del recálculo
     * @return array{dias_vencidos:int, bucket:string, nivel:string, vencida_nueva:bool, transicion:TransicionNivel|null}
     */
    public static function recalcular(Factura $factura, ?CarbonInterface $hoy = null): array
    {
        $dias = CalculadorAgingFacturas::diasVencidos($factura->fecha_vencimiento, $hoy);
        $bucket = CalculadorAgingFacturas::bucket($dias);
        $nivel = CalculadorAgingFacturas::nivelCobranza($dias);

        // Vigente→vencida es automática con el recálculo (RF-CAR-05).
        $vencidaNueva = false;
        if ($factura->estado === 'vigente' && $dias > 0) {
            $vencidaNueva = $factura->cambiarEstado('vencida');
        }

        $nivelAnterior = $factura->nivel_cobranza;

        // Denormalizado para la bandeja (RF-CAR-03/06): un solo índice
        // resuelve filtros y orden sin recalcular nada en la lectura.
        $factura->dias_vencidos = $dias;
        $factura->bucket_aging = $bucket;
        $factura->nivel_cobranza = $nivel;
        $factura->fecha_calculo = $hoy ?? now();
        $factura->save();

        $transicion = null;
        if ($nivelAnterior !== $nivel) {
            $transicion = self::registrarTransicion($factura, $nivelAnterior, $nivel, $dias, $bucket);
        }

        return [
            'dias_vencidos' => $dias,
            'bucket' => $bucket,
            'nivel' => $nivel,
            'vencida_nueva' => $vencidaNueva,
            'transicion' => $transicion,
        ];
    }

    /** Registrar la transición de nivel con el contexto del momento. */
    protected static function registrarTransicion(
        Factura $factura,
        string $nivelAnterior,
        string $nivelNuevo,
        int $diasVencidos,
        string $bucket,
    ): TransicionNivel {
        return DB::transaction(function () use ($factura, $nivelAnterior, $nivelNuevo, $diasVencidos, $bucket) {
            return TransicionNivel::create([
                'factura_id' => $factura->id,
                'nivel_anterior' => $nivelAnterior,
                'nivel_nuevo' => $nivelNuevo,
                'dias_vencidos' => $diasVencidos,
                'bucket_aging' => $bucket,
                'saldo_pendiente' => $factura->saldo_pendiente,
                'origen' => 'recalculo',
            ]);
        });
    }
}
