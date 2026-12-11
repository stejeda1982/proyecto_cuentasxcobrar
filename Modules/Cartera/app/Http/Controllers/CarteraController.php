<?php

declare(strict_types=1);

namespace Modules\Cartera\Http\Controllers;

use Illuminate\Http\Request;
use Modules\Cartera\Models\Cliente;
use Modules\Cartera\Models\Cobranza;
use Modules\Cartera\Models\PromesaPago;
use Modules\Cartera\Services\CalculadorAging;
use Modules\Cartera\Services\MotorVencimientos;
use Modules\Seguridad\Models\Usuario;
use Illuminate\Routing\Controller;
use Illuminate\Support\Facades\Auth;

/**
 * Controlador API para operaciones de Cartera y Envejecimiento (Fase 2).
 *
 * Endpoints:
 * - GET /api/v1/cartera/clientes       -> Listar clientes con aging
 * - GET /api/v1/cartera/clientes/{id}  -> Ficha cliente completa
 * - GET /api/v1/cartera/aging/resumen  -> Resumen de envejecimiento
 * - GET /api/v1/cartera/aging/dashboard -> Dashboard de vencimientos
 * - GET /api/v1/cartera/promesas/activas -> Promesas activas por cliente
 */
class CarteraController extends Controller
{
    protected CalculadorAging $calculadorAging;
    protected MotorVencimientos $motorVencimientos;

    public function __construct(
        CalculadorAging $calculadorAging,
        MotorVencimientos $motorVencimientos
    ) {
        $this->calculadorAging = $calculadorAging;
        $this->motorVencimientos = $motorVencimientos;
    }

    /**
     * Listar clientes con información de envejecimiento (GET /api/v1/cartera/clientes).
     *
     * @param \Illuminate\Http\Request $request
     * @return \Illuminate\Http\JsonResponse
     */
    public function listarClientes(Request $request): \Illuminate\Http\JsonResponse
    {
        $query = Cliente::with(['cobranzas' => fn($q) =>
            $q->where('estado', '!=', 'pagado')
        ]);

        // Filtros opcionales
        if ($request->has('activo') && $request->input('activo') !== null) {
            $query->where('activo', $request->input('activo'));
        }

        if ($request->has('tipo')) {
            $query->where('tipo_cliente', $request->input('tipo'));
        }

        $clientes = $query->latest('created_at')->paginate(20);

        $clientesEnriquecidos = $clientes->map(function ($cliente) {
            $envejecimiento = CalculadorAging::calcularRango($cliente);

            return [
                'id' => $cliente->id,
                'nombre' => $cliente->getNombreDisplay(),
                'rfc' => $cliente->rfc,
                'tipo_cliente' => $cliente->tipo_cliente,
                'limite_credito' => $cliente->limite_credito,
                'activo' => $cliente->activo,

                // Envejecimiento
                'envejecimiento' => $envejecimiento['categoria'],
                'dias_desde_ultimo_movimiento' => $envejecimiento['dias'],

                // Riesgo
                'riesgo' => $envejecimiento['riesgo'],

                // Monto pendiente
                'monto_pendiente' => round(
                    $cliente->cobranzas()
                        ->where('estado', '!=', 'pagado')
                        ->sum('monto') ?? 0, 2
                ),

                // Acciones rápidas
                'tiene_vencidos' => $cliente->tieneVencidos(),
            ];
        });

        return response()->json([
            'success' => true,
            'data' => $clientesEnriquecidos,
            'meta' => [
                'total' => $clientes->total(),
                'per_page' => $clientes->perPage(),
            ],
        ]);
    }

