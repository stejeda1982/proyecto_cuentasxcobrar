<?php

declare(strict_types=1);

namespace Modules\Integracion\Services;

use Illuminate\Support\Collection;
use Modules\Integracion\Models\MapeoCampoErp;
use RuntimeException;

/**
 * Transformador de datos ERP -> modelo local (T1.6-T1.10, T1.13).
 *
 * Mapea campos del esquema ERP a la estructura interna del sistema. Si la
 * tabla de mapeos administrables (integracion.mapeo_campo_erp) tiene filas
 * para la entidad, el mapeo gobierna el renombrado y la transformación de
 * cada campo; sin filas se aplican los valores por defecto de aquí. Este
 * patrón permite cambiar de ERP sin reescribir la lógica (inversión de
 * dependencias).
 */
class TransformadorRegistros
{
    /**
     * Transformar datos según el tipo de registro.
     *
     * @param  string  $tipoRegistro  'cliente', 'factura', 'pago', etc.
     * @param  array  $datosOriginales  Datos crudos del ERP
     * @return array Datos transformados listos para persistir
     */
    public static function transformar(string $tipoRegistro, array $datosOriginales): array
    {
        // T1.13: mapeos administrables primero; si existen gobiernan el resultado
        $mapeos = MapeoCampoErp::porEntidad($tipoRegistro);

        if ($mapeos->isNotEmpty()) {
            return self::transformarPorMapeo($mapeos, $datosOriginales);
        }

        return match ($tipoRegistro) {
            'cliente' => self::transformarCliente($datosOriginales),
            'factura' => self::transformarFactura($datosOriginales),
            'pago' => self::transformarPago($datosOriginales),
            default => self::transformarBasico($datosOriginales),
        };
    }

    /**
     * Transformar datos de cliente.
     */
    protected static function transformarCliente(array $datos): array
    {
        return [
            'codigo_erp' => $datos['clave_erp'] ?? $datos['codigo_erp'] ?? '',
            'nombre' => $datos['nombre'] ?? '',
            'rfc' => self::normalizarRFC($datos['rfc'] ?? ''),
            'email' => $datos['email'] ?? '',
            'telefono' => $datos['telefono'] ?? '',
            'direccion' => $datos['direccion'] ?? '',
            'ciudad' => $datos['ciudad'] ?? '',
            'estado' => $datos['estado'] ?? '',
            'codigo_postal' => $datos['codigo_postal'] ?? '',
            'pais' => $datos['pais'] ?? 'México',
            'tipo_cliente' => $datos['tipo_cliente'] ?? 'regular',
            'limite_credito' => (float) ($datos['limite_credito'] ?? 0),
            'condicion_pago' => $datos['condicion_pago'] ?? null,
            'estado_credito' => $datos['estado_credito'] ?? 'activo',
            'origen_erp' => $datos['fuente_erp'] ?? 'desconocido',
            'fecha_sincronizacion' => now(),
        ];
    }

    /**
     * Transformar datos de factura.
     */
    protected static function transformarFactura(array $datos): array
    {
        return [
            'clave_erp' => $datos['clave_erp'] ?? '',
            'numero_factura' => $datos['numero_factura'] ?? '',
            'cliente_codigo' => $datos['cliente_codigo'] ?? '',
            'monto' => (float) ($datos['monto'] ?? 0),
            'moneda' => $datos['moneda'] ?? 'MXN',
            'fecha_emision' => $datos['fecha_emision'] ?? now()->toDateString(),
            'fecha_vencimiento' => $datos['fecha_vencimiento'] ?? now()->addDays(30)->toDateString(),
            'tipo_factura' => $datos['tipo_factura'] ?? 'ingreso',
            'impuesto' => (float) ($datos['impuesto'] ?? 0),
            'subtotal' => (float) ($datos['subtotal'] ?? 0),
            'descripcion' => $datos['descripcion'] ?? '',
            'observaciones' => $datos['observaciones'] ?? '',
            'origen_erp' => $datos['fuente_erp'] ?? 'desconocido',
            'fecha_sincronizacion' => now(),
        ];
    }

