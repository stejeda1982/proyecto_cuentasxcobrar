<?php

declare(strict_types=1);

namespace Modules\Cartera\Models;

use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Modules\Seguridad\Models\Usuario;

/**
 * Movimiento de cartera de un cliente (Fase 2): cobro, promesa, ajuste o
 * escritura, con su estado y vencimiento.
 *
 * @property int $id
 * @property int $cliente_id
 * @property string $tipo_movimiento
 * @property string $monto
 * @property string $moneda
 * @property CarbonInterface $fecha_vencimiento
 * @property CarbonInterface $fecha_movimiento
 * @property string|null $metodo_pago
 * @property string|null $referencia
 * @property string|null $descripcion
 * @property string $estado
 * @property int|null $usuario_id
 * @property CarbonInterface|null $created_at
 * @property CarbonInterface|null $updated_at
 * @property-read Cliente $cliente
 */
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

    /** @return BelongsTo<Cliente, $this> */
    public function cliente(): BelongsTo
    {
        return $this->belongsTo(Cliente::class, 'cliente_id');
    }

    /** Usuario que registró el movimiento (Fase 3, T3.2: trazabilidad). */
    public function usuario(): BelongsTo
    {
        return $this->belongsTo(Usuario::class, 'usuario_id');
    }

    /**
     * Determinar si el movimiento está vencido.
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

        // Días de atraso con signo: negativo si aún no vence (Carbon 3).
        $diasVencimiento = $this->fecha_vencimiento->diffInDays(now());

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
            return (float) $this->monto / 2;
        }

        return (float) $this->monto;
    }
}
