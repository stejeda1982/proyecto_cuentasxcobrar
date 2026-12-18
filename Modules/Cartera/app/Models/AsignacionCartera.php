<?php

declare(strict_types=1);

namespace Modules\Cartera\Models;

use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Modules\Seguridad\Models\Usuario;

/**
 * Asignación de un cliente a un ejecutivo de cobranza (Fase 4).
 *
 * @property int $id
 * @property int $cliente_id
 * @property int|null $usuario_id
 * @property CarbonInterface $fecha_asignacion
 * @property string $motivo
 * @property string $estado
 * @property CarbonInterface|null $fecha_finalizacion
 * @property string|null $motivo_finalizacion
 * @property int|null $carga_trabajo_actual
 * @property CarbonInterface|null $created_at
 * @property CarbonInterface|null $updated_at
 * @property-read Usuario|null $usuario
 * @property-read Cliente $cliente
 */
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
     * @return BelongsTo<Usuario, $this>
     */
    public function usuario(): BelongsTo
    {
        return $this->belongsTo(Usuario::class, 'usuario_id');
    }

    /**
     * Relación con el cliente asignado.
     *
     * @return BelongsTo<Cliente, $this>
     */
    public function cliente(): BelongsTo
    {
        return $this->belongsTo(Cliente::class, 'cliente_id');
    }

    /**
     * Determinar si la asignación está activa.
     */
    public function estaActiva(): bool
    {
        return $this->estado === 'activa';
    }

    /**
     * Determinar si la asignación está finalizada.
     */
    public function estaFinalizada(): bool
    {
        return $this->estado === 'finalizada';
    }

    /**
     * Obtener tiempo desde la asignación en formato humanizado.
     *
     * @return string Descripción legible (p. ej. «hace 3 días»)
     */
    public function tiempoDesdeAsignacion(): string
    {
        return now()->diffForHumans($this->fecha_asignacion);
    }

    /**
     * Obtener tiempo desde la finalización (si aplica).
     */
    public function tiempoDesdeFinalizacion(): ?string
    {
        if ($this->fecha_finalizacion) {
            return now()->diffForHumans($this->fecha_finalizacion);
        }

        return null;
    }
}
