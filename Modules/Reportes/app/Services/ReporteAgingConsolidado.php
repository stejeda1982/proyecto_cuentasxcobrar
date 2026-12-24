<?php

declare(strict_types=1);

namespace Modules\Reportes\Services;

use Illuminate\Support\Collection;
use Modules\Cartera\Models\Factura;
use Modules\Cartera\Services\CalculadorAgingFacturas;

/**
 * Reporte de aging consolidado por cliente y nivel (Fase 5, T5.1,
 * RF-REP-01). Consolida la cartera gestionable (vigente|vencida) a
 * partir de las columnas denormalizadas por índice (T2.6, RF-CAR-06):
 * una fila por cliente con el saldo en cada bucket de aging vigente,
 * el nivel más avanzado del cliente y los agregados por nivel y por
 * bucket para la vista y la exportación (T5.3).
 *
 * Los umbrales de los buckets son los externalizados en
 * `configuracion` (UmbralesCartera, §6.4): afinarlos cambia el reporte
 * sin tocar código.
 */
class ReporteAgingConsolidado
{
    /**
     * Estructura completa del reporte: buckets vigentes, filas por
     * cliente, consolidado por nivel y totales.
     *
     * @return array{buckets: string[], filas: Collection, por_nivel: Collection, totales: array<string, float|int>}
     */
    public static function generar(string $nivel = '', string $buscar = ''): array
    {
        $buckets = CalculadorAgingFacturas::etiquetasBuckets();

        $filas = self::filasPorCliente($buckets, $nivel, $buscar);
        $porNivel = self::consolidadoPorNivel($nivel, $buscar);
        $totales = self::totales($buckets, $filas);

        return [
            'buckets' => $buckets,
            'filas' => $filas,
            'por_nivel' => $porNivel,
            'totales' => $totales,
        ];
    }

    /**
     * Filas del reporte: una por cliente con el saldo por bucket, el
     * nivel más avanzado de su cartera, el número de facturas y el
     * saldo total. Ordenado por saldo total descendente (lo más pesado
     * primero).
     *
     * @param  string[]  $buckets  Etiquetas vigentes de los buckets
     * @return Collection<int, array<string, mixed>>
     */
    public static function filasPorCliente(array $buckets, string $nivel = '', string $buscar = ''): Collection
    {
        $consulta = self::base($nivel, $buscar);

        $selecciones = [
            'cartera_facturas.cliente_id AS cliente_id',
            'cartera_clientes.nombre AS nombre',
            'COUNT(*) AS facturas',
            // Nivel más avanzado del cliente: el ordinal máximo de N0..N4.
            'MAX(CAST(substr(nivel_cobranza, 2) AS INTEGER)) AS nivel_ordinal',
        ];

        foreach ($buckets as $indice => $etiqueta) {
            $selecciones[] = "SUM(CASE WHEN cartera_facturas.bucket_aging = ? THEN cartera_facturas.saldo_pendiente ELSE 0 END) AS bucket_{$indice}";
        }

        $selecciones[] = 'SUM(cartera_facturas.saldo_pendiente) AS total';

        /** @var Collection<int, object> $filas */
        $filas = $consulta
            ->selectRaw(implode(', ', $selecciones), $buckets)
            ->groupBy('cartera_facturas.cliente_id', 'cartera_clientes.nombre')
            ->orderByDesc('total')
            ->get();

        return $filas->map(static function (object $fila) use ($buckets): array {
            $saldos = [];
            foreach ($buckets as $indice => $etiqueta) {
                $columna = "bucket_{$indice}";
                $saldos[$etiqueta] = (float) $fila->{$columna};
            }

            return [
                'cliente_id' => (int) $fila->cliente_id,
                'nombre' => (string) $fila->nombre,
                'nivel' => 'N'.$fila->nivel_ordinal,
                'facturas' => (int) $fila->facturas,
                'saldos' => $saldos,
                'total' => (float) $fila->total,
            ];
        });
    }

    /**
     * Consolidado por nivel de cobranza (RF-REP-01): clientes con
     * cartera en ese nivel, facturas y saldo total.
     *
     * @return Collection<int, array<string, float|int|string>>
     */
    public static function consolidadoPorNivel(string $nivel = '', string $buscar = ''): Collection
    {
        /** @var Collection<int, object> $filas */
        $filas = self::base($nivel, $buscar)
            ->selectRaw(
                'nivel_cobranza AS nivel, COUNT(DISTINCT cliente_id) AS clientes, COUNT(*) AS facturas, SUM(saldo_pendiente) AS total',
            )
            ->groupBy('nivel_cobranza')
            ->orderBy('nivel_cobranza')
            ->get();

        return $filas->map(static fn (object $fila): array => [
            'nivel' => (string) $fila->nivel,
            'clientes' => (int) $fila->clientes,
            'facturas' => (int) $fila->facturas,
            'total' => (float) $fila->total,
        ]);
    }

    /**
     * Totales del reporte: facturas y saldo por bucket más el total
     * general.
     *
     * @param  string[]  $buckets
     * @param  Collection<int, array<string, mixed>>  $filas
     * @return array<string, float|int>
     */
    public static function totales(array $buckets, Collection $filas): array
    {
        $totales = ['facturas' => 0, 'total' => 0.0];
        foreach ($buckets as $etiqueta) {
            $totales[$etiqueta] = 0.0;
        }

        foreach ($filas as $fila) {
            $totales['facturas'] += $fila['facturas'];
            $totales['total'] += $fila['total'];
            foreach ($buckets as $etiqueta) {
                $totales[$etiqueta] += $fila['saldos'][$etiqueta];
            }
        }

        return $totales;
    }

    /**
     * Base común de las consultas: cartera gestionable
     * (vigente|vencida, RF-CAR-05) con el cliente cargado, los filtros
     * de nivel y de búsqueda por nombre aplicados.
     */
    private static function base(string $nivel = '', string $buscar = '')
    {
        $consulta = Factura::query()
            ->join('cartera_clientes', 'cartera_clientes.id', '=', 'cartera_facturas.cliente_id')
            ->whereIn('cartera_facturas.estado', ['vigente', 'vencida']);

        if ($nivel !== '') {
            $consulta->where('cartera_facturas.nivel_cobranza', $nivel);
        }

        if ($buscar !== '') {
            $termino = '%'.$buscar.'%';
            // whereLike compila a ILIKE en PostgreSQL y LIKE en SQLite.
            $consulta->whereLike('cartera_clientes.nombre', $termino);
        }

        return $consulta;
    }
}
