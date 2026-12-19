<?php

declare(strict_types=1);

namespace Modules\Integracion\Services;

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Modules\Cartera\Models\Cliente;
use Modules\Cartera\Models\Cobranza;
use Modules\Cartera\Services\VersionadorMaestros;
use Modules\Integracion\Models\FalloIntegracion;
use Modules\Integracion\Models\LoteCarga;
use Modules\Integracion\Models\RegistroIntegracion;
use RuntimeException;
use Throwable;

/**
 * Servicio de carga masiva desde ERP (T1.1-T1.5).
 *
 * Ciclo de una carga: iniciarCarga() crea el lote en la bitácora (bitácora
 * de cargas con origen, fecha de proceso y usuario, T1.7) y encola los
 * registros crudos; procesarLote() valida, transforma y PERSISTE cada
 * registro en cartera con UPSERT idempotente (T1.5), dejando los fallos en
 * la cola de errores (T1.6) y versionando los maestros que cambiaron
 * (T1.12, RF-INT-10).
 */
class ServicioCargaERP
{
    /**
     * Iniciar una nueva carga de datos desde el ERP (T1.7: bitácora).
     *
     * @param  string  $nombre  Nombre descriptivo de la carga
     * @param  string  $fuente_erp  Nombre de la fuente ERP (e.g., 'sap', 'contabilidad')
     * @param  array  $datosRaw  Datos crudos del ERP (JSON/array)
     * @param  string  $tipoRegistro  Tipo de registro a procesar (e.g., 'cliente', 'factura')
     * @param  int  $loteTamaño  Número de registros por lote (procesamiento eficiente en memoria)
     * @param  array  $meta  Metadatos de la bitácora: origen ('batch_nocturno' |
     *                       'api_dirigida' | 'reproceso'), fecha_proceso, usuario_id
     */
    public function iniciarCarga(
        string $nombre,
        string $fuente_erp,
        array $datosRaw,
        string $tipoRegistro = 'cliente',
        int $loteTamaño = 100,
        array $meta = [],
    ): LoteCarga {
        return DB::transaction(function () use ($nombre, $fuente_erp, $datosRaw, $tipoRegistro, $meta) {
            $lote = LoteCarga::create([
                'nombre' => $nombre,
                'fuente_erp' => $fuente_erp,
                'estado' => 'pending',
                'total_registros' => count($datosRaw),
                'registros_procesados' => 0,
                'registros_exitosos' => 0,
                'registros_con_error' => 0,
                'origen' => $meta['origen'] ?? 'batch_nocturno',
                'fecha_proceso' => $meta['fecha_proceso'] ?? now()->toDateString(),
                'usuario_id' => $meta['usuario_id'] ?? null,
                'inicio' => now(),
            ]);

            // Crear registros en la cola de procesamiento
            $this->crearColaProcesamiento($lote, $datosRaw, $tipoRegistro);

            return $lote;
        });
    }

    /**
     * Procesar un lote completado (lo invoca el job de cola).
     *
     * @param  int  $limite  Registros a procesar en esta pasada
     * @return array ['procesados' => int, 'exitosos' => int, 'con_error' => int]
     */
    public function procesarLote(LoteCarga $lote, int $limite = 100): array
    {
        $registros = RegistroIntegracion::where('lote_carga_id', $lote->id)
            ->where('estado', 'pendiente')
            ->limit($limite)
            ->get();

        if ($registros->isEmpty()) {
            $lote->update(['estado' => 'completed']);

            return ['procesados' => $lote->registros_procesados, 'exitosos' => $lote->registros_exitosos, 'con_error' => $lote->registros_con_error];
        }

        $lote->registros_procesados += $registros->count();

        foreach ($registros as $registro) {
            try {
                $resultado = $this->procesarRegistro($registro);

                if ($resultado['exitoso']) {
                    $registro->estado = 'procesado';
                    $registro->procesado_en = now();
                    $registro->saveQuietly();
                    $lote->registros_exitosos++;
                    $this->marcarFallosResueltos($registro);
                } else {
                    $registro->estado = 'error';
                    $registro->mensaje_error = $resultado['mensaje'] ?? 'Error desconocido';
                    $registro->saveQuietly();
                    $lote->registros_con_error++;
                    $this->registrarFallo($registro, 'transformacion', $resultado['mensaje'] ?? 'Error de transformación');
                }
            } catch (Throwable $e) {
                $registro->estado = 'error';
                $registro->mensaje_error = $e->getMessage();
                $registro->saveQuietly();
                $lote->registros_con_error++;
                $this->registrarFallo($registro, 'excepcion', $e->getMessage());
                Log::error('Error procesando registro integración', [
                    'registro_id' => $registro->id,
                    'error' => $e->getMessage(),
                    'lote_id' => $lote->id,
                ]);
            }
        }

        // Actualizar estado del lote (y cerrar la bitácora si terminó)
        $this->actualizarEstadoLote($lote);

        return [
            'procesados' => $lote->registros_procesados,
            'exitosos' => $lote->registros_exitosos,
            'con_error' => $lote->registros_con_error,
        ];
    }

