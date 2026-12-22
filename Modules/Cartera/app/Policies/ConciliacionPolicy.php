<?php

declare(strict_types=1);

namespace Modules\Cartera\Policies;

use Modules\Cartera\Models\Conciliacion;
use Modules\Seguridad\Models\Usuario;
use SharedKernel\Enums\Rol;

/**
 * Policy de aprobación de conciliaciones (Fase 3, T3.5, RF-COB-06):
 * solo el supervisor aprueba/cierra las conciliaciones (criterio de
 * aceptación de la fase). El servicio GestorConciliaciones ejecuta la
 * transición del dominio; esta Policy autoriza quién puede pedirlo.
 */
class ConciliacionPolicy
{
    /** Consultar conciliaciones: cualquier usuario activo del sistema. */
    public function view(Usuario $usuario): bool
    {
        return $usuario->activo;
    }

    /** Abrir, revisar o documentar hallazgos: todos menos el auditor (solo lectura). */
    public function gestionar(Usuario $usuario): bool
    {
        return $usuario->activo && $usuario->rolEnum() !== Rol::Auditor;
    }

    /**
     * Aprobar/cerrar una conciliación: SOLO el supervisor operativo
     * (criterio «solo el supervisor la aprueba») y solo mientras esté
     * en revisión — el dominio lo exige y la Policy lo autoriza.
     */
    public function close(Usuario $usuario, Conciliacion $conciliacion): bool
    {
        if (! $usuario->activo || $usuario->rolEnum() !== Rol::Supervisor) {
            return false;
        }

        return $conciliacion->puedeTransicionar('cerrada');
    }
}
