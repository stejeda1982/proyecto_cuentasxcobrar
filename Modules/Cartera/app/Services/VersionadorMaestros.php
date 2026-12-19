<?php

declare(strict_types=1);

namespace Modules\Cartera\Services;

use Modules\Cartera\Models\Cliente;
use Modules\Cartera\Models\ClienteVersion;

/**
 * Versionado de maestros de cliente con fecha de vigencia (T1.12, RF-INT-10).
 *
 * Los cambios relevantes del maestro (condición de pago, límite de crédito
 * y estado de crédito) detectados al sincronizar con el ERP abren una
 * nueva versión; la anterior se cierra. La versión vigente de un cliente
 * es la de fecha_vigencia más reciente con fecha_fin nula, lo que permite
 * distinguir el dato vigente del histórico en la gestión comercial.
 */
class VersionadorMaestros
{
    /**
     * Versionar el maestro de un cliente tras una sincronización del ERP.
     *
     * @param  Cliente  $cliente  Cliente recién sincronizado
     * @param  array  $transformado  Datos transformados del registro ERP
     * @param  array  $datosErp  Registro crudo del ERP (contexto del cambio)
     */
    public static function versionar(Cliente $cliente, array $transformado, array $datosErp = []): void
    {
        $condicionPago = $transformado['condicion_pago'] ?? $datosErp['condicion_pago'] ?? null;
        $estadoCredito = (string) ($transformado['estado_credito'] ?? $datosErp['estado_credito'] ?? 'activo');
        $limiteCredito = isset($transformado['limite_credito'])
            ? (string) $transformado['limite_credito']
            : $cliente->limite_credito;

        $vigencia = now()->toDateString();
        $abierta = $cliente->versionVigente();

        if ($abierta
            && (float) $abierta->limite_credito === (float) $limiteCredito
            && $abierta->condicion_pago === $condicionPago
            && $abierta->estado_credito === $estadoCredito) {
            return; // sin cambios relevantes que versionar
        }

        if ($abierta) {
            $abierta->update(['fecha_fin' => $vigencia]);
        }

        ClienteVersion::create([
            'cliente_id' => $cliente->id,
            'limite_credito' => $limiteCredito,
            'condicion_pago' => $condicionPago,
            'estado_credito' => $estadoCredito,
            'fecha_vigencia' => $vigencia,
            'origen_cambio' => 'erp',
            'datos_erp' => $datosErp,
        ]);
    }
}
