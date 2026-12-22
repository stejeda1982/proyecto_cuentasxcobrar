<?php

declare(strict_types=1);

namespace Modules\Cartera\Livewire;

use DomainException;
use Illuminate\Contracts\View\View;
use Illuminate\Support\Facades\Auth;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Title;
use Livewire\Component;
use Modules\Cartera\Models\AsignacionCartera;
use Modules\Cartera\Models\CambioAsignacion;
use Modules\Cartera\Models\Cliente;
use Modules\Cartera\Services\GestorAsignaciones;
use Modules\Cartera\Services\UmbralesCartera;
use Modules\Seguridad\Models\Usuario;
use SharedKernel\Enums\Rol;

/**
 * Panel de asignación de cartera (Fase 4, T4.1-T4.4, RF-ASI-01..04):
 * la administración de cartera y el supervisor distribuyen la cartera
 * entre especialistas — asignación manual (T4.1), reasignación con
 * historial (T4.2), distribución masiva según la regla configurada
 * (T4.3) y la carga de trabajo visible por especialista: clientes,
 * facturas y saldo (T4.4, criterio de aceptación de la fase).
 *
 * La ruta está protegida con `rol:supervisor,adm_cartera,adm_tecnico`;
 * cada acción re-valida porque las actualizaciones Livewire no pasan
 * por el middleware de la ruta.
 */
#[Layout('cartera::layouts.livewire')]
#[Title('Asignación de cartera')]
class PanelAsignacion extends Component
{
    /** Formulario de asignación/reasignación manual. */
    public int $clienteId = 0;

    public int $especialistaId = 0;

    public string $motivo = 'nuevo_cliente';

    /** Regla de la distribución masiva: '' usa la configurada. */
    public string $reglaSeleccion = '';

    /** Mensaje de resultado de la última operación. */
    public string $mensaje = '';

    public function mount(): void
    {
        $this->autorizar();
    }

    /**
     * Asignar o reasignar manualmente (T4.1/T4.2): si el cliente no
     * tiene asignación se asigna; si la tiene, se reasigna con cierre
     * de la anterior e historial del cambio (RF-ASI-02).
     */
    public function guardarAsignacion(): void
    {
        $this->autorizar();

        $this->validate([
            'clienteId' => ['required', 'integer', 'not_in:0', 'exists:cartera_clientes,id'],
            'especialistaId' => ['required', 'integer', 'not_in:0'],
            'motivo' => ['required', 'string', 'max:120'],
        ]);

        /** @var Usuario|null $especialista */
        $especialista = GestorAsignaciones::especialistas()->firstWhere('id', $this->especialistaId);

        if ($especialista === null) {
            $this->addError('especialistaId', 'El usuario seleccionado no es un especialista activo.');

            return;
        }

        /** @var Cliente $cliente */
        $cliente = Cliente::query()->findOrFail($this->clienteId);

        try {
            if (GestorAsignaciones::asignacionActivaDe($cliente) === null) {
                GestorAsignaciones::asignar($cliente, $especialista, $this->motivo, $this->usuario());
                $this->mensaje = "«{$cliente->nombre}» asignado a {$especialista->nombre}.";
            } else {
                GestorAsignaciones::reasignar($cliente, $especialista, $this->motivo, $this->usuario());
                $this->mensaje = "«{$cliente->nombre}» reasignado a {$especialista->nombre}.";
            }
        } catch (DomainException $excepcion) {
            $this->addError('clienteId', $excepcion->getMessage());
        }

        $this->reset(['clienteId', 'especialistaId']);
    }

    /**
     * Distribución masiva (T4.3, RF-ASI-03/06): reparte los clientes
     * sin asignación entre los especialistas activos según la regla
     * seleccionada o la configurada en `cartera.asignacion.reparto`.
     */
    public function distribuir(): void
    {
        $this->autorizar();

        $pendientes = GestorAsignaciones::sinAsignar();

        if ($pendientes->isEmpty()) {
            $this->mensaje = 'No hay clientes sin asignación pendientes de distribución.';

            return;
        }

        try {
            $resultado = GestorAsignaciones::distribuirMasivo(
                $pendientes,
                GestorAsignaciones::especialistas(),
                $this->reglaSeleccion !== '' ? $this->reglaSeleccion : null,
                $this->usuario(),
            );

            $this->mensaje = "Distribución (regla {$resultado['regla']}): {$resultado['asignadas']} clientes asignados.";
        } catch (DomainException $excepcion) {
            $this->addError('reglaSeleccion', $excepcion->getMessage());
        }
    }

    public function render(): View
    {
        $especialistas = GestorAsignaciones::especialistas();

        return view('cartera::livewire.panel-asignacion', [
            'carga' => GestorAsignaciones::cargaPorEspecialista($especialistas),
            'especialistas' => $especialistas,
            'regla' => UmbralesCartera::reglaReparto(),
            'sinAsignar' => GestorAsignaciones::sinAsignar(),
            'clientes' => Cliente::query()->where('activo', true)->orderBy('nombre')->get(),
            'asignacionesActivas' => AsignacionCartera::query()->where('estado', 'activa')->with(['cliente', 'usuario'])->get(),
            'historial' => CambioAsignacion::query()->with(['cliente', 'usuarioAnterior', 'usuarioNuevo', 'usuarioAccion'])->orderByDesc('fecha')->limit(15)->get(),
        ]);
    }

    /** Usuario autenticado (o null en contextos sin sesión). */
    protected function usuario(): ?Usuario
    {
        $usuario = Auth::user();

        return $usuario instanceof Usuario ? $usuario : null;
    }

    /**
     * Solo la administración de cartera, el supervisor y el técnico
     * administran la asignación.
     */
    protected function autorizar(): void
    {
        $usuario = $this->usuario();

        abort_unless(
            $usuario !== null
            && $usuario->activo
            && in_array($usuario->rolEnum(), [Rol::Supervisor, Rol::AdmCartera, Rol::AdmTecnico], true),
            403,
            'No tiene permisos para administrar la asignación de cartera.'
        );
    }
}
