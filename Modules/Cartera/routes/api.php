<?php

use Illuminate\Support\Facades\Route;
use Modules\Cartera\Http\Controllers\AsignacionController;
use Modules\Cartera\Http\Controllers\CarteraController;
use Modules\Cartera\Http\Controllers\CobranzaController;

/*
|--------------------------------------------------------------------------
| Rutas API v1 - Módulo Cartera
| T2.1-T2.8: Gestión de cartera, aging, vencimientos y promesas
| T3.1-T3.5: Cobranza y acciones de seguimiento
| T4.1-T4.4: Asignación y balance de carga
|--------------------------------------------------------------------------
*/

Route::middleware(['auth:sanctum'])->prefix('v1')->group(function () {
    // T2.1-T2.8: Listado y ficha de clientes
    Route::get('cartera/clientes', [CarteraController::class, 'listarClientes'])
        ->name('cartera.listar');

    Route::get('cartera/clientes/{id}', [CarteraController::class, 'fichaCliente'])
        ->name('cartera.ficha');

    // T2.4-T2.6: Envejecimiento y reportes
    Route::get('cartera/aging/resumen', [CarteraController::class, 'resumenEnvejecimiento'])
        ->name('cartera.aging.resumen');

    Route::get('cartera/aging/dashboard', [CarteraController::class, 'dashboardVencimientos'])
        ->name('cartera.aging.dashboard');

    // T2.7-T2.8: Promesas de pago
    Route::get('cartera/promesas/activas', [CarteraController::class, 'promesasActivas'])
        ->name('cartera.promesas.activas');

    // === NUEVO: T3.1-T3.5: Cobranza y Acciones ===

    // Acciones de cobranza por cliente
    Route::get('cobranza/acciones-cliente/{id}', [CobranzaController::class, 'accionesCliente'])
        ->name('cobranza.acciones.cliente');

    // Registrar nueva acción de cobranza
    Route::post('cobranza/registrar', [CobranzaController::class, 'registrar'])
        ->name('cobranza.registrar');

    // Actualizar estado de acción de cobranza
    Route::post('cobranza/{id}/actualizar', [CobranzaController::class, 'actualizar'])
        ->name('cobranza.actualizar');

    // Dashboard de actividades de cobranza
    Route::get('cobranza/dashboard', [CobranzaController::class, 'dashboard'])
        ->name('cobranza.dashboard');

    // Promesas vencidas o próximas
    Route::get('cobranza/promesas-vencidas', [CobranzaController::class, 'promesasVencidas'])
        ->name('cobranza.promesas.vencidas');

    // === NUEVO: T4.1-T4.4: Asignación y Balance ===

    // Distribuir cartera equitativa
    Route::get('asignacion/distribuir', [AsignacionController::class, 'distribuir'])
        ->name('asignacion.distribuir');

    // Solicitar reasignación de cartera
    Route::post('asignacion/solicitar-reasignacion', [AsignacionController::class, 'solicitarReasignacion'])
        ->name('asignacion.solicitar_reasignacion');

    // Reporte de distribución actual
    Route::get('asignacion/reporte-distribucion', [AsignacionController::class, 'reporteDistribucion'])
        ->name('asignacion.reporte.distribucion');

    // Mi cartera actual (ejecutivo)
    Route::get('asignacion/mi-cartera', [AsignacionController::class, 'miCartera'])
        ->name('asignacion.mi_cartera');
});
