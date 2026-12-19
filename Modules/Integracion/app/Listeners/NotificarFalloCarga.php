<?php

declare(strict_types=1);

namespace Modules\Integracion\Listeners;

use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Notification;
use Modules\Integracion\Events\CargaCompletada;
use Modules\Integracion\Notifications\NotificacionFalloCarga;
use Modules\Seguridad\Models\Usuario;

/**
 * Alertas de falla de carga (T1.8): al terminar una carga con registros
 * rechazados notifica por correo a los administradores técnicos activos
 * con correo en el sistema.
 */
class NotificarFalloCarga
{
    public function handle(CargaCompletada $evento): void
    {
        $conError = (int) ($evento->resultados['con_error'] ?? 0);

        if ($conError === 0) {
            return;
        }

        $destinatarios = Usuario::query()
            ->whereHas('rol', fn ($q) => $q->where('slug', 'adm_tecnico'))
            ->where('activo', true)
            ->whereNotNull('correo')
            ->get();

        if ($destinatarios->isEmpty()) {
            Log::warning('Carga con errores y sin administradores técnicos con correo a quien alertar', [
                'lote_id' => $evento->lote->id,
                'con_error' => $conError,
            ]);

            return;
        }

        Notification::send($destinatarios, new NotificacionFalloCarga($evento->lote, $conError));
    }
}
