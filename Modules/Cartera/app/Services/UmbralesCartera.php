<?php

declare(strict_types=1);

namespace Modules\Cartera\Services;

use Modules\Seguridad\Models\Configuracion;

/**
 * Umbrales operativos del módulo Cartera (Fase 2, §6.4 del PLN).
 *
 * Los cortes de los buckets de aging (RF-CAR-01), las fronteras de los
 * niveles N0-N4 (RF-CAR-02), el guard de castigo (RF-CAR-05) y la
 * priorización de la bandeja (RF-CAR-08) no viven en el código: se leen
 * de la tabla `configuracion` de Seguridad con valores por defecto de
 * negocio, de modo que la administración pueda afinarlos sin desplegar.
 * La lectura se cachea por petición (o por corrida de comando) y se
 * invalida con refrescar().
 */
class UmbralesCartera
{
    /**
     * Valores por defecto de negocio: se usan cuando la clave no existe
     * aún en `configuracion`.
     *
     * @var array<string, int>
     */
    protected const PREDETERMINADOS = [
        'cartera.aging.limite_b1' => 30, // bucket 0-30
        'cartera.aging.limite_b2' => 60, // bucket 31-60
        'cartera.aging.limite_b3' => 90, // bucket 61-90
        'cartera.aging.limite_b4' => 180, // bucket 91-180
        'cartera.niveles.N2_dias' => 31, // N2 desde los 31 días de vencida
        'cartera.niveles.N3_dias' => 61, // N3 desde los 61 días de vencida
        'cartera.niveles.N4_dias' => 181, // N4 desde los 181 días de vencida
        'cartera.estados.dias_castigo' => 180, // RF-CAR-05: antigüedad mínima para castigar
        'cartera.bandeja.por_pagina' => 20, // RF-CAR-03: tamaño de página
    ];

    /** @var array<string, mixed>|null */
    protected static ?array $cache = null;

    /** Invalidar la caché por petición (pruebas y afinamiento en caliente). */
    public static function refrescar(): void
    {
        self::$cache = null;
    }

    /** Valor entero de un umbral (o su predeterminado si no existe). */
    public static function entero(string $clave): int
    {
        $valores = self::todos();

        return (int) ($valores[$clave] ?? self::PREDETERMINADOS[$clave] ?? 0);
    }

    /**
     * Umbrales vigentes: los guardados en `configuracion` mandan sobre
     * los predeterminados; las claves enteras se tipan y el resto (p.
     * ej. el json de orden de la bandeja) se entrega como texto.
     *
     * @return array<string, mixed>
     */
    public static function todos(): array
    {
        if (self::$cache !== null) {
            return self::$cache;
        }

        $valores = self::PREDETERMINADOS;

        $guardados = Configuracion::query()
            ->where('clave', 'like', 'cartera.%')
            ->pluck('valor', 'clave')
            ->all();

        foreach ($guardados as $clave => $valor) {
            if (array_key_exists($clave, self::PREDETERMINADOS)) {
                $valores[$clave] = (int) $valor;
            } else {
                $valores[$clave] = (string) $valor;
            }
        }

        return self::$cache = $valores;
    }

    /**
     * Orden de priorización de la bandeja (RF-CAR-08): criterios a
     * aplicar en secuencia, guardado como json en la clave
     * `cartera.bandeja.orden` (p. ej. ["nivel","dias","saldo"]).
     *
     * @return string[]
     */
    public static function ordenBandeja(): array
    {
        $orden = self::todos()['cartera.bandeja.orden'] ?? null;
        $criterios = is_string($orden) ? json_decode($orden, true) : null;

        if (! is_array($criterios)) {
            return ['nivel', 'dias', 'saldo'];
        }

        $validos = ['nivel', 'dias', 'saldo', 'folio', 'vencimiento'];
        $seleccion = [];

        foreach ($criterios as $criterio) {
            if (is_string($criterio) && in_array($criterio, $validos, true)) {
                $seleccion[] = $criterio;
            }
        }

        return $seleccion === [] ? ['nivel', 'dias', 'saldo'] : $seleccion;
    }

    /**
     * Regla de reparto de la asignación masiva (Fase 4, T4.3, RF-ASI-03/06):
     * 'saldo' (equilibrar por saldo gestionable, default) o 'cuentas'
     * (equilibrar por número de cuentas), externalizada en la clave
     * `cartera.asignacion.reparto` — el reparto se afina sin tocar código.
     */
    public static function reglaReparto(): string
    {
        $regla = self::todos()['cartera.asignacion.reparto'] ?? null;

        return is_string($regla) && in_array($regla, ['saldo', 'cuentas'], true) ? $regla : 'saldo';
    }
}
