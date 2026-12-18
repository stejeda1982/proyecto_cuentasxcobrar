<?php

declare(strict_types=1);

namespace Modules\Cartera\Http\Controllers;

use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Routing\Controller;
use Illuminate\Support\Facades\Auth;
use Modules\Cartera\Models\AsignacionCartera;
use Modules\Cartera\Models\Cliente;
use Modules\Cartera\Services\BalanceadorCarga;
use Modules\Seguridad\Models\Usuario as SeguridadUsuario;

/**
 * Controlador API para operaciones de Asignación de Cartera (Fase 4).
 *
 * Endpoints:
 * - GET /api/v1/asignacion/distribuir -> Distribuir cartera equitativa
 * - POST /api/v1/asignacion/solicitar-reasignacion -> Solicitar reasignación
 * - GET /api/v1/asignacion/reporte-distribucion -> Reporte de distribución
 * - GET /api/v1/asignacion/mi-cartera -> Mi cartera actual (ejecutivo)
 */
class AsignacionController extends Controller
{
    protected BalanceadorCarga $balanceadorCarga;

    public function __construct(BalanceadorCarga $balanceadorCarga)
    {
        $this->balanceadorCarga = $balanceadorCarga;
    }

    /**
     * Distribuir cartera equitativa entre ejecutivos (GET /api/v1/asignacion/distribuir).
     */
    public function distribuir(Request $request): JsonResponse
    {
        // Obtener todos los clientes activos
        $clientes = Cliente::where('activo', true)->get();

        // Obtener todos los usuarios con roles de cobranza/supervisor
        // (la tabla usuarios no tiene columna 'rol': usa rol_id con FK a
        // seguridad.roles, cuyo slug identifica el rol)
        $ejecutivos = SeguridadUsuario::whereHas('rol', fn ($q) => $q->whereIn('slug', [
            'supervisor',
            'especialista',
            'adm_cartera',
        ]))->get();

        if ($ejecutivos->isEmpty()) {
            return response()->json([
                'success' => false,
                'message' => 'No hay ejecutivos disponibles para la distribución.',
            ], 404);
        }

        $resultado = $this->balanceadorCarga->distribuirEquitativo($clientes, $ejecutivos);

        return response()->json([
            'success' => true,
            'data' => [
                'asignaciones' => $resultado['asignaciones']->map(function ($a) {
                    return [
                        'cliente_id' => $a['cliente']->id,
                        'cliente_nombre' => $a['cliente']->getNombreDisplay(),
                        'usuario_id' => $a['usuario']->id,
                        'usuario_nombre' => $a['usuario']->usuario,
                        'rol' => $a['usuario']->rolEnum()?->etiqueta() ?? $a['usuario']->rol,
                        'peso_cartera' => $a['peso_cartera'],
                        'motivo' => 'distribucion_automatica',
                    ];
                })->toArray(),
                'estadisticas' => $resultado['estadisticas'],
            ],
        ]);
    }

    /**
     * Solicitar reasignación de cartera (POST /api/v1/asignacion/solicitar-reasignacion).
     *
     * Body esperado:
     * {
     *   "asignacion_id": 1,
     *   "nuevo_ejecutivo_id": 5,
     *   "motivo": "sobrecarga" | "rendimiento_bajo" | "solicitud_ejecutivo" | "otros"
     * }
     */
    public function solicitarReasignacion(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'asignacion_id' => ['required', 'exists:cartera_asignaciones,id'],
            'nuevo_ejecutivo_id' => ['required', 'exists:seguridad_usuarios,id'],
            'motivo' => ['required', 'string', 'in:sobrecarga,rendimiento_bajo,solicitud_ejecutivo,otros'],
        ]);

        $asignacion = BalanceadorCarga::solicitarReasignacion(
            $validated['asignacion_id'],
            $validated['nuevo_ejecutivo_id'],
            $validated['motivo']
        );

        return response()->json([
            'success' => true,
            'data' => [
                'asignacion' => [
                    'id' => $asignacion->id,
                    'cliente_id' => $asignacion->cliente_id,
                    'usuario_anterior_id' => null, // Sería necesario tracking histórico
                    'usuario_nuevo_id' => $validated['nuevo_ejecutivo_id'],
                    'motivo' => $validated['motivo'],
                    'fecha_asignacion' => $asignacion->fecha_asignacion,
                    'estado' => $asignacion->estado,
                ],
                'mensaje' => 'Reasignación de cartera solicitada y procesada correctamente.',
            ],
        ]);
    }

    /**
     * Obtener reporte de distribución actual (GET /api/v1/asignacion/reporte-distribucion).
     */
    public function reporteDistribucion(Request $request): JsonResponse
    {
        // Obtener ejecutivos con roles de gestión de cartera
        $ejecutivos = SeguridadUsuario::whereHas('rol', fn ($q) => $q->whereIn('slug', [
            'supervisor',
            'especialista',
            'adm_cartera',
        ]))->get();

        $reporte = $this->balanceadorCarga->reporteDistribucion($ejecutivos);

        return response()->json([
            'success' => true,
            'data' => $reporte,
        ]);
    }

    /**
     * Obtener cartera asignada al ejecutivo actual (GET /api/v1/asignacion/mi-cartera).
     */
    public function miCartera(): JsonResponse
    {
        // Obtener el usuario actual
        $usuario = Auth::user();

        if (! $usuario instanceof SeguridadUsuario) {
            return response()->json([
                'success' => false,
                'message' => 'Usuario no autorizado.',
            ], 403);
        }

        // Obtener asignaciones activas
        $asignaciones = AsignacionCartera::where('usuario_id', $usuario->id)
            ->where('estado', 'activa')
            ->with('cliente')
            ->latest('fecha_asignacion')
            ->get();

        $totalMonto = 0;
        $totalCobranzas = 0;

        foreach ($asignaciones as $asignacion) {
            $cliente = $asignacion->cliente;
            $totalMonto += $cliente->cobranzas()
                ->where('estado', '!=', 'pagado')
                ->sum('monto') ?? 0;
            $totalCobranzas += $cliente->cobranzas()
                ->where('estado', '!=', 'pagado')
                ->count();
        }

        return response()->json([
            'success' => true,
            'data' => [
                'usuario' => [
                    'id' => $usuario->id,
                    'nombre' => $usuario->usuario,
                    'rol' => $usuario->rolEnum()?->etiqueta() ?? $usuario->rol,
                ],
                'asignaciones' => $asignaciones->map(fn ($a) => [
                    'id' => $a->id,
                    'cliente_id' => $a->cliente_id,
                    'cliente_nombre' => $a->cliente?->getNombreDisplay() ?? 'Desconocido',
                    'fecha_asignacion' => $a->fecha_asignacion,
                    'tiempo_desde_asignacion' => $a->tiempoDesdeAsignacion(),
                    'motivo' => $a->motivo,
                    'carga_montos' => round(
                        $a->cliente->cobranzas()
                            ->where('estado', '!=', 'pagado')
                            ->sum('monto') ?? 0, 2
                    ),
                    'num_cobranzas' => $a->cliente->cobranzas()
                        ->where('estado', '!=', 'pagado')
                        ->count(),
                ])->toArray(),
                'resumen' => [
                    'total_asignaciones' => $asignaciones->count(),
                    'carga_total_montos' => round($totalMonto, 2),
                    'total_cobranzas' => $totalCobranzas,
                    'promedio_por_cartera' => $asignaciones->count() > 0 ? round($totalMonto / $asignaciones->count(), 2) : 0,
                ],
            ],
        ]);
    }
}
