<?php

declare(strict_types=1);

use Modules\Cartera\Services\CalculadorAgingFacturas;
use Modules\Cartera\Services\UmbralesCartera;
use Modules\Seguridad\Models\Configuracion;

/**
 * Fase 2 — T2.1 (RF-CAR-01): modelo de aging POR FACTURA con buckets
 * 0-30/31-60/61-90/91-180/+180 y umbrales externalizados en la tabla
 * `configuracion` (§6.4 del PLN).
 */
beforeEach(fn () => UmbralesCartera::refrescar());

describe('T2.1 · Aging por factura', function () {
    it('clasifica en 31-60 y N2 una factura vencida hace 45 días (criterio 6.6.1)', function () {
        $cliente = crearClienteCartera();
        $factura = agregarFactura($cliente, -45, '2000.00');

        $clasificacion = CalculadorAgingFacturas::clasificar($factura);

        expect($clasificacion['dias_vencidos'])->toBe(45)
            ->and($clasificacion['bucket'])->toBe('31-60')
            ->and($clasificacion['nivel'])->toBe('N2')
            ->and($factura->bucketAging())->toBe('31-60');
    });

    it('deja en N0 las facturas vigentes o por vencer', function () {
        $cliente = crearClienteCartera();
        $porVencer = agregarFactura($cliente, 10);
        $venceHoy = agregarFactura($cliente, 0);

        $porVencerClasificado = CalculadorAgingFacturas::clasificar($porVencer);
        $venceHoyClasificado = CalculadorAgingFacturas::clasificar($venceHoy);

        expect($porVencerClasificado['dias_vencidos'])->toBe(-10)
            ->and($porVencerClasificado['bucket'])->toBe('0-30')
            ->and($porVencerClasificado['nivel'])->toBe('N0')
            ->and($venceHoyClasificado['dias_vencidos'])->toBe(0);
    });

    it('reparte los cinco buckets del PLN según los días de vencida', function () {
        $cliente = crearClienteCartera();

        $casos = [
            [-25, '0-30', 'N1'],
            [-45, '31-60', 'N2'],
            [-75, '61-90', 'N3'],
            [-150, '91-180', 'N3'],
            [-200, '+180', 'N4'],
        ];

        foreach ($casos as [$diasRelativos, $bucket, $nivel]) {
            $factura = agregarFactura($cliente, $diasRelativos);

            expect($factura->bucketAging())->toBe($bucket)
                ->and(CalculadorAgingFacturas::nivelCobranza($factura->diasVencidosCalculados()))->toBe($nivel);
        }
    });

    it('resume facturas y saldo por bucket para ficha y reportes', function () {
        $cliente = crearClienteCartera();
        agregarFactura($cliente, -20, '1000.00');
        agregarFactura($cliente, -25, '500.00');
        agregarFactura($cliente, -45, '2000.00');
        agregarFactura($cliente, -150, '300.00');

        $resumen = CalculadorAgingFacturas::resumen($cliente->facturas);

        expect($resumen['0-30']['facturas'])->toBe(2)
            ->and($resumen['0-30']['saldo'])->toBe(1500.0)
            ->and($resumen['31-60']['saldo'])->toBe(2000.0)
            ->and($resumen['91-180']['facturas'])->toBe(1)
            ->and($resumen['91-180']['saldo'])->toBe(300.0)
            ->and($resumen['+180']['facturas'])->toBe(0);
    });
});

describe('T2.1 · Umbrales externalizados en configuracion (§6.4)', function () {
    it('recalcula los buckets cuando la administración afina los umbrales', function () {
        Configuracion::query()->where('clave', 'cartera.aging.limite_b1')->update(['valor' => '10']);
        Configuracion::query()->where('clave', 'cartera.aging.limite_b2')->update(['valor' => '25']);
        UmbralesCartera::refrescar();

        $etiquetas = CalculadorAgingFacturas::etiquetasBuckets();

        expect($etiquetas)->toBe(['0-10', '11-25', '26-90', '91-180', '+180'])
            ->and(CalculadorAgingFacturas::bucket(10))->toBe('0-10')
            ->and(CalculadorAgingFacturas::bucket(11))->toBe('11-25')
            ->and(CalculadorAgingFacturas::bucket(25))->toBe('11-25')
            ->and(CalculadorAgingFacturas::bucket(26))->toBe('26-90')
            ->and(CalculadorAgingFacturas::bucket(200))->toBe('+180');
    });

    it('expone los umbrales vigentes sembrados por la migración', function () {
        $todos = UmbralesCartera::todos();

        expect($todos['cartera.aging.limite_b4'])->toBe(180)
            ->and($todos['cartera.niveles.N4_dias'])->toBe(181)
            ->and($todos['cartera.estados.dias_castigo'])->toBe(180)
            ->and(UmbralesCartera::ordenBandeja())->toBe(['nivel', 'dias', 'saldo']);
    });
});
