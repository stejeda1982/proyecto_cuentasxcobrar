<?php

declare(strict_types=1);

namespace Modules\Integracion\Http\Controllers;

use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Routing\Controller;
use Modules\Integracion\Jobs\ProcesarCargaJob;
use Modules\Integracion\Models\FalloIntegracion;
use Modules\Integracion\Models\LoteCarga;
use Modules\Integracion\Models\MapeoCampoErp;
use Modules\Integracion\Models\RegistroIntegracion;
use Modules\Integracion\Services\EjecutorCargaErp;
use Modules\Integracion\Services\ServicioCargaERP;

/**
 * Controlador API para operaciones de Integración ERP (T1.1-T1.15).
 *
 * Endpoints:
 * - POST /api/v1/integracion/cargas       -> Iniciar nueva carga
 * - GET  /api/v1/integracion/cargas       -> Listar cargas (paginado)
 * - GET  /api/v1/integracion/cargas/{id}  -> Estado de un lote
 * - POST /api/v1/integracion/cargas/{id}/reintentar  -> Reintentar lote fallido
 * - POST /api/v1/integracion/consulta-dirigida  -> Refresco de un cliente/factura (RF-INT-07)
 * - POST /api/v1/integracion/reproceso          -> Reproceso por rango de fechas (RF-INT-08)
 * - GET  /api/v1/integracion/registros    -> Listar registros (filtrable)
 * - GET  /api/v1/integracion/fallos      -> Cola de errores (pendientes/resueltos)
 * - PATCH /api/v1/integracion/fallos/{id}/resolver -> Marcar error resuelto
 * - CRUD /api/v1/integracion/mapeos       -> Mapeo de campos ERP administrable (T1.13)
 */
class IntegracionController extends Controller
{
    protected ServicioCargaERP $servicio;

    public function __construct(ServicioCargaERP $servicio)
    {
        $this->servicio = $servicio;
    }

