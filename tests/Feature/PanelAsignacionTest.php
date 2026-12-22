<?php

declare(strict_types=1);

use Livewire\Livewire;
use Modules\Cartera\Livewire\PanelAsignacion;
use Modules\Cartera\Models\AsignacionCartera;
use Modules\Cartera\Models\CambioAsignacion;
use Modules\Cartera\Services\GestorAsignaciones;
use Modules\Cartera\Services\UmbralesCartera;
use Modules\Seguridad\Database\Seeders\SeguridadDatabaseSeeder;
use Modules\Seguridad\Models\Configuracion;
use Modules\Seguridad\Models\Rol;
use Modules\Seguridad\Models\Usuario;

/**
 * Fase 4 — T4.3 (RF-ASI-03/06) y T4.4 (RF-ASI-04): la distribución
 * masiva reparte los clientes según la regla configurada (criterio de
 * aceptación de la fase), la carga de trabajo queda visible por
 * especialista (clientes, facturas y saldo) y el panel del supervisor
 * opera asignación manual y reasignación con historial.
 */
beforeEach(function () {
    $this->seed(SeguridadDatabaseSeeder::class);
    UmbralesCartera::refrescar();

    $rolEspecialista = Rol::query()->where('slug', 'especialista')->firstOrFail();

    $this->especialistaUno = Usuario::query()->where('usuario', 'especialista')->firstOrFail();
    $this->especialistaDos = Usuario::create([
        'usuario' => 'especialista.dos',
        'nombre' => 'Segundo Especialista',
        'correo' => 'especialista.dos@cxc.local',
        'password_hash' => 'x',
        'origen' => 'local',
        'rol_id' => $rolEspecialista->id,
        'activo' => true,
    ]);
});

describe('T4.3 · Distribución masiva por regla configurada', function () {
    it('distribuye los clientes sin asignar equilibrando por saldo (regla por defecto)', function () {
        $grande = crearClienteCartera(nombre: 'Cliente grande');
        agregarFactura($grande, -20, '9000.00');
        $mediano = crearClienteCartera(nombre: 'Cliente mediano');
        agregarFactura($mediano, -20, '4000.00');
        $chico = crearClienteCartera(nombre: 'Cliente chico');
        agregarFactura($chico, -20, '1000.00');

        $resultado = GestorAsignaciones::distribuirMasivo(
            GestorAsignaciones::sinAsignar(),
            collect([$this->especialistaUno, $this->especialistaDos]),
        );

        // 9000 al de menor carga; 4000 y 1000 equilibran al segundo: 9000 vs 5000
        expect($resultado['regla'])->toBe('saldo')
            ->and($resultado['asignadas'])->toBe(3)
            ->and($resultado['saldo_por_especialista'][$this->especialistaUno->id])->toBe(9000.0)
            ->and($resultado['saldo_por_especialista'][$this->especialistaDos->id])->toBe(5000.0)
            ->and(AsignacionCartera::query()->where('estado', 'activa')->count())->toBe(3)
            ->and(CambioAsignacion::query()->where('motivo', 'masiva_saldo')->count())->toBe(3);
    });

    it('equilibra por número de cuentas con la regla afinada en cartera.asignacion.reparto', function () {
        Configuracion::query()->where('clave', 'cartera.asignacion.reparto')->update(['valor' => 'cuentas']);
        UmbralesCartera::refrescar();

        // El especialista uno ya lleva dos cuentas; el dos ninguna.
        $a = crearClienteCartera(nombre: 'A');
        agregarFactura($a, -10, '100.00');
        $b = crearClienteCartera(nombre: 'B');
        agregarFactura($b, -10, '200.00');
        GestorAsignaciones::asignar($a, $this->especialistaUno, 'nuevo_cliente');
        GestorAsignaciones::asignar($b, $this->especialistaUno, 'nuevo_cliente');

        $c = crearClienteCartera(nombre: 'C');
        agregarFactura($c, -10, '5000.00');
        $d = crearClienteCartera(nombre: 'D');
        agregarFactura($d, -10, '50.00');

        $resultado = GestorAsignaciones::distribuirMasivo(
            collect([$c, $d]),
            collect([$this->especialistaUno, $this->especialistaDos]),
        );

        expect($resultado['regla'])->toBe('cuentas')
            ->and($resultado['clientes_por_especialista'][$this->especialistaUno->id])->toBe(2)
            ->and($resultado['clientes_por_especialista'][$this->especialistaDos->id])->toBe(2)
            ->and(CambioAsignacion::query()->where('motivo', 'masiva_cuentas')->count())->toBe(2);
    });

    it('la regla por defecto es saldo cuando la clave no existe', function () {
        Configuracion::query()->where('clave', 'cartera.asignacion.reparto')->delete();
        UmbralesCartera::refrescar();

        expect(UmbralesCartera::reglaReparto())->toBe('saldo');
    });
});

