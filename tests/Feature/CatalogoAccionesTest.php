<?php

declare(strict_types=1);

use Illuminate\Support\Carbon;
use Modules\Cartera\Models\AccionCobranza;
use Modules\Cartera\Models\TipoAccionCobranza;
use Modules\Cartera\Services\EscaladorNiveles;
use Modules\Cartera\Services\LineaTiempoCliente;
use Modules\Cartera\Services\RegistradorAcciones;
use Modules\Seguridad\Database\Seeders\SeguridadDatabaseSeeder;
use Modules\Seguridad\Models\Usuario;

/**
 * Fase 3 — T3.1 (RF-COB-01) y T3.2 (RF-COB-02/03): catálogo
 * administrable de acciones de cobranza, registro con trazabilidad
 * completa (quién, cuándo, con qué resultado) y la línea de tiempo
 * unificada del cliente. Criterio de aceptación de la fase: la acción
 * registrada aparece en la línea de tiempo con usuario y fecha.
 */
beforeEach(function () {
    $this->seed(SeguridadDatabaseSeeder::class);
});

describe('T3.1 · Catálogo administrable de acciones', function () {
    it('siembra el catálogo con los tipos base activos y ordenados', function () {
        $catalogo = TipoAccionCobranza::catalogo();

        expect($catalogo->pluck('clave')->all())->toBe(['llamada', 'email', 'carta', 'sms', 'visita', 'escalacion'])
            ->and($catalogo->every(fn (TipoAccionCobranza $tipo) => $tipo->activo))->toBeTrue()
            ->and(TipoAccionCobranza::porClave('llamada')->nombre)->toBe('Llamada de cobranza');
    });

    it('apagar un tipo del catálogo lo retira de los selectores sin borrar historia', function () {
        TipoAccionCobranza::query()->where('clave', 'sms')->update(['activo' => false]);

        expect(TipoAccionCobranza::catalogo()->pluck('clave'))->not->toContain('sms')
            ->and(TipoAccionCobranza::query()->where('clave', 'sms')->first()->esUsable())->toBeFalse();
    });

    it('la plantilla del catálogo se personaliza con el nombre del cliente', function () {
        $cliente = crearClienteCartera(nombre: 'Distribuidora Aurea');

        expect(TipoAccionCobranza::porClave('llamada')->plantilla($cliente))
            ->toContain('Llamada a Distribuidora Aurea');
    });
});

describe('T3.2 · Registro de acciones con trazabilidad', function () {
    it('registra una acción pendiente con plantilla, usuario y fecha', function () {
        $especialista = Usuario::query()->where('usuario', 'especialista')->first();
        $cliente = crearClienteCartera(nombre: 'Comercializadora del Bajío');

        $accion = RegistradorAcciones::registrar($cliente, 'llamada', Carbon::parse('2026-12-24 09:00'), $especialista);

        expect($accion->estado)->toBe('pendiente')
            ->and($accion->usuario_id)->toBe($especialista->id)
            ->and($accion->descripcion)->toContain('Llamada a Comercializadora del Bajío')
            ->and($accion->fecha_programada->format('Y-m-d H:i'))->toBe('2026-12-24 09:00')
            ->and($accion->fecha_realizacion)->toBeNull();
    });

    it('rechaza tipos desconocidos del catálogo', function () {
        $especialista = Usuario::query()->where('usuario', 'especialista')->first();
        $cliente = crearClienteCartera();

        RegistradorAcciones::registrar($cliente, 'telegrama', now(), $especialista);
    })->throws(InvalidArgumentException::class);

    it('rechaza tipos apagados del catálogo', function () {
        TipoAccionCobranza::query()->where('clave', 'carta')->update(['activo' => false]);

        $especialista = Usuario::query()->where('usuario', 'especialista')->first();
        $cliente = crearClienteCartera();

        RegistradorAcciones::registrar($cliente, 'carta', now(), $especialista);
    })->throws(InvalidArgumentException::class);

    it('realizar la acción fija fecha real, resultado y monto', function () {
        $especialista = Usuario::query()->where('usuario', 'especialista')->first();
        $cliente = crearClienteCartera();
        $accion = RegistradorAcciones::registrar($cliente, 'llamada', now()->subDay(), $especialista);

        RegistradorAcciones::realizar($accion, $especialista, ['resultado' => 'pago_aceptado', 'monto_cobrado' => '500.00']);

        $accion->refresh();

        expect($accion->estado)->toBe('realizada')
            ->and($accion->fecha_realizacion)->not->toBeNull()
            ->and($accion->resultado)->toBe('pago_aceptado')
            ->and((float) $accion->monto_cobrado)->toBe(500.0)
            ->and(AccionCobranza::query()->where('estado', 'pendiente')->count())->toBe(0);
    });

    it('exige resultado al realizar la acción', function () {
        $especialista = Usuario::query()->where('usuario', 'especialista')->first();
        $cliente = crearClienteCartera();
        $accion = RegistradorAcciones::registrar($cliente, 'email', now(), $especialista);

        RegistradorAcciones::realizar($accion, $especialista);
    })->throws(InvalidArgumentException::class);

    it('respetar la bandera requiere_monto del catálogo', function () {
        TipoAccionCobranza::query()->where('clave', 'visita')->update(['requiere_monto' => true]);
        $especialista = Usuario::query()->where('usuario', 'especialista')->first();
        $cliente = crearClienteCartera();
        $accion = RegistradorAcciones::registrar($cliente, 'visita', now(), $especialista);

        RegistradorAcciones::realizar($accion, $especialista, ['resultado' => 'compromiso']);
    })->throws(InvalidArgumentException::class);

    it('postergar una acción pendiente deja el motivo y el responsable', function () {
        $especialista = Usuario::query()->where('usuario', 'especialista')->first();
        $cliente = crearClienteCartera();
        $accion = RegistradorAcciones::registrar($cliente, 'llamada', now(), $especialista);

        RegistradorAcciones::cerrar($accion, $especialista, 'postergada', 'El cliente pidió llamar la próxima semana.');

        $accion->refresh();

        expect($accion->estado)->toBe('postergada')
            ->and($accion->descripcion)->toContain('próxima semana')
            ->and($accion->fecha_realizacion)->toBeNull();
    });
});

