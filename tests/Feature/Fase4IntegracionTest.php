<?php

declare(strict_types=1);

use Livewire\Livewire;
use Modules\Cartera\Livewire\BandejaCartera;
use Modules\Cartera\Livewire\PanelAsignacion;
use Modules\Cartera\Models\AsignacionCartera;
use Modules\Cartera\Models\CambioAsignacion;
use Modules\Cartera\Services\EscaladorNiveles;
use Modules\Cartera\Services\GestorAsignaciones;
use Modules\Cartera\Services\UmbralesCartera;
use Modules\Seguridad\Database\Seeders\SeguridadDatabaseSeeder;
use Modules\Seguridad\Models\Rol;
use Modules\Seguridad\Models\Usuario;

/**
 * Fase 4 — T4.6: integración de extremo a extremo del módulo de
 * Asignación con los cuatro criterios de aceptación §8.6 del PLN:
 *
 * 1. El especialista que abre la ficha de un cliente que no tiene
 *    asignado recibe un 403.
 * 2. La reasignación deja registro del especialista anterior, el
 *    nuevo, el usuario y la fecha.
 * 3. La asignación masiva distribuye los clientes según la regla
 *    configurada.
 * 4. El supervisor ve la carga de trabajo (saldo y número de cuentas)
 *    de cada especialista.
 *
 * El riesgo principal de la fase (§8.7) es una brecha en CuentaPolicy
 * que deje ver cuentas ajenas: el caso negativo lo cubre explícito.
 */
beforeEach(function () {
    $this->seed(SeguridadDatabaseSeeder::class);
    UmbralesCartera::refrescar();

    $rolEspecialista = Rol::query()->where('slug', 'especialista')->firstOrFail();

    $this->supervisor = Usuario::query()->where('usuario', 'supervisor')->firstOrFail();
    $this->primero = Usuario::query()->where('usuario', 'especialista')->firstOrFail();
    $this->segundo = Usuario::create([
        'usuario' => 'especialista.dos',
        'nombre' => 'Segundo Especialista',
        'correo' => 'especialista.dos@cxc.local',
        'password_hash' => 'x',
        'origen' => 'local',
        'rol_id' => $rolEspecialista->id,
        'activo' => true,
    ]);
});

