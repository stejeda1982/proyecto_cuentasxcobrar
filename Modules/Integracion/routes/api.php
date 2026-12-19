<?php

use Illuminate\Support\Facades\Route;
use Modules\Integracion\Http\Controllers\IntegracionController;

/*
|--------------------------------------------------------------------------
| Rutas API v1 - Módulo Integración
| T1.1-T1.15: Conector ERP, carga batch idempotente, bitácora y cola de errores
|--------------------------------------------------------------------------
*/

Route::middleware(['auth:sanctum'])->prefix('v1')->group(function () {
    // T1.1-T1.5: Iniciar y monitorear cargas
    Route::post('integracion/cargas', [IntegracionController::class, 'iniciarCarga'])
        ->name('integracion.cargar');

    Route::get('integracion/cargas', [IntegracionController::class, 'listarCargas'])
        ->name('integracion.listar');

    Route::get('integracion/cargas/{id}', [IntegracionController::class, 'estadoLote'])
        ->name('integracion.estado');

    // T1.10 / RF-INT-08: Reintento de lotes fallidos y reproceso por rango
    Route::post('integracion/cargas/{id}/reintentar', [IntegracionController::class, 'reintentarLote'])
        ->name('integracion.reintentar');

    Route::post('integracion/reproceso', [IntegracionController::class, 'reprocesar'])
        ->name('integracion.reproceso');

    // T1.9 / RF-INT-07: Consulta dirigida durante el día
    Route::post('integracion/consulta-dirigida', [IntegracionController::class, 'consultaDirigida'])
        ->name('integracion.consulta_dirigida');

    // T1.6: Cola de errores (resuelto/reabierto)
    Route::get('integracion/fallos', [IntegracionController::class, 'listarFallos'])
        ->name('integracion.fallos');

    Route::patch('integracion/fallos/{id}/resolver', [IntegracionController::class, 'resolverFallo'])
        ->name('integracion.fallos.resolver');

    // T1.13: Mapeo de campos ERP administrable
    Route::get('integracion/mapeos', [IntegracionController::class, 'listarMapeos'])
        ->name('integracion.mapeos.index');

    Route::post('integracion/mapeos', [IntegracionController::class, 'guardarMapeo'])
        ->name('integracion.mapeos.store');

    Route::put('integracion/mapeos/{id}', [IntegracionController::class, 'actualizarMapeo'])
        ->name('integracion.mapeos.update');

    Route::delete('integracion/mapeos/{id}', [IntegracionController::class, 'eliminarMapeo'])
        ->name('integracion.mapeos.destroy');

    // T1.6-T1.10: Listado y filtros de registros
    Route::get('integracion/registros', [IntegracionController::class, 'listarRegistros'])
        ->name('integracion.registros');

    // T1.12+: Estadísticas y reportes
    Route::get('integracion/estadisticas', [IntegracionController::class, 'estadisticas'])
        ->name('integracion.estadisticas');
});
