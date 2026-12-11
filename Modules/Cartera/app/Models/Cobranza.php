<?php

declare(strict_types=1);

namespace Modules\Cartera\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class Cobranza extends Model
{
    protected $table = 'cartera_cobranzas';

    protected $fillable = [
        'cliente_id',
        'tipo_movimiento',     // 'cobranza', 'promesa', 'ajuste', 'escritura'
        'monto',
        'moneda',              // 'MXN', 'USD', etc.
        'fecha_vencimiento',
        'fecha_movimiento',
        'metodo_pago',         // 'transferencia', 'cheque', 'efectivo', 'tarjeta'
        'referencia',
        'descripcion',
        'estado',              // 'pendiente', 'parcial', 'pagado', 'escrito'
        'usuario_id',          // quién registró la movimiento
    ];

    protected $casts = [
        'monto' => 'decimal:2',
        'fecha_vencimiento' => 'datetime',
        'fecha_movimiento' => 'datetime',
    ];

    public function cliente(): BelongsTo
    {
        return $this->belongsTo(Cliente::class, 'cliente_id');
    }

    /**
     * Determinar si el movimiento está vencido.
     *
     * @return bool
     */
    public function estaVencida(): bool
    {
        return $this->fecha_vencimiento < now() && $this->estado !== 'pagado';
    }

    /**
     * Obtener el estado de envejecimiento del movimiento.
     *
     * @return string 'vigente', 'vencido', 'muy_vencido'
     */
    public function getEstadoEnvejecimiento(): string
    {
        if ($this->estado === 'pagado') {
            return 'pagado';
        }

        $diasVencimiento = now()->diffInDays($this->fecha_vencimiento, true);

        return match (true) {
            $diasVencimiento <= 0 => 'vigente',
            $diasVencimiento <= 30 => 'vencido',
            $diasVencimiento <= 90 => 'muy_vencido',
            default => 'critico',
        };
    }

    /**
     * Calcular el saldo pendiente después de este movimiento.
     * Considera pagos parciales.
     *
     * @return float
     */
    public function saldoPendiente(): float
    {
        $totalCobrado = 0.0;

        // Sumar pagos asociados a este tipo de movimiento (simplificación)
        // En un sistema completo, habría una tabla de pagos vinculados
        if ($this->estado === 'pagado') {
            return 0.0;
        }

        if ($this->estado === 'parcial') {
            // Si es parcial, asume que ya se cobró la mitad
            return $this->monto / 2;
        }

        return $this->monto;
    }
}