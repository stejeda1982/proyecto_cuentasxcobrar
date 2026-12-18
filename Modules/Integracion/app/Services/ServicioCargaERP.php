<?php

declare(strict_types=1);

namespace Modules\Integracion\Services;

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Modules\Integracion\Models\FalloIntegracion;
use Modules\Integracion\Models\LoteCarga;
use Modules\Integracion\Models\RegistroIntegracion;
use Throwable;

/**
 * Servicio de carga masiva desde ERP (T1.1-T1.5).
 *
 * Proporciona:
 * - Validación y transformación de datos entrantes
 * - Creación de lotes con progreso monitoreable
 * - Procesamiento batch idempotente
 * - Registro de fallos y reintentos
 * - Integración con cola de procesamiento
 */
class ServicioCargaERP
{
    /**
     * Iniciar una nueva carga de datos desde el ERP.
     *
     * @param  string  $nombre  Nombre descriptivo de la carga
     * @param  string  $fuente_erp  Nombre de la fuente ERP (e.g., 'sap', 'contabilidad')
     * @param  array  $datosRaw  Datos crudos del ERP (JSON/array)
     * @param  string  $tipoRegistro  Tipo de registro a procesar (e.g., 'cliente', 'factura')
     * @param  int  $loteTamaño  Número de registros por lote (para procesamiento memoria-efficient)
     */
    public function iniciarCarga(string $nombre, string $fuente_erp, array $datosRaw, string $tipoRegistro = 'cliente', int $loteTamaño = 100): LoteCarga
    {
        return DB::transaction(function () use ($nombre, $fuente_erp, $datosRaw, $tipoRegistro) {
            $lote = LoteCarga::create([
                'nombre' => $nombre,
                'fuente_erp' => $fuente_erp,
                'estado' => 'pending',
                'total_registros' => count($datosRaw),
                'registros_procesados' => 0,
                'registros_exitosos' => 0,
                'registros_con_error' => 0,
            ]);

            // Crear registros en la cola de procesamiento
            $this->crearColaProcesamiento($lote, $datosRaw, $tipoRegistro);

            return $lote;
        });
    }

    /**
     * Procesar un lote completado (called by queue job).
     *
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

            return ['procesados' => 0, 'exitosos' => 0, 'con_error' => 0];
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

        // Actualizar estado del lote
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

        // 2. Transformar datos al modelo local
        $transformado = TransformadorRegistros::transformar($registro->tipo_registro, $registro->datos_originales);
        $registro->datos_transformados = $transformado;

        // 3. Validar transformado contra reglas de negocio
        $reglas = $this->obtenerReglasNegocio($registro->tipo_registro);
        if (! $this->validarReglasNegocio($transformado, $reglas)) {
            return ['exitoso' => false, 'mensaje' => 'Falla validación de reglas de negocio'];
        }

        // 4. Persistir en base de datos local (ejemplo: crear cliente)
        // NOTA: En Fase 1 solo registramos; la persistencia real llega en Fase 2 (Cartera)
        // Aquí solo validamos y transformamos, el guardado se hace por el módulo Cartera

        return ['exitoso' => true, 'mensaje' => null];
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

        // Ejemplos de validación por tipo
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
                $requeridos = ['numero_factura', 'cliente_id', 'monto', 'fecha'];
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
     * Obtener reglas de negocio para un tipo de registro.
     */
    private function obtenerReglasNegocio(string $tipoRegistro): array
    {
        return match ($tipoRegistro) {
            'cliente' => [
                'rfc' => ['required', 'size:13', 'regex:/^[A-ZÑ&]{3}[0-9]{2}[A-Z0-9]{2}[0-9A-Z]{2}[0-9]{1}[A-Z0-9]{1}$/i'],
                'email' => ['required', 'email'],
                'fecha_alta' => ['nullable', 'date'],
            ],
            'factura' => [
                'monto' => ['required', 'numeric', 'min:0'],
                'fecha_emision' => ['nullable', 'date'],
                'cliente_id' => ['required', 'numeric'],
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

            // Simulación simple de validación de reglas
            // En producción usaría una librería de validación completa
            foreach ($reglaArray as $regla) {
                if ($regla === 'required' && empty($datos[$campo])) {
                    return false;
                }
                if (preg_match('/^size:\d+$/', $regla) && strlen($datos[$campo]) !== (int) preg_replace('/^size:/', '', $regla)) {
                    return false;
                }
                if (preg_match('/^numeric$/', $regla) && ! is_numeric($datos[$campo])) {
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
     * Registrar un fallo en la tabla de errores.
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
     * Actualizar el estado del lote basado en sus registros.
     */
    private function actualizarEstadoLote(LoteCarga $lote): void
    {
        if ($lote->registros_con_error > 0 && $lote->registros_exitosos === 0) {
            $lote->update(['estado' => 'failed']);
        } elseif ($lote->haCompletado()) {
            $lote->update(['estado' => 'completed']);
        } elseif ($lote->registros_procesados > 0) {
            $lote->update(['estado' => 'processing']);
        }
    }
}
