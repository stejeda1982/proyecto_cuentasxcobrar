<?php

declare(strict_types=1);

namespace Modules\Cartera\Models;

use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Modules\Seguridad\Models\Usuario;

/**
 * Promesa de pago registrada a un cliente (Fase 2), con fecha límite de
 * cumplimiento y estado.
 *
 * @property int $id
 * @property int $cliente_id
 * @property string $monto_prometido
 * @property string $moneda
 * @property CarbonInterface $fecha_promesa
 * @property CarbonInterface $fecha_limite_cumplimiento
 * @property CarbonInterface|null $fecha_cumplimiento_real
 * @property string $estado
 * @property string|null $metodo_pago
 * @property string|null $referencia
 * @property string|null $descripcion
 * @property int|null $usuario_id
 * @property CarbonInterface|null $created_at
 * @property CarbonInterface|null $updated_at
 * @property-read Cliente $cliente
 */
class PromesaPago extends Model
{
    protected $table = 'cartera_promesas_pago';

    protected $fillable = [
        'cliente_id',
        'monto_prometido',
        'moneda',              // 'MXN', 'USD', etc.
        'fecha_promesa',
        'fecha_limite_cumplimiento', // fecha máxima para cumplir (ej. 30 días después)
        'fecha_cumplimiento_real',   // cuándo se cumplió de verdad (nullable)
        'estado',              // 'activa', 'cumplida', 'incumplida', 'renegociada'
        'metodo_pago',
        'referencia',
        'descripcion',
        'usuario_id',          // quién registró la promesa
    ];

    protected $casts = [
        'monto_prometido' => 'decimal:2',
        'fecha_promesa' => 'datetime',
        'fecha_limite_cumplimiento' => 'datetime',
        'fecha_cumplimiento_real' => 'datetime',
    ];

    /** @return BelongsTo<Cliente, $this> */
    public function cliente(): BelongsTo
    {
        return $this->belongsTo(Cliente::class, 'cliente_id');
    }

    /** Usuario que registró la promesa (Fase 3, T3.2: trazabilidad). */
    public function usuario(): BelongsTo
    {
        return $this->belongsTo(Usuario::class, 'usuario_id');
    }

    /**
     * Verificar si la promesa está vencida.
     */
    public function estaVencida(): bool
    {
        return now() > $this->fecha_limite_cumplimiento && $this->estado !== 'cumplida';
    }

    /**
     * Verificar si la promesa se cumplió a tiempo.
     */
    public function cumplioATiempo(): bool
    {
        if ($this->estado === 'cumplida') {
            return $this->fecha_cumplimiento_real <= $this->fecha_limite_cumplimiento;
        }

        return false;
    }

    /**
     * Verificar si la promesa está incumplida.
     */
    public function estaIncumplida(): bool
    {
        return $this->estado === 'incumplida' || ($this->estaVencida() && $this->estado !== 'cumplida');
    }

    /**
     * Días que falta o sobró para cumplir.
     *
     * @return int Días (positivo = falta, negativo = sobró)
     */
    public function diasParaCumplir(): int
    {
        // Carbon 3 firma: positivo = días que faltan, negativo = días de atraso.
        return (int) round(now()->diffInDays($this->fecha_limite_cumplimiento));
    }

    /**
     * Obtener clasificación de riesgo.
     */
    public function getRiesgo(): string
    {
        if ($this->estado === 'cumplida') {
            return 'bajo';
        }

        if ($this->estaIncumplida()) {
            return 'alto';
        }

        if ($this->estaVencida()) {
            return 'medio-alto';
        }

        return 'bajo';
    }

    /**
     * Obtener texto de estado para UI.
     */
    public function getEstadoTexto(): string
    {
        return match ($this->estado) {
            'activa' => 'Activa',
            'cumplida' => 'Cumplida',
            'incumplida' => 'Incumplida',
            'renegociada' => 'Renegociada',
            default => $this->estado,
        };
    }
}
