<?php

declare(strict_types=1);

use Illuminate\Support\Facades\Notification;
use Modules\Cartera\Models\Cliente;
use Modules\Cartera\Models\Cobranza;
use Modules\Integracion\Jobs\ProcesarCargaJob;
use Modules\Integracion\Models\FalloIntegracion;
use Modules\Integracion\Models\LoteCarga;
use Modules\Integracion\Notifications\NotificacionFalloCarga;
use Modules\Integracion\Services\EjecutorCargaErp;
use Modules\Integracion\Services\ServicioCargaERP;
use Modules\Seguridad\Database\Seeders\SeguridadDatabaseSeeder;
use Modules\Seguridad\Models\Usuario;

/**
 * Fase 1 — Integración con el ERP (T1.4-T1.14): carga batch nocturna E2E
 * desde la fuente demo, idempotencia del UPSERT, reproceso por rango,
 * consulta dirigida y ciclo resuelto de la cola de errores.
 */
beforeEach(function () {
    $this->seed(SeguridadDatabaseSeeder::class);
    config(['integracion.erp.fuente' => 'demo']);
});

describe('T1.4/T1.5 · Carga batch nocturna E2E', function () {
    it('carga clientes, facturas y pagos del ERP a cartera con un lote por entidad', function () {
        $lotes = app(EjecutorCargaErp::class)->cargaNocturna();

        expect($lotes)->toHaveKeys(['clientes', 'facturas', 'pagos'])
            ->and(LoteCarga::where('origen', 'batch_nocturno')->count())->toBe(3)
            ->and($lotes['clientes']->total_registros)->toBe(4)
            ->and($lotes['facturas']->total_registros)->toBe(4)
            ->and($lotes['pagos']->total_registros)->toBe(2);

        // Clientes con su clave ERP
        expect(Cliente::where('codigo_erp', 'CLI-001')->first()?->nombre)->toBe('Comercial Acme SA de CV')
            ->and(Cliente::count())->toBe(4);

        // Facturas persistidas como movimientos de cartera
        $fac0001 = Cobranza::where('referencia', 'FAC-0001')->where('tipo_movimiento', 'factura')->first();
        expect($fac0001)->not->toBeNull()
            ->and((float) $fac0001->monto)->toBe(15000.0)
            ->and($fac0001->estado)->toBe('pendiente');

        // Pago PAG-0001 (9750.25) liquida la factura FAC-0004 completa
        $fac0004 = Cobranza::where('referencia', 'FAC-0004')->where('tipo_movimiento', 'factura')->first();
        expect($fac0004->estado)->toBe('pagado');

        // Pago PAG-0002 (20000) deja la factura FAC-0003 (45300) parcial
        $fac0003 = Cobranza::where('referencia', 'FAC-0003')->where('tipo_movimiento', 'factura')->first();
        expect($fac0003->estado)->toBe('parcial')
            ->and(Cobranza::where('tipo_movimiento', 'pago')->count())->toBe(2);
    });

    it('es idempotente: una segunda corrida no duplica nada ni repite pagos', function () {
        $ejecutor = app(EjecutorCargaErp::class);
        $ejecutor->cargaNocturna();

        $clientesAntes = Cliente::count();
        $facturasAntes = Cobranza::where('tipo_movimiento', 'factura')->count();
        $pagosAntes = Cobranza::where('tipo_movimiento', 'pago')->count();
        $fac0003 = Cobranza::where('referencia', 'FAC-0003')->where('tipo_movimiento', 'factura')->first();
        $estadoAntes = $fac0003->estado;

        $ejecutor->cargaNocturna();

        expect(Cliente::count())->toBe($clientesAntes)
            ->and(Cobranza::where('tipo_movimiento', 'factura')->count())->toBe($facturasAntes)
            ->and(Cobranza::where('tipo_movimiento', 'pago')->count())->toBe($pagosAntes)
            ->and(Cobranza::where('referencia', 'FAC-0003')->where('tipo_movimiento', 'factura')->first()->estado)->toBe($estadoAntes)
            ->and(LoteCarga::count())->toBe(6); // 3 lotes por corrida, todos en bitácora
    });

    it('el comando integracion:cargar ejecuta la carga completa', function () {
        $this->artisan('integracion:cargar')->assertSuccessful();

        expect(Cliente::where('codigo_erp', 'CLI-002')->exists())->toBeTrue()
            ->and(Cobranza::where('referencia', 'FAC-0002')->where('tipo_movimiento', 'factura')->exists())->toBeTrue();
    });
});

