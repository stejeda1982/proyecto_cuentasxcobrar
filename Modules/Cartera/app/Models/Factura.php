<?php

declare(strict_types=1);

namespace Modules\Cartera\Models;

use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use InvalidArgumentException;
use Modules\Cartera\Services\CalculadorAging;
use Modules\Cartera\Services\CatálogoBuckets;

/**
 * Factura de cartera emitida en el ERP (T2.5, RF-CAR-05, DDB cartera.factura).
 *
 * Documento por cobrar con clave_unicidad natural que garantiza la
 * idempotencia de la carga (Fase 1). La Fase 2 rige sus estados de gestión
 * (vigente | vencida | pagada | castigada | conciliada) con transiciones
 * controladas y expone el aging por factura (RF-CAR-01): días de
 * antigüedad respecto al vencimiento y bucket 0-30/31-60/61-90/91-180/+180.
 *
 * @property int $id
 * @property int $cliente_id
 * @property string $numero
 * @property string|null $serie
 * @property string $tipo
 * @property string $clave_unicidad
 * @property CarbonInterface $fecha_emision
 * @property CarbonInterface $fecha_vencimiento
 * @property string $moneda
 * @property string $importe_bruto
 * @property string $impuestos
 * @property string $total
 * @property string $saldo_pendiente
 * @property string $estado
 * @property CarbonInterface|null $fecha_carga
 * @property-read string $bucket
 * @property-read int $dias_vencimiento
 * @property-read Cliente $cliente
 */
class Factura extends Model
{
    protected $table = 'cartera_facturas';

    protected $fillable = [
        'cliente_id',
        'numero',
        'serie',
        'tipo',
        'clave_unicidad',
        'fecha_emision',
        'fecha_vencimiento',
        'moneda',
        'importe_bruto',
        'impuestos',
        'total',
        'saldo_pendiente',
        'estado',
        'fecha_carga',
    ];

    protected $casts = [
        'importe_bruto' => 'decimal:2',
        'impuestos' => 'decimal:2',
        'total' => 'decimal:2',
        'saldo_pendiente' => 'decimal:2',
        'fecha_emision' => 'date',
        'fecha_vencimiento' => 'date',
        'fecha_carga' => 'date',
    ];

    /**
     * Estados de gestión válidos (RF-CAR-05) y sus transiciones permitidas.
     *
     * vigente  → vencida   (automática al pasar la fecha de vencimiento)
     * vigente  → pagada    (el ERP liquida el saldo)
     * vencida  → pagada    (pago tardío de una factura vencida)
     * vencida  → castigada (incobrable: la escribe off la administración)
     * vencida  → conciliada (diferencia resuelta por el analista, Fase 3)
     * castigada→ vencida   (reversa contable del castigo)
     * conciliada → vigente (la conciliación se revierte antes de pago)
     */
    public const ESTADOS = ['vigente', 'vencida', 'pagada', 'castigada', 'conciliada'];

    /** @var array<string, list<string>> estado actual → estados destino permitidos */
    public const TRANSICIONES = [
        'vigente' => ['vencida', 'pagada', 'conciliada'],
        'vencida' => ['pagada', 'castigada', 'conciliada'],
        'pagada' => [],
        'castigada' => ['vencida'],
        'conciliada' => ['vigente'],
    ];

    /** @return BelongsTo<Cliente, $this> */
    public function cliente(): BelongsTo
    {
        return $this->belongsTo(Cliente::class);
    }

    /** Días de antigüedad vencida: negativo si aún no vence. */
    public function diasVencimiento(?CarbonInterface $hoy = null): int
    {
        $hoy = $hoy ?? today();

        return (int) $hoy->startOfDay()->diffInDays($this->fecha_vencimiento->startOfDay(), false) * -1;
    }

    /** Bucket de aging de la factura (RF-CAR-01). */
    public function bucket(): string
    {
        return CatálogoBuckets::bucket($this->diasVencimiento());
    }

    /** True si el saldo pendiente es cero. */
    public function estaLiquida(): bool
    {
        return (float) $this->saldo_pendiente <= 0.00;
    }

    /**
     * Transición controlada de estado (RF-CAR-05).
     *
     * @throws InvalidArgumentException si la transición no está permitida
     */
    public function transicionar(string $estadoDestino): self
    {
        $destino = strtolower(trim($estadoDestino));

        if (! in_array($destino, self::ESTADOS, true)) {
            throw new InvalidArgumentException("Estado de factura desconocido: '{$estadoDestino}'");
        }

        if (! in_array($destino, self::TRANSICIONES[$this->estado] ?? [], true)) {
            throw new InvalidArgumentException(
                "Transición no permitida: '{$this->estado}' → '{$destino}'"
            );
        }

        $this->estado = $destino;
        $this->save();

        return $this;
    }

    /**
     * Transición automática vigente→vencida al pasar el vencimiento
     * (T2.5): se ejecuta en la carga diaria y en la consulta de aging.
     */
    public function sincronizarVencimiento(): self
    {
        if ($this->estado === 'vigente' && $this->diasVencimiento() > 0 && ! $this->estaLiquida()) {
            $this->transicionar('vencida');
        }

        if ($this->estaLiquida() && in_array($this->estado, ['vigente', 'vencida'], true)) {
            $this->transicionar('pagada');
        }

        return $this;
    }

    /** Aging de la factura con bucket y nivel (RF-CAR-01, T2.2). */
    public function aging(): array
    {
        $dias = $this->diasVencimiento();

        return [
            'dias' => $dias,
            'bucket' => CatálogoBuckets::bucket($dias),
            'nivel' => CalculadorAging::nivelPorDias($dias),
        ];
    }
}
