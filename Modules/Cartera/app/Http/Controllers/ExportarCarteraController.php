<?php

declare(strict_types=1);

namespace Modules\Cartera\Http\Controllers;

use Illuminate\Http\Request;
use Illuminate\Routing\Controller;
use Modules\Cartera\Models\Factura;
use Modules\Cartera\Services\CalculadorAgingFacturas;
use Modules\Cartera\Services\ConsultaBandeja;
use Modules\Cartera\Services\ExportadorCartera;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * Descarga de la cartera filtrada en CSV (Fase 2, T2.7, RF-CAR-07,
 * criterio 6.6.5): aplica exactamente los filtros vigentes de la
 * bandeja (nivel, bucket, búsqueda) y entrega el archivo adjunto con
 * la misma priorización, de modo que lo exportado es lo que el
 * especialista ve en pantalla.
 */
class ExportarCarteraController extends Controller
{
    public function __invoke(Request $request): StreamedResponse
    {
        $nivel = (string) $request->query('nivel', '');
        $bucket = (string) $request->query('bucket', '');
        $buscar = trim((string) $request->query('buscar', ''));

        $csv = ExportadorCartera::csv(
            ConsultaBandeja::consulta(
                in_array($nivel, Factura::NIVELES, true) ? $nivel : '',
                in_array($bucket, CalculadorAgingFacturas::etiquetasBuckets(), true) ? $bucket : '',
                $buscar,
            )->get(),
        );

        return response()->streamDownload(
            fn () => print $csv,
            'cartera-'.now()->format('Ymd-His').'.csv',
            ['Content-Type' => 'text/csv; charset=UTF-8'],
        );
    }
}
