<?php

declare(strict_types=1);

namespace Modules\Cartera\Services;

use Carbon\CarbonInterface;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;
use Modules\Cartera\Models\AccionCobranza;
use Modules\Cartera\Models\Cliente;
use Modules\Cartera\Models\TipoAccionCobranza;
use Modules\Seguridad\Models\Usuario;
use RuntimeException;

/**
 * Registro de acciones de cobranza contra el catálogo administrable
 * (Fase 3, T3.2, RF-COB-02): toda acción nace pendiente con usuario y
 * fecha, con la plantilla del catálogo como descripción sugerida, y se
 * realiza dejando resultado, observaciones y monto cuando el tipo lo
 * exige. La trazabilidad es total: quién, cuándo y con qué resultado
 * (criterio «toda acción registrada queda en la auditoría con su autor»).
 */
class RegistradorAcciones
{
    /**
     * Registrar una acción pendiente para un cliente, validando el
     * tipo contra el catálogo activo (RF-COB-01).
     *
     * @param  array<string, mixed>  $extras  descripcion, metodo_comunicacion, monto_cobrado
     */
    public static function registrar(
        Cliente $cliente,
        string $claveTipo,
        CarbonInterface $fechaProgramada,
        Usuario $usuario,
        array $extras = [],
    ): AccionCobranza {
        $tipo = TipoAccionCobranza::porClave($claveTipo);

        if ($tipo === null || ! $tipo->esUsable()) {
            throw new InvalidArgumentException("El tipo de acción «{$claveTipo}» no existe o está inactivo en el catálogo.");
        }

        return AccionCobranza::create([
            'cliente_id' => $cliente->id,
            'tipo_accion' => $tipo->clave,
            'fecha_programada' => $fechaProgramada,
            'fecha_realizacion' => null,
            'estado' => 'pendiente',
            'resultado' => null,
            'monto_cobrado' => null,
            'metodo_comunicacion' => $extras['metodo_comunicacion'] ?? null,
            'descripcion' => $extras['descripcion'] ?? $tipo->plantilla($cliente),
            'usuario_id' => $usuario->id,
        ]);
    }

    /**
     * Realizar una acción pendiente: fecha real, resultado del
     * especialista, observaciones y monto cobrado si el tipo lo exige.
     *
     * @param  array<string, mixed>  $datos  resultado (obligatorio), monto_cobrado, observaciones
     */
    public static function realizar(AccionCobranza $accion, Usuario $usuario, array $datos = []): AccionCobranza
    {
        if ($accion->estado !== 'pendiente') {
            throw new RuntimeException('Solo se pueden realizar acciones pendientes.');
        }

        $tipo = TipoAccionCobranza::porClave($accion->tipo_accion);
        $resultado = (string) ($datos['resultado'] ?? '');

        if ($resultado === '') {
            throw new InvalidArgumentException('La acción realizada exige un resultado.');
        }

        $monto = isset($datos['monto_cobrado']) ? (float) $datos['monto_cobrado'] : null;

        if ($tipo !== null && $tipo->requiere_monto && ($monto === null || $monto <= 0)) {
            throw new InvalidArgumentException("El tipo «{$tipo->nombre}» exige un monto cobrado mayor a cero.");
        }

        return DB::transaction(function () use ($accion, $usuario, $resultado, $monto, $datos) {
            $accion->fecha_realizacion = now();
            $accion->estado = 'realizada';
            $accion->resultado = $resultado;
            $accion->monto_cobrado = $monto === null ? null : number_format($monto, 2, '.', '');
            $accion->descripcion = $datos['observaciones'] ?? $accion->descripcion;
            $accion->usuario_id = $usuario->id;
            $accion->save();

            return $accion;
        });
    }

    /** Cancelar o postergar una acción pendiente, dejando el motivo. */
    public static function cerrar(AccionCobranza $accion, Usuario $usuario, string $estado, ?string $motivo = null): AccionCobranza
    {
        if ($accion->estado !== 'pendiente') {
            throw new RuntimeException('Solo se pueden cerrar acciones pendientes.');
        }

        if (! in_array($estado, ['cancelada', 'postergada'], true)) {
            throw new InvalidArgumentException('Un cierre solo puede dejar la acción cancelada o postergada.');
        }

        $accion->estado = $estado;

        if ($motivo !== null && $motivo !== '') {
            $accion->descripcion = $motivo;
        }

        $accion->usuario_id = $usuario->id;
        $accion->save();

        return $accion;
    }
}
