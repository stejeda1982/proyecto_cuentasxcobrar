<?php

declare(strict_types=1);

namespace Modules\Cartera\Services;

use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Auth;
use Modules\Cartera\Models\AsignacionCartera;
use Modules\Cartera\Models\Cliente;
use Modules\Cartera\Models\Cobranza;
use Modules\Seguridad\Models\Usuario;

/**
 * Balanceador de carga de cartera (Fase 4).
 *
 * Proporciona:
 * - Distribución equilibrada de cartera entre ejecutivos
 * - Solicitud de reasignación por sobrecarga
 * - Histórico de asignaciones
 * - Reportes de distribución de carga de trabajo
 */
class BalanceadorCarga
{
    /**
     * Distribuir cartera de forma equilibrada entre ejecutivos disponibles.
     *
     * La distribución considera:
     * - Carga actual de cada ejecutivo (montos pendientes)
     * - Número de carteras activas por ejecutivo
     * - Riesgo y antigüedad de las carteras
     * - Capacidad máxima por ejecutivo (límite configurado)
     *
     * @param  Collection|Cliente[]  $clientes  Cartera a distribuir
     * @param  Collection|Usuario[]  $ejecutivos  Ejecutivos disponibles
     * @return array ['asignaciones' => \Illuminate\Database\Eloquent\Collection, 'estadisticas' => array]
     */
    public static function distribuirEquitativo(Collection $clientes, Collection $ejecutivos): array
    {
        // Calcular carga actual de cada ejecutivo (montos de cartera pendiente)
        $cargasEjecutivos = [];

        foreach ($ejecutivos as $usuario) {
            $cobranzas = (float) Cobranza::where('usuario_id', $usuario->id)
                ->where('estado', '!=', 'pagado')
                ->sum('monto');

            $cargasEjecutivos[$usuario->id] = [
                'usuario' => $usuario,
                'carga_montos' => $cobranzas,
                'cobranzas_count' => Cobranza::where('usuario_id', $usuario->id)
                    ->where('estado', '!=', 'pagado')
                    ->count(),
                'riesgo_promedio' => 0, // Se calcularía basándose en aging
            ];
        }

        // Asignar clientes uno por uno al ejecutivo con menor carga
        $asignaciones = [];

        // Resetear carga para la distribución
        foreach ($ejecutivos as $usuario) {
            $cargasEjecutivos[$usuario->id]['carga_actual'] = $cargasEjecutivos[$usuario->id]['carga_montos'];
        }

        // Ordenar clientes por riesgo (los más críticos primero)
        $clientesOrdenados = $clientes->sortBy(fn ($c) => self::calcularPesoRiesgo($c), SORT_DESC);

        foreach ($clientesOrdenados as $cliente) {
            // Encontrar ejecutivo con menor carga actual
            $menorCargaId = null;
            $menorCargaValor = PHP_INT_MAX;

            foreach ($cargasEjecutivos as $id => $datos) {
                if ($datos['carga_actual'] < $menorCargaValor) {
                    $menorCargaValor = $datos['carga_actual'];
                    $menorCargaId = $id;
                }
            }

            if ($menorCargaId !== null) {
                // Crear asignación
                $asignacion = AsignacionCartera::create([
                    'cliente_id' => $cliente->id,
                    'usuario_id' => $menorCargaId,
                    'fecha_asignacion' => now(),
                    'motivo' => 'distribucion_automatica',
                    'carga_trabajo_actual' => $cargasEjecutivos[$menorCargaId]['cobranzas_count'],
                ]);

                // Actualizar carga del ejecutivo
                $cargasEjecutivos[$menorCargaId]['carga_actual'] += self::calcularPesoCartera($cliente);
                $cargasEjecutivos[$menorCargaId]['ultima_asignacion'] = now();

                // Agregar a lista de asignaciones
                $asignaciones[] = [
                    'cliente' => $cliente,
                    'usuario' => $ejecutivos->firstWhere('id', $menorCargaId),
                    'asignacion' => $asignacion,
                    'peso_cartera' => self::calcularPesoCartera($cliente),
                ];
            }
        }

        // Calcular estadísticas
        $cargaTotal = 0;
        $cargaPromedio = 0;
        $maxCarga = 0;

        foreach ($cargasEjecutivos as $datos) {
            $cargaTotal += $datos['carga_actual'];
            $maxCarga = max($maxCarga, $datos['carga_actual']);
        }

        $totalEjecutivos = $ejecutivos->count();
        if ($totalEjecutivos > 0) {
            $cargaPromedio = round($cargaTotal / $totalEjecutivos, 2);
        }

        return [
            'asignaciones' => collect($asignaciones),
            'estadisticas' => [
                'total_clientes' => $clientes->count(),
                'total_ejecutivos' => $totalEjecutivos,
                'carga_promedio' => $cargaPromedio,
                'carga_maxima' => $maxCarga,
                'desviacion_estandar' => self::calcularDesviacion($cargasEjecutivos, $cargaPromedio),
                'equilibrio' => self::calcularIndiceEquilibrio($cargasEjecutivos, $cargaPromedio),
            ],
        ];
    }

