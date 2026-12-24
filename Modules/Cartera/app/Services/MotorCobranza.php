<?php

declare(strict_types=1);

namespace Modules\Cartera\Services;

use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Auth;
use Modules\Cartera\Models\AccionCobranza;
use Modules\Cartera\Models\Cliente;
use Modules\Seguridad\Models\Usuario;

/**
 * Motor de automatización de cobranza (Fase 3).
 *
 * Proporciona:
 * - Generación automática de acciones de cobranza
 * - Recordatorios basados en reglas de negocio
 * - Seguimiento de promesas incumplidas
 * - Reportes de actividades de cobranza
 */
class MotorCobranza
{
    /**
     * Generar acciones de cobranza automáticas para un cliente.
     *
     * Las acciones se generan basándose en:
     * - Rango de envejecimiento del cliente
     * - Estado de promesas de pago
     * - Antigüedad de la última cobranza
     *
     * @return Collection Acciones generadas
     */
    public static function generarAccionesAutomaticas(Cliente $cliente): Collection
    {
        $acciones = Collection::make();

        $rango = $cliente->getRangoEnvejecimientoCategorical();
        $promesas = $cliente->promesasPago()->where('estado', '!=', 'cumplida')->get();
        $ultimaCobranza = $cliente->cobranzas()
            ->orderBy('fecha_movimiento', 'desc')
            ->first();

        // Regla 1: Carteras 61-90 días -> llamada de seguimiento
        if (in_array($rango, ['61-90', '90+'])) {
            $acciones->push(self::crearAccion($cliente, 'llamada', 'Seguimiento de cartera '.$rango, 'alta'));
        }

        // Regla 2: Promesas vencidas -> carta formal
        foreach ($promesas as $promesa) {
            if ($promesa->estaVencida() && $promesa->estado !== 'cumplida') {
                $acciones->push(self::crearAccion($cliente, 'carta', 'Promesa de pago vencida - '.$promesa->monto_prometido.' MXN', 'critica'));
            }
        }

        // Regla 3: Sin cobranza en últimos 30 días y cliente en rango 31-60 -> recordatorio suave
        if ($rango === '31-60' && $ultimaCobranza && $ultimaCobranza->fecha_movimiento->subDays(30) < now()) {
            $acciones->push(self::crearAccion($cliente, 'email', 'Recordatorio de cobro pending', 'media'));
        }

        // Regla 4: Cliente con límite de crédito alto y sin movimientos -> verificación
        if ($cliente->limite_credito > 5000 && ! $ultimaCobranza) {
            $acciones->push(self::crearAccion($cliente, 'llamada', 'Verificación de estado de cartera alta', 'media'));
        }

        // Regla 5: Carteras > 90 días con acción pending -> escalación
        if ($rango === '90+' && $cliente->tieneVencidos()) {
            $acciones->push(self::crearAccion($cliente, 'escalacion', 'Escalación a supervisor - cartera >90 días', 'critica'));
        }

        return $acciones->sortByDesc(fn ($a) => $a->getPrioridad() === 'critica' ? 1 : 0);
    }

    /**
     * Crear una acción de cobranza estándar.
     */
    protected static function crearAccion(Cliente $cliente, string $tipo_accion, string $descripcion, string $prioridad): AccionCobranza
    {
        // Determinar fecha programada basándose en la prioridad
        $fechaProgramada = match ($prioridad) {
            'critica' => now()->addDay(),
            'alta' => now()->addHours(24),
            'media' => now()->addDays(3),
            default => now()->addWeek(),
        };

        return AccionCobranza::create([
            'cliente_id' => $cliente->id,
            'tipo_accion' => $tipo_accion,
            'fecha_programada' => $fechaProgramada,
            'estado' => 'pendiente',
            'descripcion' => $descripcion,
            'usuario_id' => Auth::id() ?? self::responsablePorDefecto(),
        ]);
    }

    /**
     * Responsable por defecto de las acciones generadas sin sesión (p.
     * ej. comandos programados): el administrador técnico del SRS. Se
     * resuelve en cada corrida porque el identificador no es estable —
     * en PostgreSQL las secuencias no se revierten con las transacciones
     * — y si aún no existe ningún usuario, la acción queda sin
     * responsable (usuario_id nulo, permitido por la FK con «set null»).
     */
    protected static function responsablePorDefecto(): ?int
    {
        return (int) Usuario::query()
            ->whereRelation('rol', 'slug', 'adm_tecnico')
            ->orderBy('id')
            ->value('id') ?: null;
    }

    /**
     * Obtener acciones pendientes por vencer para un cliente.
     *
     * @return Collection Acciones con fecha_programada próxima
     */
    public static function accionesProximasAVencer(Cliente $cliente): Collection
    {
        return $cliente->accionesCobranza()
            ->where('estado', 'pendiente')
            ->where('fecha_programada', '<=', now()->addDays(7))
            ->get();
    }

    /**
     * Obtener reporte de actividades de cobranza por período.
     *
     * @param  Collection|Cliente[]  $clientes
     * @return array Resumen de actividades
     */
    public static function reporteActividades(Collection $clientes): array
    {
        $totalAcciones = 0;
        $porEstado = ['pendiente' => 0, 'realizada' => 0, 'cancelada' => 0, 'postergada' => 0];
        $porTipo = ['llamada' => 0, 'email' => 0, 'carta' => 0, 'sms' => 0];
        $criticas = 0;

        foreach ($clientes as $cliente) {
            $acciones = $cliente->accionesCobranza()->get();

            foreach ($acciones as $accion) {
                $totalAcciones++;
                $porEstado[$accion->estado] = ($porEstado[$accion->estado] ?? 0) + 1;

                $porTipo[$accion->tipo_accion] = ($porTipo[$accion->tipo_accion] ?? 0) + 1;

                if ($accion->getPrioridad() === 'critica') {
                    $criticas++;
                }
            }
        }

        return [
            'total_acciones' => $totalAcciones,
            'distribucion_estado' => $porEstado,
            'distribucion_tipo' => $porTipo,
            'acciones_criticas' => $criticas,
            'porcentaje_criticas' => $totalAcciones > 0 ? round(($criticas / $totalAcciones) * 100, 1) : 0,
        ];
    }
}
