<?php

declare(strict_types=1);

use Modules\Cartera\Services\CalculadorAging;
use Modules\Cartera\Services\MotorVencimientos;

/**
 * Fase 2 — Cartera y envejecimiento (T2.1-T2.8) y detección de
 * vencimientos (preparatoria de la Fase 3).
 */
describe('T2.4-T2.6 · Envejecimiento y riesgo', function () {
    it('clasifica en 61-90 con riesgo alto una cartera de 75 días', function () {
        $cliente = crearClienteCartera(10000);
        agregarCobranza($cliente, 75, '5000.00');

        $rango = CalculadorAging::calcularRango($cliente);

        expect($rango['dias'])->toBe(75.0)
            ->and($rango['categoria'])->toBe('61-90')
            ->and($rango['riesgo'])->toBe('alto');
    });

    it('clasifica riesgo bajo un cliente al día', function () {
        $cliente = crearClienteCartera(10000);
        agregarCobranza($cliente, 5, '1000.00', estado: 'pagado');

        $rango = CalculadorAging::calcularRango($cliente);

        expect($rango['categoria'])->toBe('0-30')
            ->and($rango['riesgo'])->toBe('bajo');
    });

    it('clasifica crítico una cartera de más de 90 días', function () {
        $cliente = crearClienteCartera(10000);
        agregarCobranza($cliente, 100, '5000.00', diasVencimiento: -40);

        $rango = CalculadorAging::calcularRango($cliente);

        expect($rango['categoria'])->toBe('90+')
            ->and($rango['riesgo'])->toBe('critico');
    });

    it('eleva a riesgo alto por vencidos aunque el aging sea reciente', function () {
        $cliente = crearClienteCartera(10000);
        agregarCobranza($cliente, 20, '2000.00', diasVencimiento: -5);

        $rango = CalculadorAging::calcularRango($cliente);

        expect($cliente->tieneVencidos())->toBeTrue()
            ->and($rango['riesgo'])->toBe('alto');
    });

    it('resume cartera por rango con montos y días promedio', function () {
        $a = crearClienteCartera(10000, 'Cliente A');
        agregarCobranza($a, 75, '5000.00');
        $b = crearClienteCartera(10000, 'Cliente B');
        agregarCobranza($b, 5, '1000.00', estado: 'pagado');

        $resumen = CalculadorAging::resumenPorRango(collect([$a, $b]));

        expect($resumen['61-90']['clientes'])->toBe(1)
            ->and($resumen['61-90']['monto'])->toBe(5000.0)
            ->and($resumen['61-90']['dias_promedio'])->toBe(75.0)
            ->and($resumen['0-30']['clientes'])->toBe(1)
            ->and($resumen['0-30']['monto'])->toBe(0.0);
    });

    it('genera reporte de riesgo ejecutivo con distribución', function () {
        $a = crearClienteCartera(10000, 'Cliente A');
        agregarCobranza($a, 75, '5000.00');
        $b = crearClienteCartera(10000, 'Cliente B');
        agregarCobranza($b, 5, '1000.00', estado: 'pagado');

        $reporte = CalculadorAging::reporteRiesgoEjecutivo(collect([$a, $b]));

        expect($reporte['total_clientes'])->toBe(2)
            ->and($reporte['distribucion_riesgo']['alto'])->toBe(1)
            ->and($reporte['distribucion_riesgo']['bajo'])->toBe(1)
            ->and($reporte['total_monto_pendiente'])->toBe(5000.0)
            ->and($reporte['porcentaje_alto'])->toBe(50.0);
    });
});

describe('T2.7-T2.8 · Promesas de pago', function () {
    it('calcula días para cumplir con signo (positivo falta, negativo atraso)', function () {
        $cliente = crearClienteCartera();

        expect(agregarPromesa($cliente, 5)->diasParaCumplir())->toBe(5)
            ->and(agregarPromesa($cliente, -3)->diasParaCumplir())->toBe(-3)
            ->and(agregarPromesa($cliente, -3)->estaVencida())->toBeTrue()
            ->and(agregarPromesa($cliente, 5)->estaVencida())->toBeFalse();
    });
});

