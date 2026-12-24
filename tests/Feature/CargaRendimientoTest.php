<?php

declare(strict_types=1);

use Illuminate\Support\Facades\Artisan;
use Modules\Cartera\Services\ConsultaBandeja;
use Modules\Reportes\Services\ReporteAgingConsolidado;

/**
 * Fase 5 — Pruebas de carga y escalabilidad (T5.5, RNF-PER-01/05).
 *
 * Valida en CI que las consultas críticas responden por debajo de 3 s
 * (percentil 95) al volumen de prueba y a 3× ese volumen, y que el
 * comando reportes:prueba-carga — el mismo que se ejecuta en staging
 * con el volumen real — termina con éxito. La evidencia con volumen
 * completo queda en docs/PRB_Pruebas_Carga_v1.md.
 */
describe('T5.5 · Rendimiento interactivo (RNF-PER-01)', function () {
    it('mantiene p95 < 3 s al volumen de prueba y a 3× el volumen', function () {
        // 3× el volumen de prueba: 450 clientes × 6 facturas = 2700.
        $codigo = Artisan::call('reportes:prueba-carga', [
            '--clientes' => '150',
            '--facturas-por-cliente' => '6',
            '--multiplicador' => '3',
            '--iteraciones' => '8',
            '--lote-carga' => '1000',
        ]);

        expect($codigo)->toBe(0)
            ->and(Artisan::output())->toContain('OK');
    });

    it('responde la bandeja por debajo de 3 s con la cartera sembrada', function () {
        Artisan::call('reportes:prueba-carga', [
            '--clientes' => '150',
            '--facturas-por-cliente' => '6',
            '--multiplicador' => '3',
            '--iteraciones' => '1',
            '--lote-carga' => '1000',
        ]);

        $inicio = microtime(true);
        $cartera = ConsultaBandeja::consulta()->get();
        $milisegundos = (microtime(true) - $inicio) * 1000;

        // 2700 del volumen 3× + 1000 del lote de UPSERT (folios CARGA-ERP).
        expect($cartera->count())->toBe(3700)
            ->and($milisegundos)->toBeLessThan(3000.0);
    });

    it('responde el aging consolidado por debajo de 3 s a 3× el volumen', function () {
        Artisan::call('reportes:prueba-carga', [
            '--clientes' => '150',
            '--facturas-por-cliente' => '6',
            '--multiplicador' => '3',
            '--iteraciones' => '1',
            '--lote-carga' => '1000',
        ]);

        $inicio = microtime(true);
        $aging = ReporteAgingConsolidado::generar();
        $milisegundos = (microtime(true) - $inicio) * 1000;

        expect($aging['filas'])->toHaveCount(450)
            ->and($milisegundos)->toBeLessThan(3000.0);
    });
});
