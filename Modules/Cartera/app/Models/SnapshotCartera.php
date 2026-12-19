<?php

declare(strict_types=1);

namespace Modules\Cartera\Models;

use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Fotografía diaria consolidada de la cartera por cliente (T1.11,
 * RF-INT-09, DDB cartera.snapshot_cartera): saldos, tramo de aging y
 * nivel de cobranza. Permite reconstruir el aging de un día pasado sin
 * recurrir al ERP.
 *
 * @property int $id
 * @property string $fecha_snapshot
 * @property int $cliente_id
 * @property string $saldo_total
 * @property string $saldo_vencido
 * @property string $tramo_aging
 * @property string $nivel_cobranza
 * @property CarbonInterface|null $created_at
 * @property CarbonInterface|null $updated_at
 * @property-read Cliente $cliente
 */
class SnapshotCartera extends Model
{
    protected $table = 'cartera_snapshots_cartera';

    protected $fillable = [
        'fecha_snapshot',
        'cliente_id',
        'saldo_total',
        'saldo_vencido',
        'tramo_aging',
        'nivel_cobranza',
    ];

    protected $casts = [
        'fecha_snapshot' => 'date:Y-m-d',
        'saldo_total' => 'decimal:2',
        'saldo_vencido' => 'decimal:2',
    ];

    /** @return BelongsTo<Cliente, $this> */
    public function cliente(): BelongsTo
    {
        return $this->belongsTo(Cliente::class, 'cliente_id');
    }
}
