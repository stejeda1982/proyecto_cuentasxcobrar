<?php

declare(strict_types=1);

namespace Modules\Reportes\Services;

use Barryvdh\DomPDF\Facade\Pdf;
use Illuminate\Support\Collection;
use PhpOffice\PhpSpreadsheet\Cell\Coordinate;
use PhpOffice\PhpSpreadsheet\Spreadsheet;
use PhpOffice\PhpSpreadsheet\Writer\Xlsx;

/**
 * Exportación de reportes a PDF y XLSX (Fase 5, T5.3, RF-REP-04).
 *
 * El XLSX usa PhpSpreadsheet (nativo de Excel, con formatos numéricos)
 * y el PDF se genera con DomPDF desde una vista Blade en orientación
 * horizontal. Ambos formatos comparten la MISMA estructura de datos
 * que las páginas Livewire (ReporteAgingConsolidado y
 * CalculadorIndicadoresHistoricos), de modo que el archivo descargado
 * refleje exactamente lo que el usuario ve (misma semántica que la
 * exportación de cartera de la Fase 2, criterio 6.6.5).
 */
class ExportadorReportes
{
    /**
     * Reporte de aging consolidado en formato XLSX: hoja «Aging» con
     * filas por cliente y fila de totales, hoja «Por nivel» con el
     * consolidado por nivel de cobranza.
     *
     * @param  array{buckets: string[], filas: Collection, por_nivel: Collection, totales: array<string, float|int>}  $aging
     */
    public static function xlsxAging(array $aging): string
    {
        $libro = new Spreadsheet;
        $hoja = $libro->getActiveSheet();
        $hoja->setTitle('Aging consolidado');

        $encabezado = ['Cliente', 'Nivel', 'Facturas', ...$aging['buckets'], 'Total'];
        $hoja->fromArray($encabezado, null, 'A1');
        $hoja->getStyle('A1:'.self::columnaFinal($encabezado).'1')->getFont()->setBold(true);

        $fila = 2;
        foreach ($aging['filas'] as $filaDatos) {
            $hoja->fromArray([
                $filaDatos['nombre'],
                $filaDatos['nivel'],
                $filaDatos['facturas'],
                ...array_values($filaDatos['saldos']),
                $filaDatos['total'],
            ], null, 'A'.$fila);

            self::formatoMoneda($hoja, 'D'.$fila, self::columnaFinal($encabezado).$fila);
            $fila++;
        }

        $totales = $aging['totales'];
        $hoja->fromArray([
            'TOTAL',
            '',
            $totales['facturas'],
            ...array_map(static fn (string $etiqueta): float => (float) $totales[$etiqueta], $aging['buckets']),
            (float) $totales['total'],
        ], null, 'A'.$fila);

        self::formatoMoneda($hoja, 'D'.$fila, self::columnaFinal($encabezado).$fila);
        $hoja->getStyle('A'.$fila.':'.self::columnaFinal($encabezado).$fila)->getFont()->setBold(true);
        self::anchos($hoja, [42, 8, 10], 'D', count($aging['buckets']) + 1);

        $hojaNivel = $libro->createSheet();
        $hojaNivel->setTitle('Por nivel');
        $hojaNivel->fromArray(['Nivel', 'Clientes', 'Facturas', 'Saldo total'], null, 'A1');
        $hojaNivel->getStyle('A1:D1')->getFont()->setBold(true);

        $fila = 2;
        foreach ($aging['por_nivel'] as $nivelDatos) {
            $hojaNivel->fromArray(
                [$nivelDatos['nivel'], $nivelDatos['clientes'], $nivelDatos['facturas'], $nivelDatos['total']],
                null,
                'A'.$fila,
            );
            $hojaNivel->getStyle('D'.$fila)->getNumberFormat()->setFormatCode('#,##0.00');
            $fila++;
        }

        self::anchos($hojaNivel, [10, 12, 10, 16], 'D', 0);

        return self::guardar($libro);
    }

