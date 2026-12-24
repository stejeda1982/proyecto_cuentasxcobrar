<?php

use App\Http\Middleware\RegistraRequestsLentos;
use App\Http\Middleware\SeguridadHeaders;
use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;
use Illuminate\Http\Request;
use Modules\Seguridad\Http\Middleware\AsignarRequestId;

return Application::configure(basePath: dirname(__DIR__))
    ->withRouting(
        web: __DIR__.'/../routes/web.php',
        commands: __DIR__.'/../routes/console.php',
        health: '/up',
    )
    ->withMiddleware(function (Middleware $middleware): void {
        // T0.7: request_id y contexto estructurado en todos los logs.
        $middleware->append(AsignarRequestId::class);

        // T5.6 (RNF-SEG-02): la API v1 se registra por módulos (sin el
        // parámetro api: de withRouting), así que el throttle del grupo
        // «api» debe habilitarse explícitamente — «api» = limiter definido
        // en ReportesServiceProvider::registrarLimiter (reportes.api.rpm).
        $middleware->throttleApi();

        // T5.1-T5.6: Headers de seguridad HTTP endurecidos.
        // Se añade después para que el request-id (T0.7) venga primero en la respuesta si aplica.
        $middleware->prepend(SeguridadHeaders::class);

        // T5.7 (observabilidad, RNF-PER-01): registra los requests que
        // superen el umbral de lentitud (reportes.umbrales.ms_lento).
        $middleware->append(RegistraRequestsLentos::class);
    })
    ->withExceptions(function (Exceptions $exceptions): void {
        $exceptions->shouldRenderJsonWhen(
            fn (Request $request) => $request->is('api/*') || $request->expectsJson(),
        );
    })->create();