    /**
     * Procesar un registro individual.
     *
     * @return array ['exitoso' => bool, 'mensaje' => string|null]
     */
    private function procesarRegistro(RegistroIntegracion $registro): array
    {
        // 1. Validar datos originales
        $validacion = $this->validarDatos($registro->datos_originales);
        if (! $validacion['valido']) {
            return ['exitoso' => false, 'mensaje' => $validacion['mensaje']];
        }

        // 2. Transformar datos al modelo local (T1.13: mapeos administrables)
        $transformado = TransformadorRegistros::transformar($registro->tipo_registro, $registro->datos_originales);
        $registro->datos_transformados = $transformado;

        // 3. Validar transformado contra reglas de negocio
        $reglas = $this->obtenerReglasNegocio($registro->tipo_registro);
        if (! $this->validarReglasNegocio($transformado, $reglas)) {
            return ['exitoso' => false, 'mensaje' => 'Falla validación de reglas de negocio'];
        }

        // 4. Persistir idempotentemente en cartera (T1.5, UPSERT)
        $this->persistirRegistro($registro->tipo_registro, $transformado, $registro->datos_originales);

        return ['exitoso' => true, 'mensaje' => null];
    }

    /**
     * UPSERT idempotente del registro transformado en el módulo Cartera
     * (T1.5): cliente por codigo_erp, factura/pago por su referencia ERP.
     * Los maestros de cliente que cambian quedan versionados (T1.12).
     */
    private function persistirRegistro(string $tipo, array $transformado, array $originales): void
    {
        match ($tipo) {
            'cliente' => $this->persistirCliente($transformado, $originales),
            'factura' => $this->persistirFactura($transformado, $originales),
            'pago' => $this->persistirPago($transformado, $originales),
            default => null, // registro sin persistencia en cartera (solo bitácora)
        };
    }

    /**
     * UPSERT de cliente por codigo_erp + versionado de maestros (RF-INT-10).
     */
    private function persistirCliente(array $t, array $originales): Cliente
    {
        $codigo = (string) ($t['codigo_erp'] ?? $originales['clave_erp'] ?? '');
        if ($codigo === '') {
            throw new RuntimeException('Cliente sin clave ERP (codigo_erp/clave_erp) y no puede deduplicarse');
        }

        $cliente = Cliente::updateOrCreate(
            ['codigo_erp' => $codigo],
            [
                'nombre' => $t['nombre'] ?? '',
                'rfc' => $t['rfc'] ?? null,
                'correo_electronico' => $t['email'] ?? null,
                'telefono' => $t['telefono'] ?? null,
                'ciudad' => $t['ciudad'] ?? null,
                'pais' => $t['pais'] ?? 'México',
                'tipo_cliente' => $t['tipo_cliente'] ?? 'regular',
                'limite_credito' => $t['limite_credito'] ?? 0,
                'origen_erp' => $t['origen_erp'] ?? 'desconocido',
                'activo' => true,
                'fecha_ultima_sincronizacion' => now(),
            ],
        );

        VersionadorMaestros::versionar($cliente, $t, $originales);

        return $cliente;
    }

