<?php

declare(strict_types=1);

use DomainException;
use Livewire\Livewire;
use Modules\Cartera\Livewire\BandejaCartera;
use Modules\Cartera\Livewire\FichaCliente;
use Modules\Cartera\Models\AsignacionCartera;
use Modules\Cartera\Models\CambioAsignacion;
use Modules\Cartera\Services\EscaladorNiveles;
use Modules\Cartera\Services\GestorAsignaciones;
use Modules\Seguridad\Database\Seeders\SeguridadDatabaseSeeder;
use Modules\Seguridad\Models\Rol;
use Modules\Seguridad\Models\Usuario;

/**
 * Fase 4 — T4.1 (RF-ASI-01), T4.2 (RF-ASI-02) y T4.5 (RF-ASI-05):
 * asignación manual con historial, reasignación trazada (anterior,
 * nuevo, usuario y fecha — criterio de aceptación de la fase) y la
 * CuentaPolicy que aísla al especialista en sus cuentas: la ficha de
 * un cliente ajeno responde 403 y la bandeja solo muestra su cartera.
 */
beforeEach(function () {
    $this->seed(SeguridadDatabaseSeeder::class);
});

describe('T4.1 · Asignación manual', function () {
    it('asigna un cliente sin asignación y deja el cambio en el historial', function () {
        $cliente = crearClienteCartera(nombre: 'Distribuidora Aurea');
        $especialista = Usuario::query()->where('usuario', 'especialista')->firstOrFail();
        $supervisor = Usuario::query()->where('usuario', 'supervisor')->firstOrFail();

        $asignacion = GestorAsignaciones::asignar($cliente, $especialista, 'nuevo_cliente', $supervisor);

        $cambio = CambioAsignacion::query()->where('cliente_id', $cliente->id)->firstOrFail();

        expect($asignacion->estado)->toBe('activa')
            ->and($asignacion->usuario_id)->toBe($especialista->id)
            ->and(GestorAsignaciones::asignacionActivaDe($cliente)?->usuario_id)->toBe($especialista->id)
            ->and(CambioAsignacion::query()->where('cliente_id', $cliente->id)->count())->toBe(1)
            ->and($cambio->tipo)->toBe('asignacion')
            ->and($cambio->usuario_nuevo_id)->toBe($especialista->id)
            ->and($cambio->usuario_accion_id)->toBe($supervisor->id)
            ->and($cambio->usuario_anterior_id)->toBeNull()
            ->and($cambio->fecha)->not->toBeNull();
    });

    it('rechaza asignar un cliente que ya tiene asignación activa', function () {
        $cliente = crearClienteCartera();
        $especialista = Usuario::query()->where('usuario', 'especialista')->firstOrFail();

        GestorAsignaciones::asignar($cliente, $especialista, 'nuevo_cliente');

        expect(fn () => GestorAsignaciones::asignar($cliente, $especialista, 'rebalanceo'))
            ->toThrow(DomainException::class);
    });
});

