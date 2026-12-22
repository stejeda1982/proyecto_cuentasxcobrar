<?php

declare(strict_types=1);

namespace Modules\Cartera\Livewire;

use Illuminate\Contracts\View\View;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Gate;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Title;
use Livewire\Component;
use Modules\Cartera\Models\Cliente;
use Modules\Cartera\Models\Factura;
use Modules\Cartera\Models\TransicionNivel;
use Modules\Cartera\Services\CalculadorAgingFacturas;
use Modules\Cartera\Services\GestorPromesas;

/**
 * Ficha de cliente (Fase 2, T2.4, RF-CAR-04): los datos del cliente y
 * el detalle completo de su cartera — facturas con aging por factura
 * (RF-CAR-01), saldo y aging coherentes con los datos del ERP cargados
 * (criterio 6.6.4), resumen por bucket y desglose a nivel de servicio.
 *
 * El aging de la ficha se calcula al vuelo con los umbrales vigentes:
 * refleja el estado actual del ERP aunque el recálculo programado
 * (T2.2) aún no haya corrido en el día. Desde la Fase 3 (T3.4) muestra
 * también las alertas de promesas de pago vencidas sin cumplir, y
 * desde la Fase 4 (T4.5, RF-ASI-05) la CuentaPolicy autoriza el
 * acceso: un especialista que no gestiona la cuenta recibe un 403.
 */
#[Layout('cartera::layouts.livewire')]
#[Title('Ficha de cliente')]
class FichaCliente extends Component
{
    public Cliente $cliente;

    public function mount(Cliente $cliente): void
    {
        // Fase 4, T4.5 (RF-ASI-05): el especialista solo abre la ficha
        // de sus cuentas asignadas; el resto de roles activos, la
        // cartera completa (criterio de aceptación de la fase).
        Gate::authorize('gestionar', $cliente);

        $this->cliente = $cliente;
    }

    /** Saldo total pendiente del cliente, coherente con el ERP (RF-CAR-04). */
    protected function saldoTotal(): float
    {
        return (float) $this->cliente->facturas->sum('saldo_pendiente');
    }

    /** Nivel de cobranza del cliente: el más urgente entre sus facturas. */
    protected function nivelCliente(): string
    {
        return $this->cliente->facturas
            ->map(fn (Factura $factura): string => $factura->nivelCorrespondiente())
            ->reduce(
                fn (string $maximo, string $nivel): string => TransicionNivel::orden($nivel) > TransicionNivel::orden($maximo) ? $nivel : $maximo,
                'N0',
            );
    }

    /**
     * Resumen del aging del cliente: facturas y saldo por bucket.
     *
     * @return array<string, array{facturas:int, saldo:float}>
     */
    protected function resumenAging(): array
    {
        return CalculadorAgingFacturas::resumen($this->cliente->facturas);
    }

    /**
     * Desglose a nivel de servicio (RF-CAR-04): facturas y saldo por
     * servicio; las sin servicio se agrupan como «Sin servicio».
     *
     * @return Collection<string, array{facturas:int, saldo:float}>
     */
    protected function porServicio(): Collection
    {
        return $this->cliente->facturas
            ->groupBy(fn (Factura $factura): string => $factura->servicio ?? 'Sin servicio')
            ->map(fn (Collection $facturas): array => [
                'facturas' => $facturas->count(),
                'saldo' => (float) $facturas->sum('saldo_pendiente'),
            ]);
    }

    /**
     * Facturas del cliente ordenadas por vencimiento (la más antigua
     * primero), con el aging al vuelo para la tabla.
     *
     * @return Collection<int, Factura>
     */
    protected function facturasOrdenadas(): Collection
    {
        return $this->cliente->facturas->sortBy('fecha_vencimiento')->values();
    }

    /**
     * Alertas de promesas vencidas sin cumplir (Fase 3, T3.4, RF-COB-05):
     * cada promesa vencida genera una alerta visible en la ficha
     * (criterio de aceptación de la fase).
     *
     * @return Collection<int, array{promesa_id:int, monto:float, dias_vencidos:int, estado:string}>
     */
    protected function alertasPromesas(): Collection
    {
        return GestorPromesas::alertasDe($this->cliente);
    }

    public function render(): View
    {
        return view('cartera::livewire.ficha-cliente', [
            'saldoTotal' => $this->saldoTotal(),
            'nivelCliente' => $this->nivelCliente(),
            'resumenAging' => $this->resumenAging(),
            'porServicio' => $this->porServicio(),
            'facturasOrdenadas' => $this->facturasOrdenadas(),
            'alertasPromesas' => $this->alertasPromesas(),
        ]);
    }
}
