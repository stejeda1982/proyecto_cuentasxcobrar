<?php

declare(strict_types=1);

namespace Modules\Cartera\Services;

use Modules\Cartera\Models\AsignacionCartera;
use Modules\Cartera\Models\Factura;
use Modules\Seguridad\Models\Usuario;
use SharedKernel\Enums\Rol;

/**
 * Consulta compartida de la bandeja priorizada de cartera (Fase 2,
 * T2.3/T2.7, RF-CAR-03/07): la misma semántica para la bandeja en vivo
 * y para la exportación, de modo que el archivo exportado sea siempre
 * la cartera que el especialista está viendo con sus filtros.
 *
 * Consulta por columnas denormalizadas e índices (RF-CAR-06, T2.6):
 * solo facturas gestionables (vigente|vencida, RF-CAR-05) con eager
 * loading del cliente, filtros por nivel/bucket/búsqueda (folio o
 * nombre) y el orden de priorización externalizado en `configuracion`
 * (RF-CAR-08) — el más urgente primero. Desde la Fase 4 (T4.5,
 * RF-ASI-05), cuando se consulta a nombre de un especialista solo
 * incluye las facturas de sus clientes asignados (CuentaPolicy).
 */
class ConsultaBandeja
{
    /**
     * Cartera gestionable según los filtros vigentes, con el orden de
     * priorización aplicado: builder de Factura con eager loading del
     * cliente; paginar o tomar todo es decisión del consumidor (la
     * bandeja pagina, la exportación toma todo). Con $usuario de rol
     * especialista, el alcance queda limitado a sus cuentas asignadas.
     */
    public static function consulta(string $nivel = '', string $bucket = '', string $buscar = '', ?Usuario $usuario = null)
    {
        $consulta = Factura::query()
            ->with('cliente') // eager loading (RF-CAR-06, T2.6)
            ->whereIn('estado', ['vigente', 'vencida']); // gestionables (RF-CAR-05)

        if ($nivel !== '') {
            $consulta->where('nivel_cobranza', $nivel);
        }

        if ($bucket !== '') {
            $consulta->where('bucket_aging', $bucket);
        }

        if ($buscar !== '') {
            $termino = '%'.$buscar.'%';
            // whereLike compila a ILIKE en PostgreSQL y a LIKE sensible a
            // acentos en SQLite: la búsqueda por folio o nombre sigue
            // insensible a mayúsculas en ambos motores (RF-CAR-03).
            $consulta->where(
                fn ($interna) => $interna
                    ->whereLike('folio', $termino)
                    ->orWhereHas('cliente', fn ($cliente) => $cliente->whereLike('nombre', $termino)),
            );
        }

        // RF-ASI-05 (Fase 4, T4.5): el especialista solo ve sus cuentas.
        if ($usuario !== null && $usuario->rolEnum() === Rol::Especialista) {
            $consulta->whereIn(
                'cliente_id',
                AsignacionCartera::query()
                    ->where('estado', 'activa')
                    ->where('usuario_id', $usuario->id)
                    ->select('cliente_id'),
            );
        }

        foreach (self::ordenes() as $columna => $direccion) {
            $consulta->orderBy($columna, $direccion);
        }

        return $consulta;
    }

    /**
     * Criterios de priorización configurados (RF-CAR-08) traducidos a
     * columnas y direcciones; los criterios inválidos ya los descarta
     * UmbralesCartera.
     *
     * @return array<string, string>
     */
    public static function ordenes(): array
    {
        $direcciones = [
            'nivel' => ['nivel_cobranza' => 'desc'],
            'dias' => ['dias_vencidos' => 'desc'],
            'saldo' => ['saldo_pendiente' => 'desc'],
            'folio' => ['folio' => 'asc'],
            'vencimiento' => ['fecha_vencimiento' => 'asc'],
        ];

        $ordenes = [];

        foreach (UmbralesCartera::ordenBandeja() as $criterio) {
            foreach ($direcciones[$criterio] ?? [] as $columna => $direccion) {
                $ordenes[$columna] = $direccion;
            }
        }

        return $ordenes;
    }
}