describe('T1.7 · Bitácora de cargas', function () {
    it('registra origen, fecha de proceso y duración de cada lote', function () {
        $lotes = app(EjecutorCargaErp::class)->cargaNocturna();
        $lote = $lotes['clientes']->refresh();

        expect($lote->origen)->toBe('batch_nocturno')
            ->and($lote->fecha_proceso->toDateString())->toBe(now()->toDateString())
            ->and($lote->inicio)->not->toBeNull()
            ->and($lote->fin)->not->toBeNull()
            ->and($lote->duracion_ms)->not->toBeNull();
    });
});

describe('T1.8 · Alertas de falla por correo', function () {
    it('notifica a los administradores técnicos cuando una carga termina con errores', function () {
        Notification::fake();

        $tecnico = Usuario::where('usuario', 'admin.tecnico')->first();
        $tecnico->update(['correo' => 'tecnico@cxc.test']);

        $servicio = app(ServicioCargaERP::class);
        $lote = $servicio->iniciarCarga('Carga con errores', 'demo', [
            ['tipo' => 'cliente', 'nombre' => 'Incompleto', 'rfc' => 'X', 'email' => ''],
        ], 'cliente');
        // El job (cola sync en tests) dispara CargaCompletada → listener de alertas
        ProcesarCargaJob::dispatch($lote->id);

        Notification::assertSentTo($tecnico, NotificacionFalloCarga::class);
    });
});

describe('T1.9/RF-INT-07 · Consulta dirigida', function () {
    it('refresca una factura concreta durante el día y la procesa al momento', function () {
        app(EjecutorCargaErp::class)->cargaNocturna();

        $resultado = app(EjecutorCargaErp::class)->consultaDirigida('factura', 'FAC-0001');

        expect($resultado['encontrado'])->toBeTrue()
            ->and($resultado['lote']->origen)->toBe('api_dirigida')
            ->and($resultado['lote']->estado)->toBe('completed')
            ->and($resultado['registro']->estado)->toBe('procesado');
    });

    it('responde encontrado=false cuando el ERP no conoce la clave', function () {
        $resultado = app(EjecutorCargaErp::class)->consultaDirigida('cliente', 'CLI-999');

        expect($resultado['encontrado'])->toBeFalse()
            ->and($resultado['lote']->origen)->toBe('api_dirigida');
    });

    it('el endpoint API de consulta dirigida responde con el estado actualizado', function () {
        app(EjecutorCargaErp::class)->cargaNocturna(); // cartera ya cargada: refresco durante el día

        $tecnico = Usuario::where('usuario', 'admin.tecnico')->first();

        $respuesta = $this->actingAs($tecnico)
            ->postJson('/api/v1/integracion/consulta-dirigida', [
                'entidad' => 'factura',
                'clave' => 'FAC-0003',
            ]);

        $respuesta->assertOk()
            ->assertJsonPath('data.registro.estado', 'procesado')
            ->assertJsonPath('data.lote.origen', 'api_dirigida');
    });
});

