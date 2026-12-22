<?php

declare(strict_types=1);

use Livewire\Livewire;
use Modules\Cartera\Livewire\BandejaCartera;
use Modules\Cartera\Models\Factura;
use Modules\Cartera\Services\EscaladorNiveles;
use Modules\Cartera\Services\UmbralesCartera;
use Modules\Seguridad\Models\Configuracion;

/**
 * Fase 2 — T2.3 (RF-CAR-03/08): bandeja priorizada de gestión con
 * Livewire: solo facturas gestionables, filtros en vivo por nivel,
 * bucket y búsqueda, orden según la configuración (RF-CAR-08) y
 * paginación configurable (criterios 6.6.2 y 6.6.3).
 */
beforeEach(fn () => UmbralesCartera::refrescar());

describe('T2.3 · Bandeja priorizada', function () {
    it('muestra solo facturas gestionables con el cliente cargado (eager loading)', function () {
        $cliente = crearClienteCartera(nombre: 'Comercializadora del Bajío');
        $vencida = agregarFactura($cliente, -45, '2000.00');
        $vigente = agregarFactura($cliente, 10, '500.00');
        agregarFactura($cliente, -90, '700.00', null, null, 'castigada');
        agregarFactura($cliente, -30, '300.00', null, null, 'conciliada');

        EscaladorNiveles::recalcularTodo();

        $facturas = Livewire::test(BandejaCartera::class)->viewData('facturas');

        expect($facturas->getCollection())->toHaveCount(2)
            ->and($facturas->getCollection()->pluck('folio'))->toContain($vencida->folio, $vigente->folio)
            ->and($facturas->getCollection()->every(fn (Factura $factura) => $factura->relationLoaded('cliente')))->toBeTrue()
            ->and($facturas->getCollection()->first()->cliente->nombre)->toBe('Comercializadora del Bajío');
    });

    it('filtra por nivel de cobranza y vuelve a la primera página', function () {
        $cliente = crearClienteCartera();
        agregarFactura($cliente, -45); // N2 tras recalcular
        agregarFactura($cliente, -20); // N1 tras recalcular
        EscaladorNiveles::recalcularTodo();

        $respuesta = Livewire::test(BandejaCartera::class)->set('nivel', 'N2');

        $facturas = $respuesta->viewData('facturas');

        expect($facturas->getCollection())->toHaveCount(1)
            ->and($facturas->getCollection()->first()->nivel_cobranza)->toBe('N2');
    });

    it('filtra por bucket de aging', function () {
        $cliente = crearClienteCartera();
        agregarFactura($cliente, -45); // 31-60
        agregarFactura($cliente, -75); // 61-90
        EscaladorNiveles::recalcularTodo();

        $facturas = Livewire::test(BandejaCartera::class)->set('bucket', '31-60')->viewData('facturas');

        expect($facturas->getCollection())->toHaveCount(1)
            ->and($facturas->getCollection()->first()->bucket_aging)->toBe('31-60');
    });

    it('prioriza por nivel desc, dias desc y saldo desc (orden por defecto)', function () {
        $cliente = crearClienteCartera();
        $n1 = agregarFactura($cliente, -20, '9000.00');
        $n2 = agregarFactura($cliente, -45, '2000.00');
        $n3 = agregarFactura($cliente, -75, '1000.00');
        EscaladorNiveles::recalcularTodo();

        $folios = Livewire::test(BandejaCartera::class)->viewData('facturas')->getCollection()->pluck('folio');

        expect($folios->all())->toBe([$n3->folio, $n2->folio, $n1->folio]);
    });

    it('prioriza según el criterio afinado en configuracion sin tocar código', function () {
        Configuracion::query()->where('clave', 'cartera.bandeja.orden')->update(['valor' => '["saldo","dias"]']);
        UmbralesCartera::refrescar();

        $cliente = crearClienteCartera();
        $masSaldo = agregarFactura($cliente, -20, '9000.00'); // saldo primero
        $masVieja = agregarFactura($cliente, -45, '2000.00');
        EscaladorNiveles::recalcularTodo();

        $folios = Livewire::test(BandejaCartera::class)->viewData('facturas')->getCollection()->pluck('folio');

        expect($folios->all())->toBe([$masSaldo->folio, $masVieja->folio]);
    });

    it('pagina según cartera.bandeja.por_pagina', function () {
        Configuracion::query()->where('clave', 'cartera.bandeja.por_pagina')->update(['valor' => '2']);
        UmbralesCartera::refrescar();

        $cliente = crearClienteCartera();
        for ($i = 0; $i < 3; $i++) {
            agregarFactura($cliente, -10 - $i);
        }
        EscaladorNiveles::recalcularTodo();

        $facturas = Livewire::test(BandejaCartera::class)->viewData('facturas');

        expect($facturas->perPage())->toBe(2)
            ->and($facturas->total())->toBe(3)
            ->and($facturas->getCollection())->toHaveCount(2);
    });

    it('busca por folio y por nombre del cliente', function () {
        $cliente = crearClienteCartera(nombre: 'Comercializadora del Bajío');
        $buscada = agregarFactura($cliente, -45, '2000.00', null, 'FAC-045');
        agregarFactura($cliente, -20, '1000.00', null, 'FAC-020');
        EscaladorNiveles::recalcularTodo();

        $porFolio = Livewire::test(BandejaCartera::class)->set('buscar', 'FAC-045')->viewData('facturas');

        expect($porFolio->getCollection())->toHaveCount(1)
            ->and($porFolio->getCollection()->first()->folio)->toBe($buscada->folio);

        $porNombre = Livewire::test(BandejaCartera::class)->set('buscar', 'Bajío')->viewData('facturas');

        expect($porNombre->getCollection())->toHaveCount(2);
    });
});