describe('T3 · Detección de vencimientos', function () {
    it('marca para recordatorio carteras 61-90, 90+ o con vencidos', function () {
        $en61a90 = crearClienteCartera(10000, '61-90');
        agregarCobranza($en61a90, 75, '5000.00');
        $alDia = crearClienteCartera(10000, 'Al día');
        agregarCobranza($alDia, 5, '1000.00', estado: 'pagado');
        $conVencidos = crearClienteCartera(10000, 'Con vencidos');
        agregarCobranza($conVencidos, 20, '2000.00', diasVencimiento: -5);

        $recordatorio = MotorVencimientos::clientesConRecordatorio(collect([$en61a90, $alDia, $conVencidos]));

        expect($recordatorio)->toHaveCount(2)
            ->and($recordatorio->contains(fn ($c) => $c->is($en61a90)))->toBeTrue()
            ->and($recordatorio->contains(fn ($c) => $c->is($conVencidos)))->toBeTrue();
    });

    it('detecta promesas próximas a incumplir (3 días o menos)', function () {
        $proxima = crearClienteCartera(10000, 'Promesa próxima');
        agregarPromesa($proxima, 2);
        $lejana = crearClienteCartera(10000, 'Promesa lejana');
        agregarPromesa($lejana, 10);

        $resultantes = MotorVencimientos::clientesPromesasProximas(collect([$proxima, $lejana]));

        expect($resultantes)->toHaveCount(1)
            ->and($resultantes->first()->is($proxima))->toBeTrue();
    });

    it('escala a supervisor carteras 90+, sobre-límite o promesas incumplidas', function () {
        $noventa = crearClienteCartera(10000, '90+');
        agregarCobranza($noventa, 100, '5000.00', diasVencimiento: -40);
        $incumplida = crearClienteCartera(10000, 'Promesa incumplida');
        agregarPromesa($incumplida, -10, estado: 'incumplida');
        $sano = crearClienteCartera(10000, 'Sano');
        agregarCobranza($sano, 5, '1000.00', estado: 'pagado');

        $escalados = MotorVencimientos::clientesEscalacion(collect([$noventa, $incumplida, $sano]));

        expect($escalados)->toHaveCount(2)
            ->and($escalados->contains(fn ($c) => $c->is($noventa)))->toBeTrue()
            ->and($escalados->contains(fn ($c) => $c->is($incumplida)))->toBeTrue();
    });

    it('sugiere acciones según el rango de envejecimiento', function () {
        $en61a90 = crearClienteCartera(10000, '61-90');
        agregarCobranza($en61a90, 75, '5000.00');

        $acciones = MotorVencimientos::accionesSugeridas($en61a90);

        expect($acciones)->toHaveCount(2)
            ->and(collect($acciones)->pluck('tipo')->all())->toBe(['llamada_fuerte', 'propuesta_plan_pagos'])
            ->and(collect($acciones)->pluck('prioridad')->unique()->all())->toBe(['alta']);
    });
});

describe('Cobranza · Estado de envejecimiento por movimiento', function () {
    it('distingue vigente, vencido, muy vencido, crítico y pagado', function () {
        $cliente = crearClienteCartera();

        expect(agregarCobranza($cliente, 5, '1000.00', diasVencimiento: 10)->getEstadoEnvejecimiento())->toBe('vigente')
            ->and(agregarCobranza($cliente, 5, '1000.00', diasVencimiento: -10)->getEstadoEnvejecimiento())->toBe('vencido')
            ->and(agregarCobranza($cliente, 5, '1000.00', diasVencimiento: -45)->getEstadoEnvejecimiento())->toBe('muy_vencido')
            ->and(agregarCobranza($cliente, 5, '1000.00', diasVencimiento: -100)->getEstadoEnvejecimiento())->toBe('critico')
            ->and(agregarCobranza($cliente, 5, '1000.00', estado: 'pagado', diasVencimiento: -100)->getEstadoEnvejecimiento())->toBe('pagado')
            ->and(agregarCobranza($cliente, 5, '1000.00', estado: 'pagado')->saldoPendiente())->toBe(0.0);
    });
});