describe('T1.10/RF-INT-08 · Reproceso controlado', function () {
    it('reprocesa un rango de fechas dejando bitácora con origen reproceso', function () {
        $tecnico = Usuario::where('usuario', 'admin.tecnico')->first();

        $lotes = app(EjecutorCargaErp::class)->reproceso(
            now()->subDays(7)->toDateString(),
            now()->toDateString(),
            $tecnico->id,
        );

        expect($lotes)->toHaveKeys(['clientes', 'facturas', 'pagos']);

        foreach ($lotes as $lote) {
            expect($lote->origen)->toBe('reproceso')
                ->and($lote->usuario_id)->toBe($tecnico->id);
        }
    });

    it('rechaza rangos inversos o mayores al máximo configurado', function () {
        $ejecutor = app(EjecutorCargaErp::class);

        expect(fn () => $ejecutor->reproceso(now()->toDateString(), now()->subDays(3)->toDateString()))
            ->toThrow(RuntimeException::class)
            ->and(fn () => $ejecutor->reproceso(now()->subDays(60)->toDateString(), now()->toDateString()))
            ->toThrow(RuntimeException::class);
    });

    it('el reproceso de registros con error los recupera y marca los fallos resueltos', function () {
        $tecnico = Usuario::where('usuario', 'admin.tecnico')->first();

        // Carga con un cliente válido y una factura que referencia un cliente inexistente
        $servicio = app(ServicioCargaERP::class);
        $lote = $servicio->iniciarCarga('Carga con fallo', 'demo', [
            ['tipo' => 'cliente', 'clave_erp' => 'CLI-001', 'nombre' => 'Comercial Acme SA de CV', 'rfc' => 'ACM070801HJ12', 'email' => 'cxc@acme.test'],
            ['tipo' => 'factura', 'clave_erp' => 'FAC-0099', 'cliente_codigo' => 'CLI-999', 'numero_factura' => 'FAC-0099', 'monto' => 100.0],
        ], 'cliente');
        $servicio->procesarLote($lote);

        expect($lote->registros_con_error)->toBe(1)
            ->and(FalloIntegracion::where('resuelto', false)->count())->toBe(1);

        // Se carga el cliente faltante y se reintenta el lote por API
        $loteRecuperacion = $servicio->iniciarCarga('Recuperación', 'demo', [
            ['tipo' => 'cliente', 'clave_erp' => 'CLI-999', 'nombre' => 'Cliente Tardío SA', 'rfc' => 'TAR070801ZZ99', 'email' => 'tardio@test.mx'],
        ], 'cliente');
        $servicio->procesarLote($loteRecuperacion);

        $this->actingAs($tecnico)
            ->postJson("/api/v1/integracion/cargas/{$lote->id}/reintentar")
            ->assertAccepted();

        expect($lote->fresh()->origen)->toBe('reproceso')
            ->and(FalloIntegracion::where('resuelto', false)->count())->toBe(0)
            ->and(Cobranza::where('referencia', 'FAC-0099')->where('tipo_movimiento', 'factura')->exists())->toBeTrue();
    });
});

describe('T1.6 · Cola de errores administrable', function () {
    it('lista fallos pendientes y permite marcarlos resueltos por API', function () {
        $tecnico = Usuario::where('usuario', 'admin.tecnico')->first();
        $fallo = FalloIntegracion::create([
            'entidad_id' => 1,
            'entidad_tipo' => 'registro_integracion',
            'categoria' => 'validacion',
            'codigo_error' => 'VALID-001',
            'mensaje_error' => 'Campo requerido faltante: email',
            'contexto' => ['clave_erp' => 'CLI-X'],
        ]);

        $this->actingAs($tecnico)
            ->getJson('/api/v1/integracion/fallos')
            ->assertOk()
            ->assertJsonPath('meta.estado', 'pendientes');

        $this->actingAs($tecnico)
            ->patchJson("/api/v1/integracion/fallos/{$fallo->id}/resolver")
            ->assertOk()
            ->assertJsonPath('data.resuelto', true);

        expect($fallo->fresh()->resuelto)->toBeTrue()
            ->and($fallo->fresh()->resuelto_por)->toBe($tecnico->nombre);
    });
});
