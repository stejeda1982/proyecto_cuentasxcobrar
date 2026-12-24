<?php

declare(strict_types=1);

use Livewire\Livewire;
use Modules\Cartera\Services\EscaladorNiveles;
use Modules\Cartera\Services\UmbralesCartera;
use Modules\Integracion\Models\FalloIntegracion;
use Modules\Integracion\Models\LoteCarga;
use Modules\Reportes\Livewire\PanelIndicadores;
use Modules\Reportes\Livewire\TableroOperacion;
use Modules\Reportes\Services\CalculadorIndicadoresHistoricos;
use Modules\Reportes\Services\ExportadorReportes;
use Modules\Reportes\Services\ReporteAgingConsolidado;
use Modules\Reportes\Services\TableroOperacion as ServicioTablero;

/**
 * Fase 5 — Módulo Reportes (T5.1-T5.4, RF-REP-01..05) y exportaciones
 * (T5.3, RF-REP-04): aging consolidado, indicadores DSO/CEI desde
 * snapshots, tablero de operación y descargas PDF/XLSX.
 */
beforeEach(fn () => UmbralesCartera::refrescar());

describe('T5.1 · Aging consolidado por cliente y nivel', function () {
    it('consolida saldos por bucket con el nivel más avanzado por cliente', function () {
        $bajio = crearClienteCartera(nombre: 'Comercializadora del Bajío');
        agregarFactura($bajio, -45, '2000.00'); // 31-60, N2
        agregarFactura($bajio, -20, '1000.00'); // 1-30, N1
        agregarFactura($bajio, 10, '500.00');   // 0-30, N0
        $cimas = crearClienteCartera(nombre: 'Constructora Las Cimas');
        agregarFactura($cimas, -75, '4000.00'); // 61-90, N3

        EscaladorNiveles::recalcularTodo();

        $aging = ReporteAgingConsolidado::generar();

        expect($aging['filas'])->toHaveCount(2)
            ->and($aging['filas']->first()['nombre'])->toBe('Constructora Las Cimas')
            ->and((float) $aging['filas']->first()['total'])->toBe(4000.0)
            ->and($aging['filas']->last()['nivel'])->toBe('N2')
            // El cliente del Bajío: 3.5k en total, 2k en el tramo 31-60.
            ->and((float) $aging['filas']->last()['total'])->toBe(3500.0)
            ->and((float) $aging['filas']->last()['saldos']['31-60'])->toBe(2000.0)
            // Consolidado por nivel: N3 solo Las Cimas, N2 solo el Bajío.
            ->and($aging['por_nivel']->firstWhere('nivel', 'N2')['facturas'])->toBe(1)
            ->and((float) $aging['por_nivel']->firstWhere('nivel', 'N2')['total'])->toBe(2000.0)
            // Totales del reporte.
            ->and($aging['totales']['facturas'])->toBe(4)
            ->and((float) $aging['totales']['total'])->toBe(7500.0)
            ->and((float) $aging['totales']['61-90'])->toBe(4000.0);
    });

    it('excluye la cartera no gestionable (castigada y conciliada)', function () {
        $cliente = crearClienteCartera();
        agregarFactura($cliente, -45, '2000.00');
        agregarFactura($cliente, -90, '700.00', null, null, 'castigada');
        agregarFactura($cliente, -30, '300.00', null, null, 'conciliada');

        EscaladorNiveles::recalcularTodo();

        $aging = ReporteAgingConsolidado::generar();

        expect($aging['totales']['facturas'])->toBe(1)
            ->and((float) $aging['totales']['total'])->toBe(2000.0);
    });

    it('filtra por nivel de cobranza', function () {
        $cliente = crearClienteCartera();
        agregarFactura($cliente, -45, '2000.00'); // N2
        agregarFactura($cliente, -20, '1000.00'); // N1

        EscaladorNiveles::recalcularTodo();

        $aging = ReporteAgingConsolidado::generar('N2');

        expect($aging['filas'])->toHaveCount(1)
            ->and((float) $aging['filas']->first()['total'])->toBe(2000.0)
            ->and($aging['por_nivel'])->toHaveCount(1);
    });

    it('busca por nombre de cliente', function () {
        crearClienteCartera(nombre: 'Comercializadora del Bajío');
        $cimas = crearClienteCartera(nombre: 'Constructora Las Cimas');
        agregarFactura($cimas, -45, '3000.00');
        EscaladorNiveles::recalcularTodo();

        $aging = ReporteAgingConsolidado::generar(buscar: 'Cimas');

        expect($aging['filas'])->toHaveCount(1)
            ->and($aging['filas']->first()['nombre'])->toBe('Constructora Las Cimas');
    });
});

