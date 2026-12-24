<?php

declare(strict_types=1);

use Illuminate\Support\Facades\Route;
use Modules\Reportes\Http\Controllers\ExportarReporteController;
use Modules\Reportes\Livewire\PanelIndicadores;
use Modules\Reportes\Livewire\ReporteAging;
use Modules\Reportes\Livewire\TableroOperacion;

Route::middleware(['auth', 'verified'])->group(function (): void {
    // T5.1 (RF-REP-01): aging consolidado por cliente y nivel.
    Route::get('reportes/aging', ReporteAging::class)
        ->name('reportes.aging')
        ->middleware('rol:supervisor,adm_cartera,auditor');

    // T5.2 (RF-REP-02/03/06): indicadores DSO y CEI desde snapshots,
    // con serie histórica y comparativo de aging entre fechas.
    Route::get('reportes/indicadores', PanelIndicadores::class)
        ->name('reportes.indicadores')
        ->middleware('rol:supervisor,adm_cartera,auditor');

    // T5.4 (RF-REP-05): tablero de operación para supervisores y
    // administración — última carga, errores y alertas.
    Route::get('reportes/tablero', TableroOperacion::class)
        ->name('reportes.tablero')
        ->middleware('rol:supervisor,adm_cartera,adm_tecnico,auditor');

    // T5.3 (RF-REP-04): exportación de reportes a PDF y XLSX.
    Route::get('reportes/exportar', ExportarReporteController::class)
        ->name('reportes.exportar')
        ->middleware('rol:supervisor,adm_cartera,auditor');
});
