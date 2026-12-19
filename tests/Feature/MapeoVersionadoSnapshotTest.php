<?php

declare(strict_types=1);

use Modules\Cartera\Models\Cliente;
use Modules\Cartera\Models\ClienteVersion;
use Modules\Cartera\Models\SnapshotCartera;
use Modules\Cartera\Services\GeneradorSnapshotCartera;
use Modules\Cartera\Services\VersionadorMaestros;
use Modules\Integracion\Models\MapeoCampoErp;
use Modules\Integracion\Services\TransformadorRegistros;
use Modules\Seguridad\Database\Seeders\SeguridadDatabaseSeeder;
use Modules\Seguridad\Models\Usuario;

/**
 * Fase 1 — T1.11 histórico de cartera (RF-INT-09), T1.12 versionado de
 * maestros (RF-INT-10) y T1.13 mapeo configurable administrable.
 */
beforeEach(function () {
    $this->seed(SeguridadDatabaseSeeder::class);
    config(['integracion.erp.fuente' => 'demo']);
});

describe('T1.13 · Mapeo de campos ERP administrable', function () {
    it('sin mapeos usa los valores por defecto del transformador', function () {
        $transformado = TransformadorRegistros::transformar('cliente', [
            'nombre' => 'Acme SA de CV', 'rfc' => 'gca070801hj23', 'email' => 'acme@test.mx',
        ]);

        expect($transformado['rfc'])->toBe('GCA070801HJ23')
            ->and($transformado['pais'])->toBe('México');
    });

    it('con mapeos el renombrado y la transformación los gobierna la tabla', function () {
        MapeoCampoErp::create([
            'entidad_erp' => 'cliente',
            'campo_erp' => 'razon_social',
            'campo_local' => 'nombre',
            'transformacion' => 'texto_mayus',
            'obligatorio' => true,
        ]);
        MapeoCampoErp::create([
            'entidad_erp' => 'cliente',
            'campo_erp' => 'correo_e',
            'campo_local' => 'email',
            'transformacion' => 'texto_minus',
            'obligatorio' => false,
        ]);

        $transformado = TransformadorRegistros::transformar('cliente', [
            'razon_social' => 'acme sa de cv',
            'correo_e' => 'ACME@TEST.MX',
        ]);

        expect($transformado['nombre'])->toBe('ACME SA DE CV')
            ->and($transformado['email'])->toBe('acme@test.mx')
            ->and($transformado)->not->toHaveKey('rfc');
    });

    it('un mapeo obligatorio sin origen rompe la transformación (va a la cola de errores)', function () {
        MapeoCampoErp::create([
            'entidad_erp' => 'cliente',
            'campo_erp' => 'razon_social',
            'campo_local' => 'nombre',
            'transformacion' => null,
            'obligatorio' => true,
        ]);

        expect(fn () => TransformadorRegistros::transformar('cliente', ['otro' => 'x']))
            ->toThrow(RuntimeException::class);
    });

    it('el CRUD de mapeos queda expuesto por la API para el administrador', function () {
        $tecnico = Usuario::where('usuario', 'admin.tecnico')->first();

        $this->actingAs($tecnico)->postJson('/api/v1/integracion/mapeos', [
            'entidad_erp' => 'factura',
            'campo_erp' => 'total_documento',
            'campo_local' => 'monto',
            'transformacion' => 'decimal_2',
            'obligatorio' => true,
        ])->assertCreated();

        $mapeo = MapeoCampoErp::first();

        $this->actingAs($tecnico)
            ->getJson('/api/v1/integracion/mapeos?entidad=factura')
            ->assertOk()
            ->assertJsonPath('data.0.campo_local', 'monto');

        $this->actingAs($tecnico)
            ->putJson("/api/v1/integracion/mapeos/{$mapeo->id}", [
                'campo_local' => 'monto_total',
                'transformacion' => 'decimal_2',
                'obligatorio' => true,
            ])->assertOk();

        $this->actingAs($tecnico)
            ->deleteJson("/api/v1/integracion/mapeos/{$mapeo->id}")
            ->assertOk();

        expect(MapeoCampoErp::count())->toBe(0);
    });
});