describe('T3.2 · Línea de tiempo del cliente', function () {
    it('muestra la acción registrada con usuario y fecha (criterio de la fase)', function () {
        $especialista = Usuario::query()->where('usuario', 'especialista')->first();
        $cliente = crearClienteCartera(nombre: 'Industrias del Norte');

        $accion = RegistradorAcciones::registrar($cliente, 'llamada', now()->subDay(), $especialista);
        RegistradorAcciones::realizar($accion, $especialista, ['resultado' => 'compromiso']);

        $accionEvento = LineaTiempoCliente::secuencia($cliente)->firstWhere('tipo', 'accion');

        expect($accionEvento)->not->toBeNull()
            ->and($accionEvento['usuario'])->toBe('Especialista Comercial')
            ->and($accionEvento['fecha'])->toBeInstanceOf(Carbon::class)
            ->and($accionEvento['titulo'])->toContain('Realizada')
            ->and($accionEvento['detalle'])->toContain('resultado: compromiso');
    });

    it('unifica acciones, cobranzas, promesas y escaladas en orden descendente', function () {
        $especialista = Usuario::query()->where('usuario', 'especialista')->first();
        $cliente = crearClienteCartera(nombre: 'Hoteles del Centro');

        agregarCobranza($cliente, 30, '1200.00', 'pagado', 30);
        agregarPromesa($cliente, -5, 'activa', '3000.00'); // vencida sin cumplir (alerta en T3.4)
        agregarFactura($cliente, -45, '2000.00', null, 'FAC-T3');
        EscaladorNiveles::recalcularTodo(); // genera la escalada N0→N2 de FAC-T3
        RegistradorAcciones::registrar($cliente, 'email', now()->addHour(), $especialista);

        $eventos = LineaTiempoCliente::secuencia($cliente);

        $tipos = $eventos->pluck('tipo')->all();

        expect($tipos)->toContain('accion')
            ->and($tipos)->toContain('cobranza')
            ->and($tipos)->toContain('promesa')
            ->and($tipos)->toContain('escalada')
            ->and($eventos->first()['tipo'])->toBe('accion');

        $fechas = $eventos->pluck('fecha')->map(fn (Carbon $fecha) => $fecha->getTimestamp())->all();
        $ordenadas = $fechas;
        rsort($ordenadas);

        expect($fechas)->toBe($ordenadas)
            ->and($eventos->firstWhere('tipo', 'escalada')['titulo'])->toContain('N0 → N2');
    });
});
