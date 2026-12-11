<?php

declare(strict_types=1);

namespace Modules\Cartera\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class AsignacionCartera extends Model
{
    protected $table = 'cartera_asignaciones';

    protected $fillable = [
        'cliente_id',
        'usuario_id',          // ejecutivo al que se asigna
        'fecha_asignacion',
        'motivo',              // 'nuevo_cliente', 'rebalanceo', 'rendimiento_bajo', 'solicitud_ejecutivo'
        'estado',              // 'activa', 'finalizada', 'reasignada'
        'fecha_finalizacion',  // cuándo se finalizó la asignación (nullable)
        'motivo_finalizacion', // motivo de la finalización (nullable)
        'carga_trabajo_actual', // carga actual del ejecutivo al momento de la asignación
    ];

    protected $casts = [
        'fecha_asignacion' => 'datetime',
        'fecha_finalizacion' => 'datetime',
    ];

    /**
     * Relación con el usuario (ejecutivo) asignado.
     *
     * @return BelongsTo
     */
    public function usuario(): BelongsTo
    {
        return $this->belongsTo(\Modules\Seguridad\Models\Usuario::class, 'usuario_id');
    }

    /**
     * Relación con el cliente asignado.
     *
     * @return BelongsTo
     */
    public function cliente(): BelongsTo
    {
        return $this->belongsTo(Cliente::class, 'cliente_id');
    }

    /**
     * Determinar si la asignación está activa.
     *
     * @return bool
     */
    public function estaActiva(): bool
    {
        return $this->estado === 'activa';
    }

    /**
     * Determinar si la asignación está finalizada.
     *
     * @return bool
     */
    public function estaFinalizada(): bool
    {
        return $this->estado === 'finalizada';
    }

    /**
     * Obtener tiempo desde la asignación.
     *
     * @return \Illuminate\Support\Carbon|\DateTimeInterface
     */
    public function tiempoDesdeAsignacion()
    {
        return now()->diffForHumans($this->fecha_asignacion);
    }

    /**
     * Obtener tiempo desde la finalización (si aplica).
     *
     * @return string|null
     */
    public function tiempoDesdeFinalizacion(): ?string
    {
        if ($this->fecha_finalizacion) {
            return now()->diffForHumans($this->fecha_finalizacion);
        }
        return null;
    }
}