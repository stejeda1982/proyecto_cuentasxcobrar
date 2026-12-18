<?php

declare(strict_types=1);

use App\Services\KpiService;

/**
 * Fase 5 — Reportes y KPIs ejecutivos: cartera total/vencida, distribución
 * por envejecimiento y promesas por período.
 */
describe('Fase 5 · KPIs ejecutivos', function () {
    it('calcula cartera total, vencida y porcentaje', function () {
        $vigente = crearClienteCartera(10000, 'Cliente vigente');
        agregarCobranza($vigente, 5, '4000.00');
        $vencido = crearClienteCartera(10000, 'Cliente vencido');
        agregarCobranza($vencido, 20, '1000.00', diasVencimiento: -5);

        $kpis = (new KpiService)->obtenerKpisPrincipales();

        expect($kpis['kpis']['cartera_total']['monto'])->toBe(5000.0)
            ->and($kpis['kpis']['cartera_total']['clientes'])->toBe(2)
            ->and($kpis['kpis']['cartera_total']['monto_promedio_por_cliente'])->toBe(2500.0)
            ->and($kpis['kpis']['vencido']['monto'])->toBe(1000.0)
            ->and($kpis['kpis']['vencido']['porcentaje_cartera'])->toBe(20.0)
            ->and($kpis['kpis']['vencido']['clientes_afectados'])->toBe(1)
            ->and($kpis['kpis']['actividad']['cobranzas_ultimo_mes'])->toBe(2)
            ->and($kpis['kpis']['actividad']['evolucion_percent'])->toBe(100.0)
            ->and($kpis['kpis']['actividad']['es_positiva'])->toBeTrue();
    });

    it('distribuye la cartera por rango de envejecimiento', function () {
        $alDia = crearClienteCartera(10000, 'Cliente al día');
        agregarCobranza($alDia, 5, '4000.00');
        $aging = crearClienteCartera(10000, 'Cliente 61-90');
        agregarCobranza($aging, 75, '1000.00');

        $distribucion = (new KpiService)->distribucionRangosEnvejecimiento();

        expect($distribucion['0-30']['clientes'])->toBe(1)
            ->and($distribucion['0-30']['monto'])->toBe(4000.0)
            ->and($distribucion['61-90']['clientes'])->toBe(1)
            ->and($distribucion['61-90']['monto'])->toBe(1000.0)
            ->and($distribucion['0-30']['porcentaje'])->toBe(50.0)
            ->and($distribucion['61-90']['porcentaje_monto'])->toBe(20.0);
    });

    it('agrupa promesas activas por período de vencimiento', function () {
        $cliente = crearClienteCartera(10000, 'Cliente con promesas');
        agregarPromesa($cliente, 5, monto: '1000.00');   // hasta 7 días
        agregarPromesa($cliente, 20, monto: '2000.00');  // 16 a 30 días
        agregarPromesa($cliente, -10, monto: '500.00');  // ya vencida

        $reporte = (new KpiService)->reportePromesasPorPeriodo();

        expect($reporte['promesas'])->toBe(3)
            ->and($reporte['por_periodo']['hasta_7_dias'])->toBe(1)
            ->and($reporte['por_periodo']['de_16_a_30_dias'])->toBe(1)
            ->and($reporte['por_periodo']['ya_vencidas'])->toBe(1)
            ->and($reporte['urgente'])->toBe(1);
    });
});
