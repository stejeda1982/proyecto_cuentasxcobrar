<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Umbrales operativos de la Fase 2 en la tabla `configuracion` de
 * Seguridad (§6.4 del PLN): los cortes de los buckets de aging por
 * factura (RF-CAR-01), las fronteras de los niveles N0-N4 (RF-CAR-02),
 * el guard de castigo (RF-CAR-05), el tamaño de página y el orden de
 * priorización de la bandeja (RF-CAR-03/08) se afinan sin tocar código.
 * Idempotente por clave (updateOrInsert) y reversible (down borra
 * solo las claves de esta fase).
 */
if (! function_exists('nombreTablaUmbralesFase2')) {
    function nombreTablaUmbralesFase2(string $esquema, string $tabla): string
    {
        $driver = Schema::getConnection()->getDriverName();

        return $driver === 'sqlite' ? "{$esquema}_{$tabla}" : "{$esquema}.{$tabla}";
    }
}

return new class extends Migration
{
    /**
     * @var array<int, array{clave: string, valor: string, tipo: string, descripcion: string}>
     */
    protected array $parametros = [
        ['clave' => 'cartera.aging.limite_b1', 'valor' => '30', 'tipo' => 'integer', 'descripcion' => 'RF-CAR-01: días máximos del bucket 0-30'],
        ['clave' => 'cartera.aging.limite_b2', 'valor' => '60', 'tipo' => 'integer', 'descripcion' => 'RF-CAR-01: días máximos del bucket 31-60'],
        ['clave' => 'cartera.aging.limite_b3', 'valor' => '90', 'tipo' => 'integer', 'descripcion' => 'RF-CAR-01: días máximos del bucket 61-90'],
        ['clave' => 'cartera.aging.limite_b4', 'valor' => '180', 'tipo' => 'integer', 'descripcion' => 'RF-CAR-01: días máximos del bucket 91-180'],
        ['clave' => 'cartera.niveles.N2_dias', 'valor' => '31', 'tipo' => 'integer', 'descripcion' => 'RF-CAR-02: días de vencida desde los que escala a N2'],
        ['clave' => 'cartera.niveles.N3_dias', 'valor' => '61', 'tipo' => 'integer', 'descripcion' => 'RF-CAR-02: días de vencida desde los que escala a N3'],
        ['clave' => 'cartera.niveles.N4_dias', 'valor' => '181', 'tipo' => 'integer', 'descripcion' => 'RF-CAR-02: días de vencida desde los que escala a N4'],
        ['clave' => 'cartera.estados.dias_castigo', 'valor' => '180', 'tipo' => 'integer', 'descripcion' => 'RF-CAR-05: días mínimos de vencida para poder castigar una factura'],
        ['clave' => 'cartera.bandeja.por_pagina', 'valor' => '20', 'tipo' => 'integer', 'descripcion' => 'RF-CAR-03: tamaño de página de la bandeja priorizada'],
        ['clave' => 'cartera.bandeja.orden', 'valor' => '["nivel","dias","saldo"]', 'tipo' => 'json', 'descripcion' => 'RF-CAR-08: criterios de priorización en secuencia (nivel|dias|saldo|folio|vencimiento)'],
    ];

    public function up(): void
    {
        foreach ($this->parametros as $parametro) {
            DB::table(nombreTablaUmbralesFase2('seguridad', 'configuracion'))->updateOrInsert(
                ['clave' => $parametro['clave']],
                [
                    'valor' => $parametro['valor'],
                    'tipo' => $parametro['tipo'],
                    'descripcion' => $parametro['descripcion'],
                    'created_at' => now(),
                    'updated_at' => now(),
                ],
            );
        }
    }

    public function down(): void
    {
        DB::table(nombreTablaUmbralesFase2('seguridad', 'configuracion'))
            ->where('clave', 'like', 'cartera.%')
            ->delete();
    }
};