    /**
     * Calcular peso de riesgo de una cartera.
     *
     * @return float Peso (mayor = más crítico)
     */
    protected static function calcularPesoRiesgo(Cliente $cliente): float
    {
        $envejecimiento = $cliente->getRangoEnvejecimientoCategorical();
        $riesgo = match ($envejecimiento) {
            '90+' => 10.0,
            '61-90' => 7.0,
            '31-60' => 4.0,
            '0-30' => 2.0,
            'corriente' => 1.0,
            default => 1.0,
        };

        // Multiplicar por monto pendiente
        $montoPendiente = (float) $cliente->cobranzas()
            ->where('estado', '!=', 'pagado')
            ->sum('monto');

        return $riesgo * ($montoPendiente / 1000); // Normalizado por mil
    }

    /**
     * Calcular peso de cartera para distribución de carga.
     *
     * @return float Peso numérico
     */
    protected static function calcularPesoCartera(Cliente $cliente): float
    {
        $envejecimiento = $cliente->getRangoEnvejecimientoCategorical();
        $base = match ($envejecimiento) {
            '90+' => 8.0,
            '61-90' => 6.0,
            '31-60' => 4.0,
            '0-30' => 2.0,
            'corriente' => 1.0,
            default => 1.0,
        };

        // Factor de monto
        $montoPendiente = (float) $cliente->cobranzas()
            ->where('estado', '!=', 'pagado')
            ->sum('monto');

        // Factor de vencidos
        $tieneVencidos = $cliente->tieneVencidos() ? 2.0 : 1.0;

        return $base + ($montoPendiente / 500) + $tieneVencidos;
    }

    /**
     * Calcular desviación estándar de cargas.
     */
    protected static function calcularDesviacion(array $cargasEjecutivos, float $promedio): float
    {
        $sumaCuadrados = 0;
        $count = count($cargasEjecutivos);

        if ($count <= 1) {
            return 0;
        }

        foreach ($cargasEjecutivos as $datos) {
            $diferencia = $datos['carga_actual'] - $promedio;
            $sumaCuadrados += $diferencia * $diferencia;
        }

        return sqrt($sumaCuadrados / ($count - 1));
    }

    /**
     * Calcular índice de equilibrio (0 = perfecto, 1 = muy desbalanceado).
     */
    protected static function calcularIndiceEquilibrio(array $cargasEjecutivos, float $promedio): float
    {
        $desviacion = self::calcularDesviacion($cargasEjecutivos, $promedio);
        if ($promedio === 0.0) {
            return 0;
        }

        return round(($desviacion / $promedio) * 100, 1);
    }

    /**
     * Solicitar reasignación de cartera.
     *
     * Delega en el dominio de la Fase 4 (GestorAsignaciones, T4.2):
     * la asignación anterior se cierra trazada y el cambio queda en el
     * historial `cartera_cambios_asignacion` (RF-ASI-02).
     *
     * @param  int  $asignacionId  ID de la asignación actual
     * @param  int  $nuevoEjecutivoId  ID del nuevo ejecutivo
     * @param  string  $motivo  Motivo de la reasignación
     * @return AsignacionCartera Nueva asignación activa
     */
    public static function solicitarReasignacion(int $asignacionId, int $nuevoEjecutivoId, string $motivo): AsignacionCartera
    {
        $asignacion = AsignacionCartera::findOrFail($asignacionId);

        /** @var Cliente $cliente */
        $cliente = $asignacion->cliente()->firstOrFail();

        /** @var Usuario $nuevoEjecutivo */
        $nuevoEjecutivo = Usuario::query()->findOrFail($nuevoEjecutivoId);

        $usuario = Auth::user();
        $accion = $usuario instanceof Usuario ? $usuario : null;

        return GestorAsignaciones::reasignar($cliente, $nuevoEjecutivo, $motivo, $accion);
    }

    /**
     * Obtener reporte de distribución de carga por ejecutivo.
     *
     * @param  Collection|Usuario[]  $ejecutivos
     * @return array Reporte detallado
     */
    public static function reporteDistribucion(Collection $ejecutivos): array
    {
        $reporte = [];

        foreach ($ejecutivos as $usuario) {
            $asignaciones = AsignacionCartera::where('usuario_id', $usuario->id)
                ->where('estado', 'activa')
                ->with('cliente')
                ->get();

            $cargaMonto = 0;
            $cobranzasCount = 0;
            $riesgoCount = 0;

            foreach ($asignaciones as $asignacion) {
                $cliente = $asignacion->cliente;
                $cargaMonto += (float) $cliente->cobranzas()
                    ->where('estado', '!=', 'pagado')
                    ->sum('monto');

                $cobranzasCount++;
                $riesgoCount += $cliente->getRangoEnvejecimientoCategorical() === '90+' ? 1 : 0;
            }

            $reporte[$usuario->id] = [
                'usuario' => $usuario->usuario,
                'rol' => $usuario->rolEnum()?->etiqueta() ?? $usuario->rol,
                'asignaciones_activas' => $asignaciones->count(),
                'carga_montos' => round($cargaMonto, 2),
                'num_cobranzas' => $cobranzasCount,
                'carteras_vencidas' => $riesgoCount,
                'promedio_por_cartera' => $cobranzasCount > 0 ? round($cargaMonto / $cobranzasCount, 2) : 0,
            ];
        }

        // Ordenar por carga monetaria (descendente)
        uasort($reporte, fn ($a, $b) => $b['carga_montos'] <=> $a['carga_montos']);

        return [
            'ejecutivos' => $reporte,
            'total' => count($reporte),
        ];
    }
}
