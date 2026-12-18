<?php

declare(strict_types=1);

use Modules\Cartera\Models\AccionCobranza;
use Modules\Cartera\Services\MotorCobranza;
use Modules\Seguridad\Database\Seeders\SeguridadDatabaseSeeder;

/**
 * Fase 3 — Cobranza y acciones de seguimiento (T3.1-T3.5): generación
 * automática de acciones por reglas de negocio.
 */
describe('T3.1-T3.5 · Generación automática de acciones', function () {
    beforeEach(function () {
        $this->seed(SeguridadDatabaseSeeder::class);
    });

    it('genera llamada de seguimiento para cartera en rango 61-90', function () {
        $cliente = crearClienteCartera(10000, 'Cliente 61-90');
        agregarCobranza($cliente, 75, '5000.00');

        $acciones = MotorCobranza::generarAccionesAutomaticas($cliente);

        expect($acciones)->toHaveCount(1)
            ->and($acciones->first()->tipo_accion)->toBe('llamada')
            ->and($acciones->first()->estado)->toBe('pendiente')
            ->and($acciones->first()->descripcion)->toContain('61-90')
            ->and(AccionCobranza::where('cliente_id', $cliente->id)->count())->toBe(1);
    });

    it('genera carta crítica cuando la promesa de pago está vencida', function () {
        $cliente = crearClienteCartera(10000, 'Cliente con promesa vencida');
        agregarCobranza($cliente, 5, '1000.00');
        agregarPromesa($cliente, -10, monto: '2500.00');

        $acciones = MotorCobranza::generarAccionesAutomaticas($cliente);

        expect($acciones)->toHaveCount(1)
            ->and($acciones->first()->tipo_accion)->toBe('carta')
            ->and($acciones->first()->getPrioridad())->toBe('critica')
            ->and($acciones->first()->descripcion)->toContain('2500.00');
    });

    it('escala a supervisor las carteras mayores a 90 días con vencidos', function () {
        $cliente = crearClienteCartera(10000, 'Cliente 90+');
        agregarCobranza($cliente, 100, '5000.00', diasVencimiento: -40);

        $acciones = MotorCobranza::generarAccionesAutomaticas($cliente);
        $tipos = $acciones->pluck('tipo_accion')->all();

        expect($acciones)->toHaveCount(2)
            ->and($tipos)->toContain('llamada')
            ->and($tipos)->toContain('escalacion');
    });

    it('no genera acciones para un cliente al día sin promesas', function () {
        $cliente = crearClienteCartera(5000, 'Cliente al día');
        agregarCobranza($cliente, 5, '1000.00');

        expect(MotorCobranza::generarAccionesAutomaticas($cliente))->toHaveCount(0)
            ->and(AccionCobranza::count())->toBe(0);
    });

    it('lista acciones pendientes que vencen en la próxima semana', function () {
        $cliente = crearClienteCartera(10000, 'Cliente con acciones');
        AccionCobranza::create([
            'cliente_id' => $cliente->id,
            'tipo_accion' => 'llamada',
            'fecha_programada' => now()->addDays(3),
            'estado' => 'pendiente',
        ]);
        AccionCobranza::create([
            'cliente_id' => $cliente->id,
            'tipo_accion' => 'email',
            'fecha_programada' => now()->addDays(10),
            'estado' => 'pendiente',
        ]);

        $proximas = MotorCobranza::accionesProximasAVencer($cliente);

        expect($proximas)->toHaveCount(1)
            ->and($proximas->first()->tipo_accion)->toBe('llamada');
    });

    it('resume actividades por estado, tipo y acciones críticas', function () {
        $cliente = crearClienteCartera(10000, 'Cliente con actividad');
        AccionCobranza::create([
            'cliente_id' => $cliente->id,
            'tipo_accion' => 'llamada',
            'fecha_programada' => now()->addDay(),
            'estado' => 'pendiente',
        ]);
        AccionCobranza::create([
            'cliente_id' => $cliente->id,
            'tipo_accion' => 'email',
            'fecha_programada' => now()->subDays(2),
            'estado' => 'pendiente',
        ]);

        $reporte = MotorCobranza::reporteActividades(collect([$cliente]));

        expect($reporte['total_acciones'])->toBe(2)
            ->and($reporte['distribucion_estado']['pendiente'])->toBe(2)
            ->and($reporte['distribucion_tipo']['llamada'])->toBe(1)
            ->and($reporte['distribucion_tipo']['email'])->toBe(1)
            ->and($reporte['acciones_criticas'])->toBe(1)
            ->and($reporte['porcentaje_criticas'])->toBe(50.0);
    });
});