    /**
     * UPSERT de factura como movimiento de cartera, resuelta a su cliente
     * por codigo_erp. No toca el estado si ya existía (idempotencia con los
     * pagos aplicados).
     */
    private function persistirFactura(array $t, array $originales): Cobranza
    {
        $clave = (string) ($t['clave_erp'] ?? $originales['clave_erp'] ?? '');
        if ($clave === '') {
            throw new RuntimeException('Factura sin clave ERP y no puede deduplicarse');
        }

        $codigoCliente = (string) ($t['cliente_codigo'] ?? $originales['cliente_codigo'] ?? '');
        $cliente = Cliente::where('codigo_erp', $codigoCliente)->first();
        if (! $cliente) {
            throw new RuntimeException("Factura {$clave}: el cliente ERP '{$codigoCliente}' no existe aún en cartera");
        }

        $monto = (float) ($t['monto'] ?? $originales['monto'] ?? 0);
        if ($monto <= 0) {
            throw new RuntimeException("Factura {$clave}: el monto debe ser positivo");
        }

        $cobranza = Cobranza::where('referencia', $clave)->where('tipo_movimiento', 'factura')->first();

        if (! $cobranza) {
            return Cobranza::create([
                'cliente_id' => $cliente->id,
                'tipo_movimiento' => 'factura',
                'monto' => $monto,
                'moneda' => $t['moneda'] ?? 'MXN',
                'fecha_vencimiento' => $t['fecha_vencimiento'] ?? now()->addDays(30),
                'fecha_movimiento' => $t['fecha_emision'] ?? now(),
                'referencia' => $clave,
                'descripcion' => 'Factura ERP '.$clave,
                'estado' => 'pendiente',
            ]);
        }

        // Ya existía: actualizar montos y fechas sin tocar el estado
        // (los pagos ya aplicados no se deshacen en la reejecución)
        $cobranza->fill([
            'cliente_id' => $cliente->id,
            'monto' => $monto,
            'moneda' => $t['moneda'] ?? 'MXN',
            'fecha_vencimiento' => $t['fecha_vencimiento'] ?? now()->addDays(30),
            'fecha_movimiento' => $t['fecha_emision'] ?? now(),
        ])->save();

        return $cobranza;
    }

    /**
     * UPSERT idempotente del pago: si ya existe (por referencia ERP) no
     * vuelve a aplicarse a la factura; si es nuevo, actualiza el estado de
     * la factura referenciada ('pagado' o 'parcial').
     */
    private function persistirPago(array $t, array $originales): Cobranza
    {
        $clave = (string) ($t['clave_erp'] ?? $originales['clave_erp'] ?? '');
        if ($clave === '') {
            throw new RuntimeException('Pago sin clave ERP y no puede deduplicarse');
        }

        $existente = Cobranza::where('referencia', $clave)->where('tipo_movimiento', 'pago')->first();
        if ($existente) {
            return $existente; // idempotente: ya aplicado en una corrida anterior
        }

        $codigoCliente = (string) ($t['cliente_codigo'] ?? $originales['cliente_codigo'] ?? '');
        $cliente = Cliente::where('codigo_erp', $codigoCliente)->first();
        if (! $cliente) {
            throw new RuntimeException("Pago {$clave}: el cliente ERP '{$codigoCliente}' no existe aún en cartera");
        }

        $monto = (float) ($t['monto_pagado'] ?? $originales['monto_pagado'] ?? 0);
        if ($monto <= 0) {
            throw new RuntimeException("Pago {$clave}: el monto debe ser positivo");
        }

        $pago = Cobranza::create([
            'cliente_id' => $cliente->id,
            'tipo_movimiento' => 'pago',
            'monto' => $monto,
            'moneda' => $t['moneda'] ?? 'MXN',
            'fecha_vencimiento' => $t['fecha_pago'] ?? now(),
            'fecha_movimiento' => $t['fecha_pago'] ?? now(),
            'metodo_pago' => $t['metodo_pago'] ?? 'transferencia',
            'referencia' => $clave,
            'descripcion' => 'Pago ERP aplicado a '.($t['factura_numero'] ?? 'cuenta'),
            'estado' => 'pagado',
        ]);

        $facturaNumero = (string) ($t['factura_numero'] ?? $originales['factura_numero'] ?? '');
        $factura = Cobranza::where('referencia', $facturaNumero)->where('tipo_movimiento', 'factura')->first();

        if ($factura) {
            $factura->update([
                'estado' => $monto >= ((float) $factura->monto - 0.01) ? 'pagado' : 'parcial',
            ]);
        }

        return $pago;
    }

