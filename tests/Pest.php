<?php

declare(strict_types=1);
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Modules\Cartera\Models\Cliente;
use Modules\Cartera\Models\Cobranza;
use Modules\Cartera\Models\Factura;
use Modules\Cartera\Models\PromesaPago;
use Modules\Cartera\Models\SnapshotCartera;
use Modules\Seguridad\Models\Rol;
use Modules\Seguridad\Models\Usuario;
use Tests\TestCase;

pest()->extend(TestCase::class)
    ->use(RefreshDatabase::class)
    ->in('Feature', 'Unit');

/**
 * Helpers compartidos de las pruebas de las fases 1-5: creación de
 * clientes de cartera, cobranzas, facturas y promesas con fechas
 * relativas a hoy.
 */
function crearClienteCartera(float $limite = 10000.0, string $nombre = 'Cliente de prueba'): Cliente
{
    return Cliente::create([
        'nombre' => $nombre,
        'rfc' => 'TPE070801AAA',
        'limite_credito' => $limite,
        'activo' => true,
    ]);
}

/**
 * Agrega una cobranza al cliente. $diasMovimiento define la antigüedad del
 * movimiento y $diasVencimiento el vencimiento (negativo = ya vencido).
 */
function agregarCobranza(
    Cliente $cliente,
    int $diasMovimiento,
    string $monto,
    string $estado = 'pendiente',
    int $diasVencimiento = 30,
): Cobranza {
    return Cobranza::create([
        'cliente_id' => $cliente->id,
        'tipo_movimiento' => 'cobranza',
        'monto' => $monto,
        'fecha_vencimiento' => now()->addDays($diasVencimiento),
        'fecha_movimiento' => now()->subDays($diasMovimiento),
        'estado' => $estado,
    ]);
}

/**
 * Agrega una factura de cartera (Fase 2, RF-CAR-01). $diasVencimiento es
 * el vencimiento relativo a hoy (negativo = vencida hace ese número de
 * días); el estado inicial se deriva del signo salvo que se indique.
 */
function agregarFactura(
    Cliente $cliente,
    int $diasVencimiento,
    string $saldo = '1000.00',
    ?string $servicio = null,
    ?string $folio = null,
    ?string $estado = null,
): Factura {
    $folio ??= 'F-'.str_pad((string) random_int(1, 999999), 6, '0', STR_PAD_LEFT);

    return Factura::create([
        'cliente_id' => $cliente->id,
        'folio' => $folio,
        'folio_erp' => $folio,
        'servicio' => $servicio,
        'monto_total' => $saldo,
        'saldo_pendiente' => $saldo,
        'moneda' => 'MXN',
        'fecha_emision' => now()->addDays($diasVencimiento)->subDays(30)->toDateString(),
        'fecha_vencimiento' => now()->addDays($diasVencimiento)->toDateString(),
        'estado' => $estado ?? ($diasVencimiento < 0 ? 'vencida' : 'vigente'),
    ]);
}

/** Agrega una promesa de pago con fecha límite relativa a hoy. */
function agregarPromesa(
    Cliente $cliente,
    int $diasLimite,
    string $estado = 'activa',
    string $monto = '1000.00',
): PromesaPago {
    return PromesaPago::create([
        'cliente_id' => $cliente->id,
        'monto_prometido' => $monto,
        'fecha_promesa' => now(),
        'fecha_limite_cumplimiento' => now()->addDays($diasLimite),
        'estado' => $estado,
    ]);
}

/**
 * Agrega un snapshot de cartera (T1.11, insumo de los indicadores de
 * la Fase 5) para un cliente en una fecha dada.
 */
function agregarSnapshot(
    Carbon $fecha,
    Cliente $cliente,
    string $saldoTotal = '1000.00',
    string $saldoVencido = '0.00',
    string $tramo = '0-30',
    string $nivel = 'N0',
): SnapshotCartera {
    return SnapshotCartera::create([
        'fecha_snapshot' => $fecha->toDateString(),
        'cliente_id' => $cliente->id,
        'saldo_total' => $saldoTotal,
        'saldo_vencido' => $saldoVencido,
        'tramo_aging' => $tramo,
        'nivel_cobranza' => $nivel,
    ]);
}

/** Crea un usuario local con el rol dado (slug de la matriz del SRS). */
function crearUsuarioConRol(string $slug, ?string $usuario = null): Usuario
{
    $rol = Rol::query()->where('slug', $slug)->firstOrFail();

    return Usuario::create([
        'usuario' => $usuario ?? ($slug.'.'.random_int(1, 999999)),
        'nombre' => 'Usuario de prueba',
        'correo' => ($usuario ?? $slug.uniqid()).'@cxc.local',
        'password_hash' => 'x',
        'origen' => 'local',
        'rol_id' => $rol->id,
        'activo' => true,
    ]);
}
