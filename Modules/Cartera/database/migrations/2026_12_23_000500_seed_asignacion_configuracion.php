<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Regla de reparto de la asignación masiva (Fase 4, T4.3, RF-ASI-03/06,
 * §8.7 del PLN: «externalizar las reglas de reparto en configuración»)
 * en la tabla `configuracion` de Seguridad: 'saldo' (equilibrar por
 * saldo gestionable, default) o 'cuentas' (equilibrar por número de
 * cuentas). Idempotente por clave (updateOrInsert) y reversible.
 */
if (! function_exists('nombreTablaRepartoFase4')) {
    function nombreTablaRepartoFase4(string $esquema, string $tabla): string
    {
        $driver = Schema::getConnection()->getDriverName();

        return $driver === 'sqlite' ? "{$esquema}_{$tabla}" : "{$esquema}.{$tabla}";
    }
}

return new class extends Migration
{
    public function up(): void
    {
        DB::table(nombreTablaRepartoFase4('seguridad', 'configuracion'))->updateOrInsert(
            ['clave' => 'cartera.asignacion.reparto'],
            [
                'valor' => 'saldo',
                'tipo' => 'string',
                'descripcion' => 'T4.3 (RF-ASI-03/06): regla de reparto de la asignación masiva (saldo|cuentas)',
                'created_at' => now(),
                'updated_at' => now(),
            ],
        );
    }

    public function down(): void
    {
        DB::table(nombreTablaRepartoFase4('seguridad', 'configuracion'))
            ->where('clave', 'cartera.asignacion.reparto')
            ->delete();
    }
};
