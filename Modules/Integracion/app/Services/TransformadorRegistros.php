<?php

declare(strict_types=1);

namespace Modules\Integracion\Services;

/**
 * Transformador de datos ERP -> modelo local (T1.6-T1.10).
 *
 * Mapea campos del esquema ERP a la estructura interna del sistema.
 * Este patron permite cambiar de ERP sin reescribir toda la lógica
 * (principio de inversión de dependencias).
 */
class TransformadorRegistros
{
    /**
     * Transformar datos según el tipo de registro.
     *
     * @param string $tipoRegistro 'cliente', 'factura', 'pago', etc.
     * @param array $datosOriginales Datos crudos del ERP
     * @return array Datos transformados listos para persistir
     */
    public static function transformar(string $tipoRegistro, array $datosOriginales): array
    {
        return match ($tipoRegistro) {
            'cliente' => self::transformarCliente($datosOriginales),
            'factura' => self::transformarFactura($datosOriginales),
            'pago' => self::transformarPago($datosOriginales),
            default => self::transformarBasico($datosOriginales),
        };
    }

    /**
     * Transformar datos de cliente.
     *
     * @param array $datos
     * @return array
     */
    protected static function transformarCliente(array $datos): array
    {
        return [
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
            'limite_credito' => $datos['limite_credito'] ?? 0.0,
            'origen_erp' => $datos['fuente_erp'] ?? 'desconocido',
            'fecha_sincronizacion' => now(),
        ];
    }

    /**
     * Transformar datos de factura.
     *
     * @param array $datos
     * @return array
     */
    protected static function transformarFactura(array $datos): array
    {
        return [
            'clave_erp' => $datos['clave_erp'] ?? '',
            'numero_factura' => $datos['numero_factura'] ?? '',
            'cliente_id' => $datos['cliente_id'] ?? null,
            'monto' => $datos['monto'] ?? 0.0,
            'moneda' => $datos['moneda'] ?? 'MXN',
            'fecha_emision' => $datos['fecha_emision'] ?? now(),
            'fecha_vencimiento' => $datos['fecha_vencimiento'] ?? now()->addDays(30),
            'tipo_factura' => $datos['tipo_factura'] ?? 'ingreso',
            'impuesto' => $datos['impuesto'] ?? 0.0,
            'subtotal' => $datos['subtotal'] ?? 0.0,
            'descripcion' => $datos['descripcion'] ?? '',
            'observaciones' => $datos['observaciones'] ?? '',
            'origen_erp' => $datos['fuente_erp'] ?? 'desconocido',
            'fecha_sincronizacion' => now(),
        ];
    }

    /**
     * Transformar datos de pago.
     *
     * @param array $datos
     * @return array
     */
    protected static function transformarPago(array $datos): array
    {
        return [
            'clave_erp' => $datos['clave_erp'] ?? '',
            'numero_pago' => $datos['numero_pago'] ?? '',
            'factura_id' => $datos['factura_id'] ?? null,
            'monto_pagado' => $datos['monto_pagado'] ?? 0.0,
            'metodo_pago' => $datos['metodo_pago'] ?? 'transferencia',
            'fecha_pago' => $datos['fecha_pago'] ?? now(),
            'referencia_bancaria' => $datos['referencia_bancaria'] ?? '',
            'banco' => $datos['banco'] ?? '',
            'origen_erp' => $datos['fuente_erp'] ?? 'desconocido',
            'fecha_sincronizacion' => now(),
        ];
    }

    /**
     * Transformación básica (fallback).
     *
     * @param array $datos
     * @return array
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
     * Normalizar RFC a formato mayúsculas estandar.
     *
     * @param string $rfc
     * @return string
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