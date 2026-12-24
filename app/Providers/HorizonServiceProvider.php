<?php

namespace App\Providers;

use Illuminate\Support\Facades\Gate;
use Laravel\Horizon\Horizon;
use Laravel\Horizon\HorizonApplicationServiceProvider;
use SharedKernel\Enums\Rol;

class HorizonServiceProvider extends HorizonApplicationServiceProvider
{
    /**
     * Bootstrap any application services.
     */
    public function boot(): void
    {
        parent::boot();

        // T5.7 — Las notificaciones de colas caídas llegan al
        // administrador técnico (configurable en el .env productivo).
        Horizon::routeMailNotificationsTo(
            (string) env('HORIZON_NOTIFICATION_EMAIL', 'adm.tecnico@cxc.local'),
        );
    }

    /**
     * Register the Horizon gate.
     *
     * T5.7 (RNF-SEG-02): en entornos no locales solo el administrador
     * técnico accede al tablero de colas (matriz de permisos del SRS).
     */
    protected function gate(): void
    {
        Gate::define('viewHorizon', function ($user = null) {
            if ($user === null) {
                return false;
            }

            return $user->rolEnum() === Rol::AdmTecnico;
        });
    }
}
