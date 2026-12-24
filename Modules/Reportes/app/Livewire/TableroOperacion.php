<?php

declare(strict_types=1);

namespace Modules\Reportes\Livewire;

use Illuminate\Contracts\View\View;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Title;
use Livewire\Component;
use Modules\Reportes\Services\TableroOperacion as ServicioTablero;

/**
 * Tablero de operación (Fase 5, T5.4, RF-REP-05): última carga del ERP,
 * cola de errores, snapshot diario, agenda de tareas programadas y
 * alertas derivadas del estado real. Visible para supervisores,
 * administración de cartera, administración técnica y auditor.
 */
#[Layout('reportes::layouts.livewire')]
#[Title('Tablero de operación')]
class TableroOperacion extends Component
{
    public function render(): View
    {
        return view('reportes::livewire.tablero-operacion', [
            'tablero' => ServicioTablero::datos(),
        ]);
    }
}
