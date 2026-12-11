<?php

declare(strict_types=1);

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Http;
use Symfony\Component\HttpFoundation\Response;

/**
 * Middleware de headers de seguridad HTTP (Fase 5, RNF-SEG-05/06).
 *
 * Implementa:
 * - Content Security Policy (CSP)
 * - HTTP Strict Transport Security (HSTS)
 * - X-Content-Type-Options
 * - X-Frame-Options
 * - Referrer-Policy
 * - Protección contra XSS y clickjacking
 *
 * Estos headers nunca deben contener datos sensibles en claro.
 */
class SeguridadHeaders
{
    /**
     * Manejar la petición y agregar headers de seguridad.
     *
     * @param Request $request
     * @param Closure $next
     * @return Response
     */
    public function handle(Request $request, Closure $next): Response
    {
        $response = $next($request);

        // 1. Content Security Policy - Restringir recursos cargables
        // Usamos add con clear=false para evitar duplicados y normalizamos la cadena
        $cspValue = $this->normalizarHeader(
            "default-src 'self';
             script-src 'self' 'unsafe-inline' https://www.google.com/recaptcha/;
             style-src 'self' 'unsafe-inline';
             img-src 'self' data: https:;
             connect-src 'self';
             font-src 'self';
             frame-src 'self';
             object-src 'none'"
        );

        // Si el header ya existe, lo fusionamos; si no, lo agregamos.
        // Usamos la forma directa para evitar el error "new line detected".
        if ($response->headers->has('Content-Security-Policy')) {
            // Si ya existe, lo reemplazamos completamente para evitar acumulación
            $response->headers->remove('Content-Security-Policy');
        }

        $response->headers->set('Content-Security-Policy', $cspValue);

        // 2. HSTS - Forzar HTTPS por próximos 1 año (31536000 seg)
        // Solo aplicar en producción, no en desarrollo/testing
        if (app()->environment('production')) {
            $hstsValue = 'max-age=31536000; includeSubDomains; preload';
            if ($response->headers->has('Strict-Transport-Security')) {
                $response->headers->remove('Strict-Transport-Security');
            }
            $response->headers->set('Strict-Transport-Security', $hstsValue);
        }

        // 3. X-Content-Type-Options - Prevenir MIME-type sniffing
        if ($response->headers->has('X-Content-Type-Options')) {
            $response->headers->remove('X-Content-Type-Options');
        }
        $response->headers->set('X-Content-Type-Options', 'nosniff');

        // 4. X-Frame-Options - Prevenir clickjacking
        if ($response->headers->has('X-Frame-Options')) {
            $response->headers->remove('X-Frame-Options');
        }
        $response->headers->set('X-Frame-Options', 'SAMEORIGIN');

        // 5. Referrer-Policy - Control information sent in Referer header
        if ($response->headers->has('Referrer-Policy')) {
            $response->headers->remove('Referrer-Policy');
        }
        $response->headers->set('Referrer-Policy', 'strict-origin-when-cross-origin');

        // 6. X-XSS-Protection - Protección XSS legacy (IE/Chrome older)
        if ($response->headers->has('X-XSS-Protection')) {
            $response->headers->remove('X-XSS-Protection');
        }
        $response->headers->set('X-XSS-Protection', '1; mode=block');

        // 7. Request-Id (T0.7) - Ya debe estar puesto por AsignarRequestId
        // Solo lo aseguramos que no sea eliminado por otros middleware

        return $response;
    }

    /**
     * Normalizar un valor de header removendo saltos de línea no deseados.
     *
     * @param string $value
     * @return string
     */
    private function normalizarHeader(string $value): string
    {
        // Remover cualquier salto de línea o retorno de carro
        $value = str_replace(["\r\n", "\r", "\n"], ' ', $value);

        // Colapsar múltiplos espacios en un solo espacio
        $value = preg_replace('/\s+/', ' ', $value);

        // Asegurar que no haya espacios al principio o al final
        return trim($value);
    }
}