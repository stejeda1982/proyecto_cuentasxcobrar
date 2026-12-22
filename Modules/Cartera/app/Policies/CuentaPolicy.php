<?php

declare(strict_types=1);

namespace Modules\Cartera\Policies;

use Modules\Cartera\Models\Cliente;
use Modules\Cartera\Services\GestorAsignaciones;
use Modules\Seguridad\Models\Usuario;
use SharedKernel\Enums\Rol;

/**
 * Policy de cuentas (Fase 4, T4.5, RF-ASI-05): un especialista solo
 * ve y gestiona las cuentas que tiene asignadas; el supervisor y el
 * administrador de cartera operan la cartera completa del equipo y el
 * auditor la consulta (solo lectura). Criterio de aceptación de la
 * fase: el especialista que abre la ficha de un cliente ajeno recibe
 * un 403.
 */
class CuentaPolicy
{
    /**
     * Gestionar (ver ficha, registrar acciones, promesas, conciliar) la
     * cuenta de un cliente: el especialista solo las asignadas; el
     * resto de roles activos la cartera completa.
     */
    public function gestionar(Usuario $usuario, Cliente $cliente): bool
    {
        if (! $usuario->activo) {
            return false;
        }

        if ($usuario->rolEnum() === Rol::Especialista) {
            return self::asignadaA($cliente, $usuario);
        }

        // Supervisor, administrador de cartera, técnico y auditor:
        // la cartera consolidada del equipo (el auditor solo consulta).
        return true;
    }

    /** Si la cuenta del cliente está asignada al especialista (vigente). */
    public static function asignadaA(Cliente $cliente, Usuario $usuario): bool
    {
        return GestorAsignaciones::asignacionActivaDe($cliente)?->usuario_id === $usuario->id;
    }
}