describe('T4.6 · Flujo de integración de Fase 4', function () {
    it('ejecuta el ciclo completo de asignación con sus criterios de aceptación', function () {
        // La cartera que el ERP cargó (Fase 2), recalculada por el proceso diario.
        $aurea = crearClienteCartera(nombre: 'Distribuidora Aurea');
        agregarFactura($aurea, -45, '6000.00', 'Internet', 'FAC-401');
        $hoteles = crearClienteCartera(nombre: 'Hoteles del Centro');
        agregarFactura($hoteles, -20, '3000.00', null, 'FAC-402');
        $talleres = crearClienteCartera(nombre: 'Talleres del Norte');
        agregarFactura($talleres, -10, '1000.00', 'Televisión', 'FAC-403');

        EscaladorNiveles::recalcularTodo();

        // Criterio 3: la masiva distribuye según la regla configurada (saldo):
        // 6000 al de menor carga (empate por id), 3000 y 1000 equilibran al segundo.
        $this->actingAs($this->supervisor);

        Livewire::test(PanelAsignacion::class)->call('distribuir');

        $cargaInicial = GestorAsignaciones::cargaPorEspecialista(collect([$this->primero, $this->segundo]));

        expect($cargaInicial[$this->primero->id]['clientes'])->toBe(1)
            ->and($cargaInicial[$this->primero->id]['saldo'])->toBe(6000.0)
            ->and($cargaInicial[$this->segundo->id]['clientes'])->toBe(2)
            ->and($cargaInicial[$this->segundo->id]['saldo'])->toBe(4000.0)
            ->and(CambioAsignacion::query()->where('motivo', 'masiva_saldo')->count())->toBe(3);

        // Criterio 4: el supervisor ve la carga de trabajo de cada especialista
        // (saldo y número de cuentas) en el panel.
        $this->get(route('cartera.asignacion'))
            ->assertOk()
            ->assertSee('Carga de trabajo por especialista')
            ->assertSee('Distribuidora Aurea');

        // RF-ASI-05 en la bandeja: el especialista solo ve sus cuentas.
        $this->actingAs($this->primero);

        $bandeja = Livewire::test(BandejaCartera::class)->viewData('facturas')->getCollection()->pluck('folio');

        expect($bandeja)->toContain('FAC-401')
            ->and($bandeja)->not->toContain('FAC-402')
            ->and($bandeja)->not->toContain('FAC-403');

        // La exportación del especialista es exactamente esa vista (RF-CAR-07 + RF-ASI-05).
        $csv = $this->get(route('cartera.exportar'))->streamedContent();

        expect(str_contains($csv, 'FAC-401'))->toBeTrue()
            ->and(str_contains($csv, 'FAC-402'))->toBeFalse()
            ->and(str_contains($csv, 'FAC-403'))->toBeFalse();

        // Criterio 1: la ficha propia abre; la ajena responde 403.
        $this->get(route('cartera.ficha', $aurea))->assertOk();
        $this->get(route('cartera.ficha', $hoteles))->assertForbidden();

        // Criterio 2: la reasignación deja anterior, nuevo, usuario y fecha.
        $this->actingAs($this->supervisor);

        Livewire::test(PanelAsignacion::class)
            ->set('clienteId', $hoteles->id)
            ->set('especialistaId', $this->primero->id)
            ->set('motivo', 'rebalanceo')
            ->call('guardarAsignacion');

        $anterior = AsignacionCartera::query()
            ->where('cliente_id', $hoteles->id)
            ->where('estado', 'reasignada')
            ->firstOrFail();

        $cambio = CambioAsignacion::query()
            ->where('cliente_id', $hoteles->id)
            ->where('tipo', 'reasignacion')
            ->firstOrFail();

        expect($anterior->usuario_id)->toBe($this->segundo->id)
            ->and($anterior->fecha_finalizacion)->not->toBeNull()
            ->and($cambio->usuario_anterior_id)->toBe($this->segundo->id)
            ->and($cambio->usuario_nuevo_id)->toBe($this->primero->id)
            ->and($cambio->usuario_accion_id)->toBe($this->supervisor->id)
            ->and($cambio->fecha)->not->toBeNull()
            ->and(GestorAsignaciones::asignacionActivaDe($hoteles)?->usuario_id)->toBe($this->primero->id);

        // Tras la reasignación, el nuevo especialista gestiona la cuenta.
        $this->actingAs($this->primero);

        $this->get(route('cartera.ficha', $hoteles))->assertOk();

        // y la bandeja del especialista la incluye (RF-ASI-04: cartera vigente).
        $bandejaFinal = Livewire::test(BandejaCartera::class)->viewData('facturas')->getCollection()->pluck('folio');

        expect($bandejaFinal)->toContain('FAC-401')
            ->and($bandejaFinal)->toContain('FAC-402')
            ->and($bandejaFinal)->not->toContain('FAC-403');
    });

    it('el caso negativo de autorización: ninguna vía expone cuentas ajenas (§8.7)', function () {
        $ajena = crearClienteCartera(nombre: 'Cuenta ajena');
        agregarFactura($ajena, -30, '5000.00');
        EscaladorNiveles::recalcularTodo();

        $this->actingAs($this->primero);

        // La ficha ajena responde 403.
        $this->get(route('cartera.ficha', $ajena))->assertForbidden();

        // La bandeja del especialista sin cuentas asignadas queda vacía.
        expect(Livewire::test(BandejaCartera::class)->viewData('facturas')->total())->toBe(0);

        // La exportación tampoco contiene la cuenta ajena.
        expect(str_contains($this->get(route('cartera.exportar'))->streamedContent(), 'Cuenta ajena'))->toBeFalse();

        // El panel de asignación es del supervisor: 403 al especialista.
        $this->get(route('cartera.asignacion'))->assertForbidden();

        // Contraste: el auditor (solo lectura) sí consulta la ficha.
        $auditor = Usuario::query()->where('usuario', 'auditor')->firstOrFail();

        $this->actingAs($auditor)->get(route('cartera.ficha', $ajena))->assertOk();
    });
});
