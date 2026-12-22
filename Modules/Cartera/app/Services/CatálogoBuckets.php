<?php

declare(strict_types=1);

namespace Modules\Cartera\Services;

use Modules\Seguridad\Models\Configuracion;

/**
 * Catálogo de buckets de aging y umbrales de niveles N0-N4 (T2.1, T2.2).
 *
 * PLN §6.4: «estos umbrales se externalizan en catálogos configurables
 * (configuracion) para no requerir cambios de código al afinarlos». Los
 * límites por defecto (30/60/90/180 días) son los del SRS (RF-CAR-01) y
 * del plan (0-30, 31-60, 61-90, 91-180, +180); cada límite se lee de
 * seguridad.configuracion con la clave «cartera.aging.<límite>» y cae al
 * valor por defecto si no está afinado.
 */
class CatálogoBuckets
{
    /** Buckets en orden de antigüedad creciente (RF-CAR-01). */
    public const BUCKETS = ['corriente', '0-30', '31-60', '61-90', '91-180', '+180'];

    /** @var array<int<0, max>, int>|null Cache en memoria de los umbrales leídos. */
    protected static ?array $umbralesCache = null;

    /** Límites por defecto (días vencidos) de cada corte del aging. */
    public const DEFECTO = [
        'limite_30' => 30,
        'limite_60' => 60,
        'limite_90' => 90,
        'limite_180' => 180,
    ];

    /**
     * Bucket de aging para una cantidad de días vencidos.
     *
     * @param  int  $dias  Días desde el vencimiento (negativo = por vencer)
     */
    public static function bucket(int $dias): string
    {
        // Día 0 (vence hoy) sigue siendo corriente: la antigüedad vencida
        // empieza a contar al día siguiente del vencimiento (criterio del
        // SRF del snapshot de la Fase 1: tramo «corriente» con <= 0 días).
        if ($dias <= 0) {
            return 'corriente';
        }

        [$l30, $l60, $l90, $l180] = array_values(self::umbrales());

        return match (true) {
            $dias <= $l30 => '0-30',
            $dias <= $l60 => '31-60',
            $dias <= $l90 => '61-90',
            $dias <= $l180 => '91-180',
            default => '+180',
        };
    }

    /**
     * Umbrales leídos de configuracion (con cache en memoria por request).
     *
     * @return array{0: int, 1: int, 2: int, 3: int} límites 30/60/90/180
     */
    public static function umbrales(): array
    {
        if (self::$umbralesCache !== null) {
            return self::$umbralesCache;
        }

        $leidos = [];
        foreach (array_keys(self::DEFECTO) as $clave) {
            $fila = Configuracion::query()
                ->where('clave', 'cartera.aging.'.$clave)
                ->first();

            if ($fila !== null && is_numeric($fila->valor) && (int) $fila->valor >= 0) {
                $leidos[$clave] = (int) $fila->valor;
            }
        }

        return self::$umbralesCache = array_values(array_replace(self::DEFECTO, $leidos));
    }

    /** Limpiar la cache (tests, cambio de umbrales en caliente). */
    public static function limpiarCache(): void
    {
        self::$umbralesCache = null;
    }
}
