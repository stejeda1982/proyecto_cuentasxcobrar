<?php

declare(strict_types=1);

namespace Modules\Integracion\Providers;

use Illuminate\Console\Scheduling\Schedule;
use Modules\Integracion\Console\Commands\CargarCarteraErp;
use Modules\Integracion\Console\Commands\GenerarSnapshotCartera;
use Modules\Integracion\Contracts\ErpSourceInterface;
use Modules\Integracion\Services\ApiErpConnector;
use Modules\Integracion\Services\FuenteErpFalsa;
use Nwidart\Modules\Support\ModuleServiceProvider;

class IntegracionServiceProvider extends ModuleServiceProvider
{
    /**
     * The name of the module.
     */
    protected string $name = 'Integracion';

    /**
     * The lowercase version of the module name.
     */
    protected string $nameLower = 'integracion';

    /**
     * Command classes to register (T1.4 y T1.11).
     *
     * @var string[]
     */
    protected array $commands = [
        CargarCarteraErp::class,
        GenerarSnapshotCartera::class,
    ];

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
     * Register services: el puerto del ERP se resuelve por entorno (T1.2):
     * «demo» usa la fuente falsa determinista; «api» el conector REST con
     * OAuth2 contra el ERP real.
     */
    public function register(): void
    {
        parent::register();

        $this->app->bind(ErpSourceInterface::class, function ($app) {
            return match (config('integracion.erp.fuente', 'demo')) {
                'api' => $app->make(ApiErpConnector::class),
                'demo' => $app->make(FuenteErpFalsa::class),
                default => $app->make(FuenteErpFalsa::class),
            };
        });
    }

    /**
     * Horarios del módulo (T1.4, T1.11): la carga batch nocturna a la hora
     * configurada y el snapshot de cartera quince minutos después, ambos
     * sin solaparse entre corridas.
     */
    protected function configureSchedules(Schedule $schedule): void
    {
        $schedule
            ->command('integracion:cargar')
            ->dailyAt((string) config('integracion.carga.hora', '01:00'))
            ->withoutOverlapping()
            ->onOneServer();

        $schedule
            ->command('integracion:snapshot')
            ->dailyAt((string) config('integracion.snapshot.hora', '01:45'))
            ->withoutOverlapping()
            ->onOneServer();
    }
}
