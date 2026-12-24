<?php

declare(strict_types=1);

namespace Modules\Reportes\Http\Controllers;

use Illuminate\Http\Request;
use Illuminate\Routing\Controller;
use Modules\Reportes\Services\CalculadorIndicadoresHistoricos;
use Modules\Reportes\Services\ExportadorReportes;
use Modules\Reportes\Services\ReporteAgingConsolidado;
use Symfony\Component\HttpFoundation\Response;

/**
 * Exportación de reportes a PDF y XLSX (Fase 5, T5.3, RF-REP-04).
 *
 * GET /reportes/exportar?tipo=aging|indicadores&formato=xlsx|pdf —
 * genera el reporte con los mismos servicios que alimentan las páginas
 * Livewire y lo descarga con el nombre reporte_<tipo>_<fecha>.<ext>.
 * El acceso ya está acotado por el middleware `rol:` de la ruta.
 */
class ExportarReporteController extends Controller
{
    public function __invoke(Request $request): Response
    {
        $datos = $request->validate([
            'tipo' => ['required', 'string', 'in:aging,indicadores'],
            'formato' => ['required', 'string', 'in:xlsx,pdf'],
        ]);

        $tipo = $datos['tipo'];
        $formato = $datos['formato'];
        $archivo = ExportadorReportes::nombreArchivo($tipo, $formato);

        $mime = $formato === 'xlsx'
            ? 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet'
            : 'application/pdf';

        $contenido = match ("{$tipo}.{$formato}") {
            'aging.xlsx' => ExportadorReportes::xlsxAging(ReporteAgingConsolidado::generar()),
            'aging.pdf' => ExportadorReportes::pdfAging(ReporteAgingConsolidado::generar()),
            'indicadores.xlsx' => self::xlsxIndicadores(),
            'indicadores.pdf' => self::pdfIndicadores(),
            default => throw new \InvalidArgumentException('Combinación de tipo y formato no soportada.'),
        };

        return response()->streamDownload(
            static fn (): bool => print ($contenido),
            $archivo,
            ['Content-Type' => $mime],
        );
    }

    /**
     * Estructura de indicadores compartida por las dos descargas.
     */
    private static function xlsxIndicadores(): string
    {
        $serieDso = CalculadorIndicadoresHistoricos::serieDso();
        $serieCei = CalculadorIndicadoresHistoricos::serieCei();

        return ExportadorReportes::xlsxIndicadores(
            $serieDso,
            $serieCei,
            CalculadorIndicadoresHistoricos::dsoActual(),
            $serieCei->isEmpty() ? 0.0 : (float) $serieCei->last()['cei'],
        );
    }

    private static function pdfIndicadores(): string
    {
        $serieDso = CalculadorIndicadoresHistoricos::serieDso();
        $serieCei = CalculadorIndicadoresHistoricos::serieCei();

        return ExportadorReportes::pdfIndicadores(
            $serieDso,
            $serieCei,
            CalculadorIndicadoresHistoricos::dsoActual(),
            $serieCei->isEmpty() ? 0.0 : (float) $serieCei->last()['cei'],
        );
    }
}
