<?php

declare(strict_types=1);

namespace Modules\Cartera\Livewire;

use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Contracts\View\View;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Title;
use Livewire\Component;
use Livewire\WithPagination;
use Modules\Cartera\Models\Factura;
use Modules\Cartera\Services\CalculadorAgingFacturas;
use Modules\Cartera\Services\UmbralesCartera;

/**
 * Bandeja priorizada de gestión de cartera (Fase 2, T2.3, RF-CAR-03).
 *
 * La página inicial de la bandeja consulta las columnas denormalizadas
 * por índice (RF-CAR-06, T2.6): solo facturas gestionables
 * (vigente|vencida, RF-CAR-05) con eager loading del cliente, filtros
 * en vivo por nivel, bucket y búsqueda (folio o nombre), el orden de
 * priorización externalizado en `configuracion` (RF-CAR-08) y la
 * paginación configurada (cartera.bandeja.por_pagina).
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
     * Página de la bandeja según los filtros vigentes.
     *
     * @return LengthAwarePaginator<int, Factura>
     */
    protected function facturas(): LengthAwarePaginator
    {
        $termino = '%'.$this->buscar.'%';

        $consulta = Factura::query()
            ->with('cliente') // eager loading (RF-CAR-06, T2.6)
            ->whereIn('estado', ['vigente', 'vencida']) // gestionables (RF-CAR-05)
            ->when($this->nivel !== '', fn ($aplicar) => $aplicar->where('nivel_cobranza', $this->nivel))
            ->when($this->bucket !== '', fn ($aplicar) => $aplicar->where('bucket_aging', $this->bucket))
            ->when($this->buscar !== '', fn ($aplicar) => $aplicar->where(
                fn ($interna) => $interna
                    ->where('folio', 'like', $termino)
                    ->orWhereHas('cliente', fn ($cliente) => $cliente->where('nombre', 'like', $termino)),
            ));

        foreach (self::ordenes() as $columna => $direccion) {
            $consulta->orderBy($columna, $direccion);
        }

        return $consulta->paginate(UmbralesCartera::entero('cartera.bandeja.por_pagina'));
    }

    /**
     * Criterios de priorización configurados (RF-CAR-08) traducidos a
     * columnas y direcciones: el más urgente primero (N4, más días, más
     * saldo); los criterios inválidos ya los descarta UmbralesCartera.
     *
     * @return array<string, string>
     */
    protected static function ordenes(): array
    {
        $direcciones = [
            'nivel' => ['nivel_cobranza' => 'desc'],
            'dias' => ['dias_vencidos' => 'desc'],
            'saldo' => ['saldo_pendiente' => 'desc'],
            'folio' => ['folio' => 'asc'],
            'vencimiento' => ['fecha_vencimiento' => 'asc'],
        ];

        $ordenes = [];

        foreach (UmbralesCartera::ordenBandeja() as $criterio) {
            foreach ($direcciones[$criterio] ?? [] as $columna => $direccion) {
                $ordenes[$columna] = $direccion;
            }
        }

        return $ordenes;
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
