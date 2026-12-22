<?php

declare(strict_types=1);

use Illuminate\Support\Carbon;
use Livewire\Livewire;
use Modules\Cartera\Livewire\FichaCliente;
use Modules\Cartera\Models\Conciliacion;
use Modules\Cartera\Services\CalculadorIndicadores;
use Modules\Cartera\Services\EscaladorNiveles;
use Modules\Cartera\Services\GestorConciliaciones;
use Modules\Cartera\Services\GestorPromesas;
use Modules\Cartera\Services\LineaTiempoCliente;
use Modules\Cartera\Services\RegistradorAcciones;
use Modules\Seguridad\Database\Seeders\SeguridadDatabaseSeeder;
use Modules\Seguridad\Models\Usuario;

/**
 * Fase 3 — T3.7: pruebas de integración de los flujos del módulo de
 * Cobranza, de extremo a extremo (criterios §7.6 del PLN):
 *
 * 1. El especialista registra una acción y aparece en la línea de
 *    tiempo con usuario y fecha.
 * 2. La conciliación cicla abierta → en revisión → cerrada y solo el
 *    supervisor la aprueba (Policy T3.5).
 * 3. La promesa de pago vencida sin cumplimiento genera una alerta
 *    visible.
 * 4. Toda acción registrada queda en la auditoría con su autor.
 * 5. El hallazgo de conciliación queda documentado para el ERP sin
 *    modificar datos contables.
 */
beforeEach(function () {
    $this->seed(SeguridadDatabaseSeeder::class);
});

describe('T3.7 · Flujo de integración de Fase 3', function () {
    it('ejecuta el flujo completo de gestión con sus criterios de aceptación', function () {
        $especialista = Usuario::query()->where('usuario', 'especialista')->first();
        $supervisor = Usuario::query()->where('usuario', 'supervisor')->first();
        $cliente = crearClienteCartera(nombre: 'Distribuidora Aurea');
        $factura = agregarFactura($cliente, -60, '8000.00', 'Internet', 'FAC-900');
        agregarPromesa($cliente, -6, 'activa', '4000.00'); // vencida sin cumplir

        // 1) El especialista registra y realiza una acción (criterio 1)
        $accion = RegistradorAcciones::registrar($cliente, 'llamada', now()->subDay(), $especialista);
        RegistradorAcciones::realizar($accion, $especialista, ['resultado' => 'compromiso']);

        // El recálculo del aging alimenta la línea de tiempo con la escalada
        EscaladorNiveles::recalcularTodo();

        // 2) La acción aparece en la línea de tiempo con usuario y fecha
        $accionEvento = LineaTiempoCliente::secuencia($cliente)->firstWhere('tipo', 'accion');

        expect($accionEvento)->not->toBeNull()
            ->and($accionEvento['usuario'])->toBe('Especialista Comercial')
            ->and($accionEvento['fecha'])->toBeInstanceOf(Carbon::class)
            ->and($accionEvento['detalle'])->toContain('resultado: compromiso');

        // 3) La promesa vencida genera la alerta visible (criterio 3)
        GestorPromesas::marcarIncumplidas();

        $alertas = GestorPromesas::alertasDe($cliente);

        expect($alertas)->toHaveCount(1);

        // La ficha se abre como supervisor: la cartera completa del equipo.
        $this->actingAs($supervisor);
        $html = Livewire::test(FichaCliente::class, ['cliente' => $cliente])->html();

        expect($html)->toContain('promesas de pago vencidas sin cumplimiento')
            ->and($html)->toContain('$4,000.00 MXN');

        // 4) Conciliación: ciclo completo y SOLO el supervisor la aprueba (criterio 2)
        $conciliacion = GestorConciliaciones::abrir($cliente, $factura, 'diferencia', 8000.0, $especialista);
        GestorConciliaciones::documentarHallazgo($conciliacion, 'Abono del ERP por 500 no registrado en el sistema.', 'ERP-CH-2026-042');
        GestorConciliaciones::pasarARevision($conciliacion, $especialista);

        expect($especialista->can('close', $conciliacion))->toBeFalse();

        GestorConciliaciones::cerrar($conciliacion, $supervisor, 7500.0);

        $conciliacion->refresh();
        $factura->refresh();

        expect($conciliacion->estado)->toBe('cerrada')
            ->and($conciliacion->supervisor_id)->toBe($supervisor->id)
            ->and($conciliacion->fecha_cierre)->not->toBeNull()
            // 5) El hallazgo quedó para el ERP sin tocar la contabilidad (criterio 5)
            ->and($factura->saldo_pendiente)->toBe('8000.00')
            ->and($conciliacion->resolucion_erp)->toBe('ERP-CH-2026-042');

        // 6) Auditoría: toda acción registrada queda con su autor (criterio 4)
        expect($accion->fresh()->usuario_id)->toBe($especialista->id)
            ->and($conciliacion->usuario_id)->toBe($especialista->id)
            ->and(Conciliacion::query()->where('cliente_id', $cliente->id)->where('estado', 'cerrada')->count())->toBe(1);
    });

    it('los indicadores del periodo reflejan el flujo ejecutado', function () {
        $especialista = Usuario::query()->where('usuario', 'especialista')->first();
        $cliente = crearClienteCartera(nombre: 'Hoteles del Centro');

        agregarFactura($cliente, 20, '6000.00'); // pendiente gestionable: 6000
        agregarCobranza($cliente, 3, '2000.00', 'pagado', 30); // cobrado en el periodo: 2000

        $cumplida = agregarPromesa($cliente, -4, 'activa', '1000.00');
        GestorPromesas::registrarCumplimiento($cumplida, $especialista, now()->subDays(5), 'TRF-900');
        agregarPromesa($cliente, -8, 'activa', '500.00'); // vencida sin cumplir

        // CEI parcial: 100 × 2000 / (2000 + 6000)
        expect(CalculadorIndicadores::cei(now()->subDays(15), now()))->toBe(25.0);

        // Cumplimiento de promesas: 1 de 2 a tiempo
        $promesas = CalculadorIndicadores::cumplimientoPromesas(now()->subDays(30), now());

        expect($promesas['total'])->toBe(2)
            ->and($promesas['a_tiempo'])->toBe(1)
            ->and($promesas['incumplidas'])->toBe(1)
            ->and($promesas['cumplimiento_pct'])->toBe(50.0);

        // Acciones del periodo: la gestión del especialista queda contada
        $accion = RegistradorAcciones::registrar($cliente, 'email', now()->subDays(2), $especialista);
        RegistradorAcciones::realizar($accion, $especialista, ['resultado' => 'pago_parcial']);

        $acciones = CalculadorIndicadores::accionesResumen(now()->subDays(10), now());

        expect($acciones['realizadas'])->toBe(1)
            ->and($acciones['pendientes'])->toBe(0)
            ->and($acciones['vencidas'])->toBe(0);
    });
});
