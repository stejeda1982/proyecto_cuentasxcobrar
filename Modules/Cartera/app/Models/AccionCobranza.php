<?php

declare(strict_types=1);

namespace Modules\Cartera\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class AccionCobranza extends Model
{
    protected $table = 'cartera_accion_cobranza';

    protected $fillable = [
        'cliente_id',
        'tipo_accion',        // 'llamada', ' carta', 'email', 'sms', 'notificacion'
        'fecha_programada',   // cuándo se realizó o debe realizarse
        'fecha_realizacion',  // cuándo se realizó de verdad (nullable)
        'estado',             // 'pendiente', 'realizada', 'cancelada', 'postergada'
        'resultado',          // 'pago_aceptado', 'pago_parcial', 'no_contestó', 'compromiso'
        'monto_cobrado',      // monto efectivamente cobrado en la acción
        'metodo_comunicacion',// 'telefono', 'email', 'sms', 'correos'
        'descripcion',        // observaciones de la acción
        'usuario_id',         // quién realizó la acción
    ];

    protected $casts = [
        'fecha_programada' => 'datetime',
        'fecha_realizacion' => 'datetime',
        'monto_cobrado' => 'decimal:2',
    ];

    public function cliente(): BelongsTo
    {
        return $this->belongsTo(Cliente::class, 'cliente_id');
    }

    /**
     * Verificar si la acción está vencida (programada pero no realizada).
     *
     * @return bool
     */
    public function estaVencida(): bool
    {
        return $this->estado === 'pendiente' && $this->fecha_programada < now() && $this->fecha_realizacion === null;
    }

    /**
     * Obtener texto formateado del estado.
     *
     * @return string
     */
    public function getEstadoTexto(): string
    {
        return match ($this->estado) {
            'pendiente' => 'Pendiente',
            'realizada' => 'Realizada',
            'cancelada' => 'Cancelada',
            'postergada' => 'Postergada',
            default => $this->estado,
        };
    }

    /**
     * Obtener clasificación de prioridad.
     *
     * @return string 'baja', 'media', 'alta', 'critica'
     */
    public function getPrioridad(): string
    {
        return match (true) {
            $this->estaVencida() => 'critica',
            in_array($this->tipo_accion, ['llamada', 'sms']) => 'alta',
            in_array($this->tipo_accion, ['email', 'notificacion']) => 'media',
            default => 'baja',
        };
    }
}