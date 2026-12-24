<?php

use App\Services\KpiService;
use Illuminate\Support\Facades\Route;
use Modules\Seguridad\Http\Controllers\LoginController;
use Modules\Seguridad\Http\Controllers\PanelController;

/*
|--------------------------------------------------------------------------
| Web Routes - Point of Entry y Autenticación
|--------------------------------------------------------------------------
| En esta aplicación monolitax, la entrada por defecto es:
| - Si NO está logueado: redirigir a /login
| - Si SÍ está logueado: redirigir a /panel
|--------------------------------------------------------------------------
*/

// Punto de entrada raíz: verificar autenticación
Route::get('/', function () {
    // Si ya está autenticado, ir al panel
    if (auth()->check()) {
        return redirect()->route('panel');
    }

    // Si no está autenticado, ir al login
    return redirect()->route('login');
})->name('home');

// Rutas de login (públicas)
Route::middleware('guest')->group(function () {
    Route::get('/login', [LoginController::class, 'show'])->name('login');
    Route::post('/login', [LoginController::class, 'login'])->name('login.attempt');
});

// Rutas protegidas por auth
Route::middleware('auth')->group(function () {

    // DAS-01 · Panel de operación (por defecto tras login)
    Route::get('/panel', [PanelController::class, 'index'])->name('panel');

    // Ruta de ejemplo de la Fase 0 para validar el middleware de roles (T0.4):
    // solo administradores técnicos gestionan usuarios.
    Route::middleware(['auth', 'rol:adm_tecnico'])
        ->get('/admin/usuarios', fn () => 'OK: gestión de usuarios (ADM-02)')
        ->name('admin.usuarios');

    // === RUTAS FASE 1: Integración ERP ===
    Route::get('/integracion', function () {
        return view('reportes.dashboard-integracion');
    })->name('integracion.dashboard');

    // === RUTAS FASE 2: Cartera y Envejecimiento ===
    Route::get('/cartera', function () {
        $kpi = new KpiService;

        return view('reportes.dashboard-executivo', [
            'kpis' => $kpi->obtenerKpisPrincipales(),
            'distribucion_rangos' => $kpi->distribucionRangosEnvejecimiento(),
            'reporte_rendimiento' => $kpi->reporteRendimientoEjecutivo(),
            'promesas_periodo' => $kpi->reportePromesasPorPeriodo(),
        ]);
    })->name('cartera.dashboard');

    // === RUTAS FASE 3: Cobranza ===
    Route::get('/cobranza', function () {
        return view('reportes.dashboard-cobranza');
    })->name('cobranza.dashboard');

    // === RUTAS FASE 4: Asignación ===
    Route::get('/asignacion', function () {
        return view('reportes.dashboard-asignacion');
    })->name('asignacion.dashboard');

    // === RUTAS FASE 5: Reportes y KPIs Ejecutivos ===
    Route::get('/kpis', function () {
        $kpi = new KpiService;
        $kpis = $kpi->obtenerKpisPrincipales();

        return view('reportes.kpi-dashboard', [
            'kpis' => $kpis,
            'distribucion_rangos' => $kpi->distribucionRangosEnvejecimiento(),
            'reporte_rendimiento' => $kpi->reporteRendimientoEjecutivo(),
            'promesas_periodo' => $kpi->reportePromesasPorPeriodo(),
            // El color de la tarjeta «Evolución Cobranzas» se resuelve en el
            // servidor; la cifra se refresca en vivo por JS.
            'evolucion' => $kpis['kpis']['actividad']['evolucion_percent'],
        ]);
    })->name('kpis.dashboard');
});

// Ruteo de logout
Route::post('/logout', [LoginController::class, 'logout'])->name('logout');
