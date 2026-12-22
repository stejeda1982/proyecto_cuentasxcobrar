<?php

declare(strict_types=1);

use Illuminate\Support\Carbon;
use Livewire\Livewire;
use Modules\Cartera\Livewire\FichaCliente;
use Modules\Cartera\Models\Conciliacion;
use Modules\Cartera\Services\GestorConciliaciones;
use Modules\Cartera\Services\GestorPromesas;
use Modules\Seguridad\Database\Seeders\SeguridadDatabaseSeeder;
use Modules\Seguridad\Models\Usuario;
use RuntimeException;

/**
 * Fase 3 — T3.3 (RF-COB-04/08) y T3.4 (RF-COB-05): conciliaciones con
 * su ciclo de vida abierta → en revisión → cerrada (solo supervisor
 * cierra, autorización formal en T3.5), hallazgos documentados para su
 * resolución en el ERP sin tocar datos contables, y promesas de pago
 * con seguimiento y alertas visibles de vencimiento. Desde la Fase 4
 * (T4.5) la ficha exige autorización: las pruebas la abren como
 * supervisor (cartera completa del equipo).
 */
beforeEach(function () {
    $this->seed(SeguridadDatabaseSeeder::class);
    // Fase 4 (T4.5): la ficha exige autorización — supervisor ve todo el equipo.
    $this->actingAs(Usuario::query()->where('usuario', 'supervisor')->firstOrFail());
});

describe('T3.3 · Conciliaciones con ciclo de vida', function () {
    it('abre una conciliación con fecha, usuario y monto reclamado', function () {
        $especialista = Usuario::query()->where('usuario', 'especialista')->first();
        $cliente = crearClienteCartera();
        $factura = agregarFactura($cliente, -45, '2000.00');

        $conciliacion = GestorConciliaciones::abrir($cliente, $factura, 'diferencia', 2000.0, $especialista);

        expect($conciliacion->estado)->toBe('abierta')
            ->and($conciliacion->tipo)->toBe('diferencia')
            ->and((float) $conciliacion->monto_reclamado)->toBe(2000.0)
            ->and($conciliacion->usuario_id)->toBe($especialista->id)
            ->and($conciliacion->fecha_apertura)->not->toBeNull()
            ->and($conciliacion->factura_id)->toBe($factura->id);
    });

    it('cicla abierta → en revisión → cerrada (criterio de la fase)', function () {
        $especialista = Usuario::query()->where('usuario', 'especialista')->first();
        $supervisor = Usuario::query()->where('usuario', 'supervisor')->first();
        $cliente = crearClienteCartera();

        $conciliacion = GestorConciliaciones::abrir($cliente, null, 'saldo', 3500.0, $especialista);
        GestorConciliaciones::documentarHallazgo($conciliacion, 'Diferencia de 3500 por notas de crédito no aplicadas.', 'ERP-CH-2026-018');
        GestorConciliaciones::pasarARevision($conciliacion, $especialista);
        GestorConciliaciones::cerrar($conciliacion, $supervisor, 3100.0);

        $conciliacion->refresh();

        expect($conciliacion->estado)->toBe('cerrada')
            ->and($conciliacion->fecha_revision)->not->toBeNull()
            ->and($conciliacion->fecha_cierre)->not->toBeNull()
            ->and($conciliacion->supervisor_id)->toBe($supervisor->id)
            ->and((float) $conciliacion->monto_reconocido)->toBe(3100.0)
            ->and($conciliacion->resolucion_erp)->toBe('ERP-CH-2026-018');
    });

    it('rechaza saltos de estado (abierta no cierra directo)', function () {
        $especialista = Usuario::query()->where('usuario', 'especialista')->first();
        $supervisor = Usuario::query()->where('usuario', 'supervisor')->first();
        $cliente = crearClienteCartera();
        $conciliacion = GestorConciliaciones::abrir($cliente, null, 'movimiento', 500.0, $especialista, 'Movimiento duplicado en el ERP.');

        GestorConciliaciones::cerrar($conciliacion, $supervisor);
    })->throws(RuntimeException::class);

    it('no cierra sin hallazgo documentado (RF-COB-08)', function () {
        $especialista = Usuario::query()->where('usuario', 'especialista')->first();
        $supervisor = Usuario::query()->where('usuario', 'supervisor')->first();
        $cliente = crearClienteCartera();
        $conciliacion = GestorConciliaciones::abrir($cliente, null, 'diferencia', 800.0, $especialista);

        GestorConciliaciones::pasarARevision($conciliacion, $especialista);
        GestorConciliaciones::cerrar($conciliacion, $supervisor);
    })->throws(RuntimeException::class);

    it('el hallazgo queda documentado sin tocar datos contables (RF-COB-08)', function () {
        $especialista = Usuario::query()->where('usuario', 'especialista')->first();
        $cliente = crearClienteCartera();
        $factura = agregarFactura($cliente, -45, '2000.00');
        $conciliacion = GestorConciliaciones::abrir($cliente, $factura, 'diferencia', 2000.0, $especialista);

        GestorConciliaciones::documentarHallazgo($conciliacion, 'El ERP muestra un abono que el sistema no registró.', 'ERP-CH-2026-021');

        $conciliacion->refresh();
        $factura->refresh();

        expect($conciliacion->hallazgo)->toContain('abono')
            ->and($conciliacion->resolucion_erp)->toBe('ERP-CH-2026-021')
            ->and($factura->saldo_pendiente)->toBe('2000.00'); // contabilidad intacta
    });

    it('abiertasDe lista solo las no cerradas del cliente', function () {
        $especialista = Usuario::query()->where('usuario', 'especialista')->first();
        $supervisor = Usuario::query()->where('usuario', 'supervisor')->first();
        $cliente = crearClienteCartera();

        $abierta = GestorConciliaciones::abrir($cliente, null, 'saldo', 100.0, $especialista);
        $porCerrar = GestorConciliaciones::abrir($cliente, null, 'saldo', 200.0, $especialista, 'Saldo menor en ERP.');
        GestorConciliaciones::pasarARevision($porCerrar, $especialista);
        GestorConciliaciones::cerrar($porCerrar, $supervisor, 200.0);

        $noCerradas = GestorConciliaciones::abiertasDe($cliente);

        expect($noCerradas->pluck('id'))->toContain($abierta->id)
            ->and($noCerradas->pluck('id'))->not->toContain($porCerrar->id)
            ->and(Conciliacion::query()->where('cliente_id', $cliente->id)->count())->toBe(2);
    });
});