describe('T5.2 · Indicadores DSO y CEI desde snapshots', function () {
    it('calcula el DSO del día desde facturación y snapshot', function () {
        // Facturación de hoy: 3 facturas de 1000 → facturado 3000.
        $emitido = crearClienteCartera(nombre: 'Cliente facturado');
        agregarFactura($emitido, 30, '1000.00'); // emisión: hoy
        agregarFactura($emitido, 30, '1000.00', null, 'F-000002');
        agregarFactura($emitido, 30, '1000.00', null, 'F-000003');

        // Snapshot de hoy: cartera total 6000 → DSO = 6000×30/3000 = 60.
        $otro = crearClienteCartera(nombre: 'Cliente en cartera');
        agregarSnapshot(now(), $emitido, '3000.00');
        agregarSnapshot(now(), $otro, '3000.00');

        $serie = CalculadorIndicadoresHistoricos::serieDso();

        expect($serie)->toHaveCount(1)
            ->and((float) $serie->last()['saldo_total'])->toBe(6000.0)
            ->and((float) $serie->last()['facturado_ventana'])->toBe(3000.0)
            ->and((float) $serie->last()['dso'])->toBe(60.0)
            ->and(CalculadorIndicadoresHistoricos::dsoActual())->toBe(60.0);
    });

    it('calcula la serie mensual de CEI con apertura desde snapshots', function () {
        // Apertura: snapshot hace 40 días (siempre antes del inicio del mes).
        $cliente = crearClienteCartera();
        agregarSnapshot(now()->subDays(40), $cliente, '10000.00');

        // Cobranza de hoy (mes en curso): 2000.
        agregarCobranza($cliente, 0, '2000.00');

        $serie = CalculadorIndicadoresHistoricos::serieCei();

        $mesActual = $serie->last();
        expect($serie)->not->toBeEmpty()
            ->and($mesActual['apertura'])->toBe(10000.0)
            ->and($mesActual['cobrado'])->toBe(2000.0)
            ->and((float) $mesActual['cei'])->toBe(16.67)
            ->and(CalculadorIndicadoresHistoricos::ceiPeriodo(now()->subDays(15), now()))->toBe(16.67);
    });

    it('compara el aging de dos snapshots por tramo (RF-REP-06)', function () {
        $uno = crearClienteCartera();
        $dos = crearClienteCartera();

        // Fecha A (hace 40 días): 5000 en 31-60 y 1000 en 0-30.
        agregarSnapshot(now()->subDays(40), $uno, '5000.00', '5000.00', '31-60', 'N2');
        agregarSnapshot(now()->subDays(40), $dos, '1000.00', '0.00', '0-30', 'N0');
        // Fecha B (hoy): 3000 en 31-60 y 2000 en 61-90.
        agregarSnapshot(now(), $uno, '3000.00', '3000.00', '31-60', 'N2');
        agregarSnapshot(now(), $dos, '2000.00', '2000.00', '61-90', 'N3');

        $comparativo = CalculadorIndicadoresHistoricos::comparativoAging(
            now()->subDays(40),
            now(),
        );

        expect($comparativo)->toHaveCount(3)
            ->and((float) $comparativo->firstWhere('tramo', '31-60')['variacion'])->toBe(-2000.0)
            ->and((float) $comparativo->firstWhere('tramo', '61-90')['variacion'])->toBe(2000.0)
            ->and((float) $comparativo->firstWhere('tramo', '0-30')['variacion'])->toBe(-1000.0);
    });

    it('devuelve ceros con la base sin snapshots', function () {
        expect(CalculadorIndicadoresHistoricos::serieDso())->toBeEmpty()
            ->and(CalculadorIndicadoresHistoricos::dsoActual())->toBe(0.0)
            ->and(CalculadorIndicadoresHistoricos::ceiPeriodo(now()->subDays(15), now()))->toBe(0.0);
    });

    it('muestra la página de indicadores con serie y comparativo', function () {
        $cliente = crearClienteCartera();
        agregarSnapshot(now()->subDays(40), $cliente, '10000.00');
        agregarSnapshot(now(), $cliente, '8000.00');
        agregarCobranza($cliente, 0, '1500.00');

        $componente = Livewire::test(PanelIndicadores::class);

        $serieDso = $componente->viewData('serieDso');
        $comparativo = $componente->viewData('comparativo');

        expect($serieDso)->toBeEmpty() // sin facturación en la ventana, no aporta DSO
            ->and((float) $componente->viewData('ceiActual'))->toBe(13.04) // 100×1500/11500
            ->and($comparativo)->not->toBeNull()
            ->and((float) $comparativo->firstWhere('tramo', '0-30')['variacion'])->toBe(-2000.0);
    });
});

