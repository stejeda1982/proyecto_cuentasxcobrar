<?php

declare(strict_types=1);

use Modules\Cartera\Services\CalculadorIndicadores;
use Modules\Cartera\Services\GestorConciliaciones;
use Modules\Cartera\Services\GestorPromesas;
use Modules\Cartera\Services\RegistradorAcciones;
use Modules\Seguridad\Database\Seeders\SeguridadDatabaseSeeder;
use Modules\Seguridad\Models\Rol;
use Modules\Seguridad\Models\Usuario;

/**
 * Fase 3 — T3.5 (RF-COB-06) y T3.6 (RF-COB-07): la Policy de aprobación
 * deja el cierre de conciliaciones en manos del supervisor (criterio de
 * la fase) y el CalculadorIndicadores entrega el CEI parcial, el
 * cumplimiento de promesas y el resumen de acciones del periodo.
 */
beforeEach(function () {
    $this->seed(SeguridadDatabaseSeeder::class);
});

describe('T3.5 · Aprobaciones del supervisor (Policy)', function () {
    it('solo el supervisor puede cerrar una conciliación en revisión (criterio de la fase)', function () {
        $especialista = Usuario::query()->where('usuario', 'especialista')->first();
        $supervisor = Usuario::query()->where('usuario', 'supervisor')->first();
        $cliente = crearClienteCartera();

        $conciliacion = GestorConciliaciones::abrir($cliente, null, 'saldo', 1000.0, $especialista, 'Diferencia documentada de saldo.');
        GestorConciliaciones::pasarARevision($conciliacion, $especialista);

        expect($especialista->can('close', $conciliacion))->toBeFalse()
            ->and($supervisor->can('close', $conciliacion))->toBeTrue();
    });

    it('la policy niega el cierre de una conciliación aún abierta', function () {
        $supervisor = Usuario::query()->where('usuario', 'supervisor')->first();
        $especialista = Usuario::query()->where('usuario', 'especialista')->first();
        $cliente = crearClienteCartera();

        $conciliacion = GestorConciliaciones::abrir($cliente, null, 'diferencia', 600.0, $especialista);

        expect($supervisor->can('close', $conciliacion))->toBeFalse();
    });

    it('el cierre autorizado por la policy deja supervisor y fecha', function () {
        $especialista = Usuario::query()->where('usuario', 'especialista')->first();
        $supervisor = Usuario::query()->where('usuario', 'supervisor')->first();
        $cliente = crearClienteCartera();

        $conciliacion = GestorConciliaciones::abrir($cliente, null, 'saldo', 1200.0, $especialista, 'Abonos no aplicados en el ERP.');
        GestorConciliaciones::pasarARevision($conciliacion, $especialista);

        if ($supervisor->can('close', $conciliacion)) {
            GestorConciliaciones::cerrar($conciliacion, $supervisor, 1200.0);
        }

        $conciliacion->refresh();

        expect($conciliacion->estado)->toBe('cerrada')
            ->and($conciliacion->supervisor_id)->toBe($supervisor->id)
            ->and($conciliacion->fecha_cierre)->not->toBeNull();
    });

    it('un supervisor inactivo no puede aprobar', function () {
        $especialista = Usuario::query()->where('usuario', 'especialista')->first();
        $cliente = crearClienteCartera();

        $rolSupervisor = Rol::query()->where('slug', 'supervisor')->first();

        $inactivo = Usuario::create([
            'usuario' => 'supervisor.inactivo',
            'nombre' => 'Supervisor Inactivo',
            'correo' => 'inactivo@cxc.local',
            'password_hash' => 'x',
            'origen' => 'local',
            'rol_id' => $rolSupervisor->id,
            'activo' => false,
        ]);

        $conciliacion = GestorConciliaciones::abrir($cliente, null, 'saldo', 100.0, $especialista, 'Hallazgo.');
        GestorConciliaciones::pasarARevision($conciliacion, $especialista);

        expect($inactivo->can('close', $conciliacion))->toBeFalse();
    });

    it('todos menos el auditor pueden gestionar la conciliación', function () {
        $auditor = Usuario::query()->where('usuario', 'auditor')->first();
        $especialista = Usuario::query()->where('usuario', 'especialista')->first();
        $cliente = crearClienteCartera();
        $conciliacion = GestorConciliaciones::abrir($cliente, null, 'movimiento', 300.0, $especialista, 'Movimiento duplicado.');

        expect($especialista->can('gestionar', $conciliacion))->toBeTrue()
            ->and($auditor->can('gestionar', $conciliacion))->toBeFalse();
    });
});

describe('T3.6 · Indicadores de gestión (CEI parcial)', function () {
    it('calcula el CEI parcial con datos conocidos', function () {
        $cliente = crearClienteCartera();
        agregarFactura($cliente, 30, '3000.00'); // vigente: pendiente 3000
        agregarCobranza($cliente, 5, '1000.00', 'pagado', 30); // cobrado en periodo: 1000

        $cei = CalculadorIndicadores::cei(now()->subDays(10), now());

        expect($cei)->toBe(25.0); // 100 × 1000 / (1000 + 3000)
    });

    it('CEI cero cuando no hay cartera ni cobros', function () {
        expect(CalculadorIndicadores::cei(now()->subDays(5), now()))->toBe(0.0);
    });

    it('calcula el cumplimiento de promesas del periodo', function () {
        $especialista = Usuario::query()->where('usuario', 'especialista')->first();
        $cliente = crearClienteCartera();

        $aTiempo = agregarPromesa($cliente, -5, 'activa', '1000.00'); // límite vencido hace 5 días
        GestorPromesas::registrarCumplimiento($aTiempo, $especialista, now()->subDays(7), 'TRF-1');
        agregarPromesa($cliente, -10, 'activa', '2000.00'); // activa vencida → incumplida

        $indicador = CalculadorIndicadores::cumplimientoPromesas(now()->subDays(30), now());

        expect($indicador['total'])->toBe(2)
            ->and($indicador['a_tiempo'])->toBe(1)
            ->and($indicador['incumplidas'])->toBe(1)
            ->and($indicador['cumplimiento_pct'])->toBe(50.0);
    });

    it('resume las acciones del periodo (realizadas, pendientes, vencidas)', function () {
        $especialista = Usuario::query()->where('usuario', 'especialista')->first();
        $cliente = crearClienteCartera();

        $realizada = RegistradorAcciones::registrar($cliente, 'llamada', now()->subDays(2), $especialista);
        RegistradorAcciones::realizar($realizada, $especialista, ['resultado' => 'compromiso']);
        RegistradorAcciones::registrar($cliente, 'email', now()->subDays(3), $especialista); // pendiente vencida
        RegistradorAcciones::registrar($cliente, 'email', now()->addDays(2), $especialista); // pendiente a tiempo

        $resumen = CalculadorIndicadores::accionesResumen(now()->subDays(7), now()->addDays(7));

        expect($resumen['realizadas'])->toBe(1)
            ->and($resumen['pendientes'])->toBe(1)
            ->and($resumen['vencidas'])->toBe(1);
    });
});
