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

    // T1.11-T1.15: Reintento de lotes fallidos
    Route::post('integracion/cargas/{id}/reintentar', [IntegracionController::class, 'reintentarLote'])
        ->name('integracion.reintentar');

    // T1.6-T1.10: Listado y filtros de registros
    Route::get('integracion/registros', [IntegracionController::class, 'listarRegistros'])
        ->name('integracion.registros');

    // T1.12+: Estadísticas y reportes
    Route::get('integracion/estadisticas', [IntegracionController::class, 'estadisticas'])
        ->name('integracion.estadisticas');
});
