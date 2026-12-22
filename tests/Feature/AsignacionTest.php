<?php

declare(strict_types=1);

use Modules\Cartera\Models\AsignacionCartera;
use Modules\Cartera\Models\CambioAsignacion;
use Modules\Cartera\Services\BalanceadorCarga;
use Modules\Seguridad\Database\Seeders\SeguridadDatabaseSeeder;
use Modules\Seguridad\Models\Usuario;

/**
 * Fase 4 — Asignación y balanceo de carga (T4.1-T4.4): distribución
 * equitativa de cartera entre ejecutivos.
 */
describe('T4.1-T4.4 · Distribución y reasignación', function () {
    beforeEach(function () {
        $this->seed(SeguridadDatabaseSeeder::class);
        $this->ejecutivos = Usuario::whereHas('rol', fn ($q) => $q->whereIn('slug', ['supervisor', 'especialista']))
            ->orderBy('id')
            ->get();
    });

    it('distribuye cartera entre ejecutivos con menor carga', function () {
        $clientes = collect([
            ['Cliente Uno', 20],
            ['Cliente Dos', 30],
            ['Cliente Tres', 40],
        ])->map(fn ($datos) => tap(crearClienteCartera(10000, $datos[0]), fn ($c) => agregarCobranza($c, $datos[1], '2000.00')));

        $resultado = BalanceadorCarga::distribuirEquitativo($clientes, $this->ejecutivos);

        expect($resultado['asignaciones'])->toHaveCount(3)
            ->and(AsignacionCartera::count())->toBe(3)
            ->and($resultado['estadisticas']['total_clientes'])->toBe(3)
            ->and($resultado['estadisticas']['total_ejecutivos'])->toBe(2)
            ->and(AsignacionCartera::where('usuario_id', $this->ejecutivos[0]->id)->count())->toBeGreaterThanOrEqual(1)
            ->and(AsignacionCartera::where('usuario_id', $this->ejecutivos[1]->id)->count())->toBeGreaterThanOrEqual(1)
            ->and(AsignacionCartera::first()->motivo)->toBe('distribucion_automatica')
            ->and(AsignacionCartera::first()->estado)->toBe('activa');
    });

    it('reasigna con cierre de la anterior, nueva activa e historial del cambio (Fase 4, RF-ASI-02)', function () {
        $cliente = crearClienteCartera(10000, 'Cliente reasignable');
        $asignacion = AsignacionCartera::create([
            'cliente_id' => $cliente->id,
            'usuario_id' => $this->ejecutivos[0]->id,
            'fecha_asignacion' => now(),
            'motivo' => 'distribucion_automatica',
            'estado' => 'activa',
        ]);

        $nueva = BalanceadorCarga::solicitarReasignacion(
            $asignacion->id,
            $this->ejecutivos[1]->id,
            'sobrecarga'
        );

        expect($asignacion->fresh()->estado)->toBe('reasignada')
            ->and($asignacion->fresh()->fecha_finalizacion)->not->toBeNull()
            ->and($nueva->estado)->toBe('activa')
            ->and($nueva->usuario_id)->toBe($this->ejecutivos[1]->id)
            ->and($nueva->motivo)->toBe('sobrecarga')
            ->and(CambioAsignacion::query()->where('cliente_id', $cliente->id)->count())->toBe(1)
            ->and(CambioAsignacion::query()->where('cliente_id', $cliente->id)->first()->usuario_anterior_id)->toBe($this->ejecutivos[0]->id)
            ->and(CambioAsignacion::query()->where('cliente_id', $cliente->id)->first()->usuario_nuevo_id)->toBe($this->ejecutivos[1]->id);
    });

    it('resume la distribución de carga por ejecutivo', function () {
        $clientes = collect([
            ['Cliente Uno', 20],
            ['Cliente Dos', 30],
        ])->map(fn ($datos) => tap(crearClienteCartera(10000, $datos[0]), fn ($c) => agregarCobranza($c, $datos[1], '2000.00')));

        BalanceadorCarga::distribuirEquitativo($clientes, $this->ejecutivos);

        $reporte = BalanceadorCarga::reporteDistribucion($this->ejecutivos);

        expect($reporte['total'])->toBe(2)
            ->and(collect($reporte['ejecutivos'])->sum('asignaciones_activas'))->toBe(2)
            ->and(collect($reporte['ejecutivos'])->sum('carga_montos'))->toBe(4000.0);
    });
});