    /**
     * Validar datos originales contra schema.
     *
     * @return array ['valido' => bool, 'mensaje' => string|null]
     */
    private function validarDatos(array $datos): array
    {
        // Validación básica: verificar campos requeridos por tipo de registro
        $tipo = $datos['tipo'] ?? null;

        if (! $tipo) {
            return ['valido' => false, 'mensaje' => 'Tipo de registro no especificado'];
        }

        // Validación por tipo
        switch ($tipo) {
            case 'cliente':
                $requeridos = ['nombre', 'rfc', 'email'];
                foreach ($requeridos as $campo) {
                    if (! isset($datos[$campo]) || empty($datos[$campo])) {
                        return ['valido' => false, 'mensaje' => "Campo requerido faltante o vacío: {$campo}"];
                    }
                }
                break;

            case 'factura':
                $requeridos = ['numero_factura', 'cliente_codigo', 'monto'];
                foreach ($requeridos as $campo) {
                    if (! isset($datos[$campo])) {
                        return ['valido' => false, 'mensaje' => "Campo requerido faltante: {$campo}"];
                    }
                }
                break;

            case 'pago':
                $requeridos = ['numero_pago', 'cliente_codigo', 'monto_pagado'];
                foreach ($requeridos as $campo) {
                    if (! isset($datos[$campo])) {
                        return ['valido' => false, 'mensaje' => "Campo requerido faltante: {$campo}"];
                    }
                }
                break;

            default:
                // Validación genérica: al menos un dato debe venir
                if (empty($datos)) {
                    return ['valido' => false, 'mensaje' => 'No hay datos para validar'];
                }
                break;
        }

        return ['valido' => true, 'mensaje' => null];
    }

    /**
     * Reglas de negocio para un tipo de registro.
     */
    private function obtenerReglasNegocio(string $tipoRegistro): array
    {
        return match ($tipoRegistro) {
            'cliente' => [
                'rfc' => ['required', 'size:13', 'regex:/^[A-ZÑ&]{3}[0-9]{2}[A-Z0-9]{2}[0-9A-Z]{2}[0-9]{1}[A-Z0-9]{1}$/i'],
                'email' => ['required', 'email'],
                'limite_credito' => ['numeric', 'min:0'],
            ],
            'factura' => [
                'monto' => ['required', 'numeric', 'min:0'],
                'fecha_emision' => ['nullable', 'date'],
                'cliente_codigo' => ['required'],
            ],
            'pago' => [
                'monto_pagado' => ['required', 'numeric', 'min:0'],
                'cliente_codigo' => ['required'],
            ],
            default => [],
        };
    }

