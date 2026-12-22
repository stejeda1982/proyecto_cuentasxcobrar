<?php

declare(strict_types=1);

namespace Modules\Cartera\Services;

use Illuminate\Support\Collection;
use Modules\Cartera\Models\Factura;

/**
 * Exportación de la cartera priorizada a CSV (Fase 2, T2.7, RF-CAR-07,
 * criterio 6.6.5): genera el archivo con la cartera filtrada sin
 * errores, con las mismas columnas de la bandeja (T2.3).
 *
 * El CSV lleva BOM UTF-8 para que Excel lo abra con acentos correctos,
 * fechas en Y-m-d y saldo con punto decimal; las filas usan el aging
 * denormalizado vigente (lo mismo que se muestra en la bandeja).
 */
class ExportadorCartera
{
    /** Encabezados del archivo, en el orden de las columnas. */
    public const ENCABEZADOS = [
        'Folio', 'Cliente', 'Servicio', 'Emisión', 'Vencimiento',
        'Días vencidos', 'Bucket', 'Nivel', 'Estado', 'Saldo pendiente',
    ];

    /**
     * Generar el contenido CSV de la cartera dada.
     *
     * @param  Collection<int, Factura>|iterable<Factura>  $facturas
     */
    public static function csv(Collection|iterable $facturas): string
    {
        $recurso = fopen('php://temp', 'r+');

        fwrite($recurso, "\xEF\xBB\xBF"); // BOM UTF-8 para Excel
        fputcsv($recurso, self::ENCABEZADOS);

        foreach ($facturas as $factura) {
            fputcsv($recurso, [
                $factura->folio,
                $factura->cliente->nombre ?? '',
                $factura->servicio ?? '',
                $factura->fecha_emision->format('Y-m-d'),
                $factura->fecha_vencimiento->format('Y-m-d'),
                $factura->dias_vencidos,
                $factura->bucket_aging,
                $factura->nivel_cobranza,
                $factura->estado,
                number_format((float) $factura->saldo_pendiente, 2, '.', ''),
            ]);
        }

        rewind($recurso);
        $contenido = (string) stream_get_contents($recurso);
        fclose($recurso);

        return $contenido;
    }
}
