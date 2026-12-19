<?php

declare(strict_types=1);

namespace Modules\Integracion\Notifications;

use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;
use Modules\Integracion\Models\LoteCarga;

/**
 * Alerta de falla de carga del ERP (T1.8): cuando una carga termina con
 * registros rechazados, se notifica por correo a los administradores
 * técnicos para que revisen la cola de errores.
 */
class NotificacionFalloCarga extends Notification implements ShouldQueue
{
    use Queueable;

    /**
     * @param  LoteCarga  $lote  Lote con registros rechazados
     * @param  int  $conError  Registros que quedaron en la cola de errores
     */
    public function __construct(
        public LoteCarga $lote,
        public int $conError,
    ) {}

    /**
     * @return array<int, string>
     */
    public function via(object $notifiable): array
    {
        return ['mail'];
    }

    public function toMail(object $notifiable): MailMessage
    {
        $estadisticas = $this->lote->obtenerEstadisticas();

        return (new MailMessage)
            ->subject('[CxC] Carga ERP con errores — lote #'.$this->lote->id)
            ->greeting('Hola '.$notifiable->nombre.',')
            ->line('La carga del ERP terminó con '.$this->conError.' registro(s) rechazado(s).')
            ->line('**Lote:** #'.$this->lote->id.' — '.$this->lote->nombre)
            ->line('**Fuente:** '.$this->lote->fuente_erp.' · **Origen:** '.$this->lote->origen)
            ->line('**Procesados:** '.$estadisticas['procesados'].' de '.$estadisticas['total'].' ('.$estadisticas['porcentaje_completado'].'%)')
            ->action('Ver la carga en el panel', url('/integracion'))
            ->line('Detalle de la cola de errores: GET /api/v1/integracion/cargas/'.$this->lote->id)
            ->line('Reproceso controlado: POST /api/v1/integracion/reproceso');
    }
}