    /**
     * Transformar datos de pago.
     */
    protected static function transformarPago(array $datos): array
    {
        return [
            'clave_erp' => $datos['clave_erp'] ?? '',
            'numero_pago' => $datos['numero_pago'] ?? '',
            'cliente_codigo' => $datos['cliente_codigo'] ?? '',
            'factura_numero' => $datos['factura_numero'] ?? '',
            'monto_pagado' => (float) ($datos['monto_pagado'] ?? 0),
            'metodo_pago' => $datos['metodo_pago'] ?? 'transferencia',
            'fecha_pago' => $datos['fecha_pago'] ?? now()->toDateString(),
            'referencia_bancaria' => $datos['referencia_bancaria'] ?? '',
            'banco' => $datos['banco'] ?? '',
            'origen_erp' => $datos['fuente_erp'] ?? 'desconocido',
            'fecha_sincronizacion' => now(),
        ];
    }

    /**
     * Transformación básica (fallback).
     */
    protected static function transformarBasico(array $datos): array
    {
        $resultado = [];
        foreach ($datos as $clave => $valor) {
            // Convertir clave a minúsculas con guión bajo si tiene espacios
            $claveNormalizada = strtolower(preg_replace('/\s+/', '_', $clave));
            $resultado[$claveNormalizada] = $valor;
        }

        return $resultado;
    }

    /**
     * T1.13: aplicar los mapeos administrables de la entidad.
     *
     * Reglas: un campo obligatorio ausente rompe la transformación (el
     * registro irá a la cola de errores); un campo opcional ausente se
     * omite; la transformación declarada se aplica al valor.
     *
     * @param  Collection<int, MapeoCampoErp>  $mapeos
     */
    protected static function transformarPorMapeo(Collection $mapeos, array $datos): array
    {
        $resultado = [];

        foreach ($mapeos as $mapeo) {
            if (! array_key_exists($mapeo->campo_erp, $datos)) {
                if ($mapeo->obligatorio) {
                    throw new RuntimeException(
                        "Mapeo obligatorio sin origen: '{$mapeo->campo_erp}' (entidad {$mapeo->entidad_erp})",
                    );
                }

                continue;
            }

            $resultado[$mapeo->campo_local] = self::aplicarTransformacion($mapeo->transformacion, $datos[$mapeo->campo_erp]);
        }

        $resultado['origen_erp'] = $datos['fuente_erp'] ?? 'desconocido';
        $resultado['fecha_sincronizacion'] = now();

        return $resultado;
    }

    /**
     * Transformaciones soportadas por el mapeador (T1.13):
     * fecha_iso, decimal_2, entero, texto_mayus, texto_minus, texto.
     */
    protected static function aplicarTransformacion(?string $transformacion, mixed $valor): mixed
    {
        return match ($transformacion) {
            'fecha_iso' => $valor instanceof \DateTimeInterface
                ? $valor->format('Y-m-d')
                : date('Y-m-d', strtotime((string) $valor)),
            'decimal_2' => round((float) $valor, 2),
            'entero' => (int) $valor,
            'texto_mayus' => mb_strtoupper(trim((string) $valor)),
            'texto_minus' => mb_strtolower(trim((string) $valor)),
            'texto' => trim((string) $valor),
            null, '' => $valor,
            default => throw new RuntimeException("Transformación de mapeo no soportada: '{$transformacion}'"),
        };
    }

    /**
     * Normalizar RFC a formato mayúsculas estandar.
     */
    protected static function normalizarRFC(string $rfc): string
    {
        if (empty($rfc)) {
            return '';
        }

        // Quitar espacios y poner en mayúsculas
        $rfcLimpio = strtoupper(trim($rfc));

        // Validación básica: debe tener al menos 12 caracteres
        if (strlen($rfcLimpio) >= 12) {
            return $rfcLimpio;
        }

        // RFC incompleto, retornar como vino
        return $rfc;
    }
}
