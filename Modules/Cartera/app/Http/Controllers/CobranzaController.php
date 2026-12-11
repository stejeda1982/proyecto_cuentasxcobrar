<?php

declare(strict_types=1);

namespace Modules\Cartera\Http\Controllers;

use Illuminate\Http\Request;
use Modules\Cartera\Models\Cliente;
use Modules\Cartera\Models\AccionCobranza;
use Modules\Cartera\Models\PromesaPago;
use Modules\Cartera\Services\CalculadorAging;
use Modules\Cartera\Services\MotorCobranza;
use Modules\Cartera\Services\MotorVencimientos;
use Modules\Seguridad\Models\Usuario;
use Illuminate\Routing\Controller;
use Illuminate\Support\Facades\Auth;

/**
 * Controlador API para operaciones de Cobranza (Fase 3).
 *
 * Endpoints:
 * - GET /api/v1/cobranza/acciones-cliente/{id} -> Acciones para un cliente
 * - POST /api/v1/cobranza/registrar -> Registrar nueva acción de cobranza
 * - POST /api/v1/cobranza/{id}/actualizar -> Actualizar estado de acción
 * - GET /api/v1/cobranza/dashboard -> Dashboard de actividades de cobranza
 * - GET /api/v1/cobranza/promesas-vencidas -> Promesas incumplidas
 */
class CobranzaController extends Controller
{
    protected CalculadorAging $calculadorAging;
    protected MotorCobranza $motorCobranza;
    protected MotorVencimientos $motorVencimientos;

    public function __construct(
        CalculadorAging $calculadorAging,
        MotorCobranza $motorCobranza,
        MotorVencimientos $motorVencimientos
    ) {
        $this->calculadorAging = $calculadorAging;
        $this->motorCobranza = $motorCobranza;
        $this->motorVencimientos = $motorVencimientos;
    }

    /**
     * Obtener acciones de cobranza para un cliente (GET /api/v1/cobranza/acciones-cliente/{id}).
     *
     * @param int $id
     * @return \Illuminate\Http\JsonResponse
     */
    public function accionesCliente(int $id): \Illuminate\Http\JsonResponse
    {
        $cliente = Cliente::findOrFail($id);

        $acciones = $cliente->accionesCobranza()
            ->with('cliente')
            ->latest('fecha_programada')
            ->get();

        $envejecimiento = CalculadorAging::calcularRango($cliente);
        $promesas = $cliente->promesasPago()->where('estado', '!=', 'cumplida')->get();

        return response()->json([
            'success' => true,
            'data' => [
                'cliente' => [
                    'id' => $cliente->id,
                    'nombre' => $cliente->getNombreDisplay(),
                    'rfc' => $cliente->rfc,
                    'envejecimiento' => $envejecimiento['categoria'],
                    'dias' => round($envejecimiento['dias'], 1),
                ],
                'acciones' => $acciones->map(fn($a) => [
                    'id' => $a->id,
                    'tipo' => $a->tipo_accion,
                    'descripcion' => $a->descripcion,
                    'fecha_programada' => $a->fecha_programada,
                    'fecha_realizacion' => $a->fecha_realizacion,
                    'estado' => $a->estado,
                    'estado_texto' => $a->getEstadoTexto(),
                    'prioridad' => $a->getPrioridad(),
                    'resultado' => $a->resultado,
                    'monto_cobrado' => $a->monto_cobrado,
                ]),
                'promesas_activas' => $promesas->count(),
                'promesas_vencidas' => $cliente->promesasPago()
                    ->where('fecha_limite_cumplimiento', '<', now())
                    ->where('estado', '!=', 'cumplida')
                    ->count(),
                'ultima_cobranza' => $cliente->cobranzas()
                    ->orderBy('fecha_movimiento', 'desc')
                    ->first()
                        ?->map(fn($c) => [
                            'id' => $c->id,
                            'fecha' => $c->fecha_movimiento,
                            'monto' => $c->monto,
                            'estado' => $c->estado,
                        ])->first(),
            ],
        ]);
    }

    /**
     * Registrar una nueva acción de cobranza (POST /api/v1/cobranza/registrar).
     *
     * Body esperado:
     * {
     *   "cliente_id": 1,
     *   "tipo_accion": "llamada|email|carta|sms",
     *   "fecha_programada": "2026-12-20",
     *   "descripcion": "Recordatorio de pago",
     *   "prioridad": "alta|media|baja"
     * }
     *
     * @param \Illuminate\Http\Request $request
     * @return \Illuminate\Http\JsonResponse
     */
    public function registrar(Request $request): \Illuminate\Http\JsonResponse
    {
        $validated = $request->validate([
            'cliente_id' => ['required', 'exists:cartera_clientes,id'],
            'tipo_accion' => ['required', 'string', 'in:llamada,email,carta,sms'],
            'fecha_programada' => ['required', 'date'],
            'descripcion' => ['required', 'string', 'max:500'],
            'prioridad' => ['required', 'string', 'in:alta,media,baja'],
        ]);

        $cliente = Cliente::find($validated['cliente_id']);

        $accion = AccionCobranza::create([
            'cliente_id' => $validated['cliente_id'],
            'tipo_accion' => $validated['tipo_accion'],
            'fecha_programada' => $validated['fecha_programada'],
            'descripcion' => $validated['descripcion'],
            'estado' => 'pendiente',
            'prioridad' => $validated['prioridad'],
            'usuario_id' => Auth::id() ?? 1,
        ]);

        return response()->json([
            'success' => true,
            'data' => [
                'accion' => [
                    'id' => $accion->id,
                    'tipo' => $accion->tipo_accion,
                    'descripcion' => $accion->descripcion,
                    'fecha_programada' => $accion->fecha_programada,
                    'estado' => $accion->estado,
                    'prioridad' => $accion->getPrioridad(),
                ],
                'mensaje' => 'Acción de cobranza registrada correctamente.',
            ],
        ], 201);
    }