describe('T1.12/RF-INT-10 · Versionado de maestros con vigencia', function () {
    it('la primera sincronización abre la versión inicial del maestro', function () {
        $cliente = Cliente::create([
            'codigo_erp' => 'CLI-001',
            'nombre' => 'Comercial Acme SA de CV',
            'rfc' => 'ACM070801HJ12',
            'limite_credito' => 50000,
        ]);

        VersionadorMaestros::versionar($cliente, [
            'limite_credito' => 50000,
            'condicion_pago' => 'Crédito 30 días',
            'estado_credito' => 'activo',
        ]);

        $version = $cliente->versionVigente();

        expect($version)->not->toBeNull()
            ->and((float) $version->limite_credito)->toBe(50000.0)
            ->and($version->condicion_pago)->toBe('Crédito 30 días')
            ->and($version->estado_credito)->toBe('activo')
            ->and($version->fecha_fin)->toBeNull();
    });

    it('un cambio relevante cierra la versión anterior y abre una vigente nueva', function () {
        $cliente = Cliente::create([
            'codigo_erp' => 'CLI-002',
            'nombre' => 'Servicios Beta SRL',
            'rfc' => 'BET070801XY22',
            'limite_credito' => 30000,
        ]);
        VersionadorMaestros::versionar($cliente, [
            'limite_credito' => 30000,
            'condicion_pago' => 'Crédito 45 días',
            'estado_credito' => 'activo',
        ]);

        // El ERP reporta una reducción de crédito: cambia el maestro
        $cliente->update(['limite_credito' => 15000]);
        VersionadorMaestros::versionar($cliente, [
            'limite_credito' => 15000,
            'condicion_pago' => 'Crédito 45 días',
            'estado_credito' => 'activo',
        ]);

        $versiones = $cliente->versiones()->orderBy('id')->get();

        expect($versiones)->toHaveCount(2)
            ->and($versiones[0]->fecha_fin)->not->toBeNull()
            ->and((float) $versiones[1]->limite_credito)->toBe(15000.0)
            ->and($versiones[1]->fecha_fin)->toBeNull()
            ->and($versiones[1]->origen_cambio)->toBe('erp')
            ->and($cliente->versionVigente()->id)->toBe($versiones[1]->id);
    });

    it('sin cambios relevantes no se abre una nueva versión', function () {
        $cliente = Cliente::create([
            'codigo_erp' => 'CLI-003',
            'nombre' => 'Grupo Gamma SA',
            'rfc' => 'GAM070801KL33',
            'limite_credito' => 80000,
        ]);
        VersionadorMaestros::versionar($cliente, [
            'limite_credito' => 80000,
            'condicion_pago' => 'Crédito 60 días',
            'estado_credito' => 'activo',
        ]);
        VersionadorMaestros::versionar($cliente, [
            'limite_credito' => 80000,
            'condicion_pago' => 'Crédito 60 días',
            'estado_credito' => 'activo',
        ]);

        expect($cliente->versiones()->count())->toBe(1)
            ->and(ClienteVersion::count())->toBe(1);
    });
});

describe('T1.11/RF-INT-09 · Snapshot histórico de cartera', function () {
    it('genera la fotografía diaria por cliente con saldos, tramo y nivel', function () {
        $cliA = crearClienteCartera(50000.0, 'Cliente Al día');
        $cliB = crearClienteCartera(50000.0, 'Cliente Vencido');

        agregarCobranza($cliA, 5, '5000.00', 'pendiente', 30);   // por vencer
        agregarCobranza($cliB, 60, '8000.00', 'pendiente', -45); // vencida 45 días
        agregarCobranza($cliB, 20, '3000.00', 'pagado', -10);    // pagada: fuera del saldo

        $resumen = app(GeneradorSnapshotCartera::class)->generar();

        $snapshotA = SnapshotCartera::where('cliente_id', $cliA->id)->first();
        $snapshotB = SnapshotCartera::where('cliente_id', $cliB->id)->first();

        expect($resumen['fecha'])->toBe(now()->toDateString())
            ->and($resumen['clientes'])->toBe(2)
            ->and((float) $snapshotA->saldo_total)->toBe(5000.0)
            ->and($snapshotA->tramo_aging)->toBe('corriente')
            ->and($snapshotA->nivel_cobranza)->toBe('N0')
            ->and((float) $snapshotB->saldo_total)->toBe(8000.0)
            ->and((float) $snapshotB->saldo_vencido)->toBe(8000.0)
            ->and($snapshotB->tramo_aging)->toBe('31-60')
            ->and($snapshotB->nivel_cobranza)->toBe('N2');
    });

    it('rehacer el día actualiza la foto en vez de duplicar (idempotente)', function () {
        $cliente = crearClienteCartera(10000.0, 'Cliente Snapshot');
        agregarCobranza($cliente, 30, '2000.00', 'pendiente', -20);

        $generador = app(GeneradorSnapshotCartera::class);
        $generador->generar();
        $generador->generar();

        expect(SnapshotCartera::where('cliente_id', $cliente->id)->count())->toBe(1);
    });

    it('el comando integracion:snapshot genera el histórico y purga por retención', function () {
        $cliente = crearClienteCartera(10000.0, 'Cliente Comando');
        agregarCobranza($cliente, 10, '1500.00', 'parcial', -35);

        $this->artisan('integracion:snapshot')->assertSuccessful();

        // Un snapshot viejo más allá de la retención debe purgarse
        SnapshotCartera::create([
            'fecha_snapshot' => now()->subDays(800)->toDateString(),
            'cliente_id' => $cliente->id,
            'saldo_total' => '9999.00',
            'saldo_vencido' => '0.00',
            'tramo_aging' => '90+',
            'nivel_cobranza' => 'N4',
        ]);

        $this->artisan('integracion:snapshot', ['--purgar' => true])->assertSuccessful();

        expect(SnapshotCartera::where('saldo_total', '9999.00')->exists())->toBeFalse()
            ->and($cliente->snapshots()->count())->toBe(1);
    });
});
