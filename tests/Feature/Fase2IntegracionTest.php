<?php

declare(strict_types=1);

use Livewire\Livewire;
use Modules\Cartera\Livewire\BandejaCartera;
use Modules\Cartera\Livewire\FichaCliente;
use Modules\Cartera\Models\TransicionNivel;
use Modules\Cartera\Services\EscaladorNiveles;
use Modules\Cartera\Services\UmbralesCartera;
use Modules\Seguridad\Database\Seeders\SeguridadDatabaseSeeder;
use Modules\Seguridad\Models\Configuracion;
use Modules\Seguridad\Models\Usuario;

/**
 * Fase 2 — T2.8: pruebas de integración del flujo completo del módulo
 * de Cartera (criterios 6.6.1–6.6.5 de extremo a extremo): la cartera
 * cargada del ERP se recalcula y escala por proceso programado (T2.2),
 * se prioriza en la bandeja en vivo (T2.3), se detalla en la ficha del
 * cliente (T2.4), se exporta filtrada a CSV (T2.7) y los umbrales
 * afinados en `configuracion` cambian el comportamiento sin tocar
 * código (§6.4).
 */
beforeEach(function () {
    UmbralesCartera::refrescar();
    $this->seed(SeguridadDatabaseSeeder::class);
    // Fase 4 (T4.5): la ficha exige autorización — supervisor ve todo el equipo.
    $this->actingAs(Usuario::query()->where('usuario', 'supervisor')->firstOrFail());
});

describe('T2.8 · Flujo de integración de Fase 2', function () {
    it('recalcula, escala, prioriza y exporta la cartera de extremo a extremo', function () {
        // La cartera que el ERP cargó (documentos vivos, por defecto vigentes)
        $clienteA = crearClienteCartera(nombre: 'Distribuidora Aurea');
        $clienteB = crearClienteCartera(nombre: 'Hoteles del Centro');
        agregarFactura($clienteA, -10, '5000.00', 'Internet', 'FAC-A1');
        agregarFactura($clienteA, -45, '2000.00', 'Televisión', 'FAC-A2');
        agregarFactura($clienteA, 25, '1500.00', 'Internet', 'FAC-A3'); // por vencer
        agregarFactura($clienteB, -200, '8000.00', null, 'FAC-B1');

        // 1) Recálculo programado por consola (T2.2): aging, escalada y estado
        $this->artisan('cartera:recalcular-aging')->assertSuccessful();

        expect($clienteA->facturas()->where('folio', 'FAC-A1')->first()->estado)->toBe('vencida')
            ->and($clienteA->facturas()->where('folio', 'FAC-A1')->first()->nivel_cobranza)->toBe('N1')
            ->and($clienteA->facturas()->where('folio', 'FAC-A2')->first()->nivel_cobranza)->toBe('N2')
            ->and($clienteA->facturas()->where('folio', 'FAC-A3')->first()->estado)->toBe('vigente')
            ->and($clienteA->facturas()->where('folio', 'FAC-A3')->first()->nivel_cobranza)->toBe('N0')
            ->and($clienteB->facturas()->where('folio', 'FAC-B1')->first()->nivel_cobranza)->toBe('N4')
            ->and(TransicionNivel::query()->count())->toBe(3); // escalan A1, A2 y B1

        // 2) Bandeja priorizada en vivo (T2.3): el más urgente primero (6.6.2/6.6.3)
        $bandeja = Livewire::test(BandejaCartera::class);

        expect($bandeja->viewData('facturas')->getCollection()->pluck('folio')->all())
            ->toBe(['FAC-B1', 'FAC-A2', 'FAC-A1', 'FAC-A3'])
            ->and($bandeja->set('nivel', 'N2')->viewData('facturas')->getCollection()->pluck('folio')->all())
            ->toBe(['FAC-A2']);

        // 3) Ficha de cliente (T2.4): saldo y aging coherentes con el ERP (6.6.4)
        $ficha = Livewire::test(FichaCliente::class, ['cliente' => $clienteA]);

        expect($ficha->viewData('saldoTotal'))->toBe(8500.0) // 5000 + 2000 + 1500
            ->and($ficha->viewData('nivelCliente'))->toBe('N2')
            ->and($ficha->viewData('resumenAging')['0-30']['facturas'])->toBe(2) // 10 vencidos + por vencer
            ->and($ficha->viewData('resumenAging')['31-60']['facturas'])->toBe(1);

        // 4) Exportación de la cartera filtrada (T2.7): el archivo es la vista (6.6.5)
        $tecnico = Usuario::query()->where('usuario', 'admin.tecnico')->first();
        $descarga = $this->actingAs($tecnico)->get(route('cartera.exportar', ['nivel' => 'N2']));

        $csv = $descarga->streamedContent();

        expect(str_starts_with($csv, "\xEF\xBB\xBF"))->toBeTrue()
            ->and(str_contains($csv, 'FAC-A2'))->toBeTrue()
            ->and(str_contains($csv, 'FAC-B1'))->toBeFalse()
            ->and(str_contains($csv, 'FAC-A1'))->toBeFalse();

        // 5) Afinar umbrales en configuracion y recalcular: cambia sin tocar código
        Configuracion::query()->where('clave', 'cartera.niveles.N2_dias')->update(['valor' => '5']);
        UmbralesCartera::refrescar();

        $this->artisan('cartera:recalcular-aging')->assertSuccessful();

        expect($clienteA->facturas()->where('folio', 'FAC-A1')->first()->nivel_cobranza)->toBe('N2')
            ->and(TransicionNivel::query()->where('factura_id', $clienteA->facturas()->where('folio', 'FAC-A1')->first()->id)->count())->toBe(2);
    });

    it('retira de la bandeja lo castigado sin perderlo en la ficha', function () {
        $cliente = crearClienteCartera(nombre: 'Comercializadora Bajío');
        $castigable = agregarFactura($cliente, -200, '6000.00', 'Internet', 'FAC-C1');
        agregarFactura($cliente, -20, '1000.00', null, 'FAC-C2');

        EscaladorNiveles::recalcularTodo();

        // Guard de castigo (RF-CAR-05): 200 días >= 180 configurados
        expect($castigable->fresh()->puedeCastigarse())->toBeTrue();

        $castigable->refresh();
        $castigable->cambiarEstado('castigada');

        $bandeja = Livewire::test(BandejaCartera::class)->viewData('facturas')->getCollection()->pluck('folio')->all();

        expect($bandeja)->toBe(['FAC-C2'])
            ->and(Livewire::test(FichaCliente::class, ['cliente' => $cliente])->viewData('saldoTotal'))->toBe(7000.0);
    });
});
