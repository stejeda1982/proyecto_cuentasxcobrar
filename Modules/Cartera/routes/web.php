<?php

declare(strict_types=1);

use Illuminate\Support\Facades\Route;
use Modules\Cartera\Http\Controllers\CarteraController;
use Modules\Cartera\Http\Controllers\ExportarCarteraController;
use Modules\Cartera\Livewire\BandejaCartera;
use Modules\Cartera\Livewire\FichaCliente;
use Modules\Cartera\Livewire\PanelAsignacion;

Route::middleware(['auth', 'verified'])->group(function () {
    // T2.3 (RF-CAR-03): bandeja priorizada de gestión, en vivo.
    Route::get('cartera/bandeja', BandejaCartera::class)->name('cartera.bandeja');

    // T2.4 (RF-CAR-04): ficha de cliente con desglose por factura y servicio.
    Route::get('cartera/clientes/{cliente}', FichaCliente::class)->name('cartera.ficha');

    // T2.7 (RF-CAR-07): descarga CSV de la cartera con los filtros vigentes.
    Route::get('cartera/exportar', ExportarCarteraController::class)->name('cartera.exportar');

    // Fase 4 (T4.1-T4.4, RF-ASI-01..04): panel de asignación de cartera —
    // la administración y el supervisor distribuyen, reasignan y vigilan
    // la carga de trabajo por especialista.
    Route::get('cartera/asignacion', PanelAsignacion::class)
        ->name('cartera.asignacion')
        ->middleware('rol:supervisor,adm_cartera,adm_tecnico');

    Route::resource('carteras', CarteraController::class)->names('cartera');
});