    /**
     * Actualizar el estado de una acción de cobranza (POST /api/v1/cobranza/{id}/actualizar).
     *
     * Body esperado:
     * {
     *   "estado": "realizada|cancelada|postergada",
     *   "resultado": "pago_aceptado|pago_parcial|no_contestó|compromiso",
     *   "monto_cobrado": 1500.00,
     *   "fecha_realizacion": "2026-12-18"
     * }
     *
     * @param int $id
     * @param \Illuminate\Http\Request $request
     * @return \Illuminate\Http\JsonResponse
     */
    public function actualizar(int $id, Request $request): \Illuminate\Http\JsonResponse
    {
        $validated = $request->validate([
            'estado' => ['required', 'string', 'in:realizada,cancelada,postergada'],
            'resultado' => ['sometimes', 'string'],
            'monto_cobrado' => ['sometimes', 'nullable', 'numeric'],
            'fecha_realizacion' => ['sometimes', 'date'],
        ]);

        $accion = AccionCobranza::findOrFail($id);

        $accion->update([
            'estado' => $validated['estado'],
            'resultado' => $validated['resultado'] ?? $accion->resultado,
            'monto_cobrado' => $validated['monto_cobrado'] ?? $accion->monto_cobrado,
            'fecha_realizacion' => $validated['fecha_realizacion'] ?? now(),
        ]);

        // Si la acción fue realizada, verificar si actualizar la promesa o cobranza asociada
        if ($accion->estado === 'realizada') {
            // Lógica simplificada: marcar como realizada
            // En una implementación completa, se conectaría con el modelo de cobranza/promesa
        }

        return response()->json([
            'success' => true,
            'data' => [
                'accion' => [
                    'id' => $accion->id,
                    'estado' => $accion->estado,
                    'resultado' => $accion->resultado,
                    'fecha_realizacion' => $accion->fecha_realizacion,
                    'monto_cobrado' => $accion->monto_cobrado,
                ],
                'mensaje' => 'Acción de cobranza actualizada correctamente.',
            ],
        ]);
    }

    /**
     * Obtener dashboard de actividades de cobranza (GET /api/v1/cobranza/dashboard).
     *
     * @param \Illuminate\Http\Request $request
     * @return \Illuminate\Http\JsonResponse
     */
    public function dashboard(Request $request): \Illuminate\Http\JsonResponse
    {
        $clientes = Cliente::where('activo', true)->get();

        $totalAcciones = 0;
        $accionesPorEstado = ['pendiente' => 0, 'realizada' => 0, 'cancelada' => 0, 'postergada' => 0];
        $accionesPorPrioridad = ['critica' => 0, 'alta' => 0, 'media' => 0, 'baja' => 0];
        $accionesProximas = 0;
        $totalMontoCobrado = 0.0;

        foreach ($clientes as $cliente) {
            $acciones = $cliente->accionesCobranza();

            foreach ($acciones as $accion) {
                $totalAcciones++;
                $accionesPorEstado[$accion->estado]++;

                $accionesPorPrioridad[$accion->getPrioridad()]++;

                if ($accion->getPrioridad() === 'critica') {
                    $accionesProximas++;
                }

                if ($accion->estado === 'realizada' && $accion->monto_cobrado) {
                    $totalMontoCobrado += $accion->monto_cobrado;
                }
            }
        }

        return response()->json([
            'success' => true,
            'data' => [
                'resumen' => [
                    'total_acciones' => $totalAcciones,
                    'pendientes' => $accionesPorEstado['pendiente'],
                    'realizadas' => $accionesPorEstado['realizada'],
                    'criticas' => $accionesPorPrioridad['critica'],
                    'total_monto_cobrado' => round($totalMontoCobrado, 2),
                ],
                'distribucion_por_estado' => $accionesPorEstado,
                'distribucion_por_prioridad' => $accionesPorPrioridad,
                'acciones_proximas_vencer' => $accionesProximas,
                'total_clientes' => $clientes->count(),
            ],
        ]);
    }

    /**
     * Obtener promesas de pago vencidas o próximas a vencer (GET /api/v1/cobranza/promesas-vencidas).
     *
     * @param \Illuminate\Http\Request $request
     * @return \Illuminate\Http\JsonResponse
     */
    public function promesasVencidas(Request $request): \Illuminate\Http\JsonResponse
    {
        $clienteId = $request->input('cliente_id');

        $query = PromesaPago::where('estado', '!=', 'cumplida');

        if ($clienteId) {
            $query->where('cliente_id', $clienteId);
        }

        $promesas = $query->where('fecha_limite_cumplimiento', '<', now())->latest('fecha_limite_cumplimiento')->get();

        return response()->json([
            'success' => true,
            'data' => $promesas->map(fn($p) => [
                'id' => $p->id,
                'cliente_id' => $p->cliente_id,
                'nombre_cliente' => $p->cliente?->getNombreDisplay() ?? 'Desconocido',
                'monto_prometido' => $p->monto_prometido,
                'fecha_promesa' => $p->fecha_promesa,
                'fecha_limite_cumplimiento' => $p->fecha_limite_cumplimiento,
                'dias_desde_limite' => $p->fecha_limite_cumplimiento->diffInDays(now()),
                'dias_para_cumplir' => $p->diasParaCumplir(),
                'estado' => $p->getEstadoTexto(),
                'riesgo' => $p->getRiesgo(),
            ]),
            'meta' => [
                'total' => $promesas->count(),
            ],
        ]);
    }
}