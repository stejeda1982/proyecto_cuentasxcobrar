<?php

namespace Modules\Integracion\Providers;

use Illuminate\Foundation\Support\Providers\EventServiceProvider as ServiceProvider;
use Modules\Integracion\Events\CargaCompletada;
use Modules\Integracion\Listeners\NotificarFalloCarga;

class EventServiceProvider extends ServiceProvider
{
    /**
     * The event handler mappings for the application.
     *
     * @var array<string, array<int, string>>
     */
    protected $listen = [
        // T1.8: alertas de falla de carga a los administradores técnicos
        CargaCompletada::class => [
            NotificarFalloCarga::class,
        ],
    ];

    /**
     * Indicates if events should be discovered.
     *
     * @var bool
     */
    protected static $shouldDiscoverEvents = true;

    /**
     * Configure the proper event listeners for email verification.
     */
    protected function configureEmailVerification(): void {}
}
