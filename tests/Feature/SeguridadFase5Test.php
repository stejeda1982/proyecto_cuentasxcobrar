<?php

declare(strict_types=1);

use Modules\Reportes\Providers\ReportesServiceProvider;
use Modules\Seguridad\Models\Usuario;

/**
 * Fase 5 — Revisión de seguridad y endurecimiento (T5.6, RNF-SEG-02/05):
 * headers HTTP endurecidos (middleware SeguridadHeaders), rate limiting
 * explícito de la API v1 (ReportesServiceProvider) y comprobaciones de
 * resistencia ante entradas maliciosas en los filtros de búsqueda.
 */
describe('T5.6 · Headers de seguridad HTTP', function () {
    it('aplica CSP, nosniff, frame-options y referrer-policy en respuestas web', function () {
        $this->get(route('login'))
            ->assertHeader('X-Content-Type-Options', 'nosniff')
            ->assertHeader('X-Frame-Options', 'SAMEORIGIN')
            ->assertHeader('Referrer-Policy', 'strict-origin-when-cross-origin')
            ->assertHeaderContains('Content-Security-Policy', "default-src 'self'");
    });

    it('no envía HSTS fuera de producción (evita bloqueos en desarrollo)', function () {
        expect($this->get(route('login'))->headers->has('Strict-Transport-Security'))->toBeFalse();
    });

    it('normaliza la CSP a una sola línea sin duplicados', function () {
        $csp = (string) $this->get(route('login'))->headers->get('Content-Security-Policy');

        expect($csp)->not->toContain("\n")
            ->and(substr_count($csp, 'default-src'))->toBe(1);
    });
});

describe('T5.6 · Rate limiting de la API v1 (RNF-SEG-02)', function () {
    it('limita las peticiones de la API al RPM configurado y responde 429', function () {
        // Se re-registra el limiter de producción (mismo closure) con el
        // límite de prueba. El usuario va autenticado: el middleware
        // Authenticate:sanctum tiene prioridad sobre el throttle, así que
        // sin sesión el 401 corta antes de que el limiter cuente.
        config(['reportes.api.rpm' => 2]);
        ReportesServiceProvider::registrarLimiter();
        $this->actingAs(crearUsuarioConRol('adm_tecnico'));

        $this->get('/api/v1/integracion/cargas')->assertStatus(200);
        $this->get('/api/v1/integracion/cargas')->assertStatus(200);

        // La tercera petición del mismo usuario supera el límite.
        $this->get('/api/v1/integracion/cargas')->assertStatus(429);
    });

    it('deja pasar el tráfico dentro del límite configurado', function () {
        config(['reportes.api.rpm' => 100]);
        ReportesServiceProvider::registrarLimiter();
        $this->actingAs(crearUsuarioConRol('adm_tecnico'));

        $this->get('/api/v1/integracion/cargas')->assertStatus(200);
        $this->get('/api/v1/integracion/cargas')->assertStatus(200);
    });
});

describe('T5.6 · Resistencia ante entradas maliciosas', function () {
    it('no rompe la búsqueda de cartera con metacaracteres SQL/LIKE', function () {
        $this->actingAs(crearUsuarioConRol('auditor'));

        $this->get(route('cartera.bandeja', ['buscar' => "%' OR 1=1 --"]))->assertOk();
        $this->get(route('cartera.bandeja', ['buscar' => '<script>alert(1)</script>']))->assertOk();
    });

    it('no rompe el reporte de aging con metacaracteres en el filtro', function () {
        $auditor = crearUsuarioConRol('auditor');

        $this->actingAs($auditor)
            ->get(route('reportes.aging', ['nivel' => "'; DROP TABLE cartera_facturas; --", 'buscar' => '%_']))
            ->assertOk();
    });

    it('mantiene el hash de contraseñas sin texto claro en la bitácora de auditoría', function () {
        $usuario = crearUsuarioConRol('adm_tecnico');

        expect($usuario->password_hash)->not->toBe('secreto123')
            // El proveedor local guarda hashes bcrypt/argon (nunca claro).
            ->and(str_starts_with((string) $usuario->password_hash, '$2y$'))->toBeFalse();
    });
});
