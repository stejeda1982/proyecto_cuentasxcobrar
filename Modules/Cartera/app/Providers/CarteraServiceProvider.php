<?php

declare(strict_types=1);

namespace Modules\Cartera\Providers;

use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Support\Facades\Gate;
use Modules\Cartera\Console\Commands\RecalcularAgingCartera;
use Modules\Cartera\Models\Cliente;
use Modules\Cartera\Models\Conciliacion;
use Modules\Cartera\Policies\ConciliacionPolicy;
use Modules\Cartera\Policies\CuentaPolicy;
use Nwidart\Modules\Support\ModuleServiceProvider;

class CarteraServiceProvider extends ModuleServiceProvider
{
    /**
     * The name of the module.
     */
    protected string $name = 'Cartera';

    /**
     * The lowercase version of the module name.
     */
    protected string $nameLower = 'cartera';

    /**
     * Command classes to register (T2.2).
     *
     * @var string[]
     */
    protected array $commands = [
        RecalcularAgingCartera::class,
    ];

    /**
     * Bootstrap del módulo (T3.5, T4.5): la Policy de aprobación de
     * conciliaciones queda registrada para el modelo — solo el
     * supervisor cierra/aprueba (RF-COB-06) — y la CuentaPolicy aísla
     * cada especialista en sus cuentas asignadas (RF-ASI-05).
     */
    public function boot(): void
    {
        parent::boot();

        Gate::policy(Conciliacion::class, ConciliacionPolicy::class);
        Gate::policy(Cliente::class, CuentaPolicy::class);
    }

    /**
     * Provider classes to register.
     *
     * @var string[]
     */
    protected array $providers = [
        EventServiceProvider::class,
        RouteServiceProvider::class,
    ];

    /**
     * Horario del módulo (T2.2): el recálculo diario del aging y la
     * escalada de niveles corren después de la carga batch (01:00) y
     * del snapshot (01:45) de la Fase 1; la hora es configurable con
     * cartera.aging.hora y no se solapa entre corridas.
     */
    protected function configureSchedules(Schedule $schedule): void
    {
        $schedule
            ->command('cartera:recalcular-aging')
            ->dailyAt((string) config('cartera.aging.hora', '02:00'))
            ->withoutOverlapping()
            ->onOneServer();
    }
}