    /**
     * Validar reglas de negocio contra datos transformados.
     */
    private function validarReglasNegocio(array $datos, array $reglas): bool
    {
        if (empty($reglas)) {
            return true; // sin reglas específicas para este tipo
        }

        foreach ($reglas as $campo => $reglaArray) {
            if (! isset($datos[$campo])) {
                if (! isset($reglaArray[0]) || $reglaArray[0] !== 'nullable') {
                    return false;
                }

                continue;
            }

            // Validación simple por regla soportada
            foreach ($reglaArray as $regla) {
                if ($regla === 'required' && empty($datos[$campo])) {
                    return false;
                }
                if (preg_match('/^size:\d+$/', $regla) && strlen((string) $datos[$campo]) !== (int) preg_replace('/^size:/', '', $regla)) {
                    return false;
                }
                if (preg_match('/^numeric$/', $regla) && ! is_numeric($datos[$campo])) {
                    return false;
                }
                if (preg_match('/^min:\d+$/', $regla) && is_numeric($datos[$campo]) && (float) $datos[$campo] < (float) preg_replace('/^min:/', '', $regla)) {
                    return false;
                }
                if (preg_match('/^email$/', $regla) && ! filter_var($datos[$campo], FILTER_VALIDATE_EMAIL)) {
                    return false;
                }
            }
        }

        return true;
    }

    /**
     * Crear entradas en la cola de procesamiento para cada lote de datos.
     *
     * Elimina los registros previos del lote (reaprovechado en reintentos)
     * y crea uno por elemento de $datosRaw, derivando el tipo de cada dato
     * si trae clave «tipo».
     */
    public function crearColaProcesamiento(LoteCarga $lote, array $datosRaw, string $tipoRegistro): void
    {
        // Limpiar registros previos vía query (evita cachear la relación vacía)
        $lote->registros()->delete();

        $lote->registros()->saveMany(
            array_map(function ($datos, $indice) use ($lote, $tipoRegistro) {
                return RegistroIntegracion::create([
                    'lote_carga_id' => $lote->id,
                    'clave_erp' => $datos['clave_erp'] ?? "cli_{$indice}",
                    'tipo_registro' => $datos['tipo'] ?? $tipoRegistro,
                    'datos_originales' => $datos,
                ]);
            }, $datosRaw, array_keys($datosRaw))
        );
    }

    /**
     * Registrar un fallo en la cola de errores (T1.6).
     */
    private function registrarFallo(RegistroIntegracion $registro, string $categoria, string $mensaje): FalloIntegracion
    {
        return FalloIntegracion::create([
            'entidad_id' => $registro->id,
            'entidad_tipo' => 'registro_integracion',
            'categoria' => $categoria,
            'codigo_error' => $this->generarCodigoError($categoria),
            'mensaje_error' => $mensaje,
            'contexto' => ['registro_id' => $registro->id, 'clave_erp' => $registro->clave_erp],
        ]);
    }

    /**
     * Al reprocesar con éxito, los fallos previos quedan resueltos (T1.6:
     * ciclo resuelto/reabierto de la cola de errores).
     */
    private function marcarFallosResueltos(RegistroIntegracion $registro): void
    {
        FalloIntegracion::query()
            ->where('entidad_id', $registro->id)
            ->where('entidad_tipo', 'registro_integracion')
            ->where('resuelto', false)
            ->update([
                'resuelto' => true,
                'fecha_resolucion' => now(),
                'resuelto_por' => 'reproceso',
            ]);
    }

    /**
     * Generar código de error estandarizado.
     */
    private function generarCodigoError(string $categoria): string
    {
        $codigos = [
            'validacion' => 'VALID-001',
            'transformacion' => 'TRANS-001',
            'excepcion' => 'EXC-001',
            'bd' => 'DB-001',
            'externo' => 'EXT-001',
        ];

        return $codigos[$categoria] ?? 'UNK-001';
    }

    /**
     * Actualizar el estado del lote y cerrar su entrada de bitácora con la
     * duración medida cuando la carga terminó (T1.7).
     */
    private function actualizarEstadoLote(LoteCarga $lote): void
    {
        if ($lote->registros_con_error > 0 && $lote->registros_exitosos === 0) {
            $lote->update(['estado' => 'failed']);
        } elseif ($lote->haCompletado()) {
            $lote->update([
                'estado' => 'completed',
                'fin' => now(),
                'duracion_ms' => $lote->inicio ? (int) (now()->getTimestampMs() - $lote->inicio->getTimestampMs()) : null,
            ]);
        } elseif ($lote->registros_procesados > 0) {
            $lote->update(['estado' => 'processing']);
        }
    }
}
