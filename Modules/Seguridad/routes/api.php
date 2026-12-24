<?php

use Illuminate\Support\Facades\Route;

/*
|--------------------------------------------------------------------------
| Rutas API v1 - Módulo Seguridad
|--------------------------------------------------------------------------
| No expone endpoints de API propios: la autenticación es web (LOG-01)
| y la administración de usuarios es una pantalla web protegida por
| rol (ADM-02, /admin/usuarios). El grupo se conserva para mantener la
| estructura del módulo; el recurso de andamio «seguridads» (que
| referenciaba un controlador inexistente y rompía route:list) se
| retiró en la revisión de seguridad de la Fase 5 (T5.6).
|--------------------------------------------------------------------------
*/

Route::middleware(['auth:sanctum'])->prefix('v1')->group(function (): void {
    // Reservado para futuras necesidades de sesión programática.
});
