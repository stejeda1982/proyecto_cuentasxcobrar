<?php

declare(strict_types=1);

namespace Modules\Reportes\Livewire;

use Illuminate\Contracts\View\View;
use Illuminate\Support\Carbon;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Title;
use Livewire\Component;
use Modules\Cartera\Models\SnapshotCartera;
use Modules\Reportes\Services\CalculadorIndicadoresHistoricos;

/**
 * Página de indicadores DSO y CEI (Fase 5, T5.2, RF-REP-02/03/06):
 * serie histórica desde los snapshots diarios, valores vigentes y el
 * comparativo de aging entre dos fechas de snapshot.
 */
#[Layout('reportes::layouts.livewire')]
#[Title('Indicadores DSO y CEI')]
class PanelIndicadores extends Component
{
    public string $fechaA = '';

    public string $fechaB = '';

    public function mount(): void
    {
        $primera = SnapshotCartera::query()->min('fecha_snapshot');

        // Comparativo por defecto: la primera fecha de snapshot disponible
        // contra hoy (si existen ambos extremos).
        $this->fechaA = $primera !== null ? (string) $primera : '';
        $this->fechaB = now()->toDateString();
    }

    public function render(): View
    {
        $serieDso = CalculadorIndicadoresHistoricos::serieDso();
        $serieCei = CalculadorIndicadoresHistoricos::serieCei();

        $comparativo = null;
        if ($this->fechaA !== '' && $this->fechaB !== '') {
            $comparativo = CalculadorIndicadoresHistoricos::comparativoAging(
                Carbon::parse($this->fechaA),
                Carbon::parse($this->fechaB),
            );
        }

        return view('reportes::livewire.panel-indicadores', [
            'serieDso' => $serieDso,
            'serieCei' => $serieCei,
            'dsoActual' => CalculadorIndicadoresHistoricos::dsoActual(),
            'ceiActual' => $serieCei->isEmpty() ? 0.0 : (float) $serieCei->last()['cei'],
            'comparativo' => $comparativo,
        ]);
    }
}
