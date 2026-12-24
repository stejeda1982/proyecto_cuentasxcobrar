<?php

declare(strict_types=1);

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;
use Symfony\Component\HttpFoundation\Response;

/**
 * Observabilidad (Fase 5, T5.7, RNF-PER-01): registra en el log
 * estructurado todo request cuya duración supere el umbral
 * configurado (reportes.umbrales.ms_lento, 3000 ms por defecto).
 *
 * Complementa el request-id de T0.7: la entrada de log lleva el
 * identificador de ruta, el método y la duración en milisegundos, de
 * modo que en operación se pueda correlacionar latencia con carga
 * (el tablero y las pruebas de carga usan el mismo umbral de 3 s).
 */
class RegistraRequestsLentos
{
    public function handle(Request $request, Closure $next): Response
    {
        $inicio = microtime(true);

        $respuesta = $next($request);

        $milisegundos = (microtime(true) - $inicio) * 1000;
        $umbral = (float) config('reportes.umbrales.ms_lento', 3000);

        if ($milisegundos >= $umbral) {
            Log::warning('request_lento', [
                'metodo' => $request->method(),
                'ruta' => $request->route()?->getName() ?? $request->path(),
                'duracion_ms' => round($milisegundos),
                'umbral_ms' => round($umbral),
                'codigo' => $respuesta->getStatusCode(),
            ]);
        }

        return $respuesta;
    }
}