    /**
     * Indicadores DSO y CEI en formato XLSX: hoja «DSO» con la serie
     * por fecha y hoja «CEI» con la serie mensual.
     *
     * @param  Collection  $serieDso
     * @param  Collection  $serieCei
     */
    public static function xlsxIndicadores($serieDso, $serieCei, float $dsoActual, float $ceiActual): string
    {
        $libro = new Spreadsheet;
        $ventana = (int) config('reportes.dso.ventana_dias', 30);
        $hojaDso = $libro->getActiveSheet();
        $hojaDso->setTitle('DSO');

        $hojaDso->fromArray(['DSO actual (días)', $dsoActual], null, 'A1');
        $hojaDso->getStyle('A1')->getFont()->setBold(true);
        $hojaDso->fromArray(['Fecha snapshot', 'Saldo total', "Facturado {$ventana} días", 'DSO (días)'], null, 'A3');
        $hojaDso->getStyle('A3:D3')->getFont()->setBold(true);

        $fila = 4;
        foreach ($serieDso as $punto) {
            $hojaDso->fromArray(
                [$punto['fecha'], $punto['saldo_total'], $punto['facturado_ventana'], $punto['dso']],
                null,
                'A'.$fila,
            );
            $hojaDso->getStyle('B'.$fila.':D'.$fila)->getNumberFormat()->setFormatCode('#,##0.0');
            $fila++;
        }

        self::anchos($hojaDso, [16, 14, 20, 12], 'D', 0);

        $hojaCei = $libro->createSheet();
        $hojaCei->setTitle('CEI');

        $hojaCei->fromArray(['CEI actual (%)', $ceiActual], null, 'A1');
        $hojaCei->getStyle('A1')->getFont()->setBold(true);
        $hojaCei->fromArray(['Mes', 'Saldo de apertura', 'Cobrado en el mes', 'CEI (%)'], null, 'A3');
        $hojaCei->getStyle('A3:D3')->getFont()->setBold(true);

        $fila = 4;
        foreach ($serieCei as $punto) {
            $hojaCei->fromArray(
                [$punto['mes'], $punto['apertura'], $punto['cobrado'], $punto['cei']],
                null,
                'A'.$fila,
            );
            $hojaCei->getStyle('B'.$fila.':C'.$fila)->getNumberFormat()->setFormatCode('#,##0.00');
            $fila++;
        }

        self::anchos($hojaCei, [10, 18, 18, 10], 'D', 0);

        return self::guardar($libro);
    }

    /**
     * Reporte de aging consolidado en PDF (orientación horizontal).
     *
     * @param  array{buckets: string[], filas: Collection, por_nivel: Collection, totales: array<string, float|int>}  $aging
     */
    public static function pdfAging(array $aging): string
    {
        return Pdf::loadView('reportes::pdf.reporte-aging', ['aging' => $aging])
            ->setPaper('a4', 'landscape')
            ->output();
    }

    /**
     * Indicadores DSO y CEI en PDF (orientación horizontal).
     *
     * @param  Collection  $serieDso
     * @param  Collection  $serieCei
     */
    public static function pdfIndicadores($serieDso, $serieCei, float $dsoActual, float $ceiActual): string
    {
        return Pdf::loadView('reportes::pdf.indicadores', [
            'serieDso' => $serieDso,
            'serieCei' => $serieCei,
            'dsoActual' => $dsoActual,
            'ceiActual' => $ceiActual,
            'ventana' => (int) config('reportes.dso.ventana_dias', 30),
        ])
            ->setPaper('a4', 'landscape')
            ->output();
    }

    /**
     * Nombre de archivo para la descarga: reporte_<tipo>_<fecha>.<ext>.
     */
    public static function nombreArchivo(string $tipo, string $formato): string
    {
        return 'reporte_'.$tipo.'_'.now()->format('Ymd_His').'.'.$formato;
    }

    /**
     * Guardar el libro en memoria y devolver sus bytes.
     */
    private static function guardar(Spreadsheet $libro): string
    {
        $ruta = tempnam(sys_get_temp_dir(), 'cxc_xlsx_');
        (new Xlsx($libro))->save($ruta);
        $contenido = (string) file_get_contents((string) $ruta);
        unlink((string) $ruta);
        $libro->disconnectWorksheets();

        return $contenido;
    }

    /**
     * Letra de la última columna del encabezado dado.
     *
     * @param  string[]  $encabezado
     */
    private static function columnaFinal(array $encabezado): string
    {
        return Coordinate::stringFromColumnIndex(count($encabezado));
    }

    /**
     * Formato numérico de moneda para un rango de celdas.
     */
    private static function formatoMoneda($hoja, string $desde, string $hasta): void
    {
        $hoja->getStyle($desde.':'.$hasta)->getNumberFormat()->setFormatCode('#,##0.00');
    }

    /**
     * Anchos de columna iniciales (A-C fijos y las siguientes con el
     * mismo ancho); con $extraColumnasPosteriores se cubren las columnas
     * de buckets/total.
     *
     * @param  int[]  $anchos
     */
    private static function anchos($hoja, array $anchos, string $desde, int $extraColumnasPosteriores): void
    {
        foreach ($anchos as $indice => $ancho) {
            $columna = Coordinate::stringFromColumnIndex($indice + 1);
            $hoja->getColumnDimension($columna)->setWidth($ancho);
        }

        $inicioExtra = Coordinate::columnIndexFromString($desde);
        for ($i = 0; $i < $extraColumnasPosteriores; $i++) {
            $columna = Coordinate::stringFromColumnIndex($inicioExtra + $i);
            $hoja->getColumnDimension($columna)->setWidth(14);
        }
    }
}
