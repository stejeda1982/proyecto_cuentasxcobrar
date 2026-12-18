<?php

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

        // T5.1-T5.6: Headers de seguridad HTTP endurecidos.
        // Se añaden después para que el request-id (T0.7) venga primero en la respuesta si aplica.
        $middleware->prepend(SeguridadHeaders::class);
    })
    ->withExceptions(function (Exceptions $exceptions): void {
        $exceptions->shouldRenderJsonWhen(
            fn (Request $request) => $request->is('api/*') || $request->expectsJson(),
        );
    })->create();
