<?php

declare(strict_types=1);

namespace Modules\Cartera\Livewire;

use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Contracts\View\View;
use Illuminate\Support\Facades\Auth;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Title;
use Livewire\Component;
use Livewire\WithPagination;
use Modules\Cartera\Models\Factura;
use Modules\Cartera\Services\CalculadorAgingFacturas;
use Modules\Cartera\Services\ConsultaBandeja;
use Modules\Cartera\Services\UmbralesCartera;
use Modules\Seguridad\Models\Usuario;

/**
 * Bandeja priorizada de gestión de cartera (Fase 2, T2.3, RF-CAR-03).
 *
 * La página inicial de la bandeja consulta las columnas denormalizadas
 * por índice (RF-CAR-06, T2.6): solo facturas gestionables
 * (vigente|vencida, RF-CAR-05) con eager loading del cliente, filtros
 * en vivo por nivel, bucket y búsqueda (folio o nombre), el orden de
 * priorización externalizado en `configuracion` (RF-CAR-08) y la
 * paginación configurada (cartera.bandeja.por_pagina).
 *
 * La consulta vive en ConsultaBandeja (T2.7): la exportación CSV usa
 * exactamente la misma semántica, de modo que el archivo siempre
 * refleje la cartera que el especialista ve con sus filtros. Desde la
 * Fase 4 (T4.5, RF-ASI-05) el alcance se acota por rol: el especialista
 * solo ve las facturas de sus clientes asignados.
 */
#[Layout('cartera::layouts.livewire')]
#[Title('Bandeja de cartera')]
class BandejaCartera extends Component
{
    use WithPagination;

    public string $nivel = '';

    public string $bucket = '';

    public string $buscar = '';

    /** Al cambiar un filtro se vuelve a la primera página. */
    public function updatedNivel(): void
    {
        $this->resetPage();
    }

    /** Al cambiar un filtro se vuelve a la primera página. */
    public function updatedBucket(): void
    {
        $this->resetPage();
    }

    /** Al cambiar un filtro se vuelve a la primera página. */
    public function updatedBuscar(): void
    {
        $this->resetPage();
    }

    /**
     * Página de la bandeja según los filtros vigentes. Con el usuario
     * autenticado la consulta se acota por rol (Fase 4, T4.5,
     * RF-ASI-05): el especialista solo ve sus cuentas asignadas.
     *
     * @return LengthAwarePaginator<int, Factura>
     */
    protected function facturas(): LengthAwarePaginator
    {
        $usuario = Auth::user();

        return ConsultaBandeja::consulta(
            $this->nivel,
            $this->bucket,
            $this->buscar,
            $usuario instanceof Usuario ? $usuario : null,
        )->paginate(UmbralesCartera::entero('cartera.bandeja.por_pagina'));
    }

    public function render(): View
    {
        return view('cartera::livewire.bandeja-cartera', [
            'facturas' => $this->facturas(),
            'niveles' => Factura::NIVELES,
            'buckets' => CalculadorAgingFacturas::etiquetasBuckets(),
        ]);
    }
}