    /**
     * Obtener ficha completa de un cliente (GET /api/v1/cartera/clientes/{id}).
     *
     * @param int $id
     * @return \Illuminate\Http\JsonResponse
     * @throws \Illuminate\Database\Eloquent\ModelNotFoundException
     */
    public function fichaCliente(int $id): \Illuminate\Http\JsonResponse
    {
        $cliente = Cliente::with([
            'cobranzas' => fn($q) => $q->orderBy('fecha_movimiento', 'desc')->get(),
            'promesasPago' => fn($q) => $q->where('estado', 'activa')->latest('fecha_promesa')->get(),
        ])->findOrFail($id);

        $envejecimiento = CalculadorAging::calcularRango($cliente);
        $acciones = MotorVencimientos::accionesSugeridas($cliente);
        $riesgoReporte = MotorVencimientos::reporteRiesgoEjecutivo(collect([$cliente]));

        return response()->json([
            'success' => true,
            'data' => [
                'cliente' => [
                    'id' => $cliente->id,
                    'nombre' => $cliente->nombre,
                    'rfc' => $cliente->rfc,
                    'correo' => $cliente->correo_electronico,
                    'telefono' => $cliente->telefono,
                    'direccion' => $cliente->direccion,
                    'ciudad' => $cliente->ciudad,
                    'pais' => $cliente->pais,
                    'tipo_cliente' => $cliente->tipo_cliente,
                    'limite_credito' => $cliente->limite_credito,
                    'activo' => $cliente->activo,
                    'dias_congelacion' => $cliente->dias_congelacion,
                    'fecha_creacion' => $cliente->created_at,
                    'fecha_ultima_sincronizacion' => $cliente->fecha_ultima_sincronizacion,
                ],
                // Envejecimiento detallado
                'envejecimiento' => $envejecimiento,
                // Movimientos recientes
                'ultimas_cobranzas' => $cliente->cobranzas()
                    ->orderBy('fecha_movimiento', 'desc')
                    ->take(5)
                    ->map(fn($c) => [
                        'id' => $c->id,
                        'tipo' => $c->tipo_movimiento,
                        'monto' => $c->monto,
                        'fecha_vencimiento' => $c->fecha_vencimiento,
                        'estado' => $c->estado,
                        'vencida' => $c->estaVencida(),
                    ]),
                // Promesas activas
                'promesas_activas' => $cliente->promesasPago()
                    ->where('estado', 'activa')
                    ->map(fn($p) => [
                        'id' => $p->id,
                        'monto' => $p->monto_prometido,
                        'fecha_promesa' => $p->fecha_promesa,
                        'fecha_limite' => $p->fecha_limite_cumplimiento,
                        'dias_hasta_limite' => $p->diasParaCumplir(),
                        'estado_texto' => $p->getEstadoTexto(),
                        'riesgo' => $p->getRiesgo(),
                    ]),
                // Acciones sugeridas
                'acciones_sugeridas' => $acciones,
                // Riesgo ejecutivo simplificado
                'riesgo' => $riesgoReporte['distribucion_riesgo'],
            ],
        ]);
    }

    /**
     * Obtener resumen de envejecimiento general (GET /api/v1/cartera/aging/resumen).
     *
     * @param \Illuminate\Http\Request $request
     * @return \Illuminate\Http\JsonResponse
     */
    public function resumenEnvejecimiento(Request $request): \Illuminate\Http\JsonResponse
    {
        // Obtener todos los clientes activos (o filtrar por parámetros)
        $clientes = Cliente::where('activo', true)->get();

        $resumen = CalculadorAging::resumenPorRango($clientes);
        $reporte = MotorVencimientos::reporteDashboard($clientes);

        return response()->json([
            'success' => true,
            'data' => [
                'resumen_por_rango' => $resumen,
                'reporte_ejecutivo' => $reporte,
                'total_clientes' => $clientes->count(),
            ],
        ]);
    }

    /**
     * Obtener dashboard de vencimientos (GET /api/v1/cartera/aging/dashboard).
     *
     * @param \Illuminate\Http\Request $request
     * @return \Illuminate\Http\JsonResponse
     */
    public function dashboardVencimientos(Request $request): \Illuminate\Http\JsonResponse
    {
        $clientes = Cliente::where('activo', true)->get();

        $dashboard = [
            'resumen' => MotorVencimientos::reporteDashboard($clientes),
            'clientes_escalacion' => MotorVencimientos::clientesEscalacion($clientes)->count(),
            'clientes_recordatorio' => MotorVencimientos::clientesConRecordatorio($clientes)->count(),
            'clientes_promesas_proximas' => MotorVencimientos::clientesPromesasProximas($clientes)->count(),
            'ultimas_actualizacion' => now(),
        ];

        return response()->json([
            'success' => true,
            'data' => $dashboard,
        ]);
    }

    /**
     * Listar promesas activas (GET /api/v1/cartera/promesas/activas).
     *
     * @param \Illuminate\Http\Request $request
     * @return \Illuminate\Http\JsonResponse
     */
    public function promesasActivas(Request $request): \Illuminate\Http\JsonResponse
    {
        $clienteId = $request->input('cliente_id');

        $query = PromesaPago::where('estado', 'activa');

        if ($clienteId) {
            $query->where('cliente_id', $clienteId);
        }

        $promesas = $query->latest('fecha_promesa')->paginate(20);

        return response()->json([
            'success' => true,
            'data' => $promesas->map(fn($p) => [
                'id' => $p->id,
                'cliente_id' => $p->cliente_id,
                'nombre_cliente' => $p->cliente?->getNombreDisplay() ?? 'Desconocido',
                'monto_prometido' => $p->monto_prometido,
                'moneda' => $p->moneda,
                'fecha_promesa' => $p->fecha_promesa,
                'fecha_limite_cumplimiento' => $p->fecha_limite_cumplimiento,
                'dias_hasta_limite' => $p->diasParaCumplir(),
                'estado' => $p->getEstadoTexto(),
                'riesgo' => $p->getRiesgo(),
            ]),
            'meta' => [
                'total' => $promesas->total(),
            ],
        ]);
    }
}