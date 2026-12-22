<?php

declare(strict_types=1);

namespace Modules\Cartera\Services;

use Carbon\CarbonInterface;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Modules\Cartera\Models\Cliente;
use Modules\Cartera\Models\PromesaPago;
use Modules\Seguridad\Models\Usuario;
use RuntimeException;

/**
 * Seguimiento y alertas de promesas de pago (Fase 3, T3.4, RF-COB-05):
 * las promesas activas vencidas sin cumplimiento se marcan incumplidas
 * en el pase de seguimiento, se puede registrar su cumplimiento real o
 * renegociarlas con una nueva fecha límite, y cada promesa vencida sin
 * cumplir genera una alerta visible (criterio de aceptación de la fase).
 */
class GestorPromesas
{
    /**
     * Pase de seguimiento: marcar incumplidas las promesas activas cuyo
     * límite de cumplimiento ya venció. Devuelve cuántas pasaron.
     */
    public static function marcarIncumplidas(): int
    {
        $vencidas = PromesaPago::query()
            ->where('estado', 'activa')
            ->where('fecha_limite_cumplimiento', '<', now()->toDateString())
            ->get();

        if ($vencidas->isEmpty()) {
            return 0;
        }

        return DB::transaction(function () use ($vencidas): int {
            PromesaPago::query()
                ->whereIn('id', $vencidas->pluck('id'))
                ->update(['estado' => 'incumplida']);

            return $vencidas->count();
        });
    }

    /**
     * Registrar el cumplimiento real de una promesa (activa o ya
     * incumplida por atraso): fija fecha real y referencia del pago.
     */
    public static function registrarCumplimiento(PromesaPago $promesa, Usuario $usuario, ?CarbonInterface $fechaReal = null, ?string $referencia = null): PromesaPago
    {
        if (! in_array($promesa->estado, ['activa', 'incumplida'], true)) {
            throw new RuntimeException('Solo una promesa activa o incumplida puede cumplirse.');
        }

        $promesa->estado = 'cumplida';
        $promesa->fecha_cumplimiento_real = $fechaReal ?? now();

        if ($referencia !== null && $referencia !== '') {
            $promesa->referencia = $referencia;
        }

        $promesa->usuario_id = $usuario->id;
        $promesa->save();

        return $promesa;
    }

    /**
     * Renegociar una promesa incumplida: la original queda como
     * «renegociada» (historia intacta) y nace una nueva promesa activa
     * con la nueva fecha límite acordada.
     */
    public static function renegociar(PromesaPago $promesa, CarbonInterface $nuevoLimite, Usuario $usuario, ?string $motivo = null): PromesaPago
    {
        if ($promesa->estado !== 'incumplida') {
            throw new RuntimeException('Solo una promesa incumplida puede renegociarse.');
        }

        return DB::transaction(function () use ($promesa, $nuevoLimite, $usuario, $motivo) {
            $promesa->estado = 'renegociada';
            $promesa->usuario_id = $usuario->id;

            if ($motivo !== null && $motivo !== '') {
                $promesa->descripcion = $motivo;
            }

            $promesa->save();

            return PromesaPago::create([
                'cliente_id' => $promesa->cliente_id,
                'monto_prometido' => $promesa->monto_prometido,
                'moneda' => $promesa->moneda,
                'fecha_promesa' => now()->toDateString(),
                'fecha_limite_cumplimiento' => $nuevoLimite->toDateString(),
                'estado' => 'activa',
                'descripcion' => $motivo,
                'usuario_id' => $usuario->id,
            ]);
        });
    }

    /**
     * Alertas de promesas vencidas sin cumplir de un cliente
     * (criterio de la fase: la alerta debe ser visible).
     *
     * @return Collection<int, array{promesa_id:int, monto:float, dias_vencidos:int, estado:string}>
     */
    public static function alertasDe(Cliente $cliente): Collection
    {
        return $cliente->promesasPago()
            ->whereIn('estado', ['activa', 'incumplida'])
            ->where('fecha_limite_cumplimiento', '<', now()->toDateString())
            ->orderBy('fecha_limite_cumplimiento')
            ->get()
            ->map(fn (PromesaPago $promesa): array => [
                'promesa_id' => $promesa->id,
                'monto' => (float) $promesa->monto_prometido,
                'dias_vencidos' => abs((int) round(now()->diffInDays($promesa->fecha_limite_cumplimiento))),
                'estado' => $promesa->estado,
            ]);
    }

    /**
     * Todas las alertas de la cartera (vista del supervisor).
     */
    public static function alertas(): Collection
    {
        return PromesaPago::query()
            ->with('cliente')
            ->whereIn('estado', ['activa', 'incumplida'])
            ->where('fecha_limite_cumplimiento', '<', now()->toDateString())
            ->orderBy('fecha_limite_cumplimiento')
            ->get();
    }
}
