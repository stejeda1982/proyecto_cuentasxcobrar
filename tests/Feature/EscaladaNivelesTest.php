<?php

declare(strict_types=1);

use Illuminate\Support\Carbon;
use Modules\Cartera\Models\Factura;
use Modules\Cartera\Models\TransicionNivel;
use Modules\Cartera\Services\EscaladorNiveles;
use Modules\Cartera\Services\UmbralesCartera;
use Modules\Seguridad\Models\Configuracion;

/**
 * Fase 2 — T2.2 (RF-CAR-02): niveles de cobranza N0-N4 con transiciones
 * y escalada automáticas, trazadas en cartera_transiciones_nivel. El
 * recálculo sincroniza el aging denormalizado, pasa a vencida lo que
 * ya venció (RF-CAR-05) y deja congeladas las castigadas y conciliadas.
 */
beforeEach(fn () => UmbralesCartera::refrescar());

describe('T2.2 · Escalada automática de niveles', function () {
    it('escala a N2 una factura vencida hace 45 días y registra la transición (criterio 6.6.1)', function () {
        $cliente = crearClienteCartera();
        $factura = agregarFactura($cliente, -45, '2000.00');

        $resumen = EscaladorNiveles::recalcularTodo();

        $recalculada = $factura->fresh();

        expect($resumen['procesadas'])->toBe(1)
            ->and($resumen['escaladas'])->toBe(1)
            ->and($resumen['descensos'])->toBe(0)
            ->and($recalculada->nivel_cobranza)->toBe('N2')
            ->and($recalculada->bucket_aging)->toBe('31-60')
            ->and($recalculada->dias_vencidos)->toBe(45)
            ->and($recalculada->fecha_calculo)->not->toBeNull();

        $transicion = TransicionNivel::query()->where('factura_id', $factura->id)->first();

        expect($transicion)->not->toBeNull()
            ->and($transicion->nivel_anterior)->toBe('N0')
            ->and($transicion->nivel_nuevo)->toBe('N2')
            ->and($transicion->dias_vencidos)->toBe(45)
            ->and($transicion->bucket_aging)->toBe('31-60')
            ->and($transicion->saldo_pendiente)->toBe('2000.00')
            ->and($transicion->origen)->toBe('recalculo')
            ->and($transicion->esEscalada())->toBeTrue()
            ->and($transicion->esDescenso())->toBeFalse();
    });

    it('pasa a vencida en el mismo pase la factura vigente cuyo vencimiento ya pasó', function () {
        $cliente = crearClienteCartera();
        $factura = agregarFactura($cliente, -12, '800.00', null, null, 'vigente');

        expect($factura->estado)->toBe('vigente');

        $resumen = EscaladorNiveles::recalcularTodo();

        expect($factura->fresh()->estado)->toBe('vencida')
            ->and($resumen['vencidas_nuevas'])->toBe(1)
            ->and($resumen['escaladas'])->toBe(1);
    });

    it('escalona por pases sucesivos: N1 hoy y N2 al cruzar la frontera de 31 días', function () {
        $cliente = crearClienteCartera();
        $factura = agregarFactura($cliente, -20, '500.00');

        $primerPase = EscaladorNiveles::recalcularTodo(Carbon::now());

        expect($factura->fresh()->nivel_cobranza)->toBe('N1')
            ->and($primerPase['escaladas'])->toBe(1);

        $segundoPase = EscaladorNiveles::recalcularTodo(Carbon::now()->addDays(11));

        expect($segundoPase['escaladas'])->toBe(1)
            ->and($factura->fresh()->nivel_cobranza)->toBe('N2')
            ->and($factura->fresh()->dias_vencidos)->toBe(31)
            ->and(TransicionNivel::query()->where('factura_id', $factura->id)->count())->toBe(2)
            ->and(TransicionNivel::query()->where('factura_id', $factura->id)->orderBy('id')->first()->nivel_anterior)->toBe('N0')
            ->and(TransicionNivel::query()->where('factura_id', $factura->id)->orderByDesc('id')->first()->nivel_nuevo)->toBe('N2');
    });

    it('congela castigadas y conciliadas: sin recálculo ni transiciones', function () {
        $cliente = crearClienteCartera();
        $castigada = agregarFactura($cliente, -90, '700.00', null, null, 'castigada');
        $conciliada = agregarFactura($cliente, -90, '700.00', null, null, 'conciliada');

        $resumen = EscaladorNiveles::recalcularTodo();

        expect($resumen['procesadas'])->toBe(0)
            ->and($castigada->fresh()->nivel_cobranza)->toBe('N0')
            ->and($castigada->fresh()->fecha_calculo)->toBeNull()
            ->and($conciliada->fresh()->dias_vencidos)->toBe(0)
            ->and(TransicionNivel::query()->count())->toBe(0);
    });

    it('registra el descenso cuando el ERP re-emite la factura con vencimiento futuro', function () {
        $cliente = crearClienteCartera();
        $factura = agregarFactura($cliente, -75, '900.00');

        EscaladorNiveles::recalcularTodo();

        expect($factura->fresh()->nivel_cobranza)->toBe('N3');

        // Refinanciamiento: el ERP re-emite el documento con vencimiento
        // a 10 días; el recálculo baja el nivel y deja la traza.
        $factura->update(['fecha_vencimiento' => now()->addDays(10)->toDateString()]);

        $resumen = EscaladorNiveles::recalcularTodo();

        expect($resumen['descensos'])->toBe(1)
            ->and($resumen['escaladas'])->toBe(0)
            ->and($factura->fresh()->nivel_cobranza)->toBe('N0')
            ->and($factura->fresh()->dias_vencidos)->toBe(-10);

        $descenso = TransicionNivel::query()->where('factura_id', $factura->id)->orderByDesc('id')->first();

        expect($descenso->nivel_anterior)->toBe('N3')
            ->and($descenso->nivel_nuevo)->toBe('N0')
            ->and($descenso->esDescenso())->toBeTrue();
    });

    it('escala según los umbrales afinados en configuracion sin tocar código', function () {
        Configuracion::query()->where('clave', 'cartera.niveles.N2_dias')->update(['valor' => '10']);
        UmbralesCartera::refrescar();

        $cliente = crearClienteCartera();
        $factura = agregarFactura($cliente, -15, '400.00');

        EscaladorNiveles::recalcularTodo();

        expect($factura->fresh()->nivel_cobranza)->toBe('N2')
            ->and(Factura::query()->where('nivel_cobranza', 'N1')->count())->toBe(0);
    });

    it('procesa la cartera por lotes sin perder transiciones', function () {
        $cliente = crearClienteCartera();

        for ($i = 0; $i < 30; $i++) {
            agregarFactura($cliente, -10 - $i, '100.00');
        }

        $resumen = EscaladorNiveles::recalcularTodo();

        expect($resumen['procesadas'])->toBe(30)
            ->and($resumen['escaladas'])->toBe(30)
            ->and(TransicionNivel::query()->count())->toBe(30)
            ->and(Factura::query()->whereNull('fecha_calculo')->count())->toBe(0);
    });
});

describe('T2.2 · Comando cartera:recalcular-aging', function () {
    it('recalcula toda la cartera desde la consola', function () {
        $cliente = crearClienteCartera();
        agregarFactura($cliente, -45, '1000.00');
        agregarFactura($cliente, -20, '1000.00');

        $this->artisan('cartera:recalcular-aging')->assertSuccessful();

        expect(Factura::query()->where('nivel_cobranza', 'N2')->count())->toBe(1)
            ->and(Factura::query()->where('nivel_cobranza', 'N1')->count())->toBe(1)
            ->and(TransicionNivel::query()->count())->toBe(2);
    });

    it('puede limitarse a un cliente con --cliente', function () {
        $clienteA = crearClienteCartera(nombre: 'Cliente A');
        $clienteB = crearClienteCartera(nombre: 'Cliente B');
        agregarFactura($clienteA, -45);
        agregarFactura($clienteB, -45);

        $this->artisan('cartera:recalcular-aging', ['--cliente' => (string) $clienteA->id])->assertSuccessful();

        expect(TransicionNivel::query()->count())->toBe(1)
            ->and($clienteB->facturas()->first()->nivel_cobranza)->toBe('N0');
    });
});