    /**
     * Iniciar una nueva carga de datos desde el ERP (POST /api/v1/integracion/cargas).
     *
     * Body esperado:
     * {
     *   "nombre": "Carga masiva enero 2026",
     *   "fuente_erp": "contabilidad",
     *   "datos": [...],  // array de registros
     *   "tipo_registro": "cliente" | "factura" | "pago"
     * }
     */
    public function iniciarCarga(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'nombre' => ['required', 'string', 'max:255'],
            'fuente_erp' => ['required', 'string', 'max:100'],
            'datos' => ['required', 'array', 'min:1'],
            'tipo_registro' => ['required', 'string', 'in:cliente,factura,pago'],
        ]);

        // Crear lote y llenar cola de procesamiento
        $lote = $this->servicio->iniciarCarga(
            $validated['nombre'],
            $validated['fuente_erp'],
            $validated['datos'],
            $validated['tipo_registro']
        );

        return response()->json([
            'success' => true,
            'data' => [
                'lote' => [
                    'id' => $lote->id,
                    'nombre' => $lote->nombre,
                    'fuente_erp' => $lote->fuente_erp,
                    'estado' => $lote->estado,
                    'total_registros' => $lote->total_registros,
                    'created_at' => $lote->created_at,
                ],
                'mensaje' => 'Carga iniciada correctamente. Use el endpoint GET /api/v1/integracion/cargas/{id} para monitorear el progreso.',
            ],
        ], 201);
    }

    /**
     * Listar todas las cargas con paginación (GET /api/v1/integracion/cargas).
     */
    public function listarCargas(Request $request): JsonResponse
    {
        $query = LoteCarga::query();

        // Filtrar por estado si se especifica
        if ($request->has('estado')) {
            $query->where('estado', $request->input('estado'));
        }

        $cargas = $query->latest('created_at')->paginate(15);

        return response()->json([
            'success' => true,
            'data' => $cargas->map(function ($lote) {
                return [
                    'id' => $lote->id,
                    'nombre' => $lote->nombre,
                    'fuente_erp' => $lote->fuente_erp,
                    'estado' => $lote->estado,
                    'total_registros' => $lote->total_registros,
                    'registros_procesados' => $lote->registros_procesados,
                    'registros_exitosos' => $lote->registros_exitosos,
                    'registros_con_error' => $lote->registros_con_error,
                    'porcentaje_completado' => $lote->obtenerEstadisticas()['porcentaje_completado'],
                    'created_at' => $lote->created_at,
                ];
            }),
            'meta' => [
                'total' => $cargas->total(),
                'per_page' => $cargas->perPage(),
                'current_page' => $cargas->currentPage(),
                'last_page' => $cargas->lastPage(),
            ],
        ]);
    }

    /**
     * Obtener estado detallado de un lote (GET /api/v1/integracion/cargas/{id}).
     */
    public function estadoLote(int $id): JsonResponse
    {
        $lote = LoteCarga::findOrFail($id);

        $estadisticas = $lote->obtenerEstadisticas();

        // Contar registros por estado
        $registrosPorEstado = RegistroIntegracion::where('lote_carga_id', $lote->id)
            ->select('estado')
            ->get()
            ->groupBy('estado')
            ->map(fn ($count) => $count->count());

        return response()->json([
            'success' => true,
            'data' => [
                'lote' => [
                    'id' => $lote->id,
                    'nombre' => $lote->nombre,
                    'fuente_erp' => $lote->fuente_erp,
                    'estado' => $lote->estado,
                ],
                'estadisticas' => $estadisticas,
                'registros' => [
                    'pendientes' => $registrosPorEstado['pendiente'] ?? 0,
                    'procesados' => $registrosPorEstado['procesado'] ?? 0,
                    'error' => $registrosPorEstado['error'] ?? 0,
                ],
                'progreso' => [
                    'porcentaje' => $estadisticas['porcentaje_completado'],
                    'descripcion' => $this->describirProgreso($estadisticas['porcentaje_completado']),
                ],
                'mensaje' => $this->mensajeEstado($lote->estado, $estadisticas['porcentaje_completado']),
            ],
        ]);
    }

    /**
     * Reintentar un lote fallido (POST /api/v1/integracion/cargas/{id}/reintentar).
     *
     * Reproceso de una carga fallida con las mismas garantías de
     * idempotencia (RF-INT-08): solo los registros con error vuelven a la
     * cola; los exitosos no se duplican.
     */
    public function reintentarLote(int $id): JsonResponse
    {
        $lote = LoteCarga::findOrFail($id);

        if ($lote->registros_con_error === 0) {
            return response()->json([
                'success' => false,
                'message' => 'Este lote no tiene registros con error. Estado actual: '.$lote->estado,
            ], 422);
        }

        // Datos originales de los registros con error, con su propio tipo
        $registrosConError = RegistroIntegracion::where('lote_carga_id', $lote->id)
            ->where('estado', 'error')
            ->get();

        if ($registrosConError->isEmpty()) {
            return response()->json([
                'success' => false,
                'message' => 'No hay registros con error para reintentar en este lote.',
            ], 422);
        }

        $datos = $registrosConError
            ->map(fn ($registro) => array_merge(
                $registro->datos_originales ?? [],
                ['tipo' => $registro->tipo_registro],
            ))
            ->all();

        // Reiniciar contadores y reencolar SOLO los fallidos, en sitio: los
        // IDs de registro se conservan para que sus fallos previos queden
        // resueltos al reprocesar con éxito (ciclo resuelto, T1.6)
        $lote->update([
            'estado' => 'pending',
            'total_registros' => count($datos),
            'registros_procesados' => 0,
            'registros_exitosos' => 0,
            'registros_con_error' => 0,
            'origen' => 'reproceso',
            'usuario_id' => $lote->usuario_id,
        ]);

        RegistroIntegracion::where('lote_carga_id', $lote->id)
            ->where('estado', 'error')
            ->update(['estado' => 'pendiente', 'mensaje_error' => null]);

        // Dispatch job de procesamiento
        ProcesarCargaJob::dispatch($lote->id);

        return response()->json([
            'success' => true,
            'data' => [
                'lote' => [
                    'id' => $lote->id,
                    'nombre' => $lote->nombre,
                    'estado' => $lote->estado,
                    'total_registros' => $lote->total_registros,
                ],
                'mensaje' => 'Reintento programado para lote. Se reintentarán '.$registrosConError->count().' registros con error.',
            ],
        ], 202);
    }

    /**
     * Listar registros de integración con filtros (GET /api/v1/integracion/registros).
     */
    public function listarRegistros(Request $request): JsonResponse
    {
        $query = RegistroIntegracion::query();

        // Filtros
        if ($request->has('estado')) {
            $query->where('estado', $request->input('estado'));
        }

        if ($request->has('tipo_registro')) {
            $query->where('tipo_registro', $request->input('tipo_registro'));
        }

        if ($request->has('lote_id')) {
            $query->where('lote_carga_id', $request->input('lote_id'));
        }

        if ($request->has('clave_erp')) {
            // whereLike → ILIKE en PostgreSQL: búsqueda insensible a
            // mayúsculas también en el motor de producción (RF-INT-07).
            $query->whereLike('clave_erp', '%'.$request->string('clave_erp').'%');
        }

        $registros = $query->latest('created_at')->paginate(20);

        return response()->json([
            'success' => true,
            'data' => $registros->map(function ($registro) {
                return [
                    'id' => $registro->id,
                    'clave_erp' => $registro->clave_erp,
                    'tipo_registro' => $registro->tipo_registro,
                    'estado' => $registro->estado,
                    'procesado_en' => $registro->procesado_en,
                    'lote_id' => $registro->lote_carga_id,
                    'created_at' => $registro->created_at,
                    'resumen' => [
                        'originales' => count($registro->datos_originales),
                        'transformados' => count($registro->datos_transformados ?? []),
                    ],
                ];
            }),
            'meta' => [
                'total' => $registros->total(),
                'per_page' => $registros->perPage(),
            ],
        ]);
    }

    /**
     * Obtener estadísticas resumidas de integración (GET /api/v1/integracion/estadisticas).
     */
    public function estadisticas(Request $request): JsonResponse
    {
        $fechaDesde = $request->input('fecha_desde');
        $fechaHasta = $request->input('fecha_hasta');

        $query = LoteCarga::query();

        if ($fechaDesde) {
            $query->where('created_at', '>=', $fechaDesde);
        }

        if ($fechaHasta) {
            $query->where('created_at', '<=', $fechaHasta);
        }

        $cargas = $query->get();

        $totalRegistros = $cargas->sum('total_registros');
        $totalProcesados = $cargas->sum('registros_procesados');
        $totalExitosos = $cargas->sum('registros_exitosos');
        $totalErrores = $cargas->sum('registros_con_error');

        $estados = $cargas->pluck('estado')->countBy();

        return response()->json([
            'success' => true,
            'data' => [
                'resumen' => [
                    'cargas_totales' => $cargas->count(),
                    'total_registros' => $totalRegistros,
                    'total_procesados' => $totalProcesados,
                    'total_exitosos' => $totalExitosos,
                    'total_errores' => $totalErrores,
                    'tasa_exito' => $totalRegistros > 0 ? round(($totalExitosos / $totalRegistros) * 100, 2) : 0,
                ],
                'distribucion_estados' => $estados->map(fn ($c) => round(($c / $cargas->count()) * 100, 1)),
                'periodo' => [
                    'desde' => $fechaDesde,
                    'hasta' => $fechaHasta,
                ],
            ],
        ]);
    }

    /**
     * Describir el progreso en texto legible.
     */
    protected function describirProgreso(float $porcentaje): string
    {
        return match (true) {
            $porcentaje === 0.0 => 'Sin procesar',
            $porcentaje < 33 => 'Comienzo: menos de un tercio procesado',
            $porcentaje < 66 => 'Progreso medio: entre un tercio y dos tercios',
            $porcentaje < 100 => 'Avanzado: más del 66% procesado',
            default => 'Completado',
        };
    }

    /**
     * Mensaje de estado legible.
     */
    protected function mensajeEstado(string $estado, float $porcentaje): string
    {
        return match ($estado) {
            'pending' => 'Carga pendiente de iniciar',
            'processing' => 'Procesándose activamente',
            'completed' => 'Carga completada exitosamente',
            'failed' => 'Carga finalizada con errores',
            default => match ($porcentaje) {
                0.0 => 'Sin iniciar',
                100.0 => 'Finalizada',
                default => 'En progreso',
            },
        };
    }

    /**
     * Consulta dirigida (RF-INT-07, T1.9): refrescar del ERP el estado de
     * un cliente o factura concreta durante el día, procesándola en el
     * momento para reflejar pagos recientes antes de una gestión comercial.
     *
     * POST /api/v1/integracion/consulta-dirigida
     * Body: { "entidad": "cliente"|"factura", "clave": "CLI-001" }
     */
    public function consultaDirigida(Request $request, EjecutorCargaErp $ejecutor): JsonResponse
    {
        $validated = $request->validate([
            'entidad' => ['required', 'string', 'in:cliente,factura'],
            'clave' => ['required', 'string', 'max:80'],
        ]);

        $resultado = $ejecutor->consultaDirigida(
            $validated['entidad'],
            $validated['clave'],
            $request->user()?->id,
        );

        if (! $resultado['encontrado']) {
            return response()->json([
                'success' => false,
                'message' => "El ERP no devolvió ningún registro para '{$validated['clave']}'.",
                'data' => ['lote_id' => $resultado['lote']->id],
            ], 404);
        }

        $registro = $resultado['registro'];

        return response()->json([
            'success' => true,
            'data' => [
                'lote' => [
                    'id' => $resultado['lote']->id,
                    'origen' => $resultado['lote']->origen,
                    'estado' => $resultado['lote']->estado,
                    'estadisticas' => $resultado['lote']->obtenerEstadisticas(),
                ],
                'registro' => [
                    'estado' => $registro->estado,
                    'clave_erp' => $registro->clave_erp,
                    'mensaje_error' => $registro->mensaje_error,
                ],
                'mensaje' => 'Consulta dirigida procesada: el dato local quedó actualizado.',
            ],
        ]);
    }

    /**
     * Reproceso controlado por rango de fechas (RF-INT-08, T1.10): el
     * administrador técnico reprocesa manualmente un rango, con las
     * mismas garantías de idempotencia y dejando bitácora.
     *
     * POST /api/v1/integracion/reproceso
     * Body: { "desde": "2026-12-01", "hasta": "2026-12-05" }
     */
    public function reprocesar(Request $request, EjecutorCargaErp $ejecutor): JsonResponse
    {
        $validated = $request->validate([
            'desde' => ['required', 'date'],
            'hasta' => ['nullable', 'date', 'after_or_equal:desde'],
        ]);

        $lotes = $ejecutor->reproceso(
            $validated['desde'],
            $validated['hasta'] ?? null,
            $request->user()?->id,
        );

        return response()->json([
            'success' => true,
            'data' => [
                'lotes' => collect($lotes)->map(fn ($lote) => [
                    'id' => $lote->id,
                    'nombre' => $lote->nombre,
                    'origen' => $lote->origen,
                    'estado' => $lote->estado,
                    'total_registros' => $lote->total_registros,
                ])->values(),
                'mensaje' => 'Reproceso ordenado para el rango solicitado; los lotes quedaron en bitácora.',
            ],
        ], 202);
    }

    /**
     * Cola de errores de integración (T1.6): pendientes por defecto.
     *
     * GET /api/v1/integracion/fallos?estado=pendientes|resueltos|todos
     */
    public function listarFallos(Request $request): JsonResponse
    {
        $estado = $request->input('estado', 'pendientes');

        $query = FalloIntegracion::query();

        if ($estado === 'pendientes') {
            $query->where('resuelto', false);
        } elseif ($estado === 'resueltos') {
            $query->where('resuelto', true);
        }

        if ($request->filled('categoria')) {
            $query->where('categoria', $request->input('categoria'));
        }

        $fallos = $query->latest('created_at')->paginate(20);

        return response()->json([
            'success' => true,
            'data' => $fallos->map(fn ($fallo) => [
                'id' => $fallo->id,
                'entidad_tipo' => $fallo->entidad_tipo,
                'entidad_id' => $fallo->entidad_id,
                'categoria' => $fallo->categoria,
                'codigo_error' => $fallo->codigo_error,
                'mensaje_error' => $fallo->mensaje_error,
                'resuelto' => (bool) $fallo->resuelto,
                'fecha_resolucion' => $fallo->fecha_resolucion,
                'created_at' => $fallo->created_at,
            ]),
            'meta' => [
                'total' => $fallos->total(),
                'per_page' => $fallos->perPage(),
                'estado' => $estado,
            ],
        ]);
    }

    /**
     * Marcar un error como resuelto (T1.6: ciclo resuelto/reabierto).
     *
     * PATCH /api/v1/integracion/fallos/{id}/resolver
     */
    public function resolverFallo(Request $request, int $id): JsonResponse
    {
        $fallo = FalloIntegracion::findOrFail($id);
        $fallo->marcarResuelto((string) ($request->user()->nombre ?? 'manual'));

        return response()->json([
            'success' => true,
            'data' => [
                'id' => $fallo->id,
                'resuelto' => true,
                'resuelto_por' => $fallo->resuelto_por,
                'fecha_resolucion' => $fallo->fecha_resolucion,
            ],
        ]);
    }

    /**
     * Mapeos de campos ERP administrables (T1.13): listar por entidad.
     *
     * GET /api/v1/integracion/mapeos?entidad=cliente
     */
    public function listarMapeos(Request $request): JsonResponse
    {
        $query = MapeoCampoErp::query();

        if ($request->filled('entidad')) {
            $query->where('entidad_erp', $request->input('entidad'));
        }

        return response()->json([
            'success' => true,
            'data' => $query->orderBy('entidad_erp')->orderBy('campo_erp')->get(),
            'transformaciones_soportadas' => MapeoCampoErp::TRANSFORMACIONES,
        ]);
    }

    /**
     * Crear un mapeo (T1.13).
     *
     * POST /api/v1/integracion/mapeos
     */
    public function guardarMapeo(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'entidad_erp' => ['required', 'string', 'max:40'],
            'campo_erp' => ['required', 'string', 'max:60'],
            'campo_local' => ['required', 'string', 'max:60'],
            'transformacion' => ['nullable', 'string', 'max:120', 'in:'.implode(',', MapeoCampoErp::TRANSFORMACIONES)],
            'obligatorio' => ['boolean'],
        ]);

        $mapeo = MapeoCampoErp::updateOrCreate(
            ['entidad_erp' => $validated['entidad_erp'], 'campo_erp' => $validated['campo_erp']],
            [
                'campo_local' => $validated['campo_local'],
                'transformacion' => $validated['transformacion'] ?? null,
                'obligatorio' => (bool) ($validated['obligatorio'] ?? false),
            ],
        );

        return response()->json(['success' => true, 'data' => $mapeo], 201);
    }

    /**
     * Actualizar un mapeo (T1.13).
     *
     * PUT /api/v1/integracion/mapeos/{id}
     */
    public function actualizarMapeo(Request $request, int $id): JsonResponse
    {
        $mapeo = MapeoCampoErp::findOrFail($id);

        $validated = $request->validate([
            'campo_local' => ['required', 'string', 'max:60'],
            'transformacion' => ['nullable', 'string', 'max:120', 'in:'.implode(',', MapeoCampoErp::TRANSFORMACIONES)],
            'obligatorio' => ['boolean'],
        ]);

        $mapeo->update([
            'campo_local' => $validated['campo_local'],
            'transformacion' => $validated['transformacion'] ?? null,
            'obligatorio' => (bool) ($validated['obligatorio'] ?? false),
        ]);

        return response()->json(['success' => true, 'data' => $mapeo->refresh()]);
    }

    /**
     * Eliminar un mapeo (T1.13): sin mapeos, el transformador vuelve a sus
     * valores por defecto.
     *
     * DELETE /api/v1/integracion/mapeos/{id}
     */
    public function eliminarMapeo(int $id): JsonResponse
    {
        $mapeo = MapeoCampoErp::findOrFail($id);
        $mapeo->delete();

        return response()->json([
            'success' => true,
            'message' => "Mapeo '{$mapeo->campo_erp}' de '{$mapeo->entidad_erp}' eliminado; el transformador usará sus valores por defecto.",
        ]);
    }
}
