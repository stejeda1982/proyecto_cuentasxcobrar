<?php

declare(strict_types=1);

namespace Modules\Cartera\Services;

use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;
use Modules\Cartera\Models\Cliente;
use Modules\Cartera\Models\Conciliacion;
use Modules\Cartera\Models\Factura;
use Modules\Seguridad\Models\Usuario;
use RuntimeException;

/**
 * Ciclo de vida de las conciliaciones (Fase 3, T3.3, RF-COB-04): abrir,
 * pasar a revisión, documentar el hallazgo (RF-COB-08) y cerrar con el
 * monto reconocido. La máquina de estados de Conciliacion gobierna las
 * transiciones válidas; la autorización de cierre (solo supervisor)
 * vive en la Policy de T3.5.
 *
 * Regla de dominio: una conciliación no puede cerrarse sin hallazgo
 * documentado — el criterio de la fase exige que el hallazgo quede
 * para su resolución en el ERP, y el sistema no modifica datos
 * contables: la conciliación solo documenta.
 */
class GestorConciliaciones
{
    /**
     * Abrir una conciliación con el monto reclamado según el sistema.
     *
     * @param  string  $tipo  diferencia|saldo|movimiento (RF-COB-04)
     */
    public static function abrir(
        Cliente $cliente,
        ?Factura $factura,
        string $tipo,
        float $montoReclamado,
        Usuario $usuario,
        ?string $hallazgoInicial = null,
    ): Conciliacion {
        if (! in_array($tipo, Conciliacion::TIPOS, true)) {
            throw new InvalidArgumentException("El tipo de conciliación «{$tipo}» no es válido.");
        }

        if ($montoReclamado <= 0) {
            throw new InvalidArgumentException('El monto reclamado debe ser mayor a cero.');
        }

        return DB::transaction(function () use ($cliente, $factura, $tipo, $montoReclamado, $usuario, $hallazgoInicial) {
            return Conciliacion::create([
                'cliente_id' => $cliente->id,
                'factura_id' => $factura?->id,
                'tipo' => $tipo,
                'estado' => 'abierta',
                'monto_reclamado' => $montoReclamado,
                'hallazgo' => $hallazgoInicial,
                'usuario_id' => $usuario->id,
                'fecha_apertura' => now(),
            ]);
        });
    }

    /** Pasar la conciliación abierta a revisión (RF-COB-04). */
    public static function pasarARevision(Conciliacion $conciliacion, Usuario $usuario): Conciliacion
    {
        return DB::transaction(function () use ($conciliacion, $usuario) {
            if (! $conciliacion->puedeTransicionar('en_revision')) {
                throw new RuntimeException('Solo una conciliación abierta puede pasar a revisión.');
            }

            $conciliacion->estado = 'en_revision';
            $conciliacion->fecha_revision = now();
            $conciliacion->usuario_id = $usuario->id;
            $conciliacion->save();

            return $conciliacion;
        });
    }

    /**
     * Documentar el hallazgo de la conciliación (RF-COB-08): queda
     * registrado para su resolución en el ERP, con la referencia donde
     * se resuelve; el sistema no toca datos contables.
     */
    public static function documentarHallazgo(Conciliacion $conciliacion, string $hallazgo, ?string $resolucionErp = null): Conciliacion
    {
        if (trim($hallazgo) === '') {
            throw new InvalidArgumentException('El hallazgo documentado no puede estar vacío.');
        }

        $conciliacion->hallazgo = $hallazgo;

        if ($resolucionErp !== null && $resolucionErp !== '') {
            $conciliacion->resolucion_erp = $resolucionErp;
        }

        $conciliacion->save();

        return $conciliacion;
    }

    /**
     * Cerrar la conciliación con el monto reconocido (RF-COB-04).
     * Exige hallazgo documentado (RF-COB-08) y quién cierra queda como
     * supervisor (la Policy de T3.5 autoriza el rol).
     */
    public static function cerrar(
        Conciliacion $conciliacion,
        Usuario $supervisor,
        ?float $montoReconocido = null,
        ?string $resolucionErp = null,
    ): Conciliacion {
        return DB::transaction(function () use ($conciliacion, $supervisor, $montoReconocido, $resolucionErp) {
            if (! $conciliacion->puedeTransicionar('cerrada')) {
                throw new RuntimeException('Solo una conciliación en revisión puede cerrarse.');
            }

            if (! $conciliacion->tieneHallazgo()) {
                throw new RuntimeException('La conciliación no puede cerrarse sin hallazgo documentado (RF-COB-08).');
            }

            $conciliacion->estado = 'cerrada';
            $conciliacion->monto_reconocido = $montoReconocido === null ? null : number_format($montoReconocido, 2, '.', '');
            $conciliacion->supervisor_id = $supervisor->id;
            $conciliacion->fecha_cierre = now();

            if ($resolucionErp !== null && $resolucionErp !== '') {
                $conciliacion->resolucion_erp = $resolucionErp;
            }

            $conciliacion->save();

            return $conciliacion;
        });
    }

    /** Conciliaciones abiertas o en revisión de un cliente. */
    public static function abiertasDe(Cliente $cliente): Collection
    {
        return Conciliacion::query()
            ->where('cliente_id', $cliente->id)
            ->whereIn('estado', ['abierta', 'en_revision'])
            ->orderBy('fecha_apertura')
            ->get();
    }
}
