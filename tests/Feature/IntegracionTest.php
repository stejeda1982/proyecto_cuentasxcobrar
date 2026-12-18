<?php

declare(strict_types=1);

use Modules\Integracion\Models\FalloIntegracion;
use Modules\Integracion\Models\LoteCarga;
use Modules\Integracion\Services\ServicioCargaERP;
use Modules\Integracion\Services\TransformadorRegistros;

/**
 * Fase 1 — Integración ERP (T1.1-T1.15): inicio de cargas, procesamiento
 * batch, transformación ERP→modelo local y cola de errores.
 */
describe('T1.1-T1.5 · Inicio de cargas', function () {
    it('crea un lote con registros pendientes al iniciar una carga', function () {
        $datos = [
            ['tipo' => 'cliente', 'clave_erp' => 'CLI-001', 'nombre' => 'Acme SA de CV', 'rfc' => 'GCA070801HJ23', 'email' => 'acme@test.mx'],
            ['tipo' => 'cliente', 'clave_erp' => 'CLI-002', 'nombre' => 'Beta SRL de CV', 'rfc' => 'BET070801XY45', 'email' => 'beta@test.mx'],
        ];

        $lote = (new ServicioCargaERP)->iniciarCarga('Carga demo', 'sap', $datos, 'cliente');

        expect($lote)->toBeInstanceOf(LoteCarga::class)
            ->and($lote->estado)->toBe('pending')
            ->and($lote->total_registros)->toBe(2)
            ->and($lote->registros()->count())->toBe(2)
            ->and($lote->registros->first()->estado)->toBe('pendiente')
            ->and($lote->registros->first()->clave_erp)->toBe('CLI-001')
            ->and($lote->registros->first()->tipo_registro)->toBe('cliente');
    });
});

describe('T1.6-T1.15 · Procesamiento y cola de errores', function () {
    it('procesa registros válidos y marca el lote como completado', function () {
        $servicio = new ServicioCargaERP;
        $lote = $servicio->iniciarCarga('Carga válida', 'sap', [
            ['tipo' => 'cliente', 'clave_erp' => 'CLI-001', 'nombre' => 'Acme SA de CV', 'rfc' => 'gca070801hj23', 'email' => 'acme@test.mx'],
        ], 'cliente');

        $resultado = $servicio->procesarLote($lote);
        $registro = $lote->registros->first();

        expect($resultado['exitosos'])->toBe(1)
            ->and($resultado['con_error'])->toBe(0)
            ->and($registro->estado)->toBe('procesado')
            ->and($registro->datos_transformados['rfc'])->toBe('GCA070801HJ23')
            ->and($registro->procesado_en)->not->toBeNull()
            ->and($lote->estado)->toBe('completed')
            ->and($lote->haCompletado())->toBeTrue();
    });

    it('registra el fallo en la bitácora cuando todos los registros son inválidos', function () {
        $servicio = new ServicioCargaERP;
        $lote = $servicio->iniciarCarga('Carga inválida', 'sap', [
            ['tipo' => 'cliente', 'nombre' => 'Incompleto', 'rfc' => 'X', 'email' => ''],
        ], 'cliente');

        $resultado = $servicio->procesarLote($lote);
        $registro = $lote->registros->first();
        $fallo = $registro->fallo();

        expect($resultado['exitosos'])->toBe(0)
            ->and($resultado['con_error'])->toBe(1)
            ->and($registro->estado)->toBe('error')
            ->and($registro->mensaje_error)->toContain('email')
            ->and($fallo)->toBeInstanceOf(FalloIntegracion::class)
            ->and($fallo->categoria)->toBe('transformacion')
            ->and($fallo->codigo_error)->toBe('TRANS-001')
            ->and($fallo->registro()?->is($registro))->toBeTrue()
            ->and($lote->estado)->toBe('failed')
            ->and($lote->haCompletado())->toBeTrue();
    });

    it('completa un lote mixto con exitosos y con error', function () {
        $servicio = new ServicioCargaERP;
        $lote = $servicio->iniciarCarga('Carga mixta', 'sap', [
            ['tipo' => 'cliente', 'clave_erp' => 'CLI-001', 'nombre' => 'Acme SA de CV', 'rfc' => 'GCA070801HJ23', 'email' => 'acme@test.mx'],
            ['tipo' => 'cliente', 'nombre' => 'Sin email', 'rfc' => 'BET070801XY45', 'email' => ''],
            ['tipo' => 'cliente', 'clave_erp' => 'CLI-003', 'nombre' => 'Beta SRL de CV', 'rfc' => 'BET070801XY45', 'email' => 'beta@test.mx'],
        ], 'cliente');

        $resultado = $servicio->procesarLote($lote);

        expect($resultado['exitosos'])->toBe(2)
            ->and($resultado['con_error'])->toBe(1)
            ->and($lote->estado)->toBe('completed')
            ->and($lote->obtenerEstadisticas()['pendientes'])->toBe(0);
    });
});

describe('T1.6-T1.10 · Transformador ERP → modelo local', function () {
    it('normaliza el RFC y aplica valores por defecto del cliente', function () {
        $transformado = TransformadorRegistros::transformar('cliente', [
            'nombre' => 'Acme SA de CV',
            'rfc' => 'gca070801hj23',
            'email' => 'acme@test.mx',
        ]);

        expect($transformado['rfc'])->toBe('GCA070801HJ23')
            ->and($transformado['pais'])->toBe('México')
            ->and($transformado['tipo_cliente'])->toBe('regular')
            ->and($transformado['origen_erp'])->toBe('desconocido');
    });

    it('normaliza claves con espacios en la transformación básica', function () {
        $transformado = TransformadorRegistros::transformar('otro', ['Nombre Completo' => 'Cliente Libre']);

        expect($transformado)->toHaveKey('nombre_completo', 'Cliente Libre');
    });
});
