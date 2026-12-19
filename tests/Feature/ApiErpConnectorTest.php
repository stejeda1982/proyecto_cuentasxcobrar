<?php

declare(strict_types=1);

use Illuminate\Support\Facades\Http;
use Modules\Integracion\Services\ApiErpConnector;

/**
 * Fase 1 — T1.2: conector REST del ERP con OAuth2 (client_credentials),
 * reintentos transitorios y paginación, verificado contra un HTTP falso.
 */
beforeEach(function () {
    config([
        'integracion.erp.fuente' => 'api',
        'integracion.erp.base_url' => 'http://erp.test/api/v1',
        'integracion.erp.token_url' => 'http://erp.test/oauth/token',
        'integracion.erp.client_id' => 'cxc-client',
        'integracion.erp.client_secret' => 'secreto',
        'integracion.erp.reintentos' => 1,
        'integracion.erp.espera_reintento_ms' => 0,
    ]);
});

describe('T1.2 · Autenticación OAuth2', function () {
    it('obtiene el token client_credentials y lo envía como Bearer', function () {
        Http::fake([
            'http://erp.test/oauth/token' => Http::response(['access_token' => 'tok-123', 'expires_in' => 1800], 200),
            'http://erp.test/api/v1/clientes*' => Http::response([
                'data' => [['clave_erp' => 'CLI-001', 'nombre' => 'Acme']],
                'meta' => ['last_page' => 1],
            ], 200),
        ]);

        $clientes = app(ApiErpConnector::class)->clientes();

        expect($clientes)->toBeArray()
            ->and($clientes[0]['clave_erp'])->toBe('CLI-001');

        Http::assertSent(fn ($peticion) => str_contains($peticion->url(), 'oauth/token')
            && $peticion['grant_type'] === 'client_credentials'
            && $peticion['client_id'] === 'cxc-client');
    });

    it('falla con excepción clara si el ERP rechaza las credenciales', function () {
        Http::fake([
            'http://erp.test/oauth/token' => Http::response(['error' => 'invalid_client'], 401),
        ]);

        expect(fn () => app(ApiErpConnector::class)->clientes())
            ->toThrow(RuntimeException::class, 'OAuth2');
    });
});

describe('T1.2 · Listado paginado', function () {
    it('concatena todas las páginas del recurso', function () {
        Http::fakeSequence()
            ->push(['access_token' => 'tok-abc'], 200)
            ->push(['data' => [['clave_erp' => 'CLI-001']], 'meta' => ['last_page' => 2]], 200)
            ->push(['data' => [['clave_erp' => 'CLI-002']], 'meta' => ['last_page' => 2]], 200);

        $clientes = app(ApiErpConnector::class)->clientes();

        expect($clientes)->toHaveCount(2)
            ->and($clientes[1]['clave_erp'])->toBe('CLI-002');
    });

    it('lanza RuntimeException si el ERP responde con error del servidor', function () {
        Http::fake([
            'http://erp.test/oauth/token' => Http::response(['access_token' => 'tok'], 200),
            'http://erp.test/api/v1/facturas*' => Http::response([], 503),
        ]);

        expect(fn () => app(ApiErpConnector::class)->facturas())
            ->toThrow(RuntimeException::class, 'ERP indisponible');
    });
});

describe('T1.2/RF-INT-07 · Consulta dirigida por HTTP', function () {
    it('devuelve el registro crudo de una factura conocida', function () {
        Http::fake([
            'http://erp.test/oauth/token' => Http::response(['access_token' => 'tok'], 200),
            'http://erp.test/api/v1/facturas/FAC-0001' => Http::response([
                'data' => ['clave_erp' => 'FAC-0001', 'monto' => 15000],
            ], 200),
        ]);

        $factura = app(ApiErpConnector::class)->consultarFactura('FAC-0001');

        expect($factura)->toBeArray()
            ->and($factura['clave_erp'])->toBe('FAC-0001');
    });

    it('devuelve null cuando el ERP responde 404', function () {
        Http::fake([
            'http://erp.test/oauth/token' => Http::response(['access_token' => 'tok'], 200),
            'http://erp.test/api/v1/clientes/CLI-999' => Http::response([], 404),
        ]);

        expect(app(ApiErpConnector::class)->consultarCliente('CLI-999'))->toBeNull();
    });
});