describe('T3.4 · Promesas de pago: seguimiento y alertas', function () {
    it('el pase de seguimiento marca incumplidas las promesas activas vencidas', function () {
        $cliente = crearClienteCartera();
        agregarPromesa($cliente, -10, 'activa', '3000.00'); // vencida hace 10 días
        agregarPromesa($cliente, 20, 'activa', '1000.00'); // vigente

        $marcadas = GestorPromesas::marcarIncumplidas();

        expect($marcadas)->toBe(1)
            ->and(GestorPromesas::marcarIncumplidas())->toBe(0); // idempotente
    });

    it('registrarCumplimiento fija la fecha real y la referencia', function () {
        $especialista = Usuario::query()->where('usuario', 'especialista')->first();
        $cliente = crearClienteCartera();
        $promesa = agregarPromesa($cliente, 5, 'activa', '3000.00');

        GestorPromesas::registrarCumplimiento($promesa, $especialista, Carbon::parse('2026-12-23'), 'TRF-881');

        $promesa->refresh();

        expect($promesa->estado)->toBe('cumplida')
            ->and($promesa->fecha_cumplimiento_real->format('Y-m-d'))->toBe('2026-12-23')
            ->and($promesa->referencia)->toBe('TRF-881')
            ->and($promesa->cumplioATiempo())->toBeTrue();
    });

    it('renegociar deja la original como historia y crea una nueva activa', function () {
        $especialista = Usuario::query()->where('usuario', 'especialista')->first();
        $cliente = crearClienteCartera();
        $promesa = agregarPromesa($cliente, -10, 'activa', '3000.00');
        GestorPromesas::marcarIncumplidas();
        $promesa->refresh();

        $nueva = GestorPromesas::renegociar($promesa, Carbon::parse('2027-01-15'), $especialista, 'El cliente pidió 15 días más.');

        $promesa->refresh();

        expect($promesa->estado)->toBe('renegociada')
            ->and($nueva->estado)->toBe('activa')
            ->and($nueva->cliente_id)->toBe($promesa->cliente_id)
            ->and((float) $nueva->monto_prometido)->toBe(3000.0)
            ->and($nueva->fecha_limite_cumplimiento->format('Y-m-d'))->toBe('2027-01-15');
    });

    it('solo una promesa incumplida puede renegociarse', function () {
        $especialista = Usuario::query()->where('usuario', 'especialista')->first();
        $cliente = crearClienteCartera();
        $promesa = agregarPromesa($cliente, 10, 'activa', '500.00');

        GestorPromesas::renegociar($promesa, Carbon::parse('2027-01-15'), $especialista);
    })->throws(RuntimeException::class);

    it('la promesa vencida sin cumplimiento genera una alerta visible en la ficha (criterio de la fase)', function () {
        $cliente = crearClienteCartera(nombre: 'Industrias del Norte');
        agregarPromesa($cliente, -8, 'activa', '4500.00');

        $alertas = GestorPromesas::alertasDe($cliente);

        expect($alertas)->toHaveCount(1)
            ->and($alertas->first()['monto'])->toBe(4500.0)
            ->and($alertas->first()['dias_vencidos'])->toBe(8);

        $respuesta = Livewire::test(FichaCliente::class, ['cliente' => $cliente]);

        expect($respuesta->html())->toContain('promesas de pago vencidas sin cumplimiento')
            ->and($respuesta->html())->toContain('$4,500.00 MXN');
    });

    it('un cliente sin promesas vencidas no muestra alertas', function () {
        $cliente = crearClienteCartera();
        agregarPromesa($cliente, 15, 'activa', '900.00');

        expect(GestorPromesas::alertasDe($cliente))->toHaveCount(0)
            ->and(Livewire::test(FichaCliente::class, ['cliente' => $cliente])->html())
            ->not->toContain('promesas de pago vencidas');
    });

    it('alertas() agrupa todas las promesas vencidas de la cartera (vista supervisor)', function () {
        crearClienteCartera(nombre: 'Cliente A');
        $clienteB = crearClienteCartera(nombre: 'Cliente B');
        agregarPromesa($clienteB, -3, 'activa', '1500.00');

        expect(GestorPromesas::alertas())->toHaveCount(1);
    });
});
