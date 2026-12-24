<?php

declare(strict_types=1);

namespace Modules\Reportes\Livewire;

use Illuminate\Contracts\View\View;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Title;
use Livewire\Component;
use Modules\Cartera\Models\Factura;
use Modules\Reportes\Services\ReporteAgingConsolidado;

/**
 * Página del reporte de aging consolidado por cliente y nivel (Fase 5,
 * T5.1, RF-REP-01). Consume exactamente la estructura que produce
 * ReporteAgingConsolidado::generar() — la misma que exportan las
 * descargas PDF/XLSX (T5.3), de modo que el archivo refleje la vista.
 *
 * Filtros en vivo: nivel de cobranza y búsqueda por nombre de cliente.
 * Acceso restringido por `rol:` a supervisor, administración de cartera
 * y auditor (el especialista opera la bandeja de la Fase 2, no el
 * consolidado).
 */
#[Layout('reportes::layouts.livewire')]
#[Title('Aging consolidado')]
class ReporteAging extends Component
{
    public string $nivel = '';

    public string $buscar = '';

    public function render(): View
    {
        return view('reportes::livewire.reporte-aging', [
            'aging' => ReporteAgingConsolidado::generar($this->nivel, $this->buscar),
            'niveles' => Factura::NIVELES,
        ]);
    }
}
