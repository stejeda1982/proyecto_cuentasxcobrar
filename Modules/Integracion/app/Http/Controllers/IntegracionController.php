<?php

declare(strict_types=1);

namespace Modules\Integracion\Http\Controllers;

use Illuminate\Http\Request;
use Modules\Integracion\Models\LoteCarga;
use Modules\Integracion\Models\RegistroIntegracion;
use Modules\Integracion\Services\ServicioCargaERP;
use Modules\Integracion\Jobs\ProcesarCargaJob;
use Modules\Integracion\Events\CargaCompletada;
use Illuminate\Routing\Controller;
use Illuminate\Support\Facades\Auth;

/**
 * Controlador API para operaciones de Integración ERP (T1.1-T1.15).
 *
 * Endpoints:
 * - POST /api/v1/integracion/cargas       -> Iniciar nueva carga
 * - GET  /api/v1/integracion/cargas       -> Listar cargas (paginado)
 * - GET  /api/v1/integracion/cargas/{id}  -> Estado de un lote
 * - POST /api/v1/integracion/cargas/{id}/reintentar  -> Reintentar lote fallido
 * - GET  /api/v1/integracion/registros    -> Listar registros (filtrable)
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
     *
     * @param \Illuminate\Http\Request $request
     * @return \Illuminate\Http\JsonResponse
     */
    public function iniciarCarga(Request $request): \Illuminate\Http\JsonResponse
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
     *
     * @param \Illuminate\Http\Request $request
     * @return \Illuminate\Http\JsonResponse
     */
    public function listarCargas(Request $request): \Illuminate\Http\JsonResponse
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
     *
     * @param int $id
     * @return \Illuminate\Http\JsonResponse
     */
    public function estadoLote(int $id): \Illuminate\Http\JsonResponse
    {
        $lote = LoteCarga::findOrFail($id);

        $estadisticas = $lote->obtenerEstadisticas();

        // Contar registros por estado
        $registrosPorEstado = RegistroIntegracion::where('lote_carga_id', $lote->id)
            ->select('estado')
            ->withCount('as')
            ->get()
            ->groupBy('estado')
            ->map(fn($count) => $count->count());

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
     * @param int $id
     * @return \Illuminate\Http\JsonResponse
     */
    public function reintentarLote(int $id): \Illuminate\Http\JsonResponse
    {
        $lote = LoteCarga::findOrFail($id);

        if ($lote->estado !== 'failed') {
            return response()->json([
                'success' => false,
                'message' => 'Este lote no está en estado de fallo. Estado actual: ' . $lote->estado,
            ], 422);
        }

        // Reiniciar lote a estado pending y crear nueva cola
        $lote->update([
            'estado' => 'pending',
            'total_registros' => 0,
            'registros_procesados' => 0,
            'registros_exitosos' => 0,
            'registros_con_error' => 0,
        ]);

        // Obtener datos de los registros con error (para reintentar solo los fallidos)
        $registrosConError = RegistroIntegracion::where('lote_carga_id', $lote->id)
            ->where('estado', 'error')
            ->get();

        if ($registrosConError->isEmpty()) {
            return response()->json([
                'success' => false,
                'message' => 'No hay registros con error para reintentar en este lote.',
            ], 422);
        }

        // Crear nueva cola con solo los registros con error
        $this->servicio->crearColaProcesamiento($lote, $registrosConError->toArray(), 'cliente');

        // Dispatch job de procesamiento
        ProcesarCargaJob::dispatch($lote->id);

        return response()->json([
            'success' => true,
            'data' => [
                'lote' => [
                    'id' => $lote->id,
                    'nombre' => $lote->nombre,
                    'estado' => $lote->estado,
                ],
                'mensaje' => 'Reintento programado para lote. Se reintentarán ' . $registrosConError->count() . ' registros con error.',
            ],
        ], 202);
    }

    /**
     * Listar registros de integración con filtros (GET /api/v1/integracion/registros).
     *
     * @param \Illuminate\Http\Request $request
     * @return \Illuminate\Http\JsonResponse
     */
    public function listarRegistros(Request $request): \Illuminate\Http\JsonResponse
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
            $query->where('clave_erp', 'like', '%' . $request->input('clave_erp') . '%');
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
     *
     * @param \Illuminate\Http\Request $request
     * @return \Illuminate\Http\JsonResponse
     */
    public function estadisticas(Request $request): \Illuminate\Http\JsonResponse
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
                'distribucion_estados' => $estados->map(fn($c) => round(($c / $cargas->count()) * 100, 1)),
                'periodo' => [
                    'desde' => $fechaDesde,
                    'hasta' => $fechaHasta,
                ],
            ],
        ]);
    }

    /**
     * Describir el progreso en texto legible.
     *
     * @param float $porcentaje
     * @return string
     */
    protected function describirProgreso(float $porcentaje): string
    {
        return match (true) {
            $porcentaje === 0 => 'Sin procesar',
            $porcentaje < 33 => 'Comienzo: menos de un tercio procesado',
            $porcentaje < 66 => 'Progreso medio: entre un tercio y dos tercios',
            $porcentaje < 100 => 'Avanzado: más del 66% procesado',
            default => 'Completado',
        };
    }

    /**
     * Mensaje de estado legible.
     *
     * @param string $estado
     * @param float $porcentaje
     * @return string
     */
    protected function mensajeEstado(string $estado, float $porcentaje): string
    {
        return match ($estado) {
            'pending' => 'Carga pendiente de iniciar',
            'processing' => 'Procesándose activamente',
            'completed' => 'Carga completada exitosamente',
            'failed' => 'Carga finalizada con errores',
            default => match ($porcentaje) {
                0 => 'Sin iniciar',
                100 => 'Finalizada',
                default => 'En progreso',
            },
        };
    }
}