describe('T4.2 · Reasignación con historial', function () {
    it('cierra la anterior, activa la nueva y registra anterior, nuevo, usuario y fecha (criterio de la fase)', function () {
        $cliente = crearClienteCartera();
        $primero = Usuario::query()->where('usuario', 'especialista')->firstOrFail();
        $rolEspecialista = Rol::query()->where('slug', 'especialista')->firstOrFail();
        $segundo = Usuario::create([
            'usuario' => 'especialista.dos',
            'nombre' => 'Segundo Especialista',
            'correo' => 'especialista.dos@cxc.local',
            'password_hash' => 'x',
            'origen' => 'local',
            'rol_id' => $rolEspecialista->id,
            'activo' => true,
        ]);
        $supervisor = Usuario::query()->where('usuario', 'supervisor')->firstOrFail();

        GestorAsignaciones::asignar($cliente, $primero, 'nuevo_cliente', $supervisor);
        $nueva = GestorAsignaciones::reasignar($cliente, $segundo, 'rebalanceo', $supervisor);

        expect($nueva->estado)->toBe('activa')
            ->and($nueva->usuario_id)->toBe($segundo->id)
            ->and(AsignacionCartera::query()->count())->toBe(2);

        $anterior = AsignacionCartera::query()
            ->where('cliente_id', $cliente->id)
            ->where('estado', 'reasignada')
            ->firstOrFail();

        expect($anterior->usuario_id)->toBe($primero->id)
            ->and($anterior->fecha_finalizacion)->not->toBeNull()
            ->and($anterior->motivo_finalizacion)->toBe('rebalanceo');

        $cambio = CambioAsignacion::query()
            ->where('cliente_id', $cliente->id)
            ->where('tipo', 'reasignacion')
            ->firstOrFail();

        expect($cambio->usuario_anterior_id)->toBe($primero->id)
            ->and($cambio->usuario_nuevo_id)->toBe($segundo->id)
            ->and($cambio->usuario_accion_id)->toBe($supervisor->id)
            ->and($cambio->fecha)->not->toBeNull();
    });

    it('rechaza reasignar un cliente sin asignación activa o al mismo especialista vigente', function () {
        $cliente = crearClienteCartera();
        $especialista = Usuario::query()->where('usuario', 'especialista')->firstOrFail();

        expect(fn () => GestorAsignaciones::reasignar($cliente, $especialista, 'rebalanceo'))
            ->toThrow(DomainException::class);

        GestorAsignaciones::asignar($cliente, $especialista, 'nuevo_cliente');

        expect(fn () => GestorAsignaciones::reasignar($cliente, $especialista, 'rebalanceo'))
            ->toThrow(DomainException::class);
    });
});

describe('T4.5 · CuentaPolicy (RF-ASI-05)', function () {
    it('el especialista asignado abre su ficha y el ajeno recibe 403 (criterio de la fase)', function () {
        $propia = crearClienteCartera(nombre: 'Cliente propio');
        $ajena = crearClienteCartera(nombre: 'Cliente ajeno');
        $especialista = Usuario::query()->where('usuario', 'especialista')->firstOrFail();

        GestorAsignaciones::asignar($propia, $especialista, 'nuevo_cliente');
        agregarFactura($propia, -20, '1000.00');

        $this->actingAs($especialista);

        expect($especialista->can('gestionar', $propia))->toBeTrue()
            ->and($especialista->can('gestionar', $ajena))->toBeFalse();

        expect(Livewire::test(FichaCliente::class, ['cliente' => $propia])->viewData('saldoTotal'))->toBe(1000.0);

        // Criterio de la fase: la ficha del cliente ajeno responde 403
        // por la ruta real de la aplicación.
        $this->get(route('cartera.ficha', ['cliente' => $ajena->id]))->assertForbidden();

        $this->get(route('cartera.ficha', ['cliente' => $propia->id]))->assertOk();
    });

    it('un especialista inactivo no gestiona ni su propia cuenta', function () {
        $propia = crearClienteCartera();
        $especialista = Usuario::query()->where('usuario', 'especialista')->firstOrFail();

        GestorAsignaciones::asignar($propia, $especialista, 'nuevo_cliente');
        $especialista->update(['activo' => false]);

        expect($especialista->can('gestionar', $propia))->toBeFalse();
    });

    it('la bandeja del especialista solo muestra sus cuentas; el supervisor ve la cartera completa', function () {
        $propia = crearClienteCartera(nombre: 'Cliente propio');
        $ajena = crearClienteCartera(nombre: 'Cliente ajeno');
        $especialista = Usuario::query()->where('usuario', 'especialista')->firstOrFail();
        $supervisor = Usuario::query()->where('usuario', 'supervisor')->firstOrFail();

        agregarFactura($propia, -20, '1000.00', null, 'FAC-P1');
        agregarFactura($ajena, -45, '2000.00', null, 'FAC-A1');
        EscaladorNiveles::recalcularTodo();
        GestorAsignaciones::asignar($propia, $especialista, 'nuevo_cliente');

        $this->actingAs($especialista);

        $cartera = Livewire::test(BandejaCartera::class)->viewData('facturas')->getCollection()->pluck('folio');

        expect($cartera)->toContain('FAC-P1')
            ->and($cartera)->not->toContain('FAC-A1');

        $this->actingAs($supervisor);

        $equipo = Livewire::test(BandejaCartera::class)->viewData('facturas')->getCollection()->pluck('folio');

        expect($equipo)->toContain('FAC-P1')
            ->and($equipo)->toContain('FAC-A1');
    });
});
