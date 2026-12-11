<?php

declare(strict_types=1);

namespace Modules\Cartera\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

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

    public function cliente(): BelongsTo
    {
        return $this->belongsTo(Cliente::class, 'cliente_id');
    }

    /**
     * Verificar si la promesa está vencida.
     *
     * @return bool
     */
    public function estaVencida(): bool
    {
        return now() > $this->fecha_limite_cumplimiento && $this->estado !== 'cumplida';
    }

    /**
     * Verificar si la promesa se cumplió a tiempo.
     *
     * @return bool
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
     *
     * @return bool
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
        return $this->fecha_limite_cumplimiento->diffInDays(now());
    }

    /**
     * Obtener clasificación de riesgo.
     *
     * @return string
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
     *
     * @return string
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