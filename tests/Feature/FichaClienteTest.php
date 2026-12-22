<?php

declare(strict_types=1);

use Livewire\Livewire;
use Modules\Cartera\Livewire\FichaCliente;
use Modules\Cartera\Services\UmbralesCartera;
use Modules\Seguridad\Database\Seeders\SeguridadDatabaseSeeder;
use Modules\Seguridad\Models\Usuario;

/**
 * Fase 2 — T2.4 (RF-CAR-04): ficha de cliente con los datos del
 * cliente, el aging por bucket, el desglose a nivel de servicio y el
 * detalle de facturas; saldo y aging coherentes con los datos del ERP
 * cargados (criterio 6.6.4). Desde la Fase 4 (T4.5, RF-ASI-05) el
 * acceso pasa por la CuentaPolicy: las pruebas abren la ficha como
 * supervisor (cartera completa del equipo).
 */
beforeEach(function () {
    UmbralesCartera::refrescar();
    $this->seed(SeguridadDatabaseSeeder::class);
    $this->actingAs(Usuario::query()->where('usuario', 'supervisor')->firstOrFail());
});

describe('T2.4 · Ficha de cliente', function () {
    it('muestra los datos del cliente y el saldo coherente con sus facturas (criterio 6.6.4)', function () {
        $cliente = crearClienteCartera(nombre: 'Industrias del Norte');
        agregarFactura($cliente, -45, '2000.00');
        agregarFactura($cliente, -20, '500.00');
        agregarFactura($cliente, 10, '300.00');

        $respuesta = Livewire::test(FichaCliente::class, ['cliente' => $cliente]);

        expect($respuesta->viewData('saldoTotal'))->toBe(2800.0)
            ->and($respuesta->html())->toContain('Industrias del Norte')
            ->and($respuesta->html())->toContain('2,800.00');
    });

    it('resume el aging por bucket con facturas y saldo', function () {
        $cliente = crearClienteCartera();
        agregarFactura($cliente, -20, '1000.00');
        agregarFactura($cliente, -25, '500.00');
        agregarFactura($cliente, -45, '2000.00');
        agregarFactura($cliente, 15, '300.00'); // por vencer: entra al bucket 0-30

        $resumen = Livewire::test(FichaCliente::class, ['cliente' => $cliente])->viewData('resumenAging');

        expect($resumen['0-30']['facturas'])->toBe(3)
            ->and($resumen['0-30']['saldo'])->toBe(1800.0)
            ->and($resumen['31-60']['facturas'])->toBe(1)
            ->and($resumen['31-60']['saldo'])->toBe(2000.0)
            ->and($resumen['+180']['facturas'])->toBe(0);
    });

    it('desglosa facturas y saldo a nivel de servicio (RF-CAR-04)', function () {
        $cliente = crearClienteCartera();
        agregarFactura($cliente, -20, '1000.00', 'Internet');
        agregarFactura($cliente, -45, '2000.00', 'Televisión');
        agregarFactura($cliente, 5, '300.00', 'Internet');

        $porServicio = Livewire::test(FichaCliente::class, ['cliente' => $cliente])->viewData('porServicio');

        expect($porServicio['Internet']['facturas'])->toBe(2)
            ->and($porServicio['Internet']['saldo'])->toBe(1300.0)
            ->and($porServicio['Televisión']['facturas'])->toBe(1)
            ->and($porServicio['Televisión']['saldo'])->toBe(2000.0);
    });

    it('agrupa las facturas sin servicio como «Sin servicio»', function () {
        $cliente = crearClienteCartera();
        agregarFactura($cliente, -20, '1000.00');
        agregarFactura($cliente, -45, '500.00', 'Internet');

        $porServicio = Livewire::test(FichaCliente::class, ['cliente' => $cliente])->viewData('porServicio');

        expect($porServicio['Sin servicio']['facturas'])->toBe(1)
            ->and($porServicio['Sin servicio']['saldo'])->toBe(1000.0);
    });

    it('marca el nivel del cliente con la factura más antigua', function () {
        $cliente = crearClienteCartera();
        agregarFactura($cliente, -20, '1000.00'); // N1
        agregarFactura($cliente, -45, '2000.00'); // N2
        agregarFactura($cliente, 5, '300.00'); // N0

        $nivel = Livewire::test(FichaCliente::class, ['cliente' => $cliente])->viewData('nivelCliente');

        expect($nivel)->toBe('N2');
    });

    it('lista las facturas ordenadas por vencimiento con su aging al vuelo', function () {
        $cliente = crearClienteCartera();
        $tardia = agregarFactura($cliente, -45, '2000.00', 'Internet', 'FAC-45');
        $pronta = agregarFactura($cliente, -20, '1000.00', 'Internet', 'FAC-20');

        $respuesta = Livewire::test(FichaCliente::class, ['cliente' => $cliente]);

        expect($respuesta->viewData('facturasOrdenadas')->pluck('folio')->all())->toBe([$tardia->folio, $pronta->folio])
            ->and($respuesta->html())->toContain($tardia->folio)
            ->and($respuesta->html())->toContain('31-60')
            ->and($respuesta->html())->toContain('45 vencidos');
    });

    it('refleja al vuelo los cambios del ERP aunque el recálculo diario no haya corrido', function () {
        // Criterio 6.6.4: coherencia con el ERP. El denormalizado aún
        // no existe (fecha_calculo nula), pero la ficha calcula al vuelo.
        $cliente = crearClienteCartera();
        $factura = agregarFactura($cliente, -60, '1500.00');

        expect($factura->fresh()->fecha_calculo)->toBeNull()
            ->and($factura->fresh()->nivel_cobranza)->toBe('N0');

        $respuesta = Livewire::test(FichaCliente::class, ['cliente' => $cliente]);

        expect($respuesta->viewData('nivelCliente'))->toBe('N2')
            ->and($respuesta->html())->toContain('60 vencidos');
    });
});