describe('T5.3 · Exportación de reportes a PDF y XLSX', function () {
    it('genera el XLSX del aging con hojas válidas', function () {
        $cliente = crearClienteCartera();
        agregarFactura($cliente, -45, '2000.00');
        EscaladorNiveles::recalcularTodo();

        $contenido = ExportadorReportes::xlsxAging(ReporteAgingConsolidado::generar());

        expect($contenido)->toStartWith('PK');

        $zip = new ZipArchive;
        $ruta = tempnam(sys_get_temp_dir(), 'cxc_');
        file_put_contents($ruta, $contenido);
        $abierto = $zip->open($ruta);

        expect($abierto)->toBeTrue()
            ->and($zip->numFiles)->toBeGreaterThan(0);
        $zip->close();
        unlink($ruta);
    });

    it('genera el PDF del aging con estructura válida', function () {
        $cliente = crearClienteCartera();
        agregarFactura($cliente, -45, '2000.00');
        EscaladorNiveles::recalcularTodo();

        $contenido = ExportadorReportes::pdfAging(ReporteAgingConsolidado::generar());

        expect($contenido)->toStartWith('%PDF-')
            ->and(strlen($contenido))->toBeGreaterThan(1000);
    });

    it('genera el XLSX de indicadores con las dos series', function () {
        $cliente = crearClienteCartera();
        agregarSnapshot(now()->subDays(40), $cliente, '10000.00');
        agregarCobranza($cliente, 0, '1500.00');
        agregarFactura($cliente, 30, '2000.00'); // facturado hoy
        agregarSnapshot(now(), $cliente, '8500.00');

        $serieDso = CalculadorIndicadoresHistoricos::serieDso();
        $serieCei = CalculadorIndicadoresHistoricos::serieCei();
        $contenido = ExportadorReportes::xlsxIndicadores(
            $serieDso,
            $serieCei,
            CalculadorIndicadoresHistoricos::dsoActual(),
            (float) $serieCei->last()['cei'],
        );

        expect($contenido)->toStartWith('PK')
            ->and(strlen($contenido))->toBeGreaterThan(2000);
    });

    it('genera el PDF de indicadores', function () {
        $cliente = crearClienteCartera();
        agregarSnapshot(now()->subDays(40), $cliente, '10000.00');
        agregarCobranza($cliente, 0, '1500.00');

        $contenido = ExportadorReportes::pdfIndicadores(
            CalculadorIndicadoresHistoricos::serieDso(),
            CalculadorIndicadoresHistoricos::serieCei(),
            0.0,
            13.04,
        );

        expect($contenido)->toStartWith('%PDF-');
    });

    it('descarga el aging en XLSX por la ruta (supervisor) y lo niega al especialista', function () {
        $supervisor = crearUsuarioConRol('supervisor');
        $especialista = crearUsuarioConRol('especialista');

        $this->actingAs($supervisor)
            ->get(route('reportes.exportar', ['tipo' => 'aging', 'formato' => 'xlsx']))
            ->assertOk()
            ->assertHeader('Content-Type', 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet');

        $this->actingAs($especialista)
            ->get(route('reportes.exportar', ['tipo' => 'aging', 'formato' => 'xlsx']))
            ->assertForbidden();
    });
});

describe('T5.4 · Tablero de operación', function () {
    it('resume última carga, errores y snapshot con alertas derivadas', function () {
        $cliente = crearClienteCartera();

        LoteCarga::create([
            'origen' => 'batch_nocturno',
            'fuente_erp' => 'erp-rest',
            'estado' => 'exito',
            'inicio' => now(),
            'duracion_ms' => 5000,
            'total_registros' => 100,
            'registros_procesados' => 100,
            'registros_exitosos' => 95,
            'registros_con_error' => 5,
        ]);

        $fallo = FalloIntegracion::create([
            'categoria' => 'bd',
            'codigo_error' => 'ERR-BD-001',
            'mensaje_error' => 'Conexión perdida con el ERP',
            'contexto' => [],
            'resuelto' => false,
        ]);

        // Snapshot de ayer: dispara la alerta de snapshot atrasado.
        agregarSnapshot(now()->subDay(), $cliente, '3000.00');

        $tablero = ServicioTablero::datos();

        expect($tablero['ultima_carga']['origen'])->toBe('batch_nocturno')
            ->and($tablero['ultima_carga']['estadisticas']['exitosos'])->toBe(95)
            ->and($tablero['errores']['pendientes'])->toBe(1)
            ->and($tablero['errores']['criticos'])->toBe(1)
            ->and($tablero['agenda'])->toHaveCount(3)
            ->and($tablero['agenda'][0]['hora'])->toBe('01:00')
            ->and($tablero['agenda'][1]['hora'])->toBe('01:45')
            ->and($tablero['agenda'][2]['hora'])->toBe('02:00')
            // Alertas: crítico sin resolver (alta) + snapshot atrasado (media).
            ->and($tablero['alertas']->where('severidad', 'alta')->count())->toBe(1)
            ->and($tablero['alertas']->where('severidad', 'media')->count())->toBe(1);

        // Al resolver el fallo: pendientes 0 y resueltos en 7 días 1.
        $fallo->marcarResuelto();

        $tablero = ServicioTablero::datos();

        expect($tablero['errores']['pendientes'])->toBe(0)
            ->and($tablero['errores']['resueltos_7d'])->toBe(1)
            ->and($tablero['alertas']->where('severidad', 'alta')->count())->toBe(0);
    });

    it('alerta cuando la última carga terminó en error', function () {
        LoteCarga::create([
            'origen' => 'batch_nocturno',
            'estado' => 'error',
            'inicio' => now(),
            'total_registros' => 10,
        ]);

        $tablero = ServicioTablero::datos();

        expect($tablero['alertas']->contains(
            fn (array $alerta): bool => $alerta['severidad'] === 'alta'
                && str_contains($alerta['mensaje'], 'terminó en error'),
        ))->toBeTrue();
    });

    it('muestra la página del tablero (adm técnico) y la niega al especialista', function () {
        $tecnico = crearUsuarioConRol('adm_tecnico');
        $especialista = crearUsuarioConRol('especialista');

        $this->actingAs($tecnico)
            ->get(route('reportes.tablero'))
            ->assertOk();

        $this->actingAs($especialista)
            ->get(route('reportes.tablero'))
            ->assertForbidden();
    });

    it('renderiza el componente del tablero con la estructura completa', function () {
        $componente = Livewire::test(TableroOperacion::class);

        $tablero = $componente->viewData('tablero');

        expect($tablero)->toHaveKeys(['ultima_carga', 'errores', 'snapshot', 'agenda', 'alertas'])
            ->and($tablero['ultima_carga'])->toBeNull();
    });
});

describe('T5.1-T5.4 · Acceso al módulo Reportes', function () {
    it('permite al auditor consultar aging e indicadores (solo lectura)', function () {
        $this->actingAs(crearUsuarioConRol('auditor'));

        $this->get(route('reportes.aging'))->assertOk();
        $this->get(route('reportes.indicadores'))->assertOk();
    });

    it('niega el consolidado de aging al especialista (RF-ASI-05)', function () {
        $this->actingAs(crearUsuarioConRol('especialista'));

        $this->get(route('reportes.aging'))->assertForbidden();
        $this->get(route('reportes.indicadores'))->assertForbidden();
    });
});