describe('T4.4 · Carga de trabajo por especialista', function () {
    it('el supervisor ve clientes, facturas y saldo de cada especialista (criterio de la fase)', function () {
        $uno = crearClienteCartera(nombre: 'Cliente del uno');
        agregarFactura($uno, -20, '2000.00');
        agregarFactura($uno, -45, '3000.00');
        agregarFactura($uno, -90, '700.00', null, null, 'castigada'); // no gestionable
        $dos = crearClienteCartera(nombre: 'Cliente del dos');
        agregarFactura($dos, 10, '1500.00');

        GestorAsignaciones::asignar($uno, $this->especialistaUno, 'nuevo_cliente');
        GestorAsignaciones::asignar($dos, $this->especialistaDos, 'nuevo_cliente');

        $carga = GestorAsignaciones::cargaPorEspecialista(collect([$this->especialistaUno, $this->especialistaDos]));

        expect($carga[$this->especialistaUno->id]['clientes'])->toBe(1)
            ->and($carga[$this->especialistaUno->id]['facturas'])->toBe(2)
            ->and($carga[$this->especialistaUno->id]['saldo'])->toBe(5000.0)
            ->and($carga[$this->especialistaDos->id]['clientes'])->toBe(1)
            ->and($carga[$this->especialistaDos->id]['facturas'])->toBe(1)
            ->and($carga[$this->especialistaDos->id]['saldo'])->toBe(1500.0);
    });
});

describe('Panel de asignación del supervisor (T4.1/T4.2/T4.3)', function () {
    it('el supervisor administra la asignación; el especialista recibe 403', function () {
        $supervisor = Usuario::query()->where('usuario', 'supervisor')->firstOrFail();

        $this->actingAs($supervisor)
            ->get(route('cartera.asignacion'))
            ->assertOk()
            ->assertSee('Carga de trabajo por especialista');

        $this->actingAs($this->especialistaUno)
            ->get(route('cartera.asignacion'))
            ->assertForbidden();
    });

    it('asigna y reasigna manualmente desde el panel dejando historial', function () {
        $supervisor = Usuario::query()->where('usuario', 'supervisor')->firstOrFail();
        $cliente = crearClienteCartera(nombre: 'Distribuidora Aurea');

        $this->actingAs($supervisor);

        Livewire::test(PanelAsignacion::class)
            ->set('clienteId', $cliente->id)
            ->set('especialistaId', $this->especialistaUno->id)
            ->set('motivo', 'nuevo_cliente')
            ->call('guardarAsignacion')
            ->assertHasNoErrors();

        expect(GestorAsignaciones::asignacionActivaDe($cliente)?->usuario_id)->toBe($this->especialistaUno->id);

        Livewire::test(PanelAsignacion::class)
            ->set('clienteId', $cliente->id)
            ->set('especialistaId', $this->especialistaDos->id)
            ->set('motivo', 'rebalanceo')
            ->call('guardarAsignacion');

        $cambio = CambioAsignacion::query()
            ->where('cliente_id', $cliente->id)
            ->where('tipo', 'reasignacion')
            ->firstOrFail();

        expect($cambio->usuario_anterior_id)->toBe($this->especialistaUno->id)
            ->and($cambio->usuario_nuevo_id)->toBe($this->especialistaDos->id)
            ->and($cambio->usuario_accion_id)->toBe($supervisor->id)
            ->and(GestorAsignaciones::asignacionActivaDe($cliente)?->usuario_id)->toBe($this->especialistaDos->id);
    });

    it('distribuye los clientes sin asignar desde el panel', function () {
        $supervisor = Usuario::query()->where('usuario', 'supervisor')->firstOrFail();
        $cliente = crearClienteCartera(nombre: 'Cliente nuevo');
        agregarFactura($cliente, -10, '800.00');

        $this->actingAs($supervisor);

        Livewire::test(PanelAsignacion::class)->call('distribuir');

        expect(GestorAsignaciones::asignacionActivaDe($cliente))->not->toBeNull()
            ->and(CambioAsignacion::query()->where('motivo', 'masiva_saldo')->count())->toBe(1);
    });
});
