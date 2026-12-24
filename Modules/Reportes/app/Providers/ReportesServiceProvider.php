<?php

declare(strict_types=1);

namespace Modules\Reportes\Providers;

use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\RateLimiter;
use Modules\Reportes\Console\Commands\PruebaCargaReportes;
use Nwidart\Modules\Support\ModuleServiceProvider;

class ReportesServiceProvider extends ModuleServiceProvider
{
    /**
     * The name of the module.
     */
    protected string $name = 'Reportes';

    /**
     * The lowercase version of the module name.
     */
    protected string $nameLower = 'reportes';

    /**
     * Command classes to register (T5.5): prueba de carga y de
     * escalabilidad ejecutable en staging/producción.
     *
     * @var string[]
     */
    protected array $commands = [
        PruebaCargaReportes::class,
    ];

    /**
     * Bootstrap del módulo.
     *
     * T5.6/T5.7 (RNF-SEG-02, endurecimiento): el rate limiter de la API
     * v1 queda definido de forma explícita y configurable — ver
     * registrarLimiter().
     */
    public function boot(): void
    {
        parent::boot();

        self::registrarLimiter();
    }

    /**
     * Rate limiter de la API v1 (T5.6/T5.7, RNF-SEG-02): 240 peticiones
     * por minuto por usuario (o por IP sin autenticar), configurable con
     * reportes.api.rpm. Método público estático para poder
     * re-registrarse en pruebas con límites de prueba.
     */
    public static function registrarLimiter(): void
    {
        RateLimiter::for('api', function (Request $request) {
            $limite = (int) config('reportes.api.rpm', 240);

            return Limit::perMinute($limite)->by(
                $request->user()?->getAuthIdentifier() ?: $request->ip(),
            );
        });
    }

    /**
     * Provider classes to register.
     *
     * @var string[]
     */
    protected array $providers = [
        RouteServiceProvider::class,
    ];
}